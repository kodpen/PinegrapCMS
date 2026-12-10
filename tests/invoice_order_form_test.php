<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Invoice an Order screen's layout helpers
 * (includes/forms/invoice_order_form.php): the order counts, the columns and
 * the save bar with and without an order to pick.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/invoice_order_form.php');

function test_invoice_order_form_counts()
{
	pg_assert_same(array('orders' => 0, 'awaiting' => 0, 'listed' => 0), pg_invoice_order_form_counts(array()), 'no orders');
	pg_assert_same(array('orders' => 0, 'awaiting' => 0, 'listed' => 0), pg_invoice_order_form_counts(null), 'not a list');

	$paid = array('status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'paid_at' => '');
	$transfer = array('status' => 'complete', 'payment_method' => 'Offline Payment', 'paid_at' => '');

	$counts = pg_invoice_order_form_counts(array($paid, 'junk', $transfer));
	pg_assert_same(2, $counts['orders'], 'a row that is not an order is not counted');
	pg_assert_same(1, $counts['awaiting'], 'an unpaid bank transfer awaits payment; a card order does not');
}

function test_invoice_order_form_columns()
{
	$card = pg_invoice_order_form_card('<select id="order_id"></select>');
	pg_assert_true(strpos($card, 'lg:col-8 2xl:col-9 order-1') !== false, 'the form column');
	pg_assert_true(strpos($card, '<label for="order_id"') !== false, 'the picker keeps its label');

	$status = pg_invoice_order_form_status(array('orders' => 4, 'awaiting' => 1), '/pg/add_erp_manual_invoice.php?x="y"');
	pg_assert_true(strpos($status, 'lg:col-4 2xl:col-3 order-2') !== false, 'the status column after the form column');
	pg_assert_true(strpos($status, 'position-sticky" style="top:3.3rem;') !== false, 'the sticky box below the top bar');
	pg_assert_true(strpos($status, '<span class="badge theme-warning">1</span>') !== false, 'orders awaiting payment stand out');
	pg_assert_true(strpos($status, 'href="/pg/add_erp_manual_invoice.php?x=&quot;y&quot;"') !== false, 'the link is escaped');
	pg_assert_true(strpos(pg_invoice_order_form_status(array('orders' => 2, 'awaiting' => 0), '/m'), 'badge') === false, 'no badge while nothing awaits payment');
}

function test_invoice_order_form_layout()
{
	$open = pg_invoice_order_form_layout('<div>cols</div>', true);
	pg_assert_true(strpos($open, 'col-12 order-3 position-sticky') !== false, 'the sticky save bar');
	pg_assert_true(strpos($open, 'name="submit_create"') !== false && strpos($open, ' disabled>') === false, 'Create the Invoice works with an order to pick');
	pg_assert_true(strpos(pg_invoice_order_form_layout('', false), ' disabled>') !== false, 'Create the Invoice is disabled with no order waiting');
}

// More orders wait than the picker lists (the newest 500): the Summary
// counts every one of them, from the count query, and says the older ones
// are not in the list.
function test_invoice_order_form_counts_past_the_list()
{
	$transfer = array('status' => 'complete', 'payment_method' => 'Offline Payment', 'paid_at' => '');
	$listed = array($transfer, $transfer);

	$counts = pg_invoice_order_form_counts($listed, 2, array('orders' => '650', 'awaiting' => '40'));
	pg_assert_same(array('orders' => 650, 'awaiting' => 40, 'listed' => 2), $counts, 'the full list counts every order waiting');

	$counts = pg_invoice_order_form_counts($listed, 5, array('orders' => '650', 'awaiting' => '40'));
	pg_assert_same(array('orders' => 2, 'awaiting' => 2, 'listed' => 2), $counts, 'a list under the limit is every order');

	$counts = pg_invoice_order_form_counts($listed, 2, null);
	pg_assert_same(array('orders' => 2, 'awaiting' => 2, 'listed' => 2), $counts, 'no count to read: the list');

	$status = pg_invoice_order_form_status(array('orders' => 650, 'awaiting' => 40, 'listed' => 500), '/m');
	pg_assert_contains('>650<', $status, 'Orders to invoice is every order waiting');
	pg_assert_contains('The list shows the newest 500 of them', $status, 'the older orders are named');

	pg_assert_true(strpos(pg_invoice_order_form_status(array('orders' => 3, 'awaiting' => 0, 'listed' => 3), '/m'), 'The list shows') === false, 'no note while every order is listed');
}

// The notice after the invoice is created names what the order still waits
// for: a bank transfer, a payment its service left pending, or the customer's
// account; a paid order has none.
function test_invoice_order_form_created_notice()
{
	pg_assert_same('', pg_invoice_order_form_created_notice(null), 'no order');
	pg_assert_same('', pg_invoice_order_form_created_notice(array('status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => '0')), 'a card payment');

	$transfer = pg_invoice_order_form_created_notice(array('status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0'));
	pg_assert_contains('bank transfer', $transfer, 'a bank transfer');

	$stripe = pg_invoice_order_form_created_notice(array('status' => 'complete', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_3PqXyZ', 'paid_at' => '0'));
	pg_assert_true($stripe !== '', 'a Stripe payment still processing');
	pg_assert_true(strpos($stripe, 'bank transfer') === false, 'is no bank transfer');

	$paypal = pg_invoice_order_form_created_notice(array('status' => 'complete', 'payment_method' => 'PayPal Checkout', 'transaction_id' => '3C6', 'paid_at' => '0'));
	pg_assert_same($stripe, $paypal, 'a pending PayPal capture');

	$account = pg_invoice_order_form_created_notice(array('status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0', 'erp_on_account' => '1'));
	pg_assert_true(($account !== '') && (strpos($account, 'bank transfer') === false), 'an order put on the customer\'s account');
}
