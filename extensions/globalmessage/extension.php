<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Global message'),
	'desc' => __('One line of text shown on every board between the posting form and the threads. Edited from Manage > Boards.'),
	'default' => true,
	'wipes' => __('Deletes the saved message (.globalmessage.json) and removes it from every board.'),
	'main' => 'main.php',
);
