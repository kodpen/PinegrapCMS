<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stock Planning (includes/erp/stock_plan.php) counts the goods used in a
 * make as units gone that day, beside the orders and the sales invoices: a
 * product that is only ever used has a speed and is no dead stock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/erp/bootstrap.php';

function erp_stock_plan_makes_test_line($direction, $status, $date, $product_id, $quantity)
{
	return array('source' => 'make', 'direction' => $direction, 'status' => $status, 'date' => $date, 'product_id' => $product_id, 'quantity' => $quantity);
}

function test_erp_stock_plan_counts_the_goods_used_in_a_make()
{
	$sale = array('source' => 'invoice', 'status' => 'issued', 'direction' => 'sales', 'doc_type' => 'invoice', 'order_id' => 0, 'date' => '2026-12-10', 'product_id' => 1, 'quantity' => '2.0000');
	$tracked = array(1 => true, 2 => true);

	pg_assert_same(array('2026-12-10' => array(1 => 9), '2026-12-11' => array(1 => 3)), erp_stock_plan_count_units(array(
		$sale,
		erp_stock_plan_makes_test_line('out', 'done', '2026-12-10', 1, '7.0000'),
		erp_stock_plan_makes_test_line('out', 'done', '2026-12-11', 1, '3.0000'),
	), $tracked, array()), 'used and sold on one day are added');

	pg_assert_same(array(), erp_stock_plan_count_units(array(
		erp_stock_plan_makes_test_line('in', 'done', '2026-12-10', 2, '7.0000'),
		erp_stock_plan_makes_test_line('out', 'cancelled', '2026-12-10', 1, '7.0000'),
		erp_stock_plan_makes_test_line('out', 'done', '2026-12-10', 3, '7.0000'),
	), $tracked, array()), 'not what came out, not an undone make, not a product without a count');
}

function test_erp_stock_plan_used_goods_have_a_speed_and_are_no_dead_stock()
{
	$lines = array();

	for ($back = 1; $back <= 56; $back++) {
		$lines[] = erp_stock_plan_makes_test_line('out', 'done', erp_stock_plan_shift_day('2026-12-28', -$back), 1, '2.0000');
	}

	$units = erp_stock_plan_count_units($lines, array(1 => true), array());
	$days = array();

	foreach ($units as $day => $sold) {
		$days[$day] = array('sold' => $sold[1], 'stock' => null);
	}

	pg_assert_same(2.0, (float) erp_stock_plan_speed($days, '2026-12-28', '2025-11-01'), 'two used a day');
	pg_assert_true(erp_stock_plan_dead(40, null, '2025-11-01', '2026-12-28', 90, 500)['dead'], 'never sold and never used');
	pg_assert_false(erp_stock_plan_dead(40, (string) max(array_keys($units)), '2025-11-01', '2026-12-28', 90, 500)['dead'], 'used yesterday');
}

function test_erp_stock_plan_reads_the_makes_of_the_days()
{
	$sql = erp_stock_plan_makes_sql('2026-12-01', '2026-12-19');

	pg_assert_contains("mi.direction = 'out'", $sql, 'what went in');
	pg_assert_contains("m.status = 'done'", $sql, 'not an undone make');
	pg_assert_contains("m.make_date >= '2026-12-01'", $sql, 'from the first day');
	pg_assert_contains("m.make_date <= '2026-12-19'", $sql, 'to the last');
}
