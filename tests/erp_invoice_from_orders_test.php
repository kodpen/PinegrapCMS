<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the invoice of several orders
 * (includes/erp/invoice_from_orders.php): which orders may stand on one and
 * why each other is refused, the order they take on the paper, the figures
 * and facts its header states, and what the writer asks before a number is
 * taken. The orders are invented.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/erp/invoice_from_orders.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_from_orders.php');
}

// What is asked of an order, of one that may stand on the invoice.
function erp_invoice_from_orders_test_facts($id, $more = array())
{
	return $more + array(
		'order_id' => $id,
		'order_number' => 900 + $id,
		'found' => true,
		'day' => '2026-11-10',
		'status' => 'complete',
		'type' => 'online',
		'invoiced' => false,
		'outside' => false,
		'on_account' => true,
		'received' => false,
		'account_id' => 7,
		'currency' => 'TRY',
		'prices_include_tax' => 0,
	);
}

// The keys of the refused orders, by order id.
function erp_invoice_from_orders_test_keys($facts)
{
	$keys = array();

	foreach (erp_invoice_orders_pick($facts)['refused'] as $row) {
		$keys[$row['order_id']] = erp_notice_key_parts($row['error_key'])['key'];
	}

	return $keys;
}

function test_erp_invoice_from_orders_names_the_reason_of_each_refusal()
{
	$cases = array(
		'order_missing' => array('found' => false),
		'order_counter_sale' => array('type' => 'local'),
		'order_cancelled' => array('status' => 'cancelled'),
		'order_incomplete' => array('status' => 'incomplete'),
		'order_invoiced' => array('invoiced' => true),
		'order_invoiced_outside' => array('outside' => true),
		'order_money_received' => array('received' => true),
		'order_not_on_account' => array('on_account' => false),
		'order_no_account' => array('account_id' => 0),
		'order_other_account' => array('account_id' => 8),
		'order_other_currency' => array('currency' => 'EUR'),
		'order_other_price_mode' => array('prices_include_tax' => 1),
	);

	foreach ($cases as $key => $more) {
		$facts = array(erp_invoice_from_orders_test_facts(1), erp_invoice_from_orders_test_facts(2), erp_invoice_from_orders_test_facts(3, $more));
		$picked = erp_invoice_orders_pick($facts);

		pg_assert_same(array(3 => $key), erp_invoice_from_orders_test_keys($facts), $key);
		pg_assert_same(array(1, 2), $picked['order_ids'], $key . ': the others stay');
		pg_assert_same(903, $picked['refused'][0]['order_number'], $key . ': the order is named');
		pg_assert_true(erp_notice_sentence($key, array('x', 'y', 'z')) !== null, $key . ' has a sentence');
	}
}

// The account, the currency and the price mode are those of the first order
// that may be invoiced at all: a refused one does not set them.
function test_erp_invoice_from_orders_first_order_sets_what_the_others_match()
{
	$facts = array(
		erp_invoice_from_orders_test_facts(1, array('account_id' => 8, 'received' => true, 'day' => '2026-11-01')),
		erp_invoice_from_orders_test_facts(2),
		erp_invoice_from_orders_test_facts(3, array('status' => 'exported')),
	);
	$picked = erp_invoice_orders_pick($facts);

	pg_assert_same(array(2, 3), $picked['order_ids']);
	pg_assert_same(array(1 => 'order_money_received'), erp_invoice_from_orders_test_keys($facts));
	pg_assert_same(7, $picked['account_id']);
	pg_assert_same('TRY', $picked['currency']);
}

function test_erp_invoice_from_orders_stand_by_day_then_number()
{
	$facts = array(
		erp_invoice_from_orders_test_facts(5, array('day' => '2026-11-12')),
		erp_invoice_from_orders_test_facts(6, array('day' => '2026-11-10', 'order_number' => 1000)),
		erp_invoice_from_orders_test_facts(7, array('day' => '2026-11-10', 'order_number' => 999)),
	);

	pg_assert_same(array(7, 6, 5), erp_invoice_orders_pick($facts)['order_ids'], 'a number is compared as a number');
}

function test_erp_invoice_from_orders_counts_each_order_once()
{
	pg_assert_same(array(3, 4, 11), erp_invoice_order_ids(array('11', 4, 3, '4', 0, -2)), 'the locks are taken in this order');
	pg_assert_same('orders_too_few', erp_notice_key_parts(erp_invoice_order_count_refusal(1))['key']);
	pg_assert_same('', erp_invoice_order_count_refusal(2));
	pg_assert_same('', erp_invoice_order_count_refusal(50));
	pg_assert_same('orders_too_many', erp_notice_key_parts(erp_invoice_order_count_refusal(51))['key']);
}

// Payment, gift card and store credit, each alone.
function test_erp_invoice_from_orders_money_received()
{
	$none = array('paid_at' => 0, 'transaction_id' => '', 'payment_method' => 'Offline Payment', 'order_date' => 1762700000,
		'gift_card_discount' => 0, 'refunded_amount' => 0);

	pg_assert_same(false, erp_invoice_order_money_in($none, array()), 'nothing');
	pg_assert_same(true, erp_invoice_order_money_in(array('paid_at' => 1762800000) + $none, array()), 'a payment');
	pg_assert_same(true, erp_invoice_order_money_in(array('transaction_id' => 'demo-1', 'payment_method' => 'Credit/Debit Card') + $none, array()), 'a gateway\'s payment');
	pg_assert_same(true, erp_invoice_order_money_in(array('gift_card_discount' => 500) + $none, array()), 'a gift card asked for');
	pg_assert_same(true, erp_invoice_order_money_in(array('refunded_amount' => 100) + $none, array()), 'money given back');

	foreach (array('gift_card' => 1, 'return_paid' => 1, 'store_credit' => 1, 'receipt' => true) as $read => $value) {
		pg_assert_same(true, erp_invoice_order_money_in($none, array($read => $value)), $read);
	}
}

