<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the return of a counter sale (includes/fn/returns.php): which of
 * its lines are goods, its place on the staff form, who may record it, the
 * status it starts in, the money it can give back and the account its store
 * credit goes to.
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

// An order line of a counter sale, as pg_return_order_lines() gives it.
function returns_counter_sale_test_line($id, $quantity, $held)
{
	return array(
		'id'         => $id,
		'ship_to_id' => 0,
		'name'       => 'Mug',
		'quantity'   => $quantity,
		'held'       => $held,
		'returnable' => pg_return_returnable($quantity, $held),
	);
}

function test_returns_counter_sale_goods_with_shipping_on()
{
	pg_assert_true(pg_return_counter_goods(array('shippable' => '1'), true), 'a shippable product');
	pg_assert_false(pg_return_counter_goods(array('shippable' => '0'), true), 'a service');
	pg_assert_true(pg_return_counter_goods(array('shippable' => null), true), 'a product deleted since: staff hold it in their hands');
}

// Without shipping the product screen never asks whether a product ships, so
// a shop that sells only at the counter has 0 on every product.
function test_returns_counter_sale_goods_with_shipping_off()
{
	pg_assert_true(pg_return_counter_goods(array('shippable' => '0', 'selection_type' => 'quantity'), false), 'goods of a shop without shipping');
	pg_assert_false(pg_return_counter_goods(array('shippable' => '0', 'selection_type' => 'donation'), false), 'a donation');

	foreach (array('membership_renewal', 'grant_private_access', 'recurring', 'gives_tickets') as $column) {
		pg_assert_false(pg_return_counter_goods(array('shippable' => '0', 'selection_type' => 'checkbox', $column => '1'), false), $column);
	}
}

// The SQL twin keeps the same products as the pure rule, whatever kinds
// pg_return_counter_no_goods_columns() names.
function test_returns_counter_sale_goods_sql_is_the_same_rule()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$kinds = pg_return_counter_no_goods_columns();
	$plain = array('shippable' => 0, 'selection_type' => 'checkbox') + array_fill_keys($kinds, 0);
	$products = array($plain, array('shippable' => 1) + $plain, array('selection_type' => 'donation') + $plain, array('shippable' => 1, 'recurring' => 1) + $plain,
		// As the product screen leaves them: NULL.
		array_fill_keys($kinds, null) + $plain, array('selection_type' => null) + $plain, array('shippable' => null) + $plain);

	foreach ($kinds as $column) {
		$products[] = array($column => 1) + $plain;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, shippable INT, selection_type TEXT, ' . implode(' INT, ', $kinds) . ' INT)');
	$db->exec('CREATE TABLE lines (product_id INT)');
	$db->exec('INSERT INTO lines VALUES (99)');

	foreach ($products as $id => $product) {
		$row = array($id + 1);
		foreach (array_merge(array('shippable', 'selection_type'), $kinds) as $column) {
			$row[] = $product[$column];
		}
		$db->prepare('INSERT INTO products VALUES (?' . str_repeat(', ?', count($row) - 1) . ')')->execute($row);
		$db->exec('INSERT INTO lines VALUES (' . ($id + 1) . ')');
	}

	foreach (array(true, false) as $shipping_on) {
		$expected = array(99);
		foreach ($products as $id => $product) {
			if (pg_return_counter_goods($product, $shipping_on)) {
				$expected[] = $id + 1;
			}
		}
		sort($expected);
		$kept = $db->query('SELECT lines.product_id FROM lines LEFT JOIN products AS p ON p.id = lines.product_id WHERE ' . pg_return_counter_goods_sql($shipping_on, 'p', $kinds) . ' ORDER BY lines.product_id')->fetchAll(PDO::FETCH_COLUMN);
		pg_assert_same($expected, array_map('intval', $kept), $shipping_on ? 'shipping on' : 'shipping off');
	}
}

function test_returns_counter_sale_state()
{
	$state = pg_return_counter_state('2026-12-01');

	pg_assert_true($state['counter']);
	pg_assert_true($state['goods_left'], 'handed over at the counter');
	pg_assert_same('2026-12-01', $state['ship_to']['delivery_date'], 'on the day of the sale');
	pg_assert_same(array(), $state['parcels']);
	pg_assert_same(null, $state['window'], 'the withdrawal period is a distance sale\'s');
}

function test_returns_counter_sale_on_the_staff_form()
{
	$states = array(0 => pg_return_counter_state('2026-01-01'));
	$deliveries = pg_return_staff_deliveries(array(returns_counter_sale_test_line(1, 3, 1)), $states, '2026-12-24');

	pg_assert_same(array(0), array_keys($deliveries));
	pg_assert_same('Sold at the counter', $deliveries[0]['label']);
	pg_assert_same(2, $deliveries[0]['left'], 'one of three is back already');
	pg_assert_same('', $deliveries[0]['breach'], 'no timing rule of the customer applies');
	pg_assert_same(null, $deliveries[0]['timing']);

	pg_assert_same(array(), pg_return_staff_deliveries(array(returns_counter_sale_test_line(1, 1, 1)), $states, '2026-12-24'), 'the same piece does not come back twice');
	pg_assert_same(array(), pg_return_staff_deliveries(array(returns_counter_sale_test_line(1, 1, 0)), array(0 => null), '2026-12-24'), 'a line without a delivery of an order that is no counter sale');
	pg_assert_false(pg_return_check_lines(array(1 => 3), array(1 => returns_counter_sale_test_line(1, 3, 1)))['ok'], 'three of the two left');
}

