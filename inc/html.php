<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// the page parts (header, post, catalog, manage ...) are in inc/modules.php

// optional setting from inc/instance_config.php or inc/config.php, the constant if it's defined else $default
function schanOpt($name, $default) {
	return defined($name) ? constant($name) : $default;
}

// url path (not filesystem) of the install root, e.g. "/imgb"
function installRootURL() {
	static $cached = null;
	if ($cached !== null) {
		return $cached;
	}

	if (defined('SCHAN_ROOTURL') && rtrim((string)SCHAN_ROOTURL, '/') !== '') {
		$cached = rtrim((string)SCHAN_ROOTURL, '/');
		return $cached;
	}
	// SCHAN_ROOTURL not set (or set to '' in the panel): auto-detect below

	$fs = str_replace('\\', '/', dirname(__FILE__));
	$fs = str_replace('\\', '/', dirname($fs));

	$docroot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/')) : '';

	if ($docroot !== '' && strpos($fs, $docroot) === 0) {
		$cached = substr($fs, strlen($docroot));
	} else {
		$cached = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
	}

	if ($cached === '/' || $cached === false) {
		$cached = '';
	}

	return $cached;
}

// boards shown in the manage views, always all of them
function manageVisibleBoards() {
	if (!function_exists('allBoards')) {
		return array();
	}
	$out = array();
	foreach (allBoards() as $b) {
		if (!function_exists('boardHiddenStaffOK') || boardHiddenStaffOK(is_array($b) ? $b['slug'] : $b)) {
			$out[] = $b;
		}
	}
	return $out;
}

function boardURLPrefix($res = false) {
	return $res ? '../' : '';
}

function boardOutputDir($res = false) {
	$board = current_board();
	if ($board === '') {
		return $res ? 'res/' : '';
	}
	return $board . '/' . ($res ? 'res/' : '');
}


function currentBoardRow($board = null) {
	if ($board === null) {
		$board = current_board();
	}

	if ($board === '' && !empty($GLOBALS['schan_page_title'])) {
		return array('slug' => '', 'title' => $GLOBALS['schan_page_title'], 'desc' => '', 'logo' => '', 'locked' => 0);
	}
	if (defined('SCHAN_OVERBOARD') && $board === SCHAN_OVERBOARD) {
		return array('slug' => $board, 'title' => 'overboard', 'desc' => 'Latest threads from every board', 'logo' => '', 'locked' => 0);
	}

	if ($board === '' || !function_exists('boardBySlug')) {
		return array('slug' => $board, 'title' => '', 'desc' => '', 'logo' => '', 'locked' => 0);
	}

	$r = boardBySlug($board);
	if (empty($r)) {
		return array('slug' => $board, 'title' => '', 'desc' => '', 'logo' => '', 'locked' => 0);
	}

	return $r;
}

