<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for advance orders that wait for their day: what the pick waves
 * (includes/fn/pick_waves.php) and the automatic carrier label
 * (includes/fn/shipment_label_auto.php) ask the database, and the day an
 * address counts from. No database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');

function preorder_address_wait_test_body($file, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

function test_preorder_address_wait_wave_leaves_it_out()
{
	$body = preorder_address_wait_test_body('pick_waves.php', 'pg_pick_waiting_addresses');

	pg_assert_contains('pg_preorder_address_waits_sql(', $body, 'an address with only unreleased books is not picked');
	pg_assert_contains('$ship_to_ids === null', $body, 'a scanned order still opens');
}

function test_preorder_address_wait_ship_by_counts_from_the_day()
{
	$paid = mktime(10, 0, 0, 11, 1, 2026);
	$out = mktime(0, 0, 0, 12, 15, 2026);

	pg_assert_same(mktime(0, 0, 0, 12, 17, 2026), pg_pick_waiting_ship_by(0, $paid, $out, 2), 'two handling days after the book is out');
	pg_assert_same(mktime(0, 0, 0, 11, 3, 2026), pg_pick_waiting_ship_by(0, $paid, 0, 2), 'an order from stock counts from its payment');
	pg_assert_same($out, pg_pick_waiting_ship_by(mktime(0, 0, 0, 11, 5, 2026), $paid, $out, 2), 'its own ship date before the day is the day');
	pg_assert_same(mktime(0, 0, 0, 12, 20, 2026), pg_pick_waiting_ship_by(mktime(0, 0, 0, 12, 20, 2026), $paid, $out, 2), 'a later ship date stays');
}

function test_preorder_address_wait_label_is_counted_from_the_day()
{
	$sql = pg_shipment_label_auto_ready_sql('(FROM_DAY)');

	pg_assert_contains('GREATEST(' . pg_shipment_label_auto_payable_sql() . ', (FROM_DAY))', $sql, 'the later of payment and the day');
	pg_assert_contains('WHEN ' . pg_shipment_label_auto_payable_sql() . ' <= 0 THEN 0', $sql, 'an unpaid order is never ready');
	pg_assert_same(pg_shipment_label_auto_payable_sql(), pg_shipment_label_auto_ready_sql('0'), 'without advance orders the payment alone');

	$body = preorder_address_wait_test_body('shipment_label_auto.php', 'pg_shipment_label_auto_candidates');

	pg_assert_contains('pg_preorder_address_waits_sql(', $body, 'no label is bought before the book exists');
	pg_assert_contains('pg_preorder_order_days(', $body, 'an order placed long before its day is still found');
}

function test_preorder_address_wait_moved_day_keeps_the_right_open()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');

	$bag = array('waits' => '1', 'day' => '2027-09-24');
	$mug = array('waits' => '0', 'day' => null);

	pg_assert_same(array('day' => '', 'all' => false), pg_preorder_address_wait_of(array()), 'an address without lines waits for nothing');
	pg_assert_same(array('day' => '', 'all' => false), pg_preorder_address_wait_of(array($mug)), 'goods from stock do not wait');
	pg_assert_same(array('day' => '2027-09-24', 'all' => true), pg_preorder_address_wait_of(array($bag, array('waits' => '1', 'day' => '2027-03-01'))), 'the last of the goods counts');
	pg_assert_same(array('day' => '2027-09-24', 'all' => false), pg_preorder_address_wait_of(array($mug, $bag)), 'one line can be sent now');

	$planned = array('delivered' => '', 'ship_date' => '2026-11-20', 'delivery_date' => '2026-11-25');

	pg_assert_false(pg_return_window($planned, '2026-12-28')['open'], 'by the day planned at the sale the period is over');
	pg_assert_true(pg_return_window(pg_return_dates_not_out($planned, '2027-09-24'), '2026-12-28')['open'], 'the goods come later: it is open');
	pg_assert_same($planned, pg_return_dates_not_out($planned, ''), 'nothing waits: the sale\'s own dates');
	pg_assert_same('2026-11-20', pg_return_dates_not_out($planned, '2026-10-01')['ship_date'], 'an earlier day moves nothing');

	$body = preorder_address_wait_test_body('returns.php', 'pg_return_delivery_state');

	pg_assert_contains('pg_return_dates_not_out($dates, $not_out[\'day\'])', $body, 'the delivery reads it');
	pg_assert_contains('$part_sent || (!$has_left && ($shipped_quantity <= 0))', $body, 'also after other goods of the address were sent');
	pg_assert_contains("pg_order_line_units_left_sql('order_items')", preorder_address_wait_test_body('preorder.php', 'pg_preorder_address_wait'), 'goods that were sent or refunded wait for nothing');
	pg_assert_contains("\$not_out['all'] ? ''", $body, 'goods that are not out have not left');
}
