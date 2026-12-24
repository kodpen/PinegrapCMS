<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order sold before its product had a cost
 * (includes/erp/order_profit.php): the pass works it out again once the cost
 * is known, whatever gave it, and reads no order that has none to come. The
 * passes run in tests/helpers/erp_order_profit_cost_later_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');

// A repair shop: a screen (1), a battery (2), a kit of both (3).
function erp_cost_later_test_runs($steps, $shop = array())
{
	$shop += array(
		'base' => 'USD',
		'products' => array(array('id' => 1, 'name' => 'screen'), array('id' => 2, 'name' => 'battery'), array('id' => 3, 'name' => 'kit')),
		'orders' => array(erp_cost_later_test_order(1)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'price' => 5000)),
	);
	$shop['steps'] = $steps;

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_order_profit_cost_later_run.php') . ' '
		. escapeshellarg((string) json_encode($shop)) . ' 2>&1', $lines);
	$runs = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($runs), 'the runs answer: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($runs) ? $runs : null;
}

function erp_cost_later_test_order($id, $changes = array())
{
	return $changes + array('id' => $id, 'order_number' => 100 + $id, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'total' => 5000);
}

function erp_cost_later_test_cost($product_id, $cost, $ago = 0)
{
	return 'INSERT OR REPLACE INTO erp_product_costs (product_id, avg_cost, last_cost, updated_at) VALUES (' . $product_id . ', ' . $cost . ', 0, NOW - ' . $ago . ')';
}

function test_erp_order_profit_cost_later_works_the_order_out()
{
	$runs = erp_cost_later_test_runs(array('run', 'run', erp_cost_later_test_cost(1, 2000), 'run', 'run', erp_cost_later_test_cost(1, 2600), 'run'));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('cost' => 0, 'net' => 5000, 'state' => 'incomplete', 'sources' => array()), $runs[0]['orders'][1], 'no cost yet');
	pg_assert_same(0, $runs[1]['done'], 'without a new cost nothing is worked out');
	pg_assert_same(array('cost' => 2000, 'net' => 3000, 'state' => 'final', 'sources' => array('average')), $runs[2]['orders'][1], 'the cost came');
	pg_assert_same(array(2000, 3000, 0), $runs[2]['report'], 'profit and loss says the same');
	pg_assert_same(array(2000, 3000), $runs[2]['profitability'], 'and so does Profitability');
	pg_assert_same(0, $runs[3]['done'], 'once');
	pg_assert_same(array(0, 2000), array($runs[4]['done'], $runs[4]['orders'][1]['cost']), 'a later average does not rewrite it');
}

// An order stuck since before the pass looked for costs: its cost is old.
function test_erp_order_profit_cost_later_mends_the_stuck_ones()
{
	$runs = erp_cost_later_test_runs(array(erp_cost_later_test_cost(1, 2000, 9000000),
		"INSERT INTO erp_order_profit (order_id, order_date, channel, revenue, cost_product, cost_payment, cost_marketplace, cost_shipping, cost_other, net, state, basis, computed_at)
			VALUES (1, 0, 'web', 5000, 0, 0, 0, 0, 0, 5000, 'incomplete', '" . erp_order_profit_basis(array('status' => 'complete', 'total' => 5000, 'gift_card_discount' => 0, 'tax' => 0,
			'refunded_amount' => 0, 'shipping' => 0, 'payment_method' => '', 'erp_invoice_id' => 0)) . "', NOW - 9500000)", 'run', 'run'));

	if ($runs !== null) {
		pg_assert_same(array('final', 2000, 1), array($runs[0]['orders'][1]['state'], $runs[0]['orders'][1]['cost'], $runs[0]['done']));
		pg_assert_same(0, $runs[1]['done']);
	}
}

function test_erp_order_profit_cost_later_one_of_two_products()
{
	$runs = erp_cost_later_test_runs(array('run', erp_cost_later_test_cost(1, 2000), 'run', 'run', erp_cost_later_test_cost(1, 2500), 'run',
		erp_cost_later_test_cost(2, 700), 'run'), array('order_items' => array(
		array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'price' => 3000), array('id' => 12, 'order_id' => 1, 'product_id' => 2, 'price' => 2000))));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('incomplete', 2000, 3000), array($runs[1]['orders'][1]['state'], $runs[1]['orders'][1]['cost'], $runs[1]['orders'][1]['net']), 'the known part counts');
	pg_assert_same(0, $runs[2]['done'], 'not worked out again for nothing');
	pg_assert_same(0, $runs[3]['done'], 'nor for the product whose cost it has');
	pg_assert_same(array('final', 2700), array($runs[4]['orders'][1]['state'], $runs[4]['orders'][1]['cost']), 'the other one came');
}

