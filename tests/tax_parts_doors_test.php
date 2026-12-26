<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the named taxes an order keeps: the parts written beside a line's
 * tax by the checkout and the counter, those inside the charges, what goes
 * with a line that leaves, and each name's share of a discount and a return.
 * After every step the parts must come to the tax beside them
 * (tax_parts_doors_run()).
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

foreach (array('tax_inside', 'ecommerce', 'order_currency', 'charges_untaxed', 'tax_parts', 'tax_parts_order') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

// The steps of tests/helpers/tax_parts_doors_run.php for one order, each
// line's parts held against its tax. A line with parts and tax 0 may stand;
// one with tax and no parts only where $bare says so.
function tax_parts_doors_run(array $case, $bare = false)
{
	$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_parts_doors_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$steps = json_decode($printed, true);
	pg_assert_true(is_array($steps), 'the run answers: ' . substr($printed, 0, 500));

	foreach ((array) $steps as $number => $step) {
		pg_assert_same(0, $step['strays'], 'step ' . $number . ' leaves no parts of a line that is gone');

		foreach ($step['lines'] as $id => $line) {
			if ($line['parts'] || !$bare) {
				pg_assert_same($line['tax'], array_sum(array_column($line['parts'], 2)), 'step ' . $number . ', line ' . $id . ': the parts come to its tax');
			}
		}
	}

	return (array) $steps;
}

function tax_parts_doors_quebec()
{
	return array(1 => array('GST' => 5, 'QST' => 9.975));
}

function test_checkout_writes_the_names_beside_each_lines_tax()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'lines' => array(1 => array(1, 1999, 2), 2 => array(2, 333), 3 => array(3, 500)),
		'steps' => array(array('checkout'), array('checkout'), array('sql', "UPDATE tax_zone_taxes SET name = 'TPS' WHERE name = 'GST'"), array('sql', 'UPDATE order_items SET quantity = 3 WHERE id = 1'), array('checkout')),
	));

	pg_assert_same(array(array('GST', '5.000', 200), array('QST', '9.975', 399)), $steps[0]['lines'][1]['parts']);
	pg_assert_same(array(array('GST', '4.007', 13), array('QST', '7.993', 27)), $steps[0]['lines'][2]['parts'], 'a rate of its own in the proportions of the zone');
	pg_assert_same(array(), $steps[0]['lines'][3]['parts'], 'a product without tax has none');
	pg_assert_same('GST', $steps[2]['lines'][1]['parts'][0][0], 'a zone renamed later changes no order');
	pg_assert_same('TPS', $steps[4]['lines'][1]['parts'][0][0], 'a cart still open follows it');
}

function test_checkout_without_names_stores_nothing()
{
	$steps = tax_parts_doors_run(array(
		'lines' => array(1 => array(1, 1999, 2), 2 => array(2, 333)),
		'steps' => array(array('checkout'), array('placed', array('shipping' => 999)), array('charged')),
	), true);

	pg_assert_same(599, $steps[0]['lines'][1]['tax']);

	foreach ($steps as $step) {
		pg_assert_same(array(), $step['lines'][1]['parts']);
		pg_assert_same(array(), $step['charges']);
	}

	pg_assert_same(1, $steps[1]['queries'], 'one read says the order has no names');
	pg_assert_same(array(), $steps[2]['answer']);
}

function test_checkout_drops_the_names_with_the_tax()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'lines' => array(1 => array(1, 1999), 2 => array(1, 500)),
		'steps' => array(array('checkout'), array('left', 2), array('sql', 'DELETE FROM tax_zone_taxes'), array('checkout')),
	), true);

	pg_assert_same(2, count($steps[1]['lines'][1]['parts']), 'the line that stays keeps its parts');
	pg_assert_same(array(), $steps[3]['lines'][1]['parts'], 'a zone whose names were taken away');

	$exempt = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'exempt' => 1,
		'lines' => array(1 => array(1, 1999)),
		'steps' => array(array('sql', "INSERT INTO order_tax_parts (order_id, order_item_id, name, rate, amount, position) VALUES (50, 1, 'GST', '5.000', 0, 0)"), array('checkout')),
	));
	pg_assert_same(array(), $exempt[1]['lines'][1]['parts'], 'the box exempts the order');
}

function test_checkout_partly_exempt_order_names_the_taxed_lines_alone()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec() + array(2 => array('HST' => 13)),
		'exempt' => 1,
		'certificates' => array(array('CA', 'ON')),
		'ship_tos' => array(8 => array('CA', 'QC'), 9 => array('CA', 'ON')),
		'lines' => array(1 => array(1, 1999, 1, 8), 2 => array(1, 1999, 1, 9)),
		'steps' => array(array('checkout')),
	));

	pg_assert_same(299, $steps[0]['lines'][1]['tax']);
	pg_assert_same(2, count($steps[0]['lines'][1]['parts']));
	pg_assert_same(array('tax' => 0, 'parts' => array()), $steps[0]['lines'][2]);
}

