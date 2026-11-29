<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

function schanExtension_polls() {
	static $loaded = false;
	if ($loaded) {
		return;
	}
	$loaded = true;

	/*
	 * Polls: 2-8 options, one vote per IP address.
	 *
	 * Optional setting in inc/instance_config.php (default in inc/config.php) (polls are ON if it isn't defined):
	 *   define('SCHAN_POLLS', false);   // turn polls off
	 *
	 * Each poll is stored in the database: <posts>_polls (options) and <posts>_poll_votes (one row per
	 * voter, primary key board + post + voter, so one vote per IP is enforced by the database). Voters are
	 * stored as salted hashes, not raw IPs. Old poll files (<board>/polls/*.php or the root polls/ folder) are
	 * imported once automatically and renamed to *.imported.
	 * Poll counts are never written into the static pages; the Vote / Results buttons load
	 * them live from imgboard.php?vote and imgboard.php?pollresults=<id>.
	 */

	if (!defined('SCHAN_POLLMAXOPTIONS')) {
		define('SCHAN_POLLMAXOPTIONS', 8);
	}
	if (!defined('SCHAN_POLLMAXLENGTH')) {
		define('SCHAN_POLLMAXLENGTH', 60);
	}

	function pollsEnabled() {
		return (!defined('SCHAN_POLLS') || SCHAN_POLLS) && (!function_exists('extensionEnabled') || extensionEnabled('polls'));
	}

	function pollBoardSlug($board = null) {
		if ($board === null || $board === '') {
			$board = function_exists('current_board') ? current_board() : '';
		}
		return (is_string($board) && preg_match('/^[a-z0-9_-]{1,64}$/', $board)) ? $board : '';
	}

	// Returns array('options' => [...], 'votes' => [...counts], 'created' => ts) for a post, or null.
	// $withVotes = false skips the vote count query (enough for drawing the poll).
	function pollGet($id, $board = null, $withVotes = true) {
		$id = intval($id);
		$board = pollBoardSlug($board);
		if ($board === '') {
			return null;
		}
		$row = storeRow("SELECT * FROM `" . storeTable('polls') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . $id . " LIMIT 1");
		if ($row === null) {
			return null;
		}
		$options = json_decode($row['options'], true);
		if (!is_array($options) || empty($options)) {
			return null;
		}
		$votes = array_fill(0, count($options), 0);
		if ($withVotes) {
			foreach (storeRows("SELECT `opt`, COUNT(*) AS c FROM `" . storeTable('poll_votes') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . $id . " GROUP BY `opt`") as $v) {
				$o = intval($v['opt']);
				if (isset($votes[$o])) {
					$votes[$o] = intval($v['c']);
				}
			}
		}
		return array('options' => array_values($options), 'votes' => $votes, 'created' => intval($row['created']));
	}

	// Cleans the submitted option list. Returns array of escaped option strings.
	function pollCleanOptions($raw) {
		$options = array();
		$seen = array();
		if (!is_array($raw)) {
			return $options;
		}
		foreach ($raw as $o) {
			if (!is_string($o)) {
				continue;
			}
			$o = trim($o);
			if ($o === '') {
				continue;
			}
			$o = _substr($o, 0, SCHAN_POLLMAXLENGTH);
			$key = function_exists('mb_strtolower') ? mb_strtolower($o, 'UTF-8') : strtolower($o);
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$options[] = cleanString($o);
			if (count($options) >= SCHAN_POLLMAXOPTIONS) {
				break;
			}
		}
		return $options;
	}

	function pollCreate($id, $options, $board = null) {
		$board = pollBoardSlug($board);
		if ($board === '') {
			return false;
		}
		storeEnsure();
		storeQuery("DELETE FROM `" . storeTable('poll_votes') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id));
		return (bool)storeQuery("INSERT INTO `" . storeTable('polls') . "` (`board`, `post_id`, `options`, `created`) VALUES ('" . storeEsc($board) . "', " . intval($id) . ", '" . storeEsc(json_encode(array_values($options))) . "', " . time() . ") ON DUPLICATE KEY UPDATE `options` = VALUES(`options`), `created` = VALUES(`created`)");
	}

	function pollDelete($id, $board = null) {
		$board = pollBoardSlug($board);
		if ($board === '') {
			return;
		}
		storeExec("DELETE FROM `" . storeTable('polls') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id));
		storeExec("DELETE FROM `" . storeTable('poll_votes') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id));
	}

	function pollVoterKey() {
		return substr(hash('sha256', SCHAN_TRIPSEED . '|poll|' . remoteAddress()), 0, 40);
	}

	// Option this IP voted for on a poll, or -1
	function pollVotedOption($id, $board = null) {
		$board = pollBoardSlug($board);
		if ($board === '') {
			return -1;
		}
		$row = storeRow("SELECT `opt` FROM `" . storeTable('poll_votes') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id) . " AND `voter` = '" . storeEsc(pollVoterKey()) . "' LIMIT 1");
		return $row === null ? -1 : intval($row['opt']);
	}

	// Public view of a poll: options, counts, and which option this IP voted for (-1 if none)
	function pollResultsData($id, $poll = null, $board = null) {
		if ($poll === null) {
			$poll = pollGet($id, $board);
		}
		if (empty($poll)) {
			return array('error' => __('Poll not found.'));
		}

		return array(
			'id' => intval($id),
			'options' => $poll['options'],
			'votes' => array_map('intval', $poll['votes']),
			'total' => array_sum($poll['votes']),
			'voted' => pollVotedOption($id, $board),
		);
	}

	// Handles POST imgboard.php?vote  (fields: poll, option)
	function pollHandleVote() {
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			return array('error' => __('Invalid request.'));
		}

		$id = isset($_POST['poll']) ? intval($_POST['poll']) : 0;
		$opt = isset($_POST['option']) && is_numeric($_POST['option']) ? intval($_POST['option']) : -1;
		if ($id <= 0) {
			return array('error' => __('Poll not found.'));
		}

		$post = postByID($id);
		if (empty($post) || $post['moderated'] == 0) {
			return array('error' => __('Poll not found.'));
		}

		$board = pollBoardSlug(isset($post['board']) ? $post['board'] : null);
		$poll = pollGet($id, $board, false);
		if (empty($poll)) {
			return array('error' => __('Poll not found.'));
		}

		$error = '';
		if (pollVotedOption($id, $board) >= 0) {
			$error = __('You have already voted in this poll.');
		} else if ($opt < 0 || $opt >= count($poll['options'])) {
			$error = __('Choose an option first.');
		} else {
			// the primary key (board, post, voter) makes the vote atomic: a second insert affects 0 rows
			$added = storeExec("INSERT IGNORE INTO `" . storeTable('poll_votes') . "` (`board`, `post_id`, `voter`, `opt`) VALUES ('" . storeEsc($board) . "', " . $id . ", '" . storeEsc(pollVoterKey()) . "', " . $opt . ")");
			if ($added < 1) {
				$error = __('You have already voted in this poll.');
			}
		}

		$result = pollResultsData($id, null, $board);
		if ($error !== '') {
			$result['error'] = $error;
		}
		return $result;
	}

	// The poll as shown inside a post. Left-aligned so it sits next to a floated thumbnail.
	function pollHTML($post) {
		if (!pollsEnabled() || !isset($post['id'])) {
			return '';
		}
		$poll = pollGet($post['id'], isset($post['board']) ? $post['board'] : null, false);
		if (empty($poll)) {
			return '';
		}

		$id = intval($post['id']);
		$html = '<div class="ibpoll" id="poll' . $id . '" data-poll="' . $id . '"' . (isset($post['board']) && $post['board'] !== '' ? ' data-board="' . htmlentities($post['board'], ENT_QUOTES) . '"' : '') . ' style="text-align:left;margin:6px 0;padding:0;background:transparent !important;border:0 !important;box-shadow:none !important;">';
		$html .= '<div class="ibpoll-options" id="polloptions' . $id . '" style="background:transparent !important;border:0 !important;padding:0;">';
		foreach ($poll['options'] as $i => $option) {
			$html .= '<label style="display:inline-block;margin:0 12px 2px 0;white-space:nowrap;"><input type="radio" name="pollopt' . $id . '" value="' . intval($i) . '"> ' . $option . '<span class="pollcount" id="pollcount' . $id . '_' . intval($i) . '"></span></label>';
		}
		$html .= '</div>';
		$html .= '<div class="ibpoll-buttons" id="pollbuttons' . $id . '" style="margin-top:4px;background:transparent !important;border:0 !important;padding:0;">';
		$html .= '<input type="button" value="' . __('Vote') . '" onclick="pollVote(' . $id . ');"> ';
		$html .= '<input type="button" value="' . __('Results') . '" onclick="pollResults(' . $id . ');">';
		$html .= '</div>';
		$html .= '</div>';
		return $html;
	}

	// Poll fields in the posting form
	function pollFormRow() {
		$txt_poll = __('Poll');
		$txt_add = __('Add a poll');
		$txt_option = __('Option');
		$txt_more = __('+ Add option');
		$txt_help = sprintf(__('(%d-%d options, one vote per IP)'), 2, SCHAN_POLLMAXOPTIONS);
		$max = intval(SCHAN_POLLMAXLENGTH);

		$inputs = '';
		for ($i = 1; $i <= 2; $i++) {
			$inputs .= '<input type="text" name="poll[]" size="28" maxlength="' . $max . '" placeholder="' . $txt_option . ' ' . $i . '" autocomplete="off"><br>';
		}

		return schanTemplate('poll/pollFormRow', array('txt_poll' => $txt_poll, 'txt_add' => $txt_add, 'inputs' => $inputs, 'txt_more' => $txt_more, 'txt_help' => $txt_help));
	}

	// Browser-side code for the poll form and the Vote / Results buttons (included in the page header)
	function pollJS() {
		return schanTemplate('poll/pollJS');
	}
}
