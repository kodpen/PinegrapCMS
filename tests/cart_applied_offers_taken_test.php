<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the offers a designed cart names as applied: those a line, the
 * order or a delivery took, whatever kind the offer is, the same ones the
 * checkout and the storefront API name. An offer whose conditions are met and
 * which gave the cart nothing is not among them. The carts are worked out by
 * the product's own apply_offers_to_cart() (helpers/offer_cart_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/offer_cheapest_gift_card_recipient_test.php';

// The cases of $cases, each with the offers expected to be named: the cart's
// reader and the storefront API's name them, and what is still to be chosen
// is told apart.
function cart_offers_taken($cases, $expected)
{
	$results = offer_cart_results($cases);

	foreach ($expected as $name => $offers) {
		pg_assert_same($offers, $results[$name]['shown'], $name);
		$used = $results[$name]['used'];
		sort($used);
		pg_assert_same($offers, $used, $name . ': the storefront API');
	}

	return $results;
}

// $percent off product $product from $quantity pieces of it.
function cart_offers_taken_step($quantity, $percent, $changes = array(), $product = 1)
{
	return $changes + array(
		'rule'    => array('products' => array($product), 'quantity' => $quantity),
		'actions' => array(array('discount_product_target' => 'product', 'discount_product_product_id' => $product, 'discount_product_percentage' => $percent)),
	);
}

function cart_offers_taken_order_discount($subtotal, $percent, $changes = array())
{
	return $changes + array('rule' => array('subtotal' => $subtotal), 'actions' => array(array('type' => 'discount order', 'discount_order_percentage' => $percent)));
}

function test_designed_cart_names_offers_by_the_checkout_reader()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$body = substr($source, strpos($source, 'function _render_system_widget_shopping_cart('));
	$body = substr($body, 0, strpos($body, "\nfunction ", 10));

	pg_assert_true(strpos($body, 'pg_sw_list_checkout_applied_offers($order_id)') !== false, 'the offers the cart took are asked of the shared reader');
	pg_assert_false(strpos($body, 'validate_offer(') !== false, 'an offer is not named because its conditions are met');
}

function test_cart_names_the_quantity_step_it_took()
{
	$steps = array(1 => cart_offers_taken_step(50, 30), 2 => cart_offers_taken_step(10, 10), 3 => cart_offers_taken_step(20, 20));
	$one_code = array();

	foreach ($steps as $id => $step) {
		$one_code[$id] = $step + array('code' => 'STEPS', 'require_code' => 1);
	}

	$cart = function ($quantity, $offers, $code = '') {
		return array('offers' => $offers, 'lines' => offer_cart_lines(array(array(1, $quantity))), 'code' => $code);
	};
	$results = cart_offers_taken(array(
		'nine' => $cart(9, $steps), 'ten' => $cart(10, $steps), 'twenty' => $cart(20, $steps), 'fifty' => $cart(50, $steps),
		'one code' => $cart(50, $one_code, 'STEPS'), 'code not entered' => $cart(50, $one_code),
	), array('nine' => array(), 'ten' => array(2), 'twenty' => array(3), 'fifty' => array(1), 'one code' => array(1), 'code not entered' => array()));

	pg_assert_same(array(1400), $results['fifty']['prices'], 'the step of 50 is the one in the price');
}

function test_cart_names_the_order_discount_it_took()
{
	$lines = offer_cart_lines(array(array(1, 5)));
	$ladder = cart_offers_taken_order_discount(0, 5, array('conditions' => array(array('type' => 'tiers', 'text_value' => '20000:5,30000:10'))));

	cart_offers_taken(array(
		'two met'          => array('lines' => $lines, 'offers' => array(1 => cart_offers_taken_order_discount(5000, 10), 2 => cart_offers_taken_order_discount(8000, 15))),
		'not reached'      => array('lines' => $lines, 'offers' => array(1 => cart_offers_taken_order_discount(50000, 10))),
		'below the ladder' => array('lines' => $lines, 'offers' => array(1 => $ladder)),
		'beside a step'    => array('lines' => $lines, 'offers' => array(1 => cart_offers_taken_order_discount(5000, 10), 2 => cart_offers_taken_step(5, 20), 3 => cart_offers_taken_step(2, 5))),
	), array('two met' => array(2), 'not reached' => array(), 'below the ladder' => array(), 'beside a step' => array(1, 2)));
}

function test_cart_names_the_delivery_offer_once_the_delivery_took_it()
{
	$free = array('rule' => array('subtotal' => 1000), 'actions' => array(array('type' => 'discount shipping', 'discount_shipping_percentage' => 100, 'methods' => array(4))));
	$half = $free;
	$half['actions'][0]['discount_shipping_percentage'] = 50;
	$cart = function ($delivery) use ($free, $half) {
		return array('offers' => array(1 => $half, 2 => $free), 'lines' => offer_cart_lines(array(array(1, 1, 11))), 'deliveries' => array(11 => $delivery + array('shipping_cost' => 500)));
	};

	cart_offers_taken(array(
		'method chosen' => $cart(array('complete' => 1, 'shipping_method_id' => 4)),
		'other method'  => $cart(array('complete' => 1, 'shipping_method_id' => 5)),
		'no address'    => $cart(array('complete' => 0, 'shipping_method_id' => 0)),
	), array('method chosen' => array(2), 'other method' => array(), 'no address' => array()));
}

// Product 3 for free beside product 1: taken from the line that is paid for,
// or waiting until the shopper says who it goes to.
function test_cart_names_a_gift_taken_and_not_one_to_choose()
{
	$gift = array('rule' => array('products' => array(1), 'quantity' => 1), 'actions' => array(array('type' => 'add product', 'add_product_product_id' => 3, 'add_product_quantity' => 1, 'add_product_discount_percentage' => 100)));
	$results = cart_offers_taken(array(
		'taken'     => array('offers' => array(1 => $gift), 'lines' => offer_cart_lines(array(array(1, 1, 11), array(3, 2, 11)))),
		'to choose' => array('offers' => array(1 => $gift), 'lines' => offer_cart_lines(array(array(1, 1, 11), array(1, 1, 12)))),
	), array('taken' => array(1), 'to choose' => array()));

	pg_assert_same(array(2000, 1000), $results['taken']['totals'], 'one of the two pieces is free');
	pg_assert_same(array(1), $results['to choose']['pending'], 'the gift stands among those to choose');
}

function test_cart_names_the_group_offer_only_to_its_members()
{
	$members = cart_offers_taken_step(1, 20, array('conditions' => array(array('type' => 'contact group', 'int_value' => 6))));
	$cart = array('offers' => array(1 => $members, 2 => cart_offers_taken_step(1, 5)), 'lines' => offer_cart_lines(array(array(1, 1))));

	cart_offers_taken(array('guest' => $cart, 'member' => $cart + array('contact' => array(6)), 'other group' => $cart + array('contact' => array(7))),
		array('guest' => array(2), 'member' => array(1), 'other group' => array(2)));
}

function test_cart_names_the_cheapest_item_offer_that_freed_a_piece()
{
	$bundle = offer_cart_offer(3);
	cart_offers_taken(array(
		'three'         => array('offers' => array(1 => $bundle), 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(3, 1)))),
		'two'           => array('offers' => array(1 => $bundle), 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1)))),
		'another beats' => array('offers' => array(1 => $bundle, 2 => cart_offers_taken_step(1, 10, array(), 1)), 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(3, 1)))),
	), array('three' => array(1), 'two' => array(), 'another beats' => array(1, 2)));
}
