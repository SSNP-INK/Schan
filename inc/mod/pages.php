<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// manage panel pages

function adminBar() {
	global $account, $loggedin, $isadmin, $returnlink;

	$bq = 'board=' . urlencode(current_board());

	$return = '[<a href="' . $returnlink . '" style="text-decoration: underline;">' . __('Return') . '</a>]';
	if (!$loggedin) {
		return $return;
	}

	if (function_exists('roleIsFake') && roleIsFake($account)) {
		return '[<a href="?' . $bq . '&dashboard">' . __('Dashboard') . '</a>] [<a href="?' . $bq . '&staffpost">' . __('Post') . '</a>] &middot; [<a href="?' . $bq . '&changepassword">' . __('Change Password') . '</a>] [<a href="?logout">' . __('Log Out') . '</a>] &middot; ' . $return;
	}

	// dashboard has all the links, every other manage page gets a Return button
	if (!empty($GLOBALS['schan_manage_dashboard'])) {
		return $return;
	}

	$output = manageReturnButton();

	if ($isadmin && $account['role'] == SCHAN_SUPER_ADMINISTRATOR && function_exists('allBoards') && isset($_GET['staffpost'])) {
		$boards = allBoards();
		$current = current_board();
		if (count($boards) > 1) {
			$options = '';
			foreach ($boards as $b) {
				$url = '?board=' . rawurlencode($b['slug']) . '&staffpost';
				$options .= schanTemplate('mod/manage/adminbar_option', array('value' => htmlentities($url, ENT_QUOTES), 'selected' => ($b['slug'] === $current) ? ' selected' : '', 'slug' => htmlentities($b['slug'])));
			}
			$output .= schanTemplate('mod/manage/adminbar_select', array('options' => $options));
		}
	}

	return $output;
}

// Return button, goes back to the dashboard
function manageReturnButton() {
	$url = '?board=' . urlencode(current_board()) . '&dashboard';
	return schanTemplate('mod/manage/returnbutton', array('url' => htmlentities($url, ENT_QUOTES), 'text' => __('Return')));
}

// dashboard, every manage page grouped
// accounts keep their boards in the board column: '*' (all) or slugs separated by commas, e.g. 'b,g,v'
function accountBoardList($account) {
	$raw = isset($account['board']) ? trim((string)$account['board']) : '';
	if ($raw === '' || $raw === '*') {
		return array('*');
	}
	$out = array();
	foreach (explode(',', $raw) as $slug) {
		$slug = trim($slug);
		if ($slug === '*') {
			return array('*');
		}
		if ($slug !== '' && !in_array($slug, $out, true)) {
			$out[] = $slug;
		}
	}
	return $out ? $out : array('*');
}

function accountCanBoard($account, $slug) {
	$list = accountBoardList($account);
	return ($list[0] === '*' || in_array($slug, $list, true)) && boardHiddenAllowed($account, $slug);
}

function manageDashboard() {
	global $account, $isadmin;

	$e = function ($s) {
		return htmlentities((string) $s, ENT_QUOTES);
	};
	$is_super = isset($account['role']) && $account['role'] == SCHAN_SUPER_ADMINISTRATOR;
	$current = current_board();
	$bq = 'board=' . urlencode($current);

	$boards = array();
	foreach (allBoards() as $b) {
		if ($is_super || accountCanBoard($account, $b['slug'])) {
			$boards[] = $b;
		}
	}

	// open reports per board
	$reports = array();
	$report_total = 0;
	$report_board = '';
	if (SCHAN_REPORT && $isadmin) {
		$saved = isset($GLOBALS['schan_forced_board']) ? $GLOBALS['schan_forced_board'] : null;
		foreach ($boards as $b) {
			$GLOBALS['schan_forced_board'] = $b['slug'];
			$n = count(allReports());
			$reports[$b['slug']] = $n;
			$report_total += $n;
			if ($n > 0 && $report_board === '') {
				$report_board = $b['slug'];
			}
		}
		$GLOBALS['schan_forced_board'] = $saved;
	}

	// boards
	$rows = '';
	foreach ($boards as $b) {
		$slug = $b['slug'];
		$sq = 'board=' . urlencode($slug);
		$links = array();
		if ($isadmin) {
			if ($is_super) {
				$links[] = manageDashLink('?' . $sq . '&boards=' . intval($b['id']), __('edit'));
			}
			$links[] = manageDashLink('?' . $sq . '&bans', __('bans'));
			if (SCHAN_REPORT) {
				$links[] = manageDashLink('?' . $sq . '&reports', __('reports') . ' (' . intval($reports[$slug]) . ')');
			}
		}
		$rows .= schanTemplate('mod/dashboard/dashboard_board', array(
			'url' => $e(modBoardURL($slug)),
			'slug' => $e($slug),
			'title' => ($b['title'] !== '' ? ' - ' . $e($b['title']) : ''),
			'locked' => (!empty($b['locked']) ? ' <small>(' . __('locked') . ')</small>' : ''),
			'links' => implode('] [', $links),
		));
	}
	if (empty($boards)) {
		$rows .= schanTemplate('mod/dashboard/dashboard_empty', array('text' => __('No boards yet.')));
	}
	if ($is_super) {
		$rows .= schanTemplate('mod/dashboard/dashboard_newboard', array('url' => '?' . $bq . '&boards&new', 'text' => __('Create new board')));
	}
	$out = manageDashSection(__('Boards'), $rows);

	// admin
	if ($isadmin) {
		$rb = ($report_board !== '') ? $report_board : ($current !== '' ? $current : (isset($boards[0]) ? $boards[0]['slug'] : ''));
		$items = array();
		if (SCHAN_REPORT) {
			$items[] = manageDashLink('?board=' . urlencode($rb) . '&reports', __('Report queue') . ' (' . $report_total . ')');
		}
		if (function_exists('pendingCount') && extensionEnabled('pending') && (reqmodMediaEnabled() || reqmodLinksEnabled() || pendingCount() > 0)) {
			$items[] = manageDashLink('?' . $bq . '&pending', __('Pending approval') . ' (' . pendingCount() . ')');
		}
		$items[] = manageDashLink('?' . $bq . '&bans', __('Ban list'));
		$items[] = manageDashLink('?' . $bq . '&keywords', __('Keywords'));
		if (countriesAvailable()) {
			$items[] = manageDashLink('?' . $bq . '&countries', __('Countries'));
		}
		if ($is_super) {
			$items[] = manageDashLink('?' . $bq . '&accounts', __('Manage users'));
		}
		$items[] = manageDashLink('?' . $bq . '&modlog', __('Moderation log'));
		$items[] = manageDashLink('?' . $bq . '&pages', __('Static pages'));
		if (function_exists('manageHomeEntry') && extensionEnabled('home')) {
			$items[] = manageDashLink('?' . $bq . '&home', __('Home page'));
		}
		$items[] = manageDashLink('?' . $bq . '&rebuild', __('Rebuild'));
		if ($is_super) {
			$items[] = manageDashLink('?' . $bq . '&capcodes', __('Capcodes'));
			$items[] = manageDashLink('?' . $bq . '&extensions', __('Extensions'));
			$items[] = manageDashLink('?' . $bq . '&config', __('Configuration'));
		}
		$out .= manageDashSection(__('Administration'), '<li>' . implode('</li><li>', $items) . '</li>');
	}

	// site update from GitHub (super-admins only; the handler is in imgboard.php)
	if ($is_super) {
		$git = schanGitInfo();
		if ($git['git']) {
			$out .= manageDashSection(__('Site update'), schanTemplate('mod/dashboard/dashboard_update', array(
				'bq' => $bq,
				'commit' => $e($git['head']),
				'branch' => $e($git['branch']),
				'txt_update' => __('Update from GitHub'),
				'txt_note' => __('Fetches the latest commits from github.com/SSNP-INK/Schan, keeping local changes and config.'),
			)));
		}
	}

	// janitors: approval queue
	if (!$isadmin && function_exists('roleIsJanitor') && roleIsJanitor($account) && function_exists('pendingCount') && extensionEnabled('pending')) {
		$out .= manageDashSection(__('Moderation'), '<li>' . manageDashLink('?' . $bq . '&pending', __('Pending approval') . ' (' . pendingCount() . ')') . '</li>');
	}

	// search
	if (!empty($boards) && function_exists('searchPage') && extensionEnabled('search')) {
		$opts = '';
		foreach ($boards as $b) {
			$opts .= schanTemplate('mod/dashboard/dashboard_option', array('value' => $e($b['slug']), 'selected' => ($b['slug'] === $current ? ' selected' : ''), 'slug' => $e($b['slug'])));
		}
		$out .= manageDashSection(__('Search'), schanTemplate('mod/dashboard/dashboard_search', array('txt_phrase' => __('Phrase'), 'options' => $opts, 'txt_search' => __('Search'))));
	}

	// account
	$out .= manageDashSection(__('User account'), schanTemplate('mod/dashboard/dashboard_account', array(
		'txt_logged_in' => __('Logged in as'),
		'username' => $e($account['username']),
		'bq' => $bq,
		'txt_change_password' => __('Change Password'),
		'txt_log_out' => __('Log Out'),
	)));

	return $out;
}

// one link / one box of the dashboard (html in templates/mod/dashboard.html)
function manageDashLink($href, $text) {
	return schanTemplate('mod/dashboard/dashboard_link', array('href' => $href, 'text' => $text));
}

function manageDashSection($legend, $items) {
	return schanTemplate('mod/dashboard/dashboard_section', array('legend' => $legend, 'items' => $items));
}

