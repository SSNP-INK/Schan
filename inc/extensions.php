<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * extension registry
 *
 * every optional feature is a drop-in in extensions/<name>/ (polls, emoji, home, flags, stats,
 * country blocking, search, ...; see extensionDiscover below)
 * each can be turned on/off from ?extensions. disabled ones aren't loaded, their
 * manage pages are hidden and the code that calls them is skipped
 *
 * state is in the database (settings table, name 'extensions')
 */

function extensionBuiltinList() {
	// no built-in extensions: every extension is a drop-in in extensions/ (see extensionDiscover below)
	return array();
}

/*
 * Drop-in extensions
 *
 * Any folder extensions/<name>/ that contains an extension.php is picked up automatically. extension.php
 * returns the manifest (label, desc, version, default, wipes, settings, main). See docs/EXTENSIONS.md
 * and extensions/example/ for a working skeleton.
 */
function extensionDropinDir() {
	return dirname(__DIR__) . '/extensions';
}

function extensionDiscover() {
	static $found = null;
	if ($found !== null) {
		return $found;
	}
	$found = array();
	$builtin = extensionBuiltinList();
	foreach ((array)glob(extensionDropinDir() . '/*/extension.php') as $file) {
		$name = basename(dirname($file));
		if (!preg_match('/^[a-z0-9_-]{1,32}$/', $name) || isset($builtin[$name])) {
			continue;
		}
		$manifest = include $file;
		if (!is_array($manifest) || empty($manifest['label'])) {
			continue;
		}
		$main = isset($manifest['main']) ? basename((string)$manifest['main']) : 'main.php';
		$found[$name] = array_merge(array(
			'desc'    => '',
			'default' => false,
		), $manifest, array(
			'module'  => $name,
			'dropin'  => true,
			'main'    => dirname($file) . '/' . $main,
		));
	}
	ksort($found);
	return $found;
}

// every extension: built-in first, then drop-ins
function extensionList() {
	return extensionBuiltinList() + extensionDiscover();
}

// load every enabled drop-in at boot (built-ins are loaded one by one in imgboard.php)
function extensionLoadDropins() {
	foreach (extensionDiscover() as $name => $ext) {
		if (extensionEnabled($name)) {
			schanExtensionLoad($name);
		}
	}
}

function extensionsLoad($force = false) {
	static $cache = null;
	if ($cache !== null && !$force) {
		return $cache;
	}
	$cache = storeJsonGet('extensions', array());
	return $cache;
}

function extensionsSave($data) {
	$ok = storeJsonSet('extensions', $data, JSON_UNESCAPED_UNICODE);
	extensionsLoad(true);
	return $ok;
}

function extensionEnabled($name) {
	$list = extensionList();
	if (!isset($list[$name])) {
		return false;
	}
	$all = extensionsLoad();
	if (array_key_exists($name, $all)) {
		return (bool)$all[$name];
	}
	return !empty($list[$name]['default']);
}

// toggle one extension, true on success
function extensionSet($name, $on) {
	$list = extensionList();
	if (!isset($list[$name])) {
		return false;
	}
	$all = extensionsLoad();
	$all[$name] = $on ? 1 : 0;
	return extensionsSave($all);
}

// uninstall: wipe everything an extension stored

function extensionRemovePath($path) {
	$root = realpath(dirname(__DIR__));
	$real = @realpath($path);
	if ($real === false) {
		return true; // nothing there
	}
	if ($root === false || $real === $root || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
		return false; // never delete outside the install dir
	}
	if (is_link($path) || is_file($real)) {
		return @unlink($real);
	}
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ($it as $f) {
		if ($f->isLink() || !$f->isDir()) {
			@unlink($f->getPathname());
		} else {
			@rmdir($f->getPathname());
		}
	}
	@rmdir($real);
	clearstatcache();
	return !file_exists($real);
}

