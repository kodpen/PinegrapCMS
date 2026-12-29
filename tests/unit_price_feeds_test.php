<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's content in what shopping services read
 * (pg_unit_price_google() of includes/fn/unit_price.php): the Google feed,
 * the Merchant Center push, both RSS feeds and a product page's structured
 * data.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function unit_price_feeds_test_row($amount = '250.0000', $unit = 'g', $more = array())
{
	return $more + array('id' => '12', 'name' => 'JAM-01', 'title' => 'Jam', 'short_description' => 'Jam', 'full_description' => '', 'meta_description' => '',
		'price' => '8990', 'image_name' => 'jam.jpg', 'address_name' => 'jam', 'selection_type' => 'quantity', 'recurring' => '0',
		'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0', 'gtin' => '', 'brand' => '', 'mpn' => '', 'google_product_category' => '',
		'enabled' => '1', 'out_of_stock' => '0', 'gift_card' => '0', 'content_amount' => $amount, 'content_unit' => $unit);
}

// "250 g / 1 kg", '' for none.
function unit_price_feeds_test_told($amount, $unit, $price = 8990, $currency = 'EUR', $more = array())
{
	$told = pg_unit_price_google(unit_price_feeds_test_row($amount, $unit, $more), $price, $currency);

	return ($told === null) ? '' : $told['value'] . ' ' . $told['unit'] . ' / ' . $told['base_value'] . ' ' . $told['base_unit'];
}

function test_unit_price_feeds_units()
{
	foreach (array(
		array('250.0000', 'g', '250 g / 1 kg'),
		array('500.0000', 'mg', '500 mg / 1 kg'),
		array('2.0000', 'kg', '2 kg / 1 kg'),
		array('330.0000', 'ml', '330 ml / 1 l'),
		array('75.0000', 'cl', '75 cl / 1 l'),
		array('0.7500', 'l', '0.75 l / 1 l'),
		array('80.0000', 'cm', '80 cm / 1 m'),
		array('2.5000', 'm', '2.5 m / 1 m'),
		array('2.2200', 'm2', '2.22 sqm / 1 sqm'),
		array('3.0000', 'm3', '3 cbm / 1 cbm'),
		array('6.0000', 'piece', '6 ct / 1 ct'),
	) as $case) {
		pg_assert_same($case[2], unit_price_feeds_test_told($case[0], $case[1]), $case[0] . ' ' . $case[1]);
	}
}

// Google reads two decimals. A smaller unit keeps the figure exact; where
// there is none it is rounded, and under one of the unit nothing is sent.
function test_unit_price_feeds_two_decimals()
{
	foreach (array(
		array('0.1250', 'kg', '125 g / 1 kg'),
		array('250.1255', 'g', '250125.5 mg / 1 kg'),
		array('0.3750', 'l', '375 ml / 1 l'),
		array('10.1230', 'cl', '101.23 ml / 1 l'),
		array('1.2345', 'm', '123.45 cm / 1 m'),
		array('0.1250', 'm3', '125 l / 1 cbm'),
		array('12345678.1234', 'kg', '12345678123.4 g / 1 kg', 2000000000),
		array('2.2235', 'm2', '2.22 sqm / 1 sqm'),
		array('1.9950', 'm2', '2 sqm / 1 sqm'),
		array('33.3333', 'cl', '33.33 cl / 1 l'),
		array('0.0149', 'm2', ''),
		array('0.1250', 'm2', ''),
	) as $case) {
		pg_assert_same($case[2], unit_price_feeds_test_told($case[0], $case[1], $case[3] ?? 8990), $case[0] . ' ' . $case[1]);
	}
}

// What the page shows no unit price for goes out without one too.
function test_unit_price_feeds_as_on_the_page()
{
	pg_assert_same('', unit_price_feeds_test_told(null, ''), 'no content');
	pg_assert_same('', unit_price_feeds_test_told('1.0000', 'kg'), 'the content is the base');
	pg_assert_same('', unit_price_feeds_test_told('1000.0000', 'g'), 'the base in grams');
	pg_assert_same('', unit_price_feeds_test_told('250.0000', 'g', 8990, 'EUR', array('gift_card' => '1')), 'a gift card');
	pg_assert_same('', unit_price_feeds_test_told('250.0000', 'g', 8990, 'EUR', array('selection_type' => 'donation')), 'a donation');
	pg_assert_same('', unit_price_feeds_test_told('1000.0000', 'piece', 199), 'under a cent a piece');
	pg_assert_same('2 ct / 1 ct', unit_price_feeds_test_told('2.0000', 'piece', 100, 'EUR'));
	pg_assert_same('', unit_price_feeds_test_told('2.0000', 'piece', 100, 'JPY'), 'half a yen a piece');
	pg_assert_same(null, pg_unit_price_google(array('id' => 1), 8990, 'EUR'), 'a row read before the upgrade');
}

