<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the folder rights of includes/authentication.php over folders and
 * rights held in arrays, beside the walk that asked the database for each
 * folder and level, and counts what each asks. Prints the outcomes as JSON
 * after @@RESULT@@.
 *
 * Not a test file: tests/folder_rights_read_once_test.php runs it as a process
 * of its own, because it declares its own database helpers.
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
date_default_timezone_set('UTC');

$today = date('Y-m-d');
$ended = date('Y-m-d', strtotime($today . ' -1 day'));
$later = date('Y-m-d', strtotime($today . ' +1 day'));

// folder id => array(parent, access type). 1 is the root; 2 to 6 hold one type
// each and 12 to 16, below them, take theirs; 20 has a parent that is gone; 90
// is the Recycle Bin with 91 and, below it, 92; 30 has no parent stored.
$GLOBALS['run_folders'] = array(
	1 => array(0, 'public'),
	2 => array(1, 'public'), 3 => array(1, 'guest'), 4 => array(1, 'private'), 5 => array(1, 'registration'), 6 => array(1, 'membership'),
	12 => array(2, ''), 13 => array(3, ''), 14 => array(4, ''), 15 => array(5, ''), 16 => array(6, ''),
	17 => array(14, 'private'), 18 => array(17, ''),
	20 => array(500, 'private'), 21 => array(20, ''),
	30 => array(null, 'private'), 31 => array(30, 'membership'),
	90 => array(1, 'private'), 91 => array(90, 'private'), 92 => array(91, ''),
);

// Rows of aclfolder: user, folder, rights, last day. Users 1 to 3 are staff.
// User 20 holds two rows for one folder, the first of them counts.
$GLOBALS['run_rights'] = array(
	array(10, 1, 2, '0000-00-00'),
	array(11, 4, 1, '0000-00-00'), array(11, 6, 2, '0000-00-00'), array(11, 91, 1, '0000-00-00'),
	array(12, 17, 1, $ended), array(12, 4, 1, $later), array(12, 91, 2, '0000-00-00'),
	array(13, 17, 1, $ended), array(13, 14, 1, $ended), array(13, 20, 1, $today),
	array(14, 18, 0, '0000-00-00'), array(14, 17, null, '0000-00-00'), array(14, 1, 1, '0000-00-00'),
	array(15, 500, 2, '0000-00-00'), array(15, 30, 1, '0000-00-00'),
	array(16, 0, 2, '0000-00-00'),
	array(17, 18, 2, '0000-00-00'), array(17, 31, 1, $ended),
	array(20, 14, 1, $ended), array(20, 14, 2, '0000-00-00'), array(20, 6, 2, '0000-00-00'), array(20, 6, 1, $ended),
);

$GLOBALS['run_queries'] = array();

function escape($value)
{
	return addslashes((string) $value);
}

// The number a text starts with, as the database compares it with an id.
function run_number($text)
{
	return (int) (float) $text;
}

function run_rows($sql)
{
	$GLOBALS['run_queries'][] = $sql;

	if (preg_match('/^SELECT folder_id, folder_parent(, folder_access_control_type)? FROM folder$/', $sql, $match)) {
		$rows = array();

		foreach ($GLOBALS['run_folders'] as $id => $folder) {
			// The access type's reader (its query names the type) looks the
			// parent up as a key, which PHP 8.6 deprecates for null.
			$parent = (($folder[0] === null) && !isset($match[1])) ? null : (string) $folder[0];
			$rows[] = array('folder_id' => (string) $id, 'folder_parent' => $parent, 'folder_access_control_type' => $folder[1]);
		}

		return $rows;
	}

	if (preg_match("/^SELECT folder_parent (?:AS parent_folder_id )?FROM folder WHERE folder_id = '([^']*)'$/", $sql, $match)) {
		$id = run_number($match[1]);

		return isset($GLOBALS['run_folders'][$id]) ? array(array('folder_parent' => $GLOBALS['run_folders'][$id][0])) : array();
	}

	if (!preg_match("/aclfolder_user = '(\d+)'(?:.*aclfolder_folder = '([^']*)')?/s", $sql, $match)) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	$rows = array();

	foreach ($GLOBALS['run_rights'] as $right) {
		if (($right[0] === (int) $match[1]) && (!isset($match[2]) || ($right[1] === run_number($match[2])))) {
			$rows[] = array(
				'aclfolder_folder' => (string) $right[1],
				'rights'           => ($right[2] === null) ? null : (string) $right[2],
				'expiration_date'  => $right[3],
				'parent_folder_id' => isset($GLOBALS['run_folders'][$right[1]]) ? $GLOBALS['run_folders'][$right[1]][0] : null,
			);
		}
	}

	return $rows;
}

function db_items($sql)
{
	return run_rows($sql);
}

function db_item($sql)
{
	$rows = run_rows($sql);

	return $rows ? $rows[0] : null;
}

