<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the File Manager's long lists ask the database, in a process of its
 * own whose stubs meet no other test's functions: the drafts folder of a site
 * that has none (includes/fn/designer.php), and the visits of the pages of a
 * listing (includes/explorer/handle_list.php). The code is the product's own,
 * read from its files. Prints one JSON object for
 * tests/explorer_long_listing_test.php.
 *
 * Not a test file.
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
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', sys_get_temp_dir() . '/pg-no-such-folder');

class db { public static $con = null; }
class answered extends Exception { public $answer; }

$asked = array();
$draft_folder = 0;
$pages = array();

function db_value($sql)
{
	global $asked, $draft_folder;

	$asked[] = $sql;

	if (strpos($sql, 'draft_folder_id') !== false) {
		return $draft_folder;
	}

	return 1;
}

function db($sql)
{
	global $asked, $draft_folder;

	$asked[] = $sql;

	if (strpos($sql, 'UPDATE config SET draft_folder_id') === 0) {
		$draft_folder = 42;
	}
}

function db_items($sql) { global $asked, $pages; $asked[] = $sql; return $pages; }
function mysqli_insert_id_stub() { return 42; }
function e($value) { return $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text, $who) { }
function pg_page_draft_ready() { return true; }
function pg_page_draft_judged_folders() { return array(); }
function pg_recycle_bin_folder_ids() { return array(); }
function pg_explorer_release_session() { }
function pg_seo_traffic_ready() { return true; }
function pg_seo_row_scored($row) { return $row['seo_checked_at'] > 0; }
function pg_seo_impact_value($score, $views) { return (($score === null) || ($views < 1)) ? null : ((100 - (int) $score) * 10 + $views); }
function pg_seo_traffic_join($type, $id, $whole = false) { return 'JOIN of all ' . $type . ($whole ? ', whole' : ''); }
function pg_explorer_folder_map() { return array(1 => array(), 2 => array()); }
function pg_explorer_folder_visible($folder, $mine) { return in_array((int) $folder, $mine, true); }
function respond($answer) { $end = new answered(); $end->answer = $answer; throw $end; }

function pg_seo_traffic_views($type, $ids)
{
	global $asked;

	$asked[] = 'views of ' . count($ids) . ' ' . $type;
	$views = array();

	foreach ($ids as $id) {
		if ($id % 2) {
			$views[$id] = $id;
		}
	}

	return $views;
}

function long_answer_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(dirname(dirname(__DIR__)) . '/pinegrap/' . $file));

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		eval(str_replace(array('mysqli_insert_id(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/seo.php');"), array('mysqli_insert_id_stub()', ''), $found[0]));
	}
}

long_answer_load('includes/fn/designer.php', array('pg_page_draft_folder_id', 'pg_page_is_draft'));
long_answer_load('includes/explorer/handle_list.php', array('pg_explorer_pages_visited', 'pg_explorer_handle_page_visits'));

$out = array();

for ($i = 0; $i < 50; $i++) {
	$out['draft'] = pg_page_is_draft(7);
}

$out['draft_asked'] = count($asked);
$out['made'] = pg_page_draft_folder_id(true);
$out['after'] = array(pg_page_draft_folder_id(false), pg_page_is_draft(42), pg_page_is_draft(7));

$rows = function ($count) {
	$rows = array();

	for ($id = 1; $id <= $count; $id++) {
		$rows[] = array('id' => $id, 'impact' => null, 'views' => 0, 'seo' => ($id === 3) ? array('scored' => false) : array('scored' => true, 'score' => 40));
	}

	return $rows;
};

$asked = array();
$out['short'] = array_slice(pg_explorer_pages_visited($rows(200)), 0, 3);
$out['short_asked'] = $asked;
$asked = array();
$long = pg_explorer_pages_visited($rows(201));
$out['long'] = array(count($long), $long[200], $asked);

$visits = function ($wanted, $mine) {
	global $asked;

	$asked = array();

	try {
		pg_explorer_handle_page_visits('explorer_list', array('page_visits' => $wanted), $mine);
	} catch (answered $end) {
		return array('answer' => $end->answer, 'asked' => $asked);
	}
};

// Page 5 lies in a folder the person does not see, 7 in one off the map.
foreach (array(array(1, 1, 5000), array(2, 1, 5000), array(3, 1, 0), array(5, 2, 5000), array(7, 9, 5000)) as $page) {
	$pages[] = array('page_id' => (string) $page[0], 'page_folder' => (string) $page[1], 'seo_score' => '90', 'seo_flags' => '0', 'seo_checked_at' => (string) $page[2], 'views' => (string) $page[0]);
}

$out['some'] = $visits(array('1', 2, 3, 5, 7, 'x', array(9)), array(1, 9));
$out['all'] = $visits('all', array(1, 9));
$out['none'] = $visits(array('x'), array(1));
$out['most'] = $visits(range(1, 900), array(1))['asked'][0];

echo json_encode($out);
