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
 *   inc/pages.php            static pages, flags page and stats page
 *   inc/overboard.php        overboard
 *   inc/mod/*.php            the staff side: panel pages, board settings, configuration editor, approval queue,
 *                            trusted IPs, capcodes (login, roles and CSRF are in inc/mod/auth.php, loaded by functions.php)
 *
 * The optional extensions are one file each in inc/. Each one is a schanExtension_<name>() loader: calling it
 * defines that extension's functions. extensionRequireFile() (inc/extensions.php) only calls the loader of an
 * extension that is switched on, so a disabled extension's code never exists.
 *
 *   inc/polls.php  inc/emoji.php  inc/mod/pending.php  inc/mod/trust.php  inc/search.php
 *   inc/globalmessage.php  inc/home.php  inc/flags.php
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
	'pages.php',             // static pages, flags page, stats page
	'mod/boards.php',        // board settings pages
	'mod/pages.php',         // the manage panel (dashboard, bans, reports ...)
	'mod/config-editor.php', // configuration editor
	'mod/capcodes.php',      // capcodes
	'overboard.php',         // overboard
	'polls.php',             // extension: polls
	'emoji.php',             // extension: emoji and BBCode toolbar
	'mod/pending.php',       // extension: approval queue
	'mod/trust.php',         // extension: trusted IPs
	'search.php',            // extension: search
	'globalmessage.php',     // extension: global message
	'home.php',              // extension: home page
	'flags.php',             // extension: country flags, stats and country blocking
	'vpncheck.php',          // VPN / Tor detection ([VPN] next to the name)
);
foreach ($schan_parts as $schan_part) {
	require __DIR__ . '/' . $schan_part;
}
unset($schan_parts, $schan_part);
