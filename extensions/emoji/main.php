<?php
/*
 * Custom emoji and BBCode toolbar extension, loaded while the extension is enabled.
 * (Moved from inc/ into extensions/, like the other drop-in extensions.)
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}


/*
 * custom emoji
 * images live in one shared folder at the install root: "static/emojis/smile.png"
 * users type :smile: and it shows as the image, same set on every board
 */

if (!defined('SCHAN_EMOJI_MAXKB')) {
	define('SCHAN_EMOJI_MAXKB', 512);
}
// longest emoji name (the :name: part)
if (!defined('SCHAN_EMOJI_MAXNAME')) {
	define('SCHAN_EMOJI_MAXNAME', 64);
}

// install root on disk, the folder with imgboard.php 
function emojiRoot() {
	static $root = null;
	if ($root === null) {
		$root = SCHAN_INC_DIR;
		for ($i = 0; $i < 4; $i++) {
			if (is_file($root . '/imgboard.php')) {
				break;
			}
			$root = dirname($root);
		}
	}
	return $root;
}

// shared emoji directory at the install root
function emojiDir() {
	return emojiRoot() . '/static/emojis';
}

// emoji used to be in emoji/ at the root, move them to static/emojis/ the first time they're needed
// and remove the old folder once it's empty
function emojiMigrateLegacy() {
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;

	$legacy = emojiRoot() . '/emoji';
	if (!is_dir($legacy)) {
		return;
	}
	$dir = emojiDir();
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	if (!is_dir($dir) || !is_writable($dir)) {
		return;
	}
	foreach (scandir($legacy) as $file) {
		if (preg_match('/^[^\/\\\\]+\.(png|gif|jpe?g|webp)$/i', $file) && !file_exists($dir . '/' . $file)) {
			@rename($legacy . '/' . $file, $dir . '/' . $file);
		}
	}
	@rmdir($legacy);
}

// returns array of name => filename. Pass true to re-read the folder
function emojiList($reset = false) {
	static $cache = null;
	if ($reset) {
		$cache = null;
	}
	if (function_exists('extensionEnabled') && !extensionEnabled('emoji')) {
		return array();
	}
	if ($cache !== null) {
		return $cache;
	}

	$cache = array();
	emojiMigrateLegacy();
	$dir = emojiDir();
	if (!is_dir($dir)) {
		return $cache;
	}
	// any image dropped in the folder is picked up automatically. The :name: is made from the
	// filename ("Angry-Face.gif" -> :angry_face:), no manual registration needed
	$files = scandir($dir);
	sort($files);
	foreach ($files as $file) {
		if (!preg_match('/^(.+)\.(png|gif|jpe?g|webp)$/i', $file, $m)) {
			continue;
		}
		$name = emojiCleanName($m[1]);
		if ($name == '') {
			continue;
		}
		// two files that clean to the same name: keep both, number the later one
		$unique = $name;
		$n = 2;
		while (isset($cache[$unique])) {
			$suffix = '_' . $n++;
			$unique = rtrim(substr($name, 0, SCHAN_EMOJI_MAXNAME - strlen($suffix)), '_') . $suffix;
		}
		$cache[$unique] = $file;
	}
	ksort($cache);
	return $cache;
}

// absolute URL of the shared emoji folder, rooted at the install directory
function emojiBaseURL() {
	if (function_exists('installRootURL')) {
		return installRootURL() . '/static/emojis/';
	}
	$install_root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
	return $install_root . '/static/emojis/';
}

function emojiCleanName($name) {
	$name = strtolower(trim($name));
	$name = preg_replace('/[^a-z0-9_]/', '_', $name);
	$name = preg_replace('/_+/', '_', $name);
	$name = trim(substr($name, 0, SCHAN_EMOJI_MAXNAME), '_');
	return $name;
}

// turns :name: into an <img> for emoji that exist. Unknown names are left as text
function parseEmoji($text) {
	if (strpos($text, ':') === false) {
		return $text;
	}
	$emoji = emojiList();
	if (empty($emoji)) {
		return $text;
	}
	$base = emojiBaseURL();
	return preg_replace_callback('/:([a-z0-9_]{1,' . SCHAN_EMOJI_MAXNAME . '}):/i', function ($m) use ($emoji, $base) {
		$name = strtolower($m[1]);
		if (!isset($emoji[$name])) {
			return $m[0];
		}
		return '<img class="emoji" src="' . htmlentities($base . $emoji[$name], ENT_QUOTES) . '" alt=":' . $name . ':" title=":' . $name . ':" style="height:2.5em;width:auto;vertical-align:middle;">';
	}, $text);
}