function test_erp_invoice_from_orders_totals_are_the_sums()
{
	$totals = erp_invoice_orders_totals(array(
		array('subtotal' => 1000, 'tax_total' => 200, 'grand_total' => 1200, 'shipping_total' => 0, 'charges_left' => 0),
		array('subtotal' => 500, 'tax_total' => 100, 'grand_total' => 700, 'shipping_total' => 100),
	));

	pg_assert_same(1500, $totals['subtotal']);
	pg_assert_same(300, $totals['tax_total']);
	pg_assert_same(100, $totals['shipping_total']);
	pg_assert_same(0, $totals['gift_card_total']);
	pg_assert_same(1900, $totals['grand_total']);
}

// The header states a fact only where every order agrees on it.
function test_erp_invoice_from_orders_header_states_what_the_orders_share()
{
	$one = array('is_internet_sale' => 1, 'web_address' => 'shop.example.com', 'payment_method' => 'OTHER', 'payment_date' => '0000-00-00',
		'shipment_date' => '2026-11-11', 'carrier_title' => 'Demo Cargo', 'carrier_vkn' => '1111111111');

	pg_assert_same($one, erp_invoice_orders_sale(array($one, $one)), 'the same facts');

	$sale = erp_invoice_orders_sale(array($one, array('shipment_date' => '2026-11-12', 'carrier_vkn' => '2222222222', 'is_internet_sale' => 0, 'web_address' => '') + $one));

	pg_assert_same('0000-00-00', $sale['shipment_date'], 'two days');
	pg_assert_same('', $sale['carrier_vkn'], 'two carriers');
	pg_assert_same('', $sale['carrier_title'], 'a carrier\'s name goes with its number');
	pg_assert_same(0, $sale['is_internet_sale'], 'one was no internet sale');
	pg_assert_same('', $sale['web_address']);
	pg_assert_same('OTHER', $sale['payment_method']);
}

// The body of a function of a file under includes/erp.
function erp_invoice_from_orders_test_body($file, $name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file));
	$from = strpos($source, 'function ' . $name . '(');

	return ($from === false) ? '' : substr($source, $from, (int) strpos($source, "\n}\n", $from) - $from);
}

// Two people who invoice the same orders at once: the second waits for the
// locks, and the orders are read once they are held.
function test_erp_invoice_from_orders_takes_the_locks_before_it_reads()
{
	$body = erp_invoice_from_orders_test_body('invoice_from_orders.php', 'erp_invoice_from_orders');
	$sorted = strpos($body, 'erp_invoice_order_ids(');
	$lock = strpos($body, 'erp_order_invoice_lock($order_id, true');
	$write = strpos($body, 'erp_invoice_from_orders_locked(');
	$finally = strpos($body, 'finally');

	pg_assert_true(($sorted !== false) && ($sorted < $lock), 'in ascending id');
	pg_assert_true(($lock !== false) && ($lock < $write), 'before the orders are read');
	pg_assert_true(($finally !== false) && (strpos($body, 'erp_order_invoice_lock($held, false)', $finally) !== false), 'given back whatever happens');
}

// Every order's total is checked before the transaction, so a mismatch in the
// second leaves no number, no header and no line.
function test_erp_invoice_from_orders_checks_every_total_before_it_writes()
{
	$body = erp_invoice_from_orders_test_body('invoice_from_orders.php', 'erp_invoice_from_orders_locked');
	$review = strpos($body, 'erp_invoice_orders_review(');
	$check = strpos($body, "['grand_total'] !== ");
	$begin = strpos($body, 'erp_tx_begin(');

	pg_assert_true(($review !== false) && ($check !== false) && ($review < $check), 'the orders, then their totals');
	pg_assert_true(($begin !== false) && ($check < $begin), 'before the transaction');
	pg_assert_true($begin < strpos($body, 'erp_next_number('), 'the number inside it');
	pg_assert_same(1, substr_count($body, 'erp_order_invoice_write('), 'one paper, one movement on the account');
	pg_assert_contains('mysqli_affected_rows', $body, 'each order has to be free still');
}

// An invoice of several orders holds 0 on its header, as a typed one does: a
// stock read that asks the header alone takes the goods out a second time.
function test_erp_invoice_from_orders_stock_reads_ask_who_the_orders_are()
{
	foreach (array('stock.php', 'stock_plan.php', 'api_stock.php', 'order_profit.php', 'books_start.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);
		pg_assert_same(0, preg_match('/\\$invoice\\[\'order_id\'\\]|\\bi\\.order_id\\b|\\berp_invoices\\.order_id\\b/', $source), $file . ' asks invoice_orders.php');
	}

	pg_assert_contains('other_line.order_id NOT IN (0, ', erp_invoice_from_orders_test_body('order_profit.php', 'erp_order_profit_input'), 'an order\'s cost is of its own lines');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_from_orders.php'), 'what a return paid is asked wherever the writer is loaded');
}
