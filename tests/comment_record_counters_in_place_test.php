<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the counters of a form record keep its number of views whatever
 * happens while they are rebuilt (pg_comment_refresh_record_info() in
 * includes/fn/comments.php): the function runs in a PHP process of its own on
 * a small table kept in memory, is cut after every single write, and other
 * requests write to the same record between its statements.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs the rebuild for one record with 3 published comments, the newest 77.
 *
 * @param array  $rows    counter rows of the record: views, comments, newest
 * @param int    $cut     the process dies before this write (0: never)
 * @param string $between PHP run once, when the lock is asked for ($rows is
 *                        the table)
 * @param int    $lock    what the lock answers: 1 taken, 0 timed out, -1 no
 *                        lock service
 * @return array|null ok, rows, writes; null when PHP cannot be started again
 */
function comment_record_counters_test_run(array $rows, $cut = 0, $between = '', $lock = 1)
{
	return pg_test_php_run('
define("PG_TEST_RUNNER", true);
$source = file_get_contents($pg_dir . "/includes/fn/comments.php");
if (!preg_match("/^function pg_comment_refresh_record_info\(.*?^\}/ms", $source, $match)) { echo json_encode(array("error" => "not found")); exit; }
class db { public static $con = true; }
$rows = ' . var_export($rows, true) . ';
$cut = ' . (int) $cut . ';
$writes = array();
$held = 0;
function between() { global $rows; static $done = false; if ($done) { return; } $done = true; ' . $between . ' }
function finish($ok) { global $rows, $writes, $held; echo json_encode(array("ok" => $ok, "rows" => array_values($rows), "writes" => $writes, "held" => $held)); exit; }
function pg_comment_record_id($type, $id) { return (int) $id; }
function _pg_comment_db_failed() {}
function _pg_comment_db_int($sql, array $params = array()) {
	global $rows, $held;
	if (strpos($sql, "GET_LOCK") !== false) { between(); $held += (' . (int) $lock . ' === 1) ? 1 : 0; return ' . (int) $lock . '; }
	if (strpos($sql, "RELEASE_LOCK") !== false) { $held--; return 1; }
	if (strpos($sql, "FROM submitted_form_info") !== false) {
		if (strpos($sql, "MAX(number_of_views)") !== false) { return $rows ? max(array_column($rows, "views")) : 0; }
		return count($rows);
	}
	return (strpos($sql, "COUNT(*)") !== false) ? 3 : 77;
}
function db_q($sql, $params = array()) {
	global $rows, $writes, $cut, $held;
	$verb = strtok(trim($sql), " \n");
	if ($verb === "SELECT") { if (strpos($sql, "RELEASE_LOCK") !== false) { $held--; } return true; }
	if (count($writes) + 1 === $cut) { finish("cut"); }
	$writes[] = $verb;
	if ($verb === "UPDATE") {
		foreach ($rows as $key => $row) { $rows[$key]["comments"] = (int) $params[0]; $rows[$key]["newest"] = (int) $params[1]; }
	} elseif ($verb === "INSERT") {
		$views = (strpos($sql, "number_of_views") !== false) ? (int) $params[2] : 0;
		$rows[] = array("views" => $views, "comments" => (int) $params[count($params) - 2], "newest" => (int) $params[count($params) - 1]);
	} elseif (strpos($sql, "LIMIT 1") === false) {
		$rows = array();
	} elseif (count($rows) > 1) {
		usort($rows, function ($a, $b) { return $a["views"] - $b["views"]; });
		array_shift($rows);
	}
	return true;
}
eval($match[0]);
finish(pg_comment_refresh_record_info(5, "submitted_form", 9));');
}

function comment_record_counters_test_row($views, $comments = 0, $newest = 0)
{
	return array('views' => $views, 'comments' => $comments, 'newest' => $newest);
}

// The row is changed in place: at no write can the process die with the
// views gone.
function test_comment_record_counters_keep_the_views_at_every_cut()
{
	$tables = array(
		'one row'    => array(comment_record_counters_test_row(12)),
		'duplicates' => array(comment_record_counters_test_row(12), comment_record_counters_test_row(4, 1, 8), comment_record_counters_test_row(12)),
	);

	foreach ($tables as $name => $rows) {
		$whole = comment_record_counters_test_run($rows);

		if ($whole === null) {
			return;
		}

		pg_assert_same(array(comment_record_counters_test_row(12, 3, 77)), isset($whole['rows']) ? $whole['rows'] : $whole, $name . ': one row, its views kept');
		pg_assert_same(true, $whole['ok'], $name . ': rebuilt');
		pg_assert_same(0, $whole['held'], $name . ': no lock left behind');

		for ($cut = 1; $cut <= count($whole['writes']); $cut++) {
			$run = comment_record_counters_test_run($rows, $cut);

			pg_assert_same(12, $run['rows'] ? max(array_column($run['rows'], 'views')) : 0, $name . ': the views after a cut before write ' . $cut);

			$again = comment_record_counters_test_run($run['rows']);

			pg_assert_same($whole['rows'], $again['rows'], $name . ': the next run ends as an uncut one, cut ' . $cut);
		}
	}
}

// A record without a row gets one, and never a second one beside the row
// another request added while this one waited for the lock.
function test_comment_record_counters_add_a_missing_row_once()
{
	$run = comment_record_counters_test_run(array());

	if ($run === null) {
		return;
	}

	pg_assert_same(array(comment_record_counters_test_row(0, 3, 77)), $run['rows'], 'the row is added');
	pg_assert_same(0, $run['held'], 'no lock left behind');

	$view = '$rows[] = array("views" => 1, "comments" => 0, "newest" => 0);';

	$run = comment_record_counters_test_run(array(), 0, $view);
	pg_assert_same(array(comment_record_counters_test_row(1, 3, 77)), $run['rows'], 'a visitor was counted first: that row is changed, its view kept');

	$run = comment_record_counters_test_run(array(), 0, $view, 0);
	pg_assert_same(array(comment_record_counters_test_row(1, 3, 77)), $run['rows'], 'the lock timed out: the other request\'s row is changed');
	pg_assert_same(true, $run['ok'], 'and that is a rebuild');

	$run = comment_record_counters_test_run(array(), 0, '', 0);
	pg_assert_same(array(array(), false), array($run['rows'], $run['ok']), 'the lock timed out and there is still no row: nothing is added, and the caller is told');

	$run = comment_record_counters_test_run(array(), 0, '', -1);
	pg_assert_same(array(comment_record_counters_test_row(0, 3, 77)), $run['rows'], 'a server without named locks still gets the row');
}

// Another request takes the duplicates away while this one waits.
function test_comment_record_counters_never_delete_the_last_row()
{
	$run = comment_record_counters_test_run(array(comment_record_counters_test_row(12), comment_record_counters_test_row(4)), 0, 'array_pop($rows);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(comment_record_counters_test_row(12, 3, 77)), $run['rows'], 'the row left is kept');
}

// A row with counters needs one write and no lock, and the statement that
// takes a duplicate away counts the rows itself.
function test_comment_record_counters_statements()
{
	$run = comment_record_counters_test_run(array(comment_record_counters_test_row(12)));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('UPDATE'), $run['writes'], 'one write');

	preg_match('/^function pg_comment_refresh_record_info\(.*?^\}/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/comments.php'), $match);

	pg_assert_contains('> 1', $match[0], 'only while there is more than one row');
	pg_assert_contains("'pg_sfi_'", $match[0], 'the lock the view counter takes');
}
