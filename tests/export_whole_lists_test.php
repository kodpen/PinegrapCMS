<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the exports of Gift Cards, Key Codes, Campaign Profiles and the
 * order rhythm (Customers Report), and for the ShipWorks feed: nothing is
 * sent, and no order marked as exported, before the last row was read.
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

// The body of a request of its own that runs $code (an error page ends the
// process), or null where PHP cannot be started again. No database: db_q()
// answers false, as for a slice that cannot be read.
function export_whole_lists_test_body($code)
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return null;
	}

	$folder = pg_test_full_disk_folder();
	file_put_contents($folder . '/request.php', '<?php error_reporting(0); class db { public static $con = null; } require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';'
		. ' require_once(PG_FUNCTIONS_DIR . "/includes/fn/export_hold.php"); require_once(PG_FUNCTIONS_DIR . "/includes/fn/customer_rhythm_report.php");'
		. $code);
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($folder . '/request.php') . ' > ' . escapeshellarg($folder . '/body'));
	$body = (string) file_get_contents($folder . '/body');
	pg_test_full_disk_clean($folder);

	return $body;
}

function test_export_whole_lists_rhythm_slice_that_fails_sends_no_file()
{
	foreach (array('', '$_GET["excel"] = "1"; pg_list_excel_capture(array(), "Order rhythm"); ') as $excel) {
		$body = export_whole_lists_test_body($excel . 'pg_export_hold_start(); pg_customer_rhythm_csv_print("", array("id" => 1, "role" => 0)); pg_export_hold_send(array("Content-Type: text/csv"));');

		if ($body === null) {
			return;
		}

		pg_assert_same(false, strpos($body, pg_customer_rhythm_csv_head()), 'no heading row is sent');
		pg_assert_true(strpos($body, 'PK') !== 0, 'no workbook');
		pg_assert_contains(lang('The export file could not be created. Please try again.'), $body, 'the error page');
	}
}

// Each screen sends its headers and its file after the last row.
function test_export_whole_lists_screens_hold_the_file_back()
{
	$screens = array(
		'view_contacts.php' => array('$contacts = pg_export_rows($contact_ids', "'contacts.csv'"),
		'view_gift_cards.php' => array('$gift_cards = pg_export_rows(pg_export_ids(', "'gift_cards.csv'"),
		'view_key_codes.php' => array('$key_codes = pg_export_rows(pg_export_ids(', "'key_codes.csv'"),
		'view_email_campaign_profiles.php' => array('$email_campaign_profiles = db_items(', "'campaign_profiles.csv'"),
		'view_customer_report.php' => array('pg_customer_rhythm_csv_print(', "'customer_rhythm'"),
	);

	foreach ($screens as $file => $parts) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$start = strpos($source, 'pg_export_hold_start();');
		$send = strpos($source, 'pg_export_hold_send(pg_csv_download_headers(' . $parts[1]);

		pg_assert_true(($start !== false) && ($send > $start), $file . ' holds its export back');

		$block = substr($source, (int) $start, $send - $start);

		pg_assert_contains($parts[0], $block, $file . ' reads its rows in between');
		pg_assert_contains('echo "\xEF\xBB\xBF";', $block, $file . ' keeps the byte order mark');
		pg_assert_same(false, strpos($block, 'header('), $file . ' sends no header while it reads');
		pg_assert_same(false, strpos($source, 'pg_csv_download_start(' . $parts[1]), $file . ' starts no download before its rows');
		pg_assert_true(strrpos(substr($source, 0, $start), 'pg_list_excel_capture(') !== false, $file . ' captures the Excel form first');
	}
}

// getorders of shipworks.php.
function export_whole_lists_test_shipworks()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shipworks.php');
	$start = (int) strpos($source, "case 'getorders':");

	return substr($source, $start, strpos($source, "case 'updateshipment':") - $start);
}

function test_export_whole_lists_shipworks_marks_after_the_feed()
{
	$source = export_whole_lists_test_shipworks();
	$mark = strpos($source, 'pg_order_export_done($sent_orders, ');

	pg_assert_same(1, substr_count($source, 'pg_order_export_done('));
	pg_assert_true($mark > strrpos($source, 'db_items('), 'after the last query');
	pg_assert_true($mark > strpos($source, '</ShipWorks>\';', (int) strpos($source, '$output_feed =')), 'after the feed is built');
	pg_assert_true($mark < strpos($source, 'print $output_feed;'), 'before it is sent');
	pg_assert_same(false, strpos($source, 'pg_order_export_mark_sql('), 'no order is marked in the loop');
}

// pg_order_export_done() clears the card data of the rows it is given; the
// feed carries none, so a download leaves the order's own as it was.
function test_export_whole_lists_shipworks_keeps_the_card_data()
{
	$source = export_whole_lists_test_shipworks();

	pg_assert_same(false, strpos($source, 'card_'), 'no card column is read or handed on');
	pg_assert_same(1, preg_match('/\$sent_orders\[\] = array\(([^)]*)\);/', $source, $sent), 'the fields are named one by one');
	pg_assert_same(3, preg_match_all("/'(id|order_number|status)' => /", $sent[1]), 'id, number and status');
	pg_assert_same(3, substr_count($sent[1], '=>'), 'and nothing else');
	pg_assert_same(false, pg_card_data_needs_clearing('', ''), 'a row without card data has nothing to clear');
}

// ShipWorks reads XML: a read that fails is an <Error>, never an HTML page.
function test_export_whole_lists_shipworks_answers_a_failed_read_in_xml()
{
	$source = export_whole_lists_test_shipworks();
	$first = strpos($source, 'db_items(');
	$handler = strpos($source, 'set_exception_handler(function');

	pg_assert_true(($handler !== false) && ($handler < $first), 'the handler stands before the first query');
	pg_assert_true(strpos($source, 'pg_error_throws(true);') < $first, 'output_error() throws');
	pg_assert_true(preg_match('/<Error>\s*<Code>7<\/Code>\s*<Description>[^<]+<\/Description>\s*<\/Error>/', substr($source, (int) $handler, $first - $handler)) === 1, 'the error in its own XML');
	pg_assert_true(strpos($source, 'restore_exception_handler();') > strrpos($source, 'db_items('), 'until the last query');
}

// ShipWorks has no panel session: the Site Log line takes the name given.
function test_export_whole_lists_orders_done_takes_a_name()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_status.php');
	$start = (int) strpos($source, 'function pg_order_export_done(');
	$block = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("\$user ?? (\$_SESSION['sessionusername'] ?? '')", $block);
	pg_assert_same(2, substr_count($block, '))), $user);'), 'both lines carry it');
}
