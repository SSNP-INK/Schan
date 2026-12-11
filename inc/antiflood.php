<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// anti-flood, tuned from inc/instance_config.php (SCHAN_ANTIFLOOD and the SCHAN_FLOOD* lines)
// imgboard.php loads this.
//
// staff are only skipped when they post from the moderated view (mod.php/<board>/...).
// being logged in is not enough: a logged in mod posting from the public board (/b/, /b/res/5.html)
// is limited like anyone else.
//
//   antiFloodCheck($is_thread, $message, $loggedin)   before a post is accepted, stops the request if a limit is hit
//   antiFloodRecord($is_thread, $message, $loggedin)  after a post is accepted, remembers it
//
// $loggedin is whatever imgboard.php already uses for "this request has a staff session". imgboard.php must call
// both functions for every post, it must no longer skip them for logged in staff, this file decides now.
//
// per IP, over the last SCHAN_FLOODWINDOW seconds:
//   - max SCHAN_FLOODPOSTS posts
//   - max SCHAN_FLOODTHREADS new threads
//   - same message can't be posted twice (SCHAN_FLOODDUPES)
//   - max SCHAN_FLOODGLOBAL posts from everyone together (0 = off)
// hitting a per-IP limit blocks that IP for SCHAN_FLOODCOOLDOWN seconds
//
// state lives in the database (settings table, name 'flood'), just hashed IPs and timestamps
// a MySQL named lock keeps two requests from changing it at the same time

function antiFloodOpt($name, $default) {
	return defined($name) ? constant($name) : $default;
}

function antiFloodEnabled() {
	return (bool)antiFloodOpt('SCHAN_ANTIFLOOD', false);
}

