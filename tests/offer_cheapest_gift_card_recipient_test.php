<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "the cheapest item" result of an offer (includes/fn/ecommerce.php)
 * and two kinds of cart: with a gift card or a donation in it, which is money
 * in another form, neither freed nor counted, and with several recipients,
 * where an offer of the scope "Recipient" is judged by each one's items. Most
 * run the product's own apply_offers_to_cart() over carts held in SQLite
 * (helpers/offer_cart_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

const OFFER_CART_CARD = 7;
const OFFER_CART_DONATION = 8;

// The carts of $cases after apply_offers_to_cart(): the shop's products are
// 1 at 20,00, 2 at 15,00, 3 at 10,00, 4 an unshipped one at 5,00, 7 a gift
// card of 4,00 and 8 a donation; group 1 holds all of them.
function offer_cart_results($cases, $mode = 'multi-recipient')
{
	foreach ($cases as $name => $case) {
		$cases[$name] += array(
			'products' => array(
				1 => 2000, 2 => 1500, 3 => 1000, 4 => array('price' => 500, 'shippable' => 0),
				OFFER_CART_CARD => array('price' => 400, 'shippable' => 0, 'gift_card' => 1),
				OFFER_CART_DONATION => array('price' => 0, 'shippable' => 0, 'selection_type' => 'donation'),
			),
			'groups' => array(1 => array(1, 2, 3, 4, OFFER_CART_CARD, OFFER_CART_DONATION)),
		);
	}

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/offer_cart_run.php') . ' ' . escapeshellarg(json_encode($cases)) . ' ' . escapeshellarg($mode) . ' 2>&1', $output);
	$results = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($results), 'the carts are worked out: ' . substr(implode("\n", $output), 0, 600));

	return (array) $results;
}

// array(product, quantity, recipient) as a line of a case.
function offer_cart_lines($lines)
{
	return array_map(function ($line) {
		return array('product' => $line[0], 'quantity' => $line[1], 'to' => $line[2] ?? 0) + (isset($line[3]) ? array('price' => $line[3]) : array());
	}, $lines);
}

// "$quantity pieces in the cart, the cheapest is free".
function offer_cart_offer($quantity, $changes = array(), $target = 'cheapest')
{
	return $changes + array(
		'conditions' => array(array('type' => 'cart quantity', 'int_value' => $quantity)),
		'actions'    => array(array('discount_product_target' => $target, 'discount_product_percentage' => 100)),
	);
}

function offer_cart_group_condition($quantity)
{
	return array(array('type' => 'product group', 'int_value' => $quantity, 'text_value' => '1'));
}

function test_offer_money_lines_are_gift_cards_and_donations()
{
	pg_assert_true(pg_offer_line_is_money(array('product_selection_type' => 'donation', 'product_gift_card' => '0')), 'a donation');
	pg_assert_true(pg_offer_line_is_money(array('product_selection_type' => 'quantity', 'product_gift_card' => '1')), 'a gift card');
	pg_assert_false(pg_offer_line_is_money(array('product_selection_type' => 'quantity', 'product_gift_card' => '0')), 'a product');
	pg_assert_false(pg_offer_line_is_money(array('product_selection_type' => null, 'product_gift_card' => null)), 'a deleted product');

	$lines = array(
		array('quantity' => '2', 'product_selection_type' => 'quantity', 'product_gift_card' => '0'),
		array('quantity' => '3', 'product_selection_type' => 'quantity', 'product_gift_card' => '1'),
		array('quantity' => '1', 'product_selection_type' => 'donation', 'product_gift_card' => '0'),
	);
	pg_assert_same(2, pg_offer_counted_quantity($lines, true), 'for the cheapest item: the items alone');
	pg_assert_same(5, pg_offer_counted_quantity($lines), 'for any other result a card still counts, a donation does not');
}

