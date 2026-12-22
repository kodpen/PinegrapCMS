<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the required subtotal of an offer rule (validate_offer() in
 * includes/fn/ecommerce.php): a line an offer put in the cart
 * (order_items.added_by_offer = 1) is not counted, so a gift charged at a
 * price cannot keep alive the offer that placed it.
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

// validate_offer()'s source, cut out of the module.
function offer_required_subtotal_gift_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function validate_offer(');
	pg_assert_true($start !== false, 'validate_offer() is found');
	$end = strpos($source, "\nfunction ", $start + 10);
	pg_assert_true($end !== false, 'validate_offer() ends');

	return (string) substr($source, $start, $end - $start);
}

// "Spend 100, get Y at half price": X at 100 earns the Y line at 20. With X
// swapped for one at 85, 85 + 20 still reached 100 and the half-price Y stayed.
function test_offer_added_lines_amount_counts_only_offer_lines()
{
	$lines = array(
		array('price' => 8500, 'quantity' => 1, 'added_by_offer' => '0'),
		array('price' => 2000, 'quantity' => 1, 'added_by_offer' => '1'),
	);

	pg_assert_true(function_exists('pg_offer_added_lines_amount'), 'the helper exists');
	pg_assert_same(2000, pg_offer_added_lines_amount($lines), 'only the gift line');
	pg_assert_true((10500 - pg_offer_added_lines_amount($lines)) < 10000, 'the paid lines miss the required 100');
}

function test_offer_added_lines_amount_multiplies_by_quantity()
{
	pg_assert_same(3000, pg_offer_added_lines_amount(array(
		array('price' => 1500, 'quantity' => 2, 'added_by_offer' => 1),
	)), 'two units at 15');
	pg_assert_same(0, pg_offer_added_lines_amount(array(
		array('price' => 0, 'quantity' => 1, 'added_by_offer' => '1'),
	)), 'a free gift costs nothing');
	pg_assert_same(0, pg_offer_added_lines_amount(array()), 'an empty cart');
}

function test_offer_cart_added_lines_amount_guest_view_is_empty()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('ecommerce' => array('order_id' => '41'));

	pg_offer_guest_view(true);
	pg_assert_same(0, pg_offer_cart_added_lines_amount(), 'no gift lines in the guest view');
	pg_offer_guest_view(false);

	$_SESSION = array();
	pg_assert_same(0, pg_offer_cart_added_lines_amount(), 'no gift lines without an order');

	$_SESSION = $saved;
}

// The order scope takes the gift lines off the subtotal it is given.
function test_validate_offer_order_subtotal_leaves_out_offer_lines()
{
	pg_assert_contains('$subtotal = $subtotal - pg_offer_cart_added_lines_amount();', offer_required_subtotal_gift_source(), 'order scope');
}

// The recipient scope sums the recipient's lines without the gift lines.
function test_validate_offer_recipient_subtotal_leaves_out_offer_lines()
{
	$source = offer_required_subtotal_gift_source();
	$start = strpos($source, '$recipient_subtotal = db_value(');
	pg_assert_true($start !== false, 'the recipient subtotal query is found');
	$query = (string) substr($source, $start, (int) strpos($source, ');', $start) - $start);

	pg_assert_contains("added_by_offer = '0'", $query, 'recipient scope');
	pg_assert_contains('pg_order_item_active_sql()', $query, 'saved lines are still left out');
}