function test_unit_price_feeds_google_file()
{
	$site = array('base_url' => 'https://shop.example/', 'detail_page' => 'product', 'currency' => 'EUR', 'default_brand' => '');
	$item = pg_product_feed_item(unit_price_feeds_test_row('0.1250', 'kg'), array(), $site);
	$row = pg_product_feed_google_row($item);

	pg_assert_same('125 g', $row['unit_pricing_measure'] ?? null);
	pg_assert_same('1 kg', $row['unit_pricing_base_measure'] ?? null);

	$columns = pg_product_feed_columns('google_tsv');
	pg_assert_same(array(), array_diff(array_keys($row), $columns), 'every field has its column');
	pg_assert_false((bool) preg_grep('/unit_pric/', pg_product_feed_columns('openai_jsonl')), 'none in the OpenAI feed');

	$row = pg_product_feed_google_row(pg_product_feed_item(unit_price_feeds_test_row(null, ''), array(), $site));
	pg_assert_false(isset($row['unit_pricing_measure']) || isset($row['unit_pricing_base_measure']), 'without a content');

	// 1.00 for four pieces, reduced to 0.01: no price a piece is left to tell.
	$two = unit_price_feeds_test_row('4.0000', 'piece', array('price' => '100'));
	pg_assert_same('4 ct', pg_product_feed_google_row(pg_product_feed_item($two, array(), $site))['unit_pricing_measure'] ?? null);
	pg_assert_false(isset(pg_product_feed_google_row(pg_product_feed_item($two, array('sale_price' => 1), $site))['unit_pricing_measure']), 'the price paid decides');
}

function test_unit_price_feeds_push()
{
	$item = pg_merchant_push_item(unit_price_feeds_test_row('0.1250', 'kg'), null, 'EUR');
	$sent = pg_merchant_push_input($item, 'en', 'DE', true, true)['productAttributes'];

	pg_assert_same('{"value":125,"unit":"g"}', json_encode($sent['unitPricingMeasure'] ?? null), 'a number');
	pg_assert_same('{"value":"1","unit":"kg"}', json_encode($sent['unitPricingBaseMeasure'] ?? null), 'a 64-bit whole number goes as text');

	$sent = pg_merchant_push_input($item, 'en', 'DE', false, true)['productAttributes'];
	pg_assert_same(array('availability'), array_keys($sent), 'they go with the price');

	$sent = pg_merchant_push_input(pg_merchant_push_item(unit_price_feeds_test_row(null, ''), null, 'EUR'), 'en', 'DE', true, true)['productAttributes'];
	pg_assert_same(array('price', 'availability'), array_keys($sent), 'without a content');
}

function test_unit_price_feeds_rss()
{
	$product = unit_price_feeds_test_row('250.0000', 'g', array('image_name' => ''));
	$measure = '<g:unit_pricing_measure>250 g</g:unit_pricing_measure><g:unit_pricing_base_measure>1 kg</g:unit_pricing_base_measure>';

	pg_assert_same($measure, pg_unit_price_google_xml($product, 8990, 'EUR'));
	pg_assert_same('', pg_unit_price_google_xml(null, 8990, 'EUR'));

	pg_assert_contains($measure, _pg_build_product_rss_item($product, 'https://shop.example/jam', array('content' => $product)));
	pg_assert_false(strpos(_pg_build_product_rss_item($product, 'https://shop.example/jam'), 'unit_pricing'), 'only what the caller read');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_same(1, substr_count($page, 'pg_unit_price_feed_products('), 'the classic feed reads the contents once');
	pg_assert_contains('pg_unit_price_google_xml(', $page);
}

// The price moves into the specification: Google reads offers.price first
// and passes the specification over when both are there.
function test_unit_price_feeds_jsonld()
{
	$block = array('@type' => 'Product', 'offers' => array('@type' => 'Offer', 'url' => 'https://shop.example/jam', 'priceCurrency' => 'EUR', 'price' => '89.90', 'itemCondition' => 'https://schema.org/NewCondition'));
	$told = pg_unit_price_google(unit_price_feeds_test_row(), 8990, 'EUR');
	$offer = pg_product_jsonld_apply_parts($block, array('unit_price' => $told, 'price_valid_until' => '2030-01-31'))['offers'];

	pg_assert_same(array(
		'@type' => 'UnitPriceSpecification',
		'price' => '89.90',
		'priceCurrency' => 'EUR',
		'referenceQuantity' => array('@type' => 'QuantitativeValue', 'value' => '250', 'unitCode' => 'GRM',
			'valueReference' => array('@type' => 'QuantitativeValue', 'value' => '1', 'unitCode' => 'KGM')),
	), $offer['priceSpecification'] ?? null);
	pg_assert_false(isset($offer['price']) || isset($offer['priceCurrency']), 'the price is written once');
	pg_assert_same('2030-01-31', $offer['priceValidUntil']);

	pg_assert_same($block['offers'], pg_product_jsonld_apply_parts($block, array('unit_price' => null))['offers'], 'without a content');
	pg_assert_false(isset(pg_product_jsonld_apply_parts(array('@type' => 'Product'), array('unit_price' => $told))['offers']), 'no offer, no price');

	foreach (array('get_page_content.php', 'includes/fn/widgets_catalog.php') as $file) {
		pg_assert_contains('pg_product_jsonld_unit_price(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
