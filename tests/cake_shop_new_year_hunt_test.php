<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for orders made for a chosen day: the day and the pickup place the
 * checkout offers are the ones it accepts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs check_shipping_method()'s own source in a namespace where the
 * database and the date lookups are stand-ins.
 *
 * @param string $cutoff        what pg_arrival_date_cutoff() answers
 * @param string $delivery_date what get_delivery_date() answers
 * @param bool   $closed        whether the pickup place is closed that day
 * @return string the answer's status
 */
function cake_shop_method_status($day, $cutoff, $delivery_date, $closed = false)
{
	static $loaded = false;

	if (!$loaded) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping.php');
		$start = strpos($source, 'function check_shipping_method(');
		$end = strpos($source, "\n}\n", (int) $start);
		pg_assert_true(($start !== false) && ($end !== false), 'the function is found');

		eval('namespace PgCakeShop;
			class Stub { public static $cutoff = ""; public static $delivery = ""; public static $closed = false; }
			function db_item($sql) { return array("id" => "7"); }
			function db_values($sql) { return array("1"); }
			function get_address_type($address) { return "street address"; }
			function get_protected_shipping_method_filter() { return ""; }
			function get_valid_zones($ship_to_id, $country, $state) { return array("1"); }
			function pg_stock_pickup_methods_filter($ids, $order_id, $ship_to_id) { return $ids; }
			function pg_stock_pickup_closed_on($method_id, $day) { return Stub::$closed; }
			function pg_arrival_date_cutoff($day, $method_id) { return Stub::$cutoff; }
			function get_delivery_date($request) { return array("delivery_date" => Stub::$delivery); }
			function e($value) { return $value; }
			function lang($text) { return $text; }
			' . substr($source, $start, $end - $start + 3));
		$loaded = true;
	}

	\PgCakeShop\Stub::$cutoff = $cutoff;
	\PgCakeShop\Stub::$delivery = $delivery_date;
	\PgCakeShop\Stub::$closed = $closed;

	$answer = \PgCakeShop\check_shipping_method(array('shipping_method_id' => 7, 'ship_to_id' => 3, 'address_1' => '1 Main St', 'state' => 'TX', 'zip_code' => '78701', 'country' => 'US', 'arrival_date' => $day));

	return $answer['status'];
}

function test_cake_shop_a_cutoff_still_ahead_is_accepted_at_checkout()
{
	$day = date('Y-m-d', strtotime('+1 day'));
	$ready = date('Y-m-d', strtotime('+3 days'));

	pg_assert_same('success', cake_shop_method_status($day, date('Y-m-d H:i:s', time() + 3600), $ready), 'offered until its last hour, whatever the preparation days');
	pg_assert_same('error', cake_shop_method_status($day, date('Y-m-d H:i:s', time() - 3600), $day), 'the last hour has passed');
	pg_assert_same('error', cake_shop_method_status($day, '', $ready), 'no last hour: the preparation days decide');
	pg_assert_same('success', cake_shop_method_status($ready, '', $ready), 'ready on the day');
}

function test_cake_shop_a_closed_pickup_place_is_not_accepted_for_that_day()
{
	$day = date('Y-m-d', strtotime('+3 days'));

	pg_assert_same('error', cake_shop_method_status($day, '', $day, true), 'the place is closed on the chosen day');
	pg_assert_same('success', cake_shop_method_status($day, '', $day, false), 'the place is open');
	pg_assert_same('success', cake_shop_method_status($day, date('Y-m-d H:i:s', time() + 3600), $day, true), 'a last hour set for that very day and place opens it');

	// Every list and check of the day asks the same question.
	$root = dirname(__DIR__) . '/pinegrap/';
	foreach (array('shipping.php' => 2, 'get_shipping_method.php' => 2, 'shipping_address_and_arrival.php' => 1, 'includes/fn/forms.php' => 1) as $file => $count) {
		pg_assert_same($count, substr_count((string) file_get_contents($root . $file), 'pg_stock_pickup_closed_on('), $file);
	}
}

