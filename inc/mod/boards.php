<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// per-board features + board manage pages


// ---------------------------------------------------------------------------
// hidden boards
//
// A hidden board is not public: its pages, threads, posting, search, overboard, home page, stats and
// news entries are all closed to visitors. Only staff accounts whose role is ticked for that board
// (Manage -> Boards -> the board -> Visibility) can open it, through mod.php/<board>/.
// Super-administrators can always open every board.
//
// This lives here and not in the flags extension on purpose: it must keep working if that
// extension is switched off. Stored in the database (settings table, name 'boardhidden') as
// { "<slug>": [role, role, ...] }. A board with an empty list is hidden from everyone but super-administrators.
// ---------------------------------------------------------------------------

function boardHiddenMap() {
	if (!isset($GLOBALS['schan_boardhidden'])) {
		$map = function_exists('storeJsonGet') ? storeJsonGet('boardhidden', array()) : array();
		$GLOBALS['schan_boardhidden'] = is_array($map) ? $map : array();
	}
	return $GLOBALS['schan_boardhidden'];
}

function boardHiddenFor($slug) {
	$map = boardHiddenMap();
	return $slug !== '' && isset($map[$slug]);
}

// role numbers (other than super-administrator) that may open the hidden board
function boardHiddenRoles($slug) {
	$map = boardHiddenMap();
	if (!isset($map[$slug]) || !is_array($map[$slug])) {
		return array();
	}
	$out = array();
	foreach ($map[$slug] as $r) {
		$out[] = intval($r);
	}
	return $out;
}

// $roles = array of role numbers to allow, null = make the board public again. true on success
function boardHiddenSet($slug, $roles) {
	$map = boardHiddenMap();
	if ($roles === null) {
		unset($map[$slug]);
	} else {
		$clean = array();
		foreach ($roles as $r) {
			$r = intval($r);
			if ($r !== SCHAN_SUPER_ADMINISTRATOR && !in_array($r, $clean, true)) {
				$clean[] = $r;
			}
		}
		sort($clean);
		$map[$slug] = $clean;
	}
	if (!storeJsonSet('boardhidden', $map)) {
		return false;
	}
	$GLOBALS['schan_boardhidden'] = $map;
	return true;
}

// may this logged in account open this board? public boards: always (the account's own board binding is checked elsewhere)
function boardHiddenAllowed($account, $slug) {
	if (!boardHiddenFor($slug)) {
		return true;
	}
	if (!is_array($account) || !isset($account['role'])) {
		return false;
	}
	$role = intval($account['role']);
	return $role === SCHAN_SUPER_ADMINISTRATOR || in_array($role, boardHiddenRoles($slug), true);
}

// should this board show up in the page being built right now? hidden boards only do in the moderated view, for staff allowed in
function boardHiddenShowHere($slug) {
	if (!boardHiddenFor($slug)) {
		return true;
	}
	if (empty($GLOBALS['schan_modview'])) {
		return false;
	}
	return boardHiddenAllowed(isset($GLOBALS['account']) ? $GLOBALS['account'] : array(), $slug);
}

// may the account that is logged in right now open this board? (for lists built while staff are logged in)
function boardHiddenStaffOK($slug) {
	return boardHiddenAllowed(isset($GLOBALS['account']) ? $GLOBALS['account'] : array(), $slug);
}

// the boards a visitor can see: allBoards() without the hidden ones
function publicBoards() {
	$out = array();
	foreach (allBoards() as $b) {
		if (!boardHiddenFor(is_array($b) ? $b['slug'] : $b)) {
			$out[] = $b;
		}
	}
	return $out;
}

