<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for why an order line was sold without tax (order_items.tax_reason,
 * includes/fn/order_tax_reason.php): the codes and the order they are asked
 * in, the doors that write them, and that no figure of a line moves for it.
 * The doors run in tests/helpers/tax_parts_doors_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/exact_columns.php');

function order_tax_reason_test_of(array $sale = array(), array $product = array())
{
	return pg_order_tax_reason($product + array('taxable' => '1', 'tax_rate' => null, 'tax_class' => 'standard'), $sale + array(
		'tax_on' => true, 'rate' => 0.0, 'mode' => 'taxed', 'ship_to_id' => 4, 'country' => 'FR', 'site_country' => 'DE', 'zone_rate' => false, 'list_country' => '', 'date' => '2027-02-01'));
}

// A shop in Quebec (14.975 %, the rest of Canada 13 %): Norway in a zone of
// 0 %, the United States and France in none.
function order_tax_reason_test_run(array $case)
{
	$case += array(
		'reason' => 1,
		'countries' => array('NO' => '0.000', 'US' => null, 'FR' => null),
		'products' => array(4 => array('tax_rate' => '0.000'), 5 => array('tax_class' => 'zero')),
		'ship_tos' => array(7 => array('CA', 'QC'), 8 => array('NO', ''), 9 => array('US', 'TX')),
	);
	$printed = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_parts_doors_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1');
	$steps = json_decode($printed, true);
	pg_assert_true(is_array($steps), 'the run answers: ' . substr($printed, 0, 500));

	return (array) $steps;
}

// Each product at each address: 11 to 13 in Quebec, 21 to 23 in Norway, 31
// to 33 in Texas; the last digit a taxed product, one that is not taxable and
// one at 0 %.
function order_tax_reason_test_lines()
{
	$lines = array();

	foreach (array(1 => 7, 2 => 8, 3 => 9) as $ten => $ship_to_id) {
		foreach (array(1 => 1, 2 => 3, 3 => 4) as $one => $product_id) {
			$lines[$ten * 10 + $one] = array($product_id, 1999, 2, $ship_to_id);
		}
	}

	return $lines;
}

function test_order_tax_reason_codes_fit_the_column()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains("VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT ''", substr($source, strpos($source, 'function upgrade_2026_11_0_order_line_tax_reason(')));
	pg_assert_same('ascii_bin', pg_exact_columns()['order_items']['tax_reason'] ?? '');
	pg_assert_same(array('goods_exempt', 'goods_zero', 'buyer_exempt', 'reverse_charge', 'no_zone', 'zone_zero'), array_keys(pg_order_tax_reasons()), 'a stored code is never renamed');

	foreach (array_keys(pg_order_tax_reasons()) as $code) {
		pg_assert_same(1, preg_match('/^[a-z_]{1,16}$/', $code), $code);
	}
}

function test_order_tax_reason_one_fact_at_a_time()
{
	pg_assert_same('goods_exempt', order_tax_reason_test_of(array('zone_rate' => '19.000'), array('taxable' => '0')));
	pg_assert_same('goods_zero', order_tax_reason_test_of(array('zone_rate' => '19.000'), array('tax_rate' => '0.000')));
	pg_assert_same('goods_zero', order_tax_reason_test_of(array('zone_rate' => 20.0, 'list_country' => 'FR'), array('tax_class' => 'zero')), 'a class of 0 on the list');
	pg_assert_same('buyer_exempt', order_tax_reason_test_of(array('zone_rate' => '19.000', 'mode' => 'exempt')));
	pg_assert_same('reverse_charge', order_tax_reason_test_of(array('zone_rate' => '20.000', 'mode' => 'reverse_charge')));
	pg_assert_same('no_zone', order_tax_reason_test_of());
	pg_assert_same('zone_zero', order_tax_reason_test_of(array('zone_rate' => '0.000')));
}

