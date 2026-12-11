<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Trusted IPs'),
	'desc' => __('Staff can whitelist a poster on a board so their posts skip approval. Adds the Whitelist button to posts in the manage view.'),
	'default' => true,
	'wipes' => __('Deletes the trusted-IP list (.trustedips.php).'),
	'main' => 'main.php',
);
