<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for validate_order_item_for_arrival_date(): a product added to a
 * recipient whose shipping step is done keeps the requested arrival date
 * only while the shipping cut-off of an offered arrival date is ahead, or,
 * with no such cut-off, when the shipping method delivers by that day.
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
 * Runs the function's own source in a namespace where the database, the
 * shared cut-off lookup and the delivery date are stand-ins.
 *
 * @param string $arrival_date  the recipient's requested day
 * @param string $cutoff        what pg_arrival_date_cutoff() answers
 * @param string $delivery_date what get_delivery_date() answers
 * @param int    $day_rows      cut-offs on that day, offered or not
 * @return array answer, the cut-off lookups, the delivery date lookups
 */
function added_product_arrival_answer($arrival_date, $cutoff, $delivery_date, $day_rows = 0)
{
	static $loaded = false;

	if (!$loaded) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/forms.php');
		$start = strpos($source, 'function validate_order_item_for_arrival_date(');
		$end = strpos($source, "\n}\n", (int) $start);
		pg_assert_true(($start !== false) && ($end !== false), 'the function is found');

		// shipping.php is a page library with its own dependencies.
		$body = str_replace("require_once(PG_FUNCTIONS_DIR . '/shipping.php');", '', substr($source, $start, $end - $start + 3));

		eval('namespace PgAddedProductArrival;
			class Stub { public static $row = array(); public static $day_rows = 0; public static $cutoff = ""; public static $delivery = ""; public static $asked = array(); public static $delivered = 0; }
			function db_q($sql, $values = array()) { return (strpos($sql, "FROM order_items") !== false) ? "item" : "cutoffs"; }
			function mysqli_fetch_assoc($result) { return Stub::$row; }
			function mysqli_num_rows($result) { return Stub::$day_rows; }
			function pg_arrival_date_cutoff($day, $method) { Stub::$asked[] = array($day, $method); return Stub::$cutoff; }
			function get_delivery_date($request) { Stub::$delivered++; return array("delivery_date" => Stub::$delivery); }
			' . $body);
		$loaded = true;
	}

	\PgAddedProductArrival\Stub::$row = array('ship_to_id' => '3', 'arrival_date' => $arrival_date, 'zip_code' => '34000', 'country' => 'TR', 'shipping_method_id' => '7');
	\PgAddedProductArrival\Stub::$day_rows = $day_rows;
	\PgAddedProductArrival\Stub::$cutoff = $cutoff;
	\PgAddedProductArrival\Stub::$delivery = $delivery_date;
	\PgAddedProductArrival\Stub::$asked = array();
	\PgAddedProductArrival\Stub::$delivered = 0;

	$answer = \PgAddedProductArrival\validate_order_item_for_arrival_date(11);

	return array($answer, \PgAddedProductArrival\Stub::$asked, \PgAddedProductArrival\Stub::$delivered);
}

function test_added_product_ignores_the_cutoff_of_an_arrival_date_not_offered()
{
	$day = date('Y-m-d', strtotime('+2 days'));
	$late = date('Y-m-d', strtotime('+14 days'));

	// A disabled arrival date's cut-off is on the day; the lookup of the
	// offered ones answers ''.
	pg_assert_same(array(false, array(array($day, '7')), 1), added_product_arrival_answer($day, '', $late, 1), 'the transit time decides, and the day cannot be met');
	pg_assert_same(true, added_product_arrival_answer($day, '', $day, 1)[0], 'delivered on the day');
	pg_assert_same(false, added_product_arrival_answer($day, '', '', 1)[0], 'no delivery date known');
}

function test_added_product_counts_an_offered_cutoff_only_while_it_is_ahead()
{
	$day = date('Y-m-d', strtotime('+2 days'));
	$late = date('Y-m-d', strtotime('+14 days'));

	pg_assert_same(array(true, array(array($day, '7')), 0), added_product_arrival_answer($day, date('Y-m-d H:i:s', time() + 3600), $late, 1), 'ahead: accepted without the transit time');
	pg_assert_same(array(false, array(array($day, '7')), 0), added_product_arrival_answer($day, date('Y-m-d H:i:s', time() - 3600), $day, 1), 'passed: refused, as the shipping method step refuses it');
}

function test_added_product_is_always_valid_at_once()
{
	pg_assert_same(array(true, array(), 0), added_product_arrival_answer('0000-00-00', '', ''), 'nothing is looked up');
}
