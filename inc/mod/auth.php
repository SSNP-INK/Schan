<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * Staff roles: everything about a role is configured in roleConfig() below.
 *
 * For each role:
 *   label    Name shown in the manage panel.
 *   capcode  What is added after the name of that role's posts:
 *              array('name' => 'Admin', 'color' => 'red')  ->  ## Admin   (in that color)
 *              null                                          ->  no capcode
 *   allowed  Which manage actions the role may use (they are the GET parameters of the manage page).
 *              array('delete', ...)  ->  only these, anything else is refused by roleGate() on the server
 *
 * Janitor (4)  Can delete posts, delete / spoiler their files, approve / reject pending posts, and post
 *              (no raw HTML, not into locked threads). Cannot ban, sticky, lock, move or open any other page.
 * Fake    (5)  Can only post, with no form options. Posts carry the capcode set for this role below.
 *              No moderation tools, no raw HTML, cannot reply to locked threads.
 *
 * The capcode set here is only the default for the Capcodes list in the panel (mod.php, Capcodes), which decides
 * which roles can use which capcode. The staff post form has a Capcode dropdown, a post has none unless one is picked.
 */

if (!defined('SCHAN_JANITOR')) {
	define('SCHAN_JANITOR', 4);
}
if (!defined('SCHAN_FAKE')) {
	define('SCHAN_FAKE', 5);
}

function roleConfig() {
	return array(

		// Super-administrator: everything, including accounts, boards, configuration, extensions, import, migration, move
		SCHAN_SUPER_ADMINISTRATOR => array(
			'label' => __('Super-administrator'),
			'capcode' => array('name' => 'Admin', 'color' => 'red'),
			'allowed' => array('manage', 'board', 'moderate', 'staffpost', 'dashboard', 'mthread', 'mpage', 'mip', 'vpncheck', 'tpage', 'changepassword', 'logout', 'delete', 'deletefile', 'spoiler', 'setspoiler', 'approve', 'approvemedia', 'approvelinks', 'pending', 'pendingreturn', 'placeholder', 'edit', 'sticky', 'setsticky', 'lock', 'setlock', 'trustip', 'settrust', 'bans', 'lift', 'keywords', 'deletekeyword', 'reports', 'clearreports', 'countries', 'modlog', 'pages', 'pageedit', 'pagenew', 'home', 'emoji', 'rebuildall', 'current', 'move', 'global', 'accounts', 'boards', 'new', 'config', 'capcodes', 'extensions', 'import', 'dbmigrate', 'go'),
		),

		// Administrator: all moderation and site tools, no accounts / boards / configuration / extensions / import / migration / move
		SCHAN_ADMINISTRATOR => array(
			'label' => __('Administrator'),
			'capcode' => array('name' => 'Admin', 'color' => 'red'),
			'allowed' => array('manage', 'board', 'moderate', 'staffpost', 'dashboard', 'mthread', 'mpage', 'mip', 'vpncheck', 'tpage', 'changepassword', 'logout', 'delete', 'deletefile', 'spoiler', 'setspoiler', 'approve', 'approvemedia', 'approvelinks', 'pending', 'pendingreturn', 'placeholder', 'edit', 'sticky', 'setsticky', 'lock', 'setlock', 'trustip', 'settrust', 'bans', 'lift', 'keywords', 'deletekeyword', 'reports', 'clearreports', 'countries', 'modlog', 'pages', 'pageedit', 'pagenew', 'home', 'emoji', 'rebuildall', 'current'),
		),

		// Moderator: same actions as Administrator
		SCHAN_MODERATOR => array(
			'label' => __('Moderator'),
			'capcode' => array('name' => 'Mod', 'color' => 'purple'),
			'allowed' => array('manage', 'board', 'moderate', 'staffpost', 'dashboard', 'mthread', 'mpage', 'mip', 'vpncheck', 'tpage', 'changepassword', 'logout', 'delete', 'deletefile', 'spoiler', 'setspoiler', 'approve', 'approvemedia', 'approvelinks', 'pending', 'pendingreturn', 'placeholder', 'edit', 'sticky', 'setsticky', 'lock', 'setlock', 'trustip', 'settrust', 'bans', 'lift', 'keywords', 'deletekeyword', 'reports', 'clearreports', 'countries', 'modlog', 'pages', 'pageedit', 'pagenew', 'home', 'emoji', 'rebuildall', 'current'),
		),

		// Janitor: delete posts / files, spoiler files, approve or reject pending posts, post without capcode
		SCHAN_JANITOR => array(
			'label' => __('Janitor'),
			'capcode' => null,
			'allowed' => array('manage', 'board', 'moderate', 'staffpost', 'dashboard', 'delete', 'deletefile', 'spoiler', 'setspoiler', 'approve', 'approvemedia', 'approvelinks', 'pending', 'pendingreturn', 'tpage', 'mthread', 'mpage', 'changepassword', 'logout'),
		),

		// Fake: can only post, always with this capcode
		SCHAN_FAKE => array(
			'label' => __('Fake'),
			'capcode' => array('name' => 'Admin', 'color' => 'red'),
			'allowed' => array('manage', 'board', 'staffpost', 'dashboard', 'mthread', 'mpage', 'changepassword', 'logout'),
		),
	);
}

