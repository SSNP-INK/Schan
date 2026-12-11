<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// page templates
// the html of the pages is in templates/ in the install folder, one html file for each page or page part
// (templates/post_form.html, templates/post.html, templates/header.html, templates/board.html ...). The manage pages are in
// templates/mod/ (templates/mod/dashboard.html, templates/mod/login.html, templates/mod/ban.html ...). Inside a file every template starts
// with a line  <!-- @@ name -->  and runs until the next such line.
// reads templates/<file>.html and splits it on its "<!-- @@ name -->" markers, returns array(name => html)
function schanTemplateBlocks($file) {
	static $files = array();
	if (!isset($files[$file])) {
		$files[$file] = array();
		$path = __DIR__ . '/../templates/' . $file . '.html';
		if (is_file($path)) {
			$parts = preg_split('/^<!-- @@ ([a-z0-9_]+) -->\r?\n/mi', (string)file_get_contents($path), -1, PREG_SPLIT_DELIM_CAPTURE);
			// $parts[0] is whatever stands before the first marker, then name, html, name, html ...
			for ($i = 1; $i + 1 < count($parts); $i += 2) {
				$html = $parts[$i + 1];
				// every template ends with one newline that is not part of it
				if (substr($html, -2) === "\r\n") {
					$html = substr($html, 0, -2);
				} elseif (substr($html, -1) === "\n") {
					$html = substr($html, 0, -1);
				}
				$files[$file][$parts[$i]] = $html;
			}
		}
	}
	return $files[$file];
}

// {{name}} in a template is replaced by the value passed under that name. Only the names that are
// passed are replaced and the values are not searched again, so posts that contain {{ }} are safe
// $name is 'file/section' (or 'mod/file/section') without .html, $vars is array(name => value)
function schanTemplate($name, $vars = array()) {
	static $cache = array();
	if (!isset($cache[$name])) {
		if (!preg_match('#^((?:mod/)?[a-z0-9_]+)/([a-z0-9_]+)$#i', $name, $m)) {
			die('Missing template: templates/' . htmlspecialchars($name, ENT_QUOTES) . '.html');
		}
		$blocks = schanTemplateBlocks($m[1]);
		if (!isset($blocks[$m[2]])) {
			die('Missing template: templates/' . htmlspecialchars($name, ENT_QUOTES) . '.html');
		}
		$cache[$name] = $blocks[$m[2]];
	}
	if (empty($vars)) {
		return $cache[$name];
	}
	$map = array();
	foreach ($vars as $k => $v) {
		$map['{{' . $k . '}}'] = (string)$v;
	}
	return strtr($cache[$name], $map);
}