function test_order_tax_reason_is_empty_where_nothing_explains_it()
{
	pg_assert_same('', order_tax_reason_test_of(array('rate' => 19.0, 'zone_rate' => '19.000')), 'a taxed line');
	pg_assert_same('', order_tax_reason_test_of(array('tax_on' => false), array('taxable' => '0')), 'the shop takes no tax');
	pg_assert_same('', order_tax_reason_test_of(array('country' => '')), 'an address not known yet');
	pg_assert_same('', order_tax_reason_test_of(array('zone_rate' => '19.000'), array('taxable' => null)), 'a product that is gone is not an exempt one');
	pg_assert_same('no_zone', order_tax_reason_test_of(array(), array('taxable' => null)), 'its address still speaks');
	pg_assert_same('', order_tax_reason_test_of(array('zone_rate' => '19.000')), 'an amount kept without tax');
	pg_assert_same('', order_tax_reason_test_of(array('zone_rate' => '19.000', 'mode' => 'reverse_charge', 'country' => 'DE')), 'goods that stay in the seller\'s country');
	pg_assert_same('no_zone', order_tax_reason_test_of(array(), array('tax_class' => 'zero')), 'a class says nothing outside the list');
	pg_assert_same('zone_zero', order_tax_reason_test_of(array('zone_rate' => '0.000'), array('tax_rate' => '')), 'an empty rate is no rate of 0');
}

function test_order_tax_reason_two_facts_at_once()
{
	$goods = array('taxable' => '0', 'tax_rate' => '0.000');
	pg_assert_same('goods_exempt', order_tax_reason_test_of(array('mode' => 'exempt'), $goods), 'not taxable before a rate of 0');

	foreach (array(array('mode' => 'exempt'), array('mode' => 'reverse_charge'), array(), array('zone_rate' => '0.000')) as $sale) {
		pg_assert_same('goods_exempt', order_tax_reason_test_of($sale, array('taxable' => '0')), 'the goods first');
		pg_assert_same('goods_zero', order_tax_reason_test_of($sale, array('tax_rate' => '0.000')), 'the goods first');
	}

	foreach (array(false, '0.000') as $zone_rate) {
		pg_assert_same('buyer_exempt', order_tax_reason_test_of(array('mode' => 'exempt', 'zone_rate' => $zone_rate)), 'the buyer before the address');
		pg_assert_same('reverse_charge', order_tax_reason_test_of(array('mode' => 'reverse_charge', 'zone_rate' => $zone_rate)), 'the buyer before the address');
	}
}

function test_order_tax_reason_the_checkout_writes_it()
{
	$steps = order_tax_reason_test_run(array(
		'lines' => order_tax_reason_test_lines(),
		'steps' => array(array('checkout'), array('counter reasons'), array('renewal reasons')),
	));
	$reasons = array(
		11 => '', 12 => 'goods_exempt', 13 => 'goods_zero',
		21 => 'zone_zero', 22 => 'goods_exempt', 23 => 'goods_zero',
		31 => 'no_zone', 32 => 'goods_exempt', 33 => 'goods_zero',
	);

	pg_assert_same($reasons, $steps[0]['reasons']);
	pg_assert_same($reasons, $steps[2]['answer'], 'a renewal of the same day says the same');
	pg_assert_same(array(11 => '', 12 => 'goods_exempt', 13 => 'goods_zero', 21 => '', 22 => 'goods_exempt', 23 => 'goods_zero', 31 => '', 32 => 'goods_exempt', 33 => 'goods_zero'),
		$steps[1]['answer'], 'the counter taxes every line in the store\'s own zone');
}

function test_order_tax_reason_of_a_box_and_a_certificate()
{
	$lines = order_tax_reason_test_lines();
	$steps = order_tax_reason_test_run(array('exempt' => 1, 'lines' => $lines, 'steps' => array(array('checkout'), array('counter reasons'), array('renewal reasons'))));
	$reasons = array();

	foreach (array_keys($lines) as $id) {
		$reasons[$id] = array(1 => 'buyer_exempt', 2 => 'goods_exempt', 3 => 'goods_zero')[$id % 10];
	}

	pg_assert_same($reasons, $steps[0]['reasons'], 'the whole order');
	pg_assert_same($reasons, $steps[1]['answer'], 'a counter sale without tax');
	pg_assert_same($reasons, $steps[2]['answer'], 'a renewal');

	$steps = order_tax_reason_test_run(array('exempt' => 1, 'certificates' => array(array('US', 'TX')), 'lines' => $lines, 'steps' => array(array('checkout'))));
	pg_assert_same(array(11 => '', 21 => 'zone_zero', 31 => 'buyer_exempt', 32 => 'goods_exempt'), array_intersect_key($steps[0]['reasons'], array(11 => 1, 21 => 1, 31 => 1, 32 => 1)),
		'a certificate speaks for its own place alone');
}

