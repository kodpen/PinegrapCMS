<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real private folder walk of includes/authentication.php, loaded
 * the way get_file.php loads it (without functions.php), over folders and
 * access rows held in arrays. Prints the outcomes as JSON after @@RESULT@@.
 *
 * Not a test file: tests/folder_private_access_test.php runs it as a process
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

// Root 1; Academy 2 below it, Course A 3 below that, Unit 4 below that;
// Course B 5 is a sister of Course A. The Recycle Bin 90 holds Shoot 91, a
// private folder, and Proofs 92 below it.
$GLOBALS['folder_run_parents'] = array(1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 2, 90 => 1, 91 => 90, 92 => 91);
$GLOBALS['folder_run_types'] = array(1 => 'public', 2 => 'private', 3 => 'private', 4 => '', 5 => 'private', 90 => 'private', 91 => 'private', 92 => '');

// folder id => array(rights, expiration date) of user 7.
$GLOBALS['folder_run_acl'] = array();

function escape($value)
{
	return addslashes((string) $value);
}

function db($sql)
{
	throw new Exception('Unexpected query: ' . $sql);
}

function db_item($sql)
{
	if (!preg_match("/aclfolder_user = '(\d+)'.*aclfolder_folder = '(\d+)'/s", $sql, $match)) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	$folder_id = (int) $match[2];

	if (((int) $match[1] !== 7) || !isset($GLOBALS['folder_run_acl'][$folder_id])) {
		return null;
	}

	return array(
		'rights' => (string) $GLOBALS['folder_run_acl'][$folder_id][0],
		'expiration_date' => $GLOBALS['folder_run_acl'][$folder_id][1],
		'parent_folder_id' => (string) $GLOBALS['folder_run_parents'][$folder_id],
	);
}

function db_value($sql)
{
	if (!preg_match("/SELECT folder_parent .*folder_id = '(\d+)'/s", $sql, $match)) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	return (string) $GLOBALS['folder_run_parents'][(int) $match[1]];
}

function db_items($sql)
{
	if (strpos($sql, 'folder_access_control_type') === false) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	$rows = array();

	foreach ($GLOBALS['folder_run_parents'] as $id => $parent) {
		$rows[] = array('folder_id' => (string) $id, 'folder_parent' => (string) $parent, 'folder_access_control_type' => $GLOBALS['folder_run_types'][$id]);
	}

	return $rows;
}

// The configuration row pg_folder_access_tree() reads the bin's id from.
function waf_config_row()
{
	return array('recycle_folder_id' => '90');
}

define('USER_LOGGED_IN', true);
define('USER_ID', 7);
define('USER_ROLE', 3);

require_once(dirname(dirname(__DIR__)) . '/pinegrap/includes/authentication.php');

// The API's reader list over the same folders and rows.
define('PG_API_PANEL', true);
require_once(dirname(dirname(__DIR__)) . '/pinegrap/includes/api/resources/folders.php');

// user id => last day of access, as api_folder_viewers() asks for it.
function folder_run_api_readers($folder_id)
{
	$tree = array();
	$acl = array();

	foreach ($GLOBALS['folder_run_parents'] as $id => $parent) {
		$tree[$id] = array('parent' => $parent, 'access' => $GLOBALS['folder_run_types'][$id]);
	}

	foreach ($GLOBALS['folder_run_acl'] as $id => $row) {
		$acl[$id][7] = array('rights' => $row[0], 'expires' => $row[1]);
	}

	return api_folder_readers_walk($tree, $acl, $folder_id, date('Y-m-d'));
}

$today = date('Y-m-d');

// Every kind of row a folder can hold for the user.
$rows = array(
	'none'    => null,
	'blank'   => array(0, '0000-00-00'),
	'ended'   => array(1, date('Y-m-d', strtotime($today . ' -1 day'))),
	'today'   => array(1, $today),
	'future'  => array(1, date('Y-m-d', strtotime($today . ' +1 day'))),
	'forever' => array(1, '0000-00-00'),
	'edit'    => array(2, '0000-00-00'),
);

$result = array('chains' => array(), 'other' => array());

// Every combination over Course A, Academy and the root; asked for Unit,
// which has no row, as well.
foreach ($rows as $own => $own_row) {
	foreach ($rows as $parent => $parent_row) {
		foreach ($rows as $root => $root_row) {
			$GLOBALS['folder_run_acl'] = array_filter(array(3 => $own_row, 2 => $parent_row, 1 => $root_row));

			$result['chains'][$own . ' ' . $parent . ' ' . $root] = array(
				'folder' => check_private_access(3),
				'below'  => check_private_access(4),
				'view'   => check_view_access(3),
				'api'    => isset(folder_run_api_readers(3)[7]),
				'api_below' => isset(folder_run_api_readers(4)[7]),
			);
		}
	}
}

// Rows that lie on no way up from the folder asked for.
$GLOBALS['folder_run_acl'] = array(3 => $rows['ended'], 4 => $rows['forever'], 5 => $rows['forever']);
$result['other']['rows below and beside'] = check_private_access(3);

// Somebody else's rows.
$GLOBALS['folder_run_acl'] = array(3 => $rows['ended'], 2 => $rows['forever']);
$result['other']['another user'] = pg_folder_private_access(3, 8, 3);
$result['other']['manager'] = pg_folder_private_access(3, 8, 2);

// Each kind of row on the binned folder and on the root above the bin, asked
// for the folder and for the one below it.
foreach ($rows as $own => $own_row) {
	foreach ($rows as $root => $root_row) {
		$GLOBALS['folder_run_acl'] = array_filter(array(91 => $own_row, 1 => $root_row));

		foreach (array(91, 92) as $folder_id) {
			$result['binned'][$own . ' ' . $root . ' ' . $folder_id] = array(
				'private' => check_private_access($folder_id),
				'view'    => check_view_access($folder_id),
			);
		}
	}
}

$GLOBALS['folder_run_acl'] = array();
$result['other']['manager in the bin'] = array(
	'private' => pg_folder_private_access(91, 8, 2),
	'view'    => pg_folder_view_access(91, array('signed_in' => true, 'id' => 8, 'role' => 2)),
);

echo '@@RESULT@@' . json_encode($result);