function test_offer_cheapest_never_frees_a_gift_card()
{
	$three = array(1 => offer_cart_offer(3));
	$each = array(1 => offer_cart_offer(3, array(), 'cheapest_each'));
	$group = array(1 => offer_cart_offer(3, array('conditions' => offer_cart_group_condition(3)), 'cheapest_group'));
	$rule = array(1 => offer_cart_offer(3, array('conditions' => array(), 'rule' => array('products' => array(1, 2, 3, OFFER_CART_CARD), 'quantity' => 3)), 'cheapest_group_each'));
	$cases = array(
		'cards only'   => array('offers' => $three, 'lines' => offer_cart_lines(array(array(OFFER_CART_CARD, 5)))),
		'third'        => array('offers' => $three, 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(OFFER_CART_CARD, 1)))),
		'beside three' => array('offers' => $three, 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(3, 1), array(OFFER_CART_CARD, 1)))),
		'each, five'   => array('offers' => $each, 'lines' => offer_cart_lines(array(array(1, 4), array(3, 1), array(OFFER_CART_CARD, 4)))),
		'each, six'    => array('offers' => $each, 'lines' => offer_cart_lines(array(array(1, 4), array(3, 2), array(OFFER_CART_CARD, 4)))),
		'group, third' => array('offers' => $group, 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(OFFER_CART_CARD, 1)))),
		'group, three' => array('offers' => $group, 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(3, 1), array(OFFER_CART_CARD, 1)))),
		'rule, third'  => array('offers' => $rule, 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(OFFER_CART_CARD, 1)))),
		'donation'     => array('offers' => $group, 'lines' => offer_cart_lines(array(array(1, 1), array(2, 1), array(OFFER_CART_DONATION, 1, 0, 1)))),
	);
	$results = offer_cart_results($cases);
	$expected = array(
		'cards only' => array(2000), 'third' => array(2000, 1500, 400), 'beside three' => array(2000, 1500, 0, 400),
		'each, five' => array(8000, 0, 1600), 'each, six' => array(8000, 0, 1600),
		'group, third' => array(2000, 1500, 400), 'group, three' => array(2000, 1500, 0, 400),
		'rule, third' => array(2000, 1500, 400), 'donation' => array(2000, 1500, 1),
	);

	foreach ($expected as $name => $totals) {
		pg_assert_same($totals, $results[$name]['totals'], $name);
		pg_assert_same(in_array(0, $totals, true) ? array(1) : array(), $results[$name]['shown'], $name . ': named among the applied offers');
	}
}

// "One more and the cheapest is free" is written for two of three: with one
// item and a card it would promise too much.
function test_offer_cheapest_nudge_does_not_count_a_gift_card()
{
	$offers = array(1 => offer_cart_offer(3, array('conditions' => offer_cart_group_condition(3), 'upsell' => 1, 'upsell_trigger_quantity' => 1)));
	$rule = array(1 => offer_cart_offer(3, array('conditions' => array(), 'rule' => array('products' => array(1, 2, OFFER_CART_CARD), 'quantity' => 3), 'upsell' => 1, 'upsell_trigger_quantity' => 1)));
	$one = offer_cart_lines(array(array(1, 1), array(OFFER_CART_CARD, 2)));
	$two = offer_cart_lines(array(array(1, 1), array(2, 1), array(OFFER_CART_CARD, 1)));
	$results = offer_cart_results(array(
		'one' => array('offers' => $offers, 'lines' => $one), 'two' => array('offers' => $offers, 'lines' => $two),
		'rule, one' => array('offers' => $rule, 'lines' => $one), 'rule, two' => array('offers' => $rule, 'lines' => $two),
	));

	pg_assert_same(array(), $results['one']['upsell'], 'one item and two cards: two are missing');
	pg_assert_same(array(1), $results['two']['upsell'], 'two items and a card: one is missing');
	pg_assert_same(array(), $results['rule, one']['upsell']);
	pg_assert_same(array(1), $results['rule, two']['upsell']);
}

function test_offer_other_results_keep_the_gift_card()
{
	$lines = offer_cart_lines(array(array(1, 1), array(2, 1), array(OFFER_CART_CARD, 1)));
	$results = offer_cart_results(array(
		'named'    => array('lines' => $lines, 'offers' => array(1 => offer_cart_offer(3, array('actions' => array(array('discount_product_target' => 'product', 'discount_product_product_id' => OFFER_CART_CARD, 'discount_product_percentage' => 25)))))),
	));

	pg_assert_same(array(2000, 1500, 300), $results['named']['totals'], 'a discount that names the card, the card one of the three pieces');
}