function buildPage($htmlposts, $parent, $pages = 0, $thispage = 0, $lastpostid = 0, $render_board = null) {
	global $schan_stylesheets;

	if ($render_board === null) {
		$render_board = current_board();
	}

	$prefix = $render_board === '' ? '' : '../';
	// built-in links that can be placed in the board links bar (see the board links section of inc/modules.php)
	$nav_special = array();
	if (SCHAN_CATALOG) {
		// on a board the Catalog link goes to that board's own catalog; pages outside a board
		// (home, static pages) have no catalog of their own, so they link the overboard catalog
		$catalog_href = ($render_board === '' && defined('SCHAN_OVERBOARD') && SCHAN_OVERBOARD !== '') ? installRootURL() . '/' . rawurlencode(SCHAN_OVERBOARD) . '/catalog.html' : 'catalog.html';
		$nav_special['catalog'] = array(array('text' => __('Catalog'), 'href' => $catalog_href));
	}
	if (!empty($GLOBALS['schan_modview'])) {
		$nav_special['manage'] = array(
			array('text' => __('Manage'), 'href' => installRootURL() . '/mod.php?board=' . rawurlencode($render_board)),
			array('text' => __('Log Out'), 'href' => modBoardURL($render_board) . '?logout'),
			array('html' => trim(schanTemplate('board/nav_moderating', array('text' => __('Moderating'))))),
		);
	} elseif (SCHAN_MANAGEKEY == '') {
		$nav_special['manage'] = array(array('text' => __('Manage'), 'href' => installRootURL() . '/mod.php'));
	}
	$hide_switcher = ($parent == -3 && isset($GLOBALS['schan_page_opts']) && empty($GLOBALS['schan_page_opts']['boardbar']));

	$postingmode = "";
	$pagenavigator = "";
	if ($parent == SCHAN_NEWTHREAD) {
		$pages = max($pages, 0);
		$previous = ($thispage == 1) ? "index" : $thispage - 1;
		$next = $thispage + 1;

		$pagelinks = ($thispage == 0) ? schanTemplate('board/pagelink_cell', array('content' => __('Previous'))) : schanTemplate('board/pagelink_button', array('href' => $previous, 'text' => __('Previous')));

		// first page, last page and two either side of the current one, [...] for the gaps
		$pagenumbers = '';
		$last_shown = -1;
		for ($i = 0; $i <= $pages; $i++) {
			if ($i != 0 && $i != $pages && abs($i - $thispage) > 2) {
				continue;
			}
			if ($last_shown >= 0 && $i - $last_shown > 1) {
				$pagenumbers .= schanTemplate('board/pagelink_gap');
			}
			$last_shown = $i;
			if ($thispage == $i) {
				$pagenumbers .= schanTemplate('board/pagelink_current', array('n' => $i + 1));
			} else {
				$href = ($i == 0) ? "index" : $i;
				$pagenumbers .= schanTemplate('board/pagelink_page', array('href' => $href, 'n' => $i + 1));
			}
		}
		$pagelinks .= $pagenumbers;

		$pagelinks .= ($pages <= $thispage) ? schanTemplate('board/pagelink_cell', array('content' => __('Next'))) : schanTemplate('board/pagelink_button', array('href' => $next, 'text' => __('Next')));

		if (SCHAN_CATALOG) {
			$pagelinks .= schanTemplate('board/pagelink_catalog', array('text' => __('Catalog'), 'href' => $catalog_href));
		}
		$pagenavigator = schanTemplate('board/buildPage_pagenavigator', array('pagelinks' => $pagelinks));
	} else if ($parent == -2 || $parent == -3) {
		$postingmode = '';
	} else if ($parent == -1) {
		$postingmode = schanTemplate('board/postingmode_catalog', array('txt_return' => __('Return'), 'txt_label' => __('Catalog')));
	} else {
		$postingmode = schanTemplate('board/postingmode_reply', array('href' => $prefix, 'txt_return' => __('Return'), 'txt_label' => __('Posting mode: Reply')));
	}

	$postform = '';
	if ($parent >= 0) {
		$locked_row = currentBoardRow($render_board);
		if (!empty($GLOBALS['schan_modview'])) {
			// staff can post on locked and news boards
			$mod_account = isset($GLOBALS['account']) ? $GLOBALS['account'] : array();
			$postform = (function_exists('roleIsJanitor') && roleIsJanitor($mod_account)) ? '<hr>' : buildPostForm($parent, true, $render_board) . '<hr>';
		} else if (!empty($locked_row['locked'])) {
			$postform = schanTemplate('board/boardlocked', array('text' => __('This board is locked and is not accepting new posts.')));
		} else if ($parent == SCHAN_NEWTHREAD && function_exists('newsBoardFor') && newsBoardFor($render_board)) {
			$postform = '<hr>';
		} else {
			$postform = buildPostForm($parent, false, $render_board) . '<hr>';
		}
	}

	$globalmessage = (function_exists('globalMessageHTML') && empty($GLOBALS['schan_no_globalmessage'])) ? globalMessageHTML() : '';

	$js = '<script type="text/javascript">';
	$js .= 'var enablebacklinks = ' . (SCHAN_BACKLINKS ? 'true' : 'false') . ';';
	$live_delay = liveUpdateDelay();
	if ($parent != SCHAN_NEWTHREAD && $parent != -2 && $parent != -3 && SCHAN_AUTOREFRESH > 0 && $live_delay == 0) {
		$js .= 'var autoRefreshDelay = ' . SCHAN_AUTOREFRESH . ';';
		$js .= 'var autoRefreshThreadID = ' . $parent . ';';
		$js .= 'var autoRefreshPostID = ' . $lastpostid . ';';
	}
	if ($live_delay > 0) {
		$js .= 'var liveUpdateDelay = ' . $live_delay . ';';
	}
	$js .= '</script>';
	if ($parent > 0 && function_exists('threadStatsJS') && extensionEnabled('stats')) {
		$js .= threadStatsJS();
	}
	if ($live_delay > 0) {
		$js .= liveUpdateJS();
	}

	if ($parent >= 0 && schanOpt('SCHAN_HOVERPREVIEW', true)) {
		$js .= hoverPreviewJS($render_board);
	}
	if ($parent >= 0 && schanOpt('SCHAN_CLICKQUOTE', true)) {
		$js .= clickQuoteJS();
	}

	$txt_password = __('Password');
	$txt_delete = __('Delete');
	$txt_delete_post = __('Delete Post');

	// absolute, like the staff post form and the preview/poll scripts: a relative
	// ../imgboard.php lands on /<board>/imgboard.php (404) from res/ thread pages
	$del_action = installRootURL() . '/imgboard.php?delete';

	list($options_link, $options_modal) = buildOptionsElement();
	if (!schanOpt('SCHAN_OPTIONSLINK', true)) {
		$options_link = '';
		$options_modal = '';
	}
	if ($options_link !== '') {
		$nav_special['options'] = array(array('text' => __('Options'), 'href' => '#', 'attrs' => ' id="schanOptionsLink"'));
	}
	$switcher = $hide_switcher ? '' : boardSwitcher($render_board, $nav_special);

	$searchbar = '';
	if (schanOpt('SCHAN_SEARCHBAR', true) && function_exists('searchPage') && extensionEnabled('search') && $parent == SCHAN_NEWTHREAD && $render_board !== '' && !(defined('SCHAN_OVERBOARD') && $render_board === SCHAN_OVERBOARD)) {
		$searchbar = schanTemplate('board/searchbar', array('prefix' => $prefix, 'board' => htmlentities($render_board, ENT_QUOTES), 'txt_search' => __('search'), 'txt_submit' => __('Search')));
	}

	$userdelete_html = '';
	if (schanOpt('SCHAN_USERDELETE', true)) {
		$userdelete_html = schanTemplate('board/buildPage_userdelete_html', array('txt_delete_post' => $txt_delete_post, 'txt_password' => $txt_password, 'txt_delete' => $txt_delete));
	}

	// OP moderation links (see buildPost): the script asks the server whether the visitor is the OP of each thread and shows them if so
	if ($parent != -3 && strpos($htmlposts, 'class="inlinemod opmod"') !== false) {
		$htmlposts .= '<script>(function(){var bars=document.querySelectorAll(".inlinemod.opmod"),root=' . json_encode(installRootURL()) . ',groups={};'
			. 'Array.prototype.forEach.call(bars,function(b){var k=b.getAttribute("data-board")+":"+b.getAttribute("data-thread");(groups[k]=groups[k]||[]).push(b);});'
			. 'Object.keys(groups).forEach(function(k){(function(list){var bd=list[0].getAttribute("data-board"),th=list[0].getAttribute("data-thread"),x=new XMLHttpRequest();'
			. 'x.open("GET",root+"/imgboard.php?board="+encodeURIComponent(bd)+"&opcheck="+encodeURIComponent(th));'
			. 'x.onload=function(){var tok=(x.responseText||"").trim();if(!/^[a-f0-9]{40}$/.test(tok)){return;}'
			. 'list.forEach(function(bar){bar.style.display="block";bar.onclick=function(e){var a=e.target;if(!a||!a.getAttribute||!a.getAttribute("data-opact")){return;}e.preventDefault();'
			. 'var act=a.getAttribute("data-opact");if(act!=="ban"&&!confirm("Delete this post?")){return;}'
			. 'var f=document.createElement("form");f.method="post";f.action=root+"/imgboard.php?opmod&board="+encodeURIComponent(bd);'
			. '[["thread",th],["post",bar.getAttribute("data-post")],["action",act],["token",tok]].forEach(function(p){var i=document.createElement("input");i.type="hidden";i.name=p[0];i.value=p[1];f.appendChild(i);});'
			. 'document.body.appendChild(f);f.submit();};});};x.send();})(groups[k]);});})();</script>';
	}

	if ($parent == -3) {
		$page_css = (isset($GLOBALS['schan_page_opts']['css']) && trim($GLOBALS['schan_page_opts']['css']) !== '') ? schanTemplate('board/staticpage_css', array('css' => str_ireplace('</style', '<\\/style', $GLOBALS['schan_page_opts']['css']))) : '';
		$main_html = schanTemplate('board/staticpage', array('css' => $page_css, 'posts' => $htmlposts));
	} else {
		$main_html = schanTemplate('board/buildPage_main_html', array('searchbar' => $searchbar, 'del_action' => $del_action, 'render_board' => $render_board, 'htmlposts' => $htmlposts, 'userdelete_html' => $userdelete_html, 'pagenavigator' => $pagenavigator));
	}

	$body = schanTemplate('board/buildPage_body', array('switcher' => $switcher, 'options_modal' => $options_modal));
	$body .= boardHeaderHTML($render_board) . schanTemplate('board/buildPage', array('postingmode' => $postingmode, 'postform' => $postform, 'globalmessage' => $globalmessage, 'js' => $js, 'main_html' => $main_html));
	return pageHeader($render_board) . $body . pageFooter();
}

