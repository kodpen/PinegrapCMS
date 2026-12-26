<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders the Order Report lists a part at a time
 * (includes/fn/order_report_rows.php): the ids a button carries, the groups
 * in their chosen order, the orders filed under them, and an order's row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $order_report_rows_name => $order_report_rows_value) {
	if (!defined($order_report_rows_name)) {
		define($order_report_rows_name, $order_report_rows_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report_rows.php');

function order_report_rows_order($id, $total)
{
	return pg_order_report_order(array('id' => $id, 'order_number' => 1000 + $id, 'order_date' => 1700000000, 'status' => 'complete', 'subtotal' => $total, 'total' => $total));
}

function test_order_report_rows_ids_are_carried_whole()
{
	pg_assert_same('', pg_order_report_pack_ids(array()));
	pg_assert_same('a 1 -5 zz', pg_order_report_pack_ids(array(10, 11, 6, 6 + 1295)), 'each id by its distance from the one before');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	// The script reads what the server wrote, and writes it the same way.
	$ids = array(4294967295, 1, 120000, 119999, 35, 36, 37);
	$script = "var window = {}; var document = {readyState: 'loading', addEventListener: function () {}};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_report_view.js') . "\n"
		. 'var ids = window.pgReportView.unpackIds(' . json_encode(pg_order_report_pack_ids($ids)) . ");\n"
		. 'console.log(JSON.stringify([ids, window.pgReportView.packIds(ids)]));';
	$file = tempnam(sys_get_temp_dir(), 'pgrows');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array($ids, pg_order_report_pack_ids($ids)), json_decode(implode("\n", $out), true));
}

function test_order_report_rows_sums_do_not_ask_what_is_kept()
{
	foreach (array('the order' => null, 'its id' => 'id', 'nothing' => false) as $what => $kept) {
		$groups = array();
		$index = array();

		foreach (array(array('TX', 1, 500), array('NY', 2, 700), array('TX', 3, 100)) as $one) {
			pg_order_report_file($groups, $index, array(array($one[0])), order_report_rows_order($one[1], $one[2]), ($kept === 'id') ? $one[1] : $kept);
		}

		pg_assert_same(array(600, 700), array_column($groups, 'total'), $what . ' kept: the groups\' totals');
		pg_assert_same(array(2, 1), array_column($groups, 'count'), $what . ' kept: their orders');

		if ($kept === 'id') {
			pg_assert_same(array(1, 3, 2), pg_order_report_listed($groups), 'group after group');
			pg_assert_same(array(2, 1, 3), pg_order_report_listed(pg_order_report_sort_groups($groups, array('total'))), 'the largest group first');
			pg_assert_same(array(1, 3, 2), pg_order_report_listed(pg_order_report_sort_groups($groups, array(''))), 'a level kept in its own order');
		} elseif ($kept === false) {
			pg_assert_same(array(), pg_order_report_listed($groups), 'a report without its orders holds none');
		}
	}
}

function test_order_report_rows_each_level_sorts_on_its_own()
{
	$groups = array();
	$index = array();

	foreach (array(array('2025', 'a', 1, 10), array('2025', 'b', 2, 30), array('2026', 'a', 3, 90), array('2026', 'b', 4, 20)) as $one) {
		pg_order_report_file($groups, $index, array(array($one[0], $one[1])), order_report_rows_order($one[2], $one[3]), $one[2]);
	}

	pg_assert_same(array(3, 4, 1, 2), pg_order_report_listed(pg_order_report_sort_groups($groups, array('total', ''))));
	pg_assert_same(array(2, 1, 3, 4), pg_order_report_listed(pg_order_report_sort_groups($groups, array('', 'total'))));
}

function test_order_report_rows_an_order_under_its_group()
{
	$view = pg_order_report_rows_view(array('levels' => 2, 'whole' => 1000, 'charge' => array('surcharge'), 'sale' => true, 'report' => 5));
	$row = pg_order_report_order_row(order_report_rows_order(7, 250), $view, '/panel/view_order_report.php?id=5');

	pg_assert_contains('<td colspan="2">&nbsp;</td>', $row, 'in from its levels');
	pg_assert_contains('<a href="view_order.php?id=7&amp;send_to=' . h(urlencode('/panel/view_order_report.php?id=5')) . '">1007</a>', $row, 'the order comes back to the report');
	pg_assert_contains(h(pg_order_report_share_text(250, 1000)), $row, 'its share is of the group\'s whole total');
	pg_assert_same(14, substr_count($row, '<td'), 'the group cell, number, date and eleven figures');
	pg_assert_false(strpos(pg_order_report_order_row(order_report_rows_order(7, 250), $view, ''), '<a ') !== false, 'no link without the commerce right');
	pg_assert_contains('[' . lang('Incomplete') . ']', pg_order_report_order_row(array('order_number' => 0) + order_report_rows_order(7, 250), $view, ''), 'a cart has no number');
}

function test_order_report_rows_view_takes_only_what_shapes_a_row()
{
	pg_assert_same(array('levels' => 3, 'whole' => 0, 'charge' => array('surcharge'), 'sale' => array(), 'report' => 0),
		pg_order_report_rows_view(array('levels' => 9, 'whole' => array(1), 'charge' => array('surcharge', 'card_number', array('x')), 'report' => -4)));
	pg_assert_same(0, pg_order_report_rows_view('x')['levels']);
}

function test_order_report_rows_ask_for_the_reports_right()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/lists.php');
	$start = strpos($source, 'function pg_panel_order_report_orders(');
	$gate = strpos($source, '(USER_ROLE == 3) && !USER_MANAGE_ECOMMERCE_REPORTS', (int) $start);

	pg_assert_true(($start !== false) && ($gate !== false) && ($gate < strpos($source, 'pg_order_report_read_orders(')), 'before any order is read');
}