function db_value($sql)
{
	$rows = run_rows($sql);

	return $rows ? reset($rows[0]) : null;
}

// A statement as the helpers of includes/fn/core.php run it: the reading is
// told of it, then the rows change.
function run_write($sql, $change)
{
	pg_folder_rights_drop($sql);
	$change();
}

function waf_config_row()
{
	return array('recycle_folder_id' => '90');
}

require_once(dirname(dirname(__DIR__)) . '/pinegrap/includes/authentication.php');

// ─── The walk by folder and level ────────────────────────────────────────────

function walk_row($folder_id, $user_id)
{
	return db_item("SELECT aclfolder_rights FROM aclfolder WHERE (aclfolder.aclfolder_user = '" . (int) $user_id . "') AND (aclfolder.aclfolder_folder = '" . escape($folder_id) . "')");
}

function walk_parent($folder_id, $row)
{
	$parent = isset($row['parent_folder_id']) ? $row['parent_folder_id'] : '';

	return ($parent == '') ? db_value("SELECT folder_parent AS parent_folder_id FROM folder WHERE folder_id = '" . escape($folder_id) . "'") : $parent;
}

function walk_edit($folder_id, $user_id, $role)
{
	if ($role < 3) {
		return true;
	}

	$row = walk_row($folder_id, $user_id);

	if (isset($row['rights']) && ($row['rights'] == 2)) {
		return true;
	}

	$parent = walk_parent($folder_id, $row);

	return ($parent != 0) ? walk_edit($parent, $user_id, $role) : false;
}

function walk_private($folder_id, $user_id, $role, $asked = null)
{
	$asked = ($asked === null) ? $folder_id : $asked;
	$result = array('access' => ($role < 3), 'expired' => false);

	if ($role < 3) {
		return $result;
	}

	$row = walk_row($folder_id, $user_id);
	$rights = isset($row['rights']) ? $row['rights'] : '';

	if ($rights == 2) {
		$result['access'] = true;
	} elseif (($rights == 1) && !pg_folder_binned($asked)) {
		$ended = ($row['expiration_date'] != '0000-00-00') && ($row['expiration_date'] < date('Y-m-d'));
		$result[$ended ? 'expired' : 'access'] = true;
	}

	if (!$result['access'] && (($parent = walk_parent($folder_id, $row)) != 0)) {
		$above = walk_private($parent, $user_id, $role, $asked);
		$result = array('access' => $above['access'], 'expired' => !$above['access'] && ($result['expired'] || $above['expired']));
	}

	return $result;
}

function walk_view($folder_id, $person, $always)
{
	$in = $person['signed_in'];

	if ($in && ($person['role'] < 3)) {
		return true;
	}

	switch (get_access_control_type($folder_id)) {
		case 'public':
			return true;
		case 'private':
			return $in && walk_private($folder_id, $person['id'], $person['role'])['access'];
		case 'guest':
			return $always || $in || $person['guest'];
		case 'registration':
			return $always || $in;
		case 'membership':
			return $in && ($person['member'] || walk_edit($folder_id, $person['id'], $person['role']));
	}

	return false;
}

// Every person, folder and question; what the two answer differently.
function run_compare($name, &$result)
{
	$folders = array_merge(array_keys($GLOBALS['run_folders']), array(0, 500, 999, '4', '17 or 1', 'abc', '', '-4', ' 14'));
	$people = array(
		array('signed_in' => false, 'id' => 0, 'role' => 3, 'member' => false, 'guest' => false),
		array('signed_in' => false, 'id' => 0, 'role' => 3, 'member' => false, 'guest' => true),
		array('signed_in' => true, 'id' => 11, 'role' => 3, 'member' => true, 'guest' => false),
	);

	foreach (array(1 => 0, 2 => 1, 3 => 2, 10 => 3, 11 => 3, 12 => 3, 13 => 3, 14 => 3, 15 => 3, 16 => 3, 17 => 3, 18 => 3, 20 => 3) as $id => $role) {
		$people[] = array('signed_in' => true, 'id' => $id, 'role' => $role, 'member' => false, 'guest' => false);
	}

	$wrong = array();
	$opened = 0;

	foreach ($people as $person) {
		foreach ($folders as $folder) {
			$old = array(
				walk_edit($folder, $person['id'], $person['role']),
				walk_private($folder, $person['id'], $person['role']),
				walk_view($folder, $person, false),
				walk_view($folder, $person, true),
			);
			$new = array(
				pg_folder_edit_access($folder, $person['id'], $person['role']),
				pg_folder_private_access($folder, $person['id'], $person['role']),
				pg_folder_view_access($folder, $person, false),
				pg_folder_view_access($folder, $person, true),
			);

			$opened += count(array_filter(array($old[0], $old[1]['access'], $old[2], $old[3])));

			if ($old !== $new) {
				$wrong[] = json_encode(array($person['id'], $person['role'], $folder, $old, $new));
			}
		}
	}

	$result['compare'][$name] = array('wrong' => $wrong, 'opened' => $opened, 'asked' => 4 * count($people) * count($folders));
}