// true when this request comes from the moderated view: it is sent to mod.php itself, or the page the
// form was on (the referer) is mod.php/<something>. posting from the public pages gives false
function antiFloodModView() {
	$re = '#/mod\.php/[^/?\#]+#i';
	foreach (array('SCRIPT_NAME', 'PHP_SELF') as $k) {
		if (!empty($_SERVER[$k]) && preg_match('#/mod\.php$#i', $_SERVER[$k])) {
			return true;
		}
	}
	if (!empty($_SERVER['REQUEST_URI']) && preg_match($re, (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
		return true;
	}
	if (empty($_SERVER['HTTP_REFERER'])) {
		return false;
	}
	$ref = parse_url($_SERVER['HTTP_REFERER']);
	if (!$ref || empty($ref['path'])) {
		return false;
	}
	// same site only
	if (!empty($ref['host']) && !empty($_SERVER['HTTP_HOST'])) {
		$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']));
		if (strtolower($ref['host']) !== $host) {
			return false;
		}
	}
	return (bool)preg_match($re, $ref['path']);
}

// staff are skipped only when they have a staff session AND are posting from the moderated view
function antiFloodExempt($loggedin) {
	return $loggedin && antiFloodModView();
}

function antiFloodKey($ip) {
	return substr(hash('sha256', (string)$ip . '|' . (defined('SCHAN_TRIPSEED') ? SCHAN_TRIPSEED : '')), 0, 20);
}

function antiFloodHash($message) {
	$m = preg_replace('/\s+/u', ' ', trim(strip_tags((string)$message)));
	return $m === '' ? '' : substr(hash('sha256', mb_strtolower($m, 'UTF-8')), 0, 16);
}

// runs $fn($state) with the state locked, saves it back if $fn returns an array
// if the lock or the database isn't available we skip flood checks instead of blocking posts
function antiFloodWith($fn) {
	if (!storeSupported()) {
		return null;
	}
	if (!storeLock('flood', 5)) {
		error_log('schan anti-flood: could not take the database lock, flood checks skipped for this request');
		return null;
	}
	$state = storeJsonGet('flood', array());
	$state += array('ips' => array(), 'global' => array(), 'blocked' => array());

	// drop old entries
	$now = time();
	$window = max(1, intval(antiFloodOpt('SCHAN_FLOODWINDOW', 300)));
	foreach ($state['ips'] as $k => $rows) {
		$rows = array_values(array_filter($rows, function ($r) use ($now, $window) {
			return $now - $r[0] < $window;
		}));
		if ($rows) {
			$state['ips'][$k] = $rows;
		} else {
			unset($state['ips'][$k]);
		}
	}
	$state['global'] = array_values(array_filter($state['global'], function ($t) use ($now, $window) {
		return $now - $t < $window;
	}));
	foreach ($state['blocked'] as $k => $until) {
		if ($until <= $now) {
			unset($state['blocked'][$k]);
		}
	}

	$result = $fn($state, $now);

	if (is_array($result) && isset($result['state'])) {
		storeJsonSet('flood', $result['state']);
	}
	storeUnlock('flood');
	return is_array($result) ? (isset($result['value']) ? $result['value'] : null) : null;
}

function antiFloodCheck($is_thread, $message = '', $loggedin = false) {
	if (!antiFloodEnabled() || antiFloodExempt($loggedin)) {
		return;
	}

	$ip = remoteAddress();
	$key = antiFloodKey($ip);
	$max_posts = intval(antiFloodOpt('SCHAN_FLOODPOSTS', 10));
	$max_threads = intval(antiFloodOpt('SCHAN_FLOODTHREADS', 3));
	$max_global = intval(antiFloodOpt('SCHAN_FLOODGLOBAL', 0));
	$cooldown = max(0, intval(antiFloodOpt('SCHAN_FLOODCOOLDOWN', 600)));
	$dupes = (bool)antiFloodOpt('SCHAN_FLOODDUPES', true);
	$hash = antiFloodHash($message);

	$reason = antiFloodWith(function ($state, $now) use ($key, $is_thread, $max_posts, $max_threads, $max_global, $cooldown, $dupes, $hash) {
		$block = null;
		if (isset($state['blocked'][$key])) {
			return array('state' => $state, 'value' => array(sprintf(__('You are posting too fast. Please wait %d seconds.'), $state['blocked'][$key] - $now), false));
		}

		$rows = isset($state['ips'][$key]) ? $state['ips'][$key] : array();
		$threads = 0;
		$same = false;
		foreach ($rows as $r) {
			if (!empty($r[1])) {
				$threads++;
			}
			if ($dupes && $hash !== '' && isset($r[2]) && $r[2] === $hash) {
				$same = true;
			}
		}

		if ($max_global > 0 && count($state['global']) >= $max_global) {
			return array('state' => $state, 'value' => array(__('The board is receiving too many posts right now. Please try again in a moment.'), false));
		}

		if ($max_posts > 0 && count($rows) >= $max_posts) {
			$block = __('You are posting too fast. Please slow down.');
		} else if ($is_thread && $max_threads > 0 && $threads >= $max_threads) {
			$block = __('You are creating threads too fast. Please slow down.');
		} else if ($same) {
			$block = __('Duplicate post detected. Please do not repeat the same message.');
		}

		if ($block !== null) {
			if ($cooldown > 0) {
				$state['blocked'][$key] = $now + $cooldown;
			}
			return array('state' => $state, 'value' => array($block, true));
		}
		// reserve the slot now, while the state is still locked. the record only used to happen after the
		// post was saved, so a burst of parallel requests all passed the check before any of them counted.
		// the message hash is filled in by antiFloodRecord() once the post really went through
		$state['ips'][$key][] = array($now, $is_thread ? 1 : 0, '');
		$state['global'][] = $now;
		return array('state' => $state, 'value' => null);
	});

	if (is_array($reason)) {
		fancyDie($reason[0]);
	}
}

function antiFloodRecord($is_thread, $message = '', $loggedin = false) {
	if (!antiFloodEnabled() || antiFloodExempt($loggedin)) {
		return;
	}
	$key = antiFloodKey(remoteAddress());
	$hash = antiFloodHash($message);
	if ($hash === '') {
		return;
	}
	antiFloodWith(function ($state, $now) use ($key, $hash) {
		if (empty($state['ips'][$key])) {
			return null;
		}
		for ($i = count($state['ips'][$key]) - 1; $i >= 0; $i--) {
			if (isset($state['ips'][$key][$i][2]) && $state['ips'][$key][$i][2] === '') {
				$state['ips'][$key][$i][2] = $hash;
				return array('state' => $state);
			}
		}
		return null;
	});
}
