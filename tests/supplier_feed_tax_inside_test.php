<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a supplier feed's selling price in a shop whose prices hold their
 * tax: the margin and the minimum margin are kept on the amount without tax,
 * in the pull, the draft, the reprice after a new exchange rate and the test
 * pull, and a shop that adds its tax at the checkout is priced as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');

// A shop in Germany: 19 %, no list of rates in use.
function supplier_feed_tax_inside_context($values = array())
{
	$rule = array('margin' => 30, 'fixed' => 0, 'rounding' => 'none', 'floor_margin' => 10);

	return $values + array(
		'rules'        => $rule,
		'rule'         => $rule,
		'rate'         => 1.0,
		'vat_included' => false,
		'step'         => 1,
		'currency'     => 'EUR',
		'home'         => 'EUR',
		'tax'          => array('country' => 'DE', 'zone_rate' => '19.000', 'list_country' => '', 'date' => '2026-12-01'),
	);
}

function supplier_feed_tax_inside_product($values = array())
{
	return $values + array('id' => 1, 'name' => 'A-1', 'price' => 1, 'inventory' => 1, 'inventory_quantity' => 5, 'enabled' => 1,
		'taxable' => '1', 'tax_rate' => null, 'tax_class' => 'standard');
}

function supplier_feed_tax_inside_plan($product, $buy, $context = array(), $vat = null)
{
	$item = array('buy_price' => 0, 'held_price' => 0, 'stock' => 5, 'follow_price' => 1, 'closed_by_feed' => 0);

	return pg_supplier_feed_plan_item($item, supplier_feed_tax_inside_product($product), array('buy' => $buy, 'stock' => 5, 'vat' => $vat), supplier_feed_tax_inside_context($context));
}

function test_supplier_feed_tax_inside_pull_keeps_the_margin_without_tax()
{
	pg_assert_same(15470, supplier_feed_tax_inside_plan(array(), 10000)['price'], '100,00 + 30 % = 130,00, with 19 % 154,70');
	pg_assert_same(13910, supplier_feed_tax_inside_plan(array('tax_rate' => '7.000'), 10000)['price'], 'the product\'s own 7 %');
	pg_assert_same(13000, supplier_feed_tax_inside_plan(array('taxable' => '0'), 10000)['price'], 'sold without tax');
	pg_assert_same(13000, supplier_feed_tax_inside_plan(array(), 10000, array('tax' => null))['price'], 'the tax is added at the checkout');

	$no_zone = array('country' => 'DE', 'zone_rate' => false, 'list_country' => '', 'date' => '2026-12-01');
	pg_assert_same(13000, supplier_feed_tax_inside_plan(array('tax_rate' => '7.000'), 10000, array('tax' => $no_zone))['price'], 'a shop in no tax zone charges none');
}

function test_supplier_feed_tax_inside_floor_and_ending()
{
	$low = array('margin' => 0, 'fixed' => 500, 'rounding' => '90', 'floor_margin' => 10);

	pg_assert_same(array('price' => 13090, 'floor' => true), pg_supplier_feed_price_parts(10000, $low, 1, 1, 19.0), 'the floor is 110,00 without tax, 130,90 with it');
	pg_assert_same(array('price' => 12490, 'floor' => false), pg_supplier_feed_price_parts(10000, array('floor_margin' => 0) + $low, 1, 1, 19.0), '105,00 + 19 % = 124,95: the ending is on the price the buyer sees');
	pg_assert_same(261800, pg_supplier_feed_price(200000, array('margin' => 0, 'floor_margin' => 10), 1, 100, 19.0), 'a whole amount stays where the currency has no decimals');
	pg_assert_same(11000, pg_supplier_feed_price(10000, array('margin' => 0, 'floor_margin' => 10), 1), 'without a tax: as before');
}