// html pages and json files of a hidden board are refused by the web server, so the static files can't be
// read directly, whatever the address. Uploaded files (src/, thumb/) stay reachable because the moderated view shows them.
// Needs Apache (.htaccess), on other servers block /<board>/*.html and *.json in the server configuration
function boardHiddenHtaccess($slug, $on) {
	if (!is_string($slug) || !preg_match('/^[a-z0-9_-]{1,64}$/', $slug)) {
		return false;
	}
	$file = boardOutputDirFor($slug, false) . '.htaccess';
	if (!$on) {
		return !is_file($file) || @unlink($file);
	}
	if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0777, true)) {
		return false;
	}
	$rules = "# written by Manage > Boards (hidden board), removed when the board is made public again\n"
		. "<FilesMatch \"\\.(html?|json|xml)$\">\n"
		. "<IfModule mod_authz_core.c>\n"
		. "Require all denied\n"
		. "</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\n"
		. "Order deny,allow\n"
		. "Deny from all\n"
		. "</IfModule>\n"
		. "</FilesMatch>\n"
		. "DirectoryIndex disabled\n"
		. "Options -Indexes\n";
	return @file_put_contents($file, $rules) !== false;
}

// the "Visibility" part of a board's settings: one checkbox to hide the board, one per role to allow in
function boardHiddenFormHTML($b) {
	$id = intval($b['id']);
	$hidden = boardHiddenFor($b['slug']);
	$allowed = boardHiddenRoles($b['slug']);
	$is_default = ($b['slug'] === SCHAN_DEFAULTBOARD);

	$boxes = '<label><input type="checkbox" checked disabled> ' . htmlentities(roleLabel(SCHAN_SUPER_ADMINISTRATOR)) . ' <small>(' . __('always') . ')</small></label><br>';
	foreach (roleConfig() as $role => $cfg) {
		if (intval($role) === SCHAN_SUPER_ADMINISTRATOR) {
			continue;
		}
		$boxes .= '<label><input type="checkbox" name="hidden_roles[]" value="' . intval($role) . '"'
			. (in_array(intval($role), $allowed, true) ? ' checked' : '') . '> ' . htmlentities($cfg['label']) . '</label><br>';
	}

	if ($is_default) {
		return '<fieldset><legend>' . __('Visibility') . '</legend><p><i>' . __('The default board cannot be hidden.') . '</i></p></fieldset><br>';
	}

	return '<fieldset><legend>' . __('Visibility') . '</legend>'
		. '<form method="post" action="?boards=' . $id . '">'
		. '<input type="hidden" name="board_action" value="hideboard">'
		. '<input type="hidden" name="board_id" value="' . $id . '">'
		. '<p><label><input type="checkbox" name="board_hidden" value="1"' . ($hidden ? ' checked' : '') . '> <b>' . __('Hide this board') . '</b></label><br>'
		. '<small>' . __('A hidden board is closed to the public: no pages, no posting, and it is left out of the overboard, home page, stats, search and news.') . '</small></p>'
		. '<p>' . __('Roles that can open it through mod.php:') . '<br>' . $boxes . '</p>'
		. '<input type="submit" value="' . __('Save visibility') . '" class="managebutton">'
		. '</form></fieldset><br>';
}

// each board can turn parts of its post form on/off
// only diffs from $schan_hidefieldsop get saved, in the database ('boardfeatures' setting)
// staff forms show everything. use boardFeatureEnabled('poll', $board) when handling a post
function boardFeatureList() {
	return array(
		'name'     => __('Name'),
		'email'    => __('E-mail'),
		'sage'     => __('Sage'),
		'subject'  => __('Subject'),
		'message'  => __('Message'),
		'emoji'    => __('Emoji picker'),
		'poll'     => __('Polls'),
		'memeflag' => __('Meme flags'),
		'embed'    => __('Embed'),
		'oekaki'   => __('Oekaki'),
		'password' => __('Password'),
	);
}

function boardFeaturesLoad($force = false) {
	static $cache = null;
	if ($cache !== null && !$force) {
		return $cache;
	}
	$cache = storeJsonGet('boardfeatures', array());
	return $cache;
}

function boardFeaturesSave($data) {
	$ok = storeJsonSet('boardfeatures', $data, JSON_UNESCAPED_UNICODE);
	boardFeaturesLoad(true);
	return $ok;
}

