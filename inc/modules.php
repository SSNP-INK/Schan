<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * inc/modules.php: loads the rest of the code
 *
 *   inc/cache.php            database-backed storage (settings, pending, spoilers, trusted IPs ...), always first
 *   inc/display.php          page parts: banner, header and footer, board bar, post, posting form, options,
 *                            hover previews, live update, catalog
 *   inc/image.php            thumbnails, image spoilers and several files per post
 *   inc/api.php              threads.json / catalog.json output
 *   inc/pages.php            static pages
 *   inc/mod/*.php            the staff side: panel pages, board settings, configuration editor,
 *                            capcodes (login, roles and CSRF are in inc/mod/auth.php, loaded by functions.php)
 *
 * The optional extensions are drop-ins in extensions/<name>/ (main.php + extension.php manifest), loaded by
 * imgboard.php via extensionRequireFile() / extensionLoadDropins() (inc/extensions.php) only when switched on,
 * so a disabled extension's code never exists.
 *
 *   extensions/polls  extensions/emoji  extensions/pending  extensions/trust  extensions/search
 *   extensions/globalmessage  extensions/home  extensions/flags  extensions/stats  extensions/countries
 *
 * inc/vpncheck.php is not an extension, it is always loaded (SCHAN_VPNCHECK turns it off).
 *
 * To add a part, create the file and add it to the list below. The order matters only where a file uses another
 * file's functions at load time, which none of them do apart from cache.php.
 *
 * loaded once by imgboard.php (and recent.php), after the database driver
 */

// the folders the parts need to find files in, whatever folder the part itself lives in
if (!defined('SCHAN_INC_DIR')) {
	define('SCHAN_INC_DIR', __DIR__);
}
if (!defined('SCHAN_ROOT_DIR')) {
	define('SCHAN_ROOT_DIR', dirname(__DIR__));
}

$schan_parts = array(
	'cache.php',             // database-backed storage helpers
	'display.php',           // banner, header, board bar, post, post form, options, hover, live update, catalog
	'image.php',             // thumbnails, image spoilers, several files per post
	'api.php',               // JSON output
	'pages.php',             // static pages (flags/stats page builders live in their extensions)
	'mod/boards.php',        // board settings pages
	'mod/pages.php',         // the manage panel (dashboard, bans, reports ...)
	'mod/config-editor.php', // configuration editor
	'mod/capcodes.php',      // capcodes
	'vpncheck.php',          // VPN / Tor detection ([VPN] next to the name)
);
foreach ($schan_parts as $schan_part) {
	require __DIR__ . '/' . $schan_part;
}
unset($schan_parts, $schan_part);
