<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Board statistics'),
	'desc' => __('The stats.html page (posts per hour / day / 3 days / week / month for every board) and the Watching / Replies / Attachments line shown under threads.'),
	'default' => false,
	'wipes' => __('Deletes stats.html.'),
	'main' => 'main.php',
);
