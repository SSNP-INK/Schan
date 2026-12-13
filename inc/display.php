<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// random banner from static/banners, click it to swap

function bannerListJSON() {
	static $cached = null;
	if ($cached !== null) {
		return $cached;
	}

	$dir = SCHAN_ROOT_DIR . '/static/banners';
	$exts = array('png', 'jpg', 'jpeg', 'gif', 'webp', 'avif');
	$urls = array();

	if (is_dir($dir) && ($h = @opendir($dir))) {
		while (($f = readdir($h)) !== false) {
			$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
			if (is_file($dir . '/' . $f) && in_array($ext, $exts, true)) {
				$urls[] = installRootURL() . '/static/banners/' . rawurlencode($f);
			}
		}
		closedir($h);
	}

	$cached = json_encode($urls, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	return $cached;
}

function bannerHTML() {
	$json = bannerListJSON();
	if ($json === '[]') {
		return '';
	}

	static $n = 0;
	$id = 'boardbanner' . (++$n);

	return schanTemplate('banner/bannerHTML', array('id' => $id, 'json' => $json));
}

// head, board header, stylesheets, footer


function pageHeader($render_board = null) {
	if ($render_board === null) {
		$render_board = current_board();
	}
	$board_row = currentBoardRow($render_board);

	$parts = array();

	$slug = isset($board_row['slug']) ? trim($board_row['slug']) : '';
	if ($slug === '') {
		$slug = $render_board;
	}
	if ($slug !== '') {
		$parts[] = $slug;
	}

	$btitle = isset($board_row['title']) ? trim($board_row['title']) : '';
	if ($btitle !== '') {
		$parts[] = $btitle;
	}

	$bdesc = isset($board_row['desc']) ? trim($board_row['desc']) : '';
	if ($bdesc !== '') {
		$parts[] = $bdesc;
	}

	if (empty($parts)) {
		$title = schanOpt('SCHAN_SITENAME', 'Schan');
	} else {
		$title = implode(' - ', $parts);
	}

	$js_captcha = '';
	if (SCHAN_CAPTCHA === 'hcaptcha' || SCHAN_REPLYCAPTCHA === 'hcaptcha' || SCHAN_MANAGECAPTCHA === 'hcaptcha') {
		$js_captcha .= '<script src="https://www.hcaptcha.com/1/api.js" async defer></script>';
	}
	if (SCHAN_CAPTCHA === 'recaptcha' || SCHAN_REPLYCAPTCHA === 'recaptcha' || SCHAN_MANAGECAPTCHA === 'recaptcha') {
		$js_captcha .= '<script src="https://www.google.com/recaptcha/api.js" async defer></script>';
	}

	$stylesheets = pageStylesheets($render_board);

	$install_root = installRootURL();
	$favicon = schanOpt('SCHAN_FAVICON', '') !== '' ? SCHAN_FAVICON : $install_root . '/favicon.ico';
	$jquery = $install_root . '/js/jquery.js';
	$schanjs = $install_root . '/js/schan.js?v=' . (int)@filemtime(SCHAN_ROOT_DIR . '/js/schan.js');

	$board_js  = 'var currentBoard = ' . json_encode($render_board) . ';';
	$board_js .= "\n" . 'var overboardSlug = ' . json_encode(defined('SCHAN_OVERBOARD') ? SCHAN_OVERBOARD : '') . ';';
	$board_js .= "\n" . 'var schanRoot = ' . json_encode($install_root) . ';';
	$board_js .= "\n" . 'var schanServerTZ = ' . (int)date('Z') . ';';
	$board_js .= "\n" . 'var schanDefaults = ' . json_encode(array('hover' => (bool)schanOpt('SCHAN_HOVERDEFAULT', true))) . ';';

	$nocache_meta = '';
	if (schanOpt('SCHAN_NOCACHE', true)) {
		$nocache_meta = '<meta http-equiv="cache-control" content="max-age=0">' . "\n\t\t"
			. '<meta http-equiv="cache-control" content="no-cache">' . "\n\t\t"
			. '<meta http-equiv="expires" content="0">' . "\n\t\t"
			. '<meta http-equiv="expires" content="Tue, 01 Jan 1980 1:00:00 GMT">' . "\n\t\t"
			. '<meta http-equiv="pragma" content="no-cache">';
	}
	$text_css = '.unkfunc, .greentext { color: ' . schanOpt('SCHAN_GREENTEXT', '#789922') . ' !important; }' . "\n\t\t"
		. '.orangetext { color: ' . schanOpt('SCHAN_ORANGETEXT', '#e08a00') . ' !important; }' . "\n\t\t"
		. '.bluetext { color: ' . schanOpt('SCHAN_BLUETEXT', '#3b7dd8') . ' !important; }' . "\n\t\t"
		. '.quotebtn { text-decoration: none; }' . "\n\t\t"
		. schanOpt('SCHAN_CUSTOMCSS', '');
	$head_extra = schanOpt('SCHAN_HEADEXTRA', '');
	$ruffle_js = '';
	if (schanOpt('SCHAN_RUFFLE', true)) {
		$ruffle_js = '<script src="' . htmlentities(schanOpt('SCHAN_RUFFLEURL', 'https://unpkg.com/@ruffle-rs/ruffle'), ENT_QUOTES) . '"></script>';
	}

	$poll_js = function_exists('pollJS') ? pollJS() : '';

	return schanTemplate('header/pageHeader', array('nocache_meta' => $nocache_meta, 'title' => $title, 'favicon' => $favicon, 'stylesheets' => $stylesheets, 'text_css' => $text_css, 'head_extra' => $head_extra, 'board_js' => $board_js, 'jquery' => $jquery, 'schanjs' => $schanjs, 'ruffle_js' => $ruffle_js, 'poll_js' => $poll_js, 'js_captcha' => $js_captcha));
}

function boardHeaderHTML($board = null) {
	if (!empty($GLOBALS['schan_hide_header'])) {
		return '';
	}
	$board_row = currentBoardRow($board);

	$slug  = isset($board_row['slug'])  && $board_row['slug']  !== '' ? $board_row['slug']  : ($board === null ? current_board() : $board);
	$title = isset($board_row['title']) ? trim($board_row['title']) : '';
	$desc  = isset($board_row['desc'])  ? trim($board_row['desc'])  : '';
	$logo  = isset($board_row['logo'])  ? trim($board_row['logo'])  : '';

	$html = '';
	// banner first, the board header goes under it
	if (empty($GLOBALS['schan_no_banner'])) {
		$html .= bannerHTML();
	}
	if ($logo !== '') {
		$html .= $logo;
	}

	// board header: <header><h1>/b/ - Title</h1><div class="subtitle">description</div></header>
	$h1 = '';
	if ($slug !== '') {
		$h1 .= '<span class="boardslug">/' . htmlentities($slug) . '/</span>';
	}
	if ($title !== '') {
		$h1 .= ($h1 !== '' ? ' - ' : '') . '<span class="boardtitle">' . htmlentities($title) . '</span>';
	}
	if ($h1 !== '' || $desc !== '') {
		$html .= '<header>';
		if ($h1 !== '') {
			$html .= '<h1>' . $h1 . '</h1>';
		}
		if ($desc !== '') {
			$html .= '<div class="subtitle boarddesc">' . formatAuthoredText(htmlentities($desc)) . '</div>';
		}
		$html .= '</header>';
	}

	return $html;
}
function pageStylesheets($render_board = null) {
	global $schan_stylesheets;

	if ($render_board === null) {
		$render_board = current_board();
	}

	$install_root = installRootURL();

	// ?v=<file time> so a changed stylesheet or font is fetched again instead of waiting out the browser cache
	$cssurl = function ($filename) use ($install_root) {
		$path = __DIR__ . '/../css/' . $filename . '.css';
		$v = is_file($path) ? filemtime($path) : 0;
		return $install_root . '/css/' . $filename . '.css' . ($v ? '?v=' . $v : '');
	};

	$default = SCHAN_DEFAULTSTYLE;
	if (!isset($schan_stylesheets[$default])) {
		reset($schan_stylesheets);
		$default = (string)key($schan_stylesheets);
	}

	// global.css (always on, holds the fonts) and ONE style link. The picker swaps that link in schanSetStyle()
	$return = '<link rel="stylesheet" type="text/css" href="' . htmlentities($cssurl('global'), ENT_QUOTES) . '">';
	// the theme link is written by the script below (it already knows the visitor's saved theme, so the page
	// never paints in the default theme first). Without javascript the default theme is linked here
	$noscript = '<noscript><link rel="stylesheet" type="text/css" href="' . htmlentities($cssurl($default), ENT_QUOTES) . '" id="mainStylesheet" data-style="' . htmlentities($default, ENT_QUOTES) . '"></noscript>';

	$styles = array();
	foreach ($schan_stylesheets as $filename => $title) {
		$styles[(string)$filename] = $cssurl($filename);
	}

	$return .= schanTemplate('header/pageStylesheets_return', array(
		'styles_json' => json_encode($styles, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
		'default_json' => json_encode((string)$default, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP),
	)) . $noscript;

	return $return;
}

function pageFooter() {
	$footer_html = schanOpt('SCHAN_FOOTER', 'Schan');
	return schanTemplate('header/pageFooter', array('footer_html' => $footer_html));
}

// board links bar at the top of every page
// outer array = rows (groups), inner array = links in that row
//   'label' => 'url'  -> link with explicit url
//   'label'           -> shorthand for '/<label>/'
//   'label' => '@catalog' | '@manage' | '@options'  -> built-in links, shown with your label
//   '@catalog' (bare)                                 -> built-in link with its default label
// built-in links are fixed wherever they appear: @catalog is always the overboard catalog,
// @manage always the panel, @options always the options window link. Everything else is
// rendered exactly as set in inc/instance_config.php ($config['boards']): the same set
// on every page, public, board and staff alike. ($special is ignored, kept for callers.)
// each row is shown in its own [ ], links within a row are separated by a slash
// add '@side' => 'right' to a row to put it on the far right of the page instead of the left
// the array is set in inc/instance_config.php ($config['boards'], see the commented example at the
// bottom of inc/config.php). If it is not set there, there is no top bar at all.

// $special is kept for callers but ignored: the bar is exactly the configured set on every page
function boardSwitcher($current = null, $special = array()) {
	global $config;

	$boards = isset($config['boards']) ? $config['boards'] : array();
	if (empty($boards)) {
		return '';
	}

	$bar_style = (schanOpt('SCHAN_BOARDBARSTYLE', 'plain') === 'bar');
	$rows = array();
	$rows_right = array();
	foreach ($boards as $row) {
		if (empty($row)) {
			continue;
		}
		$right = isset($row['@side']) && $row['@side'] === 'right';
		$links = array();
		foreach ($row as $label => $url) {
			if ($label === '@side') {
				continue;
			}
			// built-in links are fixed wherever they appear: @catalog is always the overboard catalog,
			// @manage always the panel, @options always the options window link
			if (is_string($url) && $url !== '' && $url[0] === '@') {
				$key = substr($url, 1);
				if ($key === 'options') {
					$links[] = '<a href="#" id="schanOptionsLink">' . htmlentities(is_int($label) ? 'Options' : $label, ENT_QUOTES) . '</a>';
					continue;
				}
				if ($key === 'catalog') {
					$url = installRootURL() . '/' . (defined('SCHAN_OVERBOARD') && SCHAN_OVERBOARD !== '' ? SCHAN_OVERBOARD : 'o') . '/catalog.html';
				} else if ($key === 'manage') {
					$url = installRootURL() . '/mod.php';
				} else {
					continue;
				}
				if (is_int($label)) {
					$label = $key;
				}
			}
			// bare value (numeric key) means shorthand: use it as label, url = /label/
			if (is_int($label)) {
				$label = $url;
				$url   = '/' . $label . '/';
			}
			$links[] = '<a href="' . htmlentities($url, ENT_QUOTES) . '">' . htmlentities($label, ENT_QUOTES) . '</a>';
		}
		if (!empty($links)) {
			$html = '[ ' . implode(' / ', $links) . ' ]';
			if ($bar_style) {
				// vichan markup: every group is a span.sub inside the one div.boardlist
				$html = '<span class="sub">' . $html . '</span>';
			}
			if ($right) {
				$rows_right[] = $html;
			} else {
				$rows[] = $html;
			}
		}
	}

	$out = '';
	if ($bar_style) {
		if (empty($rows) && empty($rows_right)) {
			return '';
		}
		// one full-width div.boardlist like vichan: left groups, right groups floated to the far right
		// (right first in the markup so it stays on the first line). Positioning is in css/global.css
		$out .= '<div class="boardlist boardlist-bar">';
		if (!empty($rows_right)) {
			$out .= '<span class="boardlinks boardlist-right">' . implode(' ', $rows_right) . '</span>';
		}
		if (!empty($rows)) {
			$out .= '<span class="boardlinks">' . implode(' ', $rows) . '</span>';
		}
		return $out . '</div>';
	}
	if (!empty($rows)) {
		$out .= '<div class="boardbar boardlist" style="position:absolute;"><span class="boardlinks">' . implode(' ', $rows) . '</span></div>';
	}
	if (!empty($rows_right)) {
		$out .= '<div class="boardbar boardlist boardbar-right" style="position:absolute;right:8px;text-align:right;"><span class="boardlinks">' . implode(' ', $rows_right) . '</span></div>';
	}
	return $out;
}

// post rendering (bbcode, links, backlinks, buildPost)

// outbound link prefix (SCHAN_LINKPREFIX): web links in posts go through it, e.g.
// https://yourprefix.com/go?u=https://example.com/page - already-prefixed links are left alone
function linkPrefixURL($url) {
	$prefix = defined('SCHAN_LINKPREFIX') ? trim((string)SCHAN_LINKPREFIX) : '';
	if ($prefix === '' || $url === '') {
		return $url;
	}
	$prefix_href = preg_match('/&(?!(amp|quot|#\d+);)/', $prefix) ? str_replace('&', '&amp;', $prefix) : $prefix;
	if (strpos($url, $prefix) === 0 || strpos($url, $prefix_href) === 0) {
		return $url;
	}
	return $prefix_href . $url;
}

function _makeLinksClickable($matches) {
	if (!isset($matches[1])) {
		return '';
	}
	$url = cleanQuotes($matches[1]);
	$text = $matches[1];
	return '<a href="' . linkPrefixURL($url) . '" target="_blank">' . $text . '</a>';
}

function makeLinksClickable($text) {
	$text = preg_replace_callback('!(((f|ht)tp(s)?://)[-a-zA-Zа-яА-Я()0-9@%\!_+.,~#?&;:|\'/=]+)!i', '_makeLinksClickable', $text);
	$text = preg_replace('/\(\<a href\=\"(.*)\)"\ target\=\"\_blank\">(.*)\)\<\/a>/i', '(<a href="$1" target="_blank">$2</a>)', $text);
	$text = preg_replace('/\<a href\=\"(.*)\."\ target\=\"\_blank\">(.*)\.\<\/a>/i', '<a href="$1" target="_blank">$2</a>.', $text);
	$text = preg_replace('/\<a href\=\"(.*)\,"\ target\=\"\_blank\">(.*)\,\<\/a>/i', '<a href="$1" target="_blank">$2</a>,', $text);

	return $text;
}

function shortenFilename($name, $max = 10) {
	$name = trim(html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8'));
	if ($name === '') {
		return $name;
	}
	$chars = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY);
	if ($chars === false) {
		$chars = str_split($name);
	}
	if (count($chars) <= $max) {
		return $name;
	}
	return implode('', array_slice($chars, 0, $max)) . '...';
}


function backlinks($post) {
	if (!SCHAN_BACKLINKS) {
		return '';
	}

	$posts = postsInThreadByID(getParent($post));
	$needle = '&gt;&gt;' . $post['id'];
	$return = '';
	foreach ($posts as $reply) {
		if (strpos($reply['message'], $needle) !== false) {
			if ($return != '') {
				$return .= ', ';
			}
			$return .= postLink('&gt;&gt;' . $reply['id']);
		}
	}
	if ($return != '') {
		$return = '&nbsp;' . $return;
	}
	return schanTemplate('post/backlinks', array('id' => $post['id'], 'links' => $return));
}

function parseBBCode($text) {
	if (strpos($text, '[') === false) {
		return $text;
	}

	$allowed_colors = array(
		'red','green','blue','yellow','orange','purple','pink','brown',
		'black','white','gray','grey','cyan','magenta','lime','maroon',
		'navy','olive','teal','silver','aqua','fuchsia'
	);

	$text = preg_replace('/\[b\](.*?)\[\/b\]/is', '<b>$1</b>', $text);
	$text = preg_replace('/\[b\](.*?)\[\/\]/is',  '<b>$1</b>', $text);

	$text = preg_replace('/\[u\](.*?)\[\/u\]/is', '<u>$1</u>', $text);
	$text = preg_replace('/\[u\](.*?)\[\/\]/is',  '<u>$1</u>', $text);

	$text = preg_replace('/\[s\](.*?)\[\/s\]/is', '<s>$1</s>', $text);
	$text = preg_replace('/\[s\](.*?)\[\/\]/is',  '<s>$1</s>', $text);

	$text = preg_replace('/\[spoiler\](.*?)\[\/spoiler\]/is', '<span class="spoiler">$1</span>', $text);
	$text = preg_replace('/\[spoiler\](.*?)\[\/\]/is',        '<span class="spoiler">$1</span>', $text);

	$text = preg_replace('/\[quote\](.*?)\[\/quote\]/is', '<blockquote class="bbcquote">$1</blockquote>', $text);
	$text = preg_replace('/\[quote\](.*?)\[\/\]/is',      '<blockquote class="bbcquote">$1</blockquote>', $text);

	$text = preg_replace('/\[scroll\](.*?)\[\/scroll\]/is', '<div class="bbscroll">$1</div>', $text);
	$text = preg_replace('/\[scroll\](.*?)\[\/\]/is',       '<div class="bbscroll">$1</div>', $text);

	// [koa]...[/koa]: shown in css/fonts/saitamaar.ttf (the .koa font is declared in css/global.css)
	$text = preg_replace('/\[koa\](.*?)\[\/koa\]/is', '<span class="koa">$1</span>', $text);
	$text = preg_replace('/\[koa\](.*?)\[\/\]/is',    '<span class="koa">$1</span>', $text);

	$color_replace = function ($m) use ($allowed_colors) {
		$c = strtolower($m[1]);
		if (preg_match('/^[a-z]+$/', $c) && !in_array($c, $allowed_colors)) {
			return $m[2];
		}
		return '<span style="color:' . $c . ';">' . $m[2] . '</span>';
	};
	$text = preg_replace_callback('/\[color=([a-z]+|#[0-9a-f]{3,6})\](.*?)\[\/color\]/is', $color_replace, $text);
	$text = preg_replace_callback('/\[color=([a-z]+|#[0-9a-f]{3,6})\](.*?)\[\/\]/is',      $color_replace, $text);

	$size_replace = function ($m) {
		$pct = max(50, min(400, intval($m[1])));
		return '<span style="font-size:' . $pct . '%;">' . $m[2] . '</span>';
	};
	$text = preg_replace_callback('/\[size=(\d{1,4})\](.*?)\[\/size\]/is', $size_replace, $text);
	$text = preg_replace_callback('/\[size=(\d{1,4})\](.*?)\[\/\]/is',      $size_replace, $text);

	return $text;
}

// BBCode + emoji (and, for already-escaped plain text, greentext and clickable links) for authored text
// outside posts: static pages, the home page, board descriptions, the global message, poll options.
// Posts get the same at render time in buildPost(). $escaped=false for staff-written raw HTML (static/home
// page content): the same formatting, but only on the text between tags, so markup is left alone.
function formatAuthoredText($text, $escaped = true) {
	$text = (string)$text;
	if ($text === '') {
		return $text;
	}
	if (!$escaped) {
		// staff-written HTML: format only the text between tags, so attributes, scripts, styles and
		// textareas stay as written. Bare URLs are linked, except inside an existing <a>.
		$parts = preg_split('/(<[^>]*>)/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($parts === false) {
			return $text;
		}
		$skip = 0;
		$anchor = 0;
		$out = '';
		foreach ($parts as $part) {
			if ($part === '') {
				continue;
			}
			if ($part[0] === '<') {
				if (preg_match('/^<\s*\/\s*(script|style|textarea)\b/i', $part)) {
					$skip = max(0, $skip - 1);
				} else if (preg_match('/^<\s*(script|style|textarea)\b/i', $part) && !preg_match('/\/\s*>$/', $part)) {
					$skip++;
				}
				if (preg_match('/^<\s*\/\s*a\b/i', $part)) {
					$anchor = max(0, $anchor - 1);
				} else if (preg_match('/^<\s*a\b/i', $part) && !preg_match('/\/\s*>$/', $part)) {
					$anchor++;
				}
				$out .= $part;
				continue;
			}
			if ($skip > 0) {
				$out .= $part;
				continue;
			}
			$chunk = htmlspecialchars(html_entity_decode($part, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
			$chunk = colorQuote($chunk);
			if ($anchor === 0) {
				$chunk = makeLinksClickable($chunk);
			}
			if (function_exists('parseBBCode')) {
				$chunk = parseBBCode($chunk);
			}
			if (function_exists('parseEmoji')) {
				$chunk = parseEmoji($chunk);
			}
			// colorQuote() adds a trailing newline when the chunk had none; drop it again
			if (substr($part, -1) !== "\n" && substr($chunk, -1) === "\n") {
				$chunk = substr($chunk, 0, -1);
			}
			$out .= $chunk;
		}
		return $out;
	}
	$text = colorQuote($text);
	$text = makeLinksClickable($text);
	$text = str_replace("\n", '<br>', $text);
	if (function_exists('parseBBCode')) {
		$text = parseBBCode($text);
	}
	if (function_exists('parseEmoji')) {
		$text = parseEmoji($text);
	}
	return $text;
}

function buildPost($post, $res, $compact=false, $manage=false) {
	$return = "";
	if (function_exists('postEditsApply')) {
		$post = postEditsApply($post);
	}
	$threadid = ($post['parent'] == SCHAN_NEWTHREAD) ? $post['id'] : $post['parent'];
	$prefix = $res ? '../' : '';
	$root = installRootURL();

	$file_board = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	// flags only if the extension is on, and never in the moderated (staff) view, where they sit next to poster IPs
	if (!$manage && empty($GLOBALS['schan_modview']) && extensionEnabled('flags') && function_exists('flagsRender')) {
		$post['nameblock'] = flagsRender($post['nameblock'], $file_board);
	}
	// VPN / Tor marker -> [VPN]
	if (function_exists('vpnRender')) {
		$post['nameblock'] = vpnRender($post['nameblock']);
	}
	// sage / bump mail: show the matching icon by the poster's name
	$mail_lower = isset($post['email']) ? strtolower(trim((string)$post['email'])) : '';
	if ($mail_lower === 'sage' || $mail_lower === 'bump') {
		static $mail_icons = null;
		if ($mail_icons === null) {
			$mail_icons = array();
			foreach (array('sage', 'bump') as $mail_kind) {
				$mail_icons[$mail_kind] = is_file(SCHAN_ROOT_DIR . '/static/thumb/' . $mail_kind . '.png')
					? ' <img class="' . $mail_kind . 'icon" src="' . htmlentities($root . '/static/thumb/' . $mail_kind . '.png', ENT_QUOTES) . '" alt="' . $mail_kind . '" title="' . ucfirst($mail_kind) . '" style="height:1em;width:auto;vertical-align:middle;">'
					: '';
			}
		}
		if ($mail_icons[$mail_lower] !== '') {
			$post['nameblock'] = preg_replace('#(<span class="poster(?:name|trip)(?: name| trip)?">.*?</span>)#s', '$1' . $mail_icons[$mail_lower], $post['nameblock'], 1);
		}
	}
	// stock class names next to ours, so stock stylesheets match (done at render time, nothing stored changes)
	$post['nameblock'] = str_replace(array('class="postername"', 'class="postertrip"'), array('class="postername name"', 'class="postertrip trip"'), $post['nameblock']);
	// per-thread poster ID marker, written when the OP turned IDs on for the thread
	if (strpos($post['nameblock'], '<!--tid:') !== false) {
		$post['nameblock'] = preg_replace_callback('/<!--tid:([a-f0-9]{8})-->/', function ($m) {
			$r = hexdec(substr($m[1], 0, 2));
			$g = hexdec(substr($m[1], 2, 2));
			$b = hexdec(substr($m[1], 4, 2));
			$fg = (($r * 299 + $g * 587 + $b * 114) / 1000) > 140 ? '#000' : '#fff';
			return ' <span class="posterid" title="' . htmlentities(__('Poster ID'), ENT_QUOTES) . '" style="background:rgb(' . $r . ',' . $g . ',' . $b . ');color:' . $fg . ';border-radius:8px;padding:0 6px;font-size:.85em;">ID: ' . $m[1] . '</span>';
		}, $post['nameblock']);
	}

	$file_prefix = ($file_board === '')
		? ($res ? '../' : '')
		: $root . '/' . $file_board . '/';
	$thread_url = $file_prefix . 'res/' . intval($threadid) . '.html';

	$overboard = !empty($post['overboard']) && $file_board !== '';
	if ($overboard && (!defined('SCHAN_OVERBOARD_TAGS') || SCHAN_OVERBOARD_TAGS)) {
		$post['nameblock'] = schanTemplate('post/boardtag_link', array('href' => htmlentities($root . '/' . rawurlencode($file_board) . '/', ENT_QUOTES), 'tag' => htmlentities($file_board))) . $post['nameblock'];
	}
	$delete_cb = schanTemplate('post/delete_checkbox', array('value' => ($overboard ? $file_board . ':' : '') . $post['id']));

	if (SCHAN_REPORT) {
		$reflink = schanTemplate('post/report_link', array('href' => $root . '/imgboard.php?board=' . urlencode(isset($post['board']) ? $post['board'] : current_board()) . '&amp;report=' . $post['id'], 'title' => __('Report')));
	} else {
		$reflink = '';
	}

	if ($res == SCHAN_RESPAGE) {
		$reflink .= schanTemplate('post/reflink_thread', array('thread' => $threadid, 'id' => $post['id']));
	} else {
		$reflink .= schanTemplate('post/reflink_index', array('prefix' => $file_prefix, 'thread' => $threadid, 'id' => $post['id']));
	}

	if ($post["stickied"] == 1) {
		$reflink .= schanTemplate('post/status_icon', array('src' => staticThumbURL('sticky.gif'), 'text' => __('Stickied')));
	}

	if ($post["locked"] == 1) {
		$reflink .= schanTemplate('post/status_icon', array('src' => staticThumbURL('lock.png'), 'text' => __('Locked')));
	}

	if (!isset($post["omitted"])) {
		$post["omitted"] = 0;
	}

	$filehtml = '';
	$filesize = '';
	$expandhtml = '';

	$is_spoiler = !empty($post['spoiler']) || (function_exists('spoilerIsPost') && spoilerIsPost($post));

	$direct_link = isEmbed($post["file_hex"]) ? "#" : ($file_prefix . "src/" . $post["file"]);

	if ($post['parent'] == SCHAN_NEWTHREAD && $post["file"] != '') {
		$filesize .= (isEmbed($post['file_hex']) ? __('Embed') : __('File')) . ': ';
	}

	$w = SCHAN_EXPANDWIDTH;
	if (isEmbed($post["file_hex"])) {
		$expandhtml = $post['file'];
	} else if (substr($post['file'], -5) == '.webm' || substr($post['file'], -4) == '.mp4') {
		$dimensions = 'width="500" height="50"';
		if ($post['image_width'] > 0 && $post['image_height'] > 0) {
			$dimensions = 'width="' . $post['image_width'] . '" height="' . $post['image_height'] . '"';
		}
		$expandhtml = schanTemplate('post/buildPost_expandhtml', array('dimensions' => $dimensions, 'w' => $w, 'direct_link' => $direct_link));
	} else if (isExpandableImageFile($post['file'])) {
		$expandhtml = schanTemplate('post/expandhtml_image', array('direct_link' => $direct_link, 'id' => $post['id'], 'prefix' => $file_prefix, 'file' => $post['file'], 'width' => $post['image_width'], 'thumb_width' => $post['thumb_width'], 'thumb_height' => $post['thumb_height'], 'w' => $w));
	} else if (substr($post['file'], -4) === '.swf') {
		$expandhtml = schanTemplate('post/buildPost_expandhtml_2', array('direct_link' => $direct_link));
	}

	$thumblink = "<a href=\"$direct_link\" target=\"_blank\"" . ((isEmbed($post["file_hex"]) || isExpandableImageFile($post['file']) || in_array(substr($post['file'], -4), array('webm', '.mp4', '.swf'))) ? " onclick=\"return expandFile(event, '{$post['id']}');\"" : "") . ">";
	$expandhtml = rawurlencode($expandhtml);

	if (isEmbed($post["file_hex"])) {
		$filesize .= schanTemplate('post/filesize_embed', array('direct_link' => $direct_link, 'id' => $post['id'], 'file_original' => $post['file_original'], 'file_hex' => $post['file_hex']));
	} else if ($post["file"] != '') {
		$download_name = $post["file_original"] != "" ? $post["file_original"] : $post["file"];
		$display_name = shortenFilename($download_name, 10);
		$filesize .= $thumblink . htmlentities($display_name) . "</a>&ndash;({$post["file_size_formatted"]}";
		if ($post["image_width"] > 0 && $post["image_height"] > 0) {
			$filesize .= ", " . $post["image_width"] . "x" . $post["image_height"];
		}
		$filesize .= ")";
		if (isExpandableImageFile($post["file"])) {
			$filesize .= ' <a href="' . htmlentities($direct_link, ENT_QUOTES) . '" download="' . htmlentities(basename($download_name), ENT_QUOTES) . '" title="' . htmlentities(__('Download'), ENT_QUOTES) . '"><img src="' . htmlentities(staticThumbURL('dawn.png'), ENT_QUOTES) . '" alt="" width="16" height="16" style="vertical-align:middle;border:0;"></a>';
		}
	}

	if ($filesize != '') {
		$filesize = schanTemplate('post/filesize', array('content' => $filesize));
	}

	if ($filesize != '') {
		if ($post['parent'] != SCHAN_NEWTHREAD) {
			$filehtml .= '<br>';
		}
		$filehtml .= $filesize . schanTemplate('post/thumbfile_open', array('id' => $post['id']));
		if ($post["thumb_width"] > 0 && $post["thumb_height"] > 0) {
			$thumb_dims = ' width="' . $post["thumb_width"] . '" height="' . $post["thumb_height"] . '"';
			$thumb_attr = '';
			if ($is_spoiler && !$manage) {
				list($thumb_src, $thumb_dims) = boardSpoilerImage($file_board, $post);
				$thumb_attr = ' data-spoiler="1"';
			} else {
				$thumb_src = thumbURL($post["thumb"], $file_prefix, $file_board);
			}
			$filehtml .= schanTemplate('post/buildPost_filehtml', array('thumblink' => $thumblink, 'thumb_src' => $thumb_src, 'post_id' => $post["id"], 'post_id_2' => $post['id'], 'thumb_dims' => $thumb_dims, 'thumb_attr' => $thumb_attr));
		}
		$filehtml .= '</div>';

		if ($expandhtml != '') {
			$filehtml .= schanTemplate('post/buildPost_filehtml_2', array('post_id' => $post['id'], 'expandhtml' => $expandhtml));
		}
	}
	if ($post['file'] != '' && function_exists('mediaExtrasHTML')) {
		$filehtml .= mediaExtrasHTML($post, $file_prefix, $manage);
	}
	if ($post['file'] == '' && function_exists('postFileDeletedFor') && postFileDeletedFor($post['id'], isset($post['board']) ? $post['board'] : null)) {
		$filehtml = ($post['parent'] != SCHAN_NEWTHREAD ? '<br>' : '') . deletedPlaceholderHTML($post['id']);
	}
	if (!$manage && $post['file'] != '' && function_exists('postMediaPending') && postMediaPending($post)) {
		$filehtml = ($post['parent'] != SCHAN_NEWTHREAD ? '<br>' : '')
			. schanTemplate('post/media_pending', array('text' => __('Media pending approval'), 'id' => $post['id'], 'image' => boardPendingImageHTML($file_board, 150, 150)));
	}

	// stock file markup: div.files > div.file around the thumbnail block (the leading <br> was only there to drop below the name line)
	if ($filehtml != '') {
		$filehtml = '<div class="files"><div class="file">' . preg_replace('#^<br>#', '', $filehtml) . '</div></div>';
	}

	if ($post['parent'] == SCHAN_NEWTHREAD) {
		$return .= schanTemplate('post/op_open', array('id' => $post['id']));
		$return .= $filehtml;
	} else {
		if ($compact) {
			$return .= schanTemplate('post/post_open_compact', array('id' => $post['id'], 'class' => ($post['parent'] == SCHAN_NEWTHREAD ? 'op' : 'reply')));
		} else {
			$return .= schanTemplate('post/buildPost_return', array('post_id' => $post["id"]));
		}
	}

	$boardtag = '';
	if (!empty($post['show_boardtag']) && isset($post['board']) && $post['board'] !== '') {
		$boardtag = schanTemplate('post/boardtag', array('tag' => htmlentities($post['board'])));
	}

	$return .= schanTemplate('post/buildPost_return_2', array('post_id' => $post['id'], 'boardtag' => $boardtag, 'delete_cb' => $delete_cb));

	if ($post['subject'] != '') {
		$return .= schanTemplate('post/subject', array('subject' => $post['subject']));
	}

	$return .= schanTemplate('post/buildPost_return_3', array('post_nameblock' => $post["nameblock"], 'reflink' => $reflink));

	if ($manage && !empty($GLOBALS['isadmin']) && !empty($post['ip']) && function_exists('ipDisplayHTML')) {
		$return .= schanTemplate('post/staffip', array(
			'href' => modIPPostsLink($file_board, $post['ip']),
			'ip' => ipDisplayHTML($post['ip']),
			'country' => (function_exists('manageCountryTag') ? manageCountryTag($post['ip']) : '') . (function_exists('vpnStaffTag') ? vpnStaffTag($post['ip']) : ''),
			'banned' => (banByIP($post['ip']) ? schanTemplate('post/staffip_banned', array('text' => __('banned'))) : ''),
		));
	}

	if ($post['parent'] != SCHAN_NEWTHREAD) {
		$return .= backlinks($post) . '</p>';
	}

	if ($post['parent'] != SCHAN_NEWTHREAD) {
		$return .= $filehtml;
	}

	if ($post['parent'] == SCHAN_NEWTHREAD) {
		if ($res == SCHAN_INDEXPAGE) {
			$return .= schanTemplate('post/reply_button', array('href' => ($overboard ? $file_prefix : '') . 'res/' . $post['id'] . '.html', 'text' => __('Reply')));
		}
		$return .= backlinks($post) . '</p>';
	}

	if (SCHAN_TRUNCATE > 0 && !$res && _substr_count($post['message'], '<br>') > SCHAN_TRUNCATE) {
		$br_offsets = strallpos($post['message'], '<br>');
		$post['message'] = _substr($post['message'], 0, $br_offsets[SCHAN_TRUNCATE - 1]);
		if ($manage || $compact) {
			$post['message'] .= '<br>' . schanTemplate('post/omitted', array('text' => __('Thread too big'))) . '<br>';
		} else {
			$post['message'] .= '<br>' . schanTemplate('post/omitted_expand', array('kind' => 'post', 'thread' => intval($threadid), 'post' => intval($post['id']), 'omitted' => 0, 'href' => htmlentities($thread_url, ENT_QUOTES), 'text' => __('Thread too big'))) . '<br>';
		}
	}

	$message_html = $post['message'];
	if ($overboard) {
		// quote links are stored relative (res/N.html#N); on the overboard that would point at /o/res/..., so add the post's board
		$message_html = str_replace('href="res/', 'href="' . $root . '/' . rawurlencode($file_board) . '/res/', $message_html);
	}
	if (!$manage && function_exists('postLinksPending') && postLinksPending($post)) {
		$message_html = maskPendingLinks($message_html);
	}
	if (function_exists('parseBBCode')) {
		$message_html = parseBBCode($message_html);
	}
	if (function_exists('parseEmoji')) {
		$message_html = parseEmoji($message_html);
	}
	// outbound link prefix for links stored before it was set (new links are prefixed in makeLinksClickable)
	if (defined('SCHAN_LINKPREFIX') && trim((string)SCHAN_LINKPREFIX) !== '') {
		$message_html = preg_replace_callback('#href="(https?://[^"]*)"#', function ($m) {
			return 'href="' . linkPrefixURL($m[1]) . '"';
		}, $message_html);
	}

	if (function_exists('pollHTML')) {
		$return .= pollHTML($post);
	}

	$return .= schanTemplate('post/buildPost_return_4', array('message_html' => $message_html));
	if (!empty($GLOBALS['schan_modview'])) {
		$return .= manageInlineModeration($post);
	} else if (!$manage && $post['parent'] != SCHAN_NEWTHREAD && function_exists('threadOptsGet')) {
		// OP moderation: same [D] [B] links as staff moderation, hidden until the page script confirms the visitor is the OP
		$op_opts = threadOptsGet($file_board, $post['parent']);
		if (!empty($op_opts['opmod'])) {
			$opbtn = function ($act, $label) {
				return '<a href="#" class="managebtn" data-opact="' . $act . '" style="margin:0 6px 0 0;text-decoration:none;">[' . $label . ']</a>';
			};
			$return .= '<div class="inlinemod opmod" data-board="' . htmlentities($file_board, ENT_QUOTES) . '" data-thread="' . intval($post['parent']) . '" data-post="' . intval($post['id']) . '" style="display:none;margin:4px 0 8px 0;">'
				. $opbtn('delete', 'D') . $opbtn('ban', 'B') . $opbtn('deleteban', 'D+B') . '</div>';
		}
	}

	if ($post['parent'] == SCHAN_NEWTHREAD) {
		$return .= '</div>';
		if ($res == SCHAN_INDEXPAGE && $post['omitted'] > 0) {
			if ($manage || $compact) {
				$return .= schanTemplate('post/omitted', array('text' => __('Thread too big')));
			} else {
				$return .= schanTemplate('post/omitted_expand', array('kind' => 'replies', 'thread' => intval($threadid), 'post' => intval($post['id']), 'omitted' => intval($post['omitted']), 'href' => htmlentities($thread_url, ENT_QUOTES), 'text' => __('Thread too big')));
			}
		}
	} else if ($compact) {
		$return .= '</div>';
	} else {
		$return .= schanTemplate('post/buildPost_return_5');
	}

	return $return;
}

// post form pieces

// "Thread options" under the comment box: a collapsible section that looks like the BBCode and Emoji ones
// (<details>/<summary>), holding the poll, oekaki, embed, country flag and per-thread controls.
// Only the options that are actually available get listed (extension on, board feature on, etc.),
// and the section is left out when none are.
// $items: key => array(label, panel html), empty panels get skipped
function postFormExtrasRow($items) {
	$panels = '';
	// these three stay hidden until their button is clicked
	$hidden = array('oekaki', 'poll', 'embed');
	foreach ($items as $key => $item) {
		if (trim($item[1]) === '') {
			continue;
		}
		$panels .= schanTemplate(in_array($key, $hidden, true) ? 'post_form/postFormExtrasRow_panel_hidden' : 'post_form/postFormExtrasRow_panel', array('key' => $key, 'label' => htmlentities($item[0]), 'body' => $item[1]));
	}
	if ($panels === '') {
		return '';
	}
	return schanTemplate('post_form/postFormExtrasRow', array('txt_thread_options' => htmlentities(__('Thread options')), 'panels' => $panels));
}

function supportedFileTypes() {
	global $schan_uploads;
	if (empty($schan_uploads)) {
		return "";
	}

	$types_allowed = array_map('strtoupper', array_unique(array_column($schan_uploads, 0)));
	if (count($types_allowed) == 1) {
		return sprintf(__('Supported file type is %s'), $types_allowed[0]);
	}
	$last_type = array_pop($types_allowed);
	return sprintf(__('Supported file types are %1$s and %2$s.'), implode(', ', $types_allowed), $last_type);
}

// post form. the Extras row (postFormExtrasRow) lives in post_form.php
function buildPostForm($parent, $staff_post = false, $render_board = null) {
	global $schan_hidefieldsop, $schan_hidefields, $schan_uploads, $schan_embeds;
	$hide_fields = $parent == SCHAN_NEWTHREAD ? $schan_hidefieldsop : $schan_hidefields;

	if ($render_board === null) {
		$render_board = current_board();
	}
	$hide_fields = boardApplyFeatureOverrides($hide_fields, $render_board);

	$postform_extra = array('name' => '', 'email' => '', 'subject' => '', 'footer' => '');
	$input_submit = '<input type="submit" value="' . __('Submit') . '" accesskey="z">';
	if ($staff_post || !in_array('subject', $hide_fields)) {
		$postform_extra['subject'] = $input_submit;
	} else if (!in_array('email', $hide_fields)) {
		$postform_extra['email'] = $input_submit;
	} else if (!in_array('name', $hide_fields)) {
		$postform_extra['name'] = $input_submit;
	} else if (!in_array('email', $hide_fields)) {
		$postform_extra['email'] = $input_submit;
	} else {
		$postform_extra['footer'] = $input_submit;
	}

	$board = $render_board;

	if ($staff_post) {
		$form_action = $board === '' ? '?' : installRootURL() . '/imgboard.php?';
	} else if ($parent == SCHAN_NEWTHREAD) {
		$form_action = $board === '' ? 'imgboard.php' : '../imgboard.php';
	} else {
		$form_action = $board === '' ? 'imgboard.php' : '../../imgboard.php';
	}

	$form_extra = '<input type="hidden" name="parent" value="' . $parent . '">';
	$input_extra = '';
	if (!$staff_post && defined('SCHAN_OVERBOARD') && $board === SCHAN_OVERBOARD && function_exists('overboardBoardRowHTML')) {
		$form_extra .= '<input type="hidden" name="from_overboard" value="1">';
		$input_extra = overboardBoardRowHTML();
	} else {
		$form_extra .= '<input type="hidden" name="board" value="' . htmlentities($board, ENT_QUOTES) . '">';
	}
	$rules_extra = '';

	$maxlen_name = -1;
	$maxlen_email = -1;
	$maxlen_subject = -1;
	$maxlen_message = -1;
	if (SCHAN_MAXNAME > 0) {
		$maxlen_name = SCHAN_MAXNAME;
	}
	if (SCHAN_MAXEMAIL > 0) {
		$maxlen_email = SCHAN_MAXEMAIL;
	}
	if (SCHAN_MAXSUBJECT > 0) {
		$maxlen_subject = SCHAN_MAXSUBJECT;
	}
	if (SCHAN_MAXMESSAGE > 0) {
		$maxlen_message = SCHAN_MAXMESSAGE;
	}
	if ($staff_post) {
		$txt_raw_html = __('Raw HTML');
		$txt_enable = __('Enable');
		$txt_raw_html_info_1 = __('Text entered in the Message field will be posted as is with no formatting applied.');
		$txt_raw_html_info_2 = __('Line-breaks must be specified with "&lt;br&gt;".');

		$txt_reply_to = __('Reply to');
		$staff_parent = intval($parent);
		$txt_new_thread = __('0 to start a new thread');

		$form_action = $board === '' ? '?' : installRootURL() . '/imgboard.php?';
		$form_extra = '<input type="hidden" name="staffpost" value="1">';
		$form_extra .= '<input type="hidden" name="board" value="' . htmlentities($board, ENT_QUOTES) . '">';
		$input_extra = schanTemplate('post_form/buildPostForm_input_extra', array('txt_raw_html' => $txt_raw_html, 'txt_enable' => $txt_enable, 'txt_raw_html_info_1' => $txt_raw_html_info_1, 'txt_raw_html_info_2' => $txt_raw_html_info_2, 'txt_reply_to' => $txt_reply_to, 'staff_parent' => $staff_parent, 'txt_new_thread' => $txt_new_thread));
		// on the moderated board page (mod.php/<board>/) the form is the normal posting form, the thread is
		// the one being viewed (no Reply to box). The panel's own Post page keeps the Reply to box
		$staff_inline = !empty($GLOBALS['schan_modview']);
		if ($staff_inline) {
			$form_extra .= '<input type="hidden" name="parent" value="' . intval($parent) . '">';
			$input_extra = preg_replace('#<tr>\s*<th class="postblock">\s*' . preg_quote($txt_reply_to, '#') . '.*?</tr>#s', '', $input_extra, 1);
		}
		if (function_exists('roleIsFake') && roleIsFake(isset($GLOBALS['account']) ? $GLOBALS['account'] : array())) {
			$input_extra = preg_replace('#<tr>\s*<t[hd] class="postblock">\s*' . preg_quote($txt_raw_html, '#') . '.*?</tr>#s', '', $input_extra, 1);
		}

		// the Capcode picker sits next to the Name box, it lists only the capcodes this role may use
		if (function_exists('capcodeSelectHTML')) {
			$postform_extra['name'] .= capcodeSelectHTML(isset($GLOBALS['account']) ? $GLOBALS['account'] : array());
		}

		$maxlen_name = -1;
		$maxlen_email = -1;
		$maxlen_subject = -1;
		$maxlen_message = -1;
	}

	$max_file_size_input_html = '';
	$max_file_size_rules_html = '';
	$reqmod_html = '';
	$filetypes_html = '';
	$file_input_html = '';
	$embed_input_html = '';
	$oekaki_input_html = '';
	$unique_posts_html = '';

	$captcha_setting = $parent == SCHAN_NEWTHREAD ? SCHAN_CAPTCHA : SCHAN_REPLYCAPTCHA;

	$captcha_html = '';
	if ($captcha_setting && !$staff_post) {
		if ($captcha_setting === 'hcaptcha') {
			$captcha_inner_html = schanTemplate('post_form/captcha_hcaptcha', array('site' => SCHAN_HCAPTCHA_SITE));
		} else if ($captcha_setting === 'recaptcha') {
			$captcha_inner_html = schanTemplate('post_form/captcha_recaptcha', array('site' => SCHAN_RECAPTCHA_SITE));
		} else {
			$captcha_inner_html = schanTemplate('post_form/captcha_image', array('txt_enter' => __('(enter the text below)'), 'root' => installRootURL()));
		}

		$txt_captcha = __('CAPTCHA');
		$captcha_html = schanTemplate('post_form/buildPostForm_captcha_html', array('txt_captcha' => $txt_captcha, 'captcha_inner_html' => $captcha_inner_html));
	}

	if (!empty($schan_uploads) && ($staff_post || !in_array('file', $hide_fields))) {
		if (SCHAN_MAXKB > 0) {
			$max_file_size_input_html = '';
			$max_file_size_rules_html = '<li>' . sprintf(__('Maximum file size allowed is %s.'), SCHAN_MAXKBDESC) . '</li>';
		}

		$filetypes_html = '<li>' . supportedFileTypes() . '</li>';

		$txt_file = __('File');
		$maxfiles = defined('SCHAN_MAXFILES') ? max(1, intval(SCHAN_MAXFILES)) : 1;
		$file_inputs_html = '<input type="file" name="files[]"' . ($maxfiles > 1 ? ' multiple' : '') . ' size="35" accesskey="f">';
		if ($maxfiles > 1) {
			$filelist_js = schanTemplate('post_form/buildPostForm_filelist_js');
			$file_inputs_html .= '<div class="filelist"></div>';
			$file_inputs_html .= '<script>' . str_replace('__MAX__', strval($maxfiles), $filelist_js) . '</script>';
			$file_inputs_html .= '<small>' . sprintf(__('You can attach up to %d files.'), $maxfiles) . '</small>';
		} else {
			$single_js = schanTemplate('post_form/buildPostForm_single_js');
			$file_inputs_html .= ' <label style="white-space:nowrap;"><input type="checkbox" name="spoiler_files[]" value="0"> Spoiler</label> <a href="#" title="Edit file name" style="white-space:nowrap;">Edit</a><script>' . $single_js . '</script>';
		}
		$file_input_html = schanTemplate('post_form/buildPostForm_file_input_html', array('txt_file' => $txt_file, 'file_inputs_html' => $file_inputs_html));

		$oekaki_dir = SCHAN_ROOT_DIR . '/js/wPaint-master/';
		if (isset($schan_uploads['image/png']) && is_file($oekaki_dir . 'wPaint.min.js') && ($staff_post || !in_array('oekaki', $hide_fields))) {
			$oekaki_body = schanTemplate('post_form/buildPostForm_oekaki_body');
			$oekaki_body = str_replace(
				array('__BASE__', '%%DRAW%%', '%%SIZE%%', '%%START%%', '%%ATTACH%%', '%%CLEAR%%'),
				array(json_encode(installRootURL() . '/js/wPaint-master/'), __('Draw an image'), __('Canvas size'), __('Start'), __('Attach to post'), __('Clear')),
				$oekaki_body
			);
			// extras row panel, tab replaces the draw toggle so start it open
			$oekaki_input_html = str_replace(
				array('class="oek-toggle" style="text-decoration:none;"', 'class="oek-box" style="display:none;margin-top:6px;"'),
				array('class="oek-toggle" style="display:none;"', 'class="oek-box" style="margin-top:6px;"'),
				$oekaki_body
			);
		}
	}

	$embeds_enabled = (!empty($schan_embeds) || SCHAN_UPLOADVIAURL) && ($staff_post || !in_array('embed', $hide_fields));
	if ($embeds_enabled) {
		$txt_embed = __('Embed');
		$txt_embed_help = '';
		if ($embeds_enabled) {
			$txt_embed_help = __('(paste a YouTube URL)');
		}
		// extras row panel
		$embed_input_html = '<input type="text" name="embed" size="28" accesskey="x" autocomplete="off">&nbsp;&nbsp;' . $txt_embed_help;
	}

	if (SCHAN_REQMOD == 'all') {
		$reqmod_html = '<li>' . __('All posts are moderated before being shown.') . '</li>';
	} else if (SCHAN_REQMOD == 'files') {
		$reqmod_html = '<li>' . __('All posts with a file attached are moderated before being shown.') . '</li>';
	}

	$thumbnails_html = '';
	if (isset($schan_uploads['image/jpeg']) || isset($schan_uploads['image/pjpeg']) || isset($schan_uploads['image/png']) || isset($schan_uploads['image/gif']) || isset($schan_uploads['image/webp']) || isset($schan_uploads['image/svg+xml'])) {
		$maxdimensions = SCHAN_MAXWOP . 'x' . SCHAN_MAXHOP;
		if (SCHAN_MAXW != SCHAN_MAXWOP || SCHAN_MAXH != SCHAN_MAXHOP) {
			$maxdimensions .= ' (new thread) or ' . SCHAN_MAXW . 'x' . SCHAN_MAXH . ' (reply)';
		}

		$thumbnails_html = '<li>' . sprintf(__('Images greater than %s will be thumbnailed.'), $maxdimensions) . '</li>';
	}

	$unique_posts = uniquePosts();
	if ($unique_posts > 0) {
		$unique_posts_html = '<li>' . sprintf(__('Currently %s unique user posts.'), $unique_posts) . '</li>' . "\n";
	}

	// country (meme) flag picker, goes in the Thread options section
	$flag_panel_html = '';
	if (function_exists('memeFlagsFormRow') && ($staff_post || !in_array('memeflag', $hide_fields))) {
		$meme_row = memeFlagsFormRow();
		if ($meme_row !== '') {
			if (preg_match_all('#<td\b#i', $meme_row) == 2 && preg_match('#^\s*<tr[^>]*>\s*<td\b[^>]*>.*?</td>\s*<td\b[^>]*>(.*)</td>\s*</tr>\s*$#is', $meme_row, $meme_m)) {
				$flag_panel_html = $meme_m[1];
			} else {
				$flag_panel_html = '<table><tbody>' . $meme_row . '</tbody></table>';
			}
		}
	}

	$output = schanTemplate('post_form/buildPostForm_output', array('form_action' => $form_action, 'max_file_size_input_html' => $max_file_size_input_html, 'form_extra' => $form_extra, 'input_extra' => $input_extra));
	if ($staff_post || !in_array('name', $hide_fields)) {
		$txt_name = __('Name');
		$output .= schanTemplate('post_form/buildPostForm_output_2', array('txt_name' => $txt_name, 'maxlen_name' => $maxlen_name, 'postform_extra_name' => $postform_extra['name']));
	}
	if ($staff_post || !in_array('email', $hide_fields)) {
		$txt_email = __('E-mail');
		$sage_html = '';
		if ($staff_post || !in_array('sage', $hide_fields)) {
			$sage_html = '&nbsp;&nbsp;<label style="white-space:nowrap;"><input type="checkbox" name="sage" value="1" onclick="toggleMailWord(this);"> ' . __('Sage') . '</label> <label style="white-space:nowrap;"><input type="checkbox" name="bump" value="1" onclick="toggleMailWord(this);"> ' . __('Bump') . '</label>';
		}
		$output .= schanTemplate('post_form/buildPostForm_output_3', array('txt_email' => $txt_email, 'maxlen_email' => $maxlen_email, 'postform_extra_email' => $postform_extra['email'], 'sage_html' => $sage_html));
	}
	if ($staff_post || !in_array('subject', $hide_fields)) {
		$txt_subject = __('Subject');
		$output .= schanTemplate('post_form/buildPostForm_output_4', array('txt_subject' => $txt_subject, 'maxlen_subject' => $maxlen_subject, 'postform_extra_subject' => $postform_extra['subject']));
	}
	$poll_panel_html = '';
	if (function_exists('pollsEnabled') && pollsEnabled() && ($staff_post || !in_array('poll', $hide_fields))) {
		$poll_row = pollFormRow();
		if (preg_match_all('#<td\b#i', $poll_row) == 2 && preg_match('#^\s*<tr[^>]*>\s*<td\b[^>]*>.*?</td>\s*<td\b[^>]*>(.*)</td>\s*</tr>\s*$#is', $poll_row, $poll_m)) {
			$poll_panel_html = $poll_m[1];
		} else {
			$poll_panel_html = '<table><tbody>' . $poll_row . '</tbody></table>';
		}
		$poll_panel_html = str_replace(array('<details class="pollform">', '<summary style="cursor:pointer;">'), array('<details class="pollform" open>', '<summary style="display:none;">'), $poll_panel_html);
	}
	// per-thread settings, only when starting a thread
	$thread_flags_html = '';
	$thread_ids_html = '';
	$thread_mod_html = '';
	$thread_tag_html = '';
	if ($parent == SCHAN_NEWTHREAD) {
		if (function_exists('flagsEnabledFor') && function_exists('extensionEnabled') && extensionEnabled('flags') && !flagsEnabledFor($board)) {
			$thread_flags_html = schanTemplate('post_form/postFormThreadOpt_flags', array('txt' => __('Show poster country flags in this thread')));
		}
		$thread_ids_html = schanTemplate('post_form/postFormThreadOpt_ids', array('txt' => __('Show a poster ID on every post in this thread')));
		$thread_mod_html = schanTemplate('post_form/postFormThreadOpt_opmod', array('txt' => __('Let me (OP) delete posts and ban posters in this thread only'), 'txt_note' => __('You are recognised by your IP address.')));
		if (function_exists('layoutFileboardFor') && layoutFileboardFor($board)) {
			$thread_tag_html = '<input type="text" name="tag" size="4" maxlength="4" accesskey="t" autocomplete="off"> <small>(' . __('e.g. OC, A, L, E, G') . ')</small>';
		}
	} else if (function_exists('threadOptsGet') && intval($parent) > 0) {
		// replying: we don't want these checkboxes to appear inside a thread
		$thread_flags_html = '';
		$thread_ids_html = '';
		$thread_mod_html = '';
	}
	$extras_html = postFormExtrasRow(array(
		'oekaki' => array(__('Oekaki'), $oekaki_input_html),
		'poll'   => array(__('Poll'), $poll_panel_html),
		'embed'  => array(__('Embed'), $embed_input_html),
		'threadflags' => array(__('Enable flags'), $thread_flags_html),
		'threadids'   => array(__('Enable IDs'), $thread_ids_html),
		'threadopmod' => array(__('OP moderation'), $thread_mod_html),
		'threadtag'   => array(__('Tag'), $thread_tag_html),
	));
	// country (meme) flag picker sits outside the Thread options section
	if (trim($flag_panel_html) !== '') {
		$extras_html .= schanTemplate('post_form/postFormCountryFlags', array('label' => htmlentities(__('Country flags')), 'body' => $flag_panel_html));
	}


	if ($staff_post || !in_array('message', $hide_fields)) {
		$txt_message = __('Message');
		$emoji_picker_html = (function_exists('emojiPicker') && !in_array('emoji', $hide_fields)) ? emojiPicker($parent) : '';
		$output .= schanTemplate('post_form/buildPostForm_output_5', array('txt_message' => $txt_message, 'maxlen_message' => $maxlen_message, 'extras_html' => $extras_html, 'emoji_picker_html' => $emoji_picker_html));
	}

	$output .= schanTemplate('post_form/buildPostForm_output_6', array('file_input_html' => $file_input_html));
	if ($staff_post || !in_array('password', $hide_fields)) {
		$txt_password = __('Password');
		$txt_password_help = __('(for post and file deletion)');
		$output .= schanTemplate('post_form/buildPostForm_output_7', array('txt_password' => $txt_password, 'txt_password_help' => $txt_password_help));
	}
	// captcha goes last
	$output .= $captcha_html;
	if ($postform_extra['footer'] != '') {
		$output .= schanTemplate('post_form/buildPostForm_output_8', array('postform_extra_footer' => $postform_extra['footer']));
	}
	$output .= schanTemplate('post_form/buildPostForm_output_9', array('rules_extra' => $rules_extra, 'reqmod_html' => $reqmod_html, 'filetypes_html' => $filetypes_html, 'max_file_size_rules_html' => $max_file_size_rules_html, 'thumbnails_html' => $thumbnails_html, 'unique_posts_html' => $unique_posts_html));

	return $output;
}

// options link + window (style, hover preview, 5ch mode, user css)
// returns array(link html, modal html)
function buildOptionsElement() {
	global $schan_stylesheets;

	$txt_style = __('Style');

	$select_style = '';
	if (count($schan_stylesheets) > 1) {
		$select_style = '<select id="switchStylesheet">';
		$select_style .= '<option value="">' . $txt_style . '</option>';
		foreach($schan_stylesheets as $filename => $title) {
			$select_style .= '<option value="' . htmlentities($filename, ENT_QUOTES) . '">'. htmlentities($title) . '</option>';
		}
		$select_style .= '</select>';
	}

	$options_link = '<a href="#" id="schanOptionsLink" class="btnlink">' . __('Options') . '</a>';
	$options_style_row = ($select_style === '') ? '' : '<div style="margin:6px 0;">' . $txt_style . ': ' . $select_style . '</div>';
	$options_modal = schanTemplate('options/buildOptionsElement_options_modal');
	$options_modal = str_replace(array('%%GENERAL%%', '%%USERCSS%%', '%%STYLEROW%%', '%%HOVER%%', '%%FIVECH%%', '%%CSSNOTE%%', '%%SAVE%%', '%%TIMEFORMAT%%', '%%TIME_LOCAL%%', '%%TIME_SERVER%%', '%%TIME_RELATIVE%%'), array(__('General'), __('User CSS'), $options_style_row, __('Image hover preview'), __('5ch mode (number posts by their place in the thread)'), __('Your own CSS, saved in this browser and applied on every page.'), __('Save'), __('Time format'), __('Local time'), __('Server time'), __('Relative time')), $options_modal);

	return array($options_link, $options_modal);
}

// click-to-quote and hover previews, buildPage() in html.php calls both
// SCHAN_CLICKQUOTE / SCHAN_HOVERPREVIEW in inc/instance_config.php turn them off

// click a post number -> drops >>number (and any selected text) into the comment box
function clickQuoteJS() {
	return '<script type="text/javascript">' . schanTemplate('hover/clickQuoteJS')
	. '</script>';
}

// hover a >>link and a floating copy of the post follows the mouse
// posts on the page get copied, anything else comes from imgboard.php?preview
function hoverPreviewJS($render_board) {
	$slugs = array();
	if (function_exists('allBoards')) {
		foreach (allBoards() as $b) {
			$slug = is_array($b) ? $b['slug'] : $b;
			if (!function_exists('boardHiddenShowHere') || boardHiddenShowHere($slug)) {
				$slugs[] = $slug;
			}
		}
	}
	$cfg = array(
		'root' => installRootURL(),
		'board' => (string)$render_board,
		'boards' => $slugs,
		'overboard' => defined('SCHAN_OVERBOARD') ? SCHAN_OVERBOARD : '',
	);
	$out = '<script type="text/javascript">window.schanPreview = ' . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
	$out .= '<script type="text/javascript">' . schanTemplate('hover/hoverPreviewJS')
	. '</script>';
	return $out;
}

// live updating for threads / index / catalog

function liveUpdateDelay() {
	if (!defined('SCHAN_LIVEUPDATE')) {
		return 10;
	}
	$n = intval(SCHAN_LIVEUPDATE);
	return $n <= 0 ? 0 : max(3, $n);
}

function liveUpdateJS() {
	return schanTemplate('liveupdate/liveUpdateJS');
}

// catalog + file board pages

function buildCatalogPost($post) {
	if (function_exists('postEditsApply')) {
		$post = postEditsApply($post);
	}
	$cp = (!empty($post['overboard']) && !empty($post['board'])) ? installRootURL() . '/' . $post['board'] . '/' : '';
	$maxwidth = max(100, $post['thumb_width']);
	$thumb = '#' . $post['id'];

	if ($post['thumb'] != '') {
		if (!empty($post['spoiler']) || (function_exists('spoilerIsPost') && spoilerIsPost($post))) {
			$sp_size = function_exists('spoilerImageSize') ? spoilerImageSize() : array(0, 0);
			$thumb = '<img src="' . htmlentities(staticThumbURL('spoiler.png'), ENT_QUOTES) . '" alt="' . $post['id'] . '"' . (function_exists('spoilerImgAttrs') ? spoilerImgAttrs() : '') . ' border="0">';
			if ($sp_size[0] > 0) {
				$maxwidth = max($maxwidth, $sp_size[0]);
			}
		} else {
			$thumb = '<img src="' . $cp . 'thumb/' . $post['thumb'] . '" alt="' . $post['id'] . '" width="' . $post['thumb_width'] . '" height="' . $post['thumb_height'] . '" border="0">';
		}
		if (function_exists('postMediaPending') && postMediaPending($post)) {
			$thumb = pendingImageHTML(150, 150);
			$maxwidth = max($maxwidth, 150);
		}
	}

	$replies = numRepliesToThreadByID($post['id']);
	$cat_tag = ($cp !== '' && (!defined('SCHAN_OVERBOARD_TAGS') || SCHAN_OVERBOARD_TAGS)) ? '<span class="boardtag">[' . htmlentities($post['board']) . ']</span> ' : '';
	$subject = trim($post['subject']) != '' ? $post['subject'] : _substr(trim(str_ireplace("\n", '', strip_tags($post['message']))), 0, 75);

	return schanTemplate('catalog/buildCatalogPost', array('maxwidth' => $maxwidth, 'cp' => $cp, 'post_id' => $post['id'], 'thumb' => $thumb, 'replies' => $replies, 'cat_tag' => $cat_tag, 'subject' => $subject));
}

function rebuildCatalog($board = null) {
	if ($board === null) {
		$board = current_board();
	}
	if ($board === '') {
		return;
	}

	$html = '';
	foreach (allThreads() as $post) {
		$html .= buildCatalogPost($post);
	}

	$out = boardOutputDirFor($board, false) . 'catalog.html';
	writePage($out, buildPage($html, -1, 0, 0, 0, $board));
}

function boardOutputDirFor($board, $res = false) {
	if ($board === '') {
		return $res ? 'res/' : '';
	}
	return $board . '/' . ($res ? 'res/' : '');
}

// per-thread tag shown in the Tag column of a fileboard index (e.g. OC, A, L, E, G), set by the OP when
// starting the thread; untagged threads show [?]. Stored in the 'threadtags' setting as board:id => tag.
function threadTagClean($raw) {
	$tag = preg_replace('/[^A-Z0-9?]/', '', strtoupper(trim((string)$raw)));
	return substr($tag, 0, 4);
}

function threadTagFor($board, $id) {
	if (!isset($GLOBALS['schan_threadtags'])) {
		$GLOBALS['schan_threadtags'] = storeJsonGet('threadtags', array());
	}
	$key = $board . ':' . intval($id);
	return isset($GLOBALS['schan_threadtags'][$key]) ? threadTagClean($GLOBALS['schan_threadtags'][$key]) : '';
}

function threadTagSet($board, $id, $tag) {
	if (!isset($GLOBALS['schan_threadtags'])) {
		$GLOBALS['schan_threadtags'] = storeJsonGet('threadtags', array());
	}
	$key = $board . ':' . intval($id);
	$tag = threadTagClean($tag);
	if ($tag === '') {
		unset($GLOBALS['schan_threadtags'][$key]);
	} else {
		$GLOBALS['schan_threadtags'][$key] = $tag;
	}
	return storeJsonSet('threadtags', $GLOBALS['schan_threadtags'], JSON_UNESCAPED_UNICODE);
}

function fileboardRowHTML($thread, $replies, $rownum) {
	global $schan_anonymous;
	$id = intval($thread['id']);
	$res = 'res/' . $id . '.html';

	$name = $thread['name'];
	if ($name == '' && $thread['tripcode'] == '') {
		$name = $schan_anonymous[0];
	}
	$name_html = '<span class="postername">' . $name . '</span>';
	if ($thread['tripcode'] != '') {
		$name_html .= '<span class="postertrip">!' . $thread['tripcode'] . '</span>';
	}

	$file_html = '&nbsp;';
	$size_html = '&nbsp;';
	if ($thread['file'] != '') {
		$label = $thread['file_original'] != '' ? $thread['file_original'] : $thread['file'];
		$label = preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $label);
		if (!empty($thread['file_hex']) && isEmbed($thread['file_hex'])) {
			$file_html = '[<a href="' . $res . '">' . $label . '</a>]';
		} else if (function_exists('postMediaPending') && postMediaPending($thread)) {
			$file_html = '[' . __('Media pending approval') . ']';
		} else {
			$file_html = '[<a href="src/' . htmlentities($thread['file'], ENT_QUOTES) . '" target="_blank">' . $label . '</a>]';
			if ($thread['file_size_formatted'] != '') {
				$size_html = $thread['file_size_formatted'];
			}
		}
	}

	$subject = '';
	if (!empty($thread['stickied'])) {
		$subject .= '<b>[' . __('Sticky') . ']</b> ';
	}
	if (!empty($thread['locked'])) {
		$subject .= '<b>[' . __('Locked') . ']</b> ';
	}
	if ($thread['subject'] != '') {
		$subject .= '<span class="filetitle">' . $thread['subject'] . '</span>';
	}
	if ($subject === '') {
		$subject = '&nbsp;';
	}

	$tag = function_exists('threadTagFor') ? threadTagFor(isset($thread['board']) && $thread['board'] !== '' ? $thread['board'] : current_board(), $id) : '';
	if ($tag === '') {
		$tag = '?';
	}
	$embed_html = '&nbsp;';
	if (!empty($thread['file_hex']) && function_exists('isEmbed') && isEmbed($thread['file_hex'])) {
		$embed_html = '[<a href="' . $res . '">' . __('Embed') . '</a>]';
	}

	$style = ($rownum % 2 == 0) ? '' : ' style="background:rgba(128,128,128,.14);"';
	return '<tr' . $style . '>'
		. '<td><label><input type="checkbox" name="delete[]" value="' . $id . '"> <a href="' . $res . '">' . $id . '</a></label></td>'
		. '<td style="text-align:center;white-space:nowrap;">[' . htmlentities($tag, ENT_QUOTES) . ']</td>'
		. '<td>' . $name_html . '</td>'
		. '<td style="text-align:center;">' . $file_html . '</td>'
		. '<td style="text-align:center;white-space:nowrap;">' . $embed_html . '</td>'
		. '<td>' . $subject . '</td>'
		. '<td style="text-align:right;white-space:nowrap;">' . $size_html . '</td>'
		. '<td style="white-space:nowrap;">' . formatDate($thread['timestamp']) . '</td>'
		. '<td style="text-align:right;">' . intval($replies) . '</td>'
		. '<td><a class="btnlink" href="' . $res . '">' . __('Reply') . '</a></td>'
		. '</tr>' . "\n";
}

function fileboardTable($rows) {
	if ($rows === '') {
		return '';
	}
	return '<table class="fileboard" cellspacing="0" cellpadding="2" style="margin:0 auto;max-width:100%;"><thead><tr>'
		. '<th class="postblock">' . __('No.') . '</th>'
		. '<th class="postblock">' . __('Tag') . '</th>'
		. '<th class="postblock">' . __('Name') . '</th>'
		. '<th class="postblock">' . __('File') . '</th>'
		. '<th class="postblock">&nbsp;</th>'
		. '<th class="postblock">' . __('Subject') . '</th>'
		. '<th class="postblock">' . __('Size') . '</th>'
		. '<th class="postblock">' . __('Date') . '</th>'
		. '<th class="postblock">' . __('Replies') . '</th>'
		. '<th class="postblock">&nbsp;</th>'
		. '</tr></thead><tbody>' . "\n" . $rows . '</tbody></table>';
}