function managePage($text, $onload = '') {
	$adminbar = adminBar();
	$txt_manage_mode = __('Manage mode');

	$switcher = boardSwitcher();

	$body = schanTemplate('mod/manage/managePage_body', array('onload' => $onload, 'switcher' => $switcher, 'adminbar' => $adminbar));
	$body .= bannerHTML() . schanTemplate('mod/manage/managePage', array('txt_manage_mode' => $txt_manage_mode, 'text' => $text));
	global $loggedin;
	if (!empty($loggedin) && empty($GLOBALS['schan_manage_dashboard']) && !(function_exists('roleIsFake') && isset($GLOBALS['account']) && roleIsFake($GLOBALS['account']))) {
		$body .= schanTemplate('mod/manage/page_returnbox', array('button' => manageReturnButton()));
	}
	$body .= '<hr>';
	return pageHeader('') . $body . manageQuickActionsJS() . pageFooter();
}

// delete / sticky / approve etc run in the background and the page reloads in place
// (no "Deleted ..." page). EDIT and B open forms so those still navigate. scroll position is kept
function manageQuickActionsJS() {
	return schanTemplate('mod/manage/manageQuickActionsJS');
}

function manageOnLoad($page) {
	switch ($page) {
		case 'accounts':
		case 'login':
			return ' onload="document.schan.username.focus();"';
		case 'bans':
			return ' onload="document.schan.ip.focus();"';
		case 'keywords':
			return ' onload="document.schan.text.focus();"';
		case 'staffpost':
			return ' onload="document.schan.message.focus();"';
		case 'boards':
			return ' onload="document.schan.slug.focus();"';
		case 'countries':
			return ' onload="document.schan.codes.focus();"';
	}
}

function manageLogInForm() {
	$txt_login = __('Log In');
	$txt_login_prompt = __('Enter a username and password');
	$captcha_inner_html = '';
	if (SCHAN_MANAGECAPTCHA === 'hcaptcha') {
		$captcha_inner_html = schanTemplate('mod/login/login_captcha_hcaptcha', array('site' => SCHAN_HCAPTCHA_SITE));
	} else if (SCHAN_MANAGECAPTCHA === 'recaptcha') {
		$captcha_inner_html = schanTemplate('mod/login/login_captcha_recaptcha', array('site' => SCHAN_RECAPTCHA_SITE));
	} else if (SCHAN_MANAGECAPTCHA) {
		$captcha_inner_html = schanTemplate('mod/login/login_captcha_image', array('txt_enter' => __('(enter the text below)'), 'root' => installRootURL()));
	}
	$managekey = isset($_GET['manage']) ? htmlentities($_GET['manage'], ENT_QUOTES) : '';
	// post back to the current address, only a manage key typed in the url needs carrying over
	$manageaction = $managekey === '' ? '' : '?manage=' . $managekey;
	return schanTemplate('mod/login/manageLogInForm', array('manageaction' => $manageaction, 'txt_login_prompt' => $txt_login_prompt, 'captcha_inner_html' => $captcha_inner_html, 'txt_login' => $txt_login));
}

function manageModerationLog($offset) {
	$offset = intval($offset);
	$limit = 50;

	$logs = array();
	$previous = current_board();
	foreach (manageVisibleBoards() as $b) {
		$GLOBALS['schan_forced_board'] = $b['slug'];
		$chunk = getLogs($offset, $limit);
		foreach ($chunk as $row) {
			$row['board'] = $b['slug'];
			$logs[] = $row;
		}
	}
	$GLOBALS['schan_forced_board'] = $previous;

	usort($logs, function ($a, $b) {
		return $b['timestamp'] - $a['timestamp'];
	});
	$logs = array_slice($logs, 0, $limit);

	$u = array();
	$text = '';
	foreach ($logs as $log) {
		if (!isset($u[$log['account']])) {
			$username = '';
			if ($log['account'] > 0) {
				$a = accountByID($log['account']);
				if (!empty($a)) {
					$username = $a['username'];
				}
			}
			$u[$log['account']] = $username;
		}
		$board_tag = isset($log['board']) && $log['board'] !== '' ? '<span class="boardtag">[' . htmlentities($log['board']) . ']</span> ' : '';
		$text .= '<tr><td>' . formatDate($log['timestamp']) . '</td><td>' . htmlentities($u[$log['account']]) . '</td><td>' . $board_tag . $log['message'] . '</td></tr>';
	}

	if ($text == '') {
		$text = '<i>' . __('No logs.') . '</i>';
	}

	$txt_moderation_log = __('Moderation log');
	$nav = '';
	if ($offset > 0) {
		$nav .= '<a href="?modlog=' . ($offset - $limit) . '">Previous ' . $limit . '</a> ';
	}
	if (count($logs) == $limit) {
		$nav .= '<a href="?modlog=' . ($offset + $limit) . '">Next ' . $limit . '</a> ';
	}
	$nav_top = '';
	$nav_bottom = '';
	if ($nav != '') {
		$nav_top = $nav . '<br><br>';
		$nav_bottom = '<br><br>' . $nav;
	}
	return schanTemplate('mod/log/manageModerationLog', array('nav_top' => $nav_top, 'txt_moderation_log' => $txt_moderation_log, 'text' => $text, 'nav_bottom' => $nav_bottom));
}

// text mod link with a [label]
function manageTextLink($params, $label, $disabled = false) {
	$text = '[' . $label . ']';
	if ($disabled) {
		return '<span class="managebtn managebtn-disabled" style="margin:0 6px 0 0;opacity:.5;">' . htmlentities($text) . '</span>';
	}
	$url = (defined('SCHAN_MODVIEW') ? modBoardURL(isset($params['board']) ? $params['board'] : current_board()) : '') . '?';
	$sep = '';
	foreach ($params as $k => $v) {
		$url .= $sep . rawurlencode($k) . '=' . rawurlencode($v);
		$sep = '&amp;';
	}
	if (function_exists('manageCsrfAppendToURL')) {
		$url = manageCsrfAppendToURL($url, $sep);
	}
	return '<a href="' . $url . '" class="managebtn" style="margin:0 6px 0 0;text-decoration:none;">' . htmlentities($text) . '</a>';
}


function manageEditPostForm($post) {
	$board = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	$id = intval($post['id']);
	$message = preg_replace('#<br\s*/?>\n?#i', "\n", (string)$post['message']);
	$action = '?edit=' . $id . '&amp;board=' . rawurlencode($board);

	$out = '<fieldset><legend>' . sprintf(__('Edit post %s'), '&gt;&gt;' . $id) . '</legend>';
	$out .= buildPost($post, SCHAN_INDEXPAGE, false, true);
	$out .= '<form method="post" action="' . $action . '" style="margin-top:8px;">';
	$ep = function_exists('postEditsApply') ? postEditsApply($post) : $post;
	$cur_name = html_entity_decode((string)$ep['name'], ENT_QUOTES, 'UTF-8');
	$cur_subject = html_entity_decode((string)$ep['subject'], ENT_QUOTES, 'UTF-8');
	$out .= '<div style="margin-bottom:6px;"><b>' . __('Name') . '</b> <input type="text" name="name" value="' . htmlspecialchars($cur_name, ENT_QUOTES) . '" size="30" maxlength="' . intval(SCHAN_MAXNAME) . '"> '
		. '<b>' . __('Subject') . '</b> <input type="text" name="subject" value="' . htmlspecialchars($cur_subject, ENT_QUOTES) . '" size="40" maxlength="' . intval(SCHAN_MAXSUBJECT) . '"></div>';
	$out .= '<div style="margin-bottom:4px;"><b>' . __('Message') . '</b> <small>(' . __('stored HTML: line breaks are shown as new lines') . ')</small></div>';
	$out .= '<textarea name="message" rows="14" style="width:100%;box-sizing:border-box;font-family:monospace;">' . htmlspecialchars($message, ENT_QUOTES) . '</textarea><br>';
	$out .= '<label><input type="checkbox" name="editednote" value="1"> ' . __('Add an "(edited by staff)" note') . '</label><br><br>';
	$out .= '<input type="submit" value="' . __('Save') . '" class="managebutton"> ';
	$out .= '<a href="?board=' . rawurlencode($board) . '">[' . __('Cancel') . ']</a>';
	$out .= '</form></fieldset>';
	return $out;
}

// MOVE as a text link, clicking cycles to the next board
// target goes in the url so the handler in imgboard.php gets it
function manageMoveControl($post, $compact = false) {
	global $account, $isadmin;

	if (!$isadmin) {
		return '';
	}
	if (!isset($account['role']) || $account['role'] != SCHAN_SUPER_ADMINISTRATOR) {
		return '';
	}
	if ($post['parent'] != SCHAN_NEWTHREAD) {
		return '';
	}

	$source = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	$boards = allBoards();
	if (count($boards) < 2) {
		return '';
	}

	// every board except this one
	$targets = array();
	foreach ($boards as $b) {
		if ($b['slug'] === $source) {
			continue;
		}
		$targets[] = $b['slug'];
	}
	if (empty($targets)) {
		return '';
	}

	// one [MOVE] link per destination, labelled with its slug
	$out = '';
	foreach ($targets as $dest) {
		$out .= '<a href="' . (defined('SCHAN_MODVIEW') ? htmlentities(modBoardURL($source), ENT_QUOTES) : '') . '?move=' . intval($post['id'])
			. '&amp;from=' . rawurlencode($source)
			. '&amp;to=' . rawurlencode($dest)
			. '" class="managebtn" style="margin:0 6px 0 0;text-decoration:none;"'
			. ' onclick="return confirm(\'' . __('Move this thread to the selected board?') . '\');">[MOVE:' . htmlentities($dest) . ']</a>';
	}
	return $out;
}

