<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment provider of an order (includes/fn/payment_provider.php):
 * who took a card order's payment, which driver is asked to give the money
 * back, where a return goes after the store chose another gateway, and which
 * cart a PayPal Express return pays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_step.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report.php');

function payment_provider_test_order($changes = array())
{
	return $changes + array('id' => '438', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => '12345678', 'payment_driver' => '');
}

/* ---------------------------------------------------------------------------
   Who took it
   --------------------------------------------------------------------------- */

function test_payment_provider_is_the_recorded_one()
{
	$cases = array(
		'recorded'                       => array(array('payment_driver' => 'iyzico'), 'Stripe PaymentIntents', 'iyzico', 'recorded'),
		'recorded, the id says Stripe'   => array(array('payment_driver' => 'iyzico', 'transaction_id' => 'pi_1'), '', 'iyzico', 'recorded'),
		'a PaymentIntent before it'      => array(array('transaction_id' => 'pi_3Abc'), 'Iyzipay', 'stripe', 'payment_id'),
		'a classic charge before it'     => array(array('transaction_id' => 'ch_3Abc'), '', 'stripe', 'payment_id'),
		'an older order that says none'  => array(array(), 'Iyzipay', 'iyzico', 'gateway'),
		'a frozen gateway'               => array(array(), 'Authorize.Net', '', ''),
		'no gateway'                     => array(array(), '', '', ''),
		'a method of its own'            => array(array('payment_method' => 'PayPal Checkout', 'transaction_id' => 'pi_1'), 'Iyzipay', 'paypal', 'method'),
		'a bank transfer'                => array(array('payment_method' => 'Offline Payment'), 'Iyzipay', '', ''),
		'a value that is no driver key'  => array(array('payment_driver' => "x' OR 1"), 'Iyzipay', 'iyzico', 'gateway'),
	);

	foreach ($cases as $label => $case) {
		pg_assert_same(array('key' => $case[2], 'source' => $case[3]), pg_payment_provider_decide(payment_provider_test_order($case[0]), $case[1]), $label);
	}

	// A row read without the column.
	pg_assert_same('iyzico', pg_payment_provider_decide(array('payment_method' => 'Credit/Debit Card'), 'Iyzipay')['key']);
}

// The gateway of now is a guess: it is asked, but never named.
function test_payment_provider_names_only_what_is_known()
{
	pg_assert_same('Stripe', pg_payment_provider_name(payment_provider_test_order(array('payment_driver' => 'stripe'))));
	pg_assert_same('Stripe', pg_payment_provider_name(payment_provider_test_order(array('transaction_id' => 'pi_1'))));
	pg_assert_same('', pg_payment_provider_name(payment_provider_test_order()));
	pg_assert_same('gone_addon', pg_payment_provider_name(payment_provider_test_order(array('payment_driver' => 'gone_addon'))), 'a driver no longer installed');
}

// Without the store's keys no provider is asked, and it is named instead. The
// test site holds no keys at all.
function test_payment_provider_without_keys_is_not_asked()
{
	foreach (array('refund', 'cancel') as $operation) {
		pg_assert_same('', pg_payment_provider_driver(payment_provider_test_order(array('payment_driver' => 'stripe')), $operation, 'Iyzipay'), 'never the gateway of now');
		pg_assert_same('iyzico', pg_payment_provider_driver(payment_provider_test_order(), $operation, 'Iyzipay'), 'an order that says nothing asks as before');
		pg_assert_same('', pg_payment_provider_driver(payment_provider_test_order(), $operation, 'Authorize.Net'));
	}

	pg_assert_same('Stripe', pg_payment_provider_without_keys(payment_provider_test_order(array('payment_driver' => 'stripe'))));
	pg_assert_same('PayPal Checkout', pg_payment_provider_without_keys(payment_provider_test_order(array('payment_method' => 'PayPal Checkout'))));
	pg_assert_same('', pg_payment_provider_without_keys(payment_provider_test_order()), 'not known, so not said');
	pg_assert_same('', pg_payment_provider_without_keys(payment_provider_test_order(array('payment_method' => 'Offline Payment'))));
}