function test_erp_order_profit_cost_later_bundle_part()
{
	$runs = erp_cost_later_test_runs(array('run', erp_cost_later_test_cost(2, 700), 'run'), array(
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => 3, 'quantity' => 2, 'price' => 2500)),
		'order_item_components' => array(array('id' => 1, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 1, 'unit_cost' => 1000),
			array('id' => 2, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 2, 'quantity' => 2, 'unit_cost' => 0))));

	if ($runs !== null) {
		pg_assert_same('incomplete', $runs[0]['orders'][1]['state']);
		pg_assert_same(array('final', 4800), array($runs[1]['orders'][1]['state'], $runs[1]['orders'][1]['cost']));
	}
}

function test_erp_order_profit_cost_later_supplier_price()
{
	$runs = erp_cost_later_test_runs(array('run', "INSERT INTO supplier_feed_items (product_id, buy_price, currency, changed_at) VALUES (1, 1100, 'USD', NOW)", 'run', 'run'),
		array('base' => 'EUR', 'currencies' => array(array('id' => 1, 'code' => 'USD', 'exchange_rate' => 1.1))));

	if ($runs !== null) {
		pg_assert_same(array('estimate', 1000), array($runs[1]['orders'][1]['state'], $runs[1]['orders'][1]['cost']), 'a price in dollars, in euros');
		pg_assert_same(0, $runs[2]['done']);
	}
}

function test_erp_order_profit_cost_later_refunded_cancelled_and_zero()
{
	$orders = array(erp_cost_later_test_order(1, array('refunded_amount' => 2000)), erp_cost_later_test_order(2), erp_cost_later_test_order(3));
	$items = array(array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'price' => 5000), array('id' => 12, 'order_id' => 2, 'product_id' => 1, 'price' => 5000),
		array('id' => 13, 'order_id' => 3, 'product_id' => 2, 'price' => 5000));
	$runs = erp_cost_later_test_runs(array('run', "UPDATE orders SET status = 'cancelled' WHERE id = 2", erp_cost_later_test_cost(1, 2000), erp_cost_later_test_cost(2, 0), 'run', 'run'),
		array('orders' => $orders, 'order_items' => $items));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('final', 1000), array($runs[1]['orders'][1]['state'], $runs[1]['orders'][1]['net']), 'the refund stays off');
	pg_assert_false(isset($runs[1]['orders'][2]), 'a cancelled order has no profit');
	pg_assert_same('incomplete', $runs[1]['orders'][3]['state'], 'a cost of 0 is no cost, as in profit and loss');
	pg_assert_same(1, $runs[1]['report'][2]);
	pg_assert_same(0, $runs[2]['done']);
}

// The average went to nothing, the last price paid is still known: the
// report takes it, and so does the order.
function test_erp_order_profit_cost_later_last_price()
{
	$runs = erp_cost_later_test_runs(array('run', 'INSERT INTO erp_product_costs (product_id, avg_cost, last_cost, updated_at) VALUES (1, 0, 1500, NOW)', 'run'));

	if ($runs !== null) {
		pg_assert_same(array('final', 1500, 1500), array($runs[1]['orders'][1]['state'], $runs[1]['orders'][1]['cost'], $runs[1]['report'][0]));
	}
}

// Out of time at once, each run still gets further.
function test_erp_order_profit_cost_later_goes_on()
{
	$steps = array_merge(array('run', erp_cost_later_test_cost(1, 2000)), array_fill(0, 4, 'run'));
	$runs = erp_cost_later_test_runs($steps, array('seconds' => 0));

	if ($runs !== null) {
		pg_assert_same('final', $runs[4]['orders'][1]['state']);
	}
}

function test_erp_order_profit_cost_later_said_on_the_card()
{
	$sold = 1772712000;
	$row = array('kind' => 'product', 'source' => 'average', 'amount' => 2000, 'created_at' => $sold + 3600);

	pg_assert_same(0, erp_order_profit_cost_taken_later(array($row), $sold), 'worked out with the sale');
	$row['created_at'] = $sold + 864000;
	pg_assert_same($sold + 864000, erp_order_profit_cost_taken_later(array($row), $sold));
	$row['source'] = 'invoice';
	pg_assert_same(0, erp_order_profit_cost_taken_later(array($row), $sold), 'an invoice tells its own cost');
}