function rebuildIndexes($board = null) {
	if ($board === null) {
		$board = current_board();
	}
	if ($board === '') {
		return;
	}
	if (defined('SCHAN_OVERBOARD') && $board === SCHAN_OVERBOARD) {
		if (function_exists('rebuildOverboard')) {
			rebuildOverboard();
		}
		return;
	}

	$GLOBALS['schan_forced_board'] = $board;

	$page = 0;
	$i = 0;
	$htmlposts = '';
	$threads = allThreads();
	$fileboard = function_exists('layoutFileboardFor') && layoutFileboardFor($board);
	$per_page = $fileboard ? max(1, intval(SCHAN_FILEBOARD_PERPAGE)) : SCHAN_THREADSPERPAGE;
	$pages = ceil(count($threads) / $per_page) - 1;
	$outdir = boardOutputDirFor($board, false);
	$custom_index = function_exists('indexCustomFor') && indexCustomFor($board);

	foreach ($threads as $thread) {
		$replies = postsInThreadByID($thread['id']);
		$thread['omitted'] = max(0, count($replies) - SCHAN_PREVIEWREPLIES - 1);

		if ($fileboard) {
			$htmlposts .= fileboardRowHTML($thread, max(0, count($replies) - 1), $i);
		} else {
			$htmlreplies = array();
			for ($j = count($replies) - 1; $j > $thread['omitted']; $j--) {
				$htmlreplies[] = buildPost($replies[$j], SCHAN_INDEXPAGE);
			}

			if ($i > 0) {
				$htmlposts .= "\n<hr>";
			}
			$htmlposts .= buildPost($thread, SCHAN_INDEXPAGE) . implode('', array_reverse($htmlreplies));
		}

		if (++$i >= $per_page) {
			$file = ($page == 0) ? $outdir . SCHAN_INDEX : $outdir . $page . '.html';
			if (!($page == 0 && $custom_index && is_file($file))) {
				writePage($file, buildPage($fileboard ? fileboardTable($htmlposts) : $htmlposts, 0, $pages, $page, 0, $board));
			}

			$page++;
			$i = 0;
			$htmlposts = '';
		}
	}

	if ($page == 0 || $htmlposts != '') {
		$file = ($page == 0) ? $outdir . SCHAN_INDEX : $outdir . $page . '.html';
		if (!($page == 0 && $custom_index && is_file($file))) {
			writePage($file, buildPage($fileboard ? fileboardTable($htmlposts) : $htmlposts, 0, $pages, $page, 0, $board));
		}
	}

	if (SCHAN_CATALOG) {
		rebuildCatalog($board);
	}

	if (SCHAN_JSON) {
		writePage($outdir . 'threads.json', buildIndexJSON());
		writePage($outdir . 'catalog.json', buildCatalogJSON());
	}

	$GLOBALS['schan_forced_board'] = null;

	// a full rebuild does these once at the end
	if (!empty($GLOBALS['schan_rebuild_all'])) {
		return;
	}

	// overboard always follows the boards
	if (defined('SCHAN_OVERBOARD') && function_exists('rebuildOverboard')) {
		rebuildOverboard();
	}
	if (function_exists('newsRebuildCache')) {
		newsRebuildCache();
	}
	if (function_exists('rebuildPages')) {
		rebuildPages(false);
	}
}

