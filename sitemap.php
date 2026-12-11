<?php
/*
 * Entry point of the Sitemap extension (extensions/sitemap). Serves /sitemap.xml, /sitemap-*.xml and, when the
 * install has no robots.txt of its own, /robots.txt. The rewrite rules in .htaccess send those addresses here.
 * Place this file at the Schan install root.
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

// not installed: behave as if the address did not exist
if (!extensionEnabled('sitemap') || !schanExtensionLoad('sitemap')) {
	http_response_code(404);
	header('Content-Type: text/plain; charset=UTF-8');
	echo "Not found\n";
	exit;
}

$requested = isset($_GET['f']) && is_string($_GET['f']) ? $_GET['f'] : 'sitemap.xml';
sitemapServe($requested);
