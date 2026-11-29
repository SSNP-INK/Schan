<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * the fields of a template block
 *
 * The site editor shows a block as inputs (the texts, the placeholders, the button captions ...) and not
 * only as code. The fields are found in the html of the block itself, so every block gets them without a
 * list that has to be kept up to date. A save puts the typed values back into the html, everything else
 * in the block is left exactly as it was, and the result is stored by overrides.php as before.
 *
 * what becomes a field
 *   text   the words between tags, not inside <script> or <style>. {{names}} and &entities; stay in the text
 *   attr   placeholder, title, alt, aria-label, and the caption (value) of a submit / button / reset input
 *
 * ids: "t<n>" for the text in part n of the split html, "a<n>_<k>" for attribute k of the tag in part n
 */

// the html a part is set to when it is hidden. A comment, so the page stays valid html
function siteHiddenHtml() {
	return '<!-- hidden in the site editor -->';
}

// tags / comments sit at the odd positions, the text between them at the even ones
function siteHtmlParts($html) {
	return preg_split('/(<!--.*?-->|<[^>]*>)/s', (string)$html, -1, PREG_SPLIT_DELIM_CAPTURE);
}

// true when the text has real words (not only {{names}}, &entities; or signs)
function siteHasWords($s) {
	$rest = preg_replace('/\{\{[a-z0-9_]+\}\}|&#?[a-z0-9]+;/i', '', (string)$s);
	return (bool)preg_match('/\pL/u', (string)$rest);
}

// the editable attributes of one tag: array of array(attr, q, pos, len, value, k)
function siteTagAttrs($tag) {
	$out = array();
	if (!preg_match('/^<\s*([a-z0-9]+)/i', $tag, $t)) {
		return $out;
	}
	$name = strtolower($t[1]);
	if (!preg_match_all('/\s(placeholder|title|alt|aria-label|value)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
		return $out;
	}
	foreach ($m as $hit) {
		$attr = strtolower($hit[1][0]);
		if (isset($hit[2]) && $hit[2][1] >= 0) {
			$val = $hit[2];
			$q = '"';
		} else if (isset($hit[3]) && $hit[3][1] >= 0) {
			$val = $hit[3];
			$q = "'";
		} else {
			continue;
		}
		if ($attr === 'value' && !($name === 'input' && preg_match('/\stype\s*=\s*["\']?(submit|button|reset)\b/i', $tag))) {
			continue;
		}
		if (!siteHasWords($val[0])) {
			continue;
		}
		$out[] = array('attr' => $attr, 'q' => $q, 'pos' => $val[1], 'len' => strlen($val[0]), 'value' => $val[0], 'k' => count($out));
	}
	return $out;
}

// the fields of a block: array of array(id, kind, attr, ctx, value)
function siteBlockFields($html) {
	$fields = array();
	$skip = false;
	$ctx = '';
	foreach (siteHtmlParts($html) as $i => $p) {
		if ($i % 2 === 0) {
			if ($skip || !preg_match('/^(\s*)(.*?)(\s*)\z/s', $p, $m) || $m[2] === '' || !siteHasWords($m[2])) {
				continue;
			}
			$fields[] = array('id' => 't' . $i, 'kind' => 'text', 'attr' => '', 'ctx' => $ctx, 'value' => $m[2]);
			continue;
		}
		if (substr($p, 0, 4) === '<!--' || !preg_match('/^<\s*(\/?)\s*([a-z0-9]+)/i', $p, $t)) {
			continue;
		}
		$closing = ($t[1] === '/');
		$name = strtolower($t[2]);
		if ($name === 'script' || $name === 'style') {
			$skip = !$closing && substr($p, -2) !== '/>';
		}
		if ($closing) {
			continue;
		}
		$ctx = $name;
		foreach (siteTagAttrs($p) as $a) {
			$fields[] = array('id' => 'a' . $i . '_' . $a['k'], 'kind' => 'attr', 'attr' => $a['attr'], 'ctx' => $name, 'value' => $a['value']);
		}
	}
	return $fields;
}

// the html with the posted values in it. $posted: array(id => value). A value that was not changed is not touched
function siteBlockApply($html, $posted) {
	$parts = siteHtmlParts($html);
	$tags = array();
	foreach (siteBlockFields($html) as $f) {
		if (!isset($posted[$f['id']]) || !is_string($posted[$f['id']])) {
			continue;
		}
		$v = trim(str_replace(array("\r\n", "\r"), "\n", $posted[$f['id']]));
		if ($v === $f['value']) {
			continue;
		}
		if ($f['kind'] === 'text') {
			$i = (int)substr($f['id'], 1);
			preg_match('/^(\s*)(.*?)(\s*)\z/s', $parts[$i], $m);
			$parts[$i] = $m[1] . str_replace(array('<', '>'), array('&lt;', '&gt;'), $v) . $m[3];
		} else {
			list($i, $k) = array_map('intval', explode('_', substr($f['id'], 1)));
			$tags[$i][$k] = $v;
		}
	}
	foreach ($tags as $i => $changes) {
		$list = array();
		foreach (siteTagAttrs($parts[$i]) as $a) {
			if (isset($changes[$a['k']])) {
				$a['new'] = $changes[$a['k']];
				$list[] = $a;
			}
		}
		// last one first, so the positions of the others stay right
		usort($list, function ($x, $y) { return $y['pos'] - $x['pos']; });
		foreach ($list as $a) {
			$v = str_replace(array("\n", '<', '>', $a['q']), array(' ', '&lt;', '&gt;', $a['q'] === '"' ? '&quot;' : '&#039;'), $a['new']);
			$parts[$i] = substr_replace($parts[$i], $v, $a['pos'], $a['len']);
		}
	}
	return implode('', $parts);
}

function siteFieldLabel($f) {
	if ($f['kind'] === 'attr') {
		$names = array(
			'placeholder' => __('Hint inside the box'),
			'title'       => __('Tooltip'),
			'alt'         => __('Image description'),
			'aria-label'  => __('Screen reader label'),
			'value'       => __('Button text'),
		);
		return isset($names[$f['attr']]) ? $names[$f['attr']] : $f['attr'];
	}
	return $f['ctx'] !== '' ? sprintf(__('Text in <%s>'), $f['ctx']) : __('Text');
}