function manageInlineModeration($post) {
	global $isadmin;
	$id = $post['id'];
	$post_board = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	$btn = function ($params, $label, $disabled = false) use ($post_board) {
		return manageTextLink(array_merge(array('board' => $post_board), $params), $label, $disabled);
	};
	if (function_exists('roleIsFake') && roleIsFake(isset($GLOBALS['account']) ? $GLOBALS['account'] : array())) {
		return '';
	}
	$out = '<div class="inlinemod" style="margin:4px 0 8px 0;">';

	if (function_exists('roleIsJanitor') && roleIsJanitor(isset($GLOBALS['account']) ? $GLOBALS['account'] : array())) {
		if (isset($post['moderated']) && $post['moderated'] == 0) {
			$out .= $btn(array('approve' => $id), 'APPROVE');
			$out .= $btn(array('delete' => $id), 'REJECT');
		}
		if (function_exists('pendingGet')) {
			$pend = pendingGet($id);
			if (!empty($pend['media'])) {
				$out .= $btn(array('approvemedia' => $id), 'APPROVE MEDIA');
			}
			if (!empty($pend['links'])) {
				$out .= $btn(array('approvelinks' => $id), 'APPROVE LINKS');
			}
		}
		$out .= $btn(array('delete' => $id), 'D');
		if ($post['file'] != '') {
			$out .= $btn(array('deletefile' => $id, 'placeholder' => 1), 'F');
			if (function_exists('spoilerIs') && function_exists('spoilerSet')) {
				$out .= $btn(array('spoiler' => $id, 'setspoiler' => 1), 'S');
			}
		} else if (function_exists('mediaExtrasFor') && !empty(mediaExtrasFor($post_board, $id))) {
			$out .= $btn(array('deletefile' => $id, 'placeholder' => 1), 'F');
		}
		return $out . '</div>';
	}

	$ban = banByIP($post['ip']);

	if (isset($post['moderated']) && $post['moderated'] == 0) {
		$out .= $btn(array('approve' => $id), 'APPROVE');
	}

	if (function_exists('pendingGet')) {
		$pend = pendingGet($id);
		if (!empty($pend['media'])) {
			$out .= $btn(array('approvemedia' => $id), 'APPROVE MEDIA');
		}
		if (!empty($pend['links'])) {
			$out .= $btn(array('approvelinks' => $id), 'APPROVE LINKS');
		}
	}

	$out .= $btn(array('delete' => $id), 'D');

	if ($post['file'] != '') {
		$out .= $btn(array('deletefile' => $id, 'placeholder' => 1), 'F');
		if (function_exists('spoilerIs') && function_exists('spoilerSet')) {
			$out .= $btn(array('spoiler' => $id, 'setspoiler' => 1), 'S');
		}
	}

	if (!(function_exists('roleIsFake') && roleIsFake(isset($GLOBALS['account']) ? $GLOBALS['account'] : array()))) {
		$out .= $btn(array('edit' => $id), 'EDIT');
	}

	$out .= $btn(array('bans' => $post['ip'], 'posts' => $id), 'B', ($ban || !$isadmin));

	if (function_exists('trustedIPCheck') && extensionEnabled('trust')) {
		$out .= $btn(array('trustip' => $id, 'settrust' => 1), 'WHITELIST');
	}

	if ($post['parent'] == SCHAN_NEWTHREAD) {
		$out .= $btn(array('sticky' => $id, 'setsticky' => 1), 'STICKY');
		$out .= $btn(array('lock' => $id, 'setlock' => 1), 'LOCK');
	}

	if (SCHAN_REPORT) {
		$reports = reportsByPost($id);
		if (count($reports) > 0) {
			$out .= $btn(array('clearreports' => $id), 'APPROVE (' . count($reports) . ')');
		}
	}

	$out .= manageMoveControl($post);

	return $out . '</div>';
}

function manageReportsPage($ip) {
	$posts = array();
	$report_counts = array();
	$previous = current_board();

	foreach (manageVisibleBoards() as $b) {
		$GLOBALS['schan_forced_board'] = $b['slug'];
		$reports = allReports();
		foreach ($reports as $report) {
			if ($ip != '' && $report['ip'] != $ip && $report['ip'] != hashData($ip)) {
				continue;
			}
			$post = postByID($report['post']);
			if (empty($post)) {
				continue;
			}
			$post['board'] = $b['slug'];
			$post['show_boardtag'] = true;
			if ($ip == '') {
				$post['reportedby'] = $report['ip'];
				if (!isset($report_counts[$report['ip']])) {
					$report_counts[$report['ip']] = 0;
				}
				$report_counts[$report['ip']]++;
			}
			$posts[] = $post;
		}
	}
	$GLOBALS['schan_forced_board'] = $previous;

	$txt_reported = __('Reported posts');
	if ($ip != '') {
		if (count($posts) == 1) {
			$format = __('%1$d report by %2$s');
		} else {
			$format = __('%1$d reports by %2$s');
		}
		$txt_reported = sprintf($format, count($posts), '<a href="?bans=' . htmlentities($ip, ENT_QUOTES) . '">' . htmlentities($ip) . '</a>');
	}

	$post_html = '';
	foreach ($posts as $post) {
		if ($post_html != '') {
			$post_html .= '<tr><td colspan="2"><hr></td></tr>';
		}

		if (isset($post['reportedby'])) {
			$reportedby_html = '<a href="?bans=' . htmlentities($post['reportedby'], ENT_QUOTES) . '">' . ipDisplayHTML($post['reportedby']) . '</a>';
			if ($report_counts[$post['reportedby']] > 1) {
				$reportedby_html .= ' <a href="?reports=' . htmlentities($post['reportedby'], ENT_QUOTES) . '">(' . sprintf(__('%d reports'), $report_counts[$post['reportedby']]) . ')</a>';
			}

			$post_html .= '<tr><td colspan=""><small>' . sprintf(__('Reported by %s'), $reportedby_html) . '</small></td></tr>';
		}

		$post_html .= '<tr><td>' . buildPost($post, SCHAN_INDEXPAGE, false, true) . manageInlineModeration($post) . '</td></tr>';
	}

	if ($post_html == '') {
		$post_html = '<i>' . __('There are currently no reported posts.') . '</i>';
	}

	return schanTemplate('mod/reports/manageReportsPage', array('txt_reported' => $txt_reported, 'post_html' => $post_html));
}

// pending media / links / posts from all boards, approve or reject
function managePendingPage() {
	$posts = function_exists('pendingPostsAllBoards') ? pendingPostsAllBoards(100) : array();
	$pend_acc = isset($GLOBALS['account']) ? $GLOBALS['account'] : array();
	if (!(isset($pend_acc['role']) && $pend_acc['role'] == SCHAN_SUPER_ADMINISTRATOR)) {
		$posts = array_values(array_filter($posts, function ($p) use ($pend_acc) {
			return accountCanBoard($pend_acc, $p['board']);
		}));
	}
	$e = function ($v) {
		return htmlentities((string) $v, ENT_QUOTES);
	};

	$rows = '';
	foreach ($posts as $post) {
		$id = intval($post['id']);
		$slug = $post['board'];
		$pend = $post['pending'];
		$btn = function ($params, $label, $confirm = '') use ($slug) {
			$params = array_merge(array('board' => $slug), $params);
			$url = (defined('SCHAN_MODVIEW') ? modBoardURL($slug) : '') . '?';
			$sep = '';
			foreach ($params as $k => $v) {
				$url .= $sep . rawurlencode($k) . '=' . rawurlencode($v);
				$sep = '&amp;';
			}
			if (function_exists('manageCsrfAppendToURL')) {
				$url = manageCsrfAppendToURL($url, $sep);
			}
			return '<a href="' . $url . '" class="managebtn" style="margin:0 6px 0 0;text-decoration:none;"'
				. ($confirm !== '' ? ' onclick="return confirm(\'' . $confirm . '\');"' : '') . '>[' . $label . ']</a>';
		};

		$what = array();
		if (!empty($pend['media'])) {
			$what[] = __('media');
		}
		if (!empty($pend['links'])) {
			$what[] = __('links');
		}
		if (isset($post['moderated']) && $post['moderated'] == 0) {
			$what[] = __('post');
		}

		$actions = '';
		if (!empty($pend['media'])) {
			$actions .= $btn(array('pendingreturn' => 1, 'approvemedia' => $id), __('APPROVE MEDIA'));
		}
		if (!empty($pend['links'])) {
			$actions .= $btn(array('pendingreturn' => 1, 'approvelinks' => $id), __('APPROVE LINKS'));
		}
		if (isset($post['moderated']) && $post['moderated'] == 0) {
			$actions .= $btn(array('pendingreturn' => 1, 'approve' => $id), __('APPROVE POST'));
		}
		if (!empty($pend['media']) && !empty($pend['links'])) {
			$actions .= $btn(array('pendingreturn' => 1, 'approve' => $id), __('APPROVE ALL'));
		}
		$actions .= $btn(array('pendingreturn' => 1, 'delete' => $id), __('REJECT'), __('Reject and delete this post?'));

		$rows .= '<tr><td><small>/' . $e($slug) . '/ No.' . $id . ' &mdash; ' . __('waiting for') . ': <b>' . $e(implode(', ', $what)) . '</b>'
			. (!empty($pend['time']) ? ' &mdash; ' . $e(formatDate($pend['time'])) : '') . '</small></td></tr>'
			. '<tr><td>' . buildPost($post, SCHAN_INDEXPAGE, false, true)
			. '<div class="inlinemod" style="margin:4px 0 8px 0;">' . $actions . '</div></td></tr>'
			. '<tr><td><hr></td></tr>';
	}

	if ($rows == '') {
		$rows = '<tr><td><i>' . __('Nothing is waiting for approval.') . '</i></td></tr>';
	}

	return '<fieldset><legend>' . __('Pending approval') . ' (' . count($posts) . ')</legend>'
		. '<p><small>' . __('Posts from every board that have media, links or the post itself waiting for approval. Approve shows it to everyone. Reject deletes the whole post.') . '</small></p>'
		. '<table border="0" cellspacing="0" cellpadding="0" width="100%">' . $rows . '</table></fieldset>';
}

