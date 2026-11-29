<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * inc/vpncheck.php: VPN and Tor detection
 *
 * When someone posts, their IP is checked against
 *   1. the Tor exit node list (SCHAN_VPN_TOR_URL)
 *   2. a list of known VPN ranges (SCHAN_VPN_LIST_URL, IPv4 and IPv6 CIDR, one per line)
 *   3. optionally a list of datacenter / hosting ranges (SCHAN_VPN_DATACENTER_URL, off by default)
 *   4. optionally the proxycheck.io API (SCHAN_VPN_APIKEY), result cached per IP
 * If any of them match, a marker is written into the post's name block and the post shows [VPN] next to
 * the name. Tor and VPN are not told apart on the page.
 *
 * Only a marker (<!--vpn-->) is stored, like the flag and poster ID markers, it becomes the label when the
 * post is drawn. Posts made before this was added do not have it.
 *
 * The lists are downloaded in the background after the visitor already got their answer (when the server
 * can do that), kept in the settings table and refreshed every SCHAN_VPN_REFRESH seconds. If a download
 * fails the old list is kept and it is tried again an hour later. Nothing in here can stop a post:
 * any error just means "not detected".
 */

// ---------- lists ----------

// every list that is downloaded: key => url ('' = off)
function vpnJobs() {
	return array(
		'tor'  => schanOpt('SCHAN_VPN_TOR_URL', 'https://check.torproject.org/torbulkexitlist'),
		// the bulk list above is IPv4 only, Tor exits reachable over IPv6 come from the Tor Project's relay directory
		'tor6' => schanOpt('SCHAN_VPN_TOR6_URL', 'https://onionoo.torproject.org/details?flag=Exit&running=true&fields=or_addresses,exit_addresses'),
		'vpn'  => schanOpt('SCHAN_VPN_LIST_URL', 'https://raw.githubusercontent.com/X4BNet/lists_vpn/main/output/vpn/ipv4.txt'),
		'vpn6' => schanOpt('SCHAN_VPN_LIST6_URL', 'https://raw.githubusercontent.com/X4BNet/lists_vpn/main/output/vpn/ipv6.txt'),
		'dc'   => schanOpt('SCHAN_VPN_DATACENTER_URL', ''),
	);
}

// Tor Project relay directory (JSON) -> one IP per line
function vpnOnionooToText($json) {
	$data = json_decode((string)$json, true);
	if (!is_array($data) || empty($data['relays'])) {
		return '';
	}
	$out = array();
	foreach ($data['relays'] as $r) {
		foreach (array('exit_addresses', 'or_addresses') as $field) {
			if (empty($r[$field]) || !is_array($r[$field])) {
				continue;
			}
			foreach ($r[$field] as $a) {
				$a = trim((string)$a);
				if (preg_match('/^\[([0-9a-f:.]+)\](?::\d+)?$/i', $a, $m)) {
					$a = $m[1];
				} else if (preg_match('/^(\d+\.\d+\.\d+\.\d+):\d+$/', $a, $m)) {
					$a = $m[1];
				}
				if (filter_var($a, FILTER_VALIDATE_IP)) {
					$out[$a] = true;
				}
			}
		}
	}
	return implode("\n", array_keys($out));
}

function vpnMeta() {
	return storeJsonGet('vpn_meta', array());
}