// deletes one extension's data, true when it's all gone
// an extension's own file can define <name>ExtensionWipe() for data only it knows about
function extensionWipeData($name) {
	$root = dirname(__DIR__);
	$ok = true;

	switch ($name) {
		case 'polls':
			if (function_exists('allBoards')) {
				foreach (allBoards() as $b) {
					if (preg_match('/^[a-z0-9_-]{1,64}$/', $b['slug'])) {
						$ok = extensionRemovePath($root . '/' . $b['slug'] . '/polls') && $ok;
					}
				}
			}
			$ok = extensionRemovePath($root . '/polls') && $ok;
			break;
		case 'emoji':
			$ok = extensionRemovePath($root . '/static/emojis') && $ok;
			$ok = extensionRemovePath($root . '/emoji') && $ok;
			@rmdir($root . '/static');
			break;
		case 'globalmessage':
			$ok = extensionRemovePath($root . '/.globalmessage.json') && $ok;
			break;
		case 'pending':
			$ok = extensionRemovePath($root . '/pending-data.php') && $ok;
			break;
		case 'trust':
			$ok = extensionRemovePath($root . '/.trustedips.php') && $ok;
			break;
		case 'home':
			$ok = extensionRemovePath($root . '/index.html') && $ok;
			// the live PHP home page, only when the Home page module wrote it
			if (is_file($root . '/index.php') && strpos((string)@file_get_contents($root . '/index.php'), 'schan-home-php') !== false) {
				$ok = extensionRemovePath($root . '/index.php') && $ok;
			}
			$ok = extensionRemovePath($root . '/static/home/live-cache.html') && $ok;
			break;
		case 'flags':
			$ok = extensionRemovePath($root . '/flags.html') && $ok;
			break;
		case 'stats':
			$ok = extensionRemovePath($root . '/stats.html') && $ok;
			break;
	}

	$hook = str_replace('-', '_', $name) . 'ExtensionWipe';
	if (function_exists($hook)) {
		$ok = (call_user_func($hook) !== false) && $ok;
	}
	return $ok;
}

// rebuild all boards so posts drop whatever the extension rendered
function extensionRebuildBoards() {
	@set_time_limit(0);
	foreach (allBoards() as $b) {
		$GLOBALS['schan_forced_board'] = $b['slug'];
		if (!defined('SCHAN_OVERBOARD') || $b['slug'] !== SCHAN_OVERBOARD) {
			foreach (allThreads() as $thread) {
				rebuildThread($thread['id'], $b['slug']);
			}
		}
		rebuildIndexes($b['slug']);
		$GLOBALS['schan_forced_board'] = null;
	}
}

// defines the extension's code (its schanExtension_<name>() loader in inc/modules.php) if it's enabled
// true if the code was loaded (or it has none)
function extensionRequireFile($name) {
	$list = extensionList();
	if (!isset($list[$name]) || empty($list[$name]['module'])) {
		return true;
	}
	if (!extensionEnabled($name)) {
		return false;
	}
	return schanExtensionLoad($list[$name]['module']);
}

// country blocking needs the flags extension for the lookup
function countriesAvailable() {
	return extensionEnabled('countries') && extensionEnabled('flags');
}

