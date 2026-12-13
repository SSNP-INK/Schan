<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label' => __('Image and link approval'),
	'desc' => __('Hold media and/or links in new posts until staff approve them (SCHAN_REQMODMEDIA / SCHAN_REQMODLINKS in inc/instance_config.php). Adds the Pending approval queue to the manage panel.'),
	'default' => true,
	'wipes' => __('Deletes the approval queue (pending-data.php); held media and links become visible.'),
	'main' => 'main.php',
);