// Staff alone record it, and it is written as received at once.
function test_returns_counter_sale_is_recorded_received()
{
	$check = pg_test_function_source('pg_return_create_check');
	$create = pg_test_function_source('pg_return_create');

	pg_assert_contains("(\$ship_to_id > 0) || (!\$by_customer && ", $check, 'never by the customer');
	pg_assert_contains("\$counter ? 'received' : 'requested'", $create);
	pg_assert_contains("pg_return_announce('order.return.received', \$return_id)", $create);
	pg_assert_contains('pg_return_reminder_job_switch_on()', $create);
	pg_assert_contains("? 'received' : 'requested'", pg_test_function_source('pg_return_find_repeat'), 'a double click finds the first one');
	pg_assert_contains("(\$line['ship_to_id'] > 0)", pg_test_function_source('pg_return_customer_view'), 'the customer\'s own form does not offer it');
	pg_assert_same(lang('The return was recorded and its goods marked as received. Give the money back next.'), pg_return_staff_notice(array('repeat' => false, 'counter' => true, 'mailed' => null)));
}

function test_returns_counter_sale_money()
{
	pg_assert_same(null, pg_return_counter_received(array('id' => 1, 'type' => 'web', 'erp_invoice_id' => 5)), 'no counter sale');
	pg_assert_same(null, pg_return_counter_received(array('id' => 1, 'type' => 'local', 'erp_invoice_id' => 0)), 'no invoice: nothing records the payment');
	pg_assert_contains('pg_return_counter_received($order)', pg_test_function_source('pg_return_refund_plan'));
	pg_assert_contains('enter 0', pg_return_refund_waiting_text(array('counter' => true)));
	pg_assert_contains('Payment Received', pg_return_refund_waiting_text(array('counter' => false)));
}

// Sold on account at the counter, invoiced and not paid: closed with 0, the
// return gave nothing back, and its return invoice is the credit.
function test_returns_counter_sale_not_paid_gave_no_money_back()
{
	$return = array('status' => 'refunded', 'refund_method' => 'manual', 'refund_amount' => '0', 'refunded_at' => '1790000000');
	$order = array('type' => 'local', 'total' => '14054', 'status' => 'complete', 'payment_method' => '', 'transaction_id' => null, 'paid_at' => '0', 'refunded_amount' => '0', 'erp_invoice_id' => '12');

	pg_assert_same(true, pg_return_without_money($return, $order));
	pg_assert_same(true, pg_return_without_money($return, array('paid_at' => '1790000500') + $order), 'its invoice was paid after the return');
	pg_assert_same(false, pg_return_without_money($return, array('paid_at' => '1780000000') + $order), 'paid at the till');
	pg_assert_same(false, pg_return_without_money($return, array('erp_invoice_id' => '0') + $order), 'nothing tells whether a sale without an invoice was paid');
	pg_assert_contains("', erp_invoice_id'", file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'), 'the return screen reads it');
}

// orders.user_id of a counter sale is the operator: the credit is the buyer's.
function test_returns_counter_sale_credit_goes_to_the_buyer()
{
	pg_assert_contains('pg_order_rights_user_id($order)', pg_test_function_source('pg_return_customer_id'));
	pg_assert_contains("pg_return_customer_id(\$return['order_id'])", pg_test_function_source('pg_return_refund'));
	pg_assert_contains("pg_credit_refund_possible(pg_return_customer_id(\$return['order_id']))", pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php'));
}

function test_returns_counter_sale_without_money_says_why_in_one_sentence()
{
	$plan = array('counter' => true, 'part' => array('received' => 0, 'kept' => 0, 'open' => 154500, 'invoice_id' => 0));
	pg_assert_same(lang('No payment is recorded for this counter sale, so there is no money to give back: enter 0.'), pg_return_refund_waiting_text($plan));
	$plan['part']['invoice_id'] = 100;
	pg_assert_same(lang('No payment is recorded for this counter sale, so there is no money to give back: enter 0. If the customer has paid, record the receipt on its invoice first.'), pg_return_refund_waiting_text($plan));
}

function test_returns_counter_sale_money_without_its_invoice()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE erp_invoices (id INT, order_id INT, direction TEXT, doc_type TEXT, status TEXT)');
	$db->exec("INSERT INTO erp_invoices VALUES (1, 1, 'sales', 'invoice', 'cancelled'), (3, 3, 'sales', 'return', 'cancelled'), (4, 4, 'purchase', 'invoice', 'cancelled')");
	$gone = function ($id) use ($db) {
		return (bool) $db->query(pg_return_counter_invoice_cancelled_sql($id))->fetchColumn();
	};

	pg_assert_same(true, $gone(1), 'its invoice was cancelled');
	pg_assert_same(false, $gone(2), 'it never had one: it counts as paid');
	pg_assert_same(false, $gone(3), 'a return invoice is not its invoice');
	pg_assert_same(false, $gone(4), 'nor is a purchase');

	$ask = pg_test_function_source('pg_return_counter_invoice_cancelled');
	pg_assert_contains("(int) (\$order['paid_at'] ?? 0) > 0", $ask, 'paid in full at the till, recorded or not');
	pg_assert_contains('pg_return_counter_invoice_cancelled($order)', pg_test_function_source('pg_return_counter_received'));
	pg_assert_contains("(!\$counter && ((int) (\$order['erp_invoice_id'] ?? 0) <= 0))", pg_test_function_source('pg_return_part_received'), 'the goods kept count there too');
	pg_assert_contains('pg_order_cancel_received($order)', pg_test_function_source('pg_return_received'), 'the receipts tied to the order');
}
