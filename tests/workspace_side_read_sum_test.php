<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sums of a side read's list
 * (includes/workspace/ai_side_read_sum.php): the site adds up exactly the
 * rows that were read, each currency by itself, and says which they are.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!class_exists('db')) {
	eval('class db { public static $con; }');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_list.php');

// An order as the route answers it, in minor units.
function side_read_sum_order($id, $total, $currency = '', $status = 'complete', $refunded = 0)
{
	return array('id' => $id, 'order_number' => 'N' . $id, 'status' => $status, 'currency' => $currency, 'refunded_amount' => $refunded, 'totals' => array('subtotal' => $total, 'total' => $total));
}

// The reading tool over these rows, as the reader's own row has it.
function side_read_sum_site($rows, $kind = 'orders')
{
	return function ($name, $args) use ($rows, $kind) {
		$from = (int) ($args['cursor'] ?? 0);
		$done = ws_ai_money_run(array('status' => 200, 'body' => array('data' => array_slice($rows, $from, 50))), $kind, true);
		$next = $from + 50;

		return array('read' => $done['body'] + array('next_cursor' => ($next < count($rows)) ? (string) $next : '')) + array('total' => count($rows));
	};
}

// Goes through the list to its end, or for so many turns, and gives what the request is told.
function side_read_sum_told($read, $args, &$aside, $turns = 9)
{
	$aside = array('messages' => array());
	$told = ws_side_read_list_open($read, $aside, array(), 'read_site', $args + array('kind' => 'orders'), time() + 60);

	while (isset($aside['list']) && ($turns > 0)) {
		$told = ws_side_read_noted($read, $aside, array('found' => array()), --$turns, time() + 60);
	}

	return array($told, ws_side_read_told('Done.', '', array(), false, $aside));
}

function test_two_currencies_are_two_sums()
{
	// Both are written with one sign: only the code tells them apart.
	$text = function ($minor, $currency) {
		return '$' . number_format($minor / 100, 2);
	};
	$rows = array();

	for ($i = 1; $i <= 50; $i++) {
		$rows[] = side_read_sum_order($i, 100 + $i, ($i % 5) ? 'USD' : 'AUD');
	}

	$body = array('data' => $rows);
	$sums = array();

	foreach (ws_side_read_amounts_put($body, $body, 'orders')['data'] as $row) {
		$sums = ws_side_read_sums_add($sums, $row[WS_SIDE_READ_AMOUNTS], $row['status']);
	}

	$told = ws_side_read_sums_told(array(array('sums' => $sums, 'sum_of' => array('totals.total'), 'whole' => true, 'kind' => 'orders')), $text);
	pg_assert_contains('totals.total $50.00 (USD) in 40 rows, $1.25 on average', $told);
	pg_assert_contains('totals.total $12.75 (AUD) in 10 rows', $told);
	pg_assert_true(strpos($told, '62.75') === false, 'never one figure of the two');
	pg_assert_true(strpos($told, 'subtotal') === false, 'only what was asked for');
}

function test_a_part_is_summed_as_a_part()
{
	$rows = array();

	for ($i = 1; $i <= 200; $i++) {
		$rows[] = side_read_sum_order($i, 1000);
	}

	$read = side_read_sum_site($rows);
	list(, $request) = side_read_sum_told($read, array('fields' => 'total', 'limit' => 50), $aside);
	pg_assert_contains('The 50 orders asked for were looked at.', $request);
	pg_assert_contains(ws_ai_money_text(50000, '') . ' in 50 rows', $request, 'exactly the rows asked for, not the page or the table');

	// Two calls left: the second page is never handed out.
	list(, $request) = side_read_sum_told($read, array('fields' => 'total'), $aside, 2);
	pg_assert_contains('Only a part was looked at: 75 of 200 orders.', $request);
	pg_assert_contains(ws_ai_money_text(75000, '') . ' in 75 rows', $request);
	pg_assert_contains('The sum covers these rows alone, not the whole list.', $request);

	// Rows handed out and never noted are no part of it.
	$aside = array('messages' => array());
	ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'orders', 'fields' => 'total'), time() + 60);
	ws_side_read_list_close($aside, $aside['list']);
	pg_assert_same('', ws_side_read_sums_told($aside['lists']));

	// The rows passed over neither.
	list(, $request) = side_read_sum_told($read, array('fields' => 'total', 'skip' => 190), $aside);
	pg_assert_contains(ws_ai_money_text(10000, '') . ' in 10 rows', $request);
}

