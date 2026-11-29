<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * edited template blocks
 *
 * stored as one JSON object in the settings table (name 'site_templates'): "file/block" => html
 * only the public templates can be edited. temp/mod/ (the panel itself) is left alone so a bad edit
 * can never lock staff out of the page that fixes it
 */

function siteOverrideStoreName() {
	return 'site_templates';
}

// true when the file is one that the site editor may change
function siteTemplateEditable($file) {
	return (bool)preg_match('/^[a-z0-9_]+$/i', $file);
}

// all edits, array("file/block" => html). Empty until the database connection exists
function siteOverrides($reload = false) {
	static $all = null;
	global $link;
	if ($all !== null && !$reload) {
		return $all;
	}
	if (empty($link) || !function_exists('storeJsonGet')) {
		return array();
	}
	try {
		$all = storeJsonGet(siteOverrideStoreName(), array());
	} catch (Exception $e) {
		$all = array();
	} catch (Throwable $e) {
		$all = array();
	}
	return $all;
}

// called by schanTemplate(), returns the edited html or null when the block is not edited
function siteTemplateOverride($file, $block) {
	if (!siteTemplateEditable($file)) {
		return null;
	}
	$all = siteOverrides();
	$key = $file . '/' . $block;
	return (isset($all[$key]) && is_string($all[$key])) ? $all[$key] : null;
}

function siteOverrideSaveAll($all) {
	$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
	$ok = empty($all) ? storeSettingDelete(siteOverrideStoreName()) : storeJsonSet(siteOverrideStoreName(), $all, $flags);
	siteOverrides(true);
	if ($ok && function_exists('siteMarkDirty')) {
		siteMarkDirty();
	}
	return $ok;
}

// saves one block. html that is the same as the shipped block is not stored (that is a reset)
function siteOverrideSet($file, $block, $html) {
	$shipped = schanTemplateBlocks($file);
	if (!siteTemplateEditable($file) || !isset($shipped[$block])) {
		return false;
	}
	$html = str_replace("\r\n", "\n", (string)$html);
	$all = siteOverrides(true);
	$key = $file . '/' . $block;
	if ($html === $shipped[$block]) {
		unset($all[$key]);
	} else {
		$all[$key] = $html;
	}
	return siteOverrideSaveAll($all);
}

function siteOverrideReset($file, $block) {
	$all = siteOverrides(true);
	unset($all[$file . '/' . $block]);
	return siteOverrideSaveAll($all);
}

// {{names}} a block can use, in the order they appear in the shipped html
function siteTemplatePlaceholders($file, $block) {
	$shipped = schanTemplateBlocks($file);
	if (!isset($shipped[$block])) {
		return array();
	}
	preg_match_all('/\{\{([a-z0-9_]+)\}\}/i', $shipped[$block], $m);
	return array_values(array_unique($m[1]));
}