// rebuilds everything: all threads and indexes of every board, overboard, news cache,
// every page (home, flags, stats, static), skips the 5 min throttle
function rebuildEverything() {
	$GLOBALS['schan_rebuild_all'] = true;

	foreach (allBoards() as $b) {
		$slug = is_array($b) ? $b['slug'] : $b;
		if ($slug === '' || (defined('SCHAN_OVERBOARD') && $slug === SCHAN_OVERBOARD)) {
			continue;
		}
		$GLOBALS['schan_forced_board'] = $slug;
		foreach (allThreads() as $thread) {
			rebuildThread($thread['id'], $slug);
		}
		rebuildIndexes($slug);
		$GLOBALS['schan_forced_board'] = null;
	}

	$GLOBALS['schan_rebuild_all'] = false;

	if (defined('SCHAN_OVERBOARD') && function_exists('rebuildOverboard')) {
		rebuildOverboard();
	}
	if (function_exists('newsRebuildCache')) {
		newsRebuildCache();
	}
	if (function_exists('rebuildPages')) {
		rebuildPages(true);
	}
}

function rebuildThread($id, $board = null) {
	$id = intval($id);

	if ($board === null) {
		$board = current_board();
	}
	if ($board === '') {
		return;
	}

	$GLOBALS['schan_forced_board'] = $board;

	$post = postByID($id);
	if (empty($post) || $post['moderated'] == 0) {
		@unlink(boardOutputDirFor($board, true) . $id . '.html');
		$GLOBALS['schan_forced_board'] = null;
		return;
	}

	$posts = postsInThreadByID($id);
	if (count($posts) == 0) {
		@unlink(boardOutputDirFor($board, true) . $id . '.html');
		$GLOBALS['schan_forced_board'] = null;
		return;
	}

	$htmlposts = "";
	$lastpostid = 0;
	foreach ($posts as $post) {
		$htmlposts .= buildPost($post, SCHAN_RESPAGE);
		$lastpostid = $post['id'];
	}
	if (function_exists('threadStatsHTML') && extensionEnabled('stats')) {
		$htmlposts .= threadStatsHTML($id, $board, $posts, true);
	}

	$outdir = boardOutputDirFor($board, true);
	writePage($outdir . $id . '.html', fixLinksInRes(buildPage($htmlposts, $id, 0, 0, $lastpostid, $board)));

	if (SCHAN_JSON) {
		writePage($outdir . $id . '.json', buildSingleThreadJSON($id));
	}

	$GLOBALS['schan_forced_board'] = null;
}