// manage page, install/uninstall each extension as its own table (name, version, description, thumbnail, actions)
// thumbnail is extensions/<key>/thumb.png if it exists, installed ones get a red border
function manageExtensionsPage() {
	$list = extensionList();
	$th = 'style="background:#9b8ce8;color:#000;text-align:left;padding:4px 5px;white-space:nowrap;width:1%;vertical-align:top;border:2px solid #f0f0ff;"';
	$td = 'style="padding:4px 5px;vertical-align:top;"';
	$linkbtn = 'style="background:none;border:0;padding:0;margin:0;font:inherit;color:inherit;text-decoration:underline;cursor:pointer;"';

	$out = '<fieldset><legend>' . __('Extensions') . '</legend>'
		. '<p><small>' . __('Install (enable) or uninstall (disable) optional features. A disabled extension\'s code stays in the install, so it can be turned back on at any time.') . '</small></p>';

	$first = true;
	foreach ($list as $key => $ext) {
		$on = extensionEnabled($key);
		$missing = (!empty($ext['module']) && empty($ext['dropin']) && !function_exists('schanExtension_' . $ext['module']))
			|| (!empty($ext['dropin']) && !is_file($ext['main']));

		$confirm = '';
		if ($on && !empty($ext['wipes'])) {
			$msg = sprintf(__('Uninstall %s? This permanently deletes its data. %s'), $ext['label'], $ext['wipes']);
			$confirm = ' onsubmit="return confirm(' . htmlspecialchars(json_encode($msg), ENT_QUOTES, 'UTF-8') . ');"';
		}
		$action = '<form method="post" action="?extensions" style="display:inline;"' . $confirm . '>'
			. '<input type="hidden" name="extension_action" value="' . ($on ? 'disable' : 'enable') . '">'
			. '<input type="hidden" name="extension_name" value="' . htmlentities($key, ENT_QUOTES) . '">'
			. '<input type="submit" value="' . ($on ? __('Uninstall') : __('Install')) . '" ' . $linkbtn . '>'
			. '</form>';

		$actions = '<li>' . $action . '</li>';
		if ($on && !$missing) {
			switch ($key) {
				case 'home':
					$actions = '<li><a href="?home">' . __('Settings') . '</a></li>' . $actions;
					break;
				case 'countries':
					$actions = '<li><a href="?countries">' . __('Settings') . '</a></li>' . $actions;
					break;
				case 'stats':
					$actions = '<li><a href="' . htmlentities(installRootURL() . '/stats.html', ENT_QUOTES) . '" target="_blank">' . __('View page') . '</a></li>' . $actions;
					break;
				default:
					if (!empty($ext['settings'])) {
						$actions = '<li><a href="' . htmlentities($ext['settings'], ENT_QUOTES) . '">' . __('Settings') . '</a></li>' . $actions;
					}
			}
		}

		$desc = htmlentities($ext['desc']);
		if (!empty($ext['wipes'])) {
			$desc .= '<br><small><i>' . __('Uninstalling:') . ' ' . htmlentities($ext['wipes']) . '</i></small>';
		}
		if (function_exists('flagsStatusNote') && $key === 'flags') {
			$desc .= flagsStatusNote();
		}
		if ($missing) {
			$desc .= '<br><small>(' . __('missing code') . ': ' . htmlentities($ext['module']) . ')</small>';
		}

		$rows = '<tr><th ' . $th . '>' . __('Name') . '</th><td ' . $td . '>' . htmlentities($ext['label'])
			. ($on ? ' <small>(' . __('Enabled') . ')</small>' : '') . '</td></tr>';
		if (!empty($ext['version'])) {
			$rows .= '<tr><th ' . $th . '>' . __('Version') . '</th><td ' . $td . '>' . htmlentities($ext['version']) . '</td></tr>';
		}
		$rows .= '<tr><th ' . $th . '>' . __('Description') . '</th><td ' . $td . '>' . $desc . '</td></tr>';

		// thumbnail, always shown, placeholder says which file to add
		$thumb_rel = 'extensions/' . preg_replace('/[^a-z0-9_-]/i', '', $key) . '/thumb.png';
		if (is_file(dirname(__DIR__) . '/' . $thumb_rel)) {
			$thumb_html = '<img src="' . htmlentities(installRootURL() . '/' . $thumb_rel, ENT_QUOTES) . '" alt="' . htmlentities($ext['label'], ENT_QUOTES) . '"'
				. ' style="max-width:150px;max-height:150px;padding:2px;border:2px solid ' . ($on ? '#e00' : '#ccc') . ';">';
		} else {
			$thumb_html = '<div style="display:inline-block;width:100px;height:60px;line-height:60px;text-align:center;border:2px dashed ' . ($on ? '#e00' : '#aaa') . ';font-size:10px;color:#666;" title="' . htmlentities($thumb_rel, ENT_QUOTES) . '">' . __('No image') . '</div>'
				. '<br><small>' . htmlentities($thumb_rel) . '</small>';
		}
		$rows .= '<tr><th ' . $th . '>' . __('Thumbnail') . '</th><td ' . $td . '>' . $thumb_html . '</td></tr>';

		$rows .= '<tr><th ' . $th . '>' . __('Actions') . '</th><td ' . $td . '><ul style="margin:0;padding-left:18px;">' . $actions . '</ul></td></tr>';

		if (!$first) {
			$out .= '<hr style="border:0;border-top:1px solid #b7c5d9;margin:14px 0;">';
		}
		$first = false;
		$out .= '<table cellspacing="0" cellpadding="0" style="border-collapse:separate;">' . $rows . '</table>';
	}

	return $out . '</fieldset>';
}

