<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

function checkKeywords($text) {
	$keywords = allKeywords();
	foreach ($keywords as $keyword) {
		if (substr($keyword['text'], 0, 7) == 'regexp:') {
			if (preg_match(substr($keyword['text'], 7), $text)) {
				$keyword['text'] = substr($keyword['text'], 7);
				return $keyword;
			}
			continue;
		}

		if (stripos($text, $keyword['text']) !== false) {
			return $keyword;
		}
	}
	return array();
}

function checkFlood() {
	if (SCHAN_DELAY > 0) {
		$lastpost = lastPostByIP();
		if ($lastpost) {
			if ((time() - $lastpost['timestamp']) < SCHAN_DELAY) {
				fancyDie("Please wait a moment before posting again.  You will be able to make another post in " . (SCHAN_DELAY - (time() - $lastpost['timestamp'])) . " " . plural(SCHAN_DELAY - (time() - $lastpost['timestamp']), "second", "seconds") . ".");
			}
		}
	}
}

function checkMessageSize() {
	if (SCHAN_MAXMESSAGE > 0 && _strlen($_POST['message']) > SCHAN_MAXMESSAGE) {
		fancyDie(sprintf(__('Please shorten your message, or post it in multiple parts. Your message is %1$d characters long, and the maximum allowed is %2$d.'), _strlen($_POST['message']), SCHAN_MAXMESSAGE));
	}
}

function checkAutoHide($post) {
	if (SCHAN_AUTOHIDE <= 0) {
		return;
	}

	$reports = reportsByPost($post['id']);
	if (count($reports) >= SCHAN_AUTOHIDE) {
		approvePostByID($post['id'], 0);

		$parent_id = $post['parent'] == SCHAN_NEWTHREAD ? $post['id'] : $post['parent'];
		threadUpdated($parent_id);
	}
}
