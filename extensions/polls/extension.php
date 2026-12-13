<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Polls'),
	'desc' => __('Let posters attach a poll (2-8 options, one vote per IP) to a post.'),
	'default' => true,
	'wipes' => __('Deletes every poll and all votes on every board.'),
	'main' => 'main.php',
);
