<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

function checkKeywords($text) {
	$keywords = allKeywords();
	foreach ($keywords as $keyword) {
		if (strpos($keyword['action'], 'replace:') === 0) {
			continue; // word filters replace the word instead of triggering an action (see applyKeywordReplacements)
		}
		if (substr($keyword['text'], 0, 7) == 'regexp:') {
			if (preg_match(substr($keyword['text'], 7), $text)) {
				$keyword['text'] = substr($keyword['text'], 7);
				return $keyword;
			}
			continue;
		}

		if (stripos($text, $keyword['text']) !== false) {
			return $keyword;
		}
	}
	return array();
}

// word filter: every 'replace:<word>' keyword swaps its matches for <word> (empty <word> removes them).
// Plain keywords match case-insensitively; regexp: keywords use preg_replace, so $1 etc. work in the replacement.
function applyKeywordReplacements($text) {
	if (!is_string($text) || $text === '') {
		return $text;
	}
	foreach (allKeywords() as $keyword) {
		if (strpos($keyword['action'], 'replace:') !== 0) {
			continue;
		}
		$replacement = cleanString(substr($keyword['action'], 8));
		if (substr($keyword['text'], 0, 7) == 'regexp:') {
			$out = @preg_replace(substr($keyword['text'], 7), $replacement, $text);
			if (is_string($out)) {
				$text = $out;
			}
		} else if ($keyword['text'] !== '') {
			$text = str_ireplace($keyword['text'], $replacement, $text);
		}
	}
	return $text;
}

// ban time entered in the keywords panel (30m, 1h30m, 2d, 1w, 1mo, plain number = hours).
// Returns seconds, 0 for empty (= permanent ban), or -1 when the text cannot be understood.
function keywordBanSeconds($s) {
	$s = trim(strtolower((string)$s));
	if ($s === '') {
		return 0;
	}
	if (is_numeric($s)) {
		return max(0, intval($s) * 3600);
	}
	$units = array('w' => 604800, 'week' => 604800, 'weeks' => 604800, 'd' => 86400, 'day' => 86400, 'days' => 86400, 'h' => 3600, 'hr' => 3600, 'hrs' => 3600, 'hour' => 3600, 'hours' => 3600, 'min' => 60, 'mins' => 60, 'minute' => 60, 'minutes' => 60, 'm' => 60, 'mo' => 2592000, 'month' => 2592000, 'months' => 2592000, 's' => 1, 'sec' => 1, 'secs' => 1, 'second' => 1, 'seconds' => 1);
	$total = 0;
	$rest = $s;
	$n = 0;
	while (preg_match('/^\s*(\d+)\s*([a-z]+)/', $rest, $m)) {
		if (!isset($units[$m[2]])) {
			return -1;
		}
		$total += intval($m[1]) * $units[$m[2]];
		$rest = substr($rest, strlen($m[0]));
		$n++;
	}
	if ($n === 0 || trim($rest) !== '') {
		return -1;
	}
	return $total;
}

// compact human form of a ban length for the panel (1h, 2d, 1w); empty for permanent
function keywordBanHuman($secs) {
	$secs = intval($secs);
	if ($secs <= 0) {
		return '';
	}
	foreach (array(604800 => 'w', 86400 => 'd', 3600 => 'h', 60 => 'm') as $unit_secs => $suffix) {
		if ($secs % $unit_secs === 0) {
			return intval($secs / $unit_secs) . $suffix;
		}
	}
	return $secs . 's';
}

function checkFlood() {
	if (SCHAN_DELAY > 0) {
		$lastpost = lastPostByIP();
		if ($lastpost) {
			if ((time() - $lastpost['timestamp']) < SCHAN_DELAY) {
				fancyDie("Please wait a moment before posting again.  You will be able to make another post in " . (SCHAN_DELAY - (time() - $lastpost['timestamp'])) . " " . plural(SCHAN_DELAY - (time() - $lastpost['timestamp']), "second", "seconds") . ".");
			}
		}
	}
}

function checkMessageSize() {
	if (SCHAN_MAXMESSAGE > 0 && _strlen($_POST['message']) > SCHAN_MAXMESSAGE) {
		fancyDie(sprintf(__('Please shorten your message, or post it in multiple parts. Your message is %1$d characters long, and the maximum allowed is %2$d.'), _strlen($_POST['message']), SCHAN_MAXMESSAGE));
	}
}

function checkAutoHide($post) {
	if (SCHAN_AUTOHIDE <= 0) {
		return;
	}

	$reports = reportsByPost($post['id']);
	if (count($reports) >= SCHAN_AUTOHIDE) {
		approvePostByID($post['id'], 0);

		$parent_id = $post['parent'] == SCHAN_NEWTHREAD ? $post['id'] : $post['parent'];
		threadUpdated($parent_id);
	}
}
