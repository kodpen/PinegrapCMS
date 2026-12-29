<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real doors that write a folder right (the File Manager's access
 * dialog, the user form, a form, an order) over folder rights held in an
 * array, on folders with and without a record. Prints what each leaves as
 * JSON after @@RESULT@@.
 *
 * Not a test file: tests/left_folder_rights_test.php runs it as a process of
 * its own, because it declares its own database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_PRIVATE_FOLDER_ID', 70);
define('USER_LOGGED_IN', true);
define('USER_ID', 2);
define('USER_ROLE', 2);
define('CALENDARS', false);
define('ADS', false);

$_SESSION = array('sessionusername' => 'someone');

class db
{
	public static $con = null;
}

class left_rights_answer extends Exception
{
}

// Folder 6 is an ordinary private one, 40 the Workspace's, 41 the notes'. 70
// is a deleted note's with files, 71 one with none, 74 one in the bin (9), 62
// a deleted channel's, 60 a live channel's.
$GLOBALS['left_rights_folders'] = array(1 => 0, 9 => 1, 6 => 1, 40 => 1, 41 => 40, 60 => 40, 62 => 40, 70 => 41, 71 => 41, 74 => 9);

// '<user> <folder>' => array(rights, end date). User 4 wrote the notes.
$GLOBALS['left_rights'] = array();

function left_rights_start()
{
	$GLOBALS['left_rights'] = array('4 70' => array(1, '9999-12-31'), '4 71' => array(1, '9999-12-31'), '4 74' => array(1, '9999-12-31'));
	$GLOBALS['left_rights_types'] = 0;
}

// What user 7 holds, and the author's rows when one is not as it was.
function left_rights_now($user = 7)
{
	$out = array();

	foreach ($GLOBALS['left_rights'] as $key => $row) {
		list($who, $folder) = explode(' ', $key);

		if (((int) $who === $user) && ($row[0] > 0)) {
			$out[$folder] = $row[0] . ' ' . str_replace('0000-00-00', '', $row[1]);
		}
	}

	ksort($out);

	return $out;
}