function test_cancelled_and_refunded_orders_count_as_on_the_orders_list()
{
	// The Orders list's total holds each order it lists, a cancelled one too, and says how much of it was refunded.
	$rows = array(side_read_sum_order(1, 5000), side_read_sum_order(2, 3000, '', 'complete', 1000), side_read_sum_order(3, 2000, '', 'cancelled', 9999), side_read_sum_order(4, 0, '', 'incomplete'));
	list(, $request) = side_read_sum_told(side_read_sum_site($rows), array('fields' => array('total')), $aside);
	pg_assert_contains(ws_ai_money_text(10000, '') . ' in 4 rows', $request);
	pg_assert_contains('complete ' . ws_ai_money_text(8000, '') . ' in 2', $request);
	pg_assert_contains('cancelled ' . ws_ai_money_text(2000, '') . ' in 1', $request);
	pg_assert_contains(ws_ai_money_text(3000, '') . ' of it was refunded, without it ' . ws_ai_money_text(7000, '') . ' is left', $request, 'never more than the order');
}

function test_a_list_without_money_has_no_sum()
{
	list($told, $request) = side_read_sum_told(side_read_sum_site(array(side_read_sum_order(1, 5000))), array('fields' => array('status')), $aside);
	pg_assert_true(!isset($told['added_up_by_the_site']));
	pg_assert_true(strpos($request, 'dded up by the site') === false);

	$rows = array(array('id' => 1, 'name' => 'A', 'total' => 7), array('id' => 2, 'name' => 'B', 'total' => 9));
	list(, $request) = side_read_sum_told(side_read_sum_site($rows, 'pages'), array('kind' => 'pages'), $aside);
	pg_assert_true(strpos($request, 'dded up by the site') === false, 'a count is no money');
}

function test_an_amount_that_is_not_read_leaves_its_field_without_a_sum()
{
	$sums = ws_side_read_sums_add(array(), array('price' => array('', 150), 'cost' => array('', 10)), 'x');
	$sums = ws_side_read_sums_add($sums, array('price' => null, 'cost' => array('', 20)), 'x');
	$told = ws_side_read_sums_told(array(array('sums' => $sums, 'sum_of' => array('price', 'cost'), 'whole' => true, 'kind' => 'products')));
	pg_assert_contains('No sum of price', $told);
	pg_assert_contains('cost ' . ws_ai_money_text(30, '') . ' in 2 rows', $told);
	pg_assert_true(strpos($told, ws_ai_money_text(150, '')) === false);

	// A price finer than a hundredth.
	pg_assert_same(array('price' => null), ws_side_read_row_amounts(array('price' => 9), array('price' => '0.085'), 'products'));
}

function test_the_sums_stay_out_of_the_rows()
{
	$aside = array('messages' => array());
	$read = side_read_sum_site(array(side_read_sum_order(1, 5000), side_read_sum_order(2, 100)));
	$told = ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'orders'), time() + 60);
	pg_assert_true(strpos(json_encode($told['rows']), WS_SIDE_READ_AMOUNTS) === false);
	pg_assert_contains(ws_ai_money_text(5100, '') . ' in 2 rows', $told['added_up_by_the_site'], 'a short list, handed over at once');

	// A request's own read is as it was.
	$raw = array('status' => 200, 'body' => array('data' => array(side_read_sum_order(1, 5000))));
	pg_assert_true(!isset(ws_ai_money_run($raw, 'orders')['body']['data'][0][WS_SIDE_READ_AMOUNTS]));

	$aside = array('messages' => array());
	// Told with the rows, so the reader notes none for a sum.
	$many = array();

	for ($i = 1; $i <= 120; $i++) {
		$many[] = side_read_sum_order($i, 100);
	}

	$told = ws_side_read_list_open(side_read_sum_site($many), $aside, array(), 'read_site', array('kind' => 'orders', 'fields' => 'total'), time() + 60);
	pg_assert_contains('totals.total', $told['the_site_adds_up']);
	pg_assert_true(!isset($told['added_up_by_the_site']), 'none of these is counted yet');
}

function test_a_second_pass_over_the_rows_tells_a_sum_once()
{
	$rows = array(side_read_sum_order(1, 5000), side_read_sum_order(2, 100));
	$read = side_read_sum_site($rows);
	$aside = array('messages' => array());

	foreach (array(array('total'), array('total', 'subtotal')) as $fields) {
		$told = ws_side_read_list_open($read, $aside, array(), 'read_site', array('kind' => 'orders', 'fields' => $fields), time() + 60);
		pg_assert_true(isset($told['rows']), 'a field not read yet opens the list again');
		ws_side_read_noted($read, $aside, array('found' => array()), 5, time() + 60);
	}

	$request = ws_side_read_told('Done.', '', array(), false, $aside);
	pg_assert_same(1, substr_count($request, 'totals.total ' . ws_ai_money_text(5100, '')), 'two of them would look like two amounts');
	pg_assert_same(1, substr_count($request, 'totals.subtotal ' . ws_ai_money_text(5100, '')));
}