// "1.2.3.0/24" lines -> array('v4' => "start end\n..." merged and sorted, 'v6' => "hexprefix/len\n...")
function vpnParseCidrs($text) {
	$v4 = array();
	$v6 = array();
	foreach (preg_split('/\R/', (string)$text) as $line) {
		$line = trim(preg_replace('/[#;].*$/', '', $line));
		if ($line === '') {
			continue;
		}
		$parts = explode('/', $line, 2);
		$ip = trim($parts[0]);
		$bits = isset($parts[1]) ? (int)$parts[1] : null;
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			$bits = $bits === null ? 32 : $bits;
			if ($bits < 0 || $bits > 32) {
				continue;
			}
			$start = ip2long($ip);
			if ($start === false) {
				continue;
			}
			$start = $start & 0xFFFFFFFF;
			$size = $bits == 0 ? 4294967296 : (1 << (32 - $bits));
			$start = $start - ($start % $size);
			$v4[] = array($start, $start + $size - 1);
		} else if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
			$bits = $bits === null ? 128 : $bits;
			if ($bits < 1 || $bits > 128) {
				continue;
			}
			$bin = @inet_pton($ip);
			if ($bin === false) {
				continue;
			}
			$v6[] = bin2hex($bin) . '/' . $bits;
		}
	}
	usort($v4, function ($a, $b) {
		return $a[0] <=> $b[0];
	});
	$merged = array();
	foreach ($v4 as $r) {
		$n = count($merged);
		if ($n && $r[0] <= $merged[$n - 1][1] + 1) {
			if ($r[1] > $merged[$n - 1][1]) {
				$merged[$n - 1][1] = $r[1];
			}
		} else {
			$merged[] = $r;
		}
	}
	$out4 = '';
	foreach ($merged as $r) {
		$out4 .= $r[0] . ' ' . $r[1] . "\n";
	}
	return array('v4' => $out4, 'v6' => implode("\n", array_unique($v6)));
}

function vpnHttpGet($url, $timeout = 30, $max_bytes = 20971520, &$error = null) {
	$error = '';
	if (!preg_match('#^https?://#i', $url)) {
		$error = 'bad url';
		return '';
	}
	if (function_exists('curl_init')) {
		$body = '';
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		// FOLLOWLOCATION is refused (and the whole request fails) when open_basedir is set, so only ask for it when allowed
		if (!ini_get('open_basedir') && !ini_get('safe_mode')) {
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
			curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
		}
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
		curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
		curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; Schan-vpncheck)');
		curl_setopt($ch, CURLOPT_ENCODING, '');
		curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($c, $chunk) use (&$body, $max_bytes) {
			$body .= $chunk;
			return strlen($body) > $max_bytes ? 0 : strlen($chunk);
		});
		@curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$cerr = curl_error($ch);
		curl_close($ch);
		if ($code == 200 && strlen($body) <= $max_bytes && trim($body) !== '') {
			return $body;
		}
		$error = 'curl http ' . $code . ($cerr !== '' ? ' ' . $cerr : '');
	}
	if (ini_get('allow_url_fopen')) {
		$ctx = stream_context_create(array(
			'http' => array('timeout' => $timeout, 'follow_location' => 1, 'max_redirects' => 3, 'user_agent' => 'Mozilla/5.0 (compatible; Schan-vpncheck)'),
		));
		$body = @file_get_contents($url, false, $ctx, 0, $max_bytes + 1);
		if (is_string($body) && trim($body) !== '' && strlen($body) <= $max_bytes) {
			return $body;
		}
		$error .= ' | fopen failed';
	} else if ($error === '') {
		$error = 'no curl and allow_url_fopen is off';
	}
	return '';
}

// downloads whatever is out of date. safe to call at any time, one request at a time does it
function vpnRefreshLists($budget = 30) {
	if (!storeSupported() || !storeLock('vpnlists', 0)) {
		return;
	}
	$meta = vpnMeta();
	$now = time();
	$every = max(3600, (int)schanOpt('SCHAN_VPN_REFRESH', 86400));
	$retry = 3600;

	$jobs = vpnJobs();
	foreach ($jobs as $key => $url) {
		if ($url === '' || $url === false) {
			continue;
		}
		$ts = isset($meta[$key . '_ts']) ? (int)$meta[$key . '_ts'] : 0;
		$try = isset($meta[$key . '_try']) ? (int)$meta[$key . '_try'] : 0;
		if ($now - $ts < $every || $now - $try < $retry) {
			continue;
		}
		$meta[$key . '_try'] = $now;
		$err = '';
		$body = vpnHttpGet($url, $budget, 20971520, $err);
		if (trim($body) === '' && $key === 'tor') {
			// second source for the Tor exit list in case the first one is down or blocks this server
			$body = vpnHttpGet('https://raw.githubusercontent.com/SecOps-Institute/Tor-IP-Addresses/master/tor-exit-nodes.lst', $budget, 20971520, $err);
		}
		if (trim($body) === '') {
			$meta[$key . '_err'] = $err === '' ? 'empty answer' : $err;
			continue;
		}
		if ($key === 'tor6') {
			$body = vpnOnionooToText($body);
		}
		$lists = vpnParseCidrs($body);
		if ($lists['v4'] === '' && $lists['v6'] === '') {
			$meta[$key . '_err'] = 'nothing usable in the list';
			continue;
		}
		unset($meta[$key . '_err']);
		storeSettingSet('vpn_' . $key . '_v4', $lists['v4']);
		storeSettingSet('vpn_' . $key . '_v6', $lists['v6']);
		$meta[$key . '_ts'] = $now;
		$meta[$key . '_count'] = substr_count($lists['v4'], "\n") + ($lists['v6'] === '' ? 0 : substr_count($lists['v6'], "\n") + 1);
	}
	storeJsonSet('vpn_meta', $meta);
	storeUnlock('vpnlists');
}