// config default, for boards with no setting
function boardFeatureDefault($feature) {
	global $schan_hidefieldsop;
	return !in_array($feature, is_array($schan_hidefieldsop) ? $schan_hidefieldsop : array());
}

function boardFeatureEnabled($feature, $board) {
	$all = boardFeaturesLoad();
	if (isset($all[$board]) && is_array($all[$board]) && array_key_exists($feature, $all[$board])) {
		return (bool)$all[$board][$feature];
	}
	return boardFeatureDefault($feature);
}

// board settings on top of the hide-fields list buildPostForm uses
function boardApplyFeatureOverrides($hide_fields, $board) {
	$all = boardFeaturesLoad();
	if ($board === '' || !isset($all[$board]) || !is_array($all[$board])) {
		return $hide_fields;
	}
	foreach ($all[$board] as $feature => $on) {
		if ($feature === 'file') {
			continue; // file is never hidden
		}
		$hide_fields = array_values(array_diff($hide_fields, array($feature)));
		if (!$on) {
			$hide_fields[] = $feature;
		}
	}
	return $hide_fields;
}

// form is baked into every index/thread page so rebuild them
function boardFeaturesRebuild($slug) {
	$GLOBALS['schan_forced_board'] = $slug;
	$threads = allThreads();
	foreach ($threads as $thread) {
		rebuildThread($thread['id'], $slug);
	}
	rebuildIndexes($slug);
	$GLOBALS['schan_forced_board'] = null;
}

// handles the form from manageBoardFeaturesForm(), returns a notice or ''
function boardFeaturesHandlePost() {
	global $account, $isadmin;
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (!isset($_POST['features_save']) && !isset($_POST['features_reset']))) {
		return '';
	}
	if (!$isadmin || !isset($account['role']) || $account['role'] != SCHAN_SUPER_ADMINISTRATOR) {
		return '';
	}

	$old = boardFeaturesLoad();
	$new = array();
	$changed = array();
	$posted = (isset($_POST['feat']) && is_array($_POST['feat'])) ? $_POST['feat'] : array();
	$reset = isset($_POST['features_reset']);

	// features_board limits save/reset to one board
	$only = isset($_POST['features_board']) ? strtolower(trim($_POST['features_board'])) : '';

	foreach (allBoards() as $b) {
		$slug = $b['slug'];
		if ($only !== '' && $slug !== $only) {
			if (isset($old[$slug])) {
				$new[$slug] = $old[$slug];
			}
			continue;
		}
		$over = array();
		if (!$reset) {
			foreach (boardFeatureList() as $key => $label) {
				$on = isset($posted[$slug]) && is_array($posted[$slug]) && isset($posted[$slug][$key]);
				if ($on !== boardFeatureDefault($key)) {
					$over[$key] = $on;
				}
			}
		}
		if (!empty($over)) {
			$new[$slug] = $over;
		}
		$before = isset($old[$slug]) ? $old[$slug] : array();
		if ($before != $over) {
			$changed[] = $slug;
		}
	}

	if (!boardFeaturesSave($new)) {
		return manageInfo(__('Could not save the post form settings. Check that the install directory is writable.'));
	}
	foreach ($changed as $slug) {
		boardFeaturesRebuild($slug);
	}
	return manageInfo(sprintf(__('Post form settings saved. %d board(s) rebuilt.'), count($changed)));
}