function manageChangePasswordForm() {
	$txt_header = __('Change Password');
	$txt_submit = __('Submit');
	return schanTemplate('mod/password/manageChangePasswordForm', array('txt_header' => $txt_header, 'txt_submit' => $txt_submit));
}

function manageAccountForm($id = 0) {
	$a = array(
		'id' => 0,
		'username' => '',
		'password' => '',
		'role' => 0,
		'board' => '*',
	);
	$txt_header = __('Add an account');
	$txt_password_hint = '';
	if ($id > 0) {
		$txt_header = __('Update an account');
		$txt_password_hint = '(' . __('Leave blank to maintain current password') . ')';
		$a = accountByID($id);
		if (!isset($a['board']) || $a['board'] === '') {
			$a['board'] = '*';
		}
	}
	$chosen = accountBoardList($a);
	$all_chosen = ($chosen[0] === '*');

	$a['id'] = htmlentities($a['id'], ENT_QUOTES);
	$a['username'] = htmlentities($a['username'], ENT_QUOTES);

	$txt_username = __('Username');
	$txt_password = __('Password');
	$txt_role = __('Role');
	$txt_board = __('Board');
	$return = schanTemplate('mod/account/manageAccountForm_return', array('a_id' => $a['id'], 'txt_header' => $txt_header, 'txt_username' => $txt_username, 'a_username' => $a['username'], 'txt_password' => $txt_password, 'txt_password_hint' => $txt_password_hint, 'txt_role' => $txt_role));
	$return .= '<option value="0" ' . ($a['role'] == 0 ? ' selected' : '') . '>' . __('Choose a role') . '</option>';
	$return .= '<option value="1" ' . ($a['role'] == 1 ? ' selected' : '') . '>' . __('Super-administrator') . '</option>';
	$return .= '<option value="2" ' . ($a['role'] == 2 ? ' selected' : '') . '>' . __('Administrator') . '</option>';
	$return .= '<option value="3" ' . ($a['role'] == 3 ? ' selected' : '') . '>' . __('Moderator') . '</option>';
	$return .= '<option value="' . SCHAN_JANITOR . '" ' . ($a['role'] == SCHAN_JANITOR ? ' selected' : '') . '>' . __('Janitor') . '</option>';
	$return .= '<option value="' . SCHAN_FAKE . '" ' . ($a['role'] == SCHAN_FAKE ? ' selected' : '') . '>' . __('Fake') . '</option>';
	$return .= '<option value="99" ' . ($a['role'] == 99 ? ' selected' : '') . '>' . __('Disabled') . '</option>';
	$return .= '</select></td></tr>';

	$return .= '<tr><td style="vertical-align:top;">' . $txt_board . '</td><td id="accountBoards">';
	$return .= '<label><input type="checkbox" name="account_board_all" id="account_board_all" value="1"' . ($all_chosen ? ' checked' : '') . '> <b>' . __('All boards') . '</b></label><br>';
	if (function_exists('allBoards')) {
		foreach (allBoards() as $b) {
			$on = !$all_chosen && in_array($b['slug'], $chosen, true);
			$return .= '<label style="display:inline-block;margin-right:10px;"><input type="checkbox" name="account_boards[]" class="account_board_one" value="' . htmlentities($b['slug'], ENT_QUOTES) . '"' . ($on ? ' checked' : '') . ($all_chosen ? ' disabled' : '') . '> /' . htmlentities($b['slug']) . '/</label>';
		}
	}
	$return .= '</td></tr>';
	$return .= '<script type="text/javascript">(function(){var all=document.getElementById("account_board_all");if(!all){return;}var one=document.querySelectorAll(".account_board_one");function sync(){for(var i=0;i<one.length;i++){one[i].disabled=all.checked;if(all.checked){one[i].checked=false;}}}all.addEventListener("change",sync);})();</script>';
	$txt_submit = __('Submit');
	$return .= schanTemplate('mod/account/manageAccountForm_return_2', array('txt_submit' => $txt_submit));
	return $return;
}

function manageAccountsTable() {
	$text = '';
	$allaccounts = allAccounts();
	if (count($allaccounts) > 0) {
		$text .= '<table border="1"><tr><th>' . __('Username') . '</th><th>' . __('Role') . '</th><th>' . __('Board') . '</th><th>' . __('Last active') . '</th><th>&nbsp;</th></tr>';
		foreach ($allaccounts as $account) {
			$lastactive = ($account['lastactive'] > 0) ? formatDate($account['lastactive']) : __('Never');
			$text .= '<tr><td>' . htmlentities($account['username']) . '</td><td>';
			switch (intval($account['role'])) {
				case SCHAN_SUPER_ADMINISTRATOR:
					$text .= __('Super-administrator');
					break;
				case SCHAN_ADMINISTRATOR:
					$text .= __('Administrator');
					break;
				case SCHAN_MODERATOR:
					$text .= __('Moderator');
					break;
				case SCHAN_JANITOR:
					$text .= __('Janitor');
					break;
				case SCHAN_FAKE:
					$text .= __('Fake');
					break;
				case SCHAN_DISABLED:
					$text .= __('Disabled');
					break;
			}
			$board_list = accountBoardList($account);
			$text .= '</td><td>' . ($board_list[0] === '*' ? __('All') : htmlentities(implode(', ', $board_list))) . '</td><td>' . $lastactive . '</td><td><a href="?accounts=' . $account['id'] . '">' . __('update') . '</a></td></tr>';
		}
		$text .= '</table>';
	}
	return $text;
}

function manageBanForm() {
	$txt_ban = __('Add a ban');
	$txt_ban_help = __('Multiple IP addresses may be banned at once by separating each address with a comma.');
	$txt_ban_ip = __('IP Address');
	$txt_ban_expire = __('Expire(sec)');
	$txt_ban_reason = __('Reason');
	$txt_ban_never = __('never');
	$txt_ban_optional = __('Optional.');
	$txt_submit = __('Submit');
	$txt_1h = __('1 hour');
	$txt_1d = __('1 day');
	$txt_2d = __('2 days');
	$txt_1w = __('1 week');
	$txt_2w = __('2 weeks');
	$txt_1m = __('1 month');
	$banmessage_html = '';
	$post_ids = '';
	if (SCHAN_BANMESSAGE && isset($_GET['posts']) && $_GET['posts'] != '') {
		$post_ids = htmlentities($_GET['posts'], ENT_QUOTES);
		$banmessage_html = '<tr><td><label for="message">' . __('Message') . '</label></td><td><input type="text" name="message" id="message"></td><td><small>' . __("Append a message to the post. Optional.") . '</small></td></tr>';
	}
	$ip = isset($_GET['bans']) ? htmlentities($_GET['bans'], ENT_QUOTES) : '';
	return schanTemplate('mod/ban/manageBanForm', array('post_ids' => $post_ids, 'txt_ban' => $txt_ban, 'txt_ban_ip' => $txt_ban_ip, 'ip' => $ip, 'txt_submit' => $txt_submit, 'txt_ban_expire' => $txt_ban_expire, 'txt_1h' => $txt_1h, 'txt_1d' => $txt_1d, 'txt_2d' => $txt_2d, 'txt_1w' => $txt_1w, 'txt_2w' => $txt_2w, 'txt_1m' => $txt_1m, 'txt_ban_never' => $txt_ban_never, 'txt_ban_reason' => $txt_ban_reason, 'txt_ban_optional' => $txt_ban_optional, 'banmessage_html' => $banmessage_html, 'txt_ban_help' => $txt_ban_help));
}

function manageBansTable() {
	$text = '';
	$allbans = allBans();
	if (count($allbans) > 0) {
		$appeals = array();
		foreach ($allbans as $ban) {
			$appeals[$ban['id']] = function_exists('appealForBan') ? appealForBan($ban) : null;
		}
		$pending = count(array_filter($appeals));
		if ($pending > 0) {
			$text .= '<p><b>' . sprintf(__('%d ban appeal(s) waiting for review.'), $pending) . '</b></p>';
		}
		$text .= '<table border="1"><tr><th>' . __('IP Address') . '</th><th>' . __('Board') . '</th><th>' . __('Set At') . '</th><th>' . __('Expires') . '</th><th>' . __('Reason') . '</th><th>' . __('Appeal') . '</th><th>&nbsp;</th></tr>';
		foreach ($allbans as $ban) {
			$expire = ($ban['expire'] > 0) ? formatDate($ban['expire']) : __('Does not expire');
			$reason = ($ban['reason'] == '') ? '&nbsp;' : htmlentities($ban['reason']);
			$board = isset($ban['board']) && $ban['board'] !== '' ? $ban['board'] : '*';
			$appeal = $appeals[$ban['id']];
			if ($appeal) {
				$appeal_html = '<div style="max-width:320px;white-space:pre-wrap;word-wrap:break-word;">' . htmlentities($appeal['text'], ENT_QUOTES) . '</div><small>' . formatDate($appeal['time']) . '</small>';
			} else {
				$appeal_html = '&nbsp;';
			}
			$ip_cell = ipDisplayHTML($ban['ip']) . (function_exists('manageCountryTag') ? manageCountryTag($ban['ip']) : '');
			$text .= '<tr><td>' . $ip_cell . '</td><td>' . ($board === '*' ? __('All') : htmlentities($board)) . '</td><td>' . formatDate($ban['timestamp']) . '</td><td>' . $expire . '</td><td>' . $reason . '</td><td>' . $appeal_html . '</td><td><a href="' . (function_exists('manageCsrfAppendToURL') ? manageCsrfAppendToURL('?bans&lift=' . $ban['id'], '&') : '?bans&lift=' . $ban['id']) . '">' . __('lift') . '</a></td></tr>';
		}
		$text .= '</table>';
	}
	return $text;
}