function test_cake_shop_the_day_asked_for_outlives_its_arrival_date()
{
	pg_assert_same(array('day' => '2026-12-24', 'name' => ''), pg_order_arrival_shown('2026-12-24', null, 0), 'deleted: the day kept on the order');
	pg_assert_same(array('day' => '', 'name' => 'New Year'), pg_order_arrival_shown('2026-12-31', 'New Year', '0'), 'a fixed one is told by its name');
	pg_assert_same(array('day' => '2026-12-30', 'name' => ''), pg_order_arrival_shown('2026-12-30', 'Pick a day', '1'), 'the typed day');
	pg_assert_same(array('day' => '', 'name' => ''), pg_order_arrival_shown('0000-00-00', null, 0), 'nothing was asked for');

	$answer = pg_order_arrival_recipients(array(
		array('id' => '0'),
		array('id' => '5', 'arrival_date' => '2026-12-24', 'arrival_date_name' => null, 'arrival_date_custom' => null),
	));
	pg_assert_true($answer['any'], 'the layouts print the arrival');
	pg_assert_true($answer['recipients'][1]['arrival_date_custom'], 'as the day itself');
	pg_assert_same('', $answer['recipients'][0]['arrival_date_name'], 'a line without a recipient asks for none');
	pg_assert_true(!pg_order_arrival_recipients(array(array('id' => '6', 'arrival_date' => '0000-00-00')))['any'], 'no arrival, no line');

	foreach (array('get_order_receipt.php', 'get_view_order_screen_content.php') as $file) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
		pg_assert_true(strpos($source, 'pg_order_arrival_recipients(') !== false, $file . ' does not ask whether a date is offered today');
		pg_assert_true(strpos($source, 'FROM arrival_dates') === false, $file . ' reads the arrival through the shared helper');
	}
}

function test_cake_shop_the_shipping_report_counts_a_deleted_products_lines()
{
	$kept = pg_shipping_report_line_product(array('product_id' => '901', 'product_name' => 'CAKE-S', 'live_product_id' => '901', 'name' => 'CAKE-S-NEW', 'short_description' => 'Small cake'));
	pg_assert_same(array('key' => '901', 'id' => 901, 'name' => 'CAKE-S-NEW', 'short_description' => 'Small cake'), $kept, 'a product of the shop, as it is named now');

	$gone = pg_shipping_report_line_product(array('product_id' => '902', 'product_name' => 'CAKE-L', 'live_product_id' => null, 'name' => null, 'short_description' => null));
	pg_assert_same(array('key' => '902:CAKE-L', 'id' => 0, 'name' => 'CAKE-L', 'short_description' => ''), $gone, 'a deleted one by the name the order kept, without a link');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_shipping_report.php');
	pg_assert_true(strpos($source . (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php'), 'products.id IS NOT NULL') === false, 'its lines are still to be made and sent');
	pg_assert_true(strpos($source, 'pg_shipping_report_count($order_items,') !== false, 'the report counts its lines through the shared function');

	list($products) = pg_shipping_report_count(array(array('quantity' => '2', 'shipped_quantity' => '0', 'product_id' => '902', 'product_name' => 'CAKE-L', 'live_product_id' => null, 'name' => null, 'short_description' => null, 'ship_date' => '2026-12-31')), array('2026-12-31'), 'unshipped');
	pg_assert_same(2, $products['902:CAKE-L']['total'], 'which names each line that way');
}

function test_cake_shop_the_buyers_order_view_names_the_pickup_place()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_view_order_screen_content.php');

	pg_assert_true(strpos($source, "pg_stock_pickup_describe(\$shipping_method_id, \$row['shipping_method_description'] ?? '', true, false)") !== false, 'the system layout, as the receipt does');
	pg_assert_true(strpos($source, "pg_stock_pickup_describe(\$ship_to['shipping_method_id'], \$ship_to['shipping_method_description'], false, false)") !== false, 'the custom layout, which escapes it');
}
