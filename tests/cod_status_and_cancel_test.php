<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how an unpaid cash-on-delivery order reads: its status label on
 * the order screen and the printed order (pg_order_offline_unpaid_label())
 * and its place outside the unpaid bank transfer sweep
 * (pg_offline_payment_cancel_sql()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An unpaid cash-on-delivery order waits for the courier, not for a transfer;
// any other unpaid Offline Payment order still waits for the transfer.
function test_cod_unpaid_label()
{
	$order = array('hands_over' => 1, 'payment_method' => 'Offline Payment', 'erp_on_account' => 0, 'paid_at' => 0);

	pg_assert_same(lang('Payment on delivery'), pg_order_offline_unpaid_label($order, true), 'cash on delivery');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label($order, false), 'event off: a bank transfer');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label(array('erp_on_account' => 1) + $order, true), 'on account is no cash on delivery');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label(array('payment_method' => 'PayPal Checkout') + $order, true), 'another method');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label(array('hands_over' => 0) + $order, true), 'no goods: nobody comes to the door');
}

// The sweep leaves a cash-on-delivery order out in the query itself, so the
// batch of fifty is never filled with orders it would skip.
function test_cod_left_out_of_cancel_sql()
{
	$sql = pg_offline_payment_cancel_sql(1700000000, true, 50, true);

	pg_assert_contains('AND NOT ' . pg_order_is_cod_sql(true, true), $sql);
	pg_assert_contains('LIMIT 50', $sql);
	pg_assert_true(strpos($sql, 'NOT ' . pg_order_is_cod_sql(true, true)) < strpos($sql, 'ORDER BY'), 'in the WHERE');

	pg_assert_contains('AND NOT ' . pg_order_is_cod_sql(true, false), pg_offline_payment_cancel_sql(1700000000, false, 50, true), 'without the account column');
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(1700000000, true, 50, false), 'AND NOT (') !== false, 'event off: no condition');
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(1700000000, true, 50), 'AND NOT (') !== false, 'default: no condition');
}

/**
 * The orders that are cash on delivery, on SQLite: every one an unpaid
 * Offline Payment order of 10.00 while the event is on.
 *
 * @param bool  $shipping_on ECOMMERCE_SHIPPING
 * @param array $orders      id => lines, each array(ship_to_id, product_id);
 *                           product 1 is a mug, 2 an event ticket
 * @return array|null order ids
 */
function _cod_hands_over_kept($shipping_on, array $orders)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$kinds = pg_return_counter_no_goods_columns();
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY)');
	$db->exec('CREATE TABLE order_items (order_id INT, ship_to_id INT, product_id INT)');
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, shippable INT, selection_type TEXT, ' . implode(' INT DEFAULT 0, ', $kinds) . ' INT DEFAULT 0)');
	$db->exec("INSERT INTO products (id, shippable, selection_type) VALUES (1, 0, 'quantity'), (2, 0, 'quantity')");
	$db->exec('UPDATE products SET gives_tickets = 1 WHERE id = 2');

	foreach ($orders as $id => $lines) {
		$db->exec('INSERT INTO orders VALUES (' . (int) $id . ')');
		foreach ($lines as $line) {
			$db->prepare('INSERT INTO order_items VALUES (?, ?, ?)')->execute(array($id, $line[0], $line[1]));
		}
	}

	return array_map('intval', $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_hands_over_sql('orders', $shipping_on, $kinds) . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN));
}

// With shipping on, a line with a recipient decides, a pickup place included;
// with shipping off there are no recipients, so the product does.
function test_cod_order_that_hands_goods_over()
{
	$on = _cod_hands_over_kept(true, array(
		1 => array(array(5, 1)),
		2 => array(array(0, 2)),
		3 => array(array(0, 2), array(6, 1)),
		4 => array(array(0, 1)),
	));

	if ($on === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1, 3), $on, 'shipping on: a sent or collected line, alone or beside a ticket');
	pg_assert_same(array(1, 3, 4), _cod_hands_over_kept(false, array(
		1 => array(array(0, 1)),
		2 => array(array(0, 2)),
		3 => array(array(0, 2), array(0, 1)),
		4 => array(array(0, 77)),
	)), 'shipping off: goods, not a ticket alone; a deleted product counts as goods');
}

// The sweep asks the same reader, so it leaves an order with goods alone.
function test_cod_sweep_reads_the_goods()
{
	pg_assert_contains(pg_order_hands_over_sql(), pg_offline_payment_cancel_sql(1700000000, true, 50, true));
}
