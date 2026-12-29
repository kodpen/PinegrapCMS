<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line over the cart and the checkout pages that names the
 * order a visitor has just placed (includes/fn/completed_order_line.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/completed_order_line.php');

function test_completed_order_line_shown_for_thirty_minutes()
{
	$now = 1790000000;
	$order = function ($age, $status = 'complete') use ($now) {
		return array('status' => $status, 'order_date' => (string) ($now - $age));
	};

	pg_assert_true(pg_completed_order_line_shown($order(0), $now), 'just placed');
	pg_assert_true(pg_completed_order_line_shown($order(1799), $now), 'the last second');
	pg_assert_false(pg_completed_order_line_shown($order(1800), $now), 'after 30 minutes');
	pg_assert_false(pg_completed_order_line_shown($order(-60), $now), 'a date in the future');
	pg_assert_true(pg_completed_order_line_shown($order(60, 'exported'), $now), 'already exported');
	pg_assert_false(pg_completed_order_line_shown($order(60, 'cancelled'), $now), 'cancelled');
	pg_assert_false(pg_completed_order_line_shown($order(60, 'incomplete'), $now), 'not placed');
	pg_assert_false(pg_completed_order_line_shown(null, $now), 'a deleted order');
	pg_assert_false(pg_completed_order_line_shown(array('status' => 'complete'), $now), 'no date');
}

function test_completed_order_receipt_url()
{
	pg_assert_same('/shop/receipt?order_id=812', pg_completed_order_receipt_url('receipt', 812, '/shop/'), 'the checkout\'s next page');
	pg_assert_same('/receipt?a=1&order_id=812', pg_completed_order_receipt_url('receipt?a=1', 812, '/'), 'a name with a query');
	pg_assert_same('', pg_completed_order_receipt_url('', 812, '/'), 'a checkout page without a next page');
	pg_assert_same('', pg_completed_order_receipt_url('receipt', 0, '/'), 'no order');
}

function test_completed_order_line_html()
{
	$html = pg_completed_order_line_html('/receipt?a=1&order_id=812');
	pg_assert_contains(h(lang('Your order was received.')), $html, 'the sentence');
	pg_assert_contains('href="/receipt?a=1&amp;order_id=812"', $html, 'the link, escaped');
	pg_assert_same(false, strpos(pg_completed_order_line_html(''), '<a '), 'no link without a receipt page');

	// Above "Your card was declined." of the next order the line must say
	// which order it speaks of.
	pg_assert_contains(h(str_replace('{var:1}', '1010', lang('Your order {var:1} was received.'))), pg_completed_order_line_html('/receipt?order_id=812', '1010'), 'the order is named');
	pg_assert_contains(h(lang('Your order was received.')), pg_completed_order_line_html('', 0), 'an order without a number');
	pg_assert_contains("\$order['order_number'] ?? ''", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/completed_order_line.php'), 'the visitor\'s line gives the number');

	pg_assert_same('', pg_completed_order_line_boxed(''), 'no empty container');
	pg_assert_same('<div class="container py-4">x</div>', pg_completed_order_line_boxed('x'));
}

function test_completed_order_without_a_checkout_page()
{
	pg_assert_same(0, pg_completed_order_next_page_id(0));
	pg_assert_same(0, pg_completed_order_next_page_id(null), 'an order from before the column');
}

// The designer's order view draws the order just placed while the shop is off,
// as the classic receipt does; a page with neither has nothing to show.
function test_completed_order_receipt_opens()
{
	pg_assert_true(pg_completed_order_receipt_opens('order receipt', false, true), 'the classic receipt, shop off');
	pg_assert_true(pg_completed_order_receipt_opens('standard', true, true), 'a designed receipt, shop off');
	pg_assert_false(pg_completed_order_receipt_opens('standard', false, true), 'a page without a receipt, shop off');
	pg_assert_true(pg_completed_order_receipt_opens('standard', false, false), 'any next page, shop on');
}

function test_completed_order_line_without_an_order_in_the_session()
{
	$kept = $_SESSION['ecommerce'] ?? null;
	unset($_SESSION['ecommerce']);
	pg_assert_same('', pg_completed_order_line(), 'another browser');

	if ($kept !== null) {
		$_SESSION['ecommerce'] = $kept;
	}
}

// The answer that holds the line is this visitor's alone, and the renders no
// visitor sees leave it out.
function test_completed_order_line_is_personal()
{
	$source = pg_test_function_source('pg_completed_order_line');
	pg_assert_contains("pg_page_cache_personal('completed_order');", $source, 'never in a cached answer');
	pg_assert_contains('pg_sw_messages_held_back()', $source, 'not in an e-mail or the Preview');
	pg_assert_contains('UPDATE_SEARCH_INDEX', $source, 'not in the search index');
}

// Every way out of the widgets carries the line.
function test_completed_order_line_in_the_widgets()
{
	$cart = pg_test_function_source('_render_system_widget_shopping_cart');
	pg_assert_contains("ECOMMERCE !== true) return pg_completed_order_line_boxed(\$_pg_cart_received);", $cart, 'the cart, shop off');
	pg_assert_contains('$_pg_cart_received . pg_cart_empty_state_html(', $cart, 'the empty cart');
	pg_assert_contains('_pg_inject_html_after_messages($tree_decoded, $_pg_cart_received);', $cart, 'the filled cart');

	$checkout = pg_test_function_source('_render_system_widget_express_order');
	pg_assert_contains('pg_completed_order_line_boxed(pg_completed_order_line())', $checkout, 'the checkout, shop off');
	pg_assert_contains("\$_eo_received . pg_express_order_empty_html(", $checkout, 'the empty checkout');
	pg_assert_same(2, preg_match_all('/pg-eo-wrap">\'\s*\. \$_eo_received\s/', $checkout), 'the two filled checkouts');

	$preview = pg_test_function_source('_render_system_widget_order_preview');
	pg_assert_contains('return pg_completed_order_line_boxed($received);', $preview, 'the order preview, shop off');
	pg_assert_contains('_pg_inject_html_after_messages($tree, $received);', $preview, 'the order preview');
}
