<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Run by tests/order_total_refusal_test.php in a process of its own: every
 * place that asks pg_order_amount_max(), with the columns of the type named
 * by the first argument. Prints JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

define('PG_FUNCTIONS_DIR', realpath(__DIR__ . '/../../pinegrap'));
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');

function pg_schema_column_type($table, $column)
{
	return $GLOBALS['argv'][1];
}

function pg_schema_has($table, $column = null)
{
	return true;
}

function db_item($query)
{
	return array();
}

function lang($text)
{
	return is_array($text) ? $text['string'] : $text;
}

require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';

foreach (array('order_currency', 'tax_inside', 'donation_amount', 'form_payments', 'subscriptions', 'subscription_own_currency', 'subscription_renewal', 'subscription_change', 'base_move', 'base_move_balances', 'base_move_catalogue', 'base_move_sums', 'customer_values', 'customer_rhythm', 'customer_rhythm_pass') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

$most = pg_order_amount_max();
$settings = array('product_id' => 5, 'amount_source' => 'field', 'amount_field' => 'fee');
$fee = array();

foreach (array($most - 1, $most, $most + 1) as $amount) {
	$answer = pg_form_fee($settings, array('fee' => number_format($amount / 100, 2, '.', '')));
	$fee[] = ($answer['ok'] && ($answer['amount'] === $amount)) ? true : $answer['error'];
}

$item = array('price' => 3000000000, 'quantity' => 1, 'tax_total' => 0, 'today' => array('price' => '3000000000', 'rate' => 0.0, 'step' => 1));
$quote = pg_subscription_change_quote_of(array('amount' => 1, 'currency' => 'USD', 'quantity' => 1), $item);

$state = pg_customer_rhythm_pass_state_new(1700000000);
$state['links'] = array();
$order = array('id' => 42, 'order_date' => 1690000000, 'total' => 987654321098, 'refunded_amount' => 0, 'status' => 'complete', 'cancelled_at' => 0,
	'type' => 'online', 'contact_id' => 7, 'billing_email_address' => '', 'currency_code' => 'USD', 'order_number' => 1);
pg_customer_rhythm_pass_add_rows($state, array($order), array(), 'USD');
$packed = (string) reset($state['c']);
$walked = pg_customer_rhythm_pass_orders($packed);

echo json_encode(array(
	'max' => $most,
	'fee' => $fee,
	'donation' => array(
		pg_donation_amount_refusal('10000000', 1000000000),
		pg_donation_amount_refusal('30000000', 3000000000),
		pg_donation_amount_refusal((string) ($most / 100), $most),
	),
	'subscription' => $quote['amount'] ?? null,
	'line_too_large' => pg_base_move_catalogue_too_large('order_items', array(2000000000), '40'),
	'visit' => pg_base_move_sums_total('visitors', 2000000000, 2000000000, array('rate' => '40', 'new' => 'TRY')),
	'balances' => array(pg_base_move_balances_max('gift_cards'), pg_base_move_balances_max('commissions')),
	'rhythm' => array($walked[0]['total'] ?? null, $walked[0]['id'] ?? null),
	'contacts' => pg_customer_rhythm_pass_joined_contacts($packed),
));
