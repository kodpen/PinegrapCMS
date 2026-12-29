<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a shop of many products, orders and comments asks its lists
 * and pages: a price looks only at its own product, the open lines of the
 * opening balances are read once, and a costly condition runs once a row or
 * after the cheap one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The text of one function of a source file.
function large_site_lists_test_body($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$body = substr($source, (int) strpos($source, 'function ' . $function . '('));

	return substr($body, 0, (int) strpos($body, "\n}\n"));
}

// A page prices its products one by one, with thousands of them known.
function test_large_site_unit_price_looks_at_its_own_product()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/unit_price_products_run.php') . ' 2>&1');
	$read = json_decode($output, true);

	pg_assert_true(is_array($read), $output);
	pg_assert_same(6666, $read['found'], 'every third product has a content');
	pg_assert_same(2, $read['queries'], 'what is known is not read again');
	$ids = $read['mixed'];
	sort($ids);
	pg_assert_same(array(3, 6), $ids, 'those asked for that have one');
	pg_assert_same('g', $read['row']);
	pg_assert_same(3, $read['again'], 'one read for the two not known');
	pg_assert_same(3, $read['none_again'], 'a product without a content is known to have none');

	// 200 times the products known: a walk over them is some 100 times dearer.
	pg_assert_true($read['many'] < 15 * $read['few'], 'a price costs ' . round($read['few'], 1) . ' µs with 100 products known, ' . round($read['many'], 1) . ' with 20,000');
}

function test_large_site_opening_lines_are_read_once()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

	$rows = array(array('id' => '0', 'opening_txn_id' => '7', 'open' => 5), array('id' => '3', 'open' => 9));
	pg_assert_same($rows, erp_opening_lines_joined($rows, '2026-12-29'), 'rows that have the lines come back without a query');

	foreach (array(
		'the dashboard' => (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_dashboard.php'),
		'the API' => large_site_lists_test_body('includes/erp/api_reports.php', 'erp_api_dashboard_for'),
	) as $name => $source) {
		pg_assert_same(1, substr_count($source, '$open_rows = erp_opening_lines_joined($open_documents, $today);'), $name);
		pg_assert_same(2, preg_match_all('/erp_aging_summary\(\'(?:sales|purchase)\', \$today, [^,]+, \$open_rows\)/', $source), $name . ': both directions from the one reading');
		pg_assert_same(2, preg_match_all('/erp_openings_left\(\'(?:sales|purchase)\', \$today, 0, \$open_documents\)/', $source), $name . ': the openings left are measured against the documents alone');
	}
}

function test_large_site_comment_subject_is_read_once_a_comment()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list_edit.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list.php');

	$columns = pg_comment_list_search(false, false, array())['columns'];
	$subject = pg_comment_subject_sql();

	pg_assert_true(in_array('COALESCE(' . $subject . ', page.page_name)', $columns, true), 'the subject, else the page');
	pg_assert_same(3, substr_count($subject, ", '') FROM"), 'an empty name of a product, a group or an event is none');
	pg_assert_contains("(form_data.data != '')", $subject, 'and so is an empty title');
	pg_assert_contains('ELSE NULL END)', $subject);
}

function test_large_site_orders_ask_the_currency_first()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	pg_assert_same(
		"SELECT 1 FROM orders WHERE (UPPER(TRIM(orders.charged_currency)) NOT IN ('', 'USD')) AND ((orders.status = 'complete') OR (orders.status = 'exported')) LIMIT 1",
		pg_order_page_list_other_currency_sql('orders', "(orders.status = 'complete') OR (orders.status = 'exported')", 'USD'),
		'the list\'s condition stays one, whatever stands in it'
	);
}

function test_large_site_waybill_orders_ask_their_own_lines()
{
	$body = large_site_lists_test_body('includes/erp/waybill_addresses.php', 'erp_waybill_open_orders');

	pg_assert_contains('erp_waybill_goods_line_sql() . " LIMIT 1) IS NOT NULL', $body);
	pg_assert_false(strpos($body, 'AND EXISTS (SELECT 1 FROM order_items
                WHERE order_items.order_id = orders.id AND order_items.saved_for_later = 0
                  AND " . erp_waybill_goods_line_sql() . ")'), 'an EXISTS reads the lines of every order first');
}
