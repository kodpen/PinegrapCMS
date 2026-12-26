<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an unpaid order put on the customer's ERP account: it is prepared
 * at once, in every place that asks whether an order's payment is waited for,
 * while a bank transfer waits and the order itself stays unpaid; and the
 * warning of an account that is over its limit or overdue.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_attention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

function _on_account_order_ships_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Each order has one line of one unit to send: status, payment method,
// paid_at, on the account, gift card short, total.
function _on_account_order_ships_db()
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, erp_on_account INT, gift_card_short INT, total INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT, delivery_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT, status_at INT DEFAULT 0, shipped_at INT DEFAULT 0)');

	foreach (array(
		1 => array('complete', 'Offline Payment', 0, 1, 0, 1000),
		2 => array('exported', 'Offline Payment', 0, 1, 0, 1000),
		// The same customer's order by bank transfer.
		3 => array('complete', 'Offline Payment', 0, 0, 0, 1000),
		4 => array('cancelled', 'Offline Payment', 0, 1, 0, 1000),
		5 => array('complete', 'Offline Payment', 0, 1, 300, 1000),
		6 => array('complete', 'Offline Payment', 1765000000, 1, 0, 1000),
		7 => array('incomplete', 'Offline Payment', 0, 1, 0, 1000),
	) as $id => $order) {
		$db->prepare("INSERT INTO orders VALUES (?, ?, ?, '', ?, ?, ?, ?, 1764000000)")->execute(array_merge(array($id), $order));
		$db->exec('INSERT INTO ship_tos VALUES (' . $id . ", '0000-00-00', '0000-00-00')");
		$db->exec('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (' . $id . ', ' . $id . ', 1, 0, 1)');
	}

	return $db;
}

function test_on_account_order_is_to_ship_and_picked_while_unpaid()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db = _on_account_order_ships_db();
	$ids = function ($where) use ($db) {
		return array_map('intval', $db->query('SELECT orders.id FROM orders WHERE ' . $where . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	foreach (array(false, true) as $cod_on) {
		$cod = $cod_on ? array(3) : array();
		$expected = array_merge(array(1, 2), $cod, array(6));
		pg_assert_same($expected, $ids(pg_order_list_quick_sql('to_ship', '2026-12-25', true, true, true, $cod_on, true)), 'To ship');
		pg_assert_same($expected, $ids("orders.status IN ('complete', 'exported') AND " . pg_pick_payment_ready_sql($cod_on, true, true)), 'the waves and Pack');
		pg_assert_same(array(1, 2, 3, 5), $ids(pg_order_list_quick_sql('awaiting_payment', '2026-12-25', true, true, true, $cod_on, true)), 'still unpaid');
	}

	// A site before the column has no order on an account.
	pg_assert_same(array(6), $ids(pg_order_list_quick_sql('to_ship', '2026-12-25', true, true, true, false, false)));
}

// The readers of the one rule; each has no payment test of its own.
function test_on_account_order_has_one_rule_and_these_readers()
{
	foreach (array(
		'includes/fn/order_list.php' => 'pg_order_payment_waits_sql($cod_on, $on_account_known)',
		'includes/fn/pick_waves.php' => 'pg_order_payment_waits_sql($cod_on, $on_account_known)',
		'includes/fn/pack.php' => 'pg_pick_payment_ready_sql()',
		'includes/fn/stock_count_held.php' => 'pg_pick_payment_ready_sql()',
		'shipworks.php' => 'pg_pick_payment_ready_sql()',
		'includes/dashboard/widgets/widget_9.php' => 'pg_order_quick_to_ship_sql()',
		'includes/fn/older_waiting.php' => 'pg_order_to_ship_menu_count()',
		'includes/workspace/digest_sheet.php' => "pg_order_list_quick_sql('to_ship'",
	) as $file => $call) {
		$source = _on_account_order_ships_source($file);
		pg_assert_contains($call, $source, $file);
		pg_assert_same(($file === 'includes/fn/order_list.php') ? 1 : 0, substr_count($source, 'erp_on_account = 1'), $file . ' writes the rule no second time');
	}
}

function test_on_account_order_counts_its_ship_by_day_from_its_order_date()
{
	pg_assert_same(1764000000, pg_pick_payable_from(0, 1764000000, true, 1000));
	pg_assert_contains('pg_order_on_account_sql(true)', pg_test_function_source('pg_pick_waiting_addresses'));
}

// The label of an order paid after it was sent would be bought for nothing.
function test_on_account_order_sent_before_its_payment_gets_no_automatic_label()
{
	pg_assert_contains('order_items.shipped_quantity < order_items.quantity', pg_test_function_source('pg_shipment_label_auto_candidates'));
}

function _on_account_order_ships_invoice($id, $account_id, $days, $open, $order_id = 0, $direction = 'sales')
{
	return array('id' => $id, 'account_id' => $account_id, 'direction' => $direction, 'days' => $days, 'order_id' => $order_id,
		'currency' => 'USD', 'exchange_rate' => '1.00000000', 'open' => $open, 'open_base' => $open);
}

function test_on_account_overdue_accounts()
{
	$open = array(
		_on_account_order_ships_invoice(1, 7, 3, 20000),
		_on_account_order_ships_invoice(2, 7, -10, 5000),
		_on_account_order_ships_invoice(3, 8, 0, 9000),
		_on_account_order_ships_invoice(4, 9, 12, 7000, 44),
		_on_account_order_ships_invoice(5, 10, 12, 7000, 0, 'purchase'),
		_on_account_order_ships_invoice(6, 11, 4, 3000),
	);
	$orders = array(array('id' => 44, 'paid_at' => 1765000000, 'type' => 'online'));
	$held = array(11 => array('USD' => array('amount' => 3000, 'amount_base' => 3000)));
	$late = erp_overdue_accounts_of($open, $orders, $held);

	pg_assert_same(array(7), array_keys($late), 'not one due today, paid already, a purchase or covered by money on the account');
	pg_assert_same(array(1), array_column($late[7], 'id'), 'the document not due yet is no overdue debt');
}

function test_on_account_attention_names_figures_only_to_who_may_read_them()
{
	$over = 'Over its credit limit: owes $50.00 against a limit of $10.00.';
	$told = pg_account_attention_text($over, 2, '$200.00', true);

	pg_assert_contains($over, $told);
	pg_assert_contains('$200.00', $told);
	pg_assert_same('', pg_account_attention_text($over, 2, '$200.00', false));

	pg_assert_true(pg_erp_account_list_allowed(array('role' => 2)) === (defined('ERP_ENABLED') && ERP_ENABLED));
	pg_assert_false(pg_erp_account_list_allowed(array('role' => 3, 'manage_ecommerce' => 1)));
	pg_assert_contains('pg_erp_account_list_allowed($user)', pg_test_function_source('pg_orders_account_attention'));
}

// A wave's orders are read together, whatever their number.
function test_on_account_attention_asks_no_query_an_order()
{
	$source = pg_test_function_source('pg_orders_account_attention');
	pg_assert_same(2, substr_count($source, 'db_items('));
	pg_assert_false(strpos(substr($source, strpos($source, 'foreach')), 'db_item(') !== false);
	pg_assert_contains('pg_orders_account_attention(', _on_account_order_ships_source('pick_wave.php'));
	pg_assert_contains('pg_orders_account_attention(', _on_account_order_ships_source('view_order.php'));
}