function left_rights_query($sql, $values = array())
{
	foreach ($values as $value) {
		$sql = preg_replace('/\?/', "'" . $value . "'", $sql, 1);
	}

	$sql = trim(preg_replace('/\s+/', ' ', $sql));

	if (preg_match('/^INSERT INTO aclfolder \(.*?\) VALUES (.*)$/', $sql, $m)) {
		preg_match_all("/\( ?'(\d+)', ?'(\d+)', ?'(\d)'(?:, ?'([\d-]*)')? ?\)/", $m[1], $rows, PREG_SET_ORDER);

		foreach ($rows as $m) {
			$GLOBALS['left_rights'][$m[1] . ' ' . $m[2]] = array((int) $m[3], ($m[4] ?? '') ?: '0000-00-00');
		}

		return array();
	}

	if (strpos($sql, 'UPDATE folder ') === 0) {
		$GLOBALS['left_rights_types']++;

		return array();
	}

	if ((strpos($sql, 'aclfolder') !== false) && preg_match("/aclfolder_user = '(\d+)'/", $sql, $user)) {
		$rows = array();

		foreach ($GLOBALS['left_rights'] as $key => $row) {
			list($who, $folder) = explode(' ', $key);

			if (($who !== $user[1])
				|| (preg_match("/aclfolder_folder = '(\d+)'/", $sql, $m) && ($m[1] !== $folder))
				|| (preg_match('/aclfolder_folder NOT IN \(([\d,]+)\)/', $sql, $m) && in_array($folder, explode(',', $m[1]), true))
				|| (preg_match('/aclfolder_folder IN \(([\d,]+)\)/', $sql, $m) && !in_array($folder, explode(',', $m[1]), true))
				|| ((strpos($sql, "expiration_date = '9999-12-31'") !== false) && (($row[0] !== 1) || ($row[1] !== '9999-12-31')))
				|| ((strpos($sql, "expiration_date <> '9999-12-31'") !== false) && ($row[1] === '9999-12-31'))) {
				continue;
			}

			$rows[$key] = array('aclfolder_folder' => $folder, 'aclfolder_rights' => (string) $row[0], 'rights' => (string) $row[0], 'expiration_date' => $row[1]);
		}

		if (strpos($sql, 'DELETE') === 0) {
			$GLOBALS['left_rights'] = array_diff_key($GLOBALS['left_rights'], $rows);
		} elseif (preg_match("/^UPDATE aclfolder SET aclfolder_rights = '(\d)', expiration_date = '([\d-]*)'/", $sql, $m)) {
			foreach ($rows as $key => $row) {
				$GLOBALS['left_rights'][$key] = array((int) $m[1], $m[2] ?: '0000-00-00');
			}
		} elseif (strpos($sql, 'SELECT COUNT(*)') === 0) {
			return array(array(count($rows)));
		} elseif (preg_match("/^UPDATE aclfolder SET expiration_date = '([\d-]*)'/", $sql, $m)) {
			foreach ($rows as $key => $row) {
				$GLOBALS['left_rights'][$key][1] = $m[1];
			}
		} elseif (preg_match("/^UPDATE aclfolder SET aclfolder_rights = '([01])'(?:, expiration_date = '([\d-]*)')?/", $sql, $m)) {
			foreach ($rows as $key => $row) {
				$GLOBALS['left_rights'][$key] = array((int) $m[1], $m[2] ?? $row[1]);
			}
		}

		return array_values($rows);
	}

	// The end dates the access dialog compares with.
	if (preg_match("/^SELECT aclfolder_user, expiration_date FROM aclfolder WHERE aclfolder_folder = '(\d+)' AND aclfolder_rights = 1/", $sql, $m)) {
		$rows = array();

		foreach ($GLOBALS['left_rights'] as $key => $row) {
			list($who, $folder) = explode(' ', $key);

			if (($folder === $m[1]) && ($row[0] === 1)) {
				$rows[] = array('aclfolder_user' => $who, 'expiration_date' => $row[1]);
			}
		}

		return $rows;
	}

	if (preg_match('/^SELECT folder_id FROM (ws_channels|ws_notes) WHERE folder_id IN \(([\d,]+)\)/', $sql, $m)) {
		return (($m[1] === 'ws_channels') && in_array('60', explode(',', $m[2]), true)) ? array(array('folder_id' => '60')) : array();
	}

	if (strpos($sql, 'SELECT aclfolder_folder, aclfolder_user FROM aclfolder') === 0) {
		preg_match('/IN \(([\d,]+)\)/', $sql, $m);
		$rows = array();

		foreach ($GLOBALS['left_rights'] as $key => $row) {
			list($who, $folder) = explode(' ', $key);

			if (in_array($folder, explode(',', $m[1]), true) && ($row[0] > 0) && ($row[1] === '9999-12-31')) {
				$rows[] = array('aclfolder_folder' => $folder, 'aclfolder_user' => $who);
			}
		}

		return $rows;
	}

	if (strpos($sql, 'FROM recycle_bin') !== false) {
		return array(array('item_type' => 'folder', 'item_id' => '74', 'original_parent_id' => '41'));
	}

	if (preg_match("/FROM folder WHERE folder_id = '(\d+)'/", $sql, $m)) {
		return array(array('folder_id' => $m[1], 'folder_name' => 'Folder ' . $m[1]));
	}

	if (preg_match('/^SELECT .*FROM folder\b/', $sql)) {
		$rows = array();

		foreach ($GLOBALS['left_rights_folders'] as $id => $parent) {
			$rows[] = array('folder_id' => (string) $id, 'folder_name' => 'Folder ' . $id, 'folder_parent' => (string) $parent, 'folder_access_control_type' => 'private');
		}

		return $rows;
	}

	// The basic users among the accounts a dialog names.
	if (strpos($sql, "SELECT user_id FROM user WHERE (user_role = '3')") === 0) {
		return array(array('user_id' => '7'));
	}

	return array();
}

function db_q($sql, $values = array())
{
	return new ArrayIterator(left_rights_query($sql, $values));
}

function left_rights_fetch($result)
{
	$row = $result->current();
	$result->next();

	return $row;
}