function test_offer_cheapest_follows_the_scope_recipient()
{
	$recipient = array(1 => offer_cart_offer(3, array('scope' => 'recipient')));
	$each = array(1 => offer_cart_offer(3, array('scope' => 'recipient'), 'cheapest_each'));
	$order = array(1 => offer_cart_offer(3));
	$three_and_three = offer_cart_lines(array(array(1, 2, 11), array(3, 1, 11), array(1, 2, 12), array(2, 1, 12)));
	$one_each = offer_cart_lines(array(array(1, 1, 11), array(2, 1, 12), array(3, 1, 13)));
	$cases = array(
		'three and three' => array('offers' => $recipient, 'lines' => $three_and_three),
		'three and two'   => array('offers' => $recipient, 'lines' => offer_cart_lines(array(array(1, 2, 11), array(2, 1, 11), array(3, 2, 12)))),
		'one each'        => array('offers' => $recipient, 'lines' => $one_each),
		'one product'     => array('offers' => $recipient, 'lines' => offer_cart_lines(array(array(3, 4, 11), array(3, 2, 12)))),
		'each'            => array('offers' => $each, 'lines' => offer_cart_lines(array(array(1, 4, 11), array(3, 2, 11), array(1, 4, 12), array(2, 1, 12)))),
		'card'            => array('offers' => $recipient, 'lines' => offer_cart_lines(array(array(1, 2, 11), array(3, 1, 12), array(OFFER_CART_CARD, 3)))),
		'not shipped'     => array('offers' => $recipient, 'lines' => offer_cart_lines(array(array(1, 2, 11), array(3, 1, 11), array(4, 3)))),
		'filled by one not shipped' => array('offers' => $recipient, 'lines' => offer_cart_lines(array(array(1, 2, 11), array(4, 1)))),
		'no recipient'    => array('offers' => $recipient, 'lines' => offer_cart_lines(array(array(4, 3)))),
		'order'           => array('offers' => $order, 'lines' => $one_each),
		'order, three and three' => array('offers' => $order, 'lines' => $three_and_three),
	);
	$results = offer_cart_results($cases);
	$expected = array(
		'three and three' => array(4000, 0, 4000, 0),
		'three and two' => array(4000, 0, 2000),
		'one each' => array(2000, 1500, 1000),
		'one product' => array(3000, 2000),
		'each' => array(8000, 0, 8000, 0),
		'card' => array(4000, 1000, 1200),
		'not shipped' => array(4000, 0, 1500),
		'filled by one not shipped' => array(4000, 500),
		'no recipient' => array(999),
		'order' => array(2000, 1500, 0),
		'order, three and three' => array(4000, 0, 4000, 1500),
	);

	foreach ($expected as $name => $totals) {
		pg_assert_same($totals, $results[$name]['totals'], $name);
	}

	pg_assert_same(array(), $results['one each']['shown'], 'an offer that gives nothing is not named as applied');
	pg_assert_same(array(1), $results['three and two']['shown']);
	pg_assert_same(array(1), $results['no recipient']['shown']);
}

// A shop that ships to one address asks the whole cart, whatever the offer's
// scope says.
function test_offer_cheapest_one_address_shop_is_as_before()
{
	$offers = array(1 => offer_cart_offer(3, array('scope' => 'recipient')));
	$results = offer_cart_results(array('one' => array('offers' => $offers, 'lines' => offer_cart_lines(array(array(1, 1, 11), array(2, 1, 11), array(4, 1))))), 'single recipient');

	pg_assert_same(array(2000, 1500, 0), $results['one']['totals']);
}

// Two offers of one code, the better one applied: the cheapest item is worth
// what the recipients get, so 10% off product 1 wins once nobody has three.
function test_offer_cheapest_by_recipient_is_weighed_as_it_is_charged()
{
	$ten = array('code' => 'GIFTS', 'require_code' => 1, 'actions' => array(array('discount_product_target' => 'product', 'discount_product_product_id' => 1, 'discount_product_percentage' => 10)));
	$offers = array(1 => offer_cart_offer(3, array('code' => 'GIFTS', 'scope' => 'recipient', 'require_code' => 1)), 2 => $ten);
	$results = offer_cart_results(array(
		'three' => array('code' => 'GIFTS', 'offers' => $offers, 'lines' => offer_cart_lines(array(array(1, 1, 11), array(2, 1, 11), array(3, 1, 11), array(3, 3, 12)))),
		'one each' => array('code' => 'GIFTS', 'offers' => $offers, 'lines' => offer_cart_lines(array(array(1, 1, 11), array(2, 1, 12), array(3, 1, 13)))),
		'no code' => array('offers' => $offers, 'lines' => offer_cart_lines(array(array(1, 1, 11), array(2, 1, 11), array(3, 1, 11)))),
	));

	pg_assert_same(array(2000, 1500, 0, 1998), $results['three']['totals'], '10,00 for each of the two recipients beats 2,00');
	pg_assert_same(array(1), $results['three']['offers']);
	pg_assert_same(array(1800, 1500, 1000), $results['one each']['totals']);
	pg_assert_same(array(2), $results['one each']['offers']);
	pg_assert_same(array(2000, 1500, 1000), $results['no code']['totals']);
}