function manageEditKeyword($id) {
	$id = intval($id);

	$v_text = '';
	$v_action = '';
	$v_replace = '';
	$v_time = '';
	$regexp_hidden = '';
	if ($id > 0) {
		$keyword = keywordByID($id);
		if (empty($keyword)) {
			fancyDie(__("Sorry, there doesn't appear to be a keyword with that ID."));
		}
		$raw_text = (string)$keyword['text'];
		if (stripos($raw_text, 'regexp:') === 0) {
			$raw_text = substr($raw_text, 7);
			$regexp_hidden = '<input type="hidden" name="regexp" value="1">';
		}
		$v_text = htmlentities($raw_text, ENT_QUOTES);
		$v_action = (string)$keyword['action'];
		if (strpos($v_action, 'replace:') === 0) {
			$v_replace = htmlentities(substr($v_action, 8), ENT_QUOTES);
			$v_action = 'filter';
		} else if (strpos($v_action, 'ban:') === 0) {
			$v_time = keywordBanHuman(intval(substr($v_action, 4)));
			$v_action = 'ban';
		} else if (preg_match('/^ban(\d+)(h|d|w|m)$/', $v_action, $bm)) {
			$preset_secs = array('h' => 3600, 'd' => 86400, 'w' => 604800, 'm' => 2592000);
			$v_time = keywordBanHuman(intval($bm[1]) * $preset_secs[$bm[2]]);
			$v_action = 'ban';
		} else if ($v_action === 'ban0') {
			$v_action = 'ban';
		}
	}

	$txt_keyword = __('Keyword');
	$txt_keywords = __('Keywords');
	$txt_action = __('Action');
	$txt_submit = $id > 0 ? __('Update') : __('Add');

	$return = schanTemplate('mod/keywords/manageEditKeyword_return', array('id' => $id, 'txt_keywords' => $txt_keywords, 'txt_keyword' => $txt_keyword, 'v_text' => $v_text, 'txt_action' => $txt_action));
	$return .= '<option value="delete"' . ($v_action == 'delete' ? ' selected' : '') . '>' . __('Delete') . '</option>';
	$return .= '<option value="ban"' . ($v_action == 'ban' ? ' selected' : '') . '>' . __('Ban (delete + ban poster)') . '</option>';
	$return .= '<option value="filter"' . ($v_action == 'filter' ? ' selected' : '') . '>' . __('Filter (replace word)') . '</option>';
	if ($v_action !== '' && !in_array($v_action, array('delete', 'ban', 'filter'), true)) {
		$return .= '<option value="' . htmlentities($v_action, ENT_QUOTES) . '" selected>' . htmlentities($v_action, ENT_QUOTES) . '</option>';
	}
	$script = '<script type="text/javascript">(function(){var s=document.getElementsByName("action")[0];if(!s){return;}function t(){var b=document.getElementById("kw-ban-row"),f=document.getElementById("kw-filter-row");if(b){b.style.display=(s.value==="ban")?"":"none";}if(f){f.style.display=(s.value==="filter")?"":"none";}}s.addEventListener("change",t);t();})();</script>';
	return $return . schanTemplate('mod/keywords/manageEditKeyword', array('txt_submit' => $txt_submit, 'txt_replace' => __('Replace with'), 'v_replace' => $v_replace, 'txt_time' => __('Ban time'), 'v_time' => htmlentities($v_time, ENT_QUOTES), 'regexp_hidden' => $regexp_hidden)) . $script;
}

function manageKeywordsTable() {
	$text = '';
	$keywords = allKeywords();
	if (count($keywords) > 0) {
		$text .= '<table border="1"><tr><th>' . __('Keyword') . '</th><th>' . __('Action') . '</th><th>' . __('Board') . '</th><th>&nbsp;</th></tr>';
		foreach ($keywords as $keyword) {
			$action = '';
			switch ($keyword['action']) {
				case 'report':
					$action = __('Report');
					break;
				case 'hide':
					$action = __('Hide until approved');
					break;
				case 'delete':
					$action = __('Delete');
					break;
				case 'ban0':
					$action = __('Delete and ban permanently');
					break;
				case 'ban1h':
					$action = __('Delete and ban for 1 hour');
					break;
				case 'ban1d':
					$action = __('Delete and ban for 1 day');
					break;
				case 'ban2d':
					$action = __('Delete and ban for 2 days');
					break;
				case 'ban1w':
					$action = __('Delete and ban for 1 week');
					break;
				case 'ban2w':
					$action = __('Delete and ban for 2 weeks');
					break;
				case 'ban1m':
					$action = __('Delete and ban for 1 month');
					break;
				default:
					if (strpos($keyword['action'], 'ban:') === 0) {
						$ban_secs = intval(substr($keyword['action'], 4));
						$action = $ban_secs > 0 ? sprintf(__('Delete and ban for %s'), keywordBanHuman($ban_secs)) : __('Delete and ban permanently');
					} else if (strpos($keyword['action'], 'replace:') === 0) {
						$action = __('Filter (replace with)') . ': ' . htmlentities(substr($keyword['action'], 8), ENT_QUOTES);
					}
					break;
			}
			$board = isset($keyword['board']) && $keyword['board'] !== '' ? $keyword['board'] : '*';
			$text .= '<tr><td>' . htmlentities($keyword['text']) . '</td><td>' . $action . '</td><td>' . ($board === '*' ? __('All') : htmlentities($board)) . '</td><td><a href="?keywords=' . $keyword['id'] . '">' . __('Edit') . '</a> <a href="' . (function_exists('manageCsrfAppendToURL') ? manageCsrfAppendToURL('?keywords&amp;deletekeyword=' . intval($keyword['id'])) : '?keywords&amp;deletekeyword=' . intval($keyword['id'])) . '">' . __('Delete') . '</a></td></tr>';
		}
		$text .= '</table>';
	}
	return $text;
}

// mod view url: mod.php/<board>/, mod.php/<board>/<page>, mod.php/<board>/res/<id>
function modBoardURL($board, $page = 0, $thread = 0) {
	$url = installRootURL() . '/mod.php/' . rawurlencode($board) . '/';
	if ($thread > 0) {
		return $url . 'res/' . intval($thread) . '.html';
	}
	return $page > 0 ? $url . intval($page) . '.html' : $url;
}

