<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// static pages (the flags and stats pages are built by their extensions)

function pagesLoad($force = false) {
	static $cache = null;
	if ($cache !== null && !$force) {
		return $cache;
	}
	if (storeSettingGet('pages', null) !== null) {
		$cache = storeJsonGet('pages', array());
	} else {
		$cache = array();
		if (is_file(SCHAN_ROOT_DIR . '/rules_content.html')) {
			// first run, bring over the old rules page
			$cache['rules'] = array(
				'title' => 'Rules', 'content' => (string)@file_get_contents(SCHAN_ROOT_DIR . '/rules_content.html'), 'css' => '',
				'header' => 1, 'banner' => 1, 'boardbar' => 1, 'created' => time(), 'updated' => time(), 'built' => 0,
			);
		}
	}
	return $cache;
}

function pagesSave($pages) {
	$ok = storeJsonSet('pages', $pages, JSON_UNESCAPED_UNICODE);
	pagesLoad(true);
	return $ok;
}

// error string if $slug is no good as a page name, '' if it's fine
function pageSlugError($slug, $existing) {
	global $schan_reserved_slugs;
	if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $slug)) {
		return __('A page name may only use lowercase letters, numbers, - and _ (up to 40 characters).');
	}
	$reserved = is_array($schan_reserved_slugs) ? array_map('strtolower', $schan_reserved_slugs) : array();
	if ($slug === 'flags' || in_array($slug, $reserved, true) || (defined('SCHAN_OVERBOARD') && $slug === SCHAN_OVERBOARD)) {
		return sprintf(__('"%s" is reserved and cannot be used as a page name.'), $slug);
	}
	if (function_exists('boardBySlug') && boardBySlug($slug)) {
		return sprintf(__('A board is already called "%s".'), $slug);
	}
	if (!$existing && (is_file(SCHAN_ROOT_DIR . '/' . $slug . '.html') || is_dir(SCHAN_ROOT_DIR . '/' . $slug))) {
		return sprintf(__('A file or folder called "%s" already exists in the install directory.'), $slug);
	}
	return '';
}

function buildStaticPage($page) {
	$GLOBALS['schan_page_title'] = $page['title'];
	$GLOBALS['schan_page_opts'] = $page;
	if (empty($page['header'])) {
		$GLOBALS['schan_hide_header'] = true;
	}
	if (empty($page['banner'])) {
		$GLOBALS['schan_no_banner'] = true;
	}
	$content = function_exists('formatAuthoredText') ? formatAuthoredText((string)$page['content'], false) : $page['content'];
	$html = buildPage($content, -3, 0, 0, 0, '');
	unset($GLOBALS['schan_page_title'], $GLOBALS['schan_page_opts'], $GLOBALS['schan_hide_header'], $GLOBALS['schan_no_banner']);
	return $html;
}

// writes the page files, without $force only if older than 5 min
// (keeps the board bar current without rebuilding everything on every post)
function rebuildPages($force = false) {
	if (extensionEnabled('home') && function_exists('rebuildHomePage')) {
		rebuildHomePage($force);
	}
	if (extensionEnabled('flags') && function_exists('rebuildFlagsPage')) {
		rebuildFlagsPage($force);
	}
	if (extensionEnabled('stats') && function_exists('rebuildStatsPage')) {
		rebuildStatsPage($force);
	}
	$pages = pagesLoad();
	if (empty($pages)) {
		return;
	}
	$now = time();
	$changed = false;
	foreach ($pages as $slug => $page) {
		$slug = (string)$slug;
		if (!$force && !empty($page['built']) && $page['built'] > $now - 300 && is_file($slug . '.html')) {
			continue;
		}
		writePage($slug . '.html', buildStaticPage($page));
		$pages[$slug]['built'] = $now;
		$changed = true;
	}
	if ($changed) {
		pagesSave($pages);
	}
}