// ?extensions, handles a toggle and returns the page
function handleExtensionsManage() {
	global $account, $isadmin;
	if (!isset($account['role']) || $account['role'] != SCHAN_SUPER_ADMINISTRATOR) {
		fancyDie(__('Access denied'));
	}

	$notes = '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['extension_action'], $_POST['extension_name'])
		&& is_string($_POST['extension_action']) && is_string($_POST['extension_name'])) {
		$name = $_POST['extension_name'];
		$list = extensionList();
		if (!isset($list[$name])) {
			$notes = manageInfo(__('Unknown extension.'));
		} else {
			$on = ($_POST['extension_action'] === 'enable');
			$wiped = true;
			if (!$on && extensionEnabled($name)) {
				$wiped = extensionWipeData($name);
			}
			if (extensionSet($name, $on)) {
				$label = $list[$name]['label'];
				$notes = manageInfo($on
					? sprintf(__('%s installed.'), htmlentities($label))
					: sprintf(__('%s uninstalled.'), htmlentities($label)));
				if (function_exists('manageLogAction')) {
					manageLogAction(($on ? __('Installed extension: ') : __('Uninstalled extension: ')) . $label);
				}
				// rebuild pages that depend on the toggle
				if (!$on && !$wiped) {
					$notes .= manageInfo(__('Some files could not be deleted. Check the folder permissions and remove them manually.'));
				}
				if ($on && (in_array($name, array('polls', 'emoji', 'pending', 'trust', 'search', 'globalmessage'), true) || !empty($list[$name]['dropin']))) {
					extensionRequireFile($name);
				}
				// drop-ins can ask for a rebuild of every board when toggled ('rebuild' => true in the manifest)
				if (!empty($list[$name]['rebuild'])) {
					extensionRebuildBoards();
				}
				if (!$on && in_array($name, array('polls', 'emoji', 'flags', 'stats', 'pending', 'search', 'home', 'globalmessage'), true)) {
					extensionRebuildBoards();
				} else if ($on && in_array($name, array('pending', 'search'), true)) {
					extensionRebuildBoards();
				}
				if (function_exists('rebuildPages')) {
					rebuildPages(true);
				}
			} else {
				$notes = manageInfo(__('The setting could not be saved. The install directory must be writable.'));
			}
		}
	}

	return $notes . manageExtensionsPage();
}

// defines one extension's functions (once). $name is the extension key, e.g. 'polls'
function schanExtensionLoad($name) {
	$loader = 'schanExtension_' . $name;
	if (!function_exists($loader)) {
		$dropin = extensionDiscover();
		if (!isset($dropin[$name]) || !is_file($dropin[$name]['main'])) {
			return false;
		}
		require_once $dropin[$name]['main'];
		return true;
	}
	$loader();
	return true;
}
