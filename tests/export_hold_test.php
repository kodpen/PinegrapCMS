<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the exports that are sent only once every row was read
 * (includes/fn/export_hold.php): a query that fails after the first rows
 * gives the error page and none of them, an Excel export the same, and what
 * an export changes or logs comes after the last read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/full_disk.php');

// Runs $code as a request of its own (an error page ends the process):
// array('body' => what the browser gets, 'status', 'peak' => bytes), or null
// where PHP cannot be started again.
function export_hold_test_request($code)
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$folder = pg_test_full_disk_folder();
	$script = '<?php error_reporting(0); class db { public static $con = null; } require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';'
		. ' require_once(PG_FUNCTIONS_DIR . \'/includes/fn/export_hold.php\');'
		. ' set_exception_handler(function () { echo "left to the default handler"; });'
		. ' register_shutdown_function(function () { file_put_contents(__DIR__ . "/state", json_encode(array("status" => http_response_code(), "peak" => memory_get_peak_usage()))); });'
		. $code;
	file_put_contents($folder . '/request.php', $script);
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($folder . '/request.php') . ' > ' . escapeshellarg($folder . '/body'));

	// A request that ran out of memory may have none left to write its state.
	$state = is_file($folder . '/state') ? (string) file_get_contents($folder . '/state') : '';
	$answer = (array) json_decode($state, true);
	$answer['body'] = (string) file_get_contents($folder . '/body');
	pg_test_full_disk_clean($folder);

	return $answer;
}

function test_export_hold_sends_a_whole_file()
{
	$answer = export_hold_test_request('pg_export_hold_start(); echo "a,b\n"; $out = fopen("php://output", "w"); fputcsv($out, array("1", "2"), ",", "\"", pg_csv_escape_char()); fclose($out); pg_export_hold_ready(); pg_export_hold_send(array("Content-Type: text/csv")); ');

	if ($answer === null) {
		return;
	}

	pg_assert_same("a,b\n1,2\n", $answer['body']);
}

function test_export_hold_failed_query_sends_no_row()
{
	$answer = export_hold_test_request('pg_export_hold_start(); echo str_repeat("row,of,the,list\n", 20000); output_error("Query failed."); echo "after";');

	if ($answer === null) {
		return;
	}

	pg_assert_same(false, strpos($answer['body'], 'row,of'), 'no row is sent');
	pg_assert_true(strpos($answer['body'], lang('The export file could not be created. Please try again.')) !== false, 'the error page: ' . substr($answer['body'], 0, 200));
	pg_assert_same(500, $answer['status']);
}

function test_export_hold_failed_query_sends_no_workbook()
{
	$answer = export_hold_test_request('$_GET["excel"] = "1"; pg_list_excel_capture(array(), "List"); pg_export_hold_start(); echo str_repeat("row,of,the,list\n", 20000); output_error("Query failed.");');

	if ($answer === null) {
		return;
	}

	pg_assert_same(false, strpos($answer['body'], 'row,of'), 'no row is sent');
	pg_assert_true(strpos($answer['body'], 'PK') !== 0, 'no workbook');
	pg_assert_true(strpos($answer['body'], lang('The export file could not be created. Please try again.')) !== false, 'the error page');
	pg_assert_same(500, $answer['status']);
}

// A request that dies (no memory, no time) never reaches the error page.
function test_export_hold_a_dead_request_sends_no_row()
{
	foreach (array('', '$_GET["excel"] = "1"; pg_list_excel_capture(array(), "List"); ') as $excel) {
		$answer = export_hold_test_request($excel . 'pg_export_hold_start(); echo str_repeat("row,of,the,list\n", 20000); ini_set("memory_limit", (string) (memory_get_usage(true) + 33554432)); $all = str_repeat("x", 1 << 30); echo "outlived"; pg_export_hold_send(array());');

		if ($answer === null) {
			return;
		}

		pg_assert_same(false, strpos($answer['body'], 'row,of'), 'no row is sent');
		pg_assert_same(false, strpos($answer['body'], 'outlived'), 'the request did die');
	}
}

