<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Home page'),
	'desc' => __('Generate a custom home page (index.html, or a live index.php) from blocks and sections: logo, boards, recent posts, stats, custom HTML. Manage it from the Home page section.'),
	'default' => false,
	'wipes' => __('Deletes the generated home page (index.html or index.php) and its cached copy.'),
	'main' => 'main.php',
);
