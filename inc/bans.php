<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

function checkBanned() {
	$ban = banByIP(remoteAddress());
	if ($ban) {
		if ($ban['expire'] == 0 || $ban['expire'] > time()) {
			$expire = ($ban['expire'] > 0) ? ('<br>This ban will expire ' . formatDate($ban['expire'])) : '<br>This ban is permanent and will not expire.';
			$reason = ($ban['reason'] == '') ? '' : ('<br>Reason: ' . $ban['reason']);
			$appeal = function_exists('appealBoxHTML') ? appealBoxHTML($ban) : '';
			fancyDie('Your IP address ' . remoteAddress() . ' has been banned from posting on this image board.  ' . $expire . $reason . $appeal);
		} else {
			clearExpiredBans();
		}
	}
}
