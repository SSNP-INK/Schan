<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * the pages of the Site section in the mod panel
 *
 *   mod.php/site.html                          overview of every section
 *   mod.php/site.html?site=postform            the parts of a section
 *   mod.php/site.html?site=postform&block=x    edit one part, with a live preview
 *
 * imgboard.php calls siteEditorPage() for any request with ?site
 *
 * every page starts with siteTabs(): the section tabs, whether saved edits still wait for a rebuild
 * and the Rebuild button. Preferences of the editor (font size, layout, preview width ...) are kept
 * in the browser (localStorage), they are not part of the site
 */

function siteE($s) {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// address of a Site page, "&" separated (escape with siteE() when it goes into html)
function siteUrl($key = '', $extra = '') {
	$url = '?board=' . urlencode(current_board()) . '&site';
	if ($key !== '') {
		$url .= '=' . urlencode($key);
	}
	return $url . $extra;
}

function siteIsSuper() {
	global $account;
	return (isset($account['role']) && $account['role'] == SCHAN_SUPER_ADMINISTRATOR);
}

// ---- "saved but not rebuilt yet" -------------------------------------------------------------------

function siteDirty() {
	if (!function_exists('storeSettingGet')) {
		return false;
	}
	try {
		$v = storeSettingGet('site_dirty', null);
	} catch (Exception $e) {
		return false;
	} catch (Throwable $e) {
		return false;
	}
	return is_string($v) && $v !== '';
}

function siteMarkDirty() {
	try {
		if (function_exists('storeSettingSet')) {
			storeSettingSet('site_dirty', (string)time());
		}
	} catch (Exception $e) {
	} catch (Throwable $e) {
	}
}

// called by imgboard.php after a rebuild
function siteMarkRebuilt() {
	try {
		if (function_exists('storeSettingDelete')) {
			storeSettingDelete('site_dirty');
		}
	} catch (Exception $e) {
	} catch (Throwable $e) {
	}
}

// the rebuild link, $back = come back to the Site page afterwards ($key: the section to come back to)
function siteRebuildURL($back = true, $key = '') {
	$url = '?board=' . urlencode(current_board()) . '&rebuildall' . ($back ? '=site' : '');
	if ($back && $key !== '') {
		$url .= '&site=' . urlencode($key);
	}
	return manageCsrfAppendToURL($url, '&');
}

// reminder + link that applies a change to the saved pages
function siteRebuildNote($key = '') {
	return siteE(__('Saved pages keep the old version until the boards are rebuilt.')) . ' <a href="' . siteE(siteRebuildURL(true, $key)) . '">' . siteE(__('Rebuild now')) . '</a>';
}

// a Location header must be a real address, not the "?..." form the output filter rewrites
function siteRedirectURL($url) {
	if (function_exists('schanModPanelURL')) {
		$to = schanModPanelURL(ltrim($url, '?'));
		if ($to !== null) {
			return $to;
		}
	}
	return $url;
}

// ---- navigation ------------------------------------------------------------------------------------

// the bar at the top of every Site page. $current is a section key, '' for the overview
function siteTabs($current) {
	$tabs = array();
	$tabs[] = ($current === '') ? '<b>' . siteE(__('Overview')) . '</b>' : '<a href="' . siteE(siteUrl()) . '">' . siteE(__('Overview')) . '</a>';
	foreach (siteSections() as $key => $section) {
		if ($section['type'] === 'home') {
			if (!extensionEnabled('home')) {
				continue;
			}
			$href = '?board=' . urlencode(current_board()) . '&home';
		} else {
			$href = siteUrl($key);
		}
		$tabs[] = ($current === $key) ? '<b>' . siteE($section['label']) . '</b>' : '<a href="' . siteE($href) . '">' . siteE($section['label']) . '</a>';
	}

	$back = ($current !== '' && siteSectionGet($current) !== null) ? $current : '';
	$status = siteDirty()
		? '<b>' . siteE(__('Saved changes are not on the public pages yet')) . '</b>'
		: siteE(__('Public pages are up to date'));
	$view = installRootURL() . '/' . rawurlencode(current_board()) . '/';

	return '<p>[ ' . implode(' ] [ ', $tabs) . ' ]</p>'
		. '<p>' . $status
		. ' &mdash; <a href="' . siteE($view) . '" target="_blank">' . siteE(__('View the board')) . '</a>'
		. ' | <a href="' . siteE(siteRebuildURL(true, $back)) . '">' . siteE(__('Rebuild pages')) . '</a></p>'
		. '<hr>';
}

// the board front page in a frame, like the preview of the home page
function sitePreviewBox() {
	$url = installRootURL() . '/' . rawurlencode(current_board()) . '/?t=' . time();
	return '<fieldset><legend>' . siteE(__('Preview')) . '</legend>'
		. '<iframe src="' . siteE($url) . '" loading="lazy" style="width:100%;height:640px;border:1px solid;background:#fff;"></iframe>'
		. '</fieldset><br>';
}

// one "label | input" row, laid out like the rows of the home page editor
function siteFieldRow($label, $input, $note = '') {
	return '<tr><td valign="top" style="white-space:nowrap;padding-right:12px;"><b>' . siteE($label) . '</b></td><td>'
		. $input . ($note !== '' ? '<br><small>' . siteE($note) . '</small>' : '') . '</td></tr>';
}

// pages that save and then rebuild come back to the same section
function siteSaveRedirect($key) {
	if (!headers_sent()) {
		header('Location: ' . siteRedirectURL(siteRebuildURL(true, $key)));
		exit;
	}
}

// ---- pages -----------------------------------------------------------------------------------------

function siteEditorPage() {
	$key = (isset($_GET['site']) && is_string($_GET['site'])) ? $_GET['site'] : '';
	if ($key === '') {
		return siteTabs('') . siteOverviewPage();
	}
	$section = siteSectionGet($key);
	if ($section === null) {
		fancyDie(__('That section does not exist.'));
	}
	if ($section['type'] === 'home') {
		if (!extensionEnabled('home')) {
			fancyDie(__('The home page extension is not installed. Install it from Manage → Extensions.'));
		}
		return siteTabs('home') . manageHomeEntry();
	}
	if ($section['type'] === 'nav') {
		return siteTabs($key) . siteNavPage($section);
	}
	return siteTabs($key) . siteTemplatesPage($key, $section);
}

function siteOverviewPage() {
	$edited = siteOverrides(true);
	$rows = '';
	foreach (siteSections() as $key => $section) {
		if ($section['type'] === 'home' && !extensionEnabled('home')) {
			continue;
		}
		$href = ($section['type'] === 'home') ? '?board=' . urlencode(current_board()) . '&home' : siteUrl($key);
		$state = '';
		if ($section['type'] === 'templates') {
			$count = 0;
			$total = 0;
			foreach (siteSectionBlocks($section) as $name => $label) {
				$total++;
				if (isset($edited[$section['file'] . '/' . $name])) {
					$count++;
				}
			}
			$state = $count > 0
				? sprintf(__('%d of %d parts edited'), $count, $total)
				: sprintf(__('%d parts, all original'), $total);
		} else if ($section['type'] === 'nav') {
			$off = 0;
			foreach (siteNavLoad() as $on) {
				if (!$on) {
					$off++;
				}
			}
			$state = $off > 0 ? sprintf(__('%d button(s) hidden'), $off) : __('all buttons shown');
		}
		$rows .= '<tr><td valign="top" style="white-space:nowrap;padding-right:12px;"><b><a href="' . siteE($href) . '">' . siteE($section['label']) . '</a></b></td>'
			. '<td>' . siteE($section['desc']) . ($state !== '' ? '<br><small>' . siteE($state) . '</small>' : '') . '</td></tr>';
	}

	return '<fieldset><legend>' . siteE(__('Site')) . '</legend>'
		. '<p>' . siteE(__('Pick a part of the site, change it and press Save and rebuild. The boards are rebuilt so the public pages use your edit. Your edits are kept in the database, the original files in temp/ are never touched, so every part can be reset.')) . '</p>'
		. '<table>' . $rows . '</table></fieldset><br>';
}

function siteTemplatesPage($key, $section) {
	$is_super = siteIsSuper();
	$file = $section['file'];
	$blocks = siteSectionBlocks($section);
	$shipped = schanTemplateBlocks($file);
	$hidden = siteHiddenHtml();
	$nl = function ($s) {
		return str_replace(array("\r\n", "\r"), "\n", (string)$s);
	};
	$effective = function ($name) use ($file, $shipped) {
		$o = siteTemplateOverride($file, $name);
		return $o !== null ? $o : $shipped[$name];
	};
	$notes = '';

	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['site_action'])) {
		if (!$is_super) {
			fancyDie(__('Access denied'));
		}
		$act = (string)$_POST['site_action'];
		$parts = explode(':', $act, 2);
		$verb = $parts[0];
		$target = isset($parts[1]) ? $parts[1] : '';
		$done = false;

		if ($verb === 'resetall') {
			foreach ($blocks as $name => $label) {
				siteOverrideReset($file, $name);
			}
			manageLogAction(sprintf(__('Reset the site section %s'), $key));
			$done = true;
		} else if ($verb === 'save' || $verb === 'reset') {
			// like the home page: every action first saves what is in the form
			$p_show = (isset($_POST['show']) && is_array($_POST['show'])) ? $_POST['show'] : array();
			$p_html = (isset($_POST['html']) && is_array($_POST['html'])) ? $_POST['html'] : array();
			$p_base = (isset($_POST['base']) && is_array($_POST['base'])) ? $_POST['base'] : array();
			$p_f = (isset($_POST['f']) && is_array($_POST['f'])) ? $_POST['f'] : array();
			foreach ($blocks as $name => $label) {
				if (($verb === 'reset' && $name === $target) || !isset($p_base[$name]) || !is_string($p_base[$name])) {
					continue;
				}
				$current = $nl($effective($name));
				if (sha1($current) !== $p_base[$name]) {
					$notes .= manageInfo(siteE(sprintf(__('%s was changed by someone else while this page was open, so it was not saved.'), $label)));
					continue;
				}
				$new = $current;
				$code = (isset($p_html[$name]) && is_string($p_html[$name])) ? $nl($p_html[$name]) : $current;
				$show = (isset($p_show[$name]) && is_string($p_show[$name])) ? $p_show[$name] : '1';
				if ($code !== $current) {
					$new = $code;                                    // the code box was edited
				} else if ($show === '0' && $current !== $hidden) {
					$new = $hidden;
				} else if ($show === '1' && $current === $hidden) {
					$new = $shipped[$name];
				} else if ($current !== $hidden && isset($p_f[$name]) && is_array($p_f[$name])) {
					$new = siteBlockApply($current, $p_f[$name]);
				}
				if ($new === $current) {
					continue;
				}
				if (strlen($new) > 200000) {
					$notes .= manageInfo(siteE(sprintf(__('%s is too long to save.'), $label)));
				} else if (siteOverrideSet($file, $name, $new)) {
					manageLogAction(sprintf(__('Edited the site template %s'), $file . '/' . $name));
					$lost = array();
					if ($new !== $hidden) {
						foreach (siteTemplatePlaceholders($file, $name) as $ph) {
							if (strpos($new, '{{' . $ph . '}}') === false) {
								$lost[] = '{{' . $ph . '}}';
							}
						}
					}
					if (!empty($lost)) {
						$notes .= manageInfo(siteE($label . ': ' . sprintf(__('Not used any more: %s'), implode(' ', $lost))));
					}
				} else {
					$notes .= manageInfo(siteE(sprintf(__('%s could not be saved.'), $label)));
				}
			}
			if ($verb === 'reset' && isset($blocks[$target])) {
				siteOverrideReset($file, $target);
				manageLogAction(sprintf(__('Reset the site template %s'), $file . '/' . $target));
			}
			$done = true;
		}

		if ($done) {
			if ($notes === '') {
				siteSaveRedirect($key);
			}
			$notes .= manageInfo(siteE(__('Saved.')) . ' ' . siteRebuildNote($key));
		}
	}

	$any = false;
	$items = '';
	$ro = $is_super ? '' : ' readonly';
	$dis = $is_super ? '' : ' disabled';
	$box = 'width:100%;box-sizing:border-box;font-family:monospace;font-size:12px;';
	foreach ($blocks as $name => $label) {
		$value = siteTemplateOverride($file, $name);
		$is_edited = ($value !== null);
		$any = $any || $is_edited;
		if ($value === null) {
			$value = $shipped[$name];
		}
		$value = $nl($value);
		$is_hidden = ($value === $hidden);
		$n = siteE($name);

		$rows = siteFieldRow(__('This part'), '<select name="show[' . $n . ']"' . $dis . '><option value="1"' . ($is_hidden ? '' : ' selected') . '>' . siteE(__('Shown')) . '</option>'
			. '<option value="0"' . ($is_hidden ? ' selected' : '') . '>' . siteE(__('Hidden')) . '</option></select>',
			__('Hiding a part takes it off the page. Some parts are needed for posting to work.'));
		$count = 0;
		if (!$is_hidden) {
			foreach (siteBlockFields($value) as $f) {
				$count++;
				$fname = 'f[' . $n . '][' . siteE($f['id']) . ']';
				if (strpos($f['value'], "\n") !== false || strlen($f['value']) > 90) {
					$input = '<textarea name="' . $fname . '" rows="3" style="' . $box . '" spellcheck="false"' . $ro . '>' . "\n" . siteE($f['value']) . '</textarea>';
				} else {
					$input = '<input type="text" name="' . $fname . '" value="' . siteE($f['value']) . '" size="50" maxlength="500"' . $ro . '>';
				}
				$rows .= siteFieldRow(siteFieldLabel($f), $input);
			}
		}

		$vars = '';
		foreach (siteTemplatePlaceholders($file, $name) as $ph) {
			$vars .= '{{' . siteE($ph) . '}} ';
		}
		$items .= '<details' . (($is_edited || count($blocks) <= 3) ? ' open' : '') . ' style="margin:6px 0;border:1px solid;padding:4px 8px;"><summary style="cursor:pointer;">'
			. '<b>' . siteE($label) . '</b> &mdash; <code>' . $n . '</code>'
			. ($is_hidden ? ' <small>(' . siteE(__('hidden')) . ')</small>' : ($is_edited ? ' <small>(' . siteE(__('edited')) . ')</small>' : '')) . '</summary>'
			. '<input type="hidden" name="base[' . $n . ']" value="' . sha1($value) . '">'
			. '<p><small>' . ($vars !== '' ? siteE(__('Values the page fills in, keep them in the text:')) . ' ' . $vars : siteE(__('This part has no values to fill in.'))) . '</small></p>'
			. '<table>' . $rows . '</table>'
			. (($count === 0 && !$is_hidden) ? '<p><small>' . siteE(__('There are no texts to change here. Use the code box below.')) . '</small></p>' : '')
			. '<details style="margin:6px 0;"><summary style="cursor:pointer;"><small>' . siteE(__('Advanced: edit the HTML code')) . '</small></summary>'
			. '<textarea name="html[' . $n . ']" rows="10" style="' . $box . '" spellcheck="false" wrap="off"' . $ro . '>' . "\n" . siteE($value) . '</textarea>';
		if ($is_edited) {
			$items .= '<p><small>' . siteE(__('The original version:')) . '</small></p>'
				. '<textarea rows="8" style="' . $box . '" readonly spellcheck="false" wrap="off">' . "\n" . siteE($shipped[$name]) . '</textarea>';
		}
		$items .= '</details>';
		if ($is_edited && $is_super) {
			$items .= '<p><button type="submit" name="site_action" value="reset:' . $n . '" class="managebutton" onclick="return confirm(\'' . siteE(__('Put this part back to the original?')) . '\');">' . siteE(__('Reset to original')) . '</button></p>';
		}
		$items .= '</details>';
	}

	$out = $notes . '<fieldset><legend>' . siteE($section['label']) . '</legend>'
		. '<p>' . siteE($section['desc']) . ' ' . siteE(sprintf(__('Original html: temp/%s.html'), $file)) . '</p>';
	if ($any && $is_super) {
		$out .= '<form method="post" action="' . siteE(siteUrl($key)) . '" style="display:inline;" onsubmit="return confirm(\'' . siteE(__('Put every part of this section back to the original?')) . '\');">'
			. '<button type="submit" name="site_action" value="resetall" class="managebutton">' . siteE(__('Restore defaults')) . '</button></form>';
	}
	$out .= '</fieldset><br>';

	$save = $is_super ? '<button type="submit" name="site_action" value="save" class="managebutton">' . siteE(__('Save and rebuild')) . '</button>' : '';
	$out .= '<form method="post" action="' . siteE(siteUrl($key)) . '" id="schan" name="schan">'
		. ($is_super ? $save . '<br><br>' : '<p>' . siteE(__('View only: only super administrators can save changes.')) . '</p>')
		. '<fieldset><legend>' . siteE(__('Parts of the page')) . '</legend>' . $items;
	if ($is_super) {
		$out .= '<br><small>' . siteE(__('Resetting a part also saves the changes made above.')) . '</small>';
	}
	$out .= '</fieldset><br>' . $save . '</form><br>';

	return $out . sitePreviewBox();
}
