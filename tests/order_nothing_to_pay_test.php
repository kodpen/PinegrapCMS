<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order with nothing to pay (a free product, a whole discount,
 * gift cards that cover it): it waits for no payment, so it is shipped,
 * labelled and reviewed as a paid order is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');

/**
 * An in-memory SQLite copy of the columns the conditions read, or null
 * without pdo_sqlite. Each order has one address not shipped:
 * 1 free, no payment method; 2 free, a bank transfer chosen before the total
 * became 0; 3 free, but its gift cards gave less than asked; 4 an unpaid bank
 * transfer; 5 a paid card payment; 6 a card number kept for manual
 * processing.
 */
function _order_nothing_to_pay_db()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, erp_on_account INT, gift_card_short INT, total INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT, delivery_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT)');

	$orders = array(
		1 => array('', '', 0, 0, 0, 0),
		2 => array('Offline Payment', '', 0, 0, 0, 0),
		3 => array('', '', 0, 0, 500, 0),
		4 => array('Offline Payment', '', 0, 0, 0, 1000),
		5 => array('Credit/Debit Card', 'ch_1', 1765000000, 0, 0, 1000),
		6 => array('Credit/Debit Card', '', 0, 0, 0, 1000),
	);

	foreach ($orders as $id => $order) {
		$db->prepare("INSERT INTO orders VALUES (?, 'complete', ?, ?, ?, ?, ?, ?, 1764000000)")->execute(array_merge(array($id), $order));
		$db->exec("INSERT INTO ship_tos VALUES (" . $id . ", '0000-00-00', '0000-00-00')");
		$db->exec("INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (" . $id . ", " . $id . ", 1, 0, 1)");
	}

	return $db;
}

function _order_nothing_to_pay_ids($db, $where)
{
	$st = $db->query('SELECT orders.id FROM orders WHERE ' . $where . ' ORDER BY orders.id');
	pg_assert_true($st !== false, 'the condition runs');

	return $st ? array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) : array();
}

function test_order_nothing_to_pay_is_picked_packed_and_to_ship()
{
	$db = _order_nothing_to_pay_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1, 2, 5), _order_nothing_to_pay_ids($db, pg_pick_payment_ready_sql(false, true, true)), 'the waves and Pack');
	pg_assert_same(array(1, 2, 4, 5), array_values(array_diff(_order_nothing_to_pay_ids($db, pg_pick_payment_ready_sql(true, true, true)), array(6))), 'cash on delivery on');

	$lane = _order_nothing_to_pay_ids($db, '(1 = 1)' . pg_dashboard_ops_shipping_paid_sql(true, false, true));
	pg_assert_true(in_array(2, $lane, true), 'the To ship lane keeps the free order');
	pg_assert_false(in_array(4, $lane, true), 'and still leaves out the unpaid transfer');

	$list = _order_nothing_to_pay_ids($db, pg_order_list_quick_sql('to_ship', '2026-12-22', true, true, true, false, true));
	pg_assert_true(in_array(1, $list, true) && in_array(2, $list, true) && !in_array(4, $list, true), 'the orders list');
}

// Nobody pays it, so its handling days are counted from the day it was placed.
function test_order_nothing_to_pay_ship_by_counts_from_the_order_date()
{
	pg_assert_same(1764000000, pg_pick_payable_from(0, 1764000000, false, 0), 'free');
	pg_assert_same(0, pg_pick_payable_from(0, 1764000000, false, 1000), 'waits for its payment');
	pg_assert_same(1765000000, pg_pick_payable_from(1765000000, 1764000000, false, 1000), 'paid');
}

// The automatic label counts its days from the payment; an order nobody pays
// counts them from the day it was placed.
function test_order_nothing_to_pay_gets_its_automatic_label()
{
	$db = _order_nothing_to_pay_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$rows = $db->query('SELECT orders.id, ' . pg_shipment_label_auto_payable_sql() . ' AS payable FROM orders ORDER BY orders.id')->fetchAll(PDO::FETCH_KEY_PAIR);
	pg_assert_same(array(1 => 1764000000, 2 => 1764000000, 3 => 1764000000, 4 => 0, 5 => 1765000000, 6 => 0), array_map('intval', $rows));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');
	$query = substr($source, strpos($source, 'function pg_shipment_label_auto_candidates('));
	$query = substr($query, 0, strpos($query, "\n}\n"));
	pg_assert_false(strpos($query, 'orders.paid_at') !== false, 'the query reads that moment alone');
	pg_assert_contains('pg_order_gift_card_short_none_sql(', $query, 'a part the gift cards left unpaid still waits');
}