// refresh after the response has been sent, once per request, only if something is due
function vpnScheduleRefresh() {
	static $scheduled = false;
	if ($scheduled || !storeSupported()) {
		return;
	}
	$meta = vpnMeta();
	$now = time();
	$every = max(3600, (int)schanOpt('SCHAN_VPN_REFRESH', 86400));
	$due = false;
	foreach (vpnJobs() as $key => $url) {
		if ($url === '' || $url === false) {
			continue;
		}
		$ts = isset($meta[$key . '_ts']) ? (int)$meta[$key . '_ts'] : 0;
		$try = isset($meta[$key . '_try']) ? (int)$meta[$key . '_try'] : 0;
		if ($now - $ts >= $every && $now - $try >= 3600) {
			$due = true;
		}
	}
	if (!$due) {
		return;
	}
	$scheduled = true;
	register_shutdown_function(function () {
		ignore_user_abort(true);
		@set_time_limit(120);
		if (function_exists('fastcgi_finish_request')) {
			@fastcgi_finish_request();
		}
		try {
			vpnRefreshLists();
		} catch (Throwable $e) {
		}
	});
}

// ---------- matching ----------

function vpnIPv4InList($ip, $text) {
	if ($text === '') {
		return false;
	}
	$long = ip2long($ip);
	if ($long === false) {
		return false;
	}
	$long = $long & 0xFFFFFFFF;
	static $parsed = array();
	$ck = strlen($text) . ':' . crc32($text);
	if (!isset($parsed[$ck])) {
		$parsed[$ck] = array();
		foreach (explode("\n", trim($text)) as $line) {
			$p = explode(' ', $line);
			if (count($p) == 2) {
				$parsed[$ck][] = array((int)$p[0], (int)$p[1]);
			}
		}
	}
	$ranges = $parsed[$ck];
	$lo = 0;
	$hi = count($ranges) - 1;
	while ($lo <= $hi) {
		$mid = ($lo + $hi) >> 1;
		if ($long < $ranges[$mid][0]) {
			$hi = $mid - 1;
		} else if ($long > $ranges[$mid][1]) {
			$lo = $mid + 1;
		} else {
			return true;
		}
	}
	return false;
}

function vpnIPv6InList($ip, $text) {
	if ($text === '') {
		return false;
	}
	$bin = @inet_pton($ip);
	if ($bin === false || strlen($bin) != 16) {
		return false;
	}
	foreach (explode("\n", $text) as $entry) {
		$p = explode('/', $entry);
		if (count($p) != 2) {
			continue;
		}
		$net = @hex2bin($p[0]);
		$bits = (int)$p[1];
		if ($net === false || strlen($net) != 16) {
			continue;
		}
		$bytes = intdiv($bits, 8);
		if ($bytes > 0 && substr($bin, 0, $bytes) !== substr($net, 0, $bytes)) {
			continue;
		}
		$rest = $bits % 8;
		if ($rest > 0) {
			$mask = (0xFF << (8 - $rest)) & 0xFF;
			if ((ord($bin[$bytes]) & $mask) !== (ord($net[$bytes]) & $mask)) {
				continue;
			}
		}
		return true;
	}
	return false;
}

function vpnInList($ip, $key) {
	static $texts = array();
	$v6 = strpos($ip, ':') !== false;
	$k = $key . ($v6 ? '6' : '4');
	if (!isset($texts[$k])) {
		$texts[$k] = (string)storeSettingGet('vpn_' . $key . '_v' . ($v6 ? '6' : '4'), '');
	}
	return $v6 ? vpnIPv6InList($ip, $texts[$k]) : vpnIPv4InList($ip, $texts[$k]);
}

