<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Country blocking'),
	'desc' => __('Refuse posts from selected countries. Manage the list from the Countries section. Requires the GeoIP database (or Cloudflare). Depends on the flags extension for the country lookup.'),
	'default' => false,
	'main' => 'main.php',
);
