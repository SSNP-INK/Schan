<?php
/*
 * Live view of the home page.
 *
 * The page itself (blocks, layout, counts, texts) is configured in ?manage&home and written to
 * index.html whenever the boards are rebuilt. This file renders the very same page on demand, so it
 * is always current. Place it at the Schan install root.
 */

$install = __DIR__;

if (!file_exists($install . '/inc/instance_config.php')) {
	die('Cannot find inc/instance_config.php. Place this file at the Schan install root.');
}

require $install . '/inc/instance_config.php';
require $install . '/inc/config.php';
require $install . '/inc/defines.php';

if (!defined('SCHAN_LOCALE') || SCHAN_LOCALE == '') {
	function __($string) { return $string; }
} else {
	require $install . '/inc/gettext.php';
}

if (SCHAN_TIMEZONE != '') {
	date_default_timezone_set(SCHAN_TIMEZONE);
}

$bcrypt_salt = '$2y$12$' . str_pad(str_replace('=', '/', str_replace('+', '.', substr(base64_encode(SCHAN_TRIPSEED), 0, 22))), 22, '/');

require $install . '/inc/extensions.php';
require $install . '/inc/functions.php';
require $install . '/inc/html.php';
require $install . '/inc/database/' . SCHAN_DBMODE . '_link.php';
require $install . '/inc/database/' . SCHAN_DBMODE . '.php';
require $install . '/inc/database/database.php';
require $install . '/inc/modules.php';

// this page always needs these, whether or not they are switched on
schanExtensionLoad('emoji');
schanExtensionLoad('pending');
schanExtensionLoad('home');

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');

echo homeBuildHTML(homeLoad());