function roleOf($account) {
	return (is_array($account) && isset($account['role'])) ? intval($account['role']) : -1;
}

function roleSettings($account) {
	$all = roleConfig();
	$role = roleOf($account);
	return isset($all[$role]) ? $all[$role] : null;
}

function roleIsJanitor($account) {
	return roleOf($account) === SCHAN_JANITOR;
}

function roleIsFake($account) {
	return roleOf($account) === SCHAN_FAKE;
}

function roleLabel($role) {
	$all = roleConfig();
	$role = intval($role);
	return isset($all[$role]) ? $all[$role]['label'] : '';
}

// Refuses any manage request that the account's role is not allowed to make.
// Every manage action is chosen by a GET parameter, so allowing only certain parameters is enough.
function roleGate($account) {
	$cfg = roleSettings($account);
	if ($cfg === null || $cfg['allowed'] === null) {
		return;
	}
	$allowed = $cfg['allowed'];
	// the CSRF token travels as an extra GET parameter on every mod button, it is not an action
	// so let it through (found by asking the token helper what it appends, whatever it is called)
	if (function_exists('manageCsrfAppendToURL')) {
		$probe = html_entity_decode((string)manageCsrfAppendToURL('?x=1', '&'), ENT_QUOTES, 'UTF-8');
		$qpos = strpos($probe, '?');
		if ($qpos !== false) {
			parse_str(substr($probe, $qpos + 1), $probe_params);
			foreach (array_keys($probe_params) as $k) {
				if ($k !== 'x') {
					$allowed[] = (string)$k;
				}
			}
		}
	}
	foreach (array_keys($_GET) as $key) {
		if (!in_array($key, $allowed, true)) {
			fancyDie(__('Access denied.'));
		}
	}
}

function roleColorOK($color) {
	return (bool)preg_match('/^(#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|[a-zA-Z]{3,20})$/', (string)$color);
}

// The capcode HTML for a staff post by this account: '' means "no capcode".
// Returns null if the role is not configured, so the caller can fall back to the old behaviour.
function roleCustomCapcode($account) {
	$cfg = roleSettings($account);
	if ($cfg === null) {
		return null;
	}
	$c = $cfg['capcode'];
	if (!is_array($c) || !isset($c['name']) || $c['name'] === '') {
		return '';
	}
	$color = (isset($c['color']) && roleColorOK($c['color'])) ? $c['color'] : 'red';
	return ' <span style="color: ' . $color . ';">## ' . htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') . '</span>';
}

// What a Janitor sees when moderating a post: the post and one button.
function roleJanitorModeratePost($post) {
	$board = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	$has_file = ($post['file'] != '') || (function_exists('mediaExtrasFor') && !empty(mediaExtrasFor($board, $post['id'])));
	$post['show_boardtag'] = true;
	$post_html = buildPost($post, SCHAN_INDEXPAGE, false, true);
	$txt_moderating = sprintf(__('Moderating No.%d'), $post['id']);
	$action = $has_file
		? '<form method="get" action="?"><input type="hidden" name="board" value="' . htmlentities($board, ENT_QUOTES) . '"><input type="hidden" name="deletefile" value="' . intval($post['id']) . '"><input type="submit" value="' . __('Delete file') . '" class="managebutton"></form>'
		: '<small>' . __('That post has no file.') . '</small>';
	return '<fieldset><legend>' . $txt_moderating . '</legend>' . $post_html . '<br>' . $action . '</fieldset><br>';
}

