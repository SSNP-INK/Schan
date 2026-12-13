<?php
/*
 * Example drop-in extension. Copy this folder to extensions/<your-name>/ and edit.
 *
 * extension.php returns the manifest. Folder name = extension key (a-z, 0-9, _ and - only, max 32 chars).
 * The extension appears in Manage > Extensions and is off until a super administrator installs it.
 *
 * Manifest keys:
 *   label    shown name                       (required)
 *   desc     one-line description
 *   version  shown in the extensions list
 *   default  true = on for fresh installs     (default false)
 *   main     file loaded when enabled         (default main.php)
 *   settings link to a manage page, shown as "Settings" when enabled (e.g. '?example')
 *   wipes    what uninstalling deletes; setting it adds a confirmation prompt
 *   rebuild  true = rebuild every board when toggled
 *
 * Optional cleanup: define function example_ExtensionWipe() in main.php (dashes in the folder name become
 * underscores). Return false if something could not be deleted.
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}

return array(
	'label'   => __('Example extension'),
	'desc'    => __('A minimal skeleton for writing your own extension. Does nothing visible.'),
	'version' => '1.0',
	'default' => false,
	'main'    => 'main.php',
);
