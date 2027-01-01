<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order's type, cancellation and refund state on the external
 * API's Order (includes/api/resources/orders.php): the presenter with and
 * without the optional columns, the select that reads only the columns the
 * site has, and the schema that declares them nullable.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

// orders.php pulls in the outbound webhook module, whose gate asks for
// init.php; behind the gate both files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// The presenter's money and time helpers live in includes/api/response.php,
// which loads only behind the API's own entry. Stand-ins of the same shape.
if (!function_exists('api_money')) {
	function api_money($minor_units)
	{
		return (int) $minor_units;
	}
}

if (!function_exists('api_time')) {
	function api_time($unix)
	{
		$unix = (int) $unix;

		return ($unix <= 0) ? null : gmdate('Y-m-d\TH:i:s\Z', $unix);
	}
}

// An order row as api_order_select() reads it on a site without the optional
// columns.
function api_order_present_test_row()
{
	return array(
		'id' => '812', 'order_number' => '1000812', 'order_date' => '1793023380', 'status' => 'cancelled',
		'contact_id' => '0', 'member_id' => null,
		'billing_first_name' => 'Ada', 'billing_last_name' => 'Lovelace',
		'billing_email_address' => 'ada@example.com', 'billing_company' => '',
		'billing_address_1' => '', 'billing_address_2' => '', 'billing_city' => '',
		'billing_state' => '', 'billing_zip_code' => '', 'billing_country' => '',
		'billing_phone_number' => '',
		'subtotal' => '1000', 'discount' => '0', 'tax' => '180', 'shipping' => '0',
		'surcharge' => '0', 'total' => '1180',
		'payment_method' => '', 'transaction_id' => 'TY-55', 'special_offer_code' => ''
	);
}

function test_api_order_present_with_the_state_columns()
{
	$row = api_order_present_test_row();
	$row['type'] = 'marketplace';
	$row['cancelled_at'] = '1793023380';
	$row['cancellation_reason'] = 'Out of stock';
	$row['refund_status'] = 'manual_required';
	$row['refunded_amount'] = '2887';

	$order = api_order_present($row);

	pg_assert_same('marketplace', $order['type'], 'type as stored');
	pg_assert_same(gmdate('Y-m-d\TH:i:s\Z', 1793023380), $order['cancelled_at'], 'cancelled_at as an ISO moment');
	pg_assert_same('Out of stock', $order['cancellation_reason'], 'the reason as written');
	pg_assert_same('manual_required', $order['refund_status'], 'refund_status as stored');
	pg_assert_same(2887, $order['refunded_amount'], 'the payment money given back, in minor units');
}

function test_api_order_present_the_eu_vat_id()
{
	$row = api_order_present_test_row();
	$row['vat_id'] = 'DE123456789';
	$row['vat_checked_at'] = '1793023380';
	$row['vat_request_id'] = 'WAPIAAAAW1234567';

	$order = api_order_present($row);

	pg_assert_same('DE123456789', $order['vat_id'], 'the id as stored');
	pg_assert_same(gmdate('Y-m-d\TH:i:s\Z', 1793023380), $order['vat_checked_at'], 'the check time as an ISO moment');
	pg_assert_same('WAPIAAAAW1234567', $order['vat_request_id'], 'the consultation number');

	$row['tax_exempt'] = '0';
	$row['vat_id'] = '';
	$row['vat_checked_at'] = '0';
	$row['vat_request_id'] = '';
	$order = api_order_present($row);

	pg_assert_same('', $order['vat_id'], 'empty when no id was confirmed');
	pg_assert_same(null, $order['vat_checked_at'], 'null when never checked');
	pg_assert_same(false, $order['reverse_charge'], 'no reverse charge');
}

// Once an erasure took the number the order is still said to be a reverse
// charge, by a field of its own.
function test_api_order_present_an_erased_vat_id()
{
	$row = api_order_present_test_row();
	$row['tax_exempt'] = '1';
	$row['vat_id'] = PG_VAT_ID_ERASED;
	$row['vat_checked_at'] = '1793023380';
	$row['vat_request_id'] = '';
	$order = api_order_present($row);

	pg_assert_same(array(null, true, true), array($order['vat_id'], $order['reverse_charge'], $order['tax_exempt']), 'no number, the reverse charge stays');
	pg_assert_same(gmdate('Y-m-d\TH:i:s\Z', 1793023380), $order['vat_checked_at'], 'and the day of the check');
}

