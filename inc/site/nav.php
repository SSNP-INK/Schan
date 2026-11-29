<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * the buttons around the thread index: [Catalog] [Top / Bottom] [Expand all images]
 *
 * the buttons are drawn by js/schan.js (buildNav). Which ones show is saved here (settings table,
 * name 'site_nav') and written into every page head as  var schanNav = {...};  by pageHeader()
 * so a change needs a rebuild of the boards to reach the saved pages
 */

// key => label. every key is on by default
function siteNavButtons() {
	return array(
		'catalog' => __('Catalog'),
		'jump'    => __('Top / Bottom'),
		'expand'  => __('Expand all images'),
	);
}

function siteNavLoad() {
	$saved = function_exists('storeJsonGet') ? storeJsonGet('site_nav', array()) : array();
	$cfg = array();
	foreach (siteNavButtons() as $key => $label) {
		$cfg[$key] = isset($saved[$key]) ? (int)(!empty($saved[$key])) : 1;
	}
	return $cfg;
}

function siteNavSave($cfg) {
	return storeJsonSet('site_nav', $cfg);
}

// the script line for the page head, empty until the database connection exists
function siteNavScript() {
	global $link;
	if (empty($link)) {
		return '';
	}
	try {
		return 'var schanNav = ' . json_encode(array('index' => siteNavLoad())) . ';';
	} catch (Exception $e) {
		return '';
	}
}

function siteNavPage($section) {
	$is_super = siteIsSuper();
	$notes = '';

	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nav_save'])) {
		if (!$is_super) {
			fancyDie(__('Access denied'));
		}
		$cfg = array();
		foreach (siteNavButtons() as $key => $label) {
			$cfg[$key] = !empty($_POST['nav_' . $key]) ? 1 : 0;
		}
		if (siteNavSave($cfg)) {
			if (function_exists('siteMarkDirty')) {
				siteMarkDirty();
			}
			manageLogAction(__('Saved the index buttons'));
			// like the home page: saving rebuilds, then this page comes back
			siteSaveRedirect('nav');
			$notes .= manageInfo(__('Saved.') . ' ' . siteRebuildNote('nav'));
		} else {
			$notes .= manageInfo(__('The settings could not be saved.'));
		}
	}

	$cfg = siteNavLoad();
	$dis = $is_super ? '' : ' disabled';
	$rows = '';
	foreach (siteNavButtons() as $key => $label) {
		$rows .= siteFieldRow($label, '<input type="checkbox" name="nav_' . siteE($key) . '" value="1"' . (!empty($cfg[$key]) ? ' checked' : '') . $dis . '>');
	}

	$out = $notes . '<fieldset><legend>' . siteE($section['label']) . '</legend>'
		. '<p>' . siteE($section['desc']) . ' ' . siteE(__('The top and the bottom row always have the same buttons, only Top and Bottom swap places.')) . '</p></fieldset><br>';

	$save = $is_super ? '<button type="submit" name="nav_save" value="1" class="managebutton">' . siteE(__('Save and rebuild')) . '</button>' : '';
	$out .= '<form method="post" action="' . siteE(siteUrl('nav')) . '" id="schan" name="schan">'
		. ($is_super ? $save . '<br><br>' : '<p>' . siteE(__('View only: only super administrators can save changes.')) . '</p>')
		. '<fieldset><legend>' . siteE(__('Buttons')) . '</legend><table>' . $rows . '</table></fieldset><br>'
		. $save . '</form><br>';

	return $out . sitePreviewBox();
}