function test_payment_provider_panel_opens_at_the_providers_own()
{
	$iyzico = pg_payment_provider_panel(payment_provider_test_order(array('payment_driver' => 'iyzico')), 'Stripe PaymentIntents', 'live');
	pg_assert_same('https://merchant.iyzipay.com/transactions/12345678', $iyzico['url'], 'after the store chose Stripe');

	$stripe = pg_payment_provider_panel(payment_provider_test_order(array('transaction_id' => 'pi_3Abc')), 'Iyzipay', 'live');
	pg_assert_same('Stripe', $stripe['label']);
	pg_assert_same('https://dashboard.stripe.com/payments/pi_3Abc', $stripe['url'], 'not iyzico\'s panel at a Stripe payment');

	pg_assert_same('https://sandbox-merchant.iyzipay.com/transactions/12345678', pg_payment_provider_panel(payment_provider_test_order(), 'Iyzipay', 'test')['url'], 'an older order');
	pg_assert_same('https://merchant.iyzipay.com/dashboard', pg_payment_provider_panel(payment_provider_test_order(array('payment_method' => 'Offline Payment')), 'Iyzipay', 'live')['url'], 'a transfer: the start page');
	pg_assert_same(null, pg_payment_provider_panel(payment_provider_test_order(array('payment_method' => 'PayPal Checkout')), 'Iyzipay', 'live'));
	pg_assert_same(null, pg_payment_provider_panel(payment_provider_test_order(), 'Authorize.Net', 'live'));
}

// Both windows and the notice after a cancel name the provider, where it is known.
function test_payment_provider_words_name_where_the_money_goes_back()
{
	$effects = pg_order_cancel_effects(array('payment' => array('action' => 'manual', 'remaining' => 100, 'refunded' => 0)));
	$text = function ($effects) {
		return lang($effects[0]['text']);
	};
	$manual = array('action' => 'manual', 'remaining' => 100, 'refunded' => 0);

	pg_assert_contains('(Stripe)', $text(pg_payment_provider_cancel_effects($effects, $manual, 'Stripe', '0', '1')));
	pg_assert_contains('The remaining 3', $text(pg_payment_provider_cancel_effects($effects, array('refunded' => 50) + $manual, 'Stripe', '2', '3')));
	pg_assert_same($effects, pg_payment_provider_cancel_effects($effects, $manual, '', '0', '1'), 'not known: as before');
	pg_assert_same($effects, pg_payment_provider_cancel_effects($effects, array('action' => 'void') + $manual, 'Stripe', '0', '1'));

	pg_assert_contains('(a &lt;b&gt;)', pg_order_refund_instruction('Credit/Debit Card', 'a <b>'));
	pg_assert_contains('payment provider dashboard', pg_order_refund_instruction('Credit/Debit Card'));
	pg_assert_contains('bank transfer', pg_order_refund_instruction('Offline Payment', 'Stripe'));

	$order = payment_provider_test_order(array('payment_driver' => 'stripe', 'transaction_id' => 'pi_1'));
	pg_assert_same(array('driver' => '', 'service' => 'Stripe'), pg_payment_provider_refund_offer($order), 'the window opens without its keys');
	pg_assert_contains('Stripe took this payment', pg_payment_provider_refund_refusal($order));
	pg_assert_contains('dashboard.stripe.com/payments/pi_1', pg_payment_provider_elsewhere_dialog($order));
	pg_assert_same('Credit/Debit Card (Stripe)', pg_payment_provider_log_method($order));
	pg_assert_same('Offline Payment', pg_payment_provider_log_method(array('payment_method' => 'Offline Payment')));
}

/* ---------------------------------------------------------------------------
   Written with the payment
   --------------------------------------------------------------------------- */

function test_payment_provider_is_written_with_the_payment()
{
	pg_assert_same(array(), pg_payment_provider_values('stripe'), 'nothing without the column');
	pg_assert_same('', pg_payment_provider_key("stripe'"));
	pg_assert_same('', pg_payment_provider_key(null));
	pg_assert_same('pay_with_iyzico', pg_payment_provider_key('pay_with_iyzico'));
	pg_assert_true(in_array('payment_driver', pg_order_complete_columns(), true));

	$started = array('transaction_id' => 'pi_1', 'total' => 100);
	$query = pg_order_payment_started_query(42, $started, array('payment_method' => 'Credit/Debit Card', 'payment_driver' => 'stripe'), array('payment_driver'));
	pg_assert_contains('payment_driver = ?', $query['sql']);
	pg_assert_same(array('stripe', '42'), array_slice($query['params'], -2));
	pg_assert_false(strpos(pg_order_payment_started_query(42, $started, array('payment_driver' => 'stripe'), array())['sql'], 'payment_driver'), 'without the column');

	$fee = pg_form_payment_settle_query(12, 'Credit/Debit Card', 'pi_1', 15000, array('payment_driver' => 'stripe'));
	pg_assert_same("UPDATE orders SET payment_method = ?, transaction_id = ?, subtotal = ?, total = ?, payment_driver = ? WHERE id = ? AND status = 'incomplete'", $fee['sql']);
	pg_assert_same(array('Credit/Debit Card', 'pi_1', '15000', '15000', 'stripe', '12'), $fee['params']);
}

