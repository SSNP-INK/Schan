<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

/*
 * Capcodes
 *
 * A capcode is a coloured tag after a staff member's name (## Admin, ## Mod ...). They are defined in the
 * staff panel (Capcodes), each with a name, a colour (any hex value or colour name) and the roles that may
 * use it. A staff post has no capcode unless the poster picks one in the post form, and the form only lists
 * the capcodes the poster's role is allowed to use.
 *
 * Stored in the database (settings table, name 'capcodes'). Until the list has been saved once, the defaults
 * come from the capcode each role used to have in roleConfig() (inc/mod/auth.php).
 */

// the defaults: one capcode per name and colour that roleConfig() gives to a role
function capcodesDefaults() {
	$list = array();
	$next = 1;
	foreach (roleConfig() as $role => $cfg) {
		if (empty($cfg['capcode']) || !is_array($cfg['capcode']) || empty($cfg['capcode']['name'])) {
			continue;
		}
		$color = (isset($cfg['capcode']['color']) && roleColorOK($cfg['capcode']['color'])) ? $cfg['capcode']['color'] : 'red';
		$found = false;
		foreach ($list as $k => $c) {
			if ($c['name'] === $cfg['capcode']['name'] && $c['color'] === $color) {
				$list[$k]['roles'][] = intval($role);
				$found = true;
				break;
			}
		}
		if (!$found) {
			$list[] = array('id' => $next++, 'name' => (string)$cfg['capcode']['name'], 'color' => $color, 'roles' => array(intval($role)));
		}
	}
	return array('list' => $list, 'next' => $next);
}

function capcodesLoad($force = false) {
	static $cache = null;
	if ($cache !== null && !$force) {
		return $cache;
	}
	$data = storeJsonGet('capcodes', null);
	if (!is_array($data) || !isset($data['list']) || !is_array($data['list'])) {
		$data = capcodesDefaults();
	}
	$cache = $data;
	return $cache;
}

function capcodesSave($data) {
	$ok = storeJsonSet('capcodes', $data, JSON_UNESCAPED_UNICODE);
	capcodesLoad(true);
	return $ok;
}

function capcodeByID($id) {
	$data = capcodesLoad();
	foreach ($data['list'] as $c) {
		if (intval($c['id']) === intval($id)) {
			return $c;
		}
	}
	return null;
}

// the roles that can be given a capcode: every role that can post (Janitors cannot)
function capcodeRoles() {
	$out = array();
	foreach (roleConfig() as $role => $cfg) {
		if ($role !== SCHAN_JANITOR) {
			$out[intval($role)] = $cfg['label'];
		}
	}
	return $out;
}

// the capcodes this role may use
function capcodesForRole($role) {
	$out = array();
	$data = capcodesLoad();
	foreach ($data['list'] as $c) {
		if (in_array(intval($role), array_map('intval', (array)$c['roles']), true)) {
			$out[] = $c;
		}
	}
	return $out;
}

function capcodeHTML($c) {
	$color = roleColorOK($c['color']) ? $c['color'] : 'red';
	return ' <span style="color: ' . $color . ';">## ' . htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') . '</span>';
}

// the capcode HTML a staff post gets: '' when none was picked or the role may not use the one that was
function capcodeFromPost($account) {
	if (!isset($_POST['capcode']) || !is_string($_POST['capcode']) || $_POST['capcode'] === '') {
		return '';
	}
	foreach (capcodesForRole(roleOf($account)) as $c) {
		if ((string)$c['id'] === $_POST['capcode']) {
			return capcodeHTML($c);
		}
	}
	return '';
}

// the Capcode dropdown of the staff post form, '' if the role has no capcode to pick
function capcodeSelectHTML($account) {
	$caps = capcodesForRole(roleOf($account));
	if (empty($caps)) {
		return '';
	}
	$options = '<option value="">' . htmlspecialchars(__('None'), ENT_QUOTES, 'UTF-8') . '</option>';
	foreach ($caps as $c) {
		$color = roleColorOK($c['color']) ? $c['color'] : 'red';
		$options .= '<option value="' . intval($c['id']) . '" style="color: ' . $color . ';">## ' . htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') . '</option>';
	}
	return schanTemplate('mod/capcodes/capcode_select', array('txt_capcode' => htmlspecialchars(__('Capcode'), ENT_QUOTES, 'UTF-8'), 'options' => $options));
}

// ---- the staff panel page ----

function capcodeColorValue($c) {
	return preg_match('/^#[0-9a-fA-F]{6}$/', (string)$c) ? strtolower($c) : '#ff0000';
}

function manageCapcodesForm($c) {
	$boxes = '';
	$have = isset($c['roles']) ? array_map('intval', $c['roles']) : array();
	foreach (capcodeRoles() as $role => $label) {
		$boxes .= schanTemplate('mod/capcodes/capcode_role_box', array(
			'role' => $role,
			'label' => htmlspecialchars($label, ENT_QUOTES, 'UTF-8'),
			'checked' => in_array($role, $have, true) ? ' checked' : '',
		));
	}
	$new = empty($c['id']);
	return schanTemplate('mod/capcodes/capcode_form', array(
		'id' => $new ? 0 : intval($c['id']),
		'txt_header' => $new ? __('Add a capcode') : __('Edit capcode'),
		'txt_name' => __('Name'),
		'txt_color' => __('Colour'),
		'txt_color_hint' => __('Any hex value (#ff8800) or colour name.'),
		'txt_roles' => __('Roles that can use it'),
		'txt_submit' => __('Save'),
		'v_name' => htmlspecialchars(isset($c['name']) ? $c['name'] : '', ENT_QUOTES, 'UTF-8'),
		'v_color' => htmlspecialchars(isset($c['color']) ? $c['color'] : '#ff0000', ENT_QUOTES, 'UTF-8'),
		'v_color_picker' => capcodeColorValue(isset($c['color']) ? $c['color'] : ''),
		'role_boxes' => $boxes,
	));
}