function db($sql) { left_rights_query($sql); return true; }
function db_items($sql) { return left_rights_query($sql); }
function db_item($sql) { return left_rights_query($sql)[0] ?? null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, left_rights_query($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function e($value) { return addslashes((string) $value); }
function escape($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function log_activity($text) {}
function pg_audit_fetch($table, $id = 0) { return array(); }
function pg_audit_record($action, $table, $id, $before = array()) { return true; }
function output_error($text) { throw new Exception($text); }
function respond($answer) { throw new left_rights_answer($answer['status'] . (($answer['status'] === 'error') ? ': ' . $answer['message'] : '')); }
function waf_config_row() { return array('recycle_folder_id' => 9, 'ws_folder_id' => 40, 'ws_notes_folder_id' => 41); }
function pg_folder_hidden($id, $person = null) { return false; }
function pg_folder_rooms() { return array(); }
function pg_folders_hidden_ids($person = null) { return $GLOBALS['left_rights_hidden'] ?? array(); }
function pg_recycle_bin_folder_ids() { return array(9, 74); }
function pg_cloudflare_note_files() {}
function pg_explorer_own_name($name, $id) { return $name; }
function pg_common_region_not_converted_sql() { return '1 = 1'; }
function pg_save_shared_component_grants() {}
function prepare_form_data_for_input($value, $type) { return $value; }
function initialize_timezone() {}
function pg_cf_private_expiry_date($today, $days) { return date('Y-m-d', strtotime($today . ' +' . (int) $days . ' day')); }

require PG_FUNCTIONS_DIR . '/includes/authentication.php';

// These read their rows through the helpers above.
foreach (array('fn/file_open', 'fn/file_copy_gate', 'fn/folder_right_write', 'forms/user_form', 'explorer/handle_folder_access', 'fn/form_gives', 'fn/order_completion') as $name) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $name . '.php');
	$source = str_replace('@mysqli_query(db::$con, ', 'db_q(', $source);
	$source = str_replace('mysqli_query(db::$con, ', 'db_q(', $source);
	$source = preg_replace('/mysqli_fetch_(assoc|array)\(/', 'left_rights_fetch(', $source);
	$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_right_write.php');", '', $source);
	$source = str_replace('mysqli_affected_rows(db::$con)', '1', $source);
	$source = str_replace('return pg_load_user_row(', 'return left_rights_account(', str_replace('? pg_load_user_row(', '? left_rights_account(', $source));

	eval('?>' . $source);
}

// What the access dialog of folder 6 answers, how often it wrote the folder's
// row, and what user 7 holds after it, who had a view right before.
function left_rights_dialog($request, $person)
{
	left_rights_start();
	$GLOBALS['left_rights']['7 6'] = array(1, '2099-01-01');

	try {
		pg_explorer_handle_folder_access_set('explorer_folder_access_set', $request + array('item_folder_id' => 6), $person);
	} catch (left_rights_answer $answer) {
		return array($answer->getMessage(), $GLOBALS['left_rights_types'], left_rights_now()[6] ?? '');
	}
}

// 1 an administrator, 2 a manager, 4 a manager who wrote the notes.
function left_rights_account($id)
{
	$roles = array(1 => 0, 2 => 2, 4 => 2, 7 => 3);

	return isset($roles[$id]) ? array('id' => $id, 'role' => $roles[$id], 'member_id' => '', 'manage_workspace' => 0) : null;
}

$people = array('administrator' => array('id' => 1, 'role' => 0), 'manager' => array('id' => 2, 'role' => 2), 'author' => array('id' => 4, 'role' => 2));
$out = array();

foreach ($people as $who => $person) {
	left_rights_start();
	$out['refused'][$who] = pg_folders_right_refused_ids(array(6, 60, 62, 70, 71, 74), $person);
	$out['move'][$who] = array_values(array_filter(array(6, 60, 62, 70, 71, 74), function ($folder) use ($person) {
		return pg_folder_left_refused($folder, $person);
	}));

	// The access dialog: a right given, then the access type alone.
	foreach (array(6, 60, 62, 70, 71, 74) as $folder) {
		left_rights_start();

		foreach (array(array('user_rights' => array(array('user_id' => 7, 'rights' => 1, 'expiration_date' => '2099-01-01'))), array('access_control_type' => 'public')) as $request) {
			try {
				pg_explorer_handle_folder_access_set('explorer_folder_access_set', $request + array('item_folder_id' => $folder), $person);
			} catch (left_rights_answer $answer) {
				$out['dialog'][$who][$folder][] = $answer->getMessage();
			}
		}

		$out['dialog'][$who][$folder][] = left_rights_now();
		$out['dialog'][$who][$folder][] = $GLOBALS['left_rights_types'];
	}

	// The user form of user 7, who holds an edit right on the note's folder.
	left_rights_start();
	$GLOBALS['left_rights']['7 70'] = array(2, '0000-00-00');
	$GLOBALS['left_rights']['7 74'] = array(1, '2099-01-01');
	$post = array('view_6' => '1', 'view_60' => '1', 'view_62' => '1', 'view_62_expiration_date' => '2099-12-31', 'view_70' => '1');
	$out['form_told'][$who] = array(
		pg_user_form_rights_left_out(7, 3, $post, $person),
		pg_user_form_rights_left_out(7, 3, array('view_6' => '1', 'edit_70' => '1'), $person),
		pg_user_form_rights_left_out(7, 2, $post, $person));
	pg_user_form_save_access(7, 3, $post, true, $person);
	$out['form'][$who] = left_rights_now();

	// A new account.
	left_rights_start();
	pg_user_form_save_access(7, 3, $post, false, $person);
	$out['form_new'][$who] = left_rights_now();

	// The author's own account, saved with no folder ticked.
	left_rights_start();
	pg_user_form_save_access(4, 3, array(), true, $person);
	$out['form_author'][$who] = left_rights_now(4);
}

// The same save by an administrator the File Manager keeps folders 6 and 60 from.
$GLOBALS['left_rights_hidden'] = array(6, 60);
left_rights_start();
$GLOBALS['left_rights']['7 60'] = array(2, '0000-00-00');
$out['form_told']['hidden'] = pg_user_form_rights_left_out(7, 3, array('view_6' => '1'), $people['administrator']);
pg_user_form_save_access(7, 3, array('view_6' => '1', 'view_70' => '1'), true, $people['administrator']);
$out['form']['hidden'] = left_rights_now();
$GLOBALS['left_rights_hidden'] = array();

// An end date nobody gives by typing it, on an ordinary folder: the dialog and
// the form, for a new right and for a row that has it already.
foreach (array('new' => null, 'held' => array(1, '9999-12-31')) as $was => $row) {
	foreach (array('9999-12-31', '9999-012-31', '10000-01-01', '9999-12-30') as $end) {
		left_rights_start();
		$GLOBALS['left_rights'] += $row ? array('7 6' => $row) : array();

		try {
			pg_explorer_handle_folder_access_set('explorer_folder_access_set', array('item_folder_id' => 6, 'access_control_type' => 'public',
				'user_rights' => array(array('user_id' => 7, 'rights' => 1, 'expiration_date' => $end))), $people['administrator']);
		} catch (left_rights_answer $answer) {
			$out['typed']['dialog'][$was][$end] = array(strtok($answer->getMessage(), ':'), left_rights_now()[6] ?? '', $GLOBALS['left_rights_types']);
		}

		left_rights_start();
		$GLOBALS['left_rights'] += $row ? array('7 6' => $row) : array();

		try {
			pg_user_form_check_expiry_dates(array('view_6' => '1', 'view_6_expiration_date' => $end), $row ? 7 : 0);
			$out['typed']['form'][$was][$end][] = 'passed';
		} catch (Exception $stopped) {
			$out['typed']['form'][$was][$end][] = $stopped->getMessage();
		}

		pg_user_form_save_access(7, 3, array('view_6' => '1', 'view_6_expiration_date' => $end), (bool) $row, $people['administrator']);
		$out['typed']['form'][$was][$end][] = left_rights_now()[6] ?? '';
	}
}

// A user (role 3) who may edit folder 6 saves its access: every access type
// alone, then with the users' rights beside it, then the rights alone, and a
// manager sends a type that does not exist beside a right.
$editor = array('id' => 7, 'role' => 3);
$rights = array('user_rights' => array(array('user_id' => 7, 'rights' => 2)));

foreach (array('', 'public', 'guest', 'registration', 'membership', 'private') as $access) {
	$out['order']['type'][$access] = left_rights_dialog(array('access_control_type' => $access), $editor);
	$out['order']['both'][$access] = left_rights_dialog(array('access_control_type' => $access) + $rights, $editor);
	$out['order']['manager'][$access] = left_rights_dialog(array('access_control_type' => $access) + $rights, $people['manager']);
}

$out['order']['rights'] = left_rights_dialog($rights, $editor);
$out['order']['none'] = left_rights_dialog(array('user_rights' => array(), 'access_control_type' => 'public'), $editor);
$out['order']['unknown'] = left_rights_dialog(array('access_control_type' => 'secret') + $rights, $people['manager']);

// What a form and an order give, to somebody and to the note's author.
$line = array('grant_private_access' => '1', 'private_days' => '30', 'quantity' => '1', 'send_to_page' => '0');
$form = array('private' => 1, 'private_days' => 30, 'private_start_page_id' => 0);

foreach (array(6, 60, 62, 70, 71, 74) as $folder) {
	foreach (array(7, 4) as $user) {
		left_rights_start();
		pg_form_give_private($form + array('private_folder_id' => $folder), $user);
		$out['gives']['form'][$user][$folder] = left_rights_now($user)[$folder] ?? '';

		left_rights_start();
		pg_order_complete_line_folder_access($line + array('private_folder' => (string) $folder), $user);
		$out['gives']['order'][$user][$folder] = left_rights_now($user)[$folder] ?? '';
	}
}

foreach (array(7, 4) as $user) {
	left_rights_start();
	pg_order_complete_private_access($user);
	$out['gives']['store'][$user] = left_rights_now($user)[70] ?? '';
}

left_rights_start();
$out['taken'] = array(
	pg_order_folder_access_take_back(array($line + array('private_folder' => '70')), 4),
	pg_order_folder_access_profile_ended(4, 70, 1),
	left_rights_now(4)[70] ?? '');

echo '@@RESULT@@' . json_encode($out);