// feature checkboxes on the board edit page
function manageBoardFeaturesForm($b) {
	$features = boardFeatureList();
	$id = intval($b['id']);
	$slug = htmlentities($b['slug'], ENT_QUOTES);

	$boxes = '';
	foreach ($features as $key => $label) {
		$boxes .= '<label style="display:inline-block;margin:0 16px 6px 0;"><input type="checkbox" name="feat[' . $slug . '][' . $key . ']" value="1"'
			. (boardFeatureEnabled($key, $b['slug']) ? ' checked' : '') . '> ' . htmlentities($label) . '</label>';
	}

	return '<fieldset><legend>' . __('Post form features') . '</legend>'
		. '<p>' . __('Tick what this board\'s post form should offer. Only changes from the config defaults are stored. Staff posting forms always show everything. Features that are unavailable site-wide (no polls, no wPaint, ...) stay hidden even when ticked.') . '</p>'
		. '<form method="post" action="?boards=' . $id . '">'
		. '<input type="hidden" name="features_board" value="' . $slug . '">'
		. '<div>' . $boxes . '</div><br>'
		. '<input type="submit" name="features_save" value="' . __('Save') . '" class="managebutton"> '
		. '<input type="submit" name="features_reset" value="' . __('Reset to defaults') . '" class="managebutton" onclick="return confirm(\'' . __('Reset this board to the config defaults?') . '\');">'
		. '</form></fieldset><br>';
}

// ?boards
// $view: 'list' (table), 'new' (create form, $prefill refills on error), 'edit' (one board, $id)
function manageBoardsPage($view = 'list', $id = 0, $prefill = null) {
	$text = boardFeaturesHandlePost();

	if ($view === 'new') {
		return $text . manageBoardCreatePage($prefill);
	}
	if ($view === 'edit') {
		$b = boardByID(intval($id));
		if (!empty($b)) {
			return $text . manageBoardEditPage($b);
		}
		$text .= manageInfo(__('Board not found.'));
	}
	return $text . manageBoardListPage();
}

function manageBoardListPage() {
	$boards = allBoards();

	$rows = '';
	foreach ($boards as $b) {
		$slug = htmlentities($b['slug'], ENT_QUOTES);
		$flags_on = function_exists('flagsEnabledFor') && flagsEnabledFor($b['slug']);
		$hidden_on = boardHiddenFor($b['slug']);
		$file_on = function_exists('layoutFileboardFor') && layoutFileboardFor($b['slug']);
		$news_on = function_exists('newsBoardFor') && newsBoardFor($b['slug']);

		$rows .= '<tr>'
			. '<td><a href="' . ($hidden_on ? htmlentities(modBoardURL($b['slug']), ENT_QUOTES) : '../' . $slug . '/') . '">/' . $slug . '/</a></td>'
			. '<td>' . htmlentities($b['title']) . '</td>'
			. '<td style="text-align:right;">' . countBoardThreads($b['slug']) . '</td>'
			. '<td style="text-align:right;">' . countBoardPosts($b['slug']) . '</td>'
			. '<td>' . (!empty($b['locked']) ? __('Yes') : __('No')) . '</td>'
			. '<td>' . ($flags_on ? __('Yes') : __('No')) . '</td>'
			. '<td>' . ($hidden_on ? __('Hidden') : __('Public')) . '</td>'
			. '<td>' . ($file_on ? __('Fileboard') : __('Standard')) . '</td>'
			. '<td>' . ($news_on ? __('Yes') : __('No')) . '</td>'
			. '<td>' . formatDate($b['created']) . '</td>'
			. '<td><a href="?boards=' . intval($b['id']) . '" class="managebutton" style="text-decoration:none;">' . __('Edit') . '</a></td>'
			. '</tr>';
	}
	if ($rows == '') {
		$rows = '<tr><td colspan="11"><i>' . __('No boards yet.') . '</i></td></tr>';
	}

	$text = function_exists('globalMessageFormHTML') ? globalMessageFormHTML() : '';
	$text .= '<fieldset><legend>' . __('Boards') . '</legend>'
		. '<p><a href="?boards&amp;new" class="managebutton" style="text-decoration:none;">' . __('Create board') . '</a></p>'
		. (function_exists('flagsStatusNote') ? flagsStatusNote() : '')
		. '<div style="overflow-x:auto;max-width:100%;"><table border="1" cellspacing="0" cellpadding="4" width="100%">'
		. '<tr><th>' . __('Slug') . '</th><th>' . __('Title') . '</th><th>' . __('Threads') . '</th><th>' . __('Posts') . '</th><th>' . __('Locked') . '</th><th>' . __('Flags') . '</th><th>' . __('Visibility') . '</th><th>' . __('Layout') . '</th><th>' . __('News') . '</th><th>' . __('Created') . '</th><th></th></tr>'
		. $rows
		. '</table></div></fieldset><br>';

	return $text;
}

