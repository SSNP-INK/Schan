<?php
/*
 * mod.php is the whole staff area, replaces imgboard.php?manage
 *
 *   mod.php                     login, dashboard, every manage page (bans, reports, boards...)
 *   mod.php/<board>/            the board as visitors see it, with mod links on every post
 *   mod.php/<board>/2.html      page 2
 *   mod.php/<board>/res/5.html  thread 5
 *   mod.php/bans.html           a panel page (bans, reports, boards, config, ...), the address is just the page
 *   mod.php/accounts/3.html     a page with a value (here the account with id 3)
 *
 * the board a panel page works on is not in the address, it is remembered in a cookie when you open a board
 * (mod.php/b/). mod.php/b/bans.html switches to board b and then goes to mod.php/bans.html
 *
 * "?manage" never shows in the address bar. a request to mod.php with a query string (or a form post)
 * is a panel page (mod.php?board=b&bans, mod.php/b/?board=b&reports ...), the plain board address
 * (mod.php/b/, mod.php/b/2.html, mod.php/b/res/5.html) is the moderated board view
 *
 * the board page has the staff post form instead of the public one, log in with your normal staff account
 * imgboard.php does the actual work, this file only reads the board and page from the address
 * old imgboard.php?manage... addresses redirect here
 */

// the staff panel pages. each one is its own address: mod.php/bans.html, mod.php/reports.html ...
// the page name is also the GET parameter imgboard.php looks for, mod.php/bans.html = the old ?bans
function schanModPanelPages() {
	return array('accounts', 'boards', 'config', 'bans', 'keywords', 'countries', 'pages', 'home', 'extensions',
		'emoji', 'import', 'dbmigrate', 'dashboard', 'modlog', 'reports', 'rebuildall', 'changepassword', 'staffpost',
		'pending', 'edit', 'capcodes', 'vpncheck');
}

// extra values that can follow a page's own value in the address, in order: array('page' => array('name1', 'name2')),
// mod.php/page/value/extra1.html = ?page=value&name1=extra1. No page needs any right now
function schanModPanelExtras() {
	return array();
}

// a value that can stand in an address as it is
function schanModPlainValue($v) {
	return (bool)preg_match('/^[A-Za-z0-9_.:-]{1,200}$/', (string)$v) && !preg_match('/\.html$/i', (string)$v);
}

// the board the staff panel works on. It is not in the address: it is remembered in a cookie, set by opening a
// board (mod.php/b/) and used by every panel page
function schanModBoardCookie() {
	$b = isset($_COOKIE['schan_modboard']) ? strtolower((string)$_COOKIE['schan_modboard']) : '';
	return preg_match('/^[a-z0-9_-]{1,64}$/', $b) ? $b : '';
}