// the real board page as staff see it at mod.php/<board>/ (also N.html, res/<id>.html)
// same as the public page but with mod links in posts and the staff post form
// false if the thread doesn't exist
function modRenderPage($board, $thread_id = 0, $page = 0) {
	$GLOBALS['schan_modview'] = true;
	$thread_id = intval($thread_id);

	if ($thread_id > 0) {
		$op = postByID($thread_id);
		if (empty($op) || $op['parent'] != SCHAN_NEWTHREAD) {
			return false;
		}
		$posts = postsInThreadByID($thread_id);
		if (count($posts) == 0) {
			return false;
		}
		$htmlposts = '';
		$lastpostid = 0;
		foreach ($posts as $post) {
			$htmlposts .= buildPost($post, SCHAN_RESPAGE, false, true);
			$lastpostid = $post['id'];
		}
		if (function_exists('threadStatsHTML') && extensionEnabled('stats')) {
			$htmlposts .= threadStatsHTML($thread_id, $board, $posts, true);
		}
		$html = fixLinksInRes(buildPage($htmlposts, $thread_id, 0, 0, $lastpostid, $board));
		$base = installRootURL() . '/' . rawurlencode($board) . '/res/';
	} else {
		$per_page = max(1, intval(SCHAN_THREADSPERPAGE));
		$threads = allThreads();
		$pages = max(0, (int)ceil(count($threads) / $per_page) - 1);
		$page = max(0, min(intval($page), $pages));
		$htmlposts = '';
		$i = 0;
		foreach (array_slice($threads, $page * $per_page, $per_page) as $thread) {
			$replies = postsInThreadByID($thread['id']);
			$thread['omitted'] = max(0, count($replies) - SCHAN_PREVIEWREPLIES - 1);
			$htmlreplies = array();
			for ($j = count($replies) - 1; $j > $thread['omitted']; $j--) {
				$htmlreplies[] = buildPost($replies[$j], SCHAN_INDEXPAGE, false, true);
			}
			if ($i++ > 0) {
				$htmlposts .= "\n<hr>";
			}
			$htmlposts .= buildPost($thread, SCHAN_INDEXPAGE, false, true) . implode('', array_reverse($htmlreplies));
		}
		$html = buildPage($htmlposts, 0, $pages, $page, 0, $board);
		$base = installRootURL() . '/' . rawurlencode($board) . '/';
	}

	// Janitor / Fake accounts: make sure the staff post form is on the page
	$mod_acc = isset($GLOBALS['account']) ? $GLOBALS['account'] : array();
	if (((function_exists('roleIsJanitor') && roleIsJanitor($mod_acc)) || (function_exists('roleIsFake') && roleIsFake($mod_acc))) && strpos($html, 'name="staffpost"') === false) {
		$staff_form = buildPostForm($thread_id, true, $board);
		$n = 0;
		$html = preg_replace_callback('#<div class="postarea">\s*<form\b[^>]*name="postform".*?</form>\s*</div>#is', function ($m) use ($staff_form) {
			return $staff_form;
		}, $html, 1, $n);
		if ($n === 0) {
			// no public form on this page at all, put it above the posts
			$html = preg_replace_callback('#<form\b[^>]*(?:name|id)="delform"#i', function ($m) use ($staff_form) {
				return $staff_form . $m[0];
			}, $html, 1, $n);
		}
	}

	// base href so images/scripts/forms load from the public page, nav stays in the mod view
	$html = preg_replace('/<head>/i', '<head><base href="' . htmlentities($base, ENT_QUOTES) . '">', $html, 1);
	$in_thread = $thread_id > 0;
	$html = preg_replace_callback('/\b(href|action)="([^"#]*)(#[^"]*)?"/', function ($m) use ($board, $in_thread) {
		$u = $m[2];
		$frag = isset($m[3]) ? $m[3] : '';
		$to = null;
		if ($in_thread) {
			if (preg_match('#^(?:res/)?(\d+)\.html$#', $u, $x)) {
				$to = modBoardURL($board, 0, $x[1]);
			} else if (preg_match('#^\.\./(\d+)\.html$#', $u, $x)) {
				$to = modBoardURL($board, $x[1]);
			} else if ($u === '../' || $u === '..' || $u === '../index.html') {
				$to = modBoardURL($board);
			}
		} else {
			if (preg_match('#^res/(\d+)\.html$#', $u, $x)) {
				$to = modBoardURL($board, 0, $x[1]);
			} else if (preg_match('#^(\d+)\.html$#', $u, $x)) {
				$to = modBoardURL($board, $x[1]);
			} else if ($u === 'index.html' || $u === './') {
				$to = modBoardURL($board);
			}
		}
		return $to === null ? $m[0] : $m[1] . '="' . htmlentities($to, ENT_QUOTES) . $frag . '"';
	}, $html);

	// #123 links have to stay on this page even with the base href
	$inject = schanTemplate('mod/manage/modRenderPage_inject');
	$inject .= manageQuickActionsJS();
	$pos = strripos($html, '</body>');
	if ($pos !== false) {
		$html = substr($html, 0, $pos) . $inject . substr($html, $pos);
	} else {
		$html .= $inject;
	}
	return $html;
}

// link for the IP shown next to a post in the mod view: every post by that IP (mod.php/<board>/ip/<ip>.html)
// older posts only have a hash of the IP, those use the hash (ip/h-<hex>.html) so they can still be listed
function modIPPostsLink($board, $stored) {
	$stored = (string)$stored;
	$real = function_exists('ipMapReveal') ? ipMapReveal($stored) : $stored;
	if ($real !== '' && @inet_pton($real) !== false) {
		$seg = rawurlencode($real);
	} else if ($stored !== '') {
		$seg = 'h-' . bin2hex($stored);
	} else {
		return htmlentities(modBoardURL($board), ENT_QUOTES);
	}
	return htmlentities(modBoardURL($board) . 'ip/' . $seg . '.html', ENT_QUOTES);
}

// what an ip/<segment>.html address means: array(real ip or '', stored hash/ip to match), false if it is neither
function modIPSegment($seg) {
	$seg = (string)$seg;
	if (preg_match('/^h-([a-f0-9]{1,200})$/i', $seg, $m) && strlen($m[1]) % 2 == 0) {
		$stored = hex2bin($m[1]);
		return ($stored === false || $stored === '') ? false : array('', $stored);
	}
	if (@inet_pton($seg) === false) {
		return false;
	}
	return array($seg, hashData($seg));
}

// the newest SCHAN_IPVIEW_MAX posts by an IP on every board, oldest first
function modPostsByIP($real, $stored) {
	if (!storeSupported()) {
		return array();
	}
	$match = "'" . storeEsc($stored) . "'";
	if ($real !== '') {
		$match .= ", '" . storeEsc($real) . "'";
	}
	$rows = storeRows("SELECT * FROM `" . SCHAN_DBPOSTS . "` WHERE `ip` IN (" . $match . ") ORDER BY `timestamp` DESC, `id` DESC LIMIT " . max(1, (int)schanOpt('SCHAN_IPVIEW_MAX', 500)));
	return array_reverse($rows);
}

// mod.php/<board>/ip/<ip>.html: every post by that IP, drawn like ordinary posts on a normal page.
// false if the address is not an IP
function modRenderIPPage($board, $segment) {
	$GLOBALS['schan_modview'] = true;
	if (empty($GLOBALS['isadmin'])) {
		return false; // same people who see IPs next to posts
	}
	$ip = modIPSegment($segment);
	if ($ip === false) {
		return false;
	}

	$prev = isset($GLOBALS['schan_forced_board']) ? $GLOBALS['schan_forced_board'] : null;
	$htmlposts = '';
	foreach (modPostsByIP($ip[0], $ip[1]) as $post) {
		if ($post['board'] === '' || empty(boardBySlug($post['board']))) {
			continue;
		}
		// buildPost and the helpers it calls look at the "current" board, so point it at this post's board
		$GLOBALS['schan_forced_board'] = $post['board'];
		$post['overboard'] = true; // board tag by the name, links that name the board
		$post['omitted'] = 0;
		$htmlposts .= buildPost($post, SCHAN_INDEXPAGE, false, true);
	}
	$GLOBALS['schan_forced_board'] = $prev;

	// links to a thread open it in the mod view
	$root = preg_quote(installRootURL(), '#');
	$htmlposts = preg_replace_callback('#href="' . $root . '/([a-z0-9_-]{1,64})/res/(\d+)\.html(\#[^"]*)?"#i', function ($m) {
		return 'href="' . modBoardURL(strtolower($m[1]), 0, $m[2]) . (isset($m[3]) ? $m[3] : '') . '"';
	}, $htmlposts);

	$html = buildPage($htmlposts, -2, 0, 0, 0, $board);

	$base = installRootURL() . '/' . rawurlencode($board) . '/';
	$html = preg_replace('/<head>/i', '<head><base href="' . htmlentities($base, ENT_QUOTES) . '">', $html, 1);
	$inject = schanTemplate('mod/manage/modRenderPage_inject');
	$inject .= manageQuickActionsJS();
	$pos = strripos($html, '</body>');
	if ($pos !== false) {
		$html = substr($html, 0, $pos) . $inject . substr($html, $pos);
	} else {
		$html .= $inject;
	}
	return $html;
}

// --- updating Schan from GitHub (dashboard "Update from GitHub") ---
// Fetches the upstream repo and merges it in, keeping local commits, uncommitted
// changes and inc/instance_config.php. Anything unexpected (conflict, lint
// failure, ...) rolls the whole thing back to the pre-update state; the
// pre-update-<date> safety branch is kept either way.

function schanGitRoot() {
	return dirname(dirname(__DIR__));
}

// runs one git command in $root, $args is the argument list after git itself
// ($ident, when given, is a user.name/user.email pair for merge/stash commits)
function schanGitRun($root, $args, &$out, $ident = array()) {
	$out = array();
	$cmd = 'GIT_TERMINAL_PROMPT=0 ';
	if (is_executable('/usr/bin/timeout')) {
		$cmd .= 'timeout 180 ';
	}
	$cmd .= 'git -C ' . escapeshellarg($root) . ' -c safe.directory=' . escapeshellarg($root);
	foreach ($ident as $a) {
		$cmd .= ' -c ' . escapeshellarg($a);
	}
	foreach ($args as $a) {
		$cmd .= ' ' . escapeshellarg($a);
	}
	$cmd .= ' 2>&1';
	$code = 1;
	exec($cmd, $out, $code);
	return $code;
}

function schanGitInfo() {
	$info = array('git' => false, 'branch' => '', 'head' => '');
	$root = schanGitRoot();
	if (!is_dir($root . '/.git') && !is_file($root . '/.git')) {
		return $info;
	}
	$out = array();
	if (schanGitRun($root, array('rev-parse', '--abbrev-ref', 'HEAD'), $out) === 0) {
		$info['branch'] = trim($out[0]);
	}
	$out = array();
	if (schanGitRun($root, array('rev-parse', '--short', 'HEAD'), $out) === 0) {
		$info['head'] = trim($out[0]);
	}
	$info['git'] = ($info['head'] !== '');
	return $info;
}

