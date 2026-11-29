<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

function schanExtension_home() {
	static $loaded = false;
	if ($loaded) {
		return;
	}
	$loaded = true;

	/*
	 * home page (index.html) builder and its manage section
	 *
	 * the page is made of BLOCKS in four ZONES: top (full width above the columns), left, right,
	 * bottom (full width below the columns)
	 * block types: image/logo, rotating banner, heading, boards list, recent images, recent posts, stats, custom HTML
	 * add / remove / reorder / move between zones / switch off from ?home
	 *
	 * written as a static file (index.html by default) on every board rebuild (Rebuild, or after a post, at most
	 * once per "interval"). recent.php shows the same page live. it uses the boards' own stylesheets and classes
	 * (postblock / reply) so it follows whichever theme the visitor picked, only layout css is added
	 *
	 * settings are JSON in the database (settings table, name 'home')
	 */

	// install root on disk, go up to the folder with imgboard.php
	function homeRoot() {
		static $root = null;
		if ($root === null) {
			$root = SCHAN_INC_DIR;
			for ($i = 0; $i < 4; $i++) {
				if (is_file($root . '/imgboard.php')) {
					break;
				}
				$root = dirname($root);
			}
		}
		return $root;
	}

	function homeE($s) {
		return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
	}

	// small constructors so the schema below stays readable

	function homeG($group, $def) {
		$def['group'] = $group;
		return $def;
	}

	// slider. With $inherit the lowest value is -1 and means "use the page default"
	function homeRange($label, $default, $min, $max, $unit, $inherit = false, $note = '') {
		$d = array('kind' => 'range', 'label' => $label, 'default' => $default, 'min' => $min, 'max' => $max, 'unit' => $unit);
		if ($inherit) {
			$d['inherit'] = true;
		}
		if ($note !== '') {
			$d['note'] = $note;
		}
		return $d;
	}

	// colour picker. An empty value means "use the theme's colour"
	function homeColorField($label, $note = '') {
		$d = array('kind' => 'color', 'label' => $label, 'default' => '');
		if ($note !== '') {
			$d['note'] = $note;
		}
		return $d;
	}

	function homeBorderStyles($with_default) {
		$o = array();
		if ($with_default) {
			$o['default'] = __('Default');
		}
		$o['solid'] = __('Solid');
		$o['dashed'] = __('Dashed');
		$o['dotted'] = __('Dotted');
		$o['double'] = __('Double');
		$o['none'] = __('None');
		return $o;
	}

	function homeShapes($with_default) {
		$o = array();
		if ($with_default) {
			$o['default'] = __('Default (page setting)');
		}
		$o['square'] = __('Square corners');
		$o['rounded'] = __('Rounded corners');
		$o['pill'] = __('Pill');
		$o['ellipse'] = __('Oval');
		return $o;
	}

	function homeAligns($with_default) {
		$o = array();
		if ($with_default) {
			$o['default'] = __('Default');
		}
		$o['left'] = __('Left');
		$o['center'] = __('Centered');
		$o['right'] = __('Right');
		return $o;
	}

	// text alignment, with "justify" (only makes sense for running text, not for titles or positions)
	function homeTextAligns($with_default) {
		$o = array();
		if ($with_default) {
			$o['default'] = __('Default');
		}
		$o['left'] = __('Left');
		$o['center'] = __('Centered');
		$o['right'] = __('Right');
		$o['justify'] = __('Justified');
		return $o;
	}

	// schema: every setting is described once and used for the form, the defaults and the sanitizer

	/*
	 * SECTIONS are extra full-width rows the administrator adds. Each one has its own number of columns, background,
	 * padding, width and text alignment, and any block can be placed in one (block setting "Place").
	 * ids are s1, s2 ... They are kept in the settings under 'sections'.
	 */
	function homeSectionPlaces() {
		return array(
			'before_columns' => __('Between the Top blocks and the columns'),
			'after_columns'  => __('Between the columns and the Bottom blocks'),
			'end'            => __('After the Bottom blocks'),
		);
	}

	function homeSectionFields() {
		$f = array();
		$f['enabled'] = array('kind' => 'bool', 'label' => __('Show this section'), 'default' => 1);
		$f['name'] = array('kind' => 'text', 'label' => __('Name'), 'default' => __('Section'),
			'note' => __('Shown in this editor, and on the page when the heading below is on.'));
		$f['show_name'] = array('kind' => 'bool', 'label' => __('Show the name as a heading'), 'default' => 0);
		$f['name_align'] = array('kind' => 'select', 'label' => __('Heading alignment'), 'default' => 'left', 'options' => homeAligns(false));
		$f['place'] = array('kind' => 'select', 'label' => __('Where it goes on the page'), 'default' => 'after_columns', 'options' => homeSectionPlaces());
		$f['cols'] = homeRange(__('Columns'), 2, 1, 6, '', false, __('Blocks in this section flow into this many columns. Each block can span several (block settings, Size).'));
		$f['gap'] = homeRange(__('Space between boxes'), -1, -1, 60, 'px', true);
		$f['width'] = homeRange(__('Section width'), 100, 10, 100, '%');
		$f['position'] = array('kind' => 'select', 'label' => __('Section position (when narrower than 100%)'), 'default' => 'center', 'options' => homeAligns(false));
		$f['text_align'] = array('kind' => 'select', 'label' => __('Text alignment inside its boxes'), 'default' => 'default', 'options' => homeTextAligns(true),
			'note' => __('Used by blocks of this section whose own Text alignment is Default.'));
		$f['bg'] = homeColorField(__('Background color'), __('Empty keeps the page background.'));
		$f['pad'] = homeRange(__('Padding'), 0, 0, 60, 'px');
		$f['hide_mobile'] = array('kind' => 'bool', 'label' => __('Hide on small screens'), 'default' => 0);
		return $f;
	}

	function homeNewSection($id) {
		$s = array('id' => $id);
		foreach (homeSectionFields() as $k => $def) {
			$s[$k] = $def['default'];
		}
		return $s;
	}

	// fills anything missing and drops rows that are not sections
	function homeCleanSections($list) {
		$out = array();
		if (!is_array($list)) {
			return $out;
		}
		$places = homeSectionPlaces();
		foreach ($list as $s) {
			if (!is_array($s) || empty($s['id']) || !preg_match('/^s\d+$/', (string)$s['id'])) {
				continue;
			}
			$full = homeNewSection((string)$s['id']);
			foreach ($full as $k => $v) {
				if ($k !== 'id' && array_key_exists($k, $s)) {
					$full[$k] = $s[$k];
				}
			}
			if (!isset($places[$full['place']])) {
				$full['place'] = 'after_columns';
			}
			$out[] = $full;
		}
		return $out;
	}

	// the sections in use. Read straight from the stored settings (not through homeLoad) because block defaults need
	// the zone list while homeLoad is still building. homeLoad / homeSave keep this in step.
	function homeSections($set = null) {
		static $memo = null;
		if (is_array($set)) {
			$memo = $set;
			return $memo;
		}
		if ($memo === null) {
			$raw = storeJsonGet('home', array());
			$memo = (is_array($raw) && isset($raw['sections'])) ? homeCleanSections($raw['sections']) : array();
		}
		return $memo;
	}

	function homeSectionFind($cfg, $id) {
		if (!empty($cfg['sections']) && is_array($cfg['sections'])) {
			foreach ($cfg['sections'] as $s) {
				if ($s['id'] === $id) {
					return $s;
				}
			}
		}
		return null;
	}

	function homeZones($cfg = null) {
		$z = array(
			'top'    => __('Top (full width)'),
			'left'   => __('Left column'),
			'right'  => __('Right column'),
			'bottom' => __('Bottom (full width)'),
		);
		$secs = ($cfg !== null && isset($cfg['sections'])) ? $cfg['sections'] : homeSections();
		foreach ($secs as $s) {
			$name = trim((string)$s['name']) !== '' ? $s['name'] : $s['id'];
			$z[$s['id']] = sprintf(__('Section: %s'), $name);
		}
		return $z;
	}

	function homeGlobalGroups() {
		return array(
			'page'   => __('Page'),
			'layout' => __('Layout and grid'),
			'colors' => __('Page colors and background'),
			'text'   => __('Page text'),
			'boxes'  => __('Boxes (default for every block)'),
			'build'  => __('Rebuilding'),
			'adv'    => __('Advanced'),
		);
	}

	function homeBlockGroups() {
		return array(
			'general' => __('General'),
			'content' => __('Content'),
			'title'   => __('Title and box'),
			'colors'  => __('Colors'),
			'border'  => __('Corners, border and effects'),
			'size'    => __('Size, spacing and grid'),
		);
	}

	function homeGlobalFields() {
		$bw = defined('SCHAN_HOMEBOXBORDER') ? max(0, min(12, intval(SCHAN_HOMEBOXBORDER))) : 1;
		$f = array();

		// page
		$f['enabled'] = homeG('page', array('kind' => 'bool', 'label' => __('Generate the home page'), 'default' => 1,
			'note' => __('When off, the existing file is left alone.')));
		$f['output'] = homeG('page', array('kind' => 'select', 'label' => __('Home page file type'), 'default' => 'php',
			'options' => array(
				'html' => __('Static HTML file (index.html), rebuilt when boards are rebuilt'),
				'php' => __('PHP file (index.php), drawn live on every visit'),
			),
			'note' => __('PHP: the page is built when it is opened, so it follows theme and CSS changes at once and never needs a rebuild. It needs PHP and an index.php entry in the server index list (the supplied .htaccess has it; with nginx add index.php to the index line). Switching removes the other kind of file when this page made it.')));
		$f['file'] = homeG('page', array('kind' => 'text', 'label' => __('File name'), 'default' => 'index.php',
			'note' => __('Written in the install directory. Letters, numbers, - and _. The ending is .php or .html to match the file type above. A file that was not made by this page is saved as .bak first.')));
		$f['live_cache'] = homeG('page', array('kind' => 'int', 'label' => __('PHP page: keep the built page for (seconds)'), 'default' => 30, 'min' => 0, 'max' => 3600,
			'note' => __('Only for the PHP file type. Visitors in this time get the same built page, which keeps a busy site fast. 0 builds it on every visit. Stylesheets are never cached, so CSS changes show at once either way.')));
		$f['site'] = homeG('page', array('kind' => 'text', 'label' => __('Site name'), 'default' => '',
			'note' => __('Used for {site} in texts. Empty uses the host name.')));
		$f['title'] = homeG('page', array('kind' => 'text', 'label' => __('Page title'), 'default' => '',
			'note' => __('Shown in the browser tab. Empty uses the site name.')));
		$f['show_boardbar'] = homeG('page', array('kind' => 'bool', 'label' => __('Board bar'), 'default' => 1,
			'note' => __('The board links and your extra links at the top, like every other page.')));
		$f['header'] = homeG('page', array('kind' => 'bool', 'label' => __('Page title at the top'), 'default' => 0,
			'note' => __('The big title line the boards show. Off by default because the page has its own logo / heading blocks.')));
		$f['globalmessage'] = homeG('page', array('kind' => 'bool', 'label' => __('Global message'), 'default' => 0,
			'note' => __('Show the site-wide message on the home page. Off by default; the boards always show it.')));
		$f['page_banner'] = homeG('page', array('kind' => 'bool', 'label' => __('Banner at the top'), 'default' => 0,
			'note' => __('Same as adding a Rotating banner block, but placed above everything.')));
		$f['exclude'] = homeG('page', array('kind' => 'text', 'label' => __('Leave out boards'), 'default' => '',
			'note' => __('Board names separated by commas, e.g. test, staff. They are left out of every block.')));
		$f['hide_pending'] = homeG('page', array('kind' => 'bool', 'label' => __('Leave out posts waiting for approval'), 'default' => 1));

		// layout
		$f['layout'] = homeG('layout', array('kind' => 'select', 'label' => __('Layout'), 'default' => 'columns',
			'options' => array(
				'columns' => __('Two columns (Left and Right zones)'),
				'grid' => __('Grid (Left and Right blocks flow into a grid)'),
				'stack' => __('One column (everything stacked)'),
			),
			'note' => __('Top and Bottom blocks are always full width. In a grid, each block can span several columns (block settings, Size).')));
		$f['width'] = homeG('layout', homeRange(__('Page width'), 900, 300, 2400, 'px'));
		$f['left_width'] = homeG('layout', homeRange(__('Left column width (two columns layout)'), 48, 10, 90, '%'));
		$f['grid_cols'] = homeG('layout', homeRange(__('Grid columns (grid layout)'), 3, 2, 6, ''));
		$f['gap'] = homeG('layout', homeRange(__('Space between boxes'), 8, 0, 60, 'px'));
		$f['margin_y'] = homeG('layout', homeRange(__('Space above and below the page content'), 10, 0, 200, 'px'));
		$f['page_align'] = homeG('layout', array('kind' => 'select', 'label' => __('Page position'), 'default' => 'center',
			'options' => homeAligns(false)));
		$f['mobile_break'] = homeG('layout', homeRange(__('Switch to one column below this screen width'), 696, 300, 1400, 'px'));

		// page colors and background
		$f['page_bg'] = homeG('colors', homeColorField(__('Page background color'), __('Empty keeps the theme background.')));
		$f['page_bg_image'] = homeG('colors', array('kind' => 'text', 'label' => __('Page background image'), 'default' => '',
			'note' => __('A full address, or a path inside the install such as static/home/bg.png. Empty for none.')));
		$f['page_bg_repeat'] = homeG('colors', array('kind' => 'select', 'label' => __('Background image repeat'), 'default' => 'repeat',
			'options' => array('repeat' => __('Tile'), 'no-repeat' => __('Do not repeat'), 'repeat-x' => __('Repeat sideways'), 'repeat-y' => __('Repeat downwards'))));
		$f['page_bg_size'] = homeG('colors', array('kind' => 'select', 'label' => __('Background image size'), 'default' => 'auto',
			'options' => array('auto' => __('Natural size'), 'cover' => __('Cover the page'), 'contain' => __('Fit inside'))));
		$f['page_bg_fixed'] = homeG('colors', array('kind' => 'bool', 'label' => __('Keep the background image fixed while scrolling'), 'default' => 0));
		$f['page_text'] = homeG('colors', homeColorField(__('Page text color'), __('Empty keeps the theme text color.')));
		$f['page_link'] = homeG('colors', homeColorField(__('Page link color'), __('Empty keeps the theme link color.')));

		// page text
		$f['font'] = homeG('text', array('kind' => 'select', 'label' => __('Font'), 'default' => 'theme',
			'options' => array('theme' => __('Theme font'), 'sans' => __('Sans-serif'), 'serif' => __('Serif'), 'mono' => __('Monospace'), 'custom' => __('My own (below)'))));
		$f['font_custom'] = homeG('text', array('kind' => 'text', 'label' => __('My own font list'), 'default' => '',
			'note' => __('Font names separated by commas, e.g. Verdana, Tahoma, sans-serif. Only letters, numbers, spaces and , . - are kept.')));
		$f['font_size'] = homeG('text', homeRange(__('Text size'), 100, 50, 250, '%'));

		// boxes
		$f['titles'] = homeG('boxes', array('kind' => 'bool', 'label' => __('Show block titles'), 'default' => 1,
			'note' => __('Master switch. Each block can also turn its own title on or off.')));
		$f['box_markup'] = homeG('boxes', array('kind' => 'select', 'label' => __('Box markup'), 'default' => 'theme',
			'options' => array('theme' => __('Theme boxes (colored by the active theme, like posts and the post form)'), 'table' => __('Plain theme tables (older look)'), 'plain' => __('Simple divs')),
			'note' => __('All use the postblock / reply classes. Theme boxes use the boards\' own post and form-label markup, so every theme colors them with its own palette.')));
		$f['box_shape'] = homeG('boxes', array('kind' => 'select', 'label' => __('Box shape'), 'default' => 'square', 'options' => homeShapes(false)));
		$f['box_radius'] = homeG('boxes', homeRange(__('Corner radius (rounded shape)'), 8, 0, 60, 'px'));
		$f['box_border'] = homeG('boxes', homeRange(__('Border thickness'), $bw, 0, 12, 'px'));
		$f['box_border_style'] = homeG('boxes', array('kind' => 'select', 'label' => __('Border style'), 'default' => 'solid', 'options' => homeBorderStyles(false)));
		$f['box_border_color'] = homeG('boxes', homeColorField(__('Border color'), __('Empty uses the text color.')));
		$f['box_bg'] = homeG('boxes', homeColorField(__('Box background color'), __('Empty keeps the theme color.')));
		$f['box_text'] = homeG('boxes', homeColorField(__('Box text color')));
		$f['box_link'] = homeG('boxes', homeColorField(__('Box link color')));
		$f['box_title_bg'] = homeG('boxes', homeColorField(__('Title bar background color')));
		$f['box_title_text'] = homeG('boxes', homeColorField(__('Title bar text color')));
		$f['box_title_size'] = homeG('boxes', homeRange(__('Title text size'), 100, 50, 250, '%'));
		$f['box_title_align'] = homeG('boxes', array('kind' => 'select', 'label' => __('Title alignment'), 'default' => 'left', 'options' => homeAligns(false)));
		$f['box_title_pad'] = homeG('boxes', homeRange(__('Title bar thickness (space above and below the title)'), -1, -1, 60, 'px', true,
			__('Far left follows "Padding inside boxes".')));
		$f['box_title_line'] = homeG('boxes', homeRange(__('Line under the title bar thickness'), -1, -1, 12, 'px', true,
			__('Far left follows the border thickness.')));
		$f['box_text_align'] = homeG('boxes', array('kind' => 'select', 'label' => __('Text alignment inside boxes'), 'default' => 'left', 'options' => homeTextAligns(false),
			'note' => __('Used by every block whose own Text alignment is Default. Logo, banner, heading and divider blocks keep their own centered look.')));
		$f['box_pad'] = homeG('boxes', homeRange(__('Padding inside boxes'), 4, 0, 40, 'px'));
		$f['box_shadow'] = homeG('boxes', homeRange(__('Shadow (0 = none)'), 0, 0, 40, 'px'));
		$f['box_opacity'] = homeG('boxes', homeRange(__('Opacity'), 100, 10, 100, '%'));

		// rebuilding
		$f['auto'] = homeG('build', array('kind' => 'bool', 'label' => __('Rebuild automatically when boards are rebuilt'), 'default' => 1,
			'note' => __('Runs after posts and on Rebuild. Turn off to rebuild only from this page.')));
		$f['interval'] = homeG('build', array('kind' => 'int', 'label' => __('Automatic rebuild at most every (seconds)'), 'default' => 60, 'min' => 0, 'max' => 86400,
			'note' => __('Rebuild (and Save) always rebuild at once.')));

		// advanced
		$f['head'] = homeG('adv', array('kind' => 'textarea', 'label' => __('Extra <head> HTML'), 'default' => '', 'rows' => 3,
			'note' => __('Optional. Added at the end of the head. The standard head, style list, Manage / Options links, options window and footer are always included.')));
		$f['css'] = homeG('adv', array('kind' => 'textarea', 'label' => __('Custom CSS'), 'default' => '', 'rows' => 8,
			'note' => __('Optional. Added last. Classes: .homewrap .homeblock .homeboxed .homebox .homecols .homecol .homegrid .hometitle .postblock .reply .homeline .homeimg .homehr. Each block also has its own class such as .hb-b1.')));
		return $f;
	}

	// image styling shared by the image block and the recent images block
	function homeImageStyleFields() {
		return array(
			'img_shape' => array('kind' => 'select', 'label' => __('Image shape'), 'default' => 'square',
				'options' => array('square' => __('Square corners'), 'rounded' => __('Rounded corners'), 'circle' => __('Circle (cropped square)'))),
			'img_radius' => homeRange(__('Image corner radius (rounded shape)'), 8, 0, 100, 'px'),
			'img_border' => homeRange(__('Image border thickness'), 0, 0, 20, 'px'),
			'img_border_color' => homeColorField(__('Image border color'), __('Empty uses the text color.')),
		);
	}

	function homeBlockTypes() {
		$img = homeImageStyleFields();
		return array(
			'image' => array('label' => __('Image / logo'), 'zone' => 'top', 'box' => 0, 'align' => 'center', 'title' => '', 'fields' => array_merge(array(
				'src' => array('kind' => 'image', 'label' => __('Image address'), 'default' => '',
					'note' => __('A full address, or a path inside the install such as static/logo.png. Or upload one below.')),
				'width' => homeRange(__('Width (0 = natural size)'), 240, 0, 2000, 'px'),
				'link' => array('kind' => 'text', 'label' => __('Link address'), 'default' => ''),
				'alt' => array('kind' => 'text', 'label' => __('Alternative text'), 'default' => ''),
			), $img)),
			'banner' => array('label' => __('Rotating banner'), 'zone' => 'top', 'box' => 0, 'align' => 'center', 'title' => '', 'fields' => array(),
				'help' => __('Shows a random image from the banners folder, the same banner the boards show. Click it for another.')),
			'heading' => array('label' => __('Heading'), 'zone' => 'top', 'box' => 0, 'align' => 'center', 'title' => '', 'fields' => array(
				'text' => array('kind' => 'text', 'label' => __('Text'), 'default' => '{site}'),
				'sub' => array('kind' => 'text', 'label' => __('Smaller line under it'), 'default' => ''),
				'size' => homeRange(__('Text size'), 200, 50, 500, '%'),
				'bold' => array('kind' => 'bool', 'label' => __('Bold'), 'default' => 1),
				'italic' => array('kind' => 'bool', 'label' => __('Italic'), 'default' => 0),
				'spacing' => homeRange(__('Letter spacing'), 0, 0, 20, 'px'),
			), 'help' => __('Texts can use {site}, {year}, {boards}, {posts}, {threads} and {updated}.')),
			'divider' => array('label' => __('Divider / spacer'), 'zone' => 'bottom', 'box' => 0, 'align' => 'center', 'title' => '', 'fields' => array(
				'mode' => array('kind' => 'select', 'label' => __('Shows'), 'default' => 'line',
					'options' => array('line' => __('A line'), 'space' => __('Empty space'))),
				'thick' => homeRange(__('Line thickness'), 2, 1, 30, 'px'),
				'line_style' => array('kind' => 'select', 'label' => __('Line style'), 'default' => 'solid',
					'options' => homeBorderStyles(false)),
				'line_color' => homeColorField(__('Line color'), __('Empty uses the text color.')),
				'length' => homeRange(__('Line length'), 100, 5, 100, '%'),
				'space' => homeRange(__('Space around the line (or height of the spacer)'), 12, 0, 300, 'px'),
				'rounded' => array('kind' => 'bool', 'label' => __('Rounded line ends'), 'default' => 1),
			), 'help' => __('A thin rule between sections, or just empty space.')),
			'boards' => array('label' => __('Boards'), 'zone' => 'top', 'box' => 1, 'align' => 'left', 'title' => __('Boards'), 'fields' => array(
				'mode' => array('kind' => 'select', 'label' => __('List'), 'default' => 'auto',
					'options' => array('auto' => __('Every board, automatically'), 'custom' => __('My own list (below)'))),
				'label' => array('kind' => 'select', 'label' => __('Automatic list shows'), 'default' => 'title',
					'options' => array('title' => __('Board title'), 'slug' => __('/name/'), 'both' => __('/name/ and title'))),
				'columns' => homeRange(__('Automatic list columns'), 2, 1, 6, ''),
				'pages' => array('kind' => 'bool', 'label' => __('Automatic list also shows static pages'), 'default' => 0),
				'list' => array('kind' => 'textarea', 'label' => __('My own list'), 'default' => '', 'rows' => 9,
					'note' => __('One entry per line. "# Heading" starts a new column (add " | address" to link it). "board:name" or just the board name links a board. "page:name" links a static page. "Label | address" links anything.')),
			)),
			'recent_images' => array('label' => __('Recent images'), 'zone' => 'left', 'box' => 1, 'align' => 'left', 'title' => __('Recent Images'), 'fields' => array_merge(array(
				'count' => array('kind' => 'int', 'label' => __('How many'), 'default' => 3, 'min' => 1, 'max' => 50),
				'width' => homeRange(__('Width (0 = natural size)'), 0, 0, 2000, 'px'),
				'columns' => homeRange(__('Images per row'), 1, 1, 6, ''),
				'img_gap' => homeRange(__('Space between images (several per row)'), 4, 0, 30, 'px'),
				'only' => array('kind' => 'text', 'label' => __('Only these boards'), 'default' => '', 'note' => __('Board names separated by commas. Empty means all.')),
				'spoilers' => array('kind' => 'bool', 'label' => __('Skip spoilered images'), 'default' => 1),
			), $img)),
			'recent_posts' => array('label' => __('Recent posts'), 'zone' => 'right', 'box' => 1, 'align' => 'left', 'title' => __('Latest Posts'), 'fields' => array(
				'count' => array('kind' => 'int', 'label' => __('How many'), 'default' => 10, 'min' => 1, 'max' => 100),
				'length' => array('kind' => 'int', 'label' => __('Text length (characters)'), 'default' => 60, 'min' => 10, 'max' => 300),
				'label' => array('kind' => 'select', 'label' => __('Before each line show'), 'default' => 'title',
					'options' => array('title' => __('Board title'), 'slug' => __('/name/'), 'none' => __('Nothing'))),
				'threads' => array('kind' => 'bool', 'label' => __('Only new threads (no replies)'), 'default' => 0),
				'only' => array('kind' => 'text', 'label' => __('Only these boards'), 'default' => '', 'note' => __('Board names separated by commas. Empty means all.')),
			)),
			'stats' => array('label' => __('Stats'), 'zone' => 'right', 'box' => 1, 'align' => 'left', 'title' => __('Stats'), 'fields' => array(
				'posts' => array('kind' => 'bool', 'label' => __('Total posts'), 'default' => 1),
				'threads' => array('kind' => 'bool', 'label' => __('Total threads'), 'default' => 0),
				'posters' => array('kind' => 'bool', 'label' => __('Unique posters'), 'default' => 1),
				'content' => array('kind' => 'bool', 'label' => __('Active content'), 'default' => 1),
				'day' => array('kind' => 'bool', 'label' => __('Posts in the last 24 hours'), 'default' => 0),
				'boards' => array('kind' => 'bool', 'label' => __('Number of boards'), 'default' => 0),
				'last' => array('kind' => 'bool', 'label' => __('Time of the last post'), 'default' => 0),
			)),
			'html' => array('label' => __('Custom HTML'), 'zone' => 'bottom', 'box' => 0, 'align' => 'left', 'title' => __('Custom block'), 'fields' => array(
				'html' => array('kind' => 'textarea', 'label' => __('HTML'), 'default' => '', 'rows' => 8,
					'note' => __('Texts can use {site}, {year}, {boards}, {posts}, {threads} and {updated}.')),
			)),
		);
	}

	// settings every block has. Sliders that can be left on "default" use -1, colours use an empty value
	function homeCommonFields($type) {
		$t = homeBlockTypes();
		$d = $t[$type];
		$f = array();

		// general
		$f['enabled'] = homeG('general', array('kind' => 'bool', 'label' => __('Show this block'), 'default' => 1));
		$f['zone'] = homeG('general', array('kind' => 'select', 'label' => __('Place'), 'default' => $d['zone'], 'options' => homeZones()));
		$f['align'] = homeG('general', array('kind' => 'select', 'label' => __('Text alignment'), 'default' => 'default', 'options' => homeTextAligns(true),
			'note' => __('Default follows the section or the page (Page settings, Boxes).')));
		$f['hide_mobile'] = homeG('general', array('kind' => 'bool', 'label' => __('Hide on small screens'), 'default' => 0));
		$f['class'] = homeG('general', array('kind' => 'text', 'label' => __('Extra CSS class'), 'default' => ''));

		// title and box
		$f['title'] = homeG('title', array('kind' => 'text', 'label' => __('Title'), 'default' => $d['title']));
		$f['show_title'] = homeG('title', array('kind' => 'bool', 'label' => __('Show the title'), 'default' => $d['box']));
		$f['box'] = homeG('title', array('kind' => 'bool', 'label' => __('Draw a box around the block'), 'default' => $d['box'],
			'note' => __('With a box the title is a bar on top of it. Without one the title is a plain line above the block.')));
		$f['title_align'] = homeG('title', array('kind' => 'select', 'label' => __('Title alignment'), 'default' => 'default', 'options' => homeAligns(true)));
		$f['title_size'] = homeG('title', homeRange(__('Title text size'), -1, -1, 250, '%', true));
		$f['title_pad'] = homeG('title', homeRange(__('Title bar thickness (space above and below the title)'), -1, -1, 60, 'px', true));
		$f['title_line'] = homeG('title', homeRange(__('Line under the title bar thickness'), -1, -1, 12, 'px', true));

		// colors
		$f['bg_color'] = homeG('colors', homeColorField(__('Background color')));
		$f['text_color'] = homeG('colors', homeColorField(__('Text color')));
		$f['link_color'] = homeG('colors', homeColorField(__('Link color')));
		$f['title_bg_color'] = homeG('colors', homeColorField(__('Title background color')));
		$f['title_text_color'] = homeG('colors', homeColorField(__('Title text color')));
		$f['border_color'] = homeG('colors', homeColorField(__('Border color')));

		// corners, border, effects
		$f['shape'] = homeG('border', array('kind' => 'select', 'label' => __('Shape'), 'default' => 'default', 'options' => homeShapes(true)));
		$f['radius'] = homeG('border', homeRange(__('Corner radius (rounded shape)'), -1, -1, 60, 'px', true));
		$f['border'] = homeG('border', homeRange(__('Border thickness'), -1, -1, 12, 'px', true));
		$f['border_style'] = homeG('border', array('kind' => 'select', 'label' => __('Border style'), 'default' => 'default', 'options' => homeBorderStyles(true)));
		$f['shadow'] = homeG('border', homeRange(__('Shadow'), -1, -1, 40, 'px', true));
		$f['opacity'] = homeG('border', homeRange(__('Opacity'), -1, -1, 100, '%', true));

		// size, spacing, grid
		$f['pad'] = homeG('size', homeRange(__('Padding inside'), -1, -1, 60, 'px', true));
		$f['font_size'] = homeG('size', homeRange(__('Text size'), 100, 50, 300, '%'));
		$f['line_gap'] = homeG('size', homeRange(__('Space between lines'), -1, -1, 30, 'px', true));
		$f['block_width'] = homeG('size', homeRange(__('Block width'), 100, 10, 100, '%'));
		$f['block_align'] = homeG('size', array('kind' => 'select', 'label' => __('Block position (when narrower than 100%)'), 'default' => 'center', 'options' => homeAligns(false)));
		$f['height'] = homeG('size', homeRange(__('Maximum height (0 = no limit, scrolls)'), 0, 0, 1500, 'px'));
		$f['span'] = homeG('size', homeRange(__('Grid columns to span (grid layout)'), 1, 1, 6, ''));
		$f['space_before'] = homeG('size', homeRange(__('Extra space above'), 0, 0, 100, 'px'));
		$f['space_after'] = homeG('size', homeRange(__('Extra space below'), 0, 0, 100, 'px'));
		return $f;
	}

	// defaults, storage

	function homeNewBlock($type, $id) {
		$types = homeBlockTypes();
		$b = array('id' => $id, 'type' => $type);
		foreach (homeCommonFields($type) as $k => $def) {
			$b[$k] = $def['default'];
		}
		foreach ($types[$type]['fields'] as $k => $def) {
			$b[$k] = $def['default'];
		}
		return $b;
	}

	// A logo that already exists in the install, so the default page shows one
	function homeFindLogo() {
		$root = homeRoot();
		foreach (array('logo', 'static/logo', 'static/home/logo', 'img/logo', 'images/logo') as $base) {
			foreach (array('png', 'jpg', 'jpeg', 'gif', 'webp', 'svg') as $ext) {
				if (is_file($root . '/' . $base . '.' . $ext)) {
					return $base . '.' . $ext;
				}
			}
		}
		return '';
	}

	function homeDefaults() {
		$cfg = array('next' => 1, 'next_section' => 1, 'sections' => array(), 'blocks' => array());
		foreach (homeGlobalFields() as $k => $def) {
			$cfg[$k] = $def['default'];
		}
		$order = array('image', 'boards', 'recent_images', 'recent_posts', 'stats');
		foreach ($order as $type) {
			$b = homeNewBlock($type, 'b' . $cfg['next']);
			$cfg['next']++;
			if ($type === 'image') {
				$b['src'] = homeFindLogo();
			}
			$cfg['blocks'][] = $b;
		}
		return $cfg;
	}

	// fills anything missing so older saved settings keep working when options are added
	function homeNormalize($stored) {
		if (!is_array($stored) || !isset($stored['blocks']) || !is_array($stored['blocks'])) {
			return homeDefaults();
		}
		$cfg = $stored;
		foreach (homeGlobalFields() as $k => $def) {
			if (!array_key_exists($k, $cfg)) {
				$cfg[$k] = $def['default'];
			}
		}
		$types = homeBlockTypes();
		$cfg['sections'] = homeCleanSections(isset($cfg['sections']) ? $cfg['sections'] : array());
		$smax = 0;
		foreach ($cfg['sections'] as $sec) {
			$smax = max($smax, intval(substr($sec['id'], 1)));
		}
		$cfg['next_section'] = max(isset($cfg['next_section']) ? intval($cfg['next_section']) : 1, $smax + 1);
		$zone_list = homeZones($cfg);
		$blocks = array();
		$max = 0;
		foreach ($cfg['blocks'] as $b) {
			if (!is_array($b) || empty($b['type']) || !isset($types[$b['type']]) || empty($b['id'])) {
				continue;
			}
			$full = homeNewBlock($b['type'], (string)$b['id']);
			foreach ($full as $k => $v) {
				if (array_key_exists($k, $b)) {
					$full[$k] = $b[$k];
				}
			}
			if (!array_key_exists('show_title', $b)) {
				$full['show_title'] = !empty($b['box']) ? 1 : 0;
			}
			if (!isset($zone_list[$full['zone']])) {
				$full['zone'] = $types[$b['type']]['zone'];
			}
			if (preg_match('/^b(\d+)$/', $full['id'], $m)) {
				$max = max($max, intval($m[1]));
			}
			$blocks[] = $full;
		}
		$cfg['blocks'] = $blocks;
		$cfg['next'] = max(isset($cfg['next']) ? intval($cfg['next']) : 1, $max + 1);
		return $cfg;
	}

	function homeLoad($force = false) {
		static $cache = null;
		if ($cache !== null && !$force) {
			return $cache;
		}
		$cache = homeNormalize(storeJsonGet('home', array()));
		homeSections($cache['sections']);
		return $cache;
	}

	function homeSave($cfg) {
		$ok = storeJsonSet('home', $cfg, JSON_UNESCAPED_UNICODE);
		homeLoad(true);
		homeClearLiveCache();
		return $ok;
	}

	// small helpers

	function homeSlugList($str) {
		$out = array();
		foreach (preg_split('/[\s,;]+/', strtolower(trim((string)$str)), -1, PREG_SPLIT_NO_EMPTY) as $s) {
			$out[$s] = $s;
		}
		return array_values($out);
	}

	function homeIsPHP($cfg) {
		return isset($cfg['output']) && $cfg['output'] === 'php';
	}

	// the base name from the setting, with the ending that matches the file type
	function homeFileBase($cfg) {
		$f = isset($cfg['file']) ? trim((string)$cfg['file']) : '';
		$f = preg_replace('/\.(html|php)$/i', '', $f);
		return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,60}$/', $f) ? $f : 'index';
	}

	function homeFileName($cfg) {
		return homeFileBase($cfg) . (homeIsPHP($cfg) ? '.php' : '.html');
	}

	// relative paths are taken from the install root. Script-like addresses are refused
	function homeURL($u) {
		$u = trim((string)$u);
		if ($u === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $u)) {
			return '';
		}
		if (preg_match('#^([a-z][a-z0-9+.-]*:|//|/|\#|\?)#i', $u)) {
			return $u;
		}
		return installRootURL() . '/' . ltrim($u, '/');
	}

	function homeLen($s) {
		return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
	}

	function homeSub($s, $len) {
		return function_exists('mb_substr') ? mb_substr($s, 0, $len, 'UTF-8') : substr($s, 0, $len);
	}

	// stored post text is already HTML-escaped; turn it back into plain text
	function homePlain($html) {
		$t = str_ireplace(array('<br>', '<br/>', '<br />', "\n", "\r"), ' ', (string)$html);
		$t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
		return trim(preg_replace('/\s+/', ' ', $t));
	}

	function homeSize($bytes) {
		if ($bytes >= 1073741824) {
			return round($bytes / 1073741824, 1) . ' GB';
		}
		if ($bytes >= 1048576) {
			return round($bytes / 1048576, 1) . ' MB';
		}
		if ($bytes >= 1024) {
			return round($bytes / 1024, 1) . ' KB';
		}
		return $bytes . ' B';
	}

	function homeDate($ts) {
		return function_exists('formatDate') ? formatDate($ts) : date('Y-m-d H:i', $ts);
	}

	function homeSiteName($cfg) {
		$s = trim((string)$cfg['site']);
		if ($s === '' && !empty($_SERVER['HTTP_HOST'])) {
			$s = preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST']);
		}
		return $s !== '' ? $s : 'Home';
	}

	function homeTokens($cfg, $data) {
		return array(
			'{site}' => homeE(homeSiteName($cfg)),
			'{year}' => date('Y'),
			'{boards}' => count($data['boards']),
			'{posts}' => $data['stats']['posts'],
			'{threads}' => $data['stats']['threads'],
			'{updated}' => homeE(homeDate(time())),
		);
	}

	// data: one pass over every visible board

	function homeVisibleBoards($cfg) {
		$exclude = homeSlugList($cfg['exclude']);
		$out = array();
		$all = function_exists('allBoards') ? allBoards() : array();
		foreach ($all as $b) {
			$slug = isset($b['slug']) ? $b['slug'] : '';
			if ($slug === '' || in_array(strtolower($slug), $exclude, true) || boardHiddenFor($slug)) {
				continue;
			}
			$out[] = $b;
		}
		return $out;
	}

	function homeGather($cfg) {
		$boards = homeVisibleBoards($cfg);
		$titles = array();
		foreach ($boards as $b) {
			$titles[$b['slug']] = (isset($b['title']) && trim($b['title']) !== '') ? $b['title'] : $b['slug'];
		}

		$had = array_key_exists('schan_forced_board', $GLOBALS);
		$previous = $had ? $GLOBALS['schan_forced_board'] : null;

		$posts = array();
		$ips = array();
		$stats = array('posts' => 0, 'threads' => 0, 'posters' => 0, 'bytes' => 0, 'day' => 0, 'last' => 0);
		$now = time();

		foreach ($boards as $b) {
			$GLOBALS['schan_forced_board'] = $b['slug'];
			foreach (allThreads() as $thread) {
				foreach (postsInThreadByID($thread['id']) as $p) {
					if (function_exists('postEditsApply')) {
						$p = postEditsApply($p);
					}
					$pending = isset($p['moderated']) && intval($p['moderated']) == 0;
					if (!empty($cfg['hide_pending']) && $pending) {
						continue;
					}
					$media_pending = function_exists('postMediaPending') && postMediaPending($p);
					$message = isset($p['message']) ? $p['message'] : '';
					if (function_exists('postLinksPending') && function_exists('maskPendingLinks') && postLinksPending($p)) {
						$message = maskPendingLinks($message);
					}

					$ts = intval($p['timestamp']);
					$is_op = (intval($p['parent']) == 0);
					$spoiler = !empty($p['spoiler']) || (function_exists('spoilerIsPost') && spoilerIsPost($p));
					$has_thumb = !$media_pending && !empty($p['thumb']) && !empty($p['thumb_width']) && !empty($p['thumb_height']);
					$text = homePlain(isset($p['subject']) ? $p['subject'] : '');
					if ($text === '') {
						$text = homePlain(homeSub($message, 600));
					}

					$stats['posts']++;
					if ($is_op) {
						$stats['threads']++;
					}
					if (isset($p['ip']) && $p['ip'] !== '') {
						$ips[$p['ip']] = true;
					}
					if (!$media_pending && isset($p['file_size']) && intval($p['file_size']) > 0) {
						$stats['bytes'] += intval($p['file_size']);
					}
					if ($now - $ts <= 86400) {
						$stats['day']++;
					}
					if ($ts > $stats['last']) {
						$stats['last'] = $ts;
					}

					$posts[] = array(
						'board' => $b['slug'],
						'id' => intval($p['id']),
						'thread' => $is_op ? intval($p['id']) : intval($p['parent']),
						'op' => $is_op,
						'time' => $ts,
						'text' => $text,
						'thumb' => $has_thumb ? $p['thumb'] : '',
						'tw' => $has_thumb ? intval($p['thumb_width']) : 0,
						'th' => $has_thumb ? intval($p['thumb_height']) : 0,
						'spoiler' => $spoiler,
					);
				}
			}
		}

		if ($had) {
			$GLOBALS['schan_forced_board'] = $previous;
		} else {
			unset($GLOBALS['schan_forced_board']);
		}

		$stats['posters'] = count($ips);
		usort($posts, function ($a, $b) {
			if ($a['time'] != $b['time']) {
				return $b['time'] - $a['time'];
			}
			return $b['id'] - $a['id'];
		});

		return array('boards' => $boards, 'titles' => $titles, 'posts' => $posts, 'stats' => $stats);
	}

	function homePostURL($p) {
		return homeE(installRootURL() . '/' . rawurlencode($p['board']) . '/res/' . intval($p['thread']) . '.html#' . intval($p['id']));
	}

	// rendering

	function homeBox($markup, $title, $body, $extra_class) {
		$cls = 'homebox' . ($extra_class !== '' ? ' ' . $extra_class : '');
		$head = $title !== '' ? $title : '';
		if ($markup === 'theme') {
			// the same markup the boards use, so every theme colors it itself: the title is a post-form label cell
			// (form table td.postblock) and the body is a reply post (div.post.reply)
			return '<div class="' . $cls . ' hometheme">'
				. ($head !== '' ? '<form class="homebar" action="#" onsubmit="return false;"><table><tbody><tr><td class="postblock">' . $head . '</td></tr></tbody></table></form>' : '')
				. '<div class="post reply">' . $body . '</div></div>';
		}
		if ($markup === 'plain') {
			return '<div class="' . $cls . '">'
				. ($head !== '' ? '<div class="postblock">' . $head . '</div>' : '')
				. '<div class="reply">' . $body . '</div></div>';
		}
		return '<table class="' . $cls . '"><tbody>'
			. ($head !== '' ? '<tr><td class="postblock">' . $head . '</td></tr>' : '')
			. '<tr><td class="reply">' . $body . '</td></tr></tbody></table>';
	}

	function homeRenderBoardsBlock($b, $cfg, $data) {
		$root = installRootURL();
		$board_url = function ($slug) use ($root) {
			return homeE($root . '/' . rawurlencode($slug) . '/');
		};

		if ($b['mode'] === 'custom' && trim($b['list']) !== '') {
			$map = array();
			foreach ($data['boards'] as $row) {
				$map[strtolower($row['slug'])] = $row;
			}
			$pages = function_exists('pagesLoad') ? pagesLoad() : array();
			$groups = array(array('head' => '', 'items' => array()));
			$g = 0;
			foreach (preg_split('/\r?\n/', $b['list']) as $line) {
				$line = trim($line);
				if ($line === '') {
					continue;
				}
				if ($line[0] === '#') {
					$parts = array_map('trim', explode('|', ltrim($line, "# \t"), 2));
					$head = homeE($parts[0]);
					$url = isset($parts[1]) ? homeURL($parts[1]) : '';
					if ($url !== '') {
						$head = '<a href="' . homeE($url) . '">' . $head . '</a>';
					}
					if ($g === 0 && empty($groups[0]['items']) && $groups[0]['head'] === '') {
						$groups[0]['head'] = '<strong>' . $head . '</strong>';
					} else {
						$groups[] = array('head' => '<strong>' . $head . '</strong>', 'items' => array());
						$g++;
					}
					continue;
				}
				$item = '';
				if (strpos($line, '|') !== false) {
					$parts = array_map('trim', explode('|', $line, 2));
					$url = homeURL($parts[1]);
					$item = $url !== '' ? '<a href="' . homeE($url) . '">' . homeE($parts[0]) . '</a>' : homeE($parts[0]);
				} else {
					$name = $line;
					$kind = 'board';
					if (stripos($name, 'page:') === 0) {
						$kind = 'page';
						$name = trim(substr($name, 5));
					} else if (stripos($name, 'board:') === 0) {
						$name = trim(substr($name, 6));
					}
					$name = trim($name, '/ ');
					$key = strtolower($name);
					if ($kind === 'board' && isset($map[$key])) {
						$row = $map[$key];
						$label = trim($row['title']) !== '' ? $row['title'] : $row['slug'];
						$item = '<a href="' . $board_url($row['slug']) . '">' . homeE($label) . '</a>';
					} else if ($kind === 'page' && isset($pages[$key])) {
						$item = '<a href="' . homeE($root . '/' . $key . '.html') . '">' . homeE($pages[$key]['title']) . '</a>';
					} else {
						$item = homeE($line);
					}
				}
				$groups[$g]['items'][] = '<div class="homeline">' . $item . '</div>';
			}
			$out = '<div class="homegroups">';
			foreach ($groups as $grp) {
				if ($grp['head'] === '' && empty($grp['items'])) {
					continue;
				}
				$out .= '<div class="homegroup">' . ($grp['head'] !== '' ? '<div class="homeline">' . $grp['head'] . '</div>' : '') . implode('', $grp['items']) . '</div>';
			}
			return $out . '</div>';
		}

		$items = array();
		foreach ($data['boards'] as $row) {
			$title = $data['titles'][$row['slug']];
			if ($b['label'] === 'slug') {
				$label = '/' . $row['slug'] . '/';
			} else if ($b['label'] === 'both') {
				$label = '/' . $row['slug'] . '/ - ' . $title;
			} else {
				$label = $title;
			}
			$items[] = '<div class="homeline"><a href="' . $board_url($row['slug']) . '">' . homeE($label) . '</a></div>';
		}
		if (!empty($b['pages']) && function_exists('pagesLoad')) {
			foreach (pagesLoad() as $slug => $page) {
				$items[] = '<div class="homeline"><a href="' . homeE($root . '/' . $slug . '.html') . '">' . homeE($page['title']) . '</a></div>';
			}
		}
		if (empty($items)) {
			return '<div class="homeempty"><i>' . __('No boards yet.') . '</i></div>';
		}
		return '<div class="homelist" style="-webkit-column-count:' . intval($b['columns']) . ';column-count:' . intval($b['columns']) . ';">' . implode('', $items) . '</div>';
	}

	function homeRenderRecentImages($b, $data) {
		$only = homeSlugList($b['only']);
		$root = installRootURL();
		$extra = homeImgExtra($b);
		$cols = max(1, min(6, intval($b['columns'])));
		$out = '';
		$n = 0;
		foreach ($data['posts'] as $p) {
			if ($p['thumb'] === '' || (!empty($b['spoilers']) && $p['spoiler'])) {
				continue;
			}
			if (!empty($only) && !in_array(strtolower($p['board']), $only, true)) {
				continue;
			}
			$src = homeE($root . '/' . rawurlencode($p['board']) . '/thumb/' . rawurlencode($p['thumb']));
			$style = (intval($b['width']) > 0 ? 'width:' . intval($b['width']) . 'px;max-width:100%;height:auto;' : '') . $extra;
			$style = $style !== '' ? ' style="' . $style . '"' : '';
			$out .= '<div class="homeimg"><a href="' . homePostURL($p) . '"><img src="' . $src . '" alt="" class="thumb" width="' . $p['tw'] . '" height="' . $p['th'] . '"' . $style . '></a></div>';
			if (++$n >= intval($b['count'])) {
				break;
			}
		}
		if ($out === '') {
			return '<div class="homeempty"><i>' . __('No images yet.') . '</i></div>';
		}
		if ($cols > 1) {
			return '<div class="homeimgs" style="display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:' . max(0, intval($b['img_gap'])) . 'px;">' . $out . '</div>';
		}
		return $out;
	}

	function homeRenderRecentPosts($b, $data) {
		$only = homeSlugList($b['only']);
		$len = max(10, intval($b['length']));
		$out = '';
		$n = 0;
		foreach ($data['posts'] as $p) {
			if (!empty($b['threads']) && !$p['op']) {
				continue;
			}
			if (!empty($only) && !in_array(strtolower($p['board']), $only, true)) {
				continue;
			}
			$text = $p['text'];
			if ($text === '') {
				$text = '>>' . $p['id'];
			}
			if (homeLen($text) > $len) {
				$text = homeSub($text, $len) . '...';
			}
			$label = '';
			if ($b['label'] === 'title') {
				$label = '<strong>' . homeE($data['titles'][$p['board']]) . '</strong>: ';
			} else if ($b['label'] === 'slug') {
				$label = '<strong>/' . homeE($p['board']) . '/</strong>: ';
			}
			$out .= '<div class="homeline">' . $label . '<a href="' . homePostURL($p) . '"><em>' . homeE($text) . '</em></a></div>';
			if (++$n >= intval($b['count'])) {
				break;
			}
		}
		return $out !== '' ? $out : '<div class="homeempty"><i>' . __('No posts yet.') . '</i></div>';
	}

	function homeRenderStats($b, $data) {
		$s = $data['stats'];
		$rows = array();
		if (!empty($b['posts'])) {
			$rows[] = __('Total posts') . ': ' . intval($s['posts']);
		}
		if (!empty($b['threads'])) {
			$rows[] = __('Total threads') . ': ' . intval($s['threads']);
		}
		if (!empty($b['posters'])) {
			$rows[] = __('Unique posters') . ': ' . intval($s['posters']);
		}
		if (!empty($b['content'])) {
			$rows[] = __('Active content') . ': ' . homeE(homeSize($s['bytes']));
		}
		if (!empty($b['day'])) {
			$rows[] = __('Posts in the last 24 hours') . ': ' . intval($s['day']);
		}
		if (!empty($b['boards'])) {
			$rows[] = __('Boards') . ': ' . count($data['boards']);
		}
		if (!empty($b['last']) && $s['last'] > 0) {
			$rows[] = __('Last post') . ': ' . homeE(homeDate($s['last']));
		}
		$out = '';
		foreach ($rows as $r) {
			$out .= '<div class="homeline">' . $r . '</div>';
		}
		return $out;
	}

	// style helpers

	function homeColor($v) {
		$v = (string)$v;
		return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : '';
	}

	function homeRadiusCSS($shape, $radius) {
		switch ($shape) {
			case 'square':
				return '0';
			case 'rounded':
				return max(0, intval($radius)) . 'px';
			case 'pill':
				return '999px';
			case 'ellipse':
				return '50%';
		}
		return '';
	}

	function homeFontStack($cfg) {
		switch ($cfg['font']) {
			case 'sans':
				return 'Arial,Helvetica,sans-serif';
			case 'serif':
				return 'Georgia,"Times New Roman",serif';
			case 'mono':
				return '"Courier New",Consolas,monospace';
			case 'custom':
				return trim(preg_replace('/[^A-Za-z0-9 ,.\'-]/', '', (string)$cfg['font_custom']));
		}
		return '';
	}

	// a background image address that is safe to put inside url("...") in a style element
	function homeBgImageURL($u) {
		$u = homeURL($u);
		if ($u === '' || preg_match('/["\'()\\\\\s<>]/', $u)) {
			return '';
		}
		return $u;
	}

	// inline style for an image: shape, corners, border
	function homeImgExtra($b) {
		$s = '';
		if ($b['img_shape'] === 'rounded') {
			$s .= 'border-radius:' . max(0, intval($b['img_radius'])) . 'px;';
		} else if ($b['img_shape'] === 'circle') {
			$s .= 'border-radius:50%;aspect-ratio:1/1;object-fit:cover;';
		}
		if (intval($b['img_border']) > 0) {
			$c = homeColor($b['img_border_color']);
			$s .= 'border:' . intval($b['img_border']) . 'px solid ' . ($c !== '' ? $c : 'currentColor') . ';box-sizing:border-box;';
		}
		return $s;
	}

	function homeJoinSel($list, $suffix) {
		$o = array();
		foreach ($list as $s) {
			$o[] = $s . $suffix;
		}
		return implode(',', $o);
	}

	/*
	 * css for the look of one wrapper element ($sel). $p holds only what is set:
	 * bw (border width, -1 unset), bs (style, '' unset), bc (colour), radius ('' unset), shadow (-1 unset),
	 * opacity (-1 unset), pad (-1 unset), bg, text, link, tbg, ttext, tsize (-1 unset), talign.
	 * $box: the block is drawn as a box (title bar + body) rather than a plain block
	 */
	function homeStyleCSS($sel, $p, $box) {
		$out = '';
		$styles = array('solid', 'dashed', 'dotted', 'double', 'none');
		$bw = intval($p['bw']);
		$bs = in_array($p['bs'], $styles, true) ? $p['bs'] : '';
		$bc = $p['bc'];
		if (!$box && $bw > 0 && $bs === '') {
			$bs = 'solid';
		}
		$pad = intval($p['pad']);

		// frame: the block element itself
		$w = '';
		if ($bw >= 0) {
			$w .= 'border-width:' . $bw . 'px;';
		}
		if ($bs !== '') {
			$w .= 'border-style:' . $bs . ';';
		}
		if ($bc !== '') {
			$w .= 'border-color:' . $bc . ';';
		}
		if ($p['radius'] !== '') {
			$w .= 'border-radius:' . $p['radius'] . ';overflow:hidden;';
		}
		$sh = intval($p['shadow']);
		if ($sh === 0) {
			$w .= 'box-shadow:none;';
		} else if ($sh > 0) {
			$w .= 'box-shadow:0 ' . max(1, intval(round($sh / 4))) . 'px ' . $sh . 'px rgba(0,0,0,.4);';
		}
		$op = intval($p['opacity']);
		if ($op >= 0 && $op <= 100) {
			$w .= 'opacity:' . number_format($op / 100, 2, '.', '') . ';';
		}
		if (!$box) {
			if ($p['bg'] !== '') {
				$w .= 'background-color:' . $p['bg'] . ';';
			}
			if ($p['text'] !== '') {
				$w .= 'color:' . $p['text'] . ';';
			}
			if ($pad >= 0) {
				$w .= 'padding:' . $pad . 'px;';
			}
		}
		if ($w !== '') {
			$out .= $sel . '{box-sizing:border-box;' . $w . '}';
		}

		if ($box) {
			// the line between the title bar and the body follows the border
			if ($bw >= 0 || $bs !== '' || $bc !== '') {
				$d = '';
				if ($bw >= 0) {
					$d .= 'border-bottom-width:' . $bw . 'px !important;';
				}
				if ($bs !== '') {
					$d .= 'border-bottom-style:' . $bs . ' !important;';
				}
				if ($bc !== '') {
					$d .= 'border-bottom-color:' . $bc . ' !important;';
				}
				$out .= $sel . ' td.postblock,' . $sel . ' div.homebox>div.postblock{' . $d . '}';
			}
			if ($pad >= 0) {
				$out .= $sel . ' td.postblock,' . $sel . ' td.reply,' . $sel . ' div.homebox>div.postblock,' . $sel . ' div.homebox>div.reply{padding:' . $pad . 'px ' . ($pad * 2) . 'px;}';
			}
			// the line under the title bar, when it has its own thickness
			$tline = isset($p['tline']) ? intval($p['tline']) : -1;
			if ($tline >= 0) {
				$out .= $sel . ' td.postblock,' . $sel . ' div.homebox>div.postblock{border-bottom-width:' . $tline . 'px !important;border-bottom-style:' . ($bs !== '' && $bs !== 'none' ? $bs : 'solid') . ' !important;}';
			}
			$d = '';
			if ($p['bg'] !== '') {
				$d .= 'background:' . $p['bg'] . ' !important;';
			}
			if ($p['text'] !== '') {
				$d .= 'color:' . $p['text'] . ' !important;';
			}
			if ($d !== '') {
				$out .= $sel . ' td.reply,' . $sel . ' div.homebox>div.reply{' . $d . '}';
			}
		}

		if ($p['link'] !== '') {
			$out .= $sel . ' a{color:' . $p['link'] . ' !important;}';
		}

		// title: the bar of a box, or the plain line above a block without one
		$tsel = array($sel . ' div.hometitle');
		if ($box) {
			$tsel[] = $sel . ' td.postblock';
			$tsel[] = $sel . ' div.homebox>div.postblock';
		}
		$d = '';
		if ($p['tbg'] !== '') {
			$d .= 'background:' . $p['tbg'] . ' !important;';
		}
		if ($p['ttext'] !== '') {
			$d .= 'color:' . $p['ttext'] . ' !important;';
		}
		if (intval($p['tsize']) >= 0) {
			$d .= 'font-size:' . max(50, intval($p['tsize'])) . '%;';
		}
		if (in_array($p['talign'], array('left', 'center', 'right'), true)) {
			$d .= 'text-align:' . $p['talign'] . ';';
		}
		// title bar thickness: space above and below the title text
		$tpad = isset($p['tpad']) ? intval($p['tpad']) : -1;
		if ($tpad >= 0) {
			$d .= 'padding-top:' . $tpad . 'px;padding-bottom:' . $tpad . 'px;';
		}
		if ($d !== '') {
			$out .= implode(',', $tsel) . '{' . $d . '}';
		}
		if ($p['ttext'] !== '') {
			$out .= homeJoinSel($tsel, ' a') . '{color:' . $p['ttext'] . ' !important;}';
		}
		return $out;
	}

	// css for one block: only what the block overrides, plus its size and place in the layout
	function homeBlockCSS($b, $cfg) {
		$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$b['id']);
		$sel = '.homeblock.hb-' . $id;
		$box = !empty($b['box']);

		$p = array(
			'bw' => intval($b['border']),
			'bs' => $b['border_style'] !== 'default' ? $b['border_style'] : '',
			'bc' => homeColor($b['border_color']),
			'radius' => '',
			'shadow' => intval($b['shadow']),
			'opacity' => intval($b['opacity']),
			'pad' => intval($b['pad']),
			'bg' => homeColor($b['bg_color']),
			'text' => homeColor($b['text_color']),
			'link' => homeColor($b['link_color']),
			'tbg' => homeColor($b['title_bg_color']),
			'ttext' => homeColor($b['title_text_color']),
			'tsize' => intval($b['title_size']),
			'talign' => $b['title_align'] !== 'default' ? $b['title_align'] : '',
			'tpad' => intval($b['title_pad']),
			'tline' => intval($b['title_line']),
		);
		if ($b['shape'] !== 'default') {
			$r = intval($b['radius']) >= 0 ? intval($b['radius']) : intval($cfg['box_radius']);
			$p['radius'] = homeRadiusCSS($b['shape'], $r);
		} else if (intval($b['radius']) >= 0) {
			$p['radius'] = homeRadiusCSS('rounded', intval($b['radius']));
		}
		$css = homeStyleCSS($sel, $p, $box);

		$w = '';
		$bwid = intval($b['block_width']);
		if ($bwid >= 10 && $bwid < 100) {
			$w .= 'width:' . $bwid . '%;';
			if ($b['block_align'] === 'left') {
				$w .= 'margin-right:auto;';
			} else if ($b['block_align'] === 'right') {
				$w .= 'margin-left:auto;';
			} else {
				$w .= 'margin-left:auto;margin-right:auto;';
			}
		}
		if (intval($b['space_before']) > 0) {
			$w .= 'margin-top:' . intval($b['space_before']) . 'px;';
		}
		if (intval($b['space_after']) > 0) {
			$w .= 'margin-bottom:' . intval($b['space_after']) . 'px;';
		}
		if (intval($b['height']) > 0) {
			$w .= 'max-height:' . intval($b['height']) . 'px;overflow:auto;';
		}
		$fs = intval($b['font_size']);
		if ($fs >= 50 && $fs !== 100) {
			$w .= 'font-size:' . $fs . '%;';
		}
		$sec = homeSectionFind($cfg, $b['zone']);
		if ($sec !== null) {
			$span = max(1, min(intval($sec['cols']), intval($b['span'])));
			if ($span > 1) {
				$w .= 'grid-column:span ' . $span . ';';
			}
		} else if ($cfg['layout'] === 'grid') {
			$span = max(1, min(intval($cfg['grid_cols']), intval($b['span'])));
			if ($span > 1) {
				$w .= 'grid-column:span ' . $span . ';';
			}
		}
		if ($w !== '') {
			$css .= $sel . '{' . $w . '}';
		}
		// lists made of groups side by side follow the text alignment too
		$al = homeResolveAlign($b, $cfg);
		if ($al === 'center') {
			$css .= $sel . ' .homegroups{justify-content:center;}';
		} else if ($al === 'right') {
			$css .= $sel . ' .homegroups{justify-content:flex-end;}';
		}
		if (intval($b['line_gap']) >= 0) {
			$css .= $sel . ' .homeline{padding:' . intval($b['line_gap']) . 'px 0;}';
		}
		return $css;
	}

	// css for the whole page: layout, page colours, text, and the default look of the boxes
	function homePageCSS($cfg) {
		$gap = intval($cfg['gap']);
		$my = intval($cfg['margin_y']);
		if ($cfg['page_align'] === 'left') {
			$margin = $my . 'px auto ' . $my . 'px 0';
		} else if ($cfg['page_align'] === 'right') {
			$margin = $my . 'px 0 ' . $my . 'px auto';
		} else {
			$margin = $my . 'px auto';
		}
		$left = intval($cfg['left_width']);
		$cols = max(2, intval($cfg['grid_cols']));
		$mb = max(300, intval($cfg['mobile_break']));

		$css = '.homewrap{max-width:' . intval($cfg['width']) . 'px;margin:' . $margin . ';padding:0 8px;box-sizing:border-box;display:flex;flex-direction:column;gap:' . $gap . 'px;}'
			. '.homecols{display:flex;gap:' . $gap . 'px;align-items:flex-start;}'
			. '.homecol{display:flex;flex-direction:column;gap:' . $gap . 'px;min-width:0;}'
			. '.homecol.left{flex:0 0 ' . $left . '%;max-width:' . $left . '%;}'
			. '.homecol.right,.homecol.only{flex:1 1 0;}'
			. '.homegrid{display:grid;grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));gap:' . $gap . 'px;align-items:start;}'
			. '.homeblock{min-width:0;}'
			. '.homeboxed{box-sizing:border-box;}'
			. '.homebox{width:100%;border-collapse:collapse;box-sizing:border-box;}'
			. '.homebox td{padding:4px 8px;}'
			. '.homebox td.postblock,.homebox td.reply,div.homebox>div.postblock,div.homebox>div.reply{border:0 !important;}'
			. '.homebox td.reply{display:table-cell;width:auto;}'
			. '.homebox form.homebar{margin:0;padding:0;}'
			. '.homebox form.homebar table{width:100%;border-collapse:collapse;margin:0;}'
			. '.homebox form.homebar td.postblock{width:100%;box-sizing:border-box;white-space:normal;}'
			. 'div.homebox>div.post.reply{display:flow-root;float:none;clear:none;max-width:none;overflow:visible;}'
			. 'div.homebox>div.post.reply::after{content:"";display:block;clear:both;}'
			. '.homebox .homeimg img,.homebox .homeimgs img{float:none;display:inline-block;vertical-align:top;}'
			. 'div.homebox>div.postblock,div.homebox>div.reply{display:block;width:auto;margin:0;padding:4px 8px;box-sizing:border-box;}'
			. '.hometitle{font-weight:bold;padding:2px 4px;}'
			. '.homeimg{text-align:center;padding:4px 0;}'
			. '.homeimg img{max-width:100%;height:auto;}'
			. '.homeline{padding:2px 0;overflow-wrap:anywhere;}'
			. '.homelist>.homeline{break-inside:avoid;}'
			. '.homegroups{display:flex;flex-wrap:wrap;gap:6px 28px;}'
			. '.homegroup{min-width:0;}'
			. '.homeempty{text-align:center;}'
			. '.homesection{min-width:0;box-sizing:border-box;}'
			. '.homesectgrid{display:grid;align-items:start;}';

		// page colours, background, text
		$body = '';
		if (homeColor($cfg['page_bg']) !== '') {
			$body .= 'background-color:' . homeColor($cfg['page_bg']) . ' !important;';
		}
		$bgi = homeBgImageURL($cfg['page_bg_image']);
		if ($bgi !== '') {
			$repeat = in_array($cfg['page_bg_repeat'], array('repeat', 'no-repeat', 'repeat-x', 'repeat-y'), true) ? $cfg['page_bg_repeat'] : 'repeat';
			$size = in_array($cfg['page_bg_size'], array('auto', 'cover', 'contain'), true) ? $cfg['page_bg_size'] : 'auto';
			$body .= 'background-image:url("' . $bgi . '") !important;background-repeat:' . $repeat . ' !important;background-size:' . $size . ' !important;';
			if (!empty($cfg['page_bg_fixed'])) {
				$body .= 'background-attachment:fixed !important;';
			}
		}
		if ($body !== '') {
			$css .= 'body{' . $body . '}';
		}
		$wrap = '';
		if (homeColor($cfg['page_text']) !== '') {
			$wrap .= 'color:' . homeColor($cfg['page_text']) . ';';
		}
		$font = homeFontStack($cfg);
		if ($font !== '') {
			$wrap .= 'font-family:' . $font . ';';
		}
		if (intval($cfg['font_size']) >= 50 && intval($cfg['font_size']) !== 100) {
			$wrap .= 'font-size:' . intval($cfg['font_size']) . '%;';
		}
		if ($wrap !== '') {
			$css .= '.homewrap{' . $wrap . '}';
		}
		if ($font !== '' || (intval($cfg['font_size']) >= 50 && intval($cfg['font_size']) !== 100)) {
			$css .= '.homewrap td{font-family:inherit;font-size:inherit;}';
		}
		if (homeColor($cfg['page_link']) !== '') {
			$css .= '.homewrap a{color:' . homeColor($cfg['page_link']) . ';}';
		}

		// the default look of every box
		$shape = $cfg['box_shape'];
		$bo = intval($cfg['box_opacity']);
		$p = array(
			'bw' => intval($cfg['box_border']),
			'bs' => $cfg['box_border_style'],
			'bc' => homeColor($cfg['box_border_color']),
			'radius' => $shape !== 'square' ? homeRadiusCSS($shape, $cfg['box_radius']) : '',
			'shadow' => intval($cfg['box_shadow']) > 0 ? intval($cfg['box_shadow']) : -1,
			'opacity' => ($bo > 0 && $bo < 100) ? $bo : -1,
			'pad' => intval($cfg['box_pad']),
			'bg' => homeColor($cfg['box_bg']),
			'text' => homeColor($cfg['box_text']),
			'link' => homeColor($cfg['box_link']),
			'tbg' => homeColor($cfg['box_title_bg']),
			'ttext' => homeColor($cfg['box_title_text']),
			'tsize' => intval($cfg['box_title_size']) !== 100 ? intval($cfg['box_title_size']) : -1,
			'talign' => $cfg['box_title_align'] !== 'left' ? $cfg['box_title_align'] : '',
			'tpad' => intval($cfg['box_title_pad']),
			'tline' => intval($cfg['box_title_line']),
		);
		$css .= homeStyleCSS('.homeboxed', $p, true);

		$css .= '@media screen and (max-width:' . $mb . 'px){'
			. '.homecols{display:block;}.homecol.left{max-width:none;}.homecol{margin-bottom:' . $gap . 'px;}'
			. '.homegrid{grid-template-columns:minmax(0,1fr);}.homegrid>.homeblock{grid-column:auto !important;}'
			. '.homesectgrid{grid-template-columns:minmax(0,1fr) !important;}.homesectgrid>.homeblock{grid-column:auto !important;}'
			. '.homehide-m{display:none !important;}}';

		if (!empty($cfg['show_boardbar'])) {
			$css .= '.homewrap{padding-top:28px;}';
		}
		return $css;
	}

	// the text alignment a block really gets: its own choice, else its section's, else the page's box setting.
	// logo, banner, heading and divider blocks keep their own centered look unless set explicitly
	function homeResolveAlign($b, $cfg) {
		$all = array('left', 'center', 'right', 'justify');
		$a = isset($b['align']) ? $b['align'] : 'default';
		if (in_array($a, $all, true)) {
			return $a;
		}
		$types = homeBlockTypes();
		$natural = isset($types[$b['type']]) ? $types[$b['type']]['align'] : 'left';
		if (in_array($b['type'], array('image', 'banner', 'heading', 'divider'), true)) {
			return $natural;
		}
		$sec = homeSectionFind($cfg, $b['zone']);
		if ($sec !== null && in_array($sec['text_align'], $all, true)) {
			return $sec['text_align'];
		}
		return in_array($cfg['box_text_align'], $all, true) ? $cfg['box_text_align'] : $natural;
	}

	// css of one section: its grid, width, background and padding
	function homeSectionCSS($sec, $cfg) {
		$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$sec['id']);
		$sel = '.homesection.hs-' . $id;
		$gap = intval($sec['gap']) >= 0 ? intval($sec['gap']) : intval($cfg['gap']);
		$w = '';
		$wid = intval($sec['width']);
		if ($wid >= 10 && $wid < 100) {
			$w .= 'width:' . $wid . '%;';
			if ($sec['position'] === 'left') {
				$w .= 'margin-right:auto;';
			} else if ($sec['position'] === 'right') {
				$w .= 'margin-left:auto;';
			} else {
				$w .= 'margin-left:auto;margin-right:auto;';
			}
		}
		if (homeColor($sec['bg']) !== '') {
			$w .= 'background-color:' . homeColor($sec['bg']) . ';';
		}
		if (intval($sec['pad']) > 0) {
			$w .= 'padding:' . intval($sec['pad']) . 'px;';
		}
		$css = $w !== '' ? $sel . '{' . $w . '}' : '';
		$css .= $sel . ' .homesectgrid{grid-template-columns:repeat(' . max(1, min(6, intval($sec['cols']))) . ',minmax(0,1fr));gap:' . $gap . 'px;}';
		if (!empty($sec['show_name'])) {
			$css .= $sel . '>.hometitle{margin-bottom:' . $gap . 'px;}';
		}
		return $css;
	}

	function homeRenderSection($sec, $blocks_html, $tok) {
		$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$sec['id']);
		$cls = 'homesection hs-' . $id . (!empty($sec['hide_mobile']) ? ' homehide-m' : '');
		$head = '';
		if (!empty($sec['show_name']) && trim((string)$sec['name']) !== '') {
			$al = in_array($sec['name_align'], array('left', 'center', 'right'), true) ? $sec['name_align'] : 'left';
			$head = '<div class="hometitle" style="text-align:' . $al . ';">' . strtr(homeE($sec['name']), $tok) . '</div>';
		}
		return '<div class="' . $cls . '">' . $head . '<div class="homesectgrid">' . $blocks_html . '</div></div>';
	}

	function homeRenderBlock($b, $cfg, $data, $tok) {
		$type = $b['type'];
		$inner = '';
		$align = homeResolveAlign($b, $cfg);
		switch ($type) {
			case 'image':
				$src = homeURL($b['src']);
				if ($src === '') {
					return '';
				}
				$style = (intval($b['width']) > 0 ? 'width:' . intval($b['width']) . 'px;' : '') . 'max-width:100%;height:auto;' . homeImgExtra($b);
				$inner = '<img src="' . homeE($src) . '" alt="' . homeE($b['alt']) . '" style="' . $style . '">';
				$link = homeURL($b['link']);
				if ($link !== '') {
					$inner = '<a href="' . homeE($link) . '">' . $inner . '</a>';
				}
				break;
			case 'banner':
				$inner = function_exists('bannerHTML') ? bannerHTML() : '';
				if ($inner === '') {
					return '';
				}
				break;
			case 'heading':
				$size = max(50, intval($b['size']));
				$hs = 'font-size:' . $size . '%;margin:.2em 0;' . (!empty($b['bold']) ? 'font-weight:bold;' : 'font-weight:normal;');
				if (!empty($b['italic'])) {
					$hs .= 'font-style:italic;';
				}
				if (intval($b['spacing']) > 0) {
					$hs .= 'letter-spacing:' . intval($b['spacing']) . 'px;';
				}
				$inner = '<h1 class="homeheading" style="' . $hs . '">' . strtr(homeE($b['text']), $tok) . '</h1>';
				if (trim($b['sub']) !== '') {
					$inner .= '<div class="homesub">' . strtr(homeE($b['sub']), $tok) . '</div>';
				}
				break;
			case 'divider':
				$space = max(0, intval($b['space']));
				if ($b['mode'] === 'space') {
					$inner = '<div class="homespacer" style="height:' . $space . 'px;"></div>';
				} else {
					$t = max(1, intval($b['thick']));
					$ls = in_array($b['line_style'], array('solid', 'dashed', 'dotted', 'double'), true) ? $b['line_style'] : 'solid';
					$lc = homeColor($b['line_color']);
					$len = max(5, min(100, intval($b['length'])));
					if ($align === 'left') {
						$m = $space . 'px auto ' . $space . 'px 0';
					} else if ($align === 'right') {
						$m = $space . 'px 0 ' . $space . 'px auto';
					} else {
						$m = $space . 'px auto';
					}
					$inner = '<hr class="homehr" style="border:0;border-top:' . $t . 'px ' . $ls . ' ' . ($lc !== '' ? $lc : 'currentColor') . ';background:none;box-shadow:none;height:0;width:' . $len . '%;margin:' . $m . ';'
						. (!empty($b['rounded']) ? 'border-radius:' . $t . 'px;' : '') . '">';
				}
				break;
			case 'boards':
				$inner = homeRenderBoardsBlock($b, $cfg, $data);
				break;
			case 'recent_images':
				$inner = homeRenderRecentImages($b, $data);
				break;
			case 'recent_posts':
				$inner = homeRenderRecentPosts($b, $data);
				break;
			case 'stats':
				$inner = homeRenderStats($b, $data);
				break;
			case 'html':
				// administrator-written HTML, like a static page
				$inner = strtr((string)$b['html'], $tok);
				if (trim($inner) === '') {
					return '';
				}
				break;
			default:
				return '';
		}

		$id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$b['id']);
		$box = !empty($b['box']);
		$cls = 'homeblock homeblock-' . $type . ' hb-' . $id;
		if ($box) {
			$cls .= ' homeboxed';
		}
		if (!empty($b['hide_mobile'])) {
			$cls .= ' homehide-m';
		}
		$extra = trim(preg_replace('/[^A-Za-z0-9_ -]/', '', (string)$b['class']));
		if ($extra !== '') {
			$cls .= ' ' . $extra;
		}
		$astyle = ' style="text-align:' . $align . ';"';

		$title = strtr(homeE($b['title']), $tok);
		$show_title = !empty($cfg['titles']) && !empty($b['show_title']) && trim($b['title']) !== '';

		if ($box) {
			return '<div class="' . $cls . '">' . homeBox($cfg['box_markup'], $show_title ? $title : '', '<div' . $astyle . '>' . $inner . '</div>', '') . '</div>';
		}
		return '<div class="' . $cls . '"' . $astyle . '>' . ($show_title ? '<div class="hometitle">' . $title . '</div>' : '') . $inner . '</div>';
	}

	function homeBuildHTML($cfg) {
		$root = installRootURL();
		$data = homeGather($cfg);
		$tok = homeTokens($cfg, $data);

		$zones = array('top' => '', 'left' => '', 'right' => '', 'bottom' => '');
		$in_sections = array();
		$blockcss = '';
		foreach ($cfg['blocks'] as $b) {
			if (empty($b['enabled'])) {
				continue;
			}
			$html = homeRenderBlock($b, $cfg, $data, $tok);
			if ($html === '') {
				continue;
			}
			if (array_key_exists($b['zone'], $zones)) {
				$zones[$b['zone']] .= $html;
			} else {
				$sec = homeSectionFind($cfg, $b['zone']);
				if ($sec === null || empty($sec['enabled'])) {
					continue;
				}
				if (!isset($in_sections[$b['zone']])) {
					$in_sections[$b['zone']] = '';
				}
				$in_sections[$b['zone']] .= $html;
			}
			$blockcss .= homeBlockCSS($b, $cfg);
		}

		// sections, by where they go on the page
		$rows = array('before_columns' => '', 'after_columns' => '', 'end' => '');
		foreach ($cfg['sections'] as $sec) {
			if (empty($sec['enabled']) || empty($in_sections[$sec['id']])) {
				continue;
			}
			$rows[$sec['place']] .= homeRenderSection($sec, $in_sections[$sec['id']], $tok);
			$blockcss .= homeSectionCSS($sec, $cfg);
		}

		$mid = $zones['left'] . $zones['right'];
		$cols = '';
		if ($mid !== '') {
			if ($cfg['layout'] === 'grid') {
				$cols = '<div class="homegrid">' . $mid . '</div>';
			} else if ($cfg['layout'] === 'stack' || $zones['left'] === '' || $zones['right'] === '') {
				$cols = '<div class="homecols"><div class="homecol only">' . $mid . '</div></div>';
			} else {
				$cols = '<div class="homecols"><div class="homecol left">' . $zones['left'] . '</div><div class="homecol right">' . $zones['right'] . '</div></div>';
			}
		}

		$content = '<!-- schan-home -->'
			. '<style>' . homePageCSS($cfg) . $blockcss . '</style>'
			. '<div class="homewrap">' . $zones['top'] . $rows['before_columns'] . $cols . $rows['after_columns'] . $zones['bottom'] . $rows['end'] . '</div>';

		$title = trim($cfg['title']) !== '' ? strtr($cfg['title'], array('{site}' => homeSiteName($cfg))) : homeSiteName($cfg);

		// same page builder as the boards and static pages: head and styles, board bar, Manage/Options links,
		// options window (style, hover preview, 5ch mode, user css), global message, footer
		if (empty($cfg['globalmessage'])) {
			$GLOBALS['schan_no_globalmessage'] = true;
		}
		$page = buildStaticPage(array(
			'title' => $title,
			'content' => $content,
			'css' => $cfg['css'],
			'header' => !empty($cfg['header']) ? 1 : 0,
			'banner' => !empty($cfg['page_banner']) ? 1 : 0,
			'boardbar' => !empty($cfg['show_boardbar']) ? 1 : 0,
		));

		unset($GLOBALS['schan_no_globalmessage']);

		if (trim($cfg['head']) !== '') {
			$page = str_ireplace('</head>', $cfg['head'] . "\n</head>", $page);
		}
		return $page;
	}

	// writing the file

	function homeWriteFile($path, $html) {
		$tmp = $path . '.tmp' . getmypid();
		if (@file_put_contents($tmp, $html, LOCK_EX) === false) {
			return false;
		}
		@chmod($tmp, 0664);
		if (!@rename($tmp, $path)) {
			@unlink($tmp);
			return false;
		}
		return true;
	}

	/*
	 * PHP output. The file written to the install folder (index.php) is a small loader that starts the board code,
	 * like recent.php does, and prints the home page built from the saved settings. Nothing about the page is stored in
	 * it, so changing settings, a theme or a stylesheet shows on the next visit without any rebuild.
	 */
	function homeLoaderVersion() {
		return 'schan-home-php v1';
	}

	function homeLoaderPHP() {
		$code = <<<'HOMELOADER'
<?php
/* @@VERSION@@ */
/*
 * Home page, drawn live. Written by Manage > Home page (file type: PHP).
 * Edit the page there, not here: this file is rewritten when the settings are saved.
 */

$install = __DIR__;

if (!file_exists($install . '/inc/instance_config.php')) {
	die('Cannot find inc/instance_config.php. Place this file at the Schan install root.');
}

require $install . '/inc/instance_config.php';
require $install . '/inc/config.php';
require $install . '/inc/defines.php';

if (!defined('SCHAN_LOCALE') || SCHAN_LOCALE == '') {
	function __($string) { return $string; }
} else {
	require $install . '/inc/gettext.php';
}

if (SCHAN_TIMEZONE != '') {
	date_default_timezone_set(SCHAN_TIMEZONE);
}

$bcrypt_salt = '$2y$12$' . str_pad(str_replace('=', '/', str_replace('+', '.', substr(base64_encode(SCHAN_TRIPSEED), 0, 22))), 22, '/');

require $install . '/inc/extensions.php';
require $install . '/inc/functions.php';
require $install . '/inc/html.php';
require $install . '/inc/database/' . SCHAN_DBMODE . '_link.php';
require $install . '/inc/database/' . SCHAN_DBMODE . '.php';
require $install . '/inc/database/database.php';
require $install . '/inc/modules.php';

// this page always needs these, whether or not they are switched on
schanExtensionLoad('emoji');
schanExtensionLoad('pending');
schanExtensionLoad('home');

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');

echo homeLiveHTML();
HOMELOADER;
		return str_replace('@@VERSION@@', homeLoaderVersion(), $code) . "\n";
	}

	function homeLiveCachePath() {
		return homeRoot() . '/static/home/live-cache.html';
	}

	function homeClearLiveCache() {
		$f = homeLiveCachePath();
		if (is_file($f)) {
			@unlink($f);
		}
	}

	// the page for a visit: a copy built less than "live_cache" seconds ago when there is one, else a fresh build
	function homeLiveHTML() {
		$cfg = homeLoad();
		$ttl = max(0, intval($cfg['live_cache']));
		$f = homeLiveCachePath();
		if ($ttl > 0 && is_file($f) && filemtime($f) > time() - $ttl) {
			$html = @file_get_contents($f);
			if ($html !== false && $html !== '') {
				return $html;
			}
		}
		$html = homeBuildHTML($cfg);
		if ($ttl > 0) {
			$dir = dirname($f);
			if (is_dir($dir) || @mkdir($dir, 0755, true)) {
				homeWriteFile($f, $html);
			}
		}
		return $html;
	}

	// copies a file that this page did not make to .bak before it is replaced
	function homeKeepForeign($path, $marker) {
		if (is_file($path) && strpos((string)@file_get_contents($path), $marker) === false) {
			$bak = $path . '.bak';
			if (is_file($bak)) {
				$bak .= '.' . time();
			}
			@copy($path, $bak);
		}
	}

	// returns 1 when the page was written, 0 when skipped, -1 when it could not be written
	function rebuildHomePage($force = false) {
		$cfg = homeLoad();
		if (empty($cfg['enabled'])) {
			return 0;
		}
		$name = homeFileName($cfg);
		$path = homeRoot() . '/' . $name;
		$php = homeIsPHP($cfg);

		// a file of the other kind that this page made would hide the new one (index.php comes before index.html),
		// so it goes. A file that someone else made is left alone
		$twin = homeRoot() . '/' . homeFileBase($cfg) . ($php ? '.html' : '.php');
		if (is_file($twin) && strpos((string)@file_get_contents($twin), $php ? '<!-- schan-home -->' : 'schan-home-php') !== false) {
			@unlink($twin);
		}

		if ($php) {
			if ($force) {
				homeClearLiveCache();
			}
			$cur = is_file($path) ? (string)@file_get_contents($path) : '';
			if (!$force && strpos($cur, homeLoaderVersion()) !== false) {
				return 0;
			}
			homeKeepForeign($path, 'schan-home-php');
			return homeWriteFile($path, homeLoaderPHP()) ? 1 : -1;
		}

		if (!$force) {
			if (empty($cfg['auto'])) {
				return 0;
			}
			if (is_file($path) && intval($cfg['interval']) > 0 && filemtime($path) > time() - intval($cfg['interval'])
				&& strpos((string)@file_get_contents($path), '<!-- schan-home -->') !== false) {
				return 0;
			}
		}

		// keep a page that this module did not make
		if (is_file($path) && strpos((string)@file_get_contents($path), '<!-- schan-home -->') === false) {
			$bak = $path . '.bak';
			if (is_file($bak)) {
				$bak .= '.' . time();
			}
			@copy($path, $bak);
		}

		return homeWriteFile($path, homeBuildHTML($cfg)) ? 1 : -1;
	}

	// saving the manage form

	function homeCleanField($def, $posted, $key, $old) {
		$has = is_array($posted) && array_key_exists($key, $posted);
		switch ($def['kind']) {
			case 'bool':
				return ($has && $posted[$key] !== '' && $posted[$key] !== '0') ? 1 : 0;
			case 'int':
			case 'range':
				if (!$has) {
					return $old;
				}
				$min = isset($def['min']) ? $def['min'] : 0;
				$max = isset($def['max']) ? $def['max'] : 100000;
				return max($min, min($max, intval($posted[$key])));
			case 'color':
				if (!$has || !is_string($posted[$key])) {
					return $old;
				}
				// empty = use the theme's colour
				return preg_match('/^#[0-9a-fA-F]{6}$/', trim($posted[$key])) ? strtolower(trim($posted[$key])) : '';
			case 'select':
				return ($has && is_string($posted[$key]) && array_key_exists($posted[$key], $def['options'])) ? $posted[$key] : $old;
			case 'textarea':
				return $has && is_string($posted[$key]) ? str_replace("\r\n", "\n", $posted[$key]) : $old;
			default:
				if (!$has || !is_string($posted[$key])) {
					return $old;
				}
				$v = trim(str_replace(array("\r", "\n"), ' ', $posted[$key]));
				return homeLen($v) > 500 ? homeSub($v, 500) : $v;
		}
	}

	// stores an uploaded image in static/home/ and returns its path, or '' (with $error set)
	function homeUpload($id, &$error) {
		$error = '';
		if (empty($_FILES['up']['name'][$id])) {
			return '';
		}
		$code = isset($_FILES['up']['error'][$id]) ? $_FILES['up']['error'][$id] : UPLOAD_ERR_NO_FILE;
		if ($code === UPLOAD_ERR_NO_FILE) {
			return '';
		}
		$tmp = isset($_FILES['up']['tmp_name'][$id]) ? $_FILES['up']['tmp_name'][$id] : '';
		if ($code !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
			$error = __('The image could not be uploaded.');
			return '';
		}
		if (filesize($tmp) > 5 * 1024 * 1024) {
			$error = __('The image is larger than 5 MB.');
			return '';
		}
		$info = @getimagesize($tmp);
		$types = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif');
		if (defined('IMAGETYPE_WEBP')) {
			$types[IMAGETYPE_WEBP] = 'webp';
		}
		if (!$info || !isset($types[$info[2]])) {
			$error = __('Only PNG, JPEG, GIF and WebP images can be uploaded.');
			return '';
		}
		$dir = homeRoot() . '/static/home';
		if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
			$error = __('Could not create static/home. The install directory must be writable.');
			return '';
		}
		$name = 'img-' . substr(md5(uniqid('', true)), 0, 12) . '.' . $types[$info[2]];
		if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
			$error = __('The image could not be saved.');
			return '';
		}
		@chmod($dir . '/' . $name, 0644);
		return 'static/home/' . $name;
	}

	function homeApplyPost($cfg, &$notes) {
		$g = (isset($_POST['g']) && is_array($_POST['g'])) ? $_POST['g'] : array();
		foreach (homeGlobalFields() as $k => $def) {
			$cfg[$k] = homeCleanField($def, $g, $k, $cfg[$k]);
		}
		$cfg['file'] = homeFileName($cfg);

		$ps = (isset($_POST['s']) && is_array($_POST['s'])) ? $_POST['s'] : array();
		foreach ($cfg['sections'] as $i => $sec) {
			if (!isset($ps[$sec['id']]) || !is_array($ps[$sec['id']])) {
				continue;
			}
			foreach (homeSectionFields() as $k => $def) {
				$cfg['sections'][$i][$k] = homeCleanField($def, $ps[$sec['id']], $k, $sec[$k]);
			}
		}

		$posted = (isset($_POST['b']) && is_array($_POST['b'])) ? $_POST['b'] : array();
		$types = homeBlockTypes();
		foreach ($cfg['blocks'] as $i => $b) {
			if (!isset($posted[$b['id']]) || !is_array($posted[$b['id']])) {
				continue;
			}
			$row = $posted[$b['id']];
			foreach (homeCommonFields($b['type']) as $k => $def) {
				$cfg['blocks'][$i][$k] = homeCleanField($def, $row, $k, $b[$k]);
			}
			foreach ($types[$b['type']]['fields'] as $k => $def) {
				$cfg['blocks'][$i][$k] = homeCleanField($def, $row, $k, $b[$k]);
			}
			if ($b['type'] === 'image') {
				$err = '';
				$path = homeUpload($b['id'], $err);
				if ($path !== '') {
					$cfg['blocks'][$i]['src'] = $path;
				}
				if ($err !== '') {
					$notes[] = $err;
				}
			}
		}
		return $cfg;
	}

	function homeMoveBlock(&$blocks, $id, $dir) {
		$idx = null;
		foreach ($blocks as $i => $b) {
			if ($b['id'] === $id) {
				$idx = $i;
			}
		}
		if ($idx === null) {
			return;
		}
		$step = ($dir === 'up') ? -1 : 1;
		$j = $idx + $step;
		while ($j >= 0 && $j < count($blocks) && $blocks[$j]['zone'] !== $blocks[$idx]['zone']) {
			$j += $step;
		}
		if ($j >= 0 && $j < count($blocks)) {
			$tmp = $blocks[$idx];
			$blocks[$idx] = $blocks[$j];
			$blocks[$j] = $tmp;
		}
	}

	// moves a section up or down among the sections that go in the same place on the page
	function homeMoveSection(&$secs, $id, $dir) {
		$idx = null;
		foreach ($secs as $i => $sec) {
			if ($sec['id'] === $id) {
				$idx = $i;
			}
		}
		if ($idx === null) {
			return;
		}
		$step = ($dir === 'up') ? -1 : 1;
		$j = $idx + $step;
		while ($j >= 0 && $j < count($secs) && $secs[$j]['place'] !== $secs[$idx]['place']) {
			$j += $step;
		}
		if ($j >= 0 && $j < count($secs)) {
			$tmp = $secs[$idx];
			$secs[$idx] = $secs[$j];
			$secs[$j] = $tmp;
		}
	}

	// manage page

	function homeFieldInput($name, $def, $value, $upload_id = '') {
		$n = homeE($name);
		switch ($def['kind']) {
			case 'bool':
				return '<input type="checkbox" name="' . $n . '" value="1"' . ($value ? ' checked' : '') . '>';
			case 'int':
				return '<input type="number" name="' . $n . '" value="' . intval($value) . '" min="' . intval(isset($def['min']) ? $def['min'] : 0) . '" max="' . intval(isset($def['max']) ? $def['max'] : 100000) . '" style="width:90px;">';
			case 'range':
				// slider and number box kept in step by the script at the end of the form; the number box is what is sent
				$min = intval(isset($def['min']) ? $def['min'] : 0);
				$max = intval(isset($def['max']) ? $def['max'] : 100);
				$v = max($min, min($max, intval($value)));
				$unit = isset($def['unit']) ? (string)$def['unit'] : '';
				return '<span class="hc-range" data-inherit="' . (!empty($def['inherit']) ? '1' : '0') . '">'
					. '<input type="range" class="hc-slider" min="' . $min . '" max="' . $max . '" step="1" value="' . $v . '" style="vertical-align:middle;width:180px;"> '
					. '<input type="number" class="hc-num" name="' . $n . '" min="' . $min . '" max="' . $max . '" value="' . $v . '" style="width:70px;">'
					. ($unit !== '' ? ' ' . homeE($unit) : '')
					. ' <small class="hc-out"></small></span>';
			case 'color':
				$v = homeColor($value);
				return '<span class="hc-color">'
					. '<input type="color" class="hc-pick" value="' . ($v !== '' ? homeE($v) : '#808080') . '" style="vertical-align:middle;"> '
					. '<input type="hidden" class="hc-val" name="' . $n . '" value="' . homeE($v) . '">'
					. '<small class="hc-state" data-def="' . homeE(__('theme default')) . '">' . ($v !== '' ? homeE($v) : homeE(__('theme default'))) . '</small> '
					. '<button type="button" class="managebutton hc-reset">' . __('Reset') . '</button></span>';
			case 'select':
				$o = '<select name="' . $n . '">';
				foreach ($def['options'] as $k => $label) {
					$o .= '<option value="' . homeE($k) . '"' . ((string)$k === (string)$value ? ' selected' : '') . '>' . homeE($label) . '</option>';
				}
				return $o . '</select>';
			case 'textarea':
				return '<textarea name="' . $n . '" rows="' . intval(isset($def['rows']) ? $def['rows'] : 5) . '" style="width:100%;box-sizing:border-box;font-family:monospace;font-size:12px;" spellcheck="false">' . homeE($value) . '</textarea>';
			case 'image':
				return '<input type="text" name="' . $n . '" value="' . homeE($value) . '" size="50" maxlength="500">'
					. '<br><input type="file" name="up[' . homeE($upload_id) . ']" accept="image/png,image/jpeg,image/gif,image/webp">';
			default:
				return '<input type="text" name="' . $n . '" value="' . homeE($value) . '" size="50" maxlength="500">';
		}
	}

	function homeFieldRow($name, $def, $value, $upload_id = '') {
		$note = !empty($def['note']) ? '<br><small>' . homeE($def['note']) . '</small>' : '';
		return '<tr><td valign="top" style="white-space:nowrap;padding-right:12px;"><b>' . homeE($def['label']) . '</b></td><td>'
			. homeFieldInput($name, $def, $value, $upload_id) . $note . '</td></tr>';
	}

	// fields collected into collapsible sections. $labels is the section list in display order
	function homeGroupedRows($fields, $labels, $prefix, $values, $upload_id, $open) {
		$by = array();
		foreach ($fields as $k => $def) {
			$g = isset($def['group']) ? $def['group'] : 'content';
			$by[$g][] = $k;
		}
		$out = '';
		foreach ($labels as $g => $label) {
			if (empty($by[$g])) {
				continue;
			}
			$rows = '';
			foreach ($by[$g] as $k) {
				$rows .= homeFieldRow($prefix . '[' . $k . ']', $fields[$k], $values[$k], $upload_id);
			}
			$out .= '<details class="hc-group"' . (in_array($g, $open, true) ? ' open' : '') . ' style="margin:3px 0;">'
				. '<summary style="cursor:pointer;">' . homeE($label) . '</summary>'
				. '<table style="margin:2px 0 6px 14px;">' . $rows . '</table></details>';
		}
		return $out;
	}

	function homeBlockForm($b, $position, $count) {
		$types = homeBlockTypes();
		$t = $types[$b['type']];
		$id = homeE($b['id']);

		$summary = '<b>' . homeE($t['label']) . '</b>'
			. (trim($b['title']) !== '' ? ' &mdash; ' . homeE($b['title']) : '')
			. (empty($b['enabled']) ? ' <small>(' . __('hidden') . ')</small>' : '');

		$fields = array();
		foreach ($t['fields'] as $k => $def) {
			$def['group'] = 'content';
			$fields[$k] = $def;
		}
		foreach (homeCommonFields($b['type']) as $k => $def) {
			$fields[$k] = $def;
		}
		$rows = homeGroupedRows($fields, homeBlockGroups(), 'b[' . $b['id'] . ']', $b, $b['id'], array('general', 'content'));

		$help = !empty($t['help']) ? '<p><small>' . homeE($t['help']) . '</small></p>' : '';
		$preview = '';
		if ($b['type'] === 'image' && homeURL($b['src']) !== '') {
			$preview = '<p><img src="' . homeE(homeURL($b['src'])) . '" alt="" style="max-width:160px;max-height:90px;"></p>';
		}

		$btn = function ($action, $label, $confirm = '') use ($id) {
			return '<button type="submit" name="home_action" value="' . $action . ':' . $id . '" class="managebutton"'
				. ($confirm !== '' ? ' onclick="return confirm(\'' . $confirm . '\');"' : '') . '>' . $label . '</button> ';
		};

		return '<details open style="margin:6px 0;border:1px solid;padding:4px 8px;"><summary style="cursor:pointer;">' . $summary . '</summary>'
			. $help . $preview . $rows . '<p>'
			. $btn('up', __('Move up')) . $btn('down', __('Move down'))
			. $btn('remove', __('Remove block'), __('Remove this block?'))
			. '</p></details>';
	}

	function homeSectionForm($sec) {
		$id = homeE($sec['id']);
		$summary = '<b>' . homeE(trim((string)$sec['name']) !== '' ? $sec['name'] : $sec['id']) . '</b>'
			. ' &mdash; ' . homeE(sprintf(homeColsLabel(intval($sec['cols'])), intval($sec['cols'])))
			. (empty($sec['enabled']) ? ' <small>(' . __('hidden') . ')</small>' : '');
		$rows = '';
		foreach (homeSectionFields() as $k => $def) {
			$rows .= homeFieldRow('s[' . $sec['id'] . '][' . $k . ']', $def, $sec[$k]);
		}
		$btn = function ($action, $label, $confirm = '') use ($id) {
			return '<button type="submit" name="home_action" value="' . $action . ':' . $id . '" class="managebutton"'
				. ($confirm !== '' ? ' onclick="return confirm(\'' . $confirm . '\');"' : '') . '>' . $label . '</button> ';
		};
		return '<details open style="margin:6px 0;border:1px solid;padding:4px 8px;"><summary style="cursor:pointer;">' . $summary . '</summary>'
			. '<table style="margin:2px 0 6px 14px;">' . $rows . '</table><p>'
			. $btn('sup', __('Move up')) . $btn('sdown', __('Move down'))
			. $btn('sremove', __('Remove section'), __('Remove this section? Its blocks move to the Bottom.'))
			. '</p></details>';
	}

	function homeColsLabel($n) {
		return $n === 1 ? __('%d column') : __('%d columns');
	}

	// keeps each slider and its number box in step, and drives the colour pickers
	function homeEditorScript() {
		return '<script type="text/javascript">(function(){'
			. 'var f=document.getElementById("schan");if(!f){return;}'
			. 'function range(w){'
			. 'var s=w.querySelector(".hc-slider"),n=w.querySelector(".hc-num"),o=w.querySelector(".hc-out");'
			. 'if(!s||!n){return;}'
			. 'var inh=w.getAttribute("data-inherit")==="1";'
			. 'function show(){if(!o){return;}var v=parseInt(n.value,10);o.textContent=(inh&&v<0)?"(default)":"";}'
			. 's.addEventListener("input",function(){n.value=s.value;show();});'
			. 'n.addEventListener("input",function(){if(n.value!==""){s.value=n.value;}show();});'
			. 'show();}'
			. 'function color(w){'
			. 'var p=w.querySelector(".hc-pick"),h=w.querySelector(".hc-val"),t=w.querySelector(".hc-state"),b=w.querySelector(".hc-reset");'
			. 'if(!p||!h){return;}'
			. 'p.addEventListener("input",function(){h.value=p.value;if(t){t.textContent=p.value;}});'
			. 'if(b){b.addEventListener("click",function(){h.value="";if(t){t.textContent=t.getAttribute("data-def");}});}}'
			. 'var r=f.querySelectorAll(".hc-range"),c=f.querySelectorAll(".hc-color"),i;'
			. 'for(i=0;i<r.length;i++){range(r[i]);}'
			. 'for(i=0;i<c.length;i++){color(c[i]);}'
			. '})();</script>';
	}

	function manageHomeForm($cfg) {
		$root = installRootURL();
		$file = homeFileName($cfg);
		$url = $root . '/' . $file;
		$path = homeRoot() . '/' . $file;
		$built = is_file($path) ? filemtime($path) : 0;
		$types = homeBlockTypes();

		$is_php = homeIsPHP($cfg);
		$status = $is_php
			? sprintf(__('The home page is %s, drawn live on every visit (kept for %d seconds), so it follows theme and CSS changes at once.'), '<a href="' . homeE($url) . '" target="_blank">' . homeE($file) . '</a>', intval($cfg['live_cache']))
				. ' ' . ($built ? sprintf(__('Loader written %s.'), homeE(homeDate($built))) : __('Not written yet. Save to create it.'))
			: sprintf(__('The home page is %s. It is rebuilt with the boards, and by the buttons below.'), '<a href="' . homeE($url) . '" target="_blank">' . homeE($file) . '</a>')
				. ' ' . ($built ? sprintf(__('Last built %s.'), homeE(homeDate($built))) : __('Not built yet.'));
		$out = '<fieldset><legend>' . __('Home page') . '</legend>'
			. '<p>' . $status
			. ' <a href="' . homeE($root . '/recent.php') . '" target="_blank">recent.php</a> ' . __('shows the same page live.') . '</p>'
			. '<form method="post" action="?home" style="display:inline;"><button type="submit" name="home_action" value="rebuild" class="managebutton">' . __('Rebuild now') . '</button></form> '
			. '<form method="post" action="?home" style="display:inline;" onsubmit="return confirm(\'' . __('Replace every setting and block with the defaults?') . '\');"><button type="submit" name="home_action" value="reset" class="managebutton">' . __('Restore defaults') . '</button></form>'
			. '</fieldset><br>';

		$out .= '<form method="post" action="?home" enctype="multipart/form-data" id="schan" name="schan">'
			. '<input type="hidden" name="home_form" value="1">'
			. '<button type="submit" name="home_action" value="save" class="managebutton">' . __('Save and rebuild') . '</button><br><br>';

		// sections: extra full-width rows with their own columns, background and text alignment
		$out .= '<fieldset><legend>' . __('Sections') . '</legend>'
			. '<p><small>' . __('A section is an extra row across the page with its own number of columns, background, padding, width and text alignment. Add one here, then choose it as the Place of any block below. A section with no blocks is not shown.') . '</small></p>';
		if (empty($cfg['sections'])) {
			$out .= '<p><i>' . __('No sections yet.') . '</i></p>';
		}
		foreach ($cfg['sections'] as $sec) {
			$out .= homeSectionForm($sec);
		}
		$place_opts = '';
		foreach (homeSectionPlaces() as $k => $label) {
			$place_opts .= '<option value="' . homeE($k) . '"' . ($k === 'after_columns' ? ' selected' : '') . '>' . homeE($label) . '</option>';
		}
		$out .= '<hr><p><b>' . __('Add a section') . '</b>: '
			. '<input type="text" name="add_section_name" value="" maxlength="60" placeholder="' . homeE(__('Name')) . '"> '
			. '<select name="add_section_place">' . $place_opts . '</select> '
			. '<button type="submit" name="home_action" value="sadd" class="managebutton">' . __('Add') . '</button>'
			. '<br><small>' . __('Adding, moving or removing a section also saves the changes made on this page.') . '</small></p>'
			. '</fieldset><br>';

		// blocks, grouped by where they sit on the page
		$out .= '<fieldset><legend>' . __('Blocks') . '</legend>'
			. '<p><small>' . __('The page is shown top to bottom: Top, then Left and Right columns side by side (or the grid, see Layout), then Bottom, with your sections in between or after as set. Text alignment, the title bar thickness and the other box looks can be set for every box under Page settings, Boxes, and per block. Blocks keep the order shown here inside their place. Every block has sections for its title and box, colors, corners and border, and size. Sliders set to default (far left) follow the page settings below.') . '</small></p>';
		foreach (homeZones($cfg) as $zone => $label) {
			$out .= '<h4 style="margin:10px 0 2px;">' . homeE($label) . '</h4>';
			$any = false;
			foreach ($cfg['blocks'] as $i => $b) {
				if ($b['zone'] !== $zone) {
					continue;
				}
				$any = true;
				$out .= homeBlockForm($b, $i, count($cfg['blocks']));
			}
			if (!$any) {
				$out .= '<p><i>' . __('Nothing here.') . '</i></p>';
			}
		}

		$type_opts = '';
		foreach ($types as $k => $t) {
			$type_opts .= '<option value="' . homeE($k) . '">' . homeE($t['label']) . '</option>';
		}
		$zone_opts = '';
		foreach (homeZones($cfg) as $k => $label) {
			$zone_opts .= '<option value="' . homeE($k) . '">' . homeE($label) . '</option>';
		}
		$out .= '<hr><p><b>' . __('Add a block') . '</b>: '
			. '<select name="add_type">' . $type_opts . '</select> '
			. '<select name="add_zone"><option value="">' . __('Default place') . '</option>' . $zone_opts . '</select> '
			. '<button type="submit" name="home_action" value="add" class="managebutton">' . __('Add') . '</button>'
			. '<br><small>' . __('Adding, moving or removing a block also saves the changes made on this page.') . '</small></p>'
			. '</fieldset><br>';

		// page-wide settings
		$out .= '<fieldset><legend>' . __('Page settings') . '</legend>'
			. homeGroupedRows(homeGlobalFields(), homeGlobalGroups(), 'g', $cfg, '', array('page', 'layout'))
			. '</fieldset><br>'
			. '<button type="submit" name="home_action" value="save" class="managebutton">' . __('Save and rebuild') . '</button>'
			. '<input type="hidden" name="home_end" value="1">'
			. '</form>' . homeEditorScript() . '<br>';

		if ($built) {
			$out .= '<fieldset><legend>' . __('Preview') . '</legend>'
				. '<iframe src="' . homeE($url . '?t=' . ($is_php ? time() : $built)) . '" loading="lazy" style="width:100%;height:640px;border:1px solid;background:#fff;"></iframe>'
				. '</fieldset><br>';
		}
		return $out;
	}

	function manageHomeResultNote($r, $file) {
		if ($r > 0) {
			return sprintf(__('Home page rebuilt: %s'), '<a href="' . homeE(installRootURL() . '/' . $file) . '" target="_blank">' . homeE($file) . '</a>');
		}
		if ($r < 0) {
			return __('The home page could not be written. The install directory must be writable.');
		}
		return __('The home page is turned off, so nothing was written. Tick "Generate the home page" and save.');
	}

	// entry point for ?home. Handles the form, returns the page
	function manageHomeEntry() {
		$notes = array();
		$cfg = homeLoad();
		$act = (isset($_POST['home_action']) && is_string($_POST['home_action'])) ? $_POST['home_action'] : '';

		// the editor form posts a start and an end marker. When the end one is missing the server cut the form short
		// (PHP max_input_vars), and saving it would lose settings, so nothing is saved
		$cut = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['home_form']) && !isset($_POST['home_end']));

		if ($cut) {
			$notes[] = __('The form was too big for this server and was cut short, so nothing was saved. Ask your host to raise PHP max_input_vars (for example to 5000), or remove blocks you do not use.');
		} else if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act !== '') {
			if ($act === 'rebuild') {
				$notes[] = manageHomeResultNote(rebuildHomePage(true), homeFileName($cfg));
			} else if ($act === 'reset') {
				if (homeSave(homeDefaults())) {
					$cfg = homeLoad();
					$notes[] = __('Defaults restored.') . ' ' . manageHomeResultNote(rebuildHomePage(true), homeFileName($cfg));
				} else {
					$notes[] = __('The settings could not be saved. The install directory must be writable.');
				}
			} else {
				$cfg = homeApplyPost($cfg, $notes);
				$types = homeBlockTypes();
				$parts = explode(':', $act, 2);
				$verb = $parts[0];
				$target = isset($parts[1]) ? $parts[1] : '';

				if ($verb === 'sadd') {
					$name = (isset($_POST['add_section_name']) && is_string($_POST['add_section_name'])) ? trim($_POST['add_section_name']) : '';
					$places = homeSectionPlaces();
					$place = (isset($_POST['add_section_place']) && is_string($_POST['add_section_place']) && isset($places[$_POST['add_section_place']])) ? $_POST['add_section_place'] : 'after_columns';
					$new = homeNewSection('s' . $cfg['next_section']);
					$cfg['next_section']++;
					$new['place'] = $place;
					if ($name !== '') {
						$new['name'] = homeLen($name) > 60 ? homeSub($name, 60) : $name;
					} else {
						$new['name'] = sprintf(__('Section %d'), count($cfg['sections']) + 1);
					}
					$cfg['sections'][] = $new;
					$notes[] = sprintf(__('Added section: %s'), homeE($new['name']));
				} else if ($verb === 'sremove') {
					$types_all = homeBlockTypes();
					foreach ($cfg['sections'] as $i => $sec) {
						if ($sec['id'] === $target) {
							unset($cfg['sections'][$i]);
							foreach ($cfg['blocks'] as $bi => $bb) {
								if ($bb['zone'] === $target) {
									$cfg['blocks'][$bi]['zone'] = 'bottom';
								}
							}
							$notes[] = sprintf(__('Removed section: %s'), homeE($sec['name']));
						}
					}
					$cfg['sections'] = array_values($cfg['sections']);
				} else if ($verb === 'sup' || $verb === 'sdown') {
					homeMoveSection($cfg['sections'], $target, $verb === 'sup' ? 'up' : 'down');
				} else if ($verb === 'add') {
					$type = (isset($_POST['add_type']) && is_string($_POST['add_type'])) ? $_POST['add_type'] : '';
					if (isset($types[$type])) {
						$b = homeNewBlock($type, 'b' . $cfg['next']);
						$cfg['next']++;
						$zone = (isset($_POST['add_zone']) && is_string($_POST['add_zone'])) ? $_POST['add_zone'] : '';
						$zone_list = homeZones($cfg);
						if (isset($zone_list[$zone])) {
							$b['zone'] = $zone;
						}
						$cfg['blocks'][] = $b;
						$notes[] = sprintf(__('Added block: %s'), homeE($types[$type]['label']));
					}
				} else if ($verb === 'remove') {
					foreach ($cfg['blocks'] as $i => $b) {
						if ($b['id'] === $target) {
							unset($cfg['blocks'][$i]);
							$notes[] = sprintf(__('Removed block: %s'), homeE($types[$b['type']]['label']));
						}
					}
					$cfg['blocks'] = array_values($cfg['blocks']);
				} else if ($verb === 'up' || $verb === 'down') {
					homeMoveBlock($cfg['blocks'], $target, $verb);
				}

				if (homeSave($cfg)) {
					$cfg = homeLoad();
					if (function_exists('manageLogAction')) {
						manageLogAction(__('Saved the home page settings'));
					}
					$notes[] = __('Settings saved.') . ' ' . manageHomeResultNote(rebuildHomePage(true), homeFileName($cfg));
				} else {
					$notes[] = __('The settings could not be saved. The install directory must be writable.');
				}
			}
		}

		$out = '';
		foreach ($notes as $n) {
			// notes are built from escaped pieces or fixed texts
			$out .= function_exists('manageInfo') ? manageInfo($n) : '<div>' . $n . '</div>';
		}
		return $out . manageHomeForm($cfg);
	}
}