function manageCapcodesTable() {
	$data = capcodesLoad();
	if (empty($data['list'])) {
		return '<p><small>' . __('No capcodes yet. Staff posts have no capcode.') . '</small></p>';
	}
	$labels = capcodeRoles();
	$rows = '';
	foreach ($data['list'] as $c) {
		$names = array();
		foreach ((array)$c['roles'] as $r) {
			if (isset($labels[intval($r)])) {
				$names[] = $labels[intval($r)];
			}
		}
		$rows .= schanTemplate('mod/capcodes/capcode_row', array(
			'id' => intval($c['id']),
			'preview' => trim(capcodeHTML($c)),
			'color' => htmlspecialchars($c['color'], ENT_QUOTES, 'UTF-8'),
			'roles' => htmlspecialchars(implode(', ', $names), ENT_QUOTES, 'UTF-8'),
			'txt_edit' => __('Edit'),
			'txt_delete' => __('Delete'),
			'txt_confirm' => htmlspecialchars(json_encode(__('Delete this capcode?')), ENT_QUOTES, 'UTF-8'),
		));
	}
	return schanTemplate('mod/capcodes/capcode_table', array(
		'txt_capcode' => __('Capcode'), 'txt_color' => __('Colour'), 'txt_roles' => __('Roles'), 'rows' => $rows,
	));
}

// ?capcodes[=id], handles a save or delete and returns the page
function handleCapcodesManage() {
	global $account;
	if (!isset($account['role']) || $account['role'] != SCHAN_SUPER_ADMINISTRATOR) {
		fancyDie(__('Access denied'));
	}
	$notes = '';
	$edit_id = isset($_GET['capcodes']) ? intval($_GET['capcodes']) : 0;
	$form = null;

	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['capcode_action']) && is_string($_POST['capcode_action'])) {
		$data = capcodesLoad();
		$id = isset($_POST['capcode_id']) ? intval($_POST['capcode_id']) : 0;
		if ($_POST['capcode_action'] === 'delete') {
			$old = capcodeByID($id);
			if ($old === null) {
				$notes .= manageInfo(__('That capcode does not exist.'));
			} else {
				$data['list'] = array_values(array_filter($data['list'], function ($c) use ($id) {
					return intval($c['id']) !== $id;
				}));
				capcodesSave($data);
				manageLogAction(sprintf(__('Deleted capcode %s'), htmlentities($old['name'])));
				$notes .= manageInfo(__('Capcode deleted.'));
			}
			$edit_id = 0;
		} elseif ($_POST['capcode_action'] === 'save') {
			$name = trim(isset($_POST['capcode_name']) ? (string)$_POST['capcode_name'] : '');
			$color = trim(isset($_POST['capcode_color']) ? (string)$_POST['capcode_color'] : '');
			$valid = array_keys(capcodeRoles());
			$roles = array();
			if (isset($_POST['capcode_roles']) && is_array($_POST['capcode_roles'])) {
				foreach ($_POST['capcode_roles'] as $r) {
					if (in_array(intval($r), $valid, true)) {
						$roles[] = intval($r);
					}
				}
			}
			$roles = array_values(array_unique($roles));
			$form = array('id' => $id, 'name' => $name, 'color' => $color, 'roles' => $roles);
			$name_len = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
			if ($name === '' || $name_len > 30) {
				$notes .= manageInfo(__('The name must be 1 to 30 characters.'));
			} elseif (!roleColorOK($color)) {
				$notes .= manageInfo(__('That is not a valid colour. Use a hex value like #ff8800 or a colour name.'));
			} elseif ($id > 0 && capcodeByID($id) === null) {
				$notes .= manageInfo(__('That capcode does not exist.'));
			} else {
				$entry = array('id' => $id, 'name' => $name, 'color' => $color, 'roles' => $roles);
				if ($id > 0) {
					foreach ($data['list'] as $k => $c) {
						if (intval($c['id']) === $id) {
							$data['list'][$k] = $entry;
						}
					}
				} else {
					$next = isset($data['next']) ? max(1, intval($data['next'])) : 1;
					foreach ($data['list'] as $c) {
						$next = max($next, intval($c['id']) + 1);
					}
					$entry['id'] = $next;
					$data['list'][] = $entry;
					$data['next'] = $next + 1;
				}
				if (capcodesSave($data)) {
					manageLogAction(sprintf(__('Saved capcode %s'), htmlentities($name)));
					$notes .= manageInfo(__('Capcode saved.'));
					$form = null;
					$edit_id = 0;
				} else {
					$notes .= manageInfo(__('The setting could not be saved.'));
				}
			}
		}
	}

	if ($form === null) {
		$form = $edit_id > 0 ? capcodeByID($edit_id) : null;
		if ($form === null) {
			$form = array('id' => 0, 'name' => '', 'color' => '#ff0000', 'roles' => array());
		}
	}
	return $notes . manageCapcodesForm($form) . ($edit_id > 0 ? '' : manageCapcodesTable());
}