// Who got it for nothing may review it, whatever way of paying was chosen
// before the total became 0.
function test_order_nothing_to_pay_may_be_reviewed()
{
	$db = _order_nothing_to_pay_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$bought = _order_nothing_to_pay_ids($db, pg_review_bought_sql());
	pg_assert_true(in_array(1, $bought, true) && in_array(2, $bought, true), 'free orders');
	pg_assert_false(in_array(4, $bought, true), 'an unpaid transfer is not bought yet');
}

// The sweep that cancels an unpaid bank transfer cancelled a free order the
// shopper had already been given, for a transfer nobody was to make.
function test_order_nothing_to_pay_is_never_cancelled_as_unpaid()
{
	$db = _order_nothing_to_pay_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec('ALTER TABLE orders ADD COLUMN order_number INT NOT NULL DEFAULT 0');
	$db->exec('ALTER TABLE orders ADD COLUMN erp_invoice_id INT NOT NULL DEFAULT 0');
	$db->exec('CREATE TABLE IF NOT EXISTS shipping_tracking_numbers (order_id INT, number TEXT)');
	$db->exec('CREATE TABLE IF NOT EXISTS order_items (order_id INT, shipped_quantity INT)');

	$due = array_map('intval', $db->query(pg_offline_payment_cancel_sql(1800000000, false, 50))->fetchAll(PDO::FETCH_COLUMN));
	pg_assert_same(array(4), $due, 'only the transfer that is awaited');
}

// "Awaiting Payment" and its filter: a free order awaits nothing.
function test_order_nothing_to_pay_does_not_await_payment()
{
	$order = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete', 'gift_card_short' => 0, 'total' => 0);

	pg_assert_false(pg_order_awaiting_payment($order), 'free');
	pg_assert_same('', pg_order_record_payment_plan($order), 'no payment to record');
	pg_assert_true(pg_order_awaiting_payment(array('total' => 1) + $order), 'one minor unit is still owed');
	pg_assert_true(pg_order_awaiting_payment(array('gift_card_short' => 500) + $order), 'a part the gift cards left unpaid');

	unset($order['total']);
	pg_assert_true(pg_order_awaiting_payment($order), 'a row without the total');
	pg_assert_contains('(orders.total > 0)', pg_order_page_list_status_sql('awaiting_transfer', true, true, false));
}

// What an order charged for (a form's fee, a booking's deposit) is paid once
// the order's payment arrived, or once an order with nothing to pay is
// placed; a cart, whose total is still 0, settles nothing.
function test_order_nothing_to_pay_settles_what_it_was_placed_for()
{
	$db = _order_nothing_to_pay_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec("UPDATE orders SET status = 'incomplete' WHERE id = 1");
	pg_assert_same(array(2, 3, 5), _order_nothing_to_pay_ids($db, pg_order_payment_settled_sql()));
	pg_assert_contains(pg_order_payment_settled_sql(), pg_form_payment_mark_paid_query(31, 1700000000)['sql'], 'a form fee');
	pg_assert_contains(pg_order_payment_settled_sql(), pg_booking_deposit_mark_paid_query(31, 'held', 'confirm', 1700000000)['sql'], 'a deposit');
}

// The gift cards were to pay all of it (total 0) and gave less: recording
// that part is the order's payment, so what waited for it runs, though
// paid_at stays 0.
function test_order_nothing_to_pay_runs_the_paid_steps_after_the_gift_card_part()
{
	pg_assert_true(pg_order_gift_card_short_paid_runs_steps(array('paid_at' => 0, 'total' => 0)), 'the cards paid all');
	pg_assert_true(pg_order_gift_card_short_paid_runs_steps(array('paid_at' => 1765000000, 'total' => 1000)), 'the card payment had arrived');
	pg_assert_false(pg_order_gift_card_short_paid_runs_steps(array('paid_at' => 0, 'total' => 1000)), 'the transfer is still awaited');
}