// 48 MB of rows, for the CSV and while an Excel export collects them.
function test_export_hold_keeps_the_memory_flat()
{
	$rows = 'for ($i = 0; $i < 48; $i++) { for ($j = 0; $j < 64; $j++) { echo str_repeat("x", 16384); } } ';

	foreach (array('', '$_GET["excel"] = "1"; pg_list_excel_capture(array(), "List"); ') as $excel) {
		$answer = export_hold_test_request($excel . '$before = memory_get_usage(); pg_export_hold_start(); ' . $rows . 'pg_export_hold_ready(); $taken = memory_get_peak_usage() - $before; pg_export_hold_drop(); pg_export_hold_end(); echo "taken:", $taken;');

		if ($answer === null) {
			return;
		}

		pg_assert_true(preg_match('/^taken:(\d+)$/', $answer['body'], $taken) === 1, 'measured: ' . substr($answer['body'], 0, 200));
		pg_assert_true((int) $taken[1] < 8 * 1048576, 'held 48 MB in ' . $taken[1] . ' bytes');
	}
}

// Past 2 MB the rows are in the temporary folder, which may be full.
function test_export_hold_full_disk_sends_no_file()
{
	$body = pg_test_full_disk_run('class db { public static $con = null; } require_once(PG_FUNCTIONS_DIR . "/includes/fn/export_hold.php"); pg_export_hold_start(); echo str_repeat("row,of,the,list\n", 262144); pg_export_hold_ready(); pg_export_hold_send(array("Content-Type: text/csv"));', array(), 1024);

	if ($body === null) {
		return;
	}

	pg_assert_same(false, strpos((string) $body, 'row,of'), 'no part of the list is sent');
	pg_assert_true(strpos((string) $body, lang('The export file could not be created. Please try again.')) !== false, 'the error page');
}

// Each export, from its hold to its send.
function export_hold_test_block($file)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'pg_export_hold_start();');
	$end = strpos($source, 'pg_export_hold_send(', (int) $start);

	pg_assert_true(($start !== false) && ($end !== false), $file . ' holds its export back');

	return array($source, substr($source, $start, $end - $start));
}

function test_export_hold_logs_after_the_last_row()
{
	foreach (array('erp_audit.php' => 'log_activity(', 'view_submitted_forms.php' => 'log_activity(', 'view_orders.php' => 'pg_order_export_done(') as $file => $write) {
		list(, $block) = export_hold_test_block($file);
		$ready = strpos($block, 'pg_export_hold_ready();');

		pg_assert_true($ready !== false, $file . ' checks the file');
		pg_assert_same(1, substr_count($block, $write), $file . ' writes one line');
		pg_assert_true(strpos($block, $write) > $ready, $file . ' writes it once the file is whole');
	}
}

function test_export_hold_no_file_header_before_the_last_row()
{
	foreach (array('erp_audit.php', 'view_submitted_forms.php', 'view_orders.php', 'view_visitor_report.php') as $file) {
		list($source, $block) = export_hold_test_block($file);

		pg_assert_same(false, strpos($block, 'header('), $file . ' sends no header while it reads');
		pg_assert_same(false, strpos($source, 'pg_csv_download_start('), $file . ' starts no download before its rows');
	}
}

// The zip is built in memory: its orders are marked once every query ran.
function test_export_hold_orders_zip_marks_after_the_last_query()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php');
	$start = strpos($source, "== 'Export Orders (multiple files)'");
	$block = substr($source, $start, strpos($source, "== 'Export Orders (single file)'") - $start);

	pg_assert_same(1, substr_count($block, 'pg_order_export_done($orders);'));
	pg_assert_true(strpos($block, 'pg_order_export_done(') > strrpos($block, 'mysqli_query('), 'after the last query');
	pg_assert_true(strpos($block, 'pg_order_export_done(') > strrpos($block, 'add_file('), 'after the last file');
}

// The file is whole by then: orders that cannot be marked do not stop it.
function test_export_hold_orders_not_marked_still_send_the_file()
{
	$answer = export_hold_test_request('$_SESSION = array("sessionusername" => "x"); pg_export_hold_start(); echo "order\n"; pg_export_hold_ready(); pg_order_export_done(array(array("id" => 1, "status" => "complete"))); pg_export_hold_send(array("Content-Type: text/csv"));');

	if ($answer === null) {
		return;
	}

	pg_assert_same("order\n", $answer['body']);
}