function schanModRememberBoard($board) {
	$board = strtolower((string)$board);
	if (!preg_match('/^[a-z0-9_-]{1,64}$/', $board) || schanModBoardCookie() === $board || headers_sent()) {
		return;
	}
	$https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
	setcookie('schan_modboard', $board, array('expires' => time() + 86400 * 90, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'));
	$_COOKIE['schan_modboard'] = $board;
}

// "?board=b&bans=1.2.3.4&lift=3" -> "<root>/mod.php/bans/1.2.3.4.html?lift=3", null if the query is not a panel page.
// $qs is a raw query string without the "?". The board is left out of the address when it is the board the panel
// is on; a link to another board goes through mod.php/<board>/<page>.html, which switches and then drops the board.
// $board_out gets the board the link is about ('' = none named)
function schanModPanelURL($qs, $path_board = '', &$board_out = null) {
	$pages = schanModPanelPages();
	$extras = schanModPanelExtras();
	$board = $path_board;
	$page = null;
	$page_value = '';
	$rest = array();
	$tokens = $qs === '' ? array() : explode('&', $qs);
	foreach ($tokens as $tok) {
		if ($tok === '') {
			continue;
		}
		$eq = strpos($tok, '=');
		$name = rawurldecode($eq === false ? $tok : substr($tok, 0, $eq));
		$value = $eq === false ? '' : rawurldecode(substr($tok, $eq + 1));
		if ($name === 'board') {
			$b = strtolower($value);
			if ($b === '') {
				continue;
			}
			if (!preg_match('/^[a-z0-9_-]{1,64}$/', $b)) {
				return null;
			}
			$board = $b;
			continue;
		}
		if ($name === 'manage' && $value === '') {
			continue;
		}
		if ($name === 'logout') {
			return null;
		}
		if ($page === null && in_array($name, $pages, true)) {
			$page = $name;
			$page_value = $value;
			continue;
		}
		$rest[] = array($name, $value, $tok);
	}
	if ($page === null) {
		return null;
	}
	$board_out = $board;

	$segs = array($page);
	$used = array();
	if ($page_value !== '') {
		if (schanModPlainValue($page_value)) {
			$segs[] = $page_value;
			if (isset($extras[$page])) {
				foreach ($extras[$page] as $extra) {
					$found = false;
					foreach ($rest as $i => $r) {
						if ($r[0] === $extra && schanModPlainValue($r[1])) {
							$segs[] = $r[1];
							$used[$i] = true;
							$found = true;
							break;
						}
					}
					if (!$found) {
						break;
					}
				}
			}
		} else {
			array_unshift($rest, array($page, $page_value, rawurlencode($page) . '=' . rawurlencode($page_value)));
		}
	}
	$query = array();
	foreach ($rest as $i => $r) {
		if (empty($used[$i])) {
			$query[] = $r[2];
		}
	}

	$root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
	$url = $root . '/' . basename(__FILE__);
	if ($board !== '' && $board !== schanModBoardCookie()) {
		$url .= '/' . rawurlencode($board);
	}
	$url .= '/' . implode('/', array_map('rawurlencode', $segs)) . '.html';
	return $url . ($query ? '?' . implode('&', $query) : '');
}

// links and forms of the panel point at ?board=b&bans, send them to mod.php/bans.html instead
function schanModPanelLinks($html) {
	return preg_replace_callback('~(<a\b[^>]*?\shref=|<form\b[^>]*?\saction=|<option\b[^>]*?\svalue=)(["\'])(\?.*?)\2~is', function ($m) {
		$to = schanModPanelURL(substr(html_entity_decode($m[3], ENT_QUOTES, 'UTF-8'), 1));
		return $to === null ? $m[0] : $m[1] . $m[2] . htmlentities($to, ENT_QUOTES) . $m[2];
	}, $html);
}

chdir(__DIR__);

$schan_mod_path = '';
if (isset($_SERVER['PATH_INFO']) && $_SERVER['PATH_INFO'] !== '') {
	$schan_mod_path = $_SERVER['PATH_INFO'];
} else if (isset($_SERVER['REQUEST_URI'])) {
	// no PATH_INFO on this server, take whatever follows "mod.php/"
	$uri = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
	$marker = '/' . basename(__FILE__) . '/';
	$pos = strpos($uri, $marker);
	if ($pos !== false) {
		$schan_mod_path = substr($uri, $pos + strlen($marker) - 1);
	}
}

$schan_mod_parts = array_values(array_filter(explode('/', $schan_mod_path), 'strlen'));

// panel pages: mod.php/bans.html, mod.php/accounts/3.html ...
// the first part is the page, the rest are its values (the page name becomes the GET parameter the manage code looks for).
// mod.php/<board>/bans.html switches the panel to that board and redirects to mod.php/bans.html
$schan_mod_page = '';
$schan_mod_switch = '';
$schan_mod_clean = '';
if (!empty($schan_mod_parts) && preg_match('/\.html$/i', end($schan_mod_parts))) {
	$schan_off = -1;
	$schan_pages = schanModPanelPages();
	$schan_name = function ($p) {
		return strtolower(preg_replace('/\.html$/i', '', rawurldecode($p)));
	};
	if (in_array($schan_name($schan_mod_parts[0]), $schan_pages, true)) {
		$schan_off = 0;
	} else if (count($schan_mod_parts) >= 2 && preg_match('/^[a-z0-9_-]{1,64}$/i', $schan_mod_parts[0]) && in_array($schan_name($schan_mod_parts[1]), $schan_pages, true)) {
		$schan_off = 1;
	}
	if ($schan_off >= 0) {
		$schan_seg = array();
		foreach (array_slice($schan_mod_parts, $schan_off) as $schan_p) {
			$schan_seg[] = preg_replace('/\.html$/i', '', rawurldecode($schan_p));
		}
		$schan_seg[0] = strtolower($schan_seg[0]);
		$schan_extras = schanModPanelExtras();
		$schan_vals = array_slice($schan_seg, 1);
		$schan_max = 1 + (isset($schan_extras[$schan_seg[0]]) ? count($schan_extras[$schan_seg[0]]) : 0);
		if (count($schan_vals) <= $schan_max) {
			$schan_mod_page = $schan_seg[0];
			if (!isset($_GET[$schan_mod_page])) {
				$_GET[$schan_mod_page] = isset($schan_vals[0]) ? $schan_vals[0] : '';
			}
			for ($schan_i = 1; $schan_i < count($schan_vals); $schan_i++) {
				$schan_key = $schan_extras[$schan_mod_page][$schan_i - 1];
				if (!isset($_GET[$schan_key])) {
					$_GET[$schan_key] = $schan_vals[$schan_i];
				}
			}
			if ($schan_off === 1) {
				$schan_mod_switch = strtolower($schan_mod_parts[0]);
				$schan_mod_clean = '/' . implode('/', array_map('rawurlencode', array_map('rawurldecode', array_slice($schan_mod_parts, 1))));
			}
			$schan_mod_parts = array();
		}
	}
}
$schan_mod_board = isset($schan_mod_parts[0]) ? strtolower(rawurldecode($schan_mod_parts[0])) : '';

// moderated pages live at mod.php/<board>/..., so relative urls in their scripts and forms
// ("imgboard.php?preview=5", "../imgboard.php?posts=...", the delete form) land on mod.php/<board>/imgboard.php
// pass those to imgboard.php as normal public requests so hover previews, live updates and deleting work here too
if (!empty($schan_mod_parts) && strtolower(end($schan_mod_parts)) === 'imgboard.php') {
	if (!isset($_GET['board']) && count($schan_mod_parts) > 1 && preg_match('/^[a-z0-9_-]{1,64}$/', $schan_mod_board)) {
		$_GET['board'] = $schan_mod_board;
	}
	require __DIR__ . '/imgboard.php';
	exit;
}

// keep "manage" out of the address bar: a GET like mod.php?manage&board=b&keywords (old bookmark, or a
// link that still adds it) redirects to mod.php?board=b&keywords. "?manage=KEY" with a value is left alone
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['manage']) && $_GET['manage'] === '') {
	$schan_q = $_GET;
	unset($schan_q['manage']);
	$schan_uri_path = (string)parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
	$schan_self_pos = strpos($schan_uri_path, '/' . basename(__FILE__) . '/');
	if (!$schan_q && $schan_self_pos !== false && preg_match('/^[a-z0-9_-]{1,64}$/', $schan_mod_board)) {
		// mod.php/<board>/?manage alone = that board's dashboard
		$schan_q = array('board' => $schan_mod_board);
		$schan_uri_path = substr($schan_uri_path, 0, $schan_self_pos + strlen(basename(__FILE__)) + 1);
	}
	header('Location: ' . $schan_uri_path . ($schan_q ? '?' . http_build_query($schan_q) : ''));
	exit;
}

