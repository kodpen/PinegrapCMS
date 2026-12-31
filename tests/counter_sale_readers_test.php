<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale outside the shop's till: MailChimp gets it as its buyer's
 * purchase and never as the cashier's, a walk-in sale not at all; a cart left
 * open on the till puts nobody in the audience "Left a cart"; the dashboard's
 * Orders card names the buyer. No database and no MailChimp.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_sync.php');

/** Runs mailchimp_sync_orders() on one order; what it posted and asked. */
function counter_sale_readers_test_sync(array $order, $contact, $account_id = 0)
{
	$order += array(
		'id' => '7', 'billing_first_name' => 'Ada', 'billing_last_name' => 'Buyer', 'billing_email_address' => '', 'billing_city' => '',
		'billing_state' => '', 'billing_zip_code' => '', 'billing_country' => '', 'total' => '1000', 'order_number' => '1', 'discount' => '0',
		'tax' => '0', 'shipping' => '0', 'order_date' => '1798000000', 'user_id' => '3', 'opt_in' => '1', 'special_offer_code' => '',
		'type' => 'local', 'contact_id' => '0', 'tracking_code' => '',
	);

	return pg_test_php_run('$order = ' . var_export($order, true) . '; $contact = ' . var_export($contact, true) . '; $account_id = ' . (int) $account_id . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('MAILCHIMP_SYNC_DAYS', '');
define('MAILCHIMP_SYNC_LIMIT', '');
define('MAILCHIMP_STORE_ID', 's');
define('MAILCHIMP_LIST_ID', 'l');
define('BASE_CURRENCY_CODE', 'USD');
define('ECOMMERCE_CREDIT_DEBIT_CARD', false);
$GLOBALS['seen'] = array('posts' => array(), 'totals' => '', 'marked' => 0);

function pg_privacy_is_person_token($token) { return false; }
function pg_privacy_shown_address($email, $as = '') { return (string) $email; }
function e($text) { return addslashes((string) $text); }
function pg_email_address_sql($column, $address) { return $column . " = '" . e($address) . "'"; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text) { }
function pg_format_number($number, $places) { return (string) $number; }
function pg_schema_has($table, $column = '') { return true; }
function pg_order_charged_ready() { return false; }
function pg_order_amount_currency($order, $base) { return $base; }
function pg_order_base_sql($sql) { return $sql; }
function pg_customer_value_order_amount_sql($table, $refunds) { return 'orders.total'; }
function pg_order_rights_user_id($order) { return $GLOBALS['account_id']; }
function pg_order_rights_orders_sql($user_id) { return '[orders of account ' . $user_id . ']'; }
function array_finder($rows, $key, $value) { foreach ($rows as $row) { if ($row[$key] == $value) { return $row; } } return null; }
function get_product_group_for_product($request) { return false; }
function mailchimp_request_all($path, $list) { return array('status' => 'success', 'items' => ($list === 'products') ? array(array('id' => 'p-5')) : array()); }

function mailchimp_request($request)
{
	$GLOBALS['seen']['posts'][] = $request['data'];

	return array('status' => 'success');
}

function db($sql)
{
	$GLOBALS['seen']['marked'] += (strpos($sql, 'mailchimp_sync_timestamp =') !== false) ? 1 : 0;

	return null;
}

function db_items($sql)
{
	return (strpos($sql, 'FROM order_items') !== false)
		? array(array('id' => '9', 'product_id' => '5', 'product_name' => 'Tea', 'short_description' => 'Tea', 'price' => '1000', 'quantity' => '1'))
		: array($GLOBALS['order']);
}

function db_item($sql)
{
	if (strpos($sql, 'FROM user') !== false) {
		return array('id' => '3', 'email_address' => 'staff@example.test');
	}

	if (strpos($sql, 'number_of_orders') !== false) {
		$GLOBALS['seen']['totals'] = preg_replace('/\s+/', ' ', $sql);

		return array('number_of_orders' => '1', 'total' => '1000');
	}

	return (strpos($sql, 'email_address =') !== false) ? array('id' => '4', 'opt_in' => '1') : $GLOBALS['contact'];
}

require $pg_dir . '/includes/fn/mailchimp_sync.php';
$source = (string) file_get_contents($pg_dir . '/mailchimp.php');
$from = strpos($source, 'function mailchimp_sync_orders()');
$body = substr($source, $from, strpos($source, '// Send any type of request to the MailChimp API.') - $from);
eval(str_replace("require_once(dirname(__FILE__) . '/get_product_group_for_product.php');", '', $body));
mailchimp_sync_orders();
echo json_encode($GLOBALS['seen']);
PHP
	);
}

function counter_sale_readers_test_contact()
{
	return array(
		'first_name' => 'Ada', 'last_name' => 'Buyer', 'email_address' => 'ada@example.test',
		'business_city' => '', 'business_state' => '', 'business_zip_code' => '', 'business_country' => '',
		'home_city' => 'Lyon', 'home_state' => '', 'home_zip_code' => '69001', 'home_country' => 'FR',
	);
}