function test_api_order_present_an_order_never_cancelled()
{
	$row = api_order_present_test_row();
	$row['status'] = 'complete';
	$row['type'] = 'local';
	$row['cancelled_at'] = null;
	$row['cancellation_reason'] = '';
	$row['refund_status'] = '';

	$order = api_order_present($row);

	pg_assert_same('local', $order['type'], 'a counter sale');
	pg_assert_same(null, $order['cancelled_at'], 'null unless cancelled');
	pg_assert_same('', $order['cancellation_reason'], 'empty when there is no reason');
	pg_assert_same('', $order['refund_status'], 'empty when no refund was attempted');
}

function test_api_order_present_without_the_state_columns()
{
	$order = api_order_present(api_order_present_test_row());

	foreach (array('type', 'cancelled_at', 'cancellation_reason', 'refund_status', 'refunded_amount', 'vat_id', 'vat_checked_at', 'vat_request_id', 'key_code') as $field) {
		pg_assert_true(array_key_exists($field, $order), $field . ' is always in the answer');
		pg_assert_same(null, $order[$field], $field . ' is null on a site without its column');
	}
}

function test_api_order_select_reads_only_the_columns_the_site_has()
{
	$all = api_order_select(api_order_state_columns());

	foreach (array('type', 'cancelled_at', 'cancellation_reason', 'refund_status', 'refunded_amount', 'vat_id', 'vat_checked_at', 'vat_request_id', 'key_code') as $column) {
		pg_assert_true(strpos($all, 'orders.' . $column . ',') !== false, $column . ' is selected when the site has it');
	}

	$none = api_order_select(array());

	foreach (array('orders.type', 'orders.cancelled_at', 'orders.cancellation_reason', 'orders.refund_status', 'orders.refunded_amount') as $column) {
		pg_assert_true(strpos($none, $column) === false, $column . ' is not selected when the site lacks it');
	}

	$some = api_order_select(array('type', 'no_such_column'));

	pg_assert_true(strpos($some, 'orders.type,') !== false, 'a present column is selected');
	pg_assert_true(strpos($some, 'no_such_column') === false, 'only the known columns can be selected');
}

function test_api_order_schema_declares_the_state_nullable()
{
	$schema = api_order_schema();

	foreach (array('type' => 'string?', 'cancelled_at' => 'datetime?', 'cancellation_reason' => 'string?', 'refund_status' => 'string?', 'refunded_amount' => 'integer?') as $field => $word) {
		pg_assert_same($word, isset($schema[$field]) ? $schema[$field] : null, $field . ' is nullable');
	}
}

// currency names the unit of every amount: the order's charged currency,
// else the base currency (an order written before the column, or in base).
function test_api_order_present_the_currency()
{
	$base = defined('BASE_CURRENCY_CODE') ? pg_order_currency_code(BASE_CURRENCY_CODE) : '';
	$row = api_order_present_test_row();

	pg_assert_same($base, api_order_present($row)['currency'], 'no column: the base currency');

	$row['charged_currency'] = '';
	pg_assert_same($base, api_order_present($row)['currency'], 'an order in base');

	$row['charged_currency'] = 'eur';
	pg_assert_same('EUR', api_order_present($row)['currency'], 'the charged currency');

	pg_assert_contains('orders.charged_currency', api_order_select(array('charged_currency')), 'read when the site has it');
	pg_assert_false(strpos(api_order_select(array()), 'charged_currency') !== false, 'left out when it does not');
}