// a board named in the address of a panel page (mod.php/b/bans.html) is a switch: remember the board, then
// go to the same page without it
if ($schan_mod_switch !== '' && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
	schanModRememberBoard($schan_mod_switch);
	$schan_root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
	$schan_qs = isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
	header('Location: ' . $schan_root . '/' . basename(__FILE__) . $schan_mod_clean . ($schan_qs !== '' ? '?' . $schan_qs : ''));
	exit;
}

// old panel addresses (mod.php?board=b&bans, mod.php/b/?bans=1.2.3.4) redirect to mod.php/bans.html,
// mod.php/bans/1.2.3.4.html. The board is remembered instead of staying in the address
if ($schan_mod_page === '' && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET'
	&& isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '') {
	$schan_mod_from = '';
	if (schanModPanelURL($_SERVER['QUERY_STRING'], $schan_mod_board, $schan_mod_from) !== null) {
		if ($schan_mod_from !== '') {
			schanModRememberBoard($schan_mod_from);
		}
		header('Location: ' . schanModPanelURL($_SERVER['QUERY_STRING'], $schan_mod_board));
		exit;
	}
}

// board links in staff pages: anything pointing at a board's front page (/b/, /b/index.html, b/, ../b/,
// or the full address) becomes mod.php/b/ so staff stay in mod.php. covers the board bar and every
// other board link. threads, files, other pages and the overboard are left alone
function schanModBoardLinks($html) {
	if (!function_exists('allBoards') || !function_exists('installRootURL') || !function_exists('modBoardURL')) {
		return $html;
	}

	$slugs = array();
	foreach (allBoards() as $b) {
		$slug = strtolower(is_array($b) ? (isset($b['slug']) ? $b['slug'] : '') : (string)$b);
		if ($slug === '' || !preg_match('/^[a-z0-9_-]{1,64}$/', $slug)) {
			continue;
		}
		if (defined('SCHAN_OVERBOARD') && $slug === strtolower(SCHAN_OVERBOARD)) {
			continue;
		}
		$slugs[$slug] = true;
	}
	if (!$slugs) {
		return $html;
	}

	$root = installRootURL();
	$req_path = (string)parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
	$base_dir = substr($req_path, -1) === '/' ? $req_path : (rtrim(dirname($req_path), '/') . '/');
	$host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
	$index = defined('SCHAN_INDEX') ? preg_quote(SCHAN_INDEX, '#') : 'index\.html';

	$convert = function ($href) use ($slugs, $root, $base_dir, $host, $index) {
		$href = html_entity_decode(trim($href), ENT_QUOTES, 'UTF-8');
		if ($href === '' || strpbrk($href, '?#') !== false) {
			return null;
		}
		if (preg_match('#^https?://([^/]+)(/.*)?$#i', $href, $m)) {
			if (strtolower($m[1]) !== $host) {
				return null;
			}
			$path = isset($m[2]) && $m[2] !== '' ? $m[2] : '/';
		} else if (preg_match('#^(//|[a-z][a-z0-9+.-]*:)#i', $href)) {
			return null;
		} else if ($href[0] === '/') {
			$path = $href;
		} else {
			$path = $base_dir . $href;
		}

		$out = array();
		foreach (explode('/', $path) as $seg) {
			if ($seg === '..') {
				if (count($out) > 1) {
					array_pop($out);
				}
			} else if ($seg !== '.') {
				$out[] = $seg;
			}
		}
		$path = implode('/', $out);

		if ($root !== '' && strpos($path, $root . '/') !== 0) {
			return null;
		}
		$rest = substr($path, strlen($root) + 1);
		if (!preg_match('#^([a-z0-9_-]{1,64})(?:/(?:' . $index . ')?)?$#i', $rest, $m)) {
			return null;
		}
		$slug = strtolower($m[1]);
		return isset($slugs[$slug]) ? modBoardURL($slug) : null;
	};

	return preg_replace_callback('~(<a\b[^>]*?\shref=|<option\b[^>]*?\svalue=)(["\'])(.*?)\2~is', function ($m) use ($convert) {
		$to = $convert($m[3]);
		return $to === null ? $m[0] : $m[1] . $m[2] . htmlentities($to, ENT_QUOTES) . $m[2];
	}, $html);
}