function test_checkout_recipients_in_two_zones()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'ship_tos' => array(8 => array('CA', 'QC'), 9 => array('CA', 'ON')),
		'lines' => array(1 => array(1, 1000, 1, 8), 2 => array(1, 1000, 1, 9)),
		'steps' => array(array('checkout'), array('placed', array('shipping' => 1000))),
	), true);

	pg_assert_same(130, $steps[0]['lines'][2]['tax']);
	pg_assert_same(array(), $steps[0]['lines'][2]['parts'], 'its zone has no names');
	pg_assert_same(array('GST', 'QST', ''), array_column($steps[1]['charges'], 0), 'its share of the shipping stands without a name');
}

function test_checkout_prices_with_tax_yen_and_one_unit()
{
	$steps = tax_parts_doors_run(array('names' => tax_parts_doors_quebec(), 'include' => 1, 'lines' => array(1 => array(1, 1999, 2)), 'steps' => array(array('checkout'))));
	pg_assert_same(521, $steps[0]['lines'][1]['tax'], 'the tax inside the price');
	pg_assert_same(array(174, 347), array_column($steps[0]['lines'][1]['parts'], 2));

	$steps = tax_parts_doors_run(array('names' => array(1 => array('A' => 7.5, 'B' => 7.475)), 'currency' => 'JPY', 'step' => 100, 'lines' => array(1 => array(1, 150000)), 'steps' => array(array('checkout'))));
	pg_assert_same(22500, $steps[0]['lines'][1]['tax']);

	foreach (array_column($steps[0]['lines'][1]['parts'], 2) as $amount) {
		pg_assert_same(0, $amount % 100, 'whole yen');
	}

	$steps = tax_parts_doors_run(array('names' => array(1 => array('A' => 7.4875, 'B' => 7.4875)), 'lines' => array(1 => array(1, 7)), 'steps' => array(array('checkout'))));
	pg_assert_same(array(1, 0), array_column($steps[0]['lines'][1]['parts'], 2), 'one cent goes to the first');
}

function test_checkout_asks_as_often_for_forty_lines_as_for_one()
{
	$made = array();

	foreach (array(1, 40) as $count) {
		$steps = tax_parts_doors_run(array(
			'names' => tax_parts_doors_quebec(),
			'lines' => array_fill(1, $count, array(1, 1999)),
			'steps' => array(array('checkout'), array('checkout')),
		));
		// One UPDATE a line is the tax pass's own; the second pass finds every
		// row as it would write it.
		$made[] = array($steps[0]['queries'] - $count, $steps[1]['queries']);
	}

	pg_assert_same($made[0], $made[1]);
}

function test_counter_sale_names_the_shops_own_zone()
{
	$steps = tax_parts_doors_run(array(
		'names' => array(2 => array('CGST' => 6.5, 'SGST' => 6.5)),
		'lines' => array(1 => array(1, 1999, 3), 2 => array(2, 333), 3 => array(3, 100)),
		'steps' => array(array('counter')),
	));
	pg_assert_same(array(array('CGST', '6.500', 390), array('SGST', '6.500', 390)), $steps[0]['lines'][1]['parts']);

	$steps = tax_parts_doors_run(array('names' => tax_parts_doors_quebec(), 'lines' => array(1 => array(1, 1999)), 'steps' => array(array('counter'))), true);
	pg_assert_same(array(), $steps[0]['lines'][1]['parts'], 'its zone has no names');
}

function test_order_charges_and_discount_by_name()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'lines' => array(1 => array(1, 1999, 2), 2 => array(2, 333)),
		'steps' => array(array('checkout'), array('placed', array('discount' => 431, 'shipping' => 999, 'surcharge' => 120)), array('charged')),
	));

	$goods = 0;
	$charges = 0;

	foreach ($steps[2]['answer'] as $part) {
		if ($part['order_item_id'] === null) {
			$charges += $part['amount'];
		} else {
			$goods += $part['amount'];
		}
	}

	pg_assert_same($steps[1]['order_tax'], $goods, 'after the discount the names come to the tax of the order');
	pg_assert_true($steps[1]['order_tax'] < 639);
	pg_assert_same(array_sum(array_column($steps[1]['charges'], 2)), $charges);
	pg_assert_true($charges > 0);
}

function test_charge_taxes_are_the_invoices()
{
	defined('PG_ERP_ENTRY') || define('PG_ERP_ENTRY', true);
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
	mt_srand(20);

	for ($run = 0; $run < 400; $run++) {
		$step = ($run % 4 === 0) ? 100 : 1;
		$lines = array();

		for ($line = mt_rand(1, 5); $line > 0; $line--) {
			$lines[] = array('amount' => mt_rand(1, 9000) * $step, 'rate' => array(14.975, 12, 0, 5)[mt_rand(0, 3)], 'alone' => false);
		}

		foreach (pg_tax_by_rate($lines, $step) as $key => $tax) {
			$lines[$key]['tax'] = $tax;
		}

		$charges = array('shipping' => mt_rand(0, 2500) * $step, 'surcharge' => mt_rand(0, 300) * $step);
		$invoice = erp_order_charge_lines(array_map(function ($line) {
			return array('line_total' => $line['amount'], 'discount_amount' => 0, 'tax_rate' => $line['rate'], 'tax_total' => $line['tax']);
		}, $lines), array('shipping' => array('Shipping', $charges['shipping']), 'surcharge' => array('Surcharge', $charges['surcharge'])), true, array(), $step);
		$expected = array_sum(array_column(array_merge(...array_values($invoice)), 'tax_total'));

		pg_assert_same($expected, array_sum(pg_order_charge_taxes($lines, $charges, $step)), 'order ' . $run);
	}
}

