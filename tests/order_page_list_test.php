<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filters of the Orders list as SQL
 * (includes/fn/order_page_list.php), which the screen's figures, list and
 * exports share.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

// The advanced filters as a site with no database open reads them:
// escape() falls back to addslashes().
function pg_test_order_page_list_advanced(array $state, $date_type = '')
{
	if (!class_exists('db', false)) {
		eval('class db { public static $con; }');
	}

	foreach (array('AFFILIATE_PROGRAM' => true, 'ECOMMERCE_MULTICURRENCY' => false) as $setting => $value) {
		if (!defined($setting)) {
			define($setting, $value);
		}
	}

	return pg_order_page_list_advanced($state, $date_type);
}

function test_order_page_list_status_filter()
{
	$default = "AND ((orders.status = 'complete') OR (orders.status = 'exported'))";

	pg_assert_same('', pg_order_page_list_status_sql('any', true, true, false), 'every status');
	pg_assert_same("AND (orders.status = 'incomplete')", pg_order_page_list_status_sql('incomplete', true, true, false), 'the carts');
	pg_assert_same("AND (orders.status = 'cancelled')", pg_order_page_list_status_sql('canceled', true, true, false), 'an address kept with the old spelling');
	pg_assert_same($default, pg_order_page_list_status_sql('', true, true, false), 'no choice: the placed orders');
	pg_assert_same($default, pg_order_page_list_status_sql("x' OR 1=1 --", true, true, false), 'an unknown value never reaches the query');
	pg_assert_contains('orders.refund_status IN', pg_order_page_list_status_sql('refund_pending', true, true, false), 'the refunds owed');
	pg_assert_same($default, pg_order_page_list_status_sql('refund_pending', false, true, false), 'without the refund column');
	pg_assert_contains('orders.paid_at = 0', pg_order_page_list_status_sql('awaiting_transfer', true, true, false), 'the transfers waited for');
	pg_assert_same($default, pg_order_page_list_status_sql('awaiting_transfer', true, false, false), 'without the paid column');
}

function test_order_page_list_type_filter()
{
	pg_assert_same('', pg_order_page_list_type_sql(''), 'every type');
	pg_assert_contains("IN ('online', 'marketplace')", pg_order_page_list_type_sql('online'), 'a marketplace order is an online one');
	pg_assert_same("AND (orders.type = 'local')", pg_order_page_list_type_sql('local'), 'the counter sales');
	pg_assert_same('', pg_order_page_list_type_sql("x' OR 1=1 --"), 'an unknown value never reaches the query');
}

function test_order_page_list_advanced_empty_adds_nothing()
{
	$read = pg_test_order_page_list_advanced(array('payment_method' => 'any', 'address_type' => 'any', 'shipping_status' => 'any'), '');

	pg_assert_same('', $read['where'], 'no condition');
	pg_assert_same('', implode('', $read['joins']), 'no join');
}

function test_order_page_list_advanced_joins_only_what_a_filter_reads()
{
	$order = pg_test_order_page_list_advanced(array('billing_city' => '50%_a'), '');
	pg_assert_contains('orders.billing_city LIKE', $order['where'], 'a column of the order');
	pg_assert_contains(escape(pg_list_like_pattern('50%_a')), $order['where'], 'the wildcards typed are plain characters');
	pg_assert_same('', implode('', $order['joins']), 'no join for it');

	$ship = pg_test_order_page_list_advanced(array('shipping_city' => 'Ankara'), '');
	pg_assert_contains('ship_tos.city LIKE', $ship['where'], 'a column of the recipient');
	pg_assert_contains('LEFT JOIN ship_tos', $ship['joins']['ship_tos'], 'joined for it');
	pg_assert_same('', $ship['joins']['order_items'], 'and nothing else');

	$product = pg_test_order_page_list_advanced(array('product_name' => 'mug'), '');
	pg_assert_contains('LEFT JOIN order_items', $product['joins']['order_items'], 'the product filter reads the lines');

	$date = pg_test_order_page_list_advanced(array(), 'ship_date');
	pg_assert_contains('LEFT JOIN ship_tos', $date['joins']['ship_tos'], 'the ship date is on the recipient');
}

function test_order_page_list_advanced_choices()
{
	$out = pg_test_order_page_list_advanced(array('opt_in_status' => 'opt_out', 'tax_status' => 'tax_exempt'), '');
	pg_assert_contains("(orders.opt_in = '0')", $out['where'], 'opted out');
	pg_assert_contains("(orders.tax_exempt = '1')", $out['where'], 'tax exempt');

	$hostile = pg_test_order_page_list_advanced(array('payment_method' => "x' OR 1=1 --", 'address_type' => "x' OR 1=1 --", 'shipping_status' => "x' OR 1=1 --"), '');
	pg_assert_same('', $hostile['where'], 'a value the lists do not offer is no filter');

	$none = pg_test_order_page_list_advanced(array('payment_method' => ''), '');
	pg_assert_contains("(orders.payment_method = '')", $none['where'], 'the orders without a method');

	$shipped = pg_test_order_page_list_advanced(array('shipping_status' => 'shipped'), '');
	$unshipped = pg_test_order_page_list_advanced(array('shipping_status' => 'unshipped'), '');
	pg_assert_same(' = 0)', substr($shipped['where'], -5), 'no line left to ship');
	pg_assert_same(' > 0)', substr($unshipped['where'], -5), 'a line left to ship');
}

function test_order_page_list_screen_reads_the_shared_filters()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_same(1, substr_count($source, '= pg_order_page_list_filter('), 'one reading for the figures, the list and the exports');
	pg_assert_same(0, preg_match('/LIKE \'/', $source), 'no filter written on the screen itself');
}

// The exports name the currency the amounts are in, never the one the visitor
// was shown (orders.currency_code).
function test_order_page_list_export_currency()
{
	$base = array('currency_code' => 'EUR', 'charged_currency' => '');
	$market = array('currency_code' => '', 'charged_currency' => 'EUR');

	pg_assert_same('"USD",', pg_order_page_list_export_currency_cell($base, 'USD', true), 'a dollar order of a visitor who looked in euro');
	pg_assert_same('"EUR",', pg_order_page_list_export_currency_cell($market, 'USD', true), 'a market\'s order in euro');
	pg_assert_same('', pg_order_page_list_export_currency_cell($market, 'USD', false), 'nothing without the column');

	pg_assert_same(true, pg_order_page_list_export_currency_on(array($base), 'USD', true), 'several currencies on: always a column');
	pg_assert_same(true, pg_order_page_list_export_currency_on(array($base, $market), 'USD', false), 'off, with an order in another currency');
	pg_assert_same(false, pg_order_page_list_export_currency_on(array($base), 'USD', false), 'off and all in the base currency: the file stays as it is');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');
	pg_assert_same(2, substr_count($source, '= pg_order_page_list_export_currency_on($orders, BASE_CURRENCY_CODE, ECOMMERCE_MULTICURRENCY === true)'), 'both exports ask for the column');
	pg_assert_same(2, substr_count($source, '= pg_order_page_list_export_currency_cell($order, BASE_CURRENCY_CODE, $currency_column)'), 'both write the amounts\' currency');
	pg_assert_same(false, strpos($source, "\$order['currency_code']"), 'the shown currency is not exported');
	pg_assert_same(1, preg_match('/orders\.affiliate_code,\s*" \. \(pg_order_charged_ready\(\) \? "orders\.charged_currency,"/', $source), 'the single file reads it');
}
