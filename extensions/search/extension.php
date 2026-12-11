<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Search'),
	'desc' => __('Board search page (MySQL / mysqli only) and the search boxes on board pages and the manage dashboard. Stores no data.'),
	'default' => true,
	'main' => 'main.php',
);