$result = array();

run_compare('as they stand', $result);

// Rights and folders written in the middle of the request.
run_write("UPDATE aclfolder SET aclfolder_rights = 0 WHERE aclfolder_user = '10'", function () { $GLOBALS['run_rights'][0][2] = 0; });
run_compare('a right taken away', $result);

run_write("INSERT INTO aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights) VALUES ('18', '4', '2')", function () { $GLOBALS['run_rights'][] = array(18, 4, 2, '0000-00-00'); });
run_compare('a right given', $result);

run_write("UPDATE `folder` SET folder_parent = '2' WHERE folder_id = '17'", function () { $GLOBALS['run_folders'][17][0] = 2; });
run_compare('a folder moved', $result);

run_write("DELETE FROM folder WHERE folder_id = '14'", function () { unset($GLOBALS['run_folders'][14]); });
run_compare('a folder deleted', $result);

run_write("INSERT INTO folder (folder_name, folder_parent) VALUES ('New', '6')", function () { $GLOBALS['run_folders'][40] = array(6, ''); });
$result['new folder'] = array(pg_folder_edit_access(40, 11, 3), pg_folder_edit_access(40, 12, 3));

// What is asked for sixty rows of a list over three folders, by two users.
$GLOBALS['run_folders'][14] = array(4, '');
$GLOBALS['run_folders'][17] = array(14, 'private');
usleep((int) (PG_FOLDER_RIGHTS_SECONDS * 1000000) + 50000);
$GLOBALS['run_queries'] = array();

for ($row = 0; $row < 60; $row++) {
	pg_folder_edit_access(array(18, 92, 13)[$row % 3], 11, 3);
	pg_folder_private_access(array(18, 92, 13)[$row % 3], 12, 3);
}

$result['list'] = $GLOBALS['run_queries'];

// Nobody's row, staff, and a right on the folder itself need no folders read.
usleep((int) (PG_FOLDER_RIGHTS_SECONDS * 1000000) + 50000);
$GLOBALS['run_queries'] = array();
pg_folder_edit_access(18, 1, 0);
$result['staff'] = count($GLOBALS['run_queries']);
pg_folder_edit_access(18, 999, 3);
$result['no rows'] = count($GLOBALS['run_queries']);
pg_folder_edit_access(6, 11, 3);
$result['own right'] = count($GLOBALS['run_queries']);

// A right taken away by another request is seen once the reading is old.
$result['before'] = pg_folder_edit_access(16, 11, 3);
$GLOBALS['run_rights'][2][2] = 0;
usleep((int) (PG_FOLDER_RIGHTS_SECONDS * 1000000) + 50000);
$result['after a wait'] = pg_folder_edit_access(16, 11, 3);

// A loop ends the way up; a right inside it still counts.
$GLOBALS['run_folders'][50] = array(52, 'private');
$GLOBALS['run_folders'][51] = array(50, 'private');
$GLOBALS['run_folders'][52] = array(51, 'private');
$GLOBALS['run_rights'][] = array(19, 50, 1, $ended);
$GLOBALS['run_rights'][] = array(21, 51, 2, '0000-00-00');
run_write('UPDATE folder SET folder_parent = 52 WHERE folder_id = 50', function () {});
$result['loop'] = array(pg_folder_edit_access(52, 19, 3), pg_folder_private_access(52, 19, 3), pg_folder_edit_access(50, 21, 3));

// More users than are held.
$held = array();
for ($user = 1000; $user < 1000 + (2 * PG_FOLDER_RIGHTS_USERS); $user++) {
	pg_folder_edit_access(18, $user, 3);
	$held[] = count(pg_folder_rights_kept()['rights']);
}
$result['held'] = max($held);

// Which statements drop the reading.
$result['drops'] = array();
foreach (array(
	'SELECT folder_id FROM folder', '(SELECT 1 FROM folder) UNION (SELECT 2)', 'SHOW COLUMNS FROM aclfolder',
	"UPDATE page SET page_folder = '4'", 'INSERT INTO log (log_description) VALUES (1)',
	"  UPDATE folder SET folder_parent = '1'", 'insert ignore into `aclfolder` values (1)', "REPLACE INTO aclfolder VALUES (1)",
	'DELETE aclfolder FROM aclfolder LEFT JOIN user ON 1', 'TRUNCATE TABLE folder', 'ROLLBACK', "SELECT GET_LOCK('a', 5)",
) as $sql) {
	pg_folder_rights_of(11);
	pg_folder_rights_drop($sql);
	$result['drops'][$sql] = (pg_folder_rights_kept()['rights'] === array());
}

echo '@@RESULT@@' . json_encode($result);
