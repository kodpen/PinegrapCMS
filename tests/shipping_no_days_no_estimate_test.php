<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the estimated ship and delivery dates of a new order
 * (pg_order_complete_ship_dates()): a shipping method with neither handling
 * nor transit time gives none, a requested arrival date stays, and the
 * checkout's own reading of a method's delivery day is not touched.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');

/**
 * Runs the function's own source where the database and get_ship_date() are
 * stand-ins, and answers the two dates it stores for one recipient. The ship
 * date stand-in is 2026-12-07 (a Monday) plus the days to prepare.
 *
 * @param array $row         columns of the recipient and its method
 * @param int   $preparation the longest preparation time of its products
 * @return array ship date, delivery date ('' for none)
 */
function shipping_no_days_dates(array $row, $preparation = 0)
{
	static $loaded = false;

	if (!$loaded) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');
		$start = strpos($source, 'function pg_order_complete_ship_dates(');
		$end = strpos($source, "\n}\n", (int) $start);
		pg_assert_true(($start !== false) && ($end !== false), 'the function is found');

		// The page libraries it loads have dependencies of their own.
		$body = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', substr($source, $start, $end - $start + 3));

		eval('namespace PgNoDaysNoEstimate;
			const ECOMMERCE_SHIPPING = true;
			const ECOMMERCE_END_OF_DAY_TIME = "17:00";
			class Stub { public static $row = array(); public static $preparation = 0; public static $stored = null; }
			function e($value) { return addslashes((string) $value); }
			function escape($value) { return addslashes((string) $value); }
			function db_items($sql) { return (strpos($sql, "FROM ship_tos") !== false) ? array(Stub::$row) : array(); }
			function db_item($sql) { return null; }
			function pg_schema_has($table, $column) { return true; }
			function db_value($sql) { return 0; }
			function db($sql) { return (strpos($sql, "MAX(products.preparation_time)") !== false) ? Stub::$preparation : null; }
			function db_q($sql, $values = array()) { if (strpos($sql, "UPDATE ship_tos SET ship_date") !== false) { Stub::$stored = $values; } return true; }
			function get_ship_date($request) { return array("status" => "success", "ship_date" => date("Y-m-d", strtotime("2026-12-07 +" . ((int) $request["preparation_time"] + (int) Stub::$row["handle_days"]) . " day"))); }
			' . $body);
		$loaded = true;
	}

	\PgNoDaysNoEstimate\Stub::$row = $row + array(
		'id' => '5', 'ship_to_name' => 'myself', 'zip_code' => '10115', 'country' => 'DE', 'arrival_date' => '0000-00-00',
		'shipping_method_id' => '7', 'handle_days' => '0', 'base_transit_days' => '0', 'adjust_transit' => '0',
		'end_of_day' => '00:00:00', 'stock_location_id' => '0', 'transit_on_sunday' => '0', 'transit_on_saturday' => '0',
		'ship_mon' => '1', 'ship_tue' => '1', 'ship_wed' => '1', 'ship_thu' => '1', 'ship_fri' => '1', 'ship_sat' => '0', 'ship_sun' => '0',
		'country_id' => '80', 'transit_adjustment_days' => '0');
	\PgNoDaysNoEstimate\Stub::$preparation = $preparation;
	\PgNoDaysNoEstimate\Stub::$stored = null;

	\PgNoDaysNoEstimate\pg_order_complete_ship_dates(1, (int) strtotime('2026-12-07 10:00:00'), '', 0, array());

	// A date not written, written empty and written as the zero date are one.
	return array_map(function ($date) {
		return ($date === '0000-00-00') ? '' : (string) $date;
	}, array_slice((array) (\PgNoDaysNoEstimate\Stub::$stored ?? array('', '')), 0, 2));
}

function test_shipping_no_days_method_without_days_stores_no_estimate()
{
	pg_assert_same(array('', ''), shipping_no_days_dates(array()), 'nothing typed');
	pg_assert_same(array('', ''), shipping_no_days_dates(array('transit_adjustment_days' => '9')), 'the country\'s days are not asked for');
	pg_assert_same(array('', ''), shipping_no_days_dates(array('adjust_transit' => '1')), 'asked for, and the country has none');
}

