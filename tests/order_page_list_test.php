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
	pg_assert_same("AND (orders.status != 'incomplete')", pg_order_page_list_status_sql('placed', true, true, false), 'what the dashboard counts: every order but the carts');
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
	pg_assert_same(' AND ' . pg_order_list_quick_sql('sent', '', false, pg_shipment_rows_ready()), $shipped['where'], 'every address sent, as the quick filters read it');
	pg_assert_same(' AND ' . pg_order_list_quick_sql('unshipped', '', false, pg_shipment_rows_ready()), $unshipped['where'], 'the shipping half of To ship');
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

	// The files with an order in euro: order_export_test.php.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');
	pg_assert_contains('pg_order_page_list_export_currency_on(array(), BASE_CURRENCY_CODE, ECOMMERCE_MULTICURRENCY === true)', $source, 'the exports ask for the column');
	pg_assert_same(false, strpos($source, "\$order['currency_code']"), 'the shown currency is not exported');
}

// -- the paged list ----------------------------------------------------------

function test_order_page_list_screen_reads_a_batch()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_contains('pg_order_page_list_source(', $source, 'the screen asks the list\'s source');
	pg_assert_contains('pg_order_list_first_page(', $source, 'and prints one batch');
	pg_assert_contains('pg_list_table_html(', $source, 'by the driver');
	pg_assert_same(false, strpos($source, 'FROM shipping_tracking_numbers'), 'no query of tracking numbers on the screen');
	pg_assert_contains('GROUP BY order_id', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php'), 'one tracking query for the rows read');
}

function test_order_page_list_is_a_server_list()
{
	pg_assert_same('pg_order_list_paged_source', pg_list_table_definitions()['view_orders']['source'] ?? '', 'the driver reads it by its name');
	pg_assert_same(false, in_array('view_orders', pg_list_table_printed_lists(), true), 'and no longer counts it among the printed ones');
}

// Every batch, export and whole-range choice passes the source, so the right
// is asked there and not on the screen alone.
function test_order_page_list_gate()
{
	pg_assert_same(true, pg_order_page_list_allowed(array('role' => '2')), 'a manager');
	pg_assert_same(true, pg_order_page_list_allowed(array('role' => '3', 'manage_ecommerce' => '1')), 'a user with the commerce right');
	pg_assert_same(false, pg_order_page_list_allowed(array('role' => '3', 'manage_ecommerce' => '0')), 'a user without it');
	pg_assert_same(false, pg_order_page_list_allowed(null), 'nobody signed in');
	pg_assert_same(null, pg_order_page_list_source(array('role' => '3'), array()), 'no source without the right');
	pg_assert_same(array(), pg_order_page_list_selected_ids(array('role' => '3'), '{"ids":[1,2]}'), 'and no order for a bulk action');
}

function test_order_page_list_state_keeps_known_names()
{
	$closed = pg_order_page_list_state(array('status' => 'any', 'start_year' => 2020, 'quick' => array('x'), 'billing_city' => 'Ankara', 'other' => '1'));
	pg_assert_same(array('start_year' => '2020', 'status' => 'any'), $closed, 'the panel closed: its boxes do not narrow the list');

	$open = pg_order_page_list_state(array('advanced_filters' => 'true', 'billing_city' => 'Ankara', 'payment_method' => '', 'other' => '1'));
	pg_assert_same('Ankara', $open['billing_city'] ?? '', 'the panel open');
	pg_assert_same('', $open['payment_method'] ?? null, 'an empty choice is kept: it means the orders without a method');
	pg_assert_same(false, isset($open['other']), 'an unknown name never travels');
	pg_assert_same(array(), pg_order_page_list_state('x'), 'no state');
}

// A range that ends in an error is not what the next plain visit opens.
function test_order_page_list_failed_opening_is_forgotten()
{
	$filters = array('start_year' => '2010');
	$ended = array('ecommerce' => array('view_orders' => $filters, 'view_carts' => 1));

	pg_assert_same($ended, pg_order_page_list_drop_failed($ended), 'an opening that ended keeps its filters');
	pg_assert_same(array('ecommerce' => array('view_carts' => 1)), pg_order_page_list_drop_failed($ended + array('view_orders_opening' => true)), 'one that did not loses them, and nothing else');
	pg_assert_same(array(), pg_order_page_list_drop_failed(null), 'no session');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');
	$set = strpos($source, "['view_orders_opening'] = ");
	$unset = strpos($source, "unset(\$_SESSION['software']['view_orders_opening'])");
	pg_assert_true(($set !== false) && ($unset !== false) && ($set < strpos($source, 'pg_order_list_figures_read(')) && ($unset > strpos($source, 'pg_list_table_html(')), 'the mark stands while the list is read');
}

function test_order_page_list_amount_search()
{
	$turkish = array('thousands' => '.', 'decimal' => ',');
	pg_assert_same('1,234.50', pg_order_page_list_amount_term('$1.234,50', $turkish, '$'), 'as the panel writes it');
	pg_assert_same('234', pg_order_page_list_amount_term(' 234 ', $turkish, '$'), 'a part of it');
	pg_assert_same('1,234.50', pg_order_page_list_amount_term('1,234.50', array('thousands' => ',', 'decimal' => '.'), ''), 'the English way');
	pg_assert_same('', pg_order_page_list_amount_term('Ankara', $turkish, '$'), 'a word is no amount');
	pg_assert_same('', pg_order_page_list_amount_term("1' OR 1=1", $turkish, '$'), 'nor is anything else');
}

// A page of orders is read by the value the last row ended on, so the status
// is ordered as the word it is compared as, and an open cart by what it shows.
function test_order_page_list_sorts()
{
	pg_test_order_page_list_advanced(array());

	if (!defined('MEMBER_ID_LABEL')) {
		define('MEMBER_ID_LABEL', 'Member ID');
	}

	$columns = pg_order_page_list_columns(false, array());
	pg_assert_same('CAST(orders.status AS CHAR)', $columns['status']['sort'] ?? '', 'the status as text');
	pg_assert_contains("orders.status = 'incomplete'", $columns['total']['sort'] ?? '', 'a cart by the total it shows');
	pg_assert_contains('contacts.first_name', $columns['customer']['sort'] ?? '', 'the customer by the name shown');

	foreach (array_keys(pg_order_page_list_sort_columns()) as $code) {
		pg_assert_true(($columns[$code]['sort'] ?? '') !== '', $code . ' sorts');
	}

	pg_assert_same(array('sort' => 'order_date', 'order' => 'desc'), pg_order_page_list_sort_default(), 'the newest first');
}

// The names the summary's most sold products are drawn with: the screen's own
// expression, run over names that hold a "<".
function test_order_page_list_summary_names_products_whole()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_true(preg_match('/\$top_products\[\] = array\(\'label\' => (.+), \'value\' => /', $screen, $match) === 1, 'the line of the summary');

	$label = eval('return function ($top_row) { return ' . $match[1] . '; };');

	pg_assert_same('Cable <5 m, red', $label(array('name' => 'Cable <5 m, red')), 'a measure stays');
	pg_assert_same('Mocha Chair', $label(array('name' => '<p>Mocha <b>Chair</b></p>')), 'the markup of a text editor goes');
	pg_assert_same('', $label(array('name' => null)), 'no name');
}
