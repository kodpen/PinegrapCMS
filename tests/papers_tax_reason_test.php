<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line "No tax: delivered to" of an order whose lines keep why
 * they were sold without tax (order_items.tax_reason): the reason decides,
 * whatever became of the zones and the products since. The orders run through
 * the checkout's own tax pass in tests/helpers/tax_parts_doors_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A Canadian shop: Norway in a zone of 0 %, the United States and France in
// none. The order is placed at 1800000000.
function papers_tax_reason_test_run(array $case)
{
	$case += array(
		'reason' => 1,
		'countries' => array('NO' => '0.000', 'US' => null, 'FR' => null),
		'products' => array(4 => array('tax_rate' => '0.000')),
		'ship_tos' => array(7 => array('CA', 'QC'), 8 => array('NO', ''), 9 => array('US', 'TX'), 10 => array('FR', '')),
	);
	$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_parts_doors_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$steps = json_decode($printed, true);
	pg_assert_true(is_array($steps), 'the run answers: ' . substr($printed, 0, 500));

	return (array) $steps;
}

const PAPERS_TAX_REASON_PLACED = "UPDATE orders SET status = 'complete'";

// The same orders in a database with the column and in one without it.
function test_papers_tax_reason_says_what_was_said_before()
{
	$orders = array(
		'to the United States' => array(array(1 => array(1, 1000, 1, 9)), array('US')),
		'to two countries, one twice' => array(array(1 => array(1, 1000, 1, 10), 2 => array(1, 1000, 1, 9), 3 => array(2, 500, 1, 10)), array('FR')),
		'taxed and outside' => array(array(1 => array(1, 1000, 1, 7), 2 => array(1, 1000, 1, 9)), array('US')),
		'a zone of 0 %' => array(array(1 => array(1, 1000, 1, 8)), array()),
		'at home' => array(array(1 => array(1, 1000, 1, 7)), array()),
		'exempt goods alone' => array(array(1 => array(3, 1000, 1, 9), 2 => array(4, 1000, 1, 9)), array()),
		'exempt goods beside taxable ones' => array(array(1 => array(3, 1000, 1, 10), 2 => array(1, 1000, 1, 9)), array('US')),
		'a free gift' => array(array(1 => array(1, 0, 1, 9)), array()),
	);
	$orders['to two countries, one twice'][1] = array('FR', 'US');

	foreach ($orders as $name => $order) {
		$case = array('lines' => $order[0], 'steps' => array(array('checkout'), array('outside'), array('sql', PAPERS_TAX_REASON_PLACED), array('outside')));

		foreach (array(1 => 'with reasons', 0 => 'without the column') as $reason => $kind) {
			$steps = papers_tax_reason_test_run(array('reason' => $reason) + $case);
			pg_assert_same($order[1], $steps[1]['answer'], $name . ', open, ' . $kind);
			pg_assert_same($order[1], $steps[3]['answer'], $name . ', placed, ' . $kind);
		}
	}

	$exempt = papers_tax_reason_test_run(array('exempt' => 1, 'lines' => array(1 => array(1, 1000, 1, 9)), 'steps' => array(array('checkout'), array('outside'))));
	pg_assert_same(array(), $exempt[1]['answer'], 'an exempt order has its own reason');
}

// What is changed after the sale changes nothing for an order with reasons;
// one without them is asked as before.
function test_papers_tax_reason_outlives_the_zones_and_the_products()
{
	$changes = array(
		'a zone lost a place since' => array(array('shrunk' => '1900000000'), 'SELECT 1', array()),
		'the country got a zone since' => array(array(), 'INSERT INTO tax_zones_countries_xref (tax_zone_id, country_id) VALUES (2, 11)', array()),
		'the product is not taxed any more' => array(array(), 'UPDATE products SET taxable = 0', array()),
		'the product is gone' => array(array(), 'DELETE FROM products', array()),
	);

	foreach ($changes as $name => $change) {
		$case = $change[0] + array('lines' => array(1 => array(1, 1000, 1, 9)), 'steps' => array(array('checkout'), array('sql', PAPERS_TAX_REASON_PLACED), array('sql', $change[1]), array('outside')));

		pg_assert_same(array('US'), papers_tax_reason_test_run($case)[3]['answer'], $name);
		pg_assert_same($change[2], papers_tax_reason_test_run(array('reason' => 0) + $case)[3]['answer'], $name . ', an order without a reason');
	}

	// Exempt goods made taxable since, and a zone of 0 % taken away.
	foreach (array(array(3, 9, 'UPDATE products SET taxable = 1'), array(1, 8, 'DELETE FROM tax_zones_countries_xref WHERE country_id = 10')) as $now) {
		$case = array('lines' => array(1 => array($now[0], 1000, 1, $now[1])), 'steps' => array(array('checkout'), array('sql', PAPERS_TAX_REASON_PLACED), array('sql', $now[2]), array('outside')));
		pg_assert_same(array(), papers_tax_reason_test_run($case)[3]['answer'], 'never a wrong reason: ' . $now[2]);
	}
}

function test_papers_tax_reason_collected_at_the_shop()
{
	$case = array('lines' => array(1 => array(1, 1000, 1, 9), 2 => array(1, 1000, 1, 10)), 'steps' => array(
		array('sql', 'INSERT INTO shipping_methods (id, stock_location_id) VALUES (3, 2), (4, NULL)'),
		array('sql', 'UPDATE ship_tos SET shipping_method_id = 3 WHERE id = 9'),
		array('sql', 'UPDATE ship_tos SET shipping_method_id = 4 WHERE id = 10'),
		array('checkout'), array('outside'),
	));
	$steps = papers_tax_reason_test_run($case);

	pg_assert_same(array(1 => 'no_zone', 2 => 'no_zone'), $steps[3]['reasons']);
	pg_assert_same(array('FR'), $steps[4]['answer'], 'the one that was sent');
	pg_assert_same(array('FR'), papers_tax_reason_test_run(array('reason' => 0) + $case)[4]['answer']);
}

function test_papers_tax_reason_one_query_for_the_lines()
{
	$few = papers_tax_reason_test_run(array('lines' => array(1 => array(1, 1000, 1, 9)), 'steps' => array(array('checkout'), array('outside'))));
	$many = papers_tax_reason_test_run(array('lines' => array_fill(1, 30, array(1, 1000, 1, 9)), 'steps' => array(array('checkout'), array('outside'))));

	pg_assert_same($few[1]['queries'], $many[1]['queries'], 'thirty lines cost what one does');
}