function test_order_tax_reason_of_the_reverse_charge_and_the_list()
{
	$case = array(
		'by_country' => 1,
		'ship_tos' => array(7 => array('CA', 'QC'), 8 => array('FR', '')),
		'lines' => array(1 => array(1, 1000, 1, 7), 2 => array(1, 1000, 1, 8), 3 => array(5, 1000, 1, 8), 4 => array(5, 1000, 1, 7)),
		'steps' => array(array('checkout')),
	);

	pg_assert_same(array(1 => '', 2 => '', 3 => 'goods_zero', 4 => ''), order_tax_reason_test_run($case)[0]['reasons'], 'France is taxed by the list, a class of 0 by nobody else');
	pg_assert_same(array(1 => 'buyer_exempt', 2 => 'buyer_exempt', 3 => 'goods_zero', 4 => 'buyer_exempt'), order_tax_reason_test_run(array('exempt' => 1) + $case)[0]['reasons']);
	pg_assert_same(array(1 => 'reverse_charge', 2 => 'reverse_charge', 3 => 'goods_zero', 4 => 'reverse_charge'), order_tax_reason_test_run(array('exempt' => 1, 'vat_id' => 'FR40303265045') + $case)[0]['reasons'],
		'a shop outside the EU has no member state whose goods stay taxed');
}

// The code follows the cart: it goes with the statement that taxes the line.
function test_order_tax_reason_follows_the_cart()
{
	$steps = order_tax_reason_test_run(array(
		'lines' => array(1 => array(1, 1000, 1, 9), 2 => array(1, 1000)),
		'billing' => array('', ''),
		'steps' => array(
			array('checkout'),
			array('sql', "UPDATE ship_tos SET country = 'CA', state = 'QC' WHERE id = 9"), array('checkout'),
			array('sql', "UPDATE orders SET tax_exempt = 1"), array('checkout'),
			array('sql', "UPDATE orders SET tax_exempt = 0"), array('checkout'),
			array('sql', 'UPDATE order_items SET saved_for_later = 1, ship_to_id = 8 WHERE id = 1'), array('checkout'),
			array('sql', "DELETE FROM tax_zones_countries_xref WHERE country_id = 10"), array('checkout'),
		),
	));

	pg_assert_same(array(1 => 'no_zone', 2 => ''), $steps[0]['reasons'], 'no address, no reason');
	pg_assert_same('', $steps[2]['reasons'][1], 'taxed again');
	pg_assert_same(150, $steps[2]['lines'][1]['tax']);
	pg_assert_same(array(1 => 'buyer_exempt', 2 => 'buyer_exempt'), $steps[4]['reasons']);
	pg_assert_same('', $steps[6]['reasons'][1]);
	pg_assert_same('zone_zero', $steps[8]['reasons'][1], 'a line saved for later is told like the others');
	pg_assert_same($steps[8]['figures'], $steps[10]['figures']);
	pg_assert_same('no_zone', $steps[10]['reasons'][1], 'another reason for the same tax is written too');
}