function test_counter_sale_goes_to_mailchimp_as_the_buyers()
{
	$run = counter_sale_readers_test_sync(array('contact_id' => '4'), counter_sale_readers_test_contact(), 12);

	if ($run === null) {
		return;
	}

	if (!pg_assert_same(1, count($run['posts'] ?? array()), 'one order posted: ' . json_encode($run))) {
		return;
	}

	$customer = $run['posts'][0]['customer'];

	pg_assert_same('ada@example.test', $customer['email_address'], 'the buyer, not the cashier');
	pg_assert_same(md5('ada@example.test'), $customer['id']);
	pg_assert_same(false, $customer['opt_in_status'], 'nobody asked at the till, so nobody is subscribed');
	pg_assert_same('Lyon', $customer['address']['city']);
	pg_assert_same('FR', $customer['address']['country_code']);
	pg_assert_contains('[orders of account 12]', $run['totals'], 'the buyer\'s orders are counted');
	pg_assert_same(1, $run['marked']);
}

function test_counter_sale_without_an_account_counts_the_contacts_sales()
{
	$run = counter_sale_readers_test_sync(array('contact_id' => '4'), counter_sale_readers_test_contact(), 0);

	if ($run !== null) {
		pg_assert_contains("(orders.type = 'local') AND (orders.contact_id IN ( SELECT id FROM contacts WHERE email_address = 'ada@example.test')", $run['totals'] ?? '');
		pg_assert_contains("billing_email_address = 'ada@example.test'", $run['totals'] ?? '');
	}
}

function test_walk_in_sale_is_not_posted()
{
	foreach (array(array('0', null), array('4', array('email_address' => null) + counter_sale_readers_test_contact())) as $case) {
		$run = counter_sale_readers_test_sync(array('contact_id' => $case[0]), $case[1]);

		if ($run !== null) {
			pg_assert_same(array(), $run['posts'] ?? null, 'nothing is posted');
			pg_assert_same(1, $run['marked'] ?? 0, 'and it is not read again');
		}
	}
}

function test_site_order_of_a_cashier_leaves_the_till_out()
{
	$run = counter_sale_readers_test_sync(array('type' => 'online', 'billing_country' => 'FR'), null);

	if ($run !== null) {
		pg_assert_same('staff@example.test', $run['posts'][0]['customer']['email_address'] ?? '', 'a site order is its account\'s');
		pg_assert_same(true, $run['posts'][0]['customer']['opt_in_status'] ?? null);
		pg_assert_contains('[orders of account 3]', $run['totals'] ?? '', 'without the sales rung up at the counter');
	}
}

function test_counter_sale_place_is_one_address()
{
	$buyer = pg_mailchimp_counter_sale_buyer(array('billing_first_name' => ''), array('business_city' => 'Paris') + counter_sale_readers_test_contact());

	pg_assert_same(array('Paris', ''), array($buyer['billing_city'], $buyer['billing_country']), 'no city of one address with the country of the other');
	pg_assert_same('Ada', $buyer['billing_first_name']);
	pg_assert_same(array(), pg_mailchimp_country_unknown(''));
	pg_assert_same(array('country' => 'France'), pg_mailchimp_country_unknown('France'));
	pg_assert_same(array('country_code' => 'ZZ'), pg_mailchimp_country_unknown('ZZ'));
}

function test_left_cart_audience_leaves_the_till_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/audiences.php');
	$from = (int) strpos($source, "case 'left_cart':\n            require_once");
	$body = substr($source, $from, (int) strpos($source, "case 'returned':", $from) - $from);

	pg_assert_contains("pg_counter_sale_left_out_sql('orders')", $body);
}

function test_dashboard_names_the_buyer_of_a_counter_sale()
{
	if (!defined('PG_DASHBOARD_WIDGETS')) {
		define('PG_DASHBOARD_WIDGETS', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_8.php');

	$row = array('username' => 'cashier', 'first_name' => 'Ada', 'last_name' => 'Buyer', 'company' => '', 'type' => 'local');

	pg_assert_same('Ada Buyer', pg_dashboard_order_who($row));
	pg_assert_same(lang('Walk-in customer'), pg_dashboard_order_who(array('first_name' => null, 'last_name' => null) + $row));
	pg_assert_same('Tea Ltd', pg_dashboard_order_who(array('first_name' => '', 'last_name' => '', 'company' => 'Tea Ltd') + $row));
	pg_assert_same('cashier', pg_dashboard_order_who(array('type' => 'online') + $row), 'a site order is its account\'s');
	pg_assert_same('[' . lang('Visitor') . ']', pg_dashboard_order_who(array('type' => 'online')));
}