function manageCheckLogIn($requireKey) {
	$account = array();
	$loggedin = false;
	$isadmin = false;

	$key = (isset($_GET['manage']) && $_GET['manage'] != '') ? hashData($_GET['manage']) : '';
	if ($key == '' && isset($_SESSION['schan_key'])) {
		$key = $_SESSION['schan_key'];
	}
	if (SCHAN_MANAGEKEY != '' && $key !== hashData(SCHAN_MANAGEKEY)) {
		$_SESSION['schan_key'] = '';
		$_SESSION['schan_account'] = '';
		session_destroy();

		if ($requireKey) {
			fancyDie(__('Invalid key.'));
		}

		return array($account, $loggedin, $isadmin);
	}

	if (isset($_POST['username']) && isset($_POST['managepassword']) && $_POST['username'] != '' && $_POST['managepassword'] != '') {
		checkCAPTCHA(SCHAN_MANAGECAPTCHA);

		$a = accountByUsername($_POST['username']);
		if (empty($a) || !is_string($_POST['managepassword']) || !password_verify($_POST['managepassword'], (string)$a['password'])) {
			fancyDie(__('Invalid username or password.'));
		}
		session_regenerate_id(true);
		$_SESSION['schan_key'] = hashData(SCHAN_MANAGEKEY);
		$_SESSION['schan_username'] = $a['username'];
		$_SESSION['schan_password'] = $a['password'];

		// Prevent reauthentication
		$_POST['username'] = '';
		$_POST['managepassword'] = '';
	}

	if (isset($_SESSION['schan_username']) && isset($_SESSION['schan_password'])) {
		$a = accountByUsername($_SESSION['schan_username']);
		if (!empty($a) && hash_equals((string)$a['password'], (string)$_SESSION['schan_password']) && $a['role'] != SCHAN_DISABLED) {
			$account = $a;
			$loggedin = true;
			if ($account['role'] == SCHAN_SUPER_ADMINISTRATOR || $account['role'] == SCHAN_ADMINISTRATOR) {
				$isadmin = true;
			}

			$account['lastactive'] = time();
			updateAccount($account);
		}
	}

	return array($account, $loggedin, $isadmin);
}

// CSRF protection for the manage panel's GET-triggered moderation actions
// (approve, delete, sticky, lock, ban lift, and so on). Those actions are
// plain links rather than form submissions, so they can't use a hidden form
// field; instead every such link carries this session-bound token as a
// query parameter, and manageCsrfGuard() checks it before any of those
// actions run. A link an attacker plants elsewhere never has a valid token,
// because the token lives in the staff member's session, not in the URL
// pattern itself.
function manageCsrfToken() {
	if (empty($_SESSION['schan_modtoken'])) {
		$_SESSION['schan_modtoken'] = function_exists('random_bytes') ? bin2hex(random_bytes(16)) : md5(uniqid(mt_rand(), true));
	}
	return $_SESSION['schan_modtoken'];
}

// Appends the token to a manage-panel link. $sep is '?' for a URL with no
// query string yet, '&amp;' (the HTML-escaped form) otherwise.
function manageCsrfAppendToURL($url, $sep = '&amp;') {
	return $url . $sep . 'csrf=' . manageCsrfToken();
}

// The parameter names that trigger a moderation action straight from a GET
// request. Checked as a set: if the request carries any one of them, a
// matching token is required.
function manageCsrfProtectedKeys() {
	return array(
		'lift', 'approve', 'approvemedia', 'approvelinks', 'delete',
		'deletefile', 'spoiler', 'trustip', 'clearreports', 'sticky', 'lock',
		'rebuildall', 'global', 'deletekeyword',
	);
}

// Called once, right after a staff member is confirmed logged in and before
// any manage-panel action runs.
function manageCsrfGuard() {
	// state-changing POSTs carry no token, so refuse the ones a browser says came from another site
	if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
		$site = isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? strtolower($_SERVER['HTTP_SEC_FETCH_SITE']) : '';
		$bad = ($site !== '' && $site !== 'same-origin' && $site !== 'none');
		if (!$bad && $site === '') {
			$src = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : (isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
			if ($src !== '') {
				$h = parse_url($src, PHP_URL_HOST);
				$p = parse_url($src, PHP_URL_PORT);
				$have = ($h === null || $h === false) ? '' : strtolower($h) . ($p ? ':' . $p : '');
				$want = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
				$bad = ($have === '' || $have !== $want);
			}
		}
		if ($bad) {
			fancyDie(__('That request was not sent from inside the panel. Go back and try again.'));
		}
	}
	$hit = false;
	foreach (manageCsrfProtectedKeys() as $key) {
		if (isset($_GET[$key])) {
			$hit = true;
			break;
		}
	}
	if (!$hit) {
		return;
	}
	$given = isset($_GET['csrf']) && is_string($_GET['csrf']) ? $_GET['csrf'] : '';
	if (!hash_equals(manageCsrfToken(), $given)) {
		fancyDie(__('That link has expired, or was not opened from inside the panel. Go back and try again.'));
	}
}

function manageLogAction($action) {
	global $account;
	$account_id = 0;
	if (isset($account['id'])) {
		$account_id = $account['id'];
	}
	$log = array(
		'timestamp' => time(),
		'account' => $account_id,
		'message' => $action,
		'board' => current_board()
	);
	insertLog($log);
}