// payment.paid_with: a card order's brand or the method that paid it, as
// orders.card_type keeps it; nothing for another method.
function test_api_order_present_paid_with()
{
	$row = api_order_present_test_row();
	$row['payment_method'] = 'Credit/Debit Card';
	$row['card_type'] = 'iDEAL';
	pg_assert_same('iDEAL', api_order_present($row)['payment']['paid_with']);

	$row['card_type'] = 'Visa';
	pg_assert_same('Visa', api_order_present($row)['payment']['paid_with']);

	$row['payment_method'] = 'Offline Payment';
	pg_assert_same('', api_order_present($row)['payment']['paid_with'], 'not a card order');

	pg_assert_same('', api_order_present(api_order_present_test_row())['payment']['paid_with'], 'a row without the column');
	pg_assert_same('string', api_order_schema()['payment']['paid_with']);

	// The provider that took the payment, kept with the order.
	pg_assert_same('iyzico', api_order_present(array('payment_method' => 'Credit/Debit Card', 'payment_driver' => 'iyzico') + $row)['payment']['provider']);
	pg_assert_same('stripe', api_order_present(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_1') + $row)['payment']['provider'], 'an older order');
	pg_assert_same('', api_order_present(api_order_present_test_row())['payment']['provider']);
	pg_assert_same('string', api_order_schema()['payment']['provider']);
	pg_assert_true(strpos(api_order_select(array()), 'orders.card_type') !== false);
}

// payment.paid_at and payment.awaiting_payment: whether a placed order has
// been paid, as View Order's "Paid on" row and its "Awaiting bank transfer" /
// "Payment pending" state tell it (pg_order_awaiting_payment()). Without them
// a client asked for the paid orders cannot tell a bank transfer still to come
// from a card already charged.
function test_api_order_present_an_order_without_a_transaction_number()
{
	$row = api_order_present_test_row();

	pg_assert_same('TY-55', api_order_present($row)['payment']['transaction_id']);

	// A counter sale keeps none: null, as in every release before the mark.
	$row['transaction_id'] = null;
	pg_assert_same(null, api_order_present($row)['payment']['transaction_id']);

	$row['transaction_id'] = '';
	pg_assert_same('', api_order_present($row)['payment']['transaction_id']);

	// The mark of a payment without an answer is no transaction number.
	$row['transaction_id'] = 'unanswered-sage-1798700000';
	pg_assert_same('', api_order_present($row)['payment']['transaction_id']);
}

function test_api_order_present_the_payment_state()
{
	$row = api_order_present_test_row();
	$row['status'] = 'complete';
	$row['payment_method'] = 'Offline Payment';
	$row['paid_at'] = '0';

	$payment = api_order_present($row)['payment'];
	pg_assert_same(null, $payment['paid_at'], 'not paid yet: no time');
	pg_assert_same(true, $payment['awaiting_payment'], 'a bank transfer still to come');

	$row['paid_at'] = '1793023380';
	$payment = api_order_present($row)['payment'];
	pg_assert_same(gmdate('Y-m-d\TH:i:s\Z', 1793023380), $payment['paid_at'], 'the payment as an ISO moment');
	pg_assert_same(false, $payment['awaiting_payment'], 'the transfer arrived');

	// A card order written before paid_at was kept has 0 there and was paid.
	$row['payment_method'] = 'Credit/Debit Card';
	$row['transaction_id'] = 'ch_1';
	$row['paid_at'] = '0';
	pg_assert_same(false, api_order_present($row)['payment']['awaiting_payment'], 'an older card order is paid');

	$payment = api_order_present(api_order_present_test_row())['payment'];
	pg_assert_true(array_key_exists('paid_at', $payment) && array_key_exists('awaiting_payment', $payment), 'always in the answer');
	pg_assert_same(null, $payment['paid_at'], 'null on a site without the column');
	pg_assert_same(null, $payment['awaiting_payment'], 'unknown on a site without the column');

	pg_assert_contains('orders.paid_at,', api_order_select(array('paid_at')), 'read when the site has it');
	pg_assert_false(strpos(api_order_select(array()), 'paid_at') !== false, 'left out when it does not');
	pg_assert_same('datetime?', api_order_schema()['payment']['paid_at']);
	pg_assert_same('boolean?', api_order_schema()['payment']['awaiting_payment']);

	// A counter sale paid at the till whose money is not recorded yet.
	pg_assert_same(null, $payment['to_record'], 'null on a site without the columns');
	pg_assert_same(true, api_order_present(array('payment_to_record' => '1') + $row)['payment']['to_record']);
	pg_assert_same(false, api_order_present(array('payment_to_record' => '0') + $row)['payment']['to_record']);
	pg_assert_same('boolean?', api_order_schema()['payment']['to_record']);
}

// GET /orders/{id} lists the lines View Order lists: a line a shopper saved
// for later in a basket (status incomplete) is in no total, so it is no item
// of the answer either (pg_order_item_active_sql()). A placed order has none
// left (pg_order_drop_saved_lines()).
function test_api_order_full_leaves_saved_for_later_lines_out()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$source = pg_test_function_source('api_order_full');

	pg_assert_true(strpos($source, "pg_order_item_active_sql('order_items')") !== false, 'the lines are read without the saved-for-later ones');
}
