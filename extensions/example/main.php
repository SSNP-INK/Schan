<?php
/*
 * Loaded on every request while the extension is enabled, after the core code and the database.
 * Define your functions here. Everything in the core (allBoards(), storeJsonGet(), manageInfo() ...) is available.
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}

// store your own data with the core key/value helpers
function exampleGreeting() {
	$data = storeJsonGet('example', array('greeting' => 'Hello'));
	return $data['greeting'];
}

// called when the extension is uninstalled, remove files or settings you created
function example_ExtensionWipe() {
	return true;
}