// kaomoji for the post form, for your own list put a kaomoji.txt next to imgboard.php (one per line)
function kaomojiList() {
	if (file_exists('kaomoji.txt')) {
		$lines = file('kaomoji.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		$list = array();
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line != '') {
				$list[] = $line;
			}
		}
		if (!empty($list)) {
			return $list;
		}
	}

	return array(
		'ヽ(´ー｀)ノ', '(;´Д`)', 'ヽ(´▽`)ノ', '(´人｀)', '(^Д^)',
		'(´ー`)', '( ´,_ゝ`)', '(´～`)', '(;ﾟДﾟ)', '(;ﾟ∀ﾟ)', '┐(ﾟ～ﾟ)┌',
		'ヽ(`Д´)ノ', '( ´ω`)', '(ﾟー｀)', '(・∀・)', '(⌒▽⌒ゞ)',
		'(ﾟ血ﾟ#)', '(ﾟ-ﾟ)', '(´¬`)', '(´π｀)', 'ヽ(ﾟρﾟ)ノ', 'Σ(;ﾟДﾟ)',
		'Σ(ﾟдﾟ|||)', 'ｷﾀ━━━(・∀・)━━━!!', '(*ﾟ∀ﾟ)', '(￣ー￣)',
		'＼(ˆoˆ)／', '(´・ω・`)', '(σ・∀・)σ', '(*^ーﾟ)b', '(-___-)',
		'(=ﾟωﾟ)ﾉ', '(・A・)', '(　´∀｀)つ', '(@^▽^)/'
	);
}

// collapsible kaomoji section. Clicking one inserts it into the message box
function kaomojiSection() {
	$list = kaomojiList();
	if (empty($list)) {
		return '';
	}

	$html = '<style>'
		. '.kaomojipicker summary{cursor:pointer;margin:4px 0;}'
		. '.kaomojipicker .kaomojigrid{display:flex;flex-wrap:wrap;gap:3px;max-width:520px;max-height:300px;overflow-y:auto;padding:2px 0;}'
		. '.kaomojipicker .kaomojigrid button{display:inline-block;cursor:pointer;font-size:1.3em;line-height:1.4;text-decoration:none;white-space:nowrap;}'
		. '.kaomojipicker .kaomojigrid button:hover{opacity:.7;}'
		. '</style>';
	$html .= '<details class="kaomojipicker"><summary>' . __('Kaomoji') . '</summary><div class="kaomojigrid">';
	foreach ($list as $k) {
		$html .= '<button type="button" class="koa" data-k="' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . '" onclick="return insertKaomoji(this);">' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . '</button>';
	}
	$html .= '</div></details>';
	$html .= '<script type="text/javascript">function insertKaomoji(e){var t=document.getElementById("message");if(!t){return false;}var s="[koa]"+e.getAttribute("data-k")+"[/koa]";var a=t.selectionStart,b=t.selectionEnd;if(typeof a==="number"){t.value=t.value.substring(0,a)+s+t.value.substring(b);t.selectionStart=t.selectionEnd=a+s.length;}else{t.value+=s;}t.focus();return false;}</script>';
	return $html;
}

// everything shown under the message box in the post form
function emojiPicker($parent = null) {
	if (function_exists('extensionEnabled') && !extensionEnabled('emoji')) {
		return '';
	}
	// BBCode drawer is shown on new threads and replies alike
	return bbcodeToolbar() . emojiSection() . kaomojiSection();
}