// The receipt, its plain-text e-mail and the customer's order screen name no
// payment method nobody pays with; a recurring line is still charged.
function test_order_nothing_to_pay_names_no_payment_method()
{
	$free = array('id' => 2, 'total' => 0, 'payment_method' => 'Offline Payment');

	pg_assert_same('', pg_order_payment_method_shown($free, false), 'nothing to transfer');
	pg_assert_same('Offline Payment', pg_order_payment_method_shown(array('total' => 1000) + $free, false), 'a sum to pay');
	pg_assert_same('Credit/Debit Card', pg_order_payment_method_shown(array('payment_method' => 'Credit/Debit Card') + $free, true), 'a recurring charge is due');
	pg_assert_same('Offline Payment', pg_order_payment_method_shown(array('payment_method' => 'Offline Payment'), false), 'a row without its total');

	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php', 'get_view_order_screen_content.php') as $file) {
		$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
		pg_assert_contains('$payment_method = pg_order_payment_method_shown(', $source, $file);
	}
}

// The Order View widget names it by the same rule: its card, its two values
// and the flag a layout shows the card by come from one variable.
function test_order_nothing_to_pay_order_view_names_no_payment_method()
{
	$source = pg_test_function_source('_render_system_widget_order_view');
	pg_assert_contains('$payment_method_raw = pg_order_payment_method_shown($order);', $source);
	pg_assert_contains("'has_payment_method'       => \$payment_method_raw !== ''", $source);
}

// The payment card goes with its method: its label would stand over nothing.
// A box that says anything else than the payment is left alone, and so is
// one with a condition of its own.
function test_order_nothing_to_pay_order_view_drops_the_payment_card()
{
	$text = function ($token) { return array('type' => 'content', 'props' => array('text' => 'x', '_bindings' => array('text' => $token)), 'children' => array()); };
	$box  = function ($children, $flag = '') {
		return array('type' => 'semantic', 'props' => array('tag' => 'div') + ($flag !== '' ? array('_bindings' => array('eo_visible_if' => $flag)) : array()), 'children' => $children);
	};
	$flag = function ($node) { return isset($node['props']['_bindings']['eo_visible_if']) ? $node['props']['_bindings']['eo_visible_if'] : ''; };

	$link = array('type' => 'content', 'props' => array('_bindings' => array('href' => '__invoice_url')), 'children' => array());
	$tree = $box(array($text('__order_total'), $box(array($box(array($text('__payment_method_pretty'), $box(array($text('__card_type')), 'has_card_type'))), $link))));
	pg_ov_stamp_payment_card($tree);
	pg_assert_same('', $flag($tree), 'the page');
	pg_assert_same('', $flag($tree['children'][1]), 'a column with a link too');
	pg_assert_same('has_payment_method', $flag($tree['children'][1]['children'][0]), 'the card');

	$own = $box(array($text('__payment_method')), 'has_transaction_id');
	pg_ov_stamp_payment_card($own);
	pg_assert_same('has_transaction_id', $flag($own));
	pg_assert_contains('pg_ov_stamp_payment_card($tree_decoded);', pg_test_function_source('_render_system_widget_order_view'));
}

// The checkout stores no payment method for such an order: it is dropped once
// nothing sends the visitor back any more, before the order is completed. A
// payment service's return keeps its method. Print Order names older orders'
// method as the receipt does.
function test_order_nothing_to_pay_stores_and_prints_no_payment_method()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/submit_order.php');
	$drop = strpos($source, "pg_order_payment_method_shown(array('total' => \$total, 'payment_method' => ");
	pg_assert_true($drop !== false, 'the checkout drops the method');
	pg_assert_true($drop > strpos($source, 'pg_stock_hold_place('), 'after the last check that sends the visitor back');
	pg_assert_true($drop < strpos($source, '$order_number = pg_order_complete('), 'before the order is completed');

	$print = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/print_order.php');
	pg_assert_contains('$payment_method = pg_order_payment_method_shown(', $print, 'print_order.php');
}
