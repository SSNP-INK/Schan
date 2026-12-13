<?php
/*
 * Sitemap extension.
 *
 * Publishes /sitemap.xml (a sitemap index) and /robots.txt (only when the install has no robots.txt of its own)
 * so search engines can find the home page, every public board, its catalog, every thread and every static page.
 *
 * Needs three small files outside this folder (shipped with it):
 *   sitemap.php   at the install root, the entry point that serves the XML
 *   .htaccess     two rewrite rules that send /sitemap*.xml and /robots.txt to sitemap.php
 *
 * Optional settings, define them in inc/instance_config.php:
 *   SCHAN_SITEMAP_URL        full public address of the install, e.g. 'https://example.com' (or 'https://example.com/imgb').
 *                            Recommended. When empty the address is taken from the request.
 *   SCHAN_SITEMAP_TTL        seconds a generated sitemap is reused (default 900)
 *   SCHAN_SITEMAP_OVERBOARD  true = also list the overboard (default false, it only repeats other boards)
 *   SCHAN_SITEMAP_ROBOTS     false = never generate robots.txt (default true)
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label'   => __('Sitemap (Google / Bing)'),
	'desc'    => __('Generates sitemap.xml listing the home page, boards, catalogs, threads and static pages so search engines can index them, and a robots.txt that points to it (only if you have none). Submit /sitemap.xml in Google Search Console.'),
	'version' => '1.0',
	'default' => false,
	'main'    => 'main.php',
	'wipes'   => __('Deletes the cached sitemap files (extensions/sitemap/cache).'),
);
