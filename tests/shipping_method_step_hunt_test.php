<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checkout's Shipping Method step: the classic page
 * (get_shipping_method.php) and its handler (shipping_method.php). The page
 * needs a database and a session, so its wiring is pinned on the source; the
 * city line it now prints is checked on the pure helper.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _sm_step_hunt_src($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Both layouts of the classic page list and price the recipient's active
// lines only, as get_shipping_methods() and the handler that charges do: a
// line saved for later was priced into every method's cost shown, and one
// that cannot go to the address hid every method.
function test_shipping_method_classic_page_reads_active_lines_only()
{
	$src = _sm_step_hunt_src('get_shipping_method.php');
	$n = preg_match_all('/FROM order_items\s+LEFT JOIN products ON products\.id = order_items\.product_id\s+WHERE[^;]*?ORDER BY order_items\.id/s', $src, $m);
	pg_assert_true($n === 2, 'both layouts read the recipient\'s lines');
	foreach ($m[0] as $query) {
		pg_assert_contains('pg_order_item_active_sql()', $query, 'a saved line is left out');
	}
}

// The page's own words are translated and a method's name is escaped in its
// label, as the Shipping Method widget prints it.
function test_shipping_method_classic_page_words_and_names()
{
	$src = _sm_step_hunt_src('get_shipping_method.php');
	pg_assert_true(strpos($src, "= 'This item cannot be delivered") === false, 'the restriction default is translated');
	pg_assert_true(strpos($src, "= 'We could not find any shipping methods") === false, 'the no-methods default is translated');
	pg_assert_true(strpos($src, "' for' . ' '") === false, 'the recipient\'s heading is translated');
	pg_assert_contains("h(\$shipping_methods_for_output[\$key]['shipping_method_name'])", $src, 'the method name is escaped');
	pg_assert_contains('$address = pg_address_html(', $src, 'the address asks the one function');
}

// The line the classic page prints under the address: the district and the
// state go when they repeat the city, compared the Turkish way.
function test_shipping_method_city_line_drops_repeats()
{
	pg_assert_same(array('34710 Kadıköy İstanbul'), pg_address_lines(array('zip_code' => '34710', 'district' => 'Kadıköy', 'city' => 'İstanbul', 'state' => 'ISTANBUL')), 'state repeating the city');
	pg_assert_same(array('35000 İzmir'), pg_address_lines(array('zip_code' => '35000', 'district' => 'izmir', 'city' => 'İzmir', 'state' => 'IZMIR')), 'district repeating the city');
	pg_assert_same(array('Austin TX'), pg_address_lines(array('city' => 'Austin', 'state' => 'TX')), 'another state stays');
}

// A method whose live rate cannot be had at submit leaves the visitor a way
// back to the list, as every other refusal of the handler does.
function test_shipping_method_handler_rate_error_links_back()
{
	$src = _sm_step_hunt_src('shipping_method.php');
	$at = strpos($src, 'we could not find a real-time rate.');
	pg_assert_true($at !== false, 'the rate error is found');
	pg_assert_contains("lang('Go back')", substr($src, $at, 200), 'it links back');
}