// A line whose tax is right already is not written again: a reason that is
// missing, old or due no more is a difference like a wrong rate.
function test_order_tax_reason_alone_makes_a_line_written()
{
	$lines = array(1 => array(1, 1000, 1, 7), 2 => array(1, 1000, 1, 9), 3 => array(3, 1000, 1, 7));
	$right = array(1 => '', 2 => 'no_zone', 3 => 'goods_exempt');
	$steps = array(array('checkout'));

	foreach (array("tax_reason = ''", "tax_reason = 'zone_zero'", 'tax_reason = NULL') as $set) {
		$steps[] = array('sql', 'UPDATE order_items SET ' . $set);
		$steps[] = array('checkout');
	}

	$steps = order_tax_reason_test_run(array('lines' => $lines, 'steps' => $steps));

	foreach (array(0, 2, 4, 6) as $step) {
		pg_assert_same($right, $steps[$step]['reasons'], 'step ' . $step);
		pg_assert_same($steps[0]['figures'], $steps[$step]['figures'], 'step ' . $step . ': the tax was right all along');
	}

	$row = array('held_tax_total' => '0', 'held_tax' => '0', 'held_tax_rate' => '0.000', 'held_tax_country' => '');
	pg_assert_true(pg_order_line_tax_held($row, 0, 0.0, '', 'no_zone'), 'a database without the column');
	pg_assert_true(pg_order_line_tax_held($row + array('held_tax_reason' => 'no_zone'), 0, 0.0, '', 'no_zone'));

	foreach (array('', 'zone_zero', null) as $held) {
		pg_assert_false(pg_order_line_tax_held($row + array('held_tax_reason' => $held), 0, 0.0, '', 'no_zone'), 'holds ' . var_export($held, true));
	}

	pg_assert_false(pg_order_line_tax_held($row + array('held_tax_reason' => 'no_zone'), 0, 0.0, '', ''), 'a reason due no more');
}

// Every line of every kind of order with the column and without it: price,
// tax, rate and member state are the same.
function test_order_tax_reason_moves_no_figure()
{
	$orders = array(
		'taxed' => array(),
		'the box' => array('exempt' => 1),
		'a certificate' => array('exempt' => 1, 'certificates' => array(array('US', 'TX'))),
		'reverse charge' => array('exempt' => 1, 'vat_id' => 'FR40303265045'),
	);
	$charged = array();

	foreach ($orders as $name => $order) {
		foreach (array(0, 1) as $include) {
			$case = $order + array('include' => $include, 'by_country' => 1, 'lines' => order_tax_reason_test_lines() + array(41 => array(5, 777, 3, 6), 42 => array(1, 777, 3, 6), 51 => array(2, 333)),
				'ship_tos' => array(6 => array('FR', ''), 7 => array('CA', 'QC'), 8 => array('NO', ''), 9 => array('US', 'TX')), 'steps' => array(array('checkout')));
			$with = order_tax_reason_test_run($case)[0];
			$without = order_tax_reason_test_run(array('reason' => 0) + $case)[0];

			pg_assert_same($without['figures'], $with['figures'], $name);
			pg_assert_same(array(), $without['reasons'], 'before the update has run');

			foreach ($with['figures'] as $line) {
				pg_assert_true(((float) $line['tax_rate'] <= 0) || ($with['reasons'][$line['id']] === ''), $name . ', line ' . $line['id'] . ': a taxed line has no reason');
				pg_assert_true(((float) $line['tax_rate'] > 0) || isset(pg_order_tax_reasons()[$with['reasons'][$line['id']]]), $name . ', line ' . $line['id'] . ': one without tax has a known one');
			}

			$charged[] = array_sum(array_column($with['figures'], 'tax_total'));
		}
	}

	pg_assert_true($charged[0] > 0);
	pg_assert_same(array(0, 0), array($charged[2], $charged[3]), 'the box');
}

function test_order_tax_reason_every_door_writes_it()
{
	$read = function ($file) { return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file); };

	$counter = $read('fn/local_order.php');
	pg_assert_contains('pg_order_tax_reason_set_sql(pg_local_order_tax_reason($line, $tax_exempt))', substr($counter, strpos($counter, 'function pg_local_order_complete(')), 'the counter sale and POST /orders');

	$renewal = $read('fn/subscription_renewal.php');
	pg_assert_contains("\$line['tax_reason'] = pg_order_tax_reason_renewal(", substr($renewal, strpos($renewal, 'function pg_subscription_renewal_order_write(')));

	foreach (array('api/outbound/orders.php', 'fn/form_payments.php') as $file) {
		pg_assert_false(strpos($read($file), 'tax_reason'), $file . ' takes no tax of the shop\'s own');
	}
}
