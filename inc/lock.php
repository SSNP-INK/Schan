<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// exclusive lock so db access doesn't race
function lockDatabase() {
	if (SCHAN_LOCKFILE == '') {
		return true;
	}
	$fp = fopen(SCHAN_LOCKFILE, 'c+');
	if (!flock($fp, LOCK_EX)) {
		fancyDie('Failed to lock control file.');
	}
	return $fp;
}
