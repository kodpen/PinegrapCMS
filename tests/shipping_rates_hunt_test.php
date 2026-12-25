<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checkout's shipping rate: update_shipping_cost_for_ship_to()
 * (shipping.php) prices a stored recipient. A recipient left with no line in
 * the cart (every line saved for later) is charged nothing; before, it kept
 * its method's and zone's base rates and the order total charged them. The
 * function needs a database, so its wiring is pinned on the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The body of a function of a file, up to the next top-level function.
function _shipping_rates_hunt_function($file, $name)
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($src, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . ' is found');
	$end = strpos($src, "\nfunction ", $start + 1);
	return ($end === false) ? substr($src, $start) : substr($src, $start, $end - $start);
}

// A recipient whose lines are all saved for later ships nothing: its cost is
// written as 0 before any rate is added, and a failed count is no empty cart.
function test_shipping_recipient_without_cart_lines_is_charged_nothing()
{
	$body = _shipping_rates_hunt_function('shipping.php', 'update_shipping_cost_for_ship_to');
	$count = strpos($body, 'SELECT COUNT(*)');
	$zero = strpos($body, "shipping_cost = '0'");
	$base = strpos($body, 'get_shipping_method_base_rate(');

	pg_assert_true($count !== false, 'the recipient\'s cart lines are counted');
	pg_assert_true($zero !== false, 'a recipient with none is written 0');
	pg_assert_true(($base !== false) && ($zero < $base), 'before the base rate is added');
	pg_assert_contains('pg_order_item_active_sql()', substr($body, $count, 400), 'a saved line is not counted');
	pg_assert_contains("=== '0'", substr($body, $count, 600), 'only a count of 0 empties the cost');
}

// The express order prices a picked method at submit; a live rate that
// cannot be had then marks the recipient incomplete. The page stops there
// with an error on the method, instead of placing the order at the cost the
// recipient held before (0 for a new one), as submit_order() only checks
// the recipients' state on a payment's return.
function test_express_order_stops_when_the_rate_marks_the_recipient_incomplete()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');
	$call = strpos($src, "update_shipping_cost_for_ship_to(\$recipient['id']);");
	pg_assert_true($call !== false, 'the recipient is priced');
	$after = substr($src, $call, 900);

	pg_assert_contains("SELECT complete FROM ship_tos", $after, 'the recipient is read again');
	pg_assert_true(preg_match('/\$liveform->mark_error\(\s*\$prefix \. \'method\'/', $after) === 1, 'the method gets the error');
}

// submit_order() refuses an order with an incomplete recipient whenever it
// comes from the order preview, not only on a payment's return: a recipient
// is incomplete while its cost was not worked out for its address.
function test_order_preview_submit_checks_incomplete_recipients()
{
	$body = _shipping_rates_hunt_function('submit_order.php', 'submit_order');
	$check = strpos($body, "AND (complete = '0')");
	pg_assert_true($check !== false, 'the incomplete recipient query');
	$before = substr($body, 0, $check);
	$condition = substr($before, strrpos($before, "\n    if ("));

	pg_assert_contains("\$type == 'order preview'", $condition, 'an order preview submit is checked');
	pg_assert_contains('pg_payment_is_return_mode(', $condition, 'a payment\'s return is still checked');
}

// The billing details are checked beside it (tests/submit_order_incomplete_step_test.php).
function test_order_preview_submit_checks_billing_details()
{
	$body = _shipping_rates_hunt_function('submit_order.php', 'submit_order');
	$start = strpos($body, '$billing_complete = ');
	pg_assert_true($start !== false, 'the billing check');
	pg_assert_contains('SELECT billing_complete FROM orders', substr($body, $start, 200), 'read on every submit');
}