function manageBoardCreatePage($prefill = null) {
	return '<p>[<a href="?boards">' . __('Back to boards') . '</a>]</p>' . manageBoardForm(0, $prefill);
}

function manageBoardEditPage($b) {
	$id = intval($b['id']);
	$slug = htmlentities($b['slug'], ENT_QUOTES);
	$action = '?boards=' . $id;

	$locked = !empty($b['locked']);
	$flags_on = function_exists('flagsEnabledFor') && flagsEnabledFor($b['slug']);
	$file_on = function_exists('layoutFileboardFor') && layoutFileboardFor($b['slug']);
	$news_on = function_exists('newsBoardFor') && newsBoardFor($b['slug']);

	// one little POST form per toggle
	$toggle = function ($board_action, $field, $new_value, $label, $confirm = '') use ($id, $action) {
		return '<form method="post" action="' . $action . '" style="display:inline;"'
			. ($confirm !== '' ? ' onsubmit="return confirm(\'' . $confirm . '\');"' : '') . '>'
			. '<input type="hidden" name="board_action" value="' . $board_action . '">'
			. '<input type="hidden" name="board_id" value="' . $id . '">'
			. '<input type="hidden" name="' . $field . '" value="' . ($new_value ? '1' : '0') . '">'
			. '<input type="submit" value="' . $label . '" class="managebutton">'
			. '</form>';
	};

	$settings = array(
		array(__('Locked'), $locked ? __('Yes') : __('No'), $toggle('lock', 'board_locked', !$locked, $locked ? __('Unlock') : __('Lock'))),
	);
	if (function_exists('flagsSetEnabled')) {
		$settings[] = array(__('Country flags'), $flags_on ? __('Yes') : __('No'), $toggle('flags', 'board_flags', !$flags_on, $flags_on ? __('Disable flags') : __('Enable flags')));
	}
	if (function_exists('newsBoardSet')) {
		$settings[] = array(__('News board'), $news_on ? __('Yes') : __('No'), $toggle('news', 'board_news', !$news_on, $news_on ? __('Remove news') : __('Make news')));
	}
	if (function_exists('layoutFileboardSet')) {
		$settings[] = array(__('Layout'), $file_on ? __('Fileboard') : __('Standard'), $toggle('layout', 'board_layout', !$file_on, $file_on ? __('Standard layout') : __('Fileboard layout')));
	}
	$rows = '';
	foreach ($settings as $s) {
		$rows .= '<tr><td>' . $s[0] . '</td><td>' . $s[1] . '</td><td>' . $s[2] . '</td></tr>';
	}

	$remove = ($b['slug'] === SCHAN_DEFAULTBOARD)
		? '<p><i>' . __('The default board cannot be removed.') . '</i></p>'
		: '<form method="post" action="?boards=' . $id . '" onsubmit="return confirm(\'Remove board ' . $slug . ' and all of its posts?\');">'
			. '<input type="hidden" name="board_action" value="remove">'
			. '<input type="hidden" name="board_id" value="' . $id . '">'
			. '<input type="submit" value="' . __('Remove board') . '" class="managebutton">'
			. '</form>';

	return '<p>[<a href="?boards">' . __('Back to boards') . '</a>] [<a href="?extensions">' . __('Extensions') . '</a>] [<a href="' . (boardHiddenFor($b['slug']) ? htmlentities(modBoardURL($b['slug']), ENT_QUOTES) : '../' . $slug . '/') . '">' . __('View board') . '</a>]</p>'
		. '<p><b>/' . $slug . '/</b> &mdash; ' . countBoardThreads($b['slug']) . ' ' . __('threads') . ', ' . countBoardPosts($b['slug']) . ' ' . __('posts') . ', ' . __('created') . ' ' . formatDate($b['created']) . '</p>'
		. manageBoardForm($id)
		. '<fieldset><legend>' . __('Settings') . '</legend>'
		. (function_exists('flagsStatusNote') ? flagsStatusNote() : '')
		. '<table border="1" cellspacing="0" cellpadding="4"><tr><th>' . __('Setting') . '</th><th>' . __('Current') . '</th><th></th></tr>' . $rows . '</table>'
		. '</fieldset><br>'
		. boardHiddenFormHTML($b)
		. manageBoardFeaturesForm($b)
		. '<fieldset><legend>' . __('Remove board') . '</legend>' . $remove . '</fieldset><br>';
}