// ---------- optional API (proxycheck.io) with a per-IP cache ----------

function vpnCacheTable() {
	return storeTable('vpncache');
}

function vpnApiCheck($ip) {
	$key = (string)schanOpt('SCHAN_VPN_APIKEY', '');
	if ($key === '' || !storeSupported()) {
		return false;
	}
	storeEnsure();
	storeQuery("CREATE TABLE IF NOT EXISTS `" . vpnCacheTable() . "` (
		`ip` VARCHAR(45) NOT NULL,
		`flagged` TINYINT(1) NOT NULL DEFAULT 0,
		`checked` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`ip`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	$ttl = 7 * 86400;
	$row = storeRow("SELECT `flagged`, `checked` FROM `" . vpnCacheTable() . "` WHERE `ip` = '" . storeEsc($ip) . "' LIMIT 1");
	if ($row !== null && time() - (int)$row['checked'] < $ttl) {
		return (int)$row['flagged'] === 1;
	}

	$body = vpnHttpGet('https://proxycheck.io/v2/' . rawurlencode($ip) . '?key=' . rawurlencode($key) . '&vpn=1', 4, 65536);
	$data = $body === '' ? null : json_decode($body, true);
	if (!is_array($data) || !isset($data['status']) || !in_array($data['status'], array('ok', 'warning'), true) || !isset($data[$ip]['proxy'])) {
		return false; // no answer, treat as not detected and do not cache
	}
	$flagged = strtolower((string)$data[$ip]['proxy']) === 'yes';
	storeQuery("INSERT INTO `" . vpnCacheTable() . "` (`ip`, `flagged`, `checked`) VALUES ('" . storeEsc($ip) . "', " . ($flagged ? 1 : 0) . ", " . time() . ") ON DUPLICATE KEY UPDATE `flagged` = VALUES(`flagged`), `checked` = VALUES(`checked`)");
	return $flagged;
}

// ---------- public ----------

// '' (not detected), 'tor' or 'vpn'
function vpnDetect($ip, $use_api = true) {
	static $cache = array();
	$ip = trim((string)$ip);
	$ck = $ip . ($use_api ? '|a' : '|n');
	if (isset($cache[$ck])) {
		return $cache[$ck];
	}
	$cache[$ck] = '';
	if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
		return '';
	}
	try {
		// nothing downloaded yet (first post after install/update): fetch now, with short timeouts, so this very
		// post is checked. Later refreshes run after the visitor already got their answer.
		$m = vpnMeta();
		if (!isset($m['tor_ts']) && !isset($m['vpn_ts']) && !isset($m['tor6_ts'])) {
			vpnRefreshLists(8);
		}
		vpnScheduleRefresh();
		$v6 = strpos($ip, ':') !== false;
		if (vpnInList($ip, $v6 ? 'tor6' : 'tor') || ($v6 && vpnInList($ip, 'tor'))) {
			return $cache[$ck] = 'tor';
		}
		if (vpnInList($ip, $v6 ? 'vpn6' : 'vpn') || ($v6 && vpnInList($ip, 'vpn'))) {
			return $cache[$ck] = 'vpn';
		}
		if ((string)schanOpt('SCHAN_VPN_DATACENTER_URL', '') !== '' && vpnInList($ip, 'dc')) {
			return $cache[$ck] = 'vpn';
		}
		if ($use_api && vpnApiCheck($ip)) {
			return $cache[$ck] = 'vpn';
		}
	} catch (Throwable $e) {
		// never stop a post because of this
	}
	return $cache[$ck];
}

// marker to put in the name block of a new post ('' when not detected or turned off)
function vpnMarkerForPost() {
	if (!schanOpt('SCHAN_VPNCHECK', true)) {
		return '';
	}
	return vpnDetect(remoteAddress()) !== '' ? '<!--vpn-->' : '';
}

// swaps the marker in a name block for the label
function vpnRender($nameblock) {
	if (strpos($nameblock, '<!--vpn-->') === false) {
		return $nameblock;
	}
	$label = schanOpt('SCHAN_VPN_LABEL', true) ? ' <span class="vpn">[VPN]</span>' : '';
	return str_replace('<!--vpn-->', $label, $nameblock);
}