function test_supplier_feed_tax_inside_buy_price_with_vat()
{
	$with_vat = array('vat_included' => true);

	$plan = supplier_feed_tax_inside_plan(array(), 11900, $with_vat);
	pg_assert_same(10000, $plan['item']['buy_price'], 'no VAT field and no own rate: the shop\'s rate is in it');
	pg_assert_same(15470, $plan['price'], 'the tax is not counted twice');

	pg_assert_same(10000, supplier_feed_tax_inside_plan(array(), 10700, $with_vat, 7.0)['item']['buy_price'], 'the record\'s VAT first');
	pg_assert_same(10000, supplier_feed_tax_inside_plan(array('tax_rate' => '7.000'), 10700, $with_vat)['item']['buy_price'], 'then the product\'s own rate');
	pg_assert_same(11900, supplier_feed_tax_inside_plan(array(), 11900, $with_vat + array('tax' => null))['item']['buy_price'], 'the tax added at the checkout: as read, as before');

	$context = supplier_feed_tax_inside_context($with_vat);
	pg_assert_same(10000, pg_supplier_feed_draft_buy(array('buy' => 11900, 'vat' => null), $context), 'a draft');
	pg_assert_same(10000, pg_supplier_feed_draft_buy(array('buy' => 10700, 'vat' => 7.0), $context), 'a draft with the record\'s VAT');
}

function test_supplier_feed_tax_inside_draft_reprice_and_test_pull_agree()
{
	$context = supplier_feed_tax_inside_context();

	pg_assert_same(15470, pg_supplier_feed_draft_price(10000, array('category' => '', 'brand' => ''), $context), 'the draft');

	$rules = $context['rules'] + array('specific' => array(array('category' => 'Lampen', 'margin' => 60)));
	pg_assert_same(17017, pg_supplier_feed_reprice(10000, $rules, 1.0, 1.1, 15470, 1, 19.0), 'the rule that gave the old price with tax is found again');

	$diff = pg_supplier_feed_test_diff(
		array(array('sku' => 'A-1', 'price' => '100,00', 'stock' => '5'), array('sku' => 'NEW', 'price' => '100,00', 'stock' => '5')),
		array('supplier_key' => 'sku', 'buy_price' => 'price', 'stock' => 'stock'), array('a-1' => 1), array(),
		array(1 => supplier_feed_tax_inside_product(array('tax_rate' => '7.000'))), array(), $context);
	pg_assert_same(13910, $diff['changed']['rows'][0]['price'], 'the test pull, at the product\'s own rate');
	pg_assert_same(15470, $diff['added']['rows'][0]['price'], 'a record that becomes a draft');
}

// Prices kept from the time before the rule knew of a tax: these figures are
// what every shop got, and what a shop that adds its tax at the checkout gets.
function test_supplier_feed_tax_inside_no_tax_no_change()
{
	foreach (array(
		'plain'              => array(13000, 10000, array('margin' => 30), 1.0, 1),
		'fixed amount'       => array(13500, 10000, array('margin' => 30, 'fixed' => 500), 1.0, 1),
		',90'                => array(16090, 12345, array('margin' => 30, 'rounding' => '90'), 1.0, 1),
		',99'                => array(16099, 12345, array('margin' => 30, 'rounding' => '99'), 1.0, 1),
		'whole'              => array(16000, 12345, array('margin' => 30, 'rounding' => 'whole'), 1.0, 1),
		'the floor'          => array(11990, 10000, array('margin' => 5, 'floor_margin' => 19, 'rounding' => '90'), 1.0, 1),
		'a rate'             => array(533332, 12345, array('margin' => 30, 'rounding' => 'none'), 33.2325, 1),
		'yen'                => array(1604800, 12345, array('margin' => 30), 99.9999, 100),
	) as $name => $case) {
		pg_assert_same($case[0], pg_supplier_feed_price($case[1], $case[2], $case[3], $case[4]), $name);
	}

	$context = supplier_feed_tax_inside_context(array('tax' => null));

	pg_assert_same(13000, supplier_feed_tax_inside_plan(array('tax_rate' => '7.000'), 10000, array('tax' => null))['price'], 'the pull');
	pg_assert_same(13000, pg_supplier_feed_draft_price(10000, array('category' => '', 'brand' => ''), $context), 'a draft');
	pg_assert_same(14300, pg_supplier_feed_reprice(10000, $context['rules'], 1.0, 1.1, 999), 'a single rule reprices whatever the price was');
}