// $id 0 = create, otherwise edit slug/title/desc/logo. $prefill is for failed creates
function manageBoardForm($id = 0, $prefill = null) {
	$b = array('id' => 0, 'slug' => '', 'title' => '', 'desc' => '', 'logo' => '', 'locked' => 0);
	$txt_header = __('Create board');
	$board_action = 'add';
	$action = '?boards&amp;new';
	if ($id > 0) {
		$txt_header = __('Edit board');
		$board_action = 'rename';
		$action = '?boards=' . intval($id);
		$found = boardByID($id);
		if (!empty($found)) {
			$b = $found;
		}
	} else if (is_array($prefill)) {
		foreach (array('slug', 'title', 'desc', 'logo') as $k) {
			if (isset($prefill[$k])) {
				$b[$k] = $prefill[$k];
			}
		}
	}
	$b['id'] = intval($b['id']);
	$b['slug'] = htmlentities($b['slug'], ENT_QUOTES);
	$b['title'] = htmlentities($b['title'], ENT_QUOTES);
	$b['desc'] = htmlentities($b['desc'], ENT_QUOTES);
	$b['logo'] = htmlentities($b['logo'], ENT_QUOTES);

	$fileboard_row = '';
	if (function_exists('layoutFileboardFor')) {
		$fileboard_on = layoutFileboardFor($b['slug']);
		if (!$fileboard_on && is_array($prefill) && !empty($prefill['fileboard'])) {
			$fileboard_on = true;
		}
		$fileboard_row = '<tr><td><label for="board_fileboard">' . __('Fileboard layout') . '</label></td><td><label><input type="checkbox" name="board_fileboard" id="board_fileboard" value="1"' . ($fileboard_on ? ' checked' : '') . '> ' . __('Show threads as a file table (No. / Tag / Name / File / Subject / Size / Date / Replies)') . '</label></td></tr>';
	}

	$txt_slug = __('Slug');
	$txt_title = __('Title');
	$txt_desc = __('Description');
	$txt_logo = __('Logo HTML');
	$txt_submit = ($id > 0) ? __('Update') : __('Create board');

	$slug_input = ($id > 0)
		? '<input type="text" name="board_slug" id="slug" value="' . $b['slug'] . '" size="20" maxlength="64" readonly>'
		: '<input type="text" name="board_slug" id="slug" value="' . $b['slug'] . '" size="20" maxlength="64"> <small>' . __('letters, numbers, underscore, hyphen') . '</small>';

	return schanTemplate('mod/boards/manageBoardForm', array('action' => $action, 'board_action' => $board_action, 'b_id' => $b['id'], 'txt_header' => $txt_header, 'txt_slug' => $txt_slug, 'slug_input' => $slug_input, 'txt_title' => $txt_title, 'b_title' => $b['title'], 'txt_desc' => $txt_desc, 'b_desc' => $b['desc'], 'txt_logo' => $txt_logo, 'b_logo' => $b['logo'], 'fileboard_row' => $fileboard_row, 'txt_submit' => $txt_submit));
}
