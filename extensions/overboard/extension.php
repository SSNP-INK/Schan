<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Overboard'),
	'desc' => __('Latest bumped threads from every board on one page (/o/ by default), with board tags next to poster names and its own catalog.'),
	'default' => true,
	'main' => 'main.php',
	'wipes' => __('Deletes the generated overboard pages (o/index.html, o/catalog.html and the numbered pages).'),
);
