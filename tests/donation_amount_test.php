<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amount a giver types (includes/fn/donation_amount.php) and
 * for the places that read one: the order form, the cart, express order, the
 * storefront button, the counter and POST /orders.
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

// A text with no figure is unreadable; a blank box was not typed in.
function test_donation_amount_unreadable()
{
	pg_assert_true(pg_donation_amount_unreadable('abc'), 'letters');
	pg_assert_true(pg_donation_amount_unreadable(' - '), 'a dash');
	pg_assert_false(pg_donation_amount_unreadable(''), 'blank');
	pg_assert_false(pg_donation_amount_unreadable('   '), 'spaces');
	pg_assert_false(pg_donation_amount_unreadable('0'), 'zero is a figure');
	pg_assert_false(pg_donation_amount_unreadable('₺ 12,50'), 'a symbol beside the figure');
	pg_assert_false(pg_donation_amount_unreadable(array('5')), 'not one value');
}

function test_donation_amount_refusal()
{
	pg_assert_same('', pg_donation_amount_refusal('12,50', 1250), 'an amount');
	pg_assert_same(lang('Please enter an amount.'), pg_donation_amount_refusal('', 0), 'blank');
	pg_assert_same(lang('Please enter an amount.'), pg_donation_amount_refusal('abc', 0), 'letters');
	pg_assert_same(lang('The amount must be greater than 0.'), pg_donation_amount_refusal('0', 0), 'zero');
	pg_assert_same(lang('The amount must be greater than 0.'), pg_donation_amount_refusal('-5', -500), 'negative');
	pg_assert_same(lang('The amount must be greater than 0.'), pg_donation_amount_refusal('0,004', 0), 'under one minor unit');
}

// Without the widened columns of an order (tests/order_total_refusal_test.php
// has the rest): 30,000,000.00 was stored as 21,474,836.47.
function test_donation_amount_refusal_too_large()
{
	$max = pg_donation_amount_max();
	$large = lang('The amount is too large.');

	pg_assert_true($max < 2147483647, 'under the column');
	pg_assert_same('', pg_donation_amount_refusal('10000000', $max), 'the most');
	pg_assert_same($large, pg_donation_amount_refusal('30000000', 3000000000), 'past the column');
	pg_assert_same($large, pg_donation_amount_refusal('10000000', $max, 1), 'with what the line holds');
	pg_assert_same($large, pg_donation_amount_refusal('99999999999999999999', 0), 'a figure the integer cannot hold');
}

function test_recurring_schedule_differs()
{
	$today = '2026-12-23';
	$monthly = array('recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => '0', 'recurring_start_date' => '2026-12-23');

	pg_assert_false(pg_recurring_schedule_differs($monthly, array('recurring_number_of_payments' => 0) + $monthly, $today), 'the same');
	pg_assert_false(pg_recurring_schedule_differs(array('recurring_start_date' => '2026-12-22') + $monthly, $monthly, $today), 'a cart left overnight');
	pg_assert_true(pg_recurring_schedule_differs($monthly, array('recurring_payment_period' => 'Yearly') + $monthly, $today), 'another frequency');
	pg_assert_true(pg_recurring_schedule_differs($monthly, array('recurring_number_of_payments' => 5) + $monthly, $today), 'another number of payments');
	pg_assert_true(pg_recurring_schedule_differs($monthly, array('recurring_start_date' => '2027-02-01') + $monthly, $today), 'another first day');
}

// Every amount box refuses what it cannot take, before a line is written.
function test_donation_amount_boxes_refuse()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/order_form.php');
	$cart = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_action.php');
	$express = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');

	pg_assert_contains("pg_donation_amount_refusal(\$typed_donation, \$donation_amount, pg_donation_amount_in_cart(\$product['id']))", $form, 'order form');
	pg_assert_contains("pg_recurring_schedule_clashes(\$product['id']", $form, 'the schedule in the cart');
	pg_assert_contains('pg_donation_amount_refusal($qa_typed, $qa_cents', $cart, 'quick add of the cart');
	pg_assert_contains('pg_donation_amount_unreadable($raw)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/cart_posted_lines.php'), 'a row of the cart');
	pg_assert_contains('pg_donation_amount_refusal($typed_donation, $donation_amount', $express, 'quick add of express order');
	pg_assert_contains("pg_donation_amount_unreadable(\$_POST['donations'][\$order_item['id']])", $express, 'a row of express order');
}

// The storefront button sends no amount: a donation is added at its price,
// and one without a price is refused.
function test_add_to_cart_writes_no_zero_donation()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_to_cart.php');
	$asks = strpos($src, 'if (pg_catalog_product_open_amount($product)) {');
	$guard = strpos($src, '$check = pg_add_to_cart_refusal($product_id, $quantity);');
	$add = strpos($src, 'add_order_item($product_id, $quantity, $donation_amount,');

	pg_assert_true(($asks !== false) && ($guard !== false) && ($add !== false) && ($guard < $add), 'refused before the line is written');
}

// The counter has no amount box: a donation is sold at its price or refused.
function test_counter_donation()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

	pg_assert_true(local_sale_product_refusal(array('selection_type' => 'donation', 'price' => '0')) !== '', 'no price');
	pg_assert_same('', local_sale_product_refusal(array('selection_type' => 'donation', 'price' => '2500')), 'a price');
	pg_assert_same('', local_sale_product_refusal(array('selection_type' => 'checkbox', 'price' => '0')), 'a free product');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');
	pg_assert_same(false, strpos($api, "=== 'donation') ? 0"), 'POST /orders writes no donation of 0');
}

// The old cart page answers its amount boxes as express order does.
function test_old_cart_page_refuses_amounts()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shopping_cart.php');

	pg_assert_contains('pg_donation_amount_refusal($typed_donation, $donation_amount', $src, 'quick add');
	pg_assert_contains("pg_donation_amount_unreadable(\$_POST['donations'][\$order_item['id']])", $src, 'a row');
}

// A donation's amount is the giver's: a change of the product's price is no
// price change of the monthly gift.
function test_monthly_gift_keeps_its_amount()
{
	foreach (array(false, true) as $one) {
		pg_assert_contains("(p.selection_type <> 'donation')", pg_subscription_price_notice_sql($one), 'the notice run leaves donations out');
	}
}

// A notice sent before donations were left out is neither charged nor shown.
function test_notice_sent_for_a_gift_is_passed_over()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$latest = substr($src, (int) strpos($src, 'function pg_subscription_price_notices('), 800);

	pg_assert_contains("(p.selection_type = 'donation')", $latest, 'the latest notice of a donation is none');
	pg_assert_contains("'price_notice' => 'pg_subscription_price_notices'", $src, 'the renewal reads it');
}