function test_shipping_no_days_the_rule_itself()
{
	$method = array('handle_days' => '0', 'end_of_day' => '00:00:00', 'stock_location_id' => '0');

	pg_assert_true(pg_order_method_knows_no_time($method, 0), '0 and 0');
	pg_assert_true(pg_order_method_knows_no_time(array(), 0), 'a method that is gone');
	pg_assert_false(pg_order_method_knows_no_time(array('end_of_day' => '14:00:00') + $method, 0), '0 and 0 with an End of Day Time');
	pg_assert_false(pg_order_method_knows_no_time(array('stock_location_id' => '3') + $method, 0), 'a pickup');
	pg_assert_false(pg_order_method_knows_no_time(array('handle_days' => '1') + $method, 0), 'handling alone');
	pg_assert_false(pg_order_method_knows_no_time($method, 1), 'transit or country days alone');
}

function test_shipping_no_days_same_day_keeps_both_dates()
{
	pg_assert_same(array('2026-12-07', '2026-12-07'), shipping_no_days_dates(array('end_of_day' => '14:00:00')), 'an End of Day Time');
	pg_assert_same(array('2026-12-07', '2026-12-07'), shipping_no_days_dates(array('stock_location_id' => '3')), 'a pickup');
}

function test_shipping_no_days_untouched_method_holds_no_end_of_day()
{
	// A time there must be one the shop typed: it stands for "same day".
	$root = dirname(__DIR__) . '/pinegrap/';
	pg_assert_contains("`end_of_day` time NOT NULL DEFAULT '00:00:00'", (string) file_get_contents($root . 'includes/install/baseline.sql'), 'the column');

	foreach (array('default', 'tr') as $region) {
		pg_assert_false(strpos((string) file_get_contents($root . 'includes/install/regions/' . $region . '.php'), 'end_of_day'), 'the sample methods of ' . $region);
	}

	pg_assert_contains("'end_of_day' => '',", (string) file_get_contents($root . 'includes/forms/shipping_method_form.php'), 'a new method on the form');
}

function test_shipping_no_days_preparation_time_gives_the_ship_date_alone()
{
	pg_assert_same(array('2026-12-10', ''), shipping_no_days_dates(array(), 3), 'three days to prepare, no word on the way');
}

function test_shipping_no_days_one_known_time_keeps_both_dates()
{
	pg_assert_same(array('2026-12-08', '2026-12-08'), shipping_no_days_dates(array('handle_days' => '1')), 'handling alone');
	pg_assert_same(array('2026-12-07', '2026-12-09'), shipping_no_days_dates(array('base_transit_days' => '2')), 'transit alone');
	pg_assert_same(array('2026-12-07', '2026-12-10'), shipping_no_days_dates(array('adjust_transit' => '1', 'transit_adjustment_days' => '3')), 'the country\'s days alone');
}

function test_shipping_no_days_requested_arrival_date_stays()
{
	pg_assert_same(array('2026-12-18', '2026-12-18'), shipping_no_days_dates(array('arrival_date' => '2026-12-18')), 'no days: a Friday');
	pg_assert_same(array('2026-12-16', '2026-12-18'), shipping_no_days_dates(array('arrival_date' => '2026-12-18', 'base_transit_days' => '2')), 'two days back');
}

function test_shipping_no_days_checkout_still_reads_a_delivery_day()
{
	// An empty answer there refuses the method for every requested date, and
	// a day the carrier gave is shown whatever the shop typed.
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping.php');
	$start = (int) strpos($source, 'function get_delivery_date(');
	$body = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
	$carrier = strpos($body, "'from_carrier' => true");
	$counted = strpos($body, 'calculate_delivery_date(array(');

	pg_assert_true(($carrier !== false) && ($counted !== false) && ($carrier < $counted), 'the carrier\'s day comes first, a counted one after it');
	pg_assert_contains("'transit_days' => \$transit_days", $body, 'counted with 0 days too');
}