// ---------- staff page: Manage -> VPN check ----------

function vpnStatusPage() {
	$h = function ($v) {
		return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
	};
	$out = '';
	if (!empty($_POST['vpn_refresh'])) {
		$meta = vpnMeta();
		foreach (array('tor', 'tor6', 'vpn', 'vpn6', 'dc') as $k) {
			unset($meta[$k . '_try'], $meta[$k . '_ts']);
		}
		storeJsonSet('vpn_meta', $meta);
		vpnRefreshLists(25);
		$out .= manageInfo('Lists downloaded again, see the status below.');
	}
	if (!empty($_POST['vpn_backfill'])) {
		$rows = storeRows("SELECT `id`, `ip`, `nameblock` FROM `" . SCHAN_DBPOSTS . "` WHERE `nameblock` NOT LIKE '%<!--vpn-->%' ORDER BY `id` DESC LIMIT 20000");
		$marked = 0;
		foreach ($rows as $row) {
			if (strpos($row['nameblock'], 'class="postername"') === false || vpnStaffTag($row['ip']) === '') {
				continue;
			}
			$nb = preg_replace('#^((?:<a [^>]*>)?<span class="postername">.*?</span>(?:<span class="postertrip">.*?</span>)?(?:</a>)?)#s', '$1<!--vpn-->', $row['nameblock'], 1);
			if (!is_string($nb) || $nb === $row['nameblock']) {
				continue;
			}
			if (storeQuery("UPDATE `" . SCHAN_DBPOSTS . "` SET `nameblock` = '" . storeEsc($nb) . "' WHERE `id` = " . (int)$row['id'])) {
				$marked++;
			}
		}
		$out .= manageInfo('Marked ' . $marked . ' existing post(s). Run <a href="?rebuildall">Rebuild all</a> so the public pages show the label.');
	}
	$meta = vpnMeta();
	$seen = remoteAddress();
	$test = (isset($_POST['vpn_ip']) && is_string($_POST['vpn_ip']) && trim($_POST['vpn_ip']) !== '') ? trim($_POST['vpn_ip']) : $seen;

	$rows = '';
	foreach (array('tor' => 'Tor exit nodes (IPv4)', 'tor6' => 'Tor exit nodes (IPv6)', 'vpn' => 'VPN ranges (IPv4)', 'vpn6' => 'VPN ranges (IPv6)', 'dc' => 'Datacenter ranges (off unless set)') as $k => $label) {
		$ts = isset($meta[$k . '_ts']) ? date('Y-m-d H:i:s', (int)$meta[$k . '_ts']) . ' UTC' : 'never';
		$tr = isset($meta[$k . '_try']) ? date('Y-m-d H:i:s', (int)$meta[$k . '_try']) . ' UTC' : 'never';
		$rows .= '<tr><td>' . $h($label) . '</td><td>' . $h(isset($meta[$k . '_count']) ? $meta[$k . '_count'] : 0) . '</td><td>' . $h($ts) . '</td><td>' . $h($tr) . '</td><td>' . $h(isset($meta[$k . '_err']) ? $meta[$k . '_err'] : '') . '</td></tr>';
	}

	$result = '';
	if (!filter_var($test, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
		$result = 'Not a public IP address, so it is never checked.';
	} else {
		$t6 = strpos($test, ':') !== false;
		$in_tor = vpnInList($test, 'tor') || ($t6 && vpnInList($test, 'tor6'));
		$in_vpn = vpnInList($test, 'vpn') || ($t6 && vpnInList($test, 'vpn6'));
		$in_dc = (string)schanOpt('SCHAN_VPN_DATACENTER_URL', '') !== '' && vpnInList($test, 'dc');
		$api = (string)schanOpt('SCHAN_VPN_APIKEY', '') !== '' ? (vpnApiCheck($test) ? 'flagged' : 'not flagged') : 'off';
		$result = 'Tor list: ' . ($in_tor ? '<b>match</b>' : 'no match') . ' &middot; VPN list: ' . ($in_vpn ? '<b>match</b>' : 'no match')
			. ' &middot; datacenter list: ' . ($in_dc ? '<b>match</b>' : 'no match') . ' &middot; proxycheck.io: ' . $h($api)
			. '<br>A post from this address would get: <b>' . ($in_tor || $in_vpn || $in_dc || $api === 'flagged' ? '[VPN]' : 'no label') . '</b>';
	}

	$out .= '<fieldset><legend>VPN / Tor check</legend>'
		. '<p>Detection on: <b>' . (schanOpt('SCHAN_VPNCHECK', true) ? 'yes' : 'no') . '</b> &middot; label shown: <b>' . (schanOpt('SCHAN_VPN_LABEL', true) ? 'yes' : 'no') . '</b>'
		. ' &middot; Cloudflare mode: <b>' . (schanOpt('SCHAN_CLOUDFLARE', false) ? 'on' : 'off') . '</b></p>'
		. '<p>The address this server sees for you: <b>' . $h($seen) . '</b> (REMOTE_ADDR: ' . $h(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '') . ')'
		. '<br>If that is not your real public IP (it is a proxy / Cloudflare address), posts are checked against the wrong address.</p>'
		. '<table border="1" cellpadding="4"><tr><th>List</th><th>Entries</th><th>Last downloaded</th><th>Last tried</th><th>Last error</th></tr>' . $rows . '</table>'
		. '<form method="post" action="?vpncheck" style="margin:8px 0;"><input type="hidden" name="vpn_refresh" value="1"><input type="submit" value="Download the lists now" class="managebutton"></form>'
		. '<form method="post" action="?vpncheck" style="margin:8px 0;"><input type="hidden" name="vpn_backfill" value="1"><input type="submit" value="Label existing posts from Tor / VPN IPs" class="managebutton"> <small>(only posts whose real IP was recorded can be checked)</small></form>'
		. '<form method="post" action="?vpncheck"><b>Test an IP:</b> <input type="text" name="vpn_ip" value="' . $h($test) . '" size="40"> <input type="submit" value="Check" class="managebutton"></form>'
		. '<p>' . $result . '</p>'
		. '<p>Blocking: Tor <b>' . (schanOpt('SCHAN_VPN_BLOCK_TOR', false) ? 'on' : 'off') . '</b> &middot; VPN <b>' . (schanOpt('SCHAN_VPN_BLOCK_VPN', false) ? 'on' : 'off') . '</b> (set <code>SCHAN_VPN_BLOCK_TOR</code> / <code>SCHAN_VPN_BLOCK_VPN</code> in inc/instance_config.php)</p>'
		. '<p><small>Only new posts get the marker. Staff posts (the staff post form) are never marked.</small></p>'
		. '</fieldset>';
	return $out;
}

// ---------- blocking ----------

// refuses the post of a Tor / VPN poster when SCHAN_VPN_BLOCK_TOR / SCHAN_VPN_BLOCK_VPN are on (staff and trusted IPs are exempt)
function vpnBlockCheck() {
	$block_tor = (bool)schanOpt('SCHAN_VPN_BLOCK_TOR', false);
	$block_vpn = (bool)schanOpt('SCHAN_VPN_BLOCK_VPN', false);
	if (!$block_tor && !$block_vpn) {
		return;
	}
	$ip = remoteAddress();
	$kind = vpnDetect($ip);
	if ($kind === '' || ($kind === 'tor' && !$block_tor) || ($kind === 'vpn' && !$block_vpn)) {
		return;
	}
	$board = isset($GLOBALS['active_board']) ? $GLOBALS['active_board'] : '';
	if ($board !== '' && function_exists('trustedIPCheck') && trustedIPCheck($board, $ip)) {
		return;
	}
	fancyDie($kind === 'tor'
		? __('Posting through Tor is not allowed here.')
		: __('Posting through a VPN or proxy is not allowed here.'));
}

// live tag for the IP shown next to a post in the staff view (checks the lists now, does not need the stored marker)
function vpnStaffTag($stored) {
	$real = function_exists('ipMapReveal') ? ipMapReveal($stored) : (string)$stored;
	if ($real === '' || @inet_pton($real) === false) {
		return '';
	}
	$kind = vpnDetect($real, false);
	return $kind === '' ? '' : ' <b>[' . ($kind === 'tor' ? 'Tor' : 'VPN') . ']</b>';
}
