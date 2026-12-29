<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the ERP says of an order that is paid while its invoice
 * waits for the receipt (includes/erp/storefront.php, late_fee.php), and of
 * an order paid at the door: its invoice's payment method and the time its
 * invoice is not overdue (includes/fn/cash_on_delivery.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');

function test_erp_order_on_road_invoice_names_cash_on_delivery()
{
	$order = array('id' => 5, 'type' => 'online', 'payment_method' => 'Offline Payment', 'erp_on_account' => 0, 'hands_over' => 1);

	pg_assert_same('KAPIDAODEME', erp_order_payment_method_code($order, true));
	pg_assert_same('EFT/HAVALE', erp_order_payment_method_code($order, false), 'event off: a transfer');
	pg_assert_same('EFT/HAVALE', erp_order_payment_method_code(array('hands_over' => 0) + $order, true), 'no goods: a transfer');
	pg_assert_same('DIGER', erp_order_payment_method_code(array('erp_on_account' => 1) + $order, true), 'on the account');
	pg_assert_same('ODEMEARACISI', erp_order_payment_method_code(array('type' => 'marketplace') + $order, true), 'a marketplace collects it');
	pg_assert_same('KREDIKARTI/BANKAKARTI', erp_order_payment_method_code(array('payment_method' => 'Credit/Debit Card') + $order, true));
}

// The order's payment came, its receipt is not written: the customer owes
// nothing, however late the invoice is.
function test_erp_order_paid_invoice_reads_paid_in_my_invoices()
{
	$row = array('id' => 7, 'doc_type' => 'invoice', 'issue_date' => '2026-11-01', 'grand_total' => 12000, 'grand_total_base' => 12000, 'paid_total' => 0);
	$aged = array('open' => 12000, 'open_base' => 12000, 'days' => 43);

	pg_assert_same(array('open' => 0, 'open_base' => 0, 'days' => 0, 'state' => 'paid'), erp_storefront_document_figures($row, $aged, '2026-12-24', 0, true));
	pg_assert_same('overdue', erp_storefront_document_figures($row, $aged, '2026-12-24')['state'], 'an order that is not paid');
	pg_assert_same('paid', erp_storefront_document_figures($row, array('open' => 7000, 'open_base' => 7000, 'days' => 0), '2026-12-24', 5000, true)['state'], 'a part returned');
	pg_assert_same('returned', erp_storefront_document_figures($row, null, '2026-12-24', 12000, true)['state'], 'all of it came back');
	pg_assert_same('return', erp_storefront_document_figures(array('doc_type' => 'return') + $row, null, '2026-12-24', 0, true)['state']);
}

// An exchange order: its return paid 80.00 of 120.00.
function test_erp_order_exchange_invoice_reads_open_by_the_difference()
{
	$row = array('id' => 7, 'doc_type' => 'invoice', 'issue_date' => '2026-11-01', 'grand_total' => 12000, 'grand_total_base' => 24000, 'paid_total' => 0);
	$aged = array('open' => 12000, 'open_base' => 24000, 'days' => 43);

	pg_assert_same(array('open' => 4000, 'open_base' => 8000, 'days' => 43, 'state' => 'overdue'), erp_storefront_document_figures($row, $aged, '2026-12-24', 0, false, 4000));
	pg_assert_same(3000, erp_storefront_document_figures($row, array('open' => 3000) + $aged, '2026-12-24', 0, false, 4000)['open'], 'open by less');
	pg_assert_same(4000, erp_storefront_document_figures(array('issue_date' => '2026-12-30') + $row, null, '2026-12-24', 0, false, 4000)['open'], 'dated ahead');
	pg_assert_same('paid', erp_storefront_document_figures($row, $aged, '2026-12-24', 0, true, 0)['state'], 'nothing left to pay');
}

// The fee runs on the difference from the start, and still does once staff
// move the return's receipt to this invoice.
function test_erp_order_exchange_late_fee_runs_on_the_difference()
{
	$invoice = array('id' => 7, 'full_number' => 'A1', 'order_id' => 5, 'grand_total' => 12000, 'grand_total_base' => 12000, 'effective_due' => '2026-01-31', 'reductions' => array());
	// An order without an id is asked nothing about its lines.
	$fee = function ($order, $booked = array()) use ($invoice) {
		$order += array('id' => 0, 'paid_at' => mktime(12, 0, 0, 1, 10, 2026), 'gift_card_short' => 4000, 'follows_kind' => 'exchange');
		$lines = erp_late_fee_lines(erp_late_fee_order_facts(array(array('order_id' => 0, 'reductions' => $booked) + $invoice), array($order), array()), '', '2026-03-02', 3)['lines'];

		return $lines ? array($lines[0]['days'], $lines[0]['average'], $lines[0]['fee']) : array();
	};

	pg_assert_same(array(30, 4000, 120), $fee(array()), 'on the difference');
	pg_assert_same(array(30, 4000, 120), $fee(array(), array(array('date' => '2026-02-10', 'amount' => 8000))), 'the return\'s receipt moved here');
	pg_assert_same(array(10, 4000, 40), $fee(array(), array(array('date' => '2026-02-10', 'amount' => 12000))), 'and the difference with it');
	pg_assert_same(array(), $fee(array('gift_card_short' => 0)), 'nothing left to pay');
	pg_assert_same(array(30, 12000, 360), $fee(array('follows_kind' => '')), 'a part gift cards left is another order\'s');

	$docs = array(array('id' => 7, 'order_id' => 0, 'grand_total' => 12000));
	$order = array('id' => 0, 'paid_at' => mktime(12, 0, 0, 1, 10, 2026), 'gift_card_short' => 4000, 'follows_kind' => 'exchange');
	pg_assert_same(array(array('invoice_id' => 7, 'day' => '2026-01-10', 'amount' => 8000)), erp_held_money_paid_credits($docs, array($order), '2026-03-02'), 'the held money reads the same');
	pg_assert_same(array(array('invoice_id' => 7, 'day' => '2026-01-10', 'amount' => 8000), array('invoice_id' => 7, 'day' => '2026-02-10', 'amount' => -8000)),
		erp_held_money_paid_credits($docs, array($order), '2026-03-02', array(array('invoice_id' => 7, 'day' => '2026-02-10', 'amount' => 8000))));

	$rows = erp_exchange_invoice_reductions(12000, 4000, '2026-01-10', array());
	pg_assert_same(array(array('date' => '2026-01-10', 'amount' => 8000)), $rows);

	$moved = array(array('date' => '2026-02-10', 'amount' => 8000));
	$sum = function ($rows) {
		return array_sum(array_column($rows, 'amount'));
	};
	pg_assert_same(8000, $sum(erp_exchange_invoice_reductions(12000, 4000, '2026-01-10', $moved)) + $sum($moved), 'the moved receipt is not counted twice');

	$paid = array(array('date' => '2026-02-20', 'amount' => 1500), array('date' => '2026-01-05', 'amount' => 8000));
	pg_assert_same(array(
		array('date' => '2026-01-10', 'amount' => 8000),
		array('date' => '2026-01-10', 'amount' => -8000),
	), erp_exchange_invoice_reductions(12000, 4000, '2026-01-10', $paid), 'the oldest first; what comes beyond the return\'s part is the buyer\'s');
	pg_assert_same(array(), erp_exchange_invoice_reductions(4000, 4000, '2026-01-10', array()), 'the whole invoice is owed');
}

function test_erp_order_paid_invoice_leaves_the_balance()
{
	$base = erp_base_currency();
	$position = array('base' => 15000, 'fc' => 15000, 'other' => 0, 'currency' => $base);
	$paid = array(array('currency' => $base, 'exchange_rate' => 1, 'open' => 10000, 'open_base' => 10000));
	$off = function ($held) use ($position, $paid) {
		return erp_storefront_paid_orders_off($position, $paid, $held)['base'];
	};

	pg_assert_same(5000, $off(array()), 'no receipt written');
	pg_assert_same(15000, $off(array($base => array('amount' => 10000, 'amount_base' => 10000))), 'the receipt is on the account, not allocated: in the balance already');
	pg_assert_same(9000, $off(array($base => array('amount' => 4000, 'amount_base' => 4000))), 'a part of it is');
	pg_assert_same(5000, $off(array('XXX' => array('amount' => 10000, 'amount_base' => 500000))), 'money of another currency closes nothing here');
}

function test_erp_order_paid_balance_in_the_accounts_currency()
{
	$position = array('base' => 700000, 'fc' => 10000, 'other' => 200000, 'currency' => 'EUR');
	$off = erp_storefront_paid_orders_off($position, array(
		array('currency' => 'EUR', 'exchange_rate' => 50, 'open' => 4000, 'open_base' => 200000),
		array('currency' => 'USD', 'exchange_rate' => 40, 'open' => 5000, 'open_base' => 200000),
	), array());

	pg_assert_same(array('base' => 300000, 'fc' => 6000, 'other' => 0, 'currency' => 'EUR'), $off);
}

// The fee stops the day the order's payment came, and one paid at the door
// earns none before it is delivered.
function test_erp_order_paid_late_fee_stops_with_the_payment()
{
	$invoice = array('id' => 7, 'full_number' => 'A1', 'order_id' => 5, 'grand_total' => 100000, 'grand_total_base' => 100000, 'effective_due' => '2026-01-31', 'reductions' => array());
	$fee = function ($orders, $owed_from) use ($invoice) {
		$sum = erp_late_fee_lines(erp_late_fee_order_facts(array($invoice), $orders, $owed_from), '', '2026-03-02', 3);

		return $sum['lines'] ? array($sum['lines'][0]['days'], $sum['lines'][0]['due_date']) : array();
	};
	$noon = mktime(12, 0, 0, 2, 10, 2026);

	pg_assert_same(array(30, '2026-01-31'), $fee(array(array('id' => 5, 'paid_at' => 0)), array()), 'not paid');
	pg_assert_same(array(10, '2026-01-31'), $fee(array(array('id' => 5, 'paid_at' => $noon)), array()), 'to the day it was paid');
	pg_assert_same(array(30, '2026-01-31'), $fee(array(array('id' => 5, 'paid_at' => $noon, 'gift_card_short' => 500)), array()), 'a part of the gift cards is still owed');
	pg_assert_same(array(), $fee(array(array('id' => 5, 'paid_at' => $noon)), array(5 => '2026-02-10')), 'paid at the door on delivery');
	pg_assert_same(array(20, '2026-01-31'), $fee(array(array('id' => 5, 'paid_at' => 0)), array(5 => '2026-02-10')), 'delivered, not paid: from the delivery');
	pg_assert_same(array(), $fee(array(array('id' => 5, 'paid_at' => 0)), array(5 => '2026-04-30')), 'still on its way');
	pg_assert_same(array(30, '2026-01-31'), $fee(array(array('id' => 5, 'paid_at' => 0)), array(5 => '2026-01-10')), 'a term longer than the way keeps its due date');
	pg_assert_same(array(), $fee(array(array('id' => 5, 'status' => 'cancelled', 'paid_at' => 0)), array()), 'a cancelled order earns no fee');
	pg_assert_same(array(), $fee(array(array('id' => 5, 'status' => 'cancelled', 'paid_at' => $noon)), array(5 => '2026-02-10')), 'nor one paid or delivered first');
	pg_assert_same(array(30, '2026-01-31'), $fee(array(array('id' => 5, 'status' => 'complete', 'paid_at' => 0)), array()), 'an order that stands does');
}

function test_erp_order_on_road_money_is_owed_from_the_delivery()
{
	$placed = mktime(15, 0, 0, 10, 1, 2026);
	$sent = mktime(17, 0, 0, 10, 3, 2026);
	$arrived = mktime(9, 0, 0, 10, 8, 2026);

	pg_assert_same('2026-10-08', pg_order_cod_owed_day($placed, $sent, 1, $arrived));
	pg_assert_same('2026-12-30', pg_order_cod_owed_day($placed, 0, 0, 0), 'not sent: the last day it is waited for');
	pg_assert_same('2026-12-02', pg_order_cod_owed_day($placed, $sent, 0, 0), 'sent, no delivery recorded');
	pg_assert_same('2026-12-02', pg_order_cod_owed_day($placed, $sent, 0, $arrived), 'one parcel of two is here');
}

// Two waits: not sent, from the day it was placed; sent, from the day the
// last parcel left.
function test_erp_order_on_road_two_waits()
{
	$placed = mktime(23, 30, 0, 6, 1, 2026);
	$day = function ($days, $from) {
		return date('Y-m-d', pg_calendar_days_later($days, $from));
	};

	pg_assert_true(pg_order_cod_on_road($placed, 0, 0, 0, $day(90, $placed)), 'day 90, not sent');
	pg_assert_false(pg_order_cod_on_road($placed, 0, 0, 0, $day(91, $placed)), 'day 91');

	$sent = pg_calendar_days_later(89, $placed);
	pg_assert_true(pg_order_cod_on_road($placed, $sent, 0, 0, $day(91, $placed)), 'sent on day 89: its own days count');
	pg_assert_true(pg_order_cod_on_road($placed, $sent, 0, 0, $day(60, $sent)), 'day 60 after it was sent');
	pg_assert_false(pg_order_cod_on_road($placed, $sent, 0, 0, $day(61, $sent)), 'day 61: no carrier is asked any more');

	$soon = pg_calendar_days_later(1, $placed);
	pg_assert_false(pg_order_cod_on_road($placed, $soon, 0, 0, $day(70, $placed)), 'sent early: the days of an order not sent are not for it');
	pg_assert_false(pg_order_cod_on_road($placed, $soon, 1, 0, $day(3, $placed)), 'delivered');
	pg_assert_false(pg_order_cod_on_road($placed, $soon, 0, 1, $day(3, $placed)), 'cancelled');
	pg_assert_same($day(60, $sent), pg_order_cod_owed_day($placed, $sent, 0, 0), 'the late fee starts where the wait ends');
}

function test_erp_order_on_road_line_opens_the_invoices()
{
	pg_assert_same('', erp_on_road_line_html(0));
	pg_assert_contains('filter=on_road&amp;direction=sales"', erp_on_road_line_html(2));
	pg_assert_contains('account_id=7"', erp_on_road_line_html(1, 7));
}

// The orders whose invoice is kept out of the overdue ones, on SQLite: the
// condition and pg_order_cod_on_road() keep the same.
function test_erp_order_on_road_sql_keeps_what_is_on_its_way()
{
	$known = array('paid_at' => true, 'on_account' => true, 'status' => true, 'shipped' => true, 'refunds' => false, 'told' => true);
	$today = '2026-12-24';

	pg_assert_same('', pg_order_cod_on_road_sql('i', $today, false, $known), 'event off: nothing is asked');
	pg_assert_same('', pg_order_cod_on_road_sql('i', $today, true, array('paid_at' => false) + $known), 'no payment is known');

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$new = strtotime('2026-12-17 12:00:00');
	$old = strtotime('2026-06-01 12:00:00');
	$ago = function ($days) use ($today) {
		return pg_calendar_days_later(-$days, strtotime($today . ' 12:00:00'));
	};
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE erp_invoices (id INT, order_id INT)');
	$db->exec('CREATE TABLE orders (id INT, status TEXT, payment_method TEXT, paid_at INT, erp_on_account INT, order_date INT)');
	$db->exec('CREATE TABLE ship_tos (id INT, order_id INT, delivered_told_at INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT DEFAULT '', shipped_at INT, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0)");

	$kept = array();

	// status, payment method, paid_at, on account, order date, recipient,
	// parcels (status => sent), kept
	foreach (array(
		1 => array('complete', 'Offline Payment', 0, 0, $new, 1, array('in_transit' => $new), true),
		2 => array('complete', 'Offline Payment', 0, 0, $new, 1, array('delivered' => $new), false),
		3 => array('complete', 'Offline Payment', $new, 0, $new, 1, array('in_transit' => $new), false),
		4 => array('complete', 'Offline Payment', 0, 1, $new, 1, array('in_transit' => $new), false),
		5 => array('complete', 'Offline Payment', 0, 0, $new, 0, array(), false),
		6 => array('cancelled', 'Offline Payment', 0, 0, $new, 1, array('returned' => $new), false),
		7 => array('exported', 'Offline Payment', 0, 0, $new, 1, array('returned' => $new), true),
		8 => array('complete', 'Offline Payment', 0, 0, $ago(91), 1, array(), false),
		9 => array('complete', 'Offline Payment', 0, 0, $ago(90), 1, array(), true),
		10 => array('complete', 'Credit/Debit Card', 0, 0, $new, 1, array('in_transit' => $new), false),
		11 => array('complete', 'Offline Payment', 0, 0, $old, 1, array('in_transit' => $ago(60)), true),
		12 => array('complete', 'Offline Payment', 0, 0, $ago(80), 1, array('in_transit' => $ago(61)), false),
		13 => array('complete', 'Offline Payment', 0, 0, $old, 1, array('delivered' => $ago(70), 'in_transit' => $ago(5)), true),
	) as $id => $order) {
		$db->exec('INSERT INTO erp_invoices VALUES (' . $id . ', ' . $id . ')');
		$db->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?)')->execute(array_merge(array($id), array_slice($order, 0, 5)));
		$db->prepare('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (?, ?, 1, 0, 0)')->execute(array($id, $order[5]));

		foreach ($order[6] as $status => $sent) {
			$db->prepare("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, shipped_at) VALUES (?, 1, 'T', ?, ?)")->execute(array($id, $status, $sent));
		}

		$kept[$id] = $order[7];

		if (($order[1] === 'Offline Payment') && !$order[2] && !$order[3] && $order[5]) {
			pg_assert_same($order[7], pg_order_cod_on_road($order[4], $order[6] ? max($order[6]) : 0, array_keys($order[6]) === array('delivered'), $order[0] === 'cancelled', $today), 'the pure rule, order ' . $id);
		}
	}

	$ids = $db->query('SELECT i.id FROM erp_invoices i WHERE ' . pg_order_cod_on_road_sql('i', $today, true, $known) . ' ORDER BY i.id')->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same(array_keys(array_filter($kept)), array_map('intval', $ids));

	// Order 13 was announced as delivered; what is on its way is a spare part.
	$asked = function () use ($db, $today, $known) {
		return array_map('intval', $db->query('SELECT i.id FROM erp_invoices i WHERE i.id = 13 AND ' . pg_order_cod_on_road_sql('i', $today, true, $known))->fetchAll(PDO::FETCH_COLUMN));
	};
	$db->exec('INSERT INTO ship_tos VALUES (1, 13, 0)');
	pg_assert_same(array(13), $asked(), 'not announced');
	$db->exec('UPDATE ship_tos SET delivered_told_at = ' . $ago(60));
	pg_assert_same(array(), $asked(), 'announced: a parcel sent since keeps nobody waiting');
}

// A counter sale paid at the till is nobody's debt: the digest, the follow-up
// and the flow event leave it out as the customer's mail does. A paid web
// order stays announced to the store, as its receipt is still to be recorded.
function test_erp_order_counter_paid_is_not_announced()
{
	$rows = array(
		array('id' => 1, 'order_id' => 11, 'direction' => 'sales'),
		array('id' => 2, 'order_id' => 12, 'direction' => 'sales'),
		array('id' => 3, 'order_id' => 13, 'direction' => 'sales'),
		array('id' => 4, 'order_id' => 0, 'direction' => 'sales'),
		array('id' => 5, 'order_id' => 0, 'direction' => 'purchase'),
	);
	$orders = array(
		array('id' => 11, 'type' => 'local', 'paid_at' => 1700000000),
		array('id' => 12, 'type' => 'local', 'paid_at' => 0),
		array('id' => 13, 'type' => 'online', 'paid_at' => 1700000000),
	);

	pg_assert_same(array(2, 3, 4, 5), array_column(erp_overdue_without_counter_paid($rows, $orders), 'id'), 'announced');
	pg_assert_same(array(2, 4, 5), array_column(erp_overdue_unpaid_documents($rows, $orders), 'id'), 'the customer is asked for');
	pg_assert_same(array(1), array_column(erp_counter_payments_to_record($rows, $orders), 'id'), 'to be recorded');
	pg_assert_same(array(), erp_counter_payments_to_record($rows, array()), 'a site without orders.paid_at');

	$notify = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
	pg_assert_contains('$rows = erp_overdue_without_counter_paid($rows, $orders);', $notify, 'the candidates every channel reads');
}

// The invoice of a cancelled order asks the customer for nothing: the money
// on the account pays the others first, and the shop reads why.
function test_erp_order_cancelled_invoice_is_not_asked_of_the_customer()
{
	$row = array('account_id' => 3, 'currency' => 'USD', 'exchange_rate' => 1, 'open' => 10000, 'phase' => 'new');
	$rows = array(
		array('id' => 1, 'order_id' => 11, 'order_cancelled' => true) + $row,
		array('id' => 2, 'order_id' => 12, 'order_cancelled' => false) + $row,
	);
	$orders = array(array('id' => 11, 'status' => 'cancelled', 'paid_at' => 0), array('id' => 12, 'status' => 'complete', 'paid_at' => 0));
	$asked = function ($held) use ($rows, $orders) {
		$sorted = erp_overdue_notify_sort($rows, $held ? array(3 => array('USD' => array('amount' => $held))) : array());

		return array(array_column($sorted['new'], 'id'), array_column(erp_overdue_asked_of_customer($sorted['new'], $orders), 'money_left', 'id'));
	};

	pg_assert_same(array(array(1, 2), array(2 => 10000)), $asked(0), 'the shop hears of both');
	pg_assert_same(array(array(1, 2), array(2 => 6000)), $asked(4000), 'the money is set against the one asked for');
	pg_assert_same(array(array(1, 2), array()), $asked(10000), 'which it pays');
	pg_assert_same(array(array(), array()), $asked(20000), 'and both, with nothing to say');
	pg_assert_same(array(1, 2), array_column(erp_overdue_unpaid_documents($rows, $orders), 'id'), 'My Invoices keeps it');
}