/* ---------------------------------------------------------------------------
   The return goes to the driver its payment was started at
   --------------------------------------------------------------------------- */

function test_payment_provider_return_goes_to_the_started_driver()
{
	foreach (array('Iyzipay', 'Authorize.Net', 'PayPal Payflow Pro', '') as $gateway) {
		pg_assert_same('stripe', pg_payment_checkout_driver('Credit/Debit Card', $gateway, 'stripe_return', true), $gateway);
	}

	pg_assert_same('iyzico', pg_payment_checkout_driver('Credit/Debit Card', 'Stripe PaymentIntents', 'iyzipay_threedsecure_return', true));
	pg_assert_same('iyzico', pg_payment_checkout_driver('Credit/Debit Card', 'Iyzipay', 'stripe_return', false), 'no payment of this visit');
	pg_assert_same('iyzico', pg_payment_checkout_driver('Credit/Debit Card', 'Iyzipay', '', true), 'no return');
	pg_assert_same('', pg_payment_checkout_driver('PayPal Express Checkout', 'Iyzipay', 'paypal_express_checkout_return', true));
}

// The checkout page drawn after an unanswered return asks for the documents
// again; the return that completes the order knows what was accepted.
function test_payment_provider_documents_wait_with_the_payment()
{
	$kept = pg_payment_documents_kept(null, 7, array('preinfo', 'contract'));

	pg_assert_same(array('order_id' => 7, 'types' => array('preinfo', 'contract')), $kept);
	pg_assert_same($kept, pg_payment_documents_kept($kept, 7, array()), 'a second unanswered return');
	pg_assert_same(array(), pg_payment_documents_kept($kept, 8, array())['types'], 'another order');
	pg_assert_same(array('kvkk'), pg_payment_documents_kept($kept, 7, array('kvkk'))['types'], 'what is ticked now counts');
}

/* ---------------------------------------------------------------------------
   PayPal Express Checkout
   --------------------------------------------------------------------------- */

function test_payment_provider_express_pays_the_cart_it_was_started_for()
{
	$with = array('Credit/Debit Card', 'PayPal Express Checkout');
	$session = array('paypal_express_totals' => pg_payment_express_totals(null, 'EC-1', 1500));

	pg_assert_same('', pg_payment_express_refusal(false, 1500, 'EC-1', $session, $with));
	pg_assert_same('', pg_payment_express_refusal(false, 1500, 'EC-0', array(), $with), 'started before the totals were kept');
	pg_assert_contains('Nothing was charged', pg_payment_express_refusal(false, 1600, 'EC-1', $session, $with), 'another total');
	pg_assert_contains('cannot be paid with PayPal', pg_payment_express_refusal(true, 1500, 'EC-1', $session, array('Credit/Debit Card')), 'not offered for this cart');

	$kept = null;
	foreach (array('EC-1', 'EC-2', 'EC-3', 'EC-4', 'EC-5', 'EC-6') as $index => $token) {
		$kept = pg_payment_express_totals($kept, $token, $index);
	}
	pg_assert_same(array('EC-2', 'EC-3', 'EC-4', 'EC-5', 'EC-6'), array_keys($kept));
	pg_assert_same($kept, pg_payment_express_totals($kept, '', 5));

	$submit = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_true(strpos($submit, 'pg_payment_express_refusal(') < strpos($submit, 'DoExpressCheckoutPayment'), 'asked before PayPal is');
}

/* ---------------------------------------------------------------------------
   Reports
   --------------------------------------------------------------------------- */

function test_payment_provider_sql_reads_as_the_rule_does()
{
	$sql = pg_payment_provider_sql('o');

	pg_assert_contains("o.payment_method = 'PayPal Checkout' THEN 'paypal'", $sql);
	pg_assert_contains("IN ('pi_', 'ch_')) THEN 'stripe'", $sql);
	pg_assert_contains("CASE WHEN '' <> '' THEN ''", $sql, 'without the column');
}

// The report offers the level only where its columns can keep it.
function test_payment_provider_report_level_waits_for_its_column()
{
	pg_assert_false(pg_report_column_keeps("enum('','payment_method')", 'payment_driver'));
	pg_assert_true(pg_report_column_keeps("enum('','payment_method','payment_driver')", 'payment_driver'));
	pg_assert_true(pg_report_column_keeps('varchar(32)', 'payment_driver'));
	pg_assert_false(pg_report_column_keeps('varchar(8)', 'payment_driver'));
	pg_assert_false(pg_report_column_keeps('', 'payment_driver'), 'not read');
	pg_assert_false(pg_payment_provider_listed('order_reports', array('summarize_by_1')));
}