// The margin left once the buyer's tax is out, in shops of several rates.
function test_supplier_feed_tax_inside_margin_that_is_left()
{
	foreach (array('0' => 13000, '7' => 13910, '8.1' => 14053, '19' => 15470, '20' => 15600, '25.5' => 16315) as $tax => $price) {
		pg_assert_same($price, pg_supplier_feed_price(10000, array('margin' => 30), 1.0, 1, (float) $tax), $tax . ' %');
		pg_assert_same(13000, (int) round($price / (1 + (float) $tax / 100)), $tax . ' %: 130,00 is the shop\'s');
	}

	pg_assert_same(16200, pg_supplier_feed_price(10000, array('margin' => 30, 'fixed' => 500), 1.0, 1, 20.0), 'the fixed amount is without tax too');
	pg_assert_same(171600, pg_supplier_feed_price(10000, array('margin' => 30), 11.0, 1, 20.0), 'another currency');
	pg_assert_same(15599, pg_supplier_feed_price(10000, array('margin' => 30, 'rounding' => '99'), 1.0, 1, 20.0), ',99');
	pg_assert_same(15600, pg_supplier_feed_price(10000, array('margin' => 30, 'rounding' => 'whole'), 1.0, 1, 20.0), 'whole');

	$rules = array('margin' => 30, 'floor_margin' => 0, 'specific' => array(array('category' => 'Lampen', 'margin' => 60), array('brand' => 'Acme', 'margin' => 40)));
	$context = supplier_feed_tax_inside_context(array('rules' => $rules));
	pg_assert_same(19040, pg_supplier_feed_draft_price(10000, array('category' => 'Lampen', 'brand' => ''), $context), 'a category\'s rule');
	pg_assert_same(16660, pg_supplier_feed_draft_price(10000, array('category' => '', 'brand' => 'Acme'), $context), 'a brand\'s rule');
}

function test_supplier_feed_tax_inside_which_products_hold_none()
{
	foreach (array(
		'the shop\'s rate' => array(19.0, array()),
		'its own rate'     => array(7.0, array('tax_rate' => '7.000')),
		'its own rate of 0' => array(0.0, array('tax_rate' => '0.000')),
		'not taxable'      => array(0.0, array('taxable' => '0')),
		'a donation'       => array(0.0, array('selection_type' => 'donation')),
	) as $name => $case) {
		$product = supplier_feed_tax_inside_product($case[1]);
		pg_assert_same($case[0], pg_supplier_feed_tax_percent(supplier_feed_tax_inside_context()['tax'], $product), $name);
		pg_assert_same($case[0] > 0, pg_product_price_holds_tax(true, true, supplier_feed_tax_inside_context()['tax'], $product), $name . ': as the "Tax included" note says');
	}

	pg_assert_same(19.0, pg_supplier_feed_tax_percent(supplier_feed_tax_inside_context()['tax'], null), 'a product still to be made');
	pg_assert_same(13000, supplier_feed_tax_inside_plan(array('selection_type' => 'donation'), 10000)['price'], 'a donation in the pull');
}

// A new exchange rate before the first pull with the tax in the prices: the
// kept buy price may still hold the supplier's VAT.
function test_supplier_feed_tax_inside_reprice_counts_the_tax_once()
{
	$rule = array('margin' => 30);

	pg_assert_same(null, pg_supplier_feed_reprice(11900, $rule, 1.0, 1.1, 15470, 1, 19.0), 'buy price kept with VAT in it, price written from it: left to the pull');
	pg_assert_same(null, pg_supplier_feed_reprice(10000, $rule, 1.0, 1.1, 13000, 1, 19.0), 'a price written without the tax: left to the pull');
	pg_assert_same(17017, pg_supplier_feed_reprice(10000, $rule, 1.0, 1.1, 15470, 1, 19.0), 'a price written with it follows the rate');
	pg_assert_same(17017, pg_supplier_feed_reprice(11900, $rule, 1.0, 1.1, 15470), 'the tax at the checkout: as before');
}

function test_supplier_feed_tax_inside_next_pull_mends_what_a_reprice_leaves()
{
	$rule = array('margin' => 30, 'fixed' => 0, 'rounding' => 'none', 'floor_margin' => 10);
	$context = array('rate' => 1.1);

	foreach (array(13000 => 'written without the tax', 14000 => 'written by no rule of the feed') as $price => $what) {
		pg_assert_same(null, pg_supplier_feed_reprice(10000, $rule, 1.0, 1.1, $price, 1, 19.0), 'a price ' . $what . ' is left by the reprice');
		pg_assert_same(17017, supplier_feed_tax_inside_plan(array('price' => (string) $price), 10000, $context)['price'], 'and put right by the next pull, the buy price unchanged');
	}

	pg_assert_same(null, supplier_feed_tax_inside_plan(array('price' => '17017'), 10000, $context)['price'], 'the pull after it changes nothing');
}