// collapsible BBCode toolbar above the emoji/kaomoji pickers on the new-thread form
// buttons wrap the selection, or insert an opening tag if nothing is selected
function bbcodeToolbar() {
	$buttons = array(
		array('label' => 'B',        'open' => '[b]',         'close' => '[/b]',         'class' => 'bbc-b'),
		array('label' => '/',        'open' => '[/]',         'close' => '',             'class' => 'bbc-slash'),
		array('label' => 'U',        'open' => '[u]',         'close' => '[/u]',         'class' => 'bbc-u'),
		array('label' => 'S',        'open' => '[s]',         'close' => '[/s]',         'class' => 'bbc-s'),
		array('label' => 'Spoiler',  'open' => '[spoiler]',   'close' => '[/spoiler]',   'class' => 'bbc-spoiler'),
		array('label' => '"Quote"',  'open' => '[quote]',     'close' => '[/quote]',     'class' => 'bbc-quote'),
		array('label' => 'Scroll',   'open' => '[scroll]',    'close' => '[/scroll]',    'class' => 'bbc-scroll'),
		array('label' => 'Koa',      'open' => '[koa]',       'close' => '[/koa]',       'class' => 'bbc-koa koa'),
		array('label' => 'Color',    'open' => '[color=red]', 'close' => '[/color]',     'class' => 'bbc-color'),
		array('label' => 'Size',     'open' => '[size=150]',  'close' => '[/size]',      'class' => 'bbc-size'),
	);

	// buttons follow the page's own colors; override .bbcodepicker / .bbcodebar / .bbc-* in a stylesheet
	$html = '<style>'
		. '.bbcodepicker summary{cursor:pointer;margin:4px 0;}'
		. '.bbcodepicker .bbcodebar{display:flex;flex-wrap:wrap;gap:3px;padding:2px 0;}'
		. '.bbcodepicker .bbcodebar button{cursor:pointer;}'
		. '.bbcodepicker .bbcodebar button:hover{opacity:.7;}'
		. '.bbc-b{font-weight:bold;}.bbc-u{text-decoration:underline;}.bbc-s{text-decoration:line-through;}.bbc-slash{font-style:italic;}'
		. '</style>';
	$html .= '<details class="bbcodepicker"><summary>BBCode</summary><div class="bbcodebar">';
	foreach ($buttons as $b) {
		$html .= '<button type="button" class="' . $b['class'] . '"'
			. ' data-open="' . htmlspecialchars($b['open'], ENT_QUOTES, 'UTF-8') . '"'
			. ' data-close="' . htmlspecialchars($b['close'], ENT_QUOTES, 'UTF-8') . '"'
			. ' onclick="return insertBBCode(this);">' . htmlspecialchars($b['label'], ENT_QUOTES, 'UTF-8') . '</button>';
	}
	$html .= '</div></details>';

	$html .= '<script type="text/javascript">'
		. 'function insertBBCode(el){'
		. 'var t=document.getElementById("message");if(!t){return false;}'
		. 'var o=el.getAttribute("data-open")||"";'
		. 'var c=el.getAttribute("data-close")||"";'
		. 'var a=t.selectionStart,b=t.selectionEnd;'
		. 'if(typeof a==="number"){'
		. 'var sel=t.value.substring(a,b);'
		. 'var ins=o+sel+c;'
		. 't.value=t.value.substring(0,a)+ins+t.value.substring(b);'
		. 't.selectionStart=a+o.length;t.selectionEnd=a+o.length+sel.length;'
		. '}else{t.value+=o+c;}'
		. 't.focus();return false;}'
		. '</script>';

	return $html;
}

// collapsible custom emoji section
function emojiSection() {
	$emoji = emojiList();
	if (empty($emoji)) {
		return '';
	}
	$base = emojiBaseURL();

	// collapsed by default. Change to '<details class="emojipicker" open>' to start expanded
	$html = '<style>'
		. '.emojipicker summary{cursor:pointer;margin:4px 0;}'
		. '.emojipicker .emojigrid{display:flex;flex-wrap:wrap;gap:3px;max-width:520px;max-height:300px;overflow-y:auto;padding:2px 0;}'
		. '.emojipicker .emojigrid button{padding:0;display:flex;align-items:center;justify-content:center;width:48px;height:48px;background:transparent;color:inherit;font:inherit;border:1px solid currentColor;border-radius:0;cursor:pointer;}'
		. '.emojipicker .emojigrid button:hover{opacity:.7;}'
		. '.emojipicker .emojigrid img{max-width:40px;max-height:40px;width:auto;height:auto;border:0;}'
		. '</style>';
	$html .= '<details class="emojipicker"><summary>' . __('Emoji') . '</summary><div class="emojigrid">';
	foreach ($emoji as $name => $file) {
		$html .= '<button type="button" onclick="return insertEmoji(\'' . $name . '\');" title=":' . $name . ':"><img src="' . htmlentities($base . $file, ENT_QUOTES) . '" alt=":' . $name . ':"></button>';
	}
	$html .= '</div></details>';
	$html .= '<script type="text/javascript">function insertEmoji(n){var t=document.getElementById("message");if(!t){return false;}var s=":"+n+":";var a=t.selectionStart,b=t.selectionEnd;if(typeof a==="number"){t.value=t.value.substring(0,a)+s+t.value.substring(b);t.selectionStart=t.selectionEnd=a+s.length;}else{t.value+=s;}t.focus();return false;}</script>';
	return $html;
}
