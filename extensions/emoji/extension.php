<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Custom emoji and BBCode toolbar'),
	'desc' => __('Custom :emoji: images, the emoji / kaomoji pickers and the BBCode toolbar in the post form. Drop image files into static/emojis/ and they are picked up automatically.'),
	'default' => true,
	'wipes' => __('Deletes every uploaded emoji image (static/emojis).'),
	'main' => 'main.php',
);
