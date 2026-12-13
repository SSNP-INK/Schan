<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Poster country flags'),
	'desc' => __('Show a country flag next to each poster\'s name, from the GeoIP database or the Cloudflare header. Also handles custom (meme) flags and staff post edits.'),
	'default' => false,
	'wipes' => __('Deletes flags.html.'),
	'main' => 'main.php',
);
