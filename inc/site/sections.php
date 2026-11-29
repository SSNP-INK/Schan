<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * the editable sections of the site
 *
 * 'type' => 'home'       the home page editor (inc/extra/home.php, needs the Home page extension)
 * 'type' => 'templates'  html blocks from temp/<file>.html, edited in the panel
 * 'type' => 'nav'        the buttons around the thread index (nav.php)
 *
 * for a 'templates' section:
 *   file    temp/<file>.html without .html
 *   blocks  optional array(block name => label). Only these are listed, in this order.
 *           left out = every block of the file is listed under its own name
 *
 * to add a section, add an entry. nothing else has to change
 */
function siteSections() {
	return array(
		'home' => array(
			'label' => __('Home page'),
			'desc'  => __('The front page of the site: logo, boards, recent posts and your own blocks.'),
			'type'  => 'home',
		),
		'postform' => array(
			'label' => __('Post form'),
			'desc'  => __('The form for starting a thread or replying: the fields, the thread options and the flag picker.'),
			'type'  => 'templates',
			'file'  => 'post_form',
			'blocks' => array(
				'buildPostForm_output'            => __('Form: opening'),
				'buildPostForm_output_2'          => __('Field: Name'),
				'buildPostForm_output_3'          => __('Field: Email'),
				'buildPostForm_output_4'          => __('Field: Subject'),
				'buildPostForm_output_5'          => __('Field: Message'),
				'buildPostForm_output_6'          => __('Field: Files'),
				'buildPostForm_output_7'          => __('Field: Password'),
				'buildPostForm_output_8'          => __('Form: footer row'),
				'buildPostForm_output_9'          => __('Form: closing'),
				'postFormExtrasRow'               => __('Thread options: box'),
				'postFormExtrasRow_panel'         => __('Thread options: inline option'),
				'postFormExtrasRow_panel_hidden'  => __('Thread options: option behind a button'),
				'postFormThreadOpt_flags'         => __('Thread option: Flags'),
				'postFormThreadOpt_ids'           => __('Thread option: IDs'),
				'postFormThreadOpt_opmod'         => __('Thread option: OP mod'),
				'postFormCountryFlags'            => __('Meme flag picker (heading)'),
			),
		),
		'index' => array(
			'label' => __('Thread index'),
			'desc'  => __('The board front page and its numbered pages: the delete box, the page links and the search bar. The buttons around the threads are under Index buttons.'),
			'type'  => 'templates',
			'file'  => 'board',
			'blocks' => array(
				'buildPage'                  => __('Page: above the threads'),
				'buildPage_main_html'        => __('Page: the thread list wrapper'),
				'buildPage_userdelete_html'  => __('Delete post box'),
				'buildPage_opmod_html'       => __('OP moderation box'),
				'buildPage_pagenavigator'    => __('Page links: wrapper'),
				'pagelink_page'              => __('Page links: a page number'),
				'pagelink_current'           => __('Page links: the current page'),
				'pagelink_button'            => __('Page links: Next button'),
				'pagelink_cell'              => __('Page links: Previous / Next text'),
				'pagelink_gap'               => __('Page links: gap'),
				'pagelink_catalog'           => __('Page links: Catalog link'),
				'searchbar'                  => __('Search bar'),
				'boardlocked'                => __('Board locked notice'),
				'postingmode_reply'          => __('Replying to a thread: top bar'),
				'postingmode_catalog'        => __('Catalog: top bar'),
			),
		),
		'nav' => array(
			'label' => __('Index buttons'),
			'desc'  => __('The Catalog, Top, Bottom and Expand all images buttons above and below the threads.'),
			'type'  => 'nav',
		),
		'thread' => array(
			'label' => __('Threads and posts'),
			'desc'  => __('How a single post is drawn: its header line, files, links and buttons.'),
			'type'  => 'templates',
			'file'  => 'post',
		),
		'catalog' => array(
			'label' => __('Catalog'),
			'desc'  => __('One thread in the catalog grid.'),
			'type'  => 'templates',
			'file'  => 'catalog',
		),
		'header' => array(
			'label' => __('Page header and footer'),
			'desc'  => __('The html around every public page: the head, the scripts and the footer.'),
			'type'  => 'templates',
			'file'  => 'header',
		),
	);
}

function siteSectionGet($key) {
	$all = siteSections();
	return isset($all[$key]) ? $all[$key] : null;
}

// the blocks of a 'templates' section: array(block name => label), only blocks that exist in the file
function siteSectionBlocks($section) {
	$shipped = schanTemplateBlocks($section['file']);
	$out = array();
	if (!empty($section['blocks'])) {
		foreach ($section['blocks'] as $name => $label) {
			if (isset($shipped[$name])) {
				$out[$name] = $label;
			}
		}
		return $out;
	}
	foreach ($shipped as $name => $html) {
		$out[$name] = $name;
	}
	return $out;
}
