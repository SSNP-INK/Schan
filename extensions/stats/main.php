<?php
/*
 * Board statistics extension, loaded while the extension is enabled.
 * (Moved from inc/ into extensions/, like the other drop-in extensions.)
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}

// stats.html: Posts / PPH / PPD / UC per board, plus rolling 3D / 1W / 1M counts
// Posts = highest post number. PPH / PPD = that averaged over time since the oldest post
// UC ("uncomfiness") = posts in the last hour. 3D / 1W / 1M count visible posts
// refreshed with the other pages (5 min at most, or right away with "Rebuild All")
function statsWindows() {
	return array(
		'3D' => array(259200,  __('Posts in the last 3 days')),
		'1W' => array(604800,  __('Posts in the last 7 days')),
		'1M' => array(2592000, __('Posts in the last 30 days')),
	);
}

// one pass over a board, returns its numbers
function statsCountBoard($slug, $now) {
	$windows = statsWindows();
	$rolling = array();
	foreach ($windows as $key => $w) {
		$rolling[$key] = 0;
	}

	$max_no = 0;
	$min_time = null;
	$uncomfiness = 0;

	$previous = isset($GLOBALS['schan_forced_board']) ? $GLOBALS['schan_forced_board'] : null;
	$GLOBALS['schan_forced_board'] = $slug;

	foreach (allThreads() as $thread) {
		foreach (postsInThreadByID($thread['id']) as $post) {
			if (isset($post['moderated']) && intval($post['moderated']) == 0) {
				continue;
			}
			$id = intval($post['id']);
			if ($id > $max_no) {
				$max_no = $id;
			}
			$t = intval($post['timestamp']);
			if ($min_time === null || $t < $min_time) {
				$min_time = $t;
			}
			$age = max(0, $now - $t);
			if ($age <= 3600) {
				$uncomfiness++;
			}
			foreach ($windows as $key => $w) {
				if ($age <= $w[0]) {
					$rolling[$key]++;
				}
			}
		}
	}

	$GLOBALS['schan_forced_board'] = $previous;

	$per_hour = 0;
	$per_day = 0;
	if ($min_time !== null && $min_time < $now) {
		$elapsed_hours = max(($now - $min_time) / 3600, 1 / 3600);
		$per_hour = round($max_no / $elapsed_hours, 2);
		$per_day = round($max_no / ($elapsed_hours / 24), 2);
	}

	return array(
		'count'       => $max_no,
		'perHour'     => $per_hour,
		'perDay'      => $per_day,
		'uncomfiness' => $uncomfiness,
		'rolling'     => $rolling,
	);
}

function statsPageContent() {
	$windows = statsWindows();
	$now = time();
	$root = installRootURL();

	$total = array('count' => 0, 'perHour' => 0, 'perDay' => 0, 'uncomfiness' => 0, 'rolling' => array());
	foreach ($windows as $key => $w) {
		$total['rolling'][$key] = 0;
	}

	$rows = array();
	$order = 0;
	$boards = function_exists('publicBoards') ? publicBoards() : (function_exists('allBoards') ? allBoards() : array());
	foreach ($boards as $b) {
		$st = statsCountBoard($b['slug'], $now);
		$total['count'] += $st['count'];
		$total['perHour'] += $st['perHour'];
		$total['perDay'] += $st['perDay'];
		$total['uncomfiness'] += $st['uncomfiness'];
		foreach ($st['rolling'] as $key => $n) {
			$total['rolling'][$key] += $n;
		}
		$st['slug'] = $b['slug'];
		$st['order'] = $order++;
		$rows[] = $st;
	}

	// busiest first (last hour, then PPH), ties keep the normal order
	usort($rows, function ($a, $b) {
		if ($a['uncomfiness'] != $b['uncomfiness']) {
			return $b['uncomfiness'] - $a['uncomfiness'];
		}
		if ($a['perHour'] != $b['perHour']) {
			return ($b['perHour'] > $a['perHour']) ? 1 : -1;
		}
		return $a['order'] - $b['order'];
	});

	$head = '<th class="postblock">' . __('Board') . '</th>'
		. '<th class="postblock" title="' . htmlentities(__('Highest post number'), ENT_QUOTES) . '">' . __('Posts') . '</th>'
		. '<th class="postblock" title="' . htmlentities(__('Average posts per hour'), ENT_QUOTES) . '">PPH</th>'
		. '<th class="postblock" title="' . htmlentities(__('Average posts per day'), ENT_QUOTES) . '">PPD</th>'
		. '<th class="postblock" title="' . htmlentities(__('Uncomfiness (posts within the hour)'), ENT_QUOTES) . '">UC</th>';
	foreach ($windows as $key => $w) {
		$head .= '<th class="postblock" title="' . htmlentities($w[1], ENT_QUOTES) . '">' . $key . '</th>';
	}

	$cells = function ($st) {
		$out = '<td>' . intval($st['count']) . '</td>'
			. '<td>' . round($st['perHour'], 2) . '</td>'
			. '<td>' . round($st['perDay'], 2) . '</td>'
			. '<td>' . intval($st['uncomfiness']) . '</td>';
		foreach ($st['rolling'] as $n) {
			$out .= '<td>' . intval($n) . '</td>';
		}
		return $out;
	};

	$body = '<tr><td>' . __('Total') . '</td>' . $cells($total) . '</tr>';

	foreach ($rows as $row) {
		$url = $root . '/' . rawurlencode($row['slug']) . '/';
		$body .= '<tr><td><a href="' . htmlentities($url, ENT_QUOTES) . '">/' . htmlentities($row['slug']) . '/</a></td>' . $cells($row) . '</tr>';
	}

	if (empty($rows)) {
		$body .= '<tr><td colspan="' . (count($windows) + 5) . '"><i>' . __('No boards yet.') . '</i></td></tr>';
	}

	return '<style>'
		. '.statswrap{max-width:100%;overflow-x:auto;margin:10px auto;text-align:center;}'
		. '.statsbox{border-collapse:collapse;margin:0 auto;text-align:left;}'
		. '.statsbox th,.statsbox td{border:1px solid;padding:6px 16px;}'
		. '.statsnote{text-align:center;font-size:smaller;margin:6px 0;}'
		. '</style>'
		. '<div class="statswrap"><table class="statsbox"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>'
		. '<div class="statsnote">'
		. __('PPH / PPD: average posts per hour / day. UC: posts in the last hour. 3D / 1W / 1M: posts in the last 3 days / week / month.') . ' ' . sprintf(__('Updated %s'), formatDate($now))
		. '</div>';
}

function rebuildStatsPage($force = false) {
	$path = 'stats.html';
	if (!$force && is_file($path) && filemtime($path) > time() - 300) {
		return;
	}
	writePage($path, buildStaticPage(array('title' => __('Board Statistics'), 'content' => statsPageContent(), 'css' => '', 'header' => 1, 'banner' => 1, 'boardbar' => 1)));
}

// thread stats: Watching / Attachments / Replies

// "Watching" = browsers that pinged a thread in the last 45 seconds. pings are in the <posts>_watching table,
// anything older than 90 seconds is dropped on write
// replies and attachments are counted live
define('SCHAN_WATCH_ACTIVE', 45);
define('SCHAN_WATCH_KEEP', 90);

function watchingTouch($board, $thread, $vid) {
	$t = storeTable('watching');
	$now = time();
	storeEnsure();
	storeQuery("INSERT INTO `" . $t . "` (`board`, `thread`, `viewer`, `seen`) VALUES ('" . storeEsc($board) . "', " . intval($thread) . ", '" . storeEsc(substr((string)$vid, 0, 64)) . "', " . $now . ") ON DUPLICATE KEY UPDATE `seen` = VALUES(`seen`)");
	storeQuery("DELETE FROM `" . $t . "` WHERE `seen` < " . ($now - SCHAN_WATCH_KEEP));
}

// array(thread id => number of viewers active right now)
function watchingCounts($board, $ids) {
	$out = array();
	$list = array();
	foreach ($ids as $id) {
		$out[$id] = 0;
		$list[] = intval($id);
	}
	if (empty($list)) {
		return $out;
	}
	$cut = time() - SCHAN_WATCH_ACTIVE;
	$rows = storeRows("SELECT `thread`, COUNT(*) AS n FROM `" . storeTable('watching') . "` WHERE `board` = '" . storeEsc($board) . "' AND `thread` IN (" . implode(',', $list) . ") AND `seen` >= " . $cut . " GROUP BY `thread`");
	foreach ($rows as $r) {
		foreach ($ids as $id) {
			if (intval($id) === intval($r['thread'])) {
				$out[$id] = (int)$r['n'];
			}
		}
	}
	return $out;
}

// array(replies, attachments) for the posts of one thread (the opening post comes first)
function threadStatsCounts($posts, $board) {
	$replies = max(0, count($posts) - 1);
	$attachments = 0;
	foreach ($posts as $p) {
		if ($p['file'] != '' && !(isset($p['file_hex']) && isEmbed($p['file_hex']))) {
			$attachments++;
		}
		if (function_exists('mediaExtrasFor')) {
			$attachments += count(mediaExtrasFor($board, $p['id']));
		}
	}
	return array($replies, $attachments);
}

// line under a thread. $live is true on the thread's own page (it also pings so the viewer counts as watching),
// index pages only read the numbers
function threadStatsHTML($thread_id, $board, $posts, $live) {
	list($replies, $attachments) = threadStatsCounts($posts, $board);
	return '<div class="threadstats" data-thread="' . intval($thread_id) . '" data-board="' . htmlentities($board, ENT_QUOTES) . '" data-live="' . ($live ? '1' : '0') . '" style="margin:6px 0;font-size:smaller;">'
		. __('Watching') . ': <span class="ts-w">-</span> &nbsp; '
		. __('Attachments') . ': <span class="ts-a">' . $attachments . '</span> &nbsp; '
		. __('Replies') . ': <span class="ts-r">' . $replies . '</span></div>';
}

// endpoint: imgboard.php?watching=ID[,ID...]&board=slug[&beat=VISITOR]
function watchingHandle() {
	$board = current_board();
	$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$_GET['watching']))))), 0, 60);
	$beat = (isset($_GET['beat']) && is_string($_GET['beat']) && preg_match('/^[A-Za-z0-9]{6,32}$/', $_GET['beat'])) ? $_GET['beat'] : '';
	$found = array();
	foreach ($ids as $id) {
		$posts = postsInThreadByID($id);
		if (!empty($posts) && $posts[0]['id'] == $id && $posts[0]['parent'] == SCHAN_NEWTHREAD && !(isset($posts[0]['moderated']) && $posts[0]['moderated'] == 0)) {
			$found[$id] = $posts;
		}
	}
	if ($beat !== '' && count($found) == 1) {
		reset($found);
		watchingTouch($board, key($found), $beat);
	}
	$counts = watchingCounts($board, array_keys($found));
	$out = array();
	foreach ($found as $id => $posts) {
		list($r, $a) = threadStatsCounts($posts, $board);
		$out[$id] = array('watching' => $counts[$id], 'replies' => $r, 'attachments' => $a);
	}
	return (object)$out;
}

function threadStatsJS() {
	return schanTemplate('flags/threadStatsJS');
}

