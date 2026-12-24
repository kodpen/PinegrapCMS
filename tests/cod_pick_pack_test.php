<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an unpaid cash-on-delivery order in the shop's work: the
 * Operations Desk's To ship lane, the pick waves, Pack and the orders list's
 * To ship keep the same orders, with the cod_code event
 * on and off, and its ship-by day is counted from the day it was placed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');

/**
 * The sample orders, each with one address not shipped: id =>
 * array(payment_method, transaction_id, paid_at, erp_on_account, gift_card_short).
 */
function _cod_pick_pack_orders()
{
	return array(
		1 => array('Offline Payment', '', 0, 0, 0),
		2 => array('Offline Payment', '', 0, 1, 0),
		3 => array('Offline Payment', '', 1765000000, 0, 0),
		4 => array('Offline Payment', '', 1765000000, 1, 0),
		5 => array('Credit/Debit Card', 'ch_1', 1765000000, 0, 0),
		6 => array('Offline Payment', '', 0, 0, 500),
		7 => array('PayPal Checkout', 'x', 0, 0, 0),
	);
}

/**
 * The orders each of the four places keeps, run on an in-memory SQLite copy
 * of the columns they read. Null without pdo_sqlite.
 *
 * @param bool $cod_on           pg_cod_event_on()
 * @param bool $on_account_known orders.erp_on_account exists
 * @return array|null lane, pick (the waves and Pack), list (To ship), awaiting (the
 *                    list's Awaiting payment)
 */
function _cod_pick_pack_kept($cod_on, $on_account_known = true)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, erp_on_account INT, gift_card_short INT, total INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT, delivery_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT)');

	foreach (_cod_pick_pack_orders() as $id => $order) {
		$db->prepare("INSERT INTO orders VALUES (?, 'complete', ?, ?, ?, ?, ?, 1000, 1764000000)")->execute(array($id, $order[0], $order[1], $order[2], $order[3], $order[4]));
		$db->exec("INSERT INTO ship_tos VALUES (" . $id . ", '0000-00-00', '0000-00-00')");
		$db->exec("INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (" . $id . ", " . $id . ", 1, 0, 1)");
	}

	$ids = function ($where) use ($db) {
		$st = $db->query('SELECT orders.id FROM orders WHERE ' . $where . ' ORDER BY orders.id');
		pg_assert_true($st !== false, 'the condition runs');

		return $st ? array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) : array();
	};


	return array(
		'lane' => $ids('(1 = 1)' . pg_dashboard_ops_shipping_paid_sql(true, $cod_on, $on_account_known)),
		'pick' => $ids(pg_pick_payment_ready_sql($cod_on, $on_account_known, true)),
		'list' => $ids(pg_order_list_quick_sql('to_ship', '2026-12-22', true, true, true, $cod_on, $on_account_known)),
		'awaiting' => $ids(pg_order_list_quick_sql('awaiting_payment', '2026-12-22', true, true, true, $cod_on, $on_account_known)),
	);
}

function test_cod_order_is_in_the_lane_the_wave_pack_and_the_list()
{
	$on = _cod_pick_pack_kept(true);

	if ($on === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	// The lane alone counts a gift card short (6) and a payment its service
	// left pending (7); the other three wait for both.
	$agreed = function (array $kept) {
		return array_values(array_diff($kept, array(6, 7)));
	};

	foreach (array('on' => array($on, array(1, 3, 4, 5)), 'off' => array(_cod_pick_pack_kept(false), array(3, 4, 5))) as $event => $case) {
		list($kept, $expected) = $case;
		pg_assert_same($expected, $agreed($kept['lane']), 'event ' . $event . ': the lane');
		pg_assert_same($expected, $kept['pick'], 'event ' . $event . ': the waves and Pack');
		pg_assert_same($expected, $kept['list'], 'event ' . $event . ': the orders list');
		pg_assert_same(array(1, 2, 6, 7), $kept['awaiting'], 'event ' . $event . ': payment is still awaited');
	}

	$before = _cod_pick_pack_kept(true, false);
	pg_assert_same(array(1, 2, 3, 4, 5), $before['pick'], 'no erp_on_account column: no order is on the account');
	pg_assert_same($before['pick'], $before['list']);
	pg_assert_same($before['pick'], $agreed($before['lane']));
}

// With the event off the SQL asks nothing about cash on delivery.
function test_cod_event_off_asks_the_payment_alone()
{
	pg_assert_same('NOT ((orders.paid_at = 0) AND (orders.total > 0)) AND (orders.gift_card_short = 0)', pg_pick_payment_ready_sql(false, true, true));
	pg_assert_same('NOT ((orders.paid_at = 0) AND (orders.total > 0))', pg_pick_payment_ready_sql(false, true, false));
	pg_assert_same('(orders.paid_at = 0) AND (orders.total > 0)', pg_order_payment_waits_sql(false, true));
	pg_assert_same(" AND NOT ((orders.payment_method = 'Offline Payment') AND (orders.paid_at = 0) AND (orders.total > 0))", pg_dashboard_ops_shipping_paid_sql(true, false, true));

	$off = pg_order_list_quick_sql('to_ship', '2026-12-22', true, true, false, false, true);
	pg_assert_contains(") AND (orders.paid_at = 0) AND (orders.total > 0) AND (orders.status IN ('complete', 'exported')) AND (orders.total > 0)) AND EXISTS", $off);
	pg_assert_false(strpos($off, 'erp_on_account') !== false);
	pg_assert_same(
		pg_order_list_quick_sql('awaiting_payment', '2026-12-22', true, true, false, false, true),
		pg_order_list_quick_sql('awaiting_payment', '2026-12-22', true, true, false, true, true),
		'Awaiting payment does not follow the event'
	);
}

// An unpaid cash-on-delivery order's ship-by day is counted from its order
// date; once paid, from the payment; any other unpaid order has none.
function test_cod_ship_by_day_counts_from_the_order_date()
{
	$placed = mktime(15, 30, 0, 12, 20, 2026);
	$paid = mktime(9, 0, 0, 12, 21, 2026);

	pg_assert_same($placed, pg_pick_payable_from(0, $placed, true, 1000));
	pg_assert_same($paid, pg_pick_payable_from($paid, $placed, true, 1000));
	pg_assert_same($paid, pg_pick_payable_from($paid, $placed, false, 1000));
	pg_assert_same(0, pg_pick_payable_from(0, $placed, false, 1000));
	pg_assert_same(mktime(0, 0, 0, 12, 22, 2026), pg_pick_ship_by(0, pg_pick_payable_from(0, $placed, true, 1000), 2), 'placed day plus handling days');
}

// The waves and the units Pack counts as held ask the one condition, so
// neither can drift from the other.
function test_cod_waves_and_pack_read_the_one_condition()
{
	$waves = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
	$pack = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');

	pg_assert_contains('AND " . pg_pick_payment_ready_sql($cod_on, $on_account_known) . $where', $waves);
	pg_assert_contains('AND " . pg_pick_payment_ready_sql() . "', $pack);
	pg_assert_false(strpos($pack, 'orders.paid_at') !== false, 'Pack has no payment test of its own');
}