function test_line_pieces_that_go_back_add_up_to_the_line()
{
	$parts = array(array('name' => 'GST', 'rate' => '5.000', 'amount' => 6), array('name' => 'QST', 'rate' => '9.975', 'amount' => 11));
	$sums = array(0, 0);
	$earlier = array();

	for ($piece = 0; $piece < 3; $piece++) {
		foreach (array_column(pg_line_tax_parts_back($parts, 3, 1, $earlier), 'amount') as $key => $amount) {
			$sums[$key] += $amount;
		}

		$earlier[] = 1;
	}

	pg_assert_same(array(6, 11), $sums);
	pg_assert_same(array(0, 0), array_column(pg_line_tax_parts_back($parts, 3, 1, $earlier), 'amount'), 'nothing is left');
	pg_assert_same(array(6, 11), array_column(pg_line_tax_parts_back($parts, 3, 3), 'amount'), 'the whole line');
}

function test_return_takes_the_share_of_its_goods()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'lines' => array(1 => array(1, 37, 3), 2 => array(1, 1000)),
		'steps' => array(
			array('checkout'), array('placed', array()),
			array('sql', 'INSERT INTO order_returns VALUES (1, 50, 100), (2, 50, 200), (3, 50, 0)'),
			array('sql', 'INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (1, 1, 1), (2, 1, 1), (3, 1, 1)'),
			array('return', 1), array('return', 2), array('return', 3),
		),
	));
	$back = array();

	foreach (array(4, 5, 6) as $step) {
		foreach ($steps[$step]['answer'] as $part) {
			pg_assert_same(1, $part['order_item_id']);
			$back[$part['name']] = ($back[$part['name']] ?? 0) + $part['amount'];
		}
	}

	pg_assert_same(array_column($steps[0]['lines'][1]['parts'], 2, 0), $back);
}

function test_refund_takes_each_names_share_of_the_money_back()
{
	$steps = tax_parts_doors_run(array(
		'names' => tax_parts_doors_quebec(),
		'lines' => array(1 => array(1, 10000)),
		'steps' => array(
			array('checkout'), array('placed', array()), array('charged'), array('back'),
			array('sql', 'UPDATE orders SET refunded_amount = total / 2'), array('back'),
			array('sql', 'UPDATE orders SET refunded_amount = total'), array('back'),
		),
	));

	pg_assert_same(array(), $steps[3]['answer'], 'nothing came back');
	pg_assert_same(array(250, 499), array_column($steps[5]['answer'], 'amount'), 'half of the money');
	pg_assert_same($steps[2]['answer'], $steps[7]['answer'], 'all of it');
	pg_assert_same($steps[1]['lines'], $steps[7]['lines'], 'the parts as sold stay');
}

function test_doors_that_write_or_drop_a_line_call_the_module()
{
	$source = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};
	$renewal = $source('includes/fn/subscription_renewal.php');
	$written = strpos($renewal, 'INSERT INTO order_items (');
	pg_assert_true(strpos($renewal, 'pg_order_line_tax_parts_save($order_id, array($line_id =>', $written) !== false, 'a renewal');

	$completion = $source('includes/fn/order_completion.php');
	pg_assert_true(strpos($completion, 'pg_order_charge_tax_parts_save($order_id)') > strpos($completion, 'pg_order_drop_saved_lines($order_id)'), 'the charges once the saved lines are gone');

	$local = $source('includes/fn/local_order.php');
	pg_assert_contains('pg_local_order_tax_parts_save($order_id, $lines);', $local, 'the counter and POST /orders');

	$ecommerce = $source('includes/fn/ecommerce.php');
	$remove = strpos($ecommerce, 'function remove_order_item(');
	pg_assert_contains('pg_tax_parts_lines_left($order_item_id);', substr($ecommerce, $remove, 1500));
	$drop = strpos($ecommerce, 'function pg_order_drop_saved_lines(');
	pg_assert_contains('pg_tax_parts_lines_left($ids);', substr($ecommerce, $drop, 1800));
	pg_assert_contains("pg_tax_parts_lines_left(\$line['id']);", $source('includes/fn/cart_held.php'));
	pg_assert_contains('pg_tax_parts_lines_left($order_item_id);', $source('remove_item_from_cart.php'));
	pg_assert_contains('pg_tax_parts_open_carts_clear()', $source('includes/fn/open_cart_tax.php'));
}