// panel pages are built with "?manage&..." links, strip "manage" from every link on the way out so the
// address bar only shows mod.php ("?manage=KEY" with a value stays)
ob_start(function ($html) {
	$html = preg_replace('~\?manage=?(?=["\'&])(?:&amp;|&)?~', '?', $html);
	try {
		return schanModPanelLinks(schanModBoardLinks($html));
	} catch (Throwable $e) {
		return $html;
	}
});
// imgboard.php closes every output buffer when it starts, this tells it to keep the one above
define('SCHAN_MODBUFFER_LEVEL', ob_get_level());

$schan_mod_query = isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
$schan_mod_is_post = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';

if (!preg_match('/^[a-z0-9_-]{1,64}$/', $schan_mod_board)) {
	if ($schan_mod_board !== '') {
		// not a board name after mod.php/, back to the plain address
		$root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
		header('Location: ' . $root . '/mod.php');
		exit;
	}

	// no board in the address, so mod.php itself is the manage panel, on the board it was last opened for
	define('SCHAN_MODHOME', true);
	if (!isset($_GET['manage'])) {
		$_GET['manage'] = '';
	}
	if ($schan_mod_switch !== '') {
		$_GET['board'] = $schan_mod_switch;
		schanModRememberBoard($schan_mod_switch);
	} else if (isset($_GET['board']) && is_string($_GET['board']) && preg_match('/^[a-z0-9_-]{1,64}$/i', $_GET['board'])) {
		schanModRememberBoard($_GET['board']);
	} else if (schanModBoardCookie() !== '') {
		$_GET['board'] = schanModBoardCookie();
	}
	require __DIR__ . '/imgboard.php';
	exit;
}

$_GET['board'] = $schan_mod_board;
schanModRememberBoard($schan_mod_board);
$schan_mod_rest = array_slice($schan_mod_parts, 1);
if (isset($schan_mod_rest[0]) && $schan_mod_rest[0] === 'ip' && isset($schan_mod_rest[1]) && !isset($schan_mod_rest[2])) {
	// mod.php/<board>/ip/<ip>.html: every post by that IP
	$_GET['mip'] = preg_replace('/\.html$/i', '', rawurldecode($schan_mod_rest[1]));
} else if (isset($schan_mod_rest[0]) && $schan_mod_rest[0] === 'res' && isset($schan_mod_rest[1]) && ctype_digit(preg_replace('/\.html$/', '', $schan_mod_rest[1]))) {
	$_GET['mthread'] = (int)preg_replace('/\.html$/', '', $schan_mod_rest[1]);
} else if (isset($schan_mod_rest[0]) && ctype_digit(preg_replace('/\.html$/', '', $schan_mod_rest[0]))) {
	$_GET['mpage'] = (int)preg_replace('/\.html$/', '', $schan_mod_rest[0]);
}

// query string or form post = panel page, imgboard.php runs those through the manage code
if ($schan_mod_query !== '' || $schan_mod_is_post || $schan_mod_page !== '') {
	if (!isset($_GET['manage'])) {
		$_GET['manage'] = '';
	}
}

define('SCHAN_MODVIEW', true);
$GLOBALS['schan_modboard_requested'] = $schan_mod_board;

require __DIR__ . '/imgboard.php';
