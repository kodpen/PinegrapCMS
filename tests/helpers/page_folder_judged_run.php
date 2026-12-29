<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the questions asked of a page's folder over folders held in an array:
 * whether it lies in the Workspace's folder, whether a folder's move brings
 * pages there, and the access the Pages list shows for it. Counts the queries
 * and prints the outcomes as JSON after @@RESULT@@.
 *
 * Not a test file: tests/page_into_workspace_folder_test.php runs it as a
 * process of its own, because it declares its own database helpers.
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
define('PG_INIT_LOADED', true);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

// folder id => array(parent, access type). 1 is the root, 50 the Workspace's
// folder with 51 and, below it, 52; 90 is the Recycle Bin with 91.
$GLOBALS['run_folders'] = array(
	1 => array(0, 'public'),
	2 => array(1, null), 3 => array(1, 'private'), 4 => array(3, null), 5 => array(4, ''), 6 => array(1, 'membership'),
	10 => array(1, null), 11 => array(10, null), 12 => array(11, null), 13 => array(1, null),
	50 => array(1, 'private'), 51 => array(50, null), 52 => array(51, null),
	90 => array(1, 'private'), 91 => array(90, 'public'),
);
// The folder of each page.
$GLOBALS['run_pages'] = array(12, 52, 2, 2);
$GLOBALS['run_queries'] = 0;

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function waf_table_has_column($table, $column) { return true; }
function waf_config_row() { return array('recycle_folder_id' => 90); }

function db_items($sql)
{
	$GLOBALS['run_queries']++;
	$rows = array();
	foreach ($GLOBALS['run_folders'] as $id => $folder) {
		$rows[] = array('folder_id' => (string) $id, 'folder_parent' => (string) $folder[0], 'folder_access_control_type' => $folder[1]);
	}
	return $rows;
}

function db_value($sql)
{
	$GLOBALS['run_queries']++;

	if (strpos($sql, 'ws_folder_id') !== false) {
		return '50';
	}
	if (preg_match('/^SELECT folder_parent FROM folder WHERE folder_id = \'(\d+)\'$/', $sql, $m)) {
		return isset($GLOBALS['run_folders'][(int) $m[1]]) ? (string) $GLOBALS['run_folders'][(int) $m[1]][0] : null;
	}
	if (preg_match('/^SELECT COUNT\(\*\) FROM page WHERE page_folder IN \(([\d,]+)\)$/', $sql, $m)) {
		return (string) count(array_intersect($GLOBALS['run_pages'], array_map('intval', explode(',', $m[1]))));
	}
	throw new Exception('Not expected: ' . $sql);
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_list.php');

$result = array();

foreach (array(0, 1, 2, 50, 51, 52, 91, 777) as $id) {
	$result['inside'][$id] = pg_page_folder_in_workspace($id);
}

// Two folders made after the tree was read, as a copied folder's are.
$GLOBALS['run_folders'][60] = array(52, null);
$GLOBALS['run_folders'][61] = array(60, null);
$GLOBALS['run_folders'][62] = array(2, null);
$result['made'] = array(pg_page_folder_in_workspace(61), pg_page_folder_in_workspace(62));

$result['brings'] = array(
	'a page two folders down' => pg_folder_brings_pages(10, 51),
	'a page of its own' => pg_folder_brings_pages(2, 50),
	'no page' => pg_folder_brings_pages(13, 51),
	'to a folder of the site' => pg_folder_brings_pages(10, 6),
	'within the Workspace' => pg_folder_brings_pages(52, 50),
);

// The list's rows, each twice, with the queries they ask.
$GLOBALS['run_queries'] = 0;
$pages = array(array('page_folder' => null, 'folder_name' => null), array('page_folder' => '777', 'folder_name' => ''));
foreach (array(1, 2, 3, 4, 5, 6, 91) as $id) {
	$pages[] = array('page_folder' => (string) $id, 'folder_name' => 'F' . $id);
}
foreach (array_merge($pages, $pages) as $page) {
	$access = pg_page_list_folder_access($page);
	$result['access'][(string) $page['page_folder']] = $access;
	pg_folder_list_name($page['folder_name'], $access);
}
$result['queries'] = $GLOBALS['run_queries'];
$result['null mark'] = pg_folder_access_mark(null);

echo '@@RESULT@@' . json_encode($result);