function schanGitUpdate($root = null) {
	$msgs = array();
	if ($root === null) {
		$root = schanGitRoot();
	}
	if (!function_exists('exec')) {
		return array(false, array(__('PHP exec() is not available, so git cannot be run.')));
	}
	if (!is_dir($root . '/.git') && !is_file($root . '/.git')) {
		return array(false, array(__('This install is not a git checkout.')));
	}

	$lock = @fopen(sys_get_temp_dir() . '/schan-update-' . md5($root) . '.lock', 'c');
	if (!$lock || !@flock($lock, LOCK_EX | LOCK_NB)) {
		return array(false, array(__('An update is already running.')));
	}

	$state = array('cfg_tmp' => null, 'stash' => null, 'safety' => null);
	$finish = function ($ok) use (&$msgs, $lock) {
		@flock($lock, LOCK_UN);
		@fclose($lock);
		return array($ok, $msgs);
	};
	$restoreConfig = function () use (&$state, $root) {
		if ($state['cfg_tmp'] !== null && is_file($state['cfg_tmp'])) {
			@copy($state['cfg_tmp'], $root . '/inc/instance_config.php');
			@unlink($state['cfg_tmp']);
			$state['cfg_tmp'] = null;
		}
	};
	$dropStash = function () use (&$state, $root) {
		if ($state['stash'] === null) {
			return;
		}
		$out = array();
		if (schanGitRun($root, array('rev-parse', 'refs/stash'), $out) === 0 && trim((string)($out[0] ?? '')) === $state['stash']) {
			schanGitRun($root, array('stash', 'drop'), $out);
			$state['stash'] = null;
		}
	};
	$rollback = function ($why) use (&$state, &$msgs, $root, $restoreConfig, $finish, $dropStash) {
		$out = array();
		schanGitRun($root, array('merge', '--abort'), $out);
		if ($state['safety'] !== null) {
			schanGitRun($root, array('reset', '--hard', $state['safety']), $out);
		}
		if ($state['stash'] !== null) {
			if (schanGitRun($root, array('stash', 'apply', $state['stash']), $out) === 0) {
				$msgs[] = __('Your local changes have been restored.');
				$dropStash();
			} else {
				$msgs[] = __('Your local changes are kept in git stash (git stash list).');
			}
		}
		$restoreConfig();
		$msgs[] = __('Rolled back: ') . $why . '.';
		return $finish(false);
	};
	// identity for merge/stash commits: the web server user may have none configured
	$ident = array();
	$out = array();
	$have_name = schanGitRun($root, array('config', 'user.name'), $out) === 0 && trim((string)($out[0] ?? '')) !== '';
	$out = array();
	$have_mail = schanGitRun($root, array('config', 'user.email'), $out) === 0 && trim((string)($out[0] ?? '')) !== '';
	if (!$have_name || !$have_mail) {
		$ident = array('user.name=Schan Update', 'user.email=schan-update@localhost');
	}
	$git = function ($args, &$out) use ($root, $ident) {
		return schanGitRun($root, $args, $out, $ident);
	};
	$tail = function ($out) {
		$s = trim(implode(' ', array_slice($out, -3)));
		return (strlen($s) > 300) ? substr($s, 0, 300) . '...' : $s;
	};

	$out = array();
	$branch = ($git(array('rev-parse', '--abbrev-ref', 'HEAD'), $out) === 0) ? trim($out[0]) : '';
	if ($branch === '' || $branch === 'HEAD') {
		$msgs[] = __('Not on a branch (detached HEAD), so there is nothing safe to merge into.');
		return $finish(false);
	}
	$out = array();
	$old = ($git(array('rev-parse', 'HEAD'), $out) === 0) ? trim($out[0]) : '';
	if ($old === '') {
		$msgs[] = __('Could not read the current commit.');
		return $finish(false);
	}

	$safety = 'pre-update-' . date('Ymd-His');
	$n = 1;
	$out = array();
	while (schanGitRun($root, array('rev-parse', '--verify', '--quiet', 'refs/heads/' . $safety), $out) === 0) {
		$safety = 'pre-update-' . date('Ymd-His') . '-' . (++$n);
	}
	if ($git(array('branch', $safety, $old), $out) !== 0) {
		$msgs[] = __('Could not create a safety branch, nothing was changed.');
		return $finish(false);
	}
	$state['safety'] = $safety;

	// the local config stays out of the merge: aside now, back afterwards either way
	$cfg = $root . '/inc/instance_config.php';
	if (is_file($cfg)) {
		$tmp = @tempnam(sys_get_temp_dir(), 'schan-cfg-');
		if ($tmp === false || !@copy($cfg, $tmp)) {
			$msgs[] = __('Could not back up inc/instance_config.php, nothing was changed.');
			return $finish(false);
		}
		$state['cfg_tmp'] = $tmp;
		$out = array();
		if (schanGitRun($root, array('ls-files', '--error-unmatch', 'inc/instance_config.php'), $out) === 0) {
			schanGitRun($root, array('checkout', 'HEAD', '--', 'inc/instance_config.php'), $out);
		} else {
			@unlink($cfg);
		}
	}

	$out = array();
	$git(array('status', '--porcelain'), $out);
	$dirty = false;
	foreach ($out as $line) {
		if (strpos($line, '??') !== 0) {
			$dirty = true;
			break;
		}
	}
	if ($dirty) {
		if ($git(array('stash', 'push', '-m', 'schan pre-update'), $out) !== 0) {
			return $rollback(__('could not stash local changes'));
		}
		$out = array();
		if ($git(array('rev-parse', 'refs/stash'), $out) === 0) {
			$state['stash'] = trim($out[0]);
		}
	}

	$out = array();
	if ($git(array('fetch', 'https://github.com/SSNP-INK/Schan.git', 'HEAD'), $out) !== 0) {
		$msgs[] = __('Fetch failed: ') . $tail($out);
		return $rollback(__('fetch failed'));
	}
	$out = array();
	$new = ($git(array('rev-parse', 'FETCH_HEAD'), $out) === 0) ? trim($out[0]) : '';
	if ($new === '') {
		return $rollback(__('fetch produced no FETCH_HEAD'));
	}
	if ($new === $old) {
		$msgs[] = sprintf(__('Already up to date (%s).'), substr($new, 0, 7));
		if ($state['stash'] !== null) {
			$out = array();
			if ($git(array('stash', 'apply', $state['stash']), $out) === 0) {
				$dropStash();
				$msgs[] = __('Your local changes have been restored.');
			}
		}
		$restoreConfig();
		return $finish(true);
	}

	$out = array();
	$behind = ($git(array('rev-list', '--count', $old . '..' . $new), $out) === 0) ? trim($out[0]) : '?';
	$out = array();
	$ahead = ($git(array('rev-list', '--count', $new . '..' . $old), $out) === 0) ? trim($out[0]) : '?';

	$out = array();
	if ($git(array('merge', '--ff-only', '--no-edit', 'FETCH_HEAD'), $out) === 0) {
		$msgs[] = sprintf(__('Fast-forwarded %1$s -> %2$s (%3$s new commits).'), substr($old, 0, 7), substr($new, 0, 7), $behind);
	} else {
		$out = array();
		if ($git(array('merge', '--no-edit', 'FETCH_HEAD'), $out) !== 0) {
			$conf = array();
			schanGitRun($root, array('diff', '--name-only', '--diff-filter=U'), $conf);
			$why = !empty($conf) ? __('conflict in ') . implode(', ', $conf) : $tail($out);
			return $rollback($why);
		}
		$msgs[] = sprintf(__('Merged %1$s (%2$s new commits, %3$s local kept).'), substr($new, 0, 7), $behind, $ahead);
	}

	if ($state['stash'] !== null) {
		$out = array();
		$code = $git(array('stash', 'apply', $state['stash']), $out);
		$conf = array();
		schanGitRun($root, array('diff', '--name-only', '--diff-filter=U'), $conf);
		if ($code !== 0 || !empty($conf)) {
			$why = __('your local changes conflict with the update');
			if (!empty($conf)) {
				$why .= ' in ' . implode(', ', $conf);
			}
			return $rollback($why);
		}
		$msgs[] = __('Restored your uncommitted changes.');
	}

	$restoreConfig();
	$out = array();
	if (schanGitRun($root, array('diff', '--quiet', $old, $new, '--', 'inc/instance_config.php'), $out) !== 0) {
		$msgs[] = __('Kept your local inc/instance_config.php.');
	}

	$out = array();
	$git(array('diff', '--name-only', $old, $new), $out);
	$bad = array();
	foreach ($out as $path) {
		$path = trim($path);
		if ($path === '' || substr($path, -4) !== '.php' || !is_file($root . '/' . $path)) {
			continue;
		}
		$lo = array();
		$lc = 1;
		exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($root . '/' . $path) . ' 2>&1', $lo, $lc);
		if ($lc !== 0) {
			$bad[] = $path;
		}
	}
	if (!empty($bad)) {
		return $rollback(__('PHP syntax check failed in ') . implode(', ', $bad));
	}

	if ($state['stash'] !== null) {
		$out = array();
		$dropStash();
	}
	$msgs[] = __('Safety branch kept: ') . $safety;
	return $finish(true);
}

function manageInfo($text) {
	return '<div class="manageinfo">' . $text . '</div>';
}

