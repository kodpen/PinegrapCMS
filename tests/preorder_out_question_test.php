<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question whether a pre-order is out (includes/fn/preorder.php,
 * pg_preorder_out_lately()): the same answer as when it started at the orders,
 * asked once a request, and the index it reads the lines by (11.0.432).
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

/** What tests/helpers/preorder_out_run.php prints, or null without SQLite. */
function preorder_out_result()
{
	static $result = null;

	if (($result === null) && class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true) && function_exists('exec') && (PHP_BINARY !== '')) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg(__DIR__ . '/helpers/preorder_out_run.php') . ' 2>&1', $lines);
		$result = json_decode(implode("\n", $lines), true);
		$result = is_array($result) ? $result : array('error' => implode("\n", $lines));
	}

	return $result;
}

function test_preorder_out_answers_as_before()
{
	$result = preorder_out_result();

	if ($result === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same('', $result['error'] ?? '');
	pg_assert_same(array(), array_slice($result['wrong'], 0, 5), 'a shape answered otherwise');
	pg_assert_true(($result['shapes'] > 4900) && ($result['yes'] > 1000) && ($result['yes'] < $result['shapes'] - 1000), 'both answers are well tried');
	pg_assert_same(array(90, 'orders.order_date', 0), $result['before the upgrade']);
}

function test_preorder_out_is_asked_once_a_request()
{
	$result = preorder_out_result();

	if ($result === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1, 1), $result['asked']);
	pg_assert_same(0, $result['same request'], 'the clock went on, the answer serves');
	pg_assert_same(2, $result['a minute on'], 'a long job asks again');
	pg_assert_same(2, $result['other days'], 'another question is its own');
	pg_assert_same(array('2027-04-30', 0, true), $result['sold'], 'a sale forgets the answer');
}

// The lines come first, by the index on their day; the orders by their id.
function test_preorder_out_starts_at_the_lines()
{
	$sql = preg_replace('/\s+/', ' ', pg_preorder_lines_out_sql(90, 90, mktime(12, 0, 0, 4, 20, 2027)));

	pg_assert_contains('FROM order_items STRAIGHT_JOIN orders ON orders.id = order_items.order_id WHERE order_items.preorder_date >= ', $sql);
}

/** The step run twice over a faked order_items with these indexes; null when PHP cannot be started again. */
function preorder_out_step_run(array $indexes, $spent)
{
	return pg_test_php_run('define("INSTALL_OR_UPDATE", true);
$GLOBALS["indexes"] = ' . var_export($indexes, true) . ';
$GLOBALS["writes"] = array();
function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? str_replace("{var:1}", (string) $text["vars"], $text["string"]) : $text; }
function db_value($sql) { return 1; }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_items($sql)
{
	if (!preg_match("/^SHOW INDEX FROM `?order_items`? WHERE Key_name = \'(\\w+)\'$/", $sql, $m)) {
		throw new Exception("unexpected read: " . $sql);
	}
	return in_array($m[1], $GLOBALS["indexes"], true) ? array(array("Key_name" => $m[1])) : array();
}
function db($sql)
{
	$GLOBALS["writes"][] = $sql;
	$GLOBALS["indexes"][] = "idx_preorder_date";
	return true;
}
require $pg_dir . "/includes/migrations/runner.php";
require $pg_dir . "/includes/migrations/2026.11.0.php";
if (' . var_export($spent, true) . ') {
	$install_runner["pass_executed"] = 0;
	$install_runner["executed"] = 1;
	$install_runner["pass_started"] = microtime(true) - 1000;
}
$paused = 0;
foreach (array(1, 2) as $run) {
	try {
		upgrade_2026_11_0_order_item_preorder_index();
	} catch (InstallPauseException $pause) {
		$paused++;
	}
}
echo json_encode(array($GLOBALS["writes"], $paused));');
}

function test_preorder_out_index_step_runs_twice()
{
	$ran = preorder_out_step_run(array('idx_saved_for_later'), false);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('ALTER TABLE `order_items` ADD INDEX idx_preorder_date (preorder_date)'), 0), $ran, 'added once');
	pg_assert_same(array(array(), 2), preorder_out_step_run(array(), true), 'a spent pass leaves it to the next');
	pg_assert_same(array(array(), 0), preorder_out_step_run(array('idx_preorder_date'), true), 'in place it never waits');
}

function test_preorder_out_index_is_in_the_baseline()
{
	preg_match('/CREATE TABLE `order_items` \((.*?)\n\) ENGINE/s', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'), $table);

	pg_assert_contains('KEY `idx_preorder_date` (`preorder_date`)', $table[1]);
}