// $edit: null = list, '' = new page form, a name = edit that page
function manageRebuildPage() {
	global $account, $isadmin;

	$e = function ($v) {
		return htmlentities((string)$v, ENT_QUOTES);
	};
	$is_super = isset($account['role']) && $account['role'] == SCHAN_SUPER_ADMINISTRATOR;
	$current = current_board();

	$boards = array();
	foreach (allBoards() as $b) {
		if ($is_super || accountCanBoard($account, $b['slug'])) {
			$boards[] = $b;
		}
	}

	$result = '';
	if (isset($_POST['rebuild_action']) && $_POST['rebuild_action'] === 'go') {
		$selected = isset($_POST['boards']) && is_array($_POST['boards']) ? $_POST['boards'] : array();
		$want_threads = !empty($_POST['rebuild_threads']);
		$done = array();
		foreach ($boards as $b) {
			if (!in_array($b['slug'], $selected, true)) {
				continue;
			}
			$GLOBALS['schan_forced_board'] = $b['slug'];
			if ($want_threads) {
				foreach (allThreads() as $thread) {
					rebuildThread($thread['id'], $b['slug']);
				}
			}
			rebuildIndexes($b['slug']);
			$done[] = $b['slug'];
		}
		$GLOBALS['schan_forced_board'] = null;
		if (empty($done)) {
			$result .= manageInfo(__('Select at least one board.'));
		} else {
			if (function_exists('rebuildPages')) {
				rebuildPages(true);
			}
			$result .= manageInfo(sprintf(__('Rebuilt %s. %s'), implode(', ', $done), $want_threads ? __('Thread pages and indexes rebuilt.') : __('Indexes rebuilt; thread pages unchanged.')));
		}
	}

	$checks = '';
	foreach ($boards as $b) {
		$checked = ($is_super || $b['slug'] === $current) ? ' checked' : '';
		$checks .= '<label style="display:block;margin:2px 0;"><input type="checkbox" name="boards[]" value="' . $e($b['slug']) . '"' . $checked . '> /' . $e($b['slug']) . '/' . ($b['title'] !== '' ? ' - ' . $e($b['title']) : '') . '</label>';
	}
	if ($checks === '') {
		$checks = '<i>' . __('No boards available.') . '</i>';
	}

	return $result
		. '<fieldset><legend>' . __('Rebuild') . '</legend>'
		. '<form method="post" action="?rebuild">'
		. '<input type="hidden" name="rebuild_action" value="go">'
		. '<p>' . __('Boards to rebuild:') . '</p>' . $checks
		. '<label style="display:block;margin:8px 0;"><input type="checkbox" name="rebuild_threads" value="1" checked> ' . __('Also rebuild thread pages (replies)') . '</label>'
		. '<input type="submit" value="' . __('Rebuild') . '" class="managebutton">'
		. '</form></fieldset>';
}
function manageStaticPagesPage($edit = null) {
	$pages = pagesLoad();
	$h = function ($v) {
		return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
	};

	if ($edit !== null) {
		$is_new = ($edit === '');
		$p = $is_new ? array('title' => '', 'content' => '', 'css' => '', 'header' => 1, 'banner' => 1, 'boardbar' => 1) : $pages[$edit];
		if (!empty($GLOBALS['schan_page_form']) && is_array($GLOBALS['schan_page_form'])) {
			$p = array_merge($p, $GLOBALS['schan_page_form']);
		}
		$slug_value = $is_new ? (isset($p['slug']) ? $p['slug'] : '') : $edit;
		$chk = function ($name, $label, $on) use ($h) {
			return '<label style="display:block;margin:2px 0;"><input type="checkbox" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . '> ' . $h($label) . '</label>';
		};
		$out = '<fieldset><legend>' . ($is_new ? __('New page') : sprintf(__('Edit page: %s'), $h($p['title']))) . '</legend>'
			. '<form id="schan" name="schan" method="post" action="?pages">'
			. '<input type="hidden" name="page_action" value="save"><input type="hidden" name="page_new" value="' . ($is_new ? '1' : '0') . '">'
			. '<table>'
			. '<tr><td><b>' . __('Title') . '</b></td><td><input type="text" name="page_title" value="' . $h($p['title']) . '" size="40" maxlength="100"></td></tr>'
			. '<tr><td><b>' . __('Name') . '</b></td><td><input type="text" name="page_slug" value="' . $h($slug_value) . '" size="20" maxlength="40"' . ($is_new ? '' : ' readonly') . '> .html'
			. '<br><small>' . ($is_new ? __('Used for the address, e.g. "faq" becomes faq.html. Lowercase letters, numbers, - and _.') : __('The name cannot be changed. Make a new page and delete this one to rename it.')) . '</small></td></tr>'
			. '<tr><td valign="top"><b>' . __('Show') . '</b></td><td>'
			. $chk('page_header', __('Page title at the top'), !empty($p['header']))
			. $chk('page_banner', __('Banner'), !empty($p['banner']))
			. $chk('page_boardbar', __('Board bar'), !empty($p['boardbar']))
			. '</td></tr>'
			. '</table>'
			. '<p><b>' . __('Content') . '</b> <small>(' . __('HTML is allowed. The head, style list, options window and footer are added automatically.') . ')</small></p>'
			. '<textarea name="page_content" rows="22" style="width:100%;box-sizing:border-box;font-family:monospace;font-size:12px;" spellcheck="false">' . $h($p['content']) . '</textarea>'
			. '<p><b>' . __('Custom CSS') . '</b> <small>(' . __('optional, applies to this page only') . ')</small></p>'
			. '<textarea name="page_css" rows="7" style="width:100%;box-sizing:border-box;font-family:monospace;font-size:12px;" spellcheck="false">' . $h($p['css']) . '</textarea><br><br>'
			. '<input type="submit" value="' . __('Save') . '" class="managebutton"> <a href="?pages">[' . __('Cancel') . ']</a>'
			. '</form>';
		if (!$is_new) {
			$out .= '<form method="post" action="?pages" style="margin-top:10px;" onsubmit="return confirm(\'' . __('Delete this page?') . '\');">'
				. '<input type="hidden" name="page_action" value="delete"><input type="hidden" name="page_slug" value="' . $h($edit) . '">'
				. '<input type="submit" value="' . __('Delete page') . '" class="managebutton"></form>';
		}
		return $out . '</fieldset>';
	}

	$rows = '';
	foreach ($pages as $slug => $page) {
		$slug = (string)$slug;
		$url = installRootURL() . '/' . $slug . '.html';
		$rows .= '<tr><td>' . $h($page['title']) . '</td><td><a href="' . $h($url) . '" target="_blank">' . $h($slug) . '.html</a></td>'
			. '<td>' . (isset($page['updated']) ? formatDate($page['updated']) : '') . '</td>'
			. '<td><a href="?pages&amp;pageedit=' . rawurlencode($slug) . '">[' . __('Edit') . ']</a></td></tr>';
	}
	if ($rows === '') {
		$rows = '<tr><td colspan="4"><i>' . __('No pages yet.') . '</i></td></tr>';
	}
	return '<fieldset><legend>' . __('Pages') . '</legend>'
		. '<p>' . __('Static pages such as rules or an FAQ. Each one is written as <name>.html with the same header, board bar, style list and footer as the boards.') . '</p>'
		. '<table border="1"><tr><th>' . __('Title') . '</th><th>' . __('Address') . '</th><th>' . __('Updated') . '</th><th>&nbsp;</th></tr>' . $rows . '</table><br>'
		. '<a href="?pages&amp;pagenew=1" class="managebtn" style="text-decoration:none;">[' . __('New page') . ']</a> '
		. '<form method="post" action="?pages" style="display:inline;"><input type="hidden" name="page_action" value="rebuild"><input type="submit" value="' . __('Rebuild all pages') . '" class="managebutton"></form>'
		. '</fieldset>';
}

function manageCountriesPage() {
	$blocked = blockedCountries();

	$rows = '';
	foreach ($blocked as $c) {
		$rows .= '<tr><td>' . flagImageHTML(strtolower($c)) . '</td><td>' . htmlentities($c, ENT_QUOTES) . '</td><td>' . htmlentities(countryNameFor($c), ENT_QUOTES) . '</td>'
			. '<td><form method="post" action="?countries" style="display:inline;">'
			. '<input type="hidden" name="country_action" value="remove">'
			. '<input type="hidden" name="country_code" value="' . htmlentities($c, ENT_QUOTES) . '">'
			. '<input type="submit" value="' . __('Unblock') . '" class="managebutton"></form></td></tr>';
	}
	if ($rows === '') {
		$rows = '<tr><td colspan="4"><i>' . __('No countries are blocked.') . '</i></td></tr>';
	}

	$options = '';
	$dir = SCHAN_ROOT_DIR . '/static/flags/';
	if (is_dir($dir)) {
		$seen = array();
		foreach ((array)@scandir($dir) as $f) {
			if (preg_match('/^([A-Za-z]{2})\.(png|gif|svg)$/', $f, $m)) {
				$seen[strtoupper($m[1])] = true;
			}
		}
		ksort($seen);
		foreach (array_keys($seen) as $c) {
			$options .= '<option value="' . $c . '">' . htmlentities(countryNameFor($c), ENT_QUOTES) . '</option>';
		}
	}

	$notice = '';
	if (!is_readable(flagDatabasePath()) && !(defined('SCHAN_CLOUDFLARE') && SCHAN_CLOUDFLARE)) {
		$notice = '<p><b>' . __('Warning: no GeoIP database was found, so countries cannot be detected and nothing will be blocked.') . '</b></p>';
	}

	return '<fieldset><legend>' . __('Blocked countries') . '</legend>'
		. '<p>' . __('Visitors from these countries cannot post (new threads or replies) on any board. The country comes from the GeoIP database, or from Cloudflare when that is enabled. Visitors whose country cannot be determined are allowed. Logged-in staff are never blocked.') . '</p>'
		. $notice
		. '<table border="1"><tr><th>&nbsp;</th><th>' . __('Code') . '</th><th>' . __('Country') . '</th><th>&nbsp;</th></tr>' . $rows . '</table><br>'
		. '<form id="schan" name="schan" method="post" action="?countries">'
		. '<input type="hidden" name="country_action" value="add">'
		. '<datalist id="countrycodes">' . $options . '</datalist>'
		. __('Add country codes') . ': <input type="text" name="codes" list="countrycodes" size="30" autocomplete="off" placeholder="RU, CN, ..."> '
		. '<input type="submit" value="' . __('Block') . '" class="managebutton">'
		. '<br><small>' . __('Two-letter ISO codes (e.g. US, DE, RU), separated by commas or spaces.') . '</small>'
		. '</form></fieldset>';
}
