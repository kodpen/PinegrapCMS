<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Amazon offers on catalogue products (includes/fn/amazon.php and
 * the connector's create_listings and listing_status): the barcode searched
 * in the catalogue, the offer's body and price, a new product the
 * catalogue lacks, the preview before the submission, the refusals and the
 * listing's state read back.
 *
 * Amazon is never called. The answers in tests/fixtures/amazon/ follow the
 * response shapes of the Selling Partner API's documentation (November
 * 2026) and have not been recorded from a live seller account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/amazon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/amazon.php');

function amazon_listings_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/amazon/' . $name), true);
}

// A connector call answering each "METHOD region path" from $routes (=>
// array(status, fixture)) and writing each call and its body into $calls;
// an unknown one is 404.
function amazon_listings_call($routes, &$calls)
{
	return function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use ($routes, &$calls) {
		$key = $method . ' ' . $region . ' ' . $path;
		$calls[] = array('key' => $key, 'body' => $body);

		if (!isset($routes[$key])) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '');
		}

		$status = $routes[$key][0];

		return array('ok' => ($status >= 200 && $status < 300), 'status' => $status, 'data' => amazon_listings_fixture($routes[$key][1]), 'error' => '');
	};
}

function amazon_listings_account()
{
	return array('provider' => 'amazon', 'credentials' => array('seller_id' => 'A2EXAMPLE1SELLER', 'marketplace' => 'A1PA6795UKMFR9'));
}

function amazon_listings_item($code, $barcode, $price = 99.9, $quantity = 4)
{
	return array('product_id' => 1, 'code' => $code, 'stock_code' => $code, 'barcode' => $barcode, 'category_id' => 'LUGGAGE',
		'price_major' => $price, 'quantity' => $quantity, 'title' => 'Koffer', 'images' => array('https://shop.example/a.jpg'));
}

const AMAZON_LISTINGS_SEARCH_EAN = 'GET eu /catalog/2022-04-01/items?identifiers=4006381333931&identifiersType=EAN&marketplaceIds=A1PA6795UKMFR9&includedData=identifiers,productTypes,summaries&pageSize=20';
// The schema download answering $schema (the fixture's when null), each
// address written into $fetched.
function amazon_listings_fetch(&$fetched, $schema = null)
{
	$schema = ($schema === null) ? amazon_listings_fixture('product-type-schema.json') : $schema;

	return function ($url) use (&$fetched, $schema) {
		$fetched[] = $url;

		return array('ok' => true, 'status' => 200, 'data' => $schema, 'error' => '');
	};
}

// The fixture's LUGGAGE schema with only attributes the Listings view holds
// or the listing fills required.
function amazon_listings_held_schema()
{
	$schema = amazon_listings_fixture('product-type-schema.json');
	$schema['required'] = array('item_name', 'brand', 'color', 'number_of_wheels', 'batteries_required', 'purchasable_offer', 'list_price');

	return $schema;
}

const AMAZON_LISTINGS_PREVIEW = 'PUT eu /listings/2021-08-01/items/A2EXAMPLE1SELLER/KOFFER-55-BLAU?marketplaceIds=A1PA6795UKMFR9&mode=VALIDATION_PREVIEW&includedData=issues';
const AMAZON_LISTINGS_DEFINITION = 'GET eu /definitions/2020-09-01/productTypes/LUGGAGE?marketplaceIds=A1PA6795UKMFR9&requirements=LISTING&requirementsEnforced=ENFORCED&locale=DEFAULT';
const AMAZON_LISTINGS_SUBMIT = 'PUT eu /listings/2021-08-01/items/A2EXAMPLE1SELLER/KOFFER-55-BLAU?marketplaceIds=A1PA6795UKMFR9&includedData=issues';

/* ------------------------------------------------------------- barcodes */

function test_amazon_gtin_check_digit_and_identifier_type()
{
	pg_assert_true(pg_amazon_gtin_valid('4006381333931'), 'EAN-13');
	pg_assert_true(pg_amazon_gtin_valid('96385074'), 'EAN-8');
	pg_assert_true(pg_amazon_gtin_valid('036000291452'), 'UPC-A');
	pg_assert_true(pg_amazon_gtin_valid('10012345678902'), 'GTIN-14');
	pg_assert_false(pg_amazon_gtin_valid('4006381333932'), 'wrong check digit');
	pg_assert_false(pg_amazon_gtin_valid('ABC123'));
	pg_assert_false(pg_amazon_gtin_valid('40063813339'), 'eleven digits');

	pg_assert_same(array('type' => 'EAN', 'value' => '4006381333931'), pg_amazon_identifier(' 400-6381-333931 ', 'A1PA6795UKMFR9'), 'spaces and dashes go');
	pg_assert_same(array('type' => 'JAN', 'value' => '4006381333931'), pg_amazon_identifier('4006381333931', 'A1VC38T7YXB528'), 'amazon.co.jp names it JAN');
	pg_assert_same('UPC', pg_amazon_identifier('036000291452')['type']);
	pg_assert_same('GTIN', pg_amazon_identifier('10012345678902')['type']);
	pg_assert_same(null, pg_amazon_identifier('4006381333932'));
	pg_assert_same('00036000291452', pg_amazon_gtin14('036000291452'));
}

function test_amazon_catalog_matches_by_gtin14()
{
	$matches = pg_amazon_catalog_matches(amazon_listings_fixture('catalog-search.json'), 'A1PA6795UKMFR9');

	pg_assert_same(array(array('asin' => 'B07N4M94X4', 'product_type' => 'LUGGAGE', 'name' => 'Reisekoffer 55 cm, blau')), $matches['04006381333931']);
	pg_assert_same('B0CXYZ1234', $matches['00012345678905'][0]['asin'], 'a UPC with a leading zero matches its EAN');
	pg_assert_same(array(), pg_amazon_catalog_matches(amazon_listings_fixture('catalog-search.json'), 'A13V1IB3VIYZZH'), 'another marketplace\'s identifiers do not count');
	pg_assert_same(array(), pg_amazon_catalog_matches('nonsense', 'A1PA6795UKMFR9'));
}

/* ---------------------------------------------------------- offer body */

function test_amazon_offer_price_in_the_marketplace_currency()
{
	pg_assert_same(19.99, pg_amazon_offer_price(19.99, 1, 'EUR'));
	pg_assert_same(0.6, pg_amazon_offer_price(19.99, 0.03, 'EUR'), 'half away from zero to the cent');
	pg_assert_same(3298, pg_amazon_offer_price(19.99, 165, 'JPY'), 'the yen has no decimals');
	pg_assert_same(3299, pg_amazon_offer_price(19.99, 165.03, 'JPY'), 'half a yen goes up');
	pg_assert_same(12, pg_amazon_offer_price(1, 12.495, 'JPY'), '12.495 yen is 12, never rounded to the cent first and then up');
	pg_assert_same(13, pg_amazon_offer_price(1, 12.5, 'JPY'));
	pg_assert_same(null, pg_amazon_offer_price(0, 1, 'EUR'));
	pg_assert_same(null, pg_amazon_offer_price(10, 0, 'EUR'));
}

// The dated rate table holds base units per unit of the currency (a TRY shop:
// 1 EUR = 38.5 TRY), the offer multiplies by units of the marketplace's
// currency per base unit, so the rate is turned round.
function test_amazon_market_rate_turns_the_ledger_rate_round()
{
	pg_assert_same(0.025, pg_amazon_market_rate(40));
	pg_assert_same(100.0, pg_amazon_offer_price(3850, pg_amazon_market_rate(38.5), 'EUR'), '3,850 TRY at 38.5 TRY a euro is 100 EUR');
	pg_assert_same(1.0, pg_amazon_market_rate(1));
	pg_assert_same(null, pg_amazon_market_rate(0));
	pg_assert_same(null, pg_amazon_market_rate(null));
	pg_assert_same(null, pg_amazon_market_rate('x'));
}

function test_amazon_offer_body_is_an_offer_only_listing()
{
	$body = pg_amazon_offer_body(amazon_listings_item('KOFFER-55-BLAU', '4006381333931', 99.9, -2),
		array('asin' => 'B07N4M94X4', 'product_type' => 'LUGGAGE'), 'A1PA6795UKMFR9', 'EUR', 99.9);

	pg_assert_same('LUGGAGE', $body['productType']);
	pg_assert_same('LISTING_OFFER_ONLY', $body['requirements']);
	pg_assert_same(array(array('value' => 'new_new', 'marketplace_id' => 'A1PA6795UKMFR9')), $body['attributes']['condition_type']);
	pg_assert_same('B07N4M94X4', $body['attributes']['merchant_suggested_asin'][0]['value']);
	pg_assert_same('EUR', $body['attributes']['purchasable_offer'][0]['currency']);
	pg_assert_same(99.9, $body['attributes']['purchasable_offer'][0]['our_price'][0]['schedule'][0]['value_with_tax']);
	pg_assert_same(array(array('fulfillment_channel_code' => 'DEFAULT', 'quantity' => 0)), $body['attributes']['fulfillment_availability'], 'never below zero');

	$body = pg_amazon_offer_body(amazon_listings_item('X', '1'), array('asin' => 'B07N4M94X4', 'product_type' => ''), 'A1PA6795UKMFR9', 'EUR', 1);
	pg_assert_same('LUGGAGE', $body['productType'], 'no type in the catalogue: the article\'s pairing');
}

function test_amazon_submission_verdict_and_listing_state()
{
	pg_assert_same(array('ok' => true, 'error' => ''), pg_amazon_submission_verdict(amazon_listings_fixture('listing-preview-valid.json')), 'a warning does not refuse');
	pg_assert_same(array('ok' => true, 'error' => ''), pg_amazon_submission_verdict(amazon_listings_fixture('listing-accepted.json')));

	$verdict = pg_amazon_submission_verdict(amazon_listings_fixture('listing-preview-invalid.json'));
	pg_assert_false($verdict['ok']);
	pg_assert_same('Amazon: \'condition_type\' is required but not supplied. You are not approved to sell this brand.', $verdict['error']);
	pg_assert_same('Amazon: INVALID', pg_amazon_submission_verdict(array())['error']);

	pg_assert_same(array('state' => 'approved', 'content_id' => 'B07N4M94X4'), pg_amazon_listing_state(amazon_listings_fixture('listing-item.json'), 'A1PA6795UKMFR9'));
	pg_assert_same(array('state' => 'rejected', 'reasons' => array('You are not approved to sell this brand.')),
		pg_amazon_listing_state(amazon_listings_fixture('listing-item-issues.json'), 'A1PA6795UKMFR9'));
	pg_assert_same(array('state' => 'pending'), pg_amazon_listing_state(amazon_listings_fixture('listing-item-pending.json'), 'A1PA6795UKMFR9'));
	pg_assert_same(array('state' => 'pending'), pg_amazon_listing_state(amazon_listings_fixture('listing-item.json'), 'A13V1IB3VIYZZH'), 'another marketplace\'s summary');
}

/* -------------------------------------------------------- create_listings */

function test_amazon_create_listings_previews_then_sends()
{
	$calls = array();
	$call = amazon_listings_call(array(
		AMAZON_LISTINGS_SEARCH_EAN => array(200, 'catalog-search.json'),
		AMAZON_LISTINGS_PREVIEW    => array(200, 'listing-preview-valid.json'),
		AMAZON_LISTINGS_SUBMIT     => array(200, 'listing-accepted.json'),
	), $calls);

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);

	pg_assert_true($result['ok']);
	pg_assert_same('', $result['data']['task_id']);
	pg_assert_same(array('KOFFER-55-BLAU' => array('ok' => true, 'error' => '')), $result['data']['results']);
	pg_assert_same(array(AMAZON_LISTINGS_SEARCH_EAN, AMAZON_LISTINGS_PREVIEW, AMAZON_LISTINGS_SUBMIT), array_column($calls, 'key'));
	pg_assert_same('B07N4M94X4', $calls[1]['body']['attributes']['merchant_suggested_asin'][0]['value']);
	pg_assert_same($calls[1]['body'], $calls[2]['body'], 'the body previewed is the body sent');
	pg_assert_same(array('test_credentials', 'category_key', 'category_tree', 'category_attributes', 'create_listings', 'listing_status', 'push_stock_price', 'pull_orders', 'order_stage', 'ship_package'), array_keys(mp_amazon_connector()));
}

function test_amazon_create_listings_refused_preview_sends_nothing()
{
	$calls = array();
	$call = amazon_listings_call(array(
		AMAZON_LISTINGS_SEARCH_EAN => array(200, 'catalog-search.json'),
		AMAZON_LISTINGS_PREVIEW    => array(200, 'listing-preview-invalid.json'),
	), $calls);

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);

	pg_assert_true($result['ok']);
	pg_assert_false($result['data']['results']['KOFFER-55-BLAU']['ok']);
	pg_assert_contains('not approved to sell this brand', $result['data']['results']['KOFFER-55-BLAU']['error']);
	pg_assert_same(2, count($calls), 'no submission after a refused preview');
}

function test_amazon_create_listings_refuses_items_without_barcode_or_match()
{
	$calls = array();
	$call = amazon_listings_call(array(
		'GET eu /catalog/2022-04-01/items?identifiers=4006381333931%2C5901234123457&identifiersType=EAN&marketplaceIds=A1PA6795UKMFR9&includedData=identifiers,productTypes,summaries&pageSize=20' => array(200, 'catalog-search.json'),
		AMAZON_LISTINGS_PREVIEW => array(200, 'listing-preview-valid.json'),
		AMAZON_LISTINGS_SUBMIT  => array(200, 'listing-accepted.json'),
		AMAZON_LISTINGS_DEFINITION => array(200, 'product-type-definition.json'),
	), $calls);
	$fetched = array();

	$result = mp_amazon_create_listings(amazon_listings_account(), array(
		amazon_listings_item('KOFFER-55-BLAU', '4006381333931'),
		amazon_listings_item('KOFFER-55-ROT', ''),
		amazon_listings_item('KOFFER-55-GRUEN', '4006381333932'),
		amazon_listings_item('KOFFER-70-BLAU', '5901234123457'),
	), $call, 1.0, amazon_listings_fetch($fetched));

	pg_assert_true($result['ok']);
	$results = $result['data']['results'];
	pg_assert_true($results['KOFFER-55-BLAU']['ok'], 'the matched item is sent');
	pg_assert_contains('has no barcode', $results['KOFFER-55-ROT']['error']);
	pg_assert_contains('check digit', $results['KOFFER-55-GRUEN']['error']);
	pg_assert_false($results['KOFFER-70-BLAU']['ok'], 'a type with an attribute of another shape creates nothing');
	pg_assert_contains('LUGGAGE requires Verpackungsabmessungen, not_described', $results['KOFFER-70-BLAU']['error']);
	pg_assert_same(1, count($fetched), 'the schema is read once');
	pg_assert_same(2, count(array_filter(array_column($calls, 'key'), function ($key) { return strpos($key, 'PUT ') === 0; })), 'only the matched item is previewed and sent');
}

/* ----------------------------------------------------------- new products */

function test_amazon_unheld_required_names_other_shapes()
{
	$schema = amazon_listings_fixture('product-type-schema.json');

	pg_assert_same(array('item_package_dimensions' => 'Verpackungsabmessungen', 'not_described' => 'not_described'), pg_amazon_unheld_required($schema));
	pg_assert_same(array(), pg_amazon_unheld_required(amazon_listings_held_schema()), 'held shapes, filled and stood-in attributes are not named');
	pg_assert_same(array(), pg_amazon_unheld_required(null));
}

function test_amazon_product_body_fills_the_shop_data_in_the_schema_shapes()
{
	$item = amazon_listings_item('KOFFER-70-BLAU', '5901234123457');
	$item['description'] = '<p>Leicht &amp; robust</p><ul><li>70 cm</li></ul>';
	$item['images'] = array();

	for ($i = 1; $i <= 11; $i++) {
		$item['images'][] = 'https://shop.example/' . $i . '.jpg';
	}

	$item['attributes'] = array(
		array('id' => 'brand', 'value_id' => '', 'custom_value' => 'Example'),
		array('id' => 'color', 'value_id' => 'blue', 'custom_value' => '', 'value' => 'Blau'),
		array('id' => 'number_of_wheels', 'value_id' => '', 'custom_value' => '4'),
		array('id' => 'batteries_required', 'value_id' => 'false', 'custom_value' => '', 'value' => 'Nein'),
		array('id' => 'item_name', 'value_id' => '', 'custom_value' => 'not this'),
	);

	$body = pg_amazon_product_body($item, array('type' => 'EAN', 'value' => '5901234123457'), amazon_listings_held_schema(), 'de_DE', 'A1PA6795UKMFR9', 'EUR', 99.9);
	$a = $body['attributes'];

	pg_assert_same('LUGGAGE', $body['productType']);
	pg_assert_same('LISTING', $body['requirements']);
	pg_assert_same(array(array('value' => 'Koffer', 'marketplace_id' => 'A1PA6795UKMFR9', 'language_tag' => 'de_DE')), $a['item_name'], 'the title, never a paired value');
	pg_assert_same(array(array('type' => 'ean', 'value' => '5901234123457', 'marketplace_id' => 'A1PA6795UKMFR9')), $a['externally_assigned_product_identifier']);
	pg_assert_same('Leicht & robust 70 cm', $a['product_description'][0]['value']);
	pg_assert_same(array(array('value' => 'Example', 'marketplace_id' => 'A1PA6795UKMFR9', 'language_tag' => 'de_DE')), $a['brand']);
	pg_assert_same('blue', $a['color'][0]['value'], 'a choice is sent by its id');
	pg_assert_same(array(array('value' => 4, 'marketplace_id' => 'A1PA6795UKMFR9')), $a['number_of_wheels'], 'a number as a number, no language');
	pg_assert_same(false, $a['batteries_required'][0]['value']);
	pg_assert_same('https://shop.example/1.jpg', $a['main_product_image_locator'][0]['media_location']);
	pg_assert_same('https://shop.example/9.jpg', $a['other_product_image_locator_8'][0]['media_location']);
	pg_assert_false(isset($a['other_product_image_locator_9']), 'one main picture and eight more');
	pg_assert_same(99.9, $a['purchasable_offer'][0]['our_price'][0]['schedule'][0]['value_with_tax']);
	pg_assert_same(4, $a['fulfillment_availability'][0]['quantity']);
	pg_assert_false(isset($a['merchant_suggested_asin']));
}

function test_amazon_create_listings_creates_a_product_the_catalogue_lacks()
{
	$calls = array();
	$sku = 'KOFFER-70-BLAU';
	$call = amazon_listings_call(array(
		'GET eu /catalog/2022-04-01/items?identifiers=5901234123457&identifiersType=EAN&marketplaceIds=A1PA6795UKMFR9&includedData=identifiers,productTypes,summaries&pageSize=20' => array(200, 'catalog-search.json'),
		AMAZON_LISTINGS_DEFINITION => array(200, 'product-type-definition.json'),
		str_replace('KOFFER-55-BLAU', $sku, AMAZON_LISTINGS_PREVIEW) => array(200, 'listing-preview-valid.json'),
		str_replace('KOFFER-55-BLAU', $sku, AMAZON_LISTINGS_SUBMIT)  => array(200, 'listing-accepted.json'),
	), $calls);
	$fetched = array();
	$item = amazon_listings_item($sku, '5901234123457');
	$item['attributes'] = array(array('id' => 'brand', 'value_id' => '', 'custom_value' => 'Example'));

	$result = mp_amazon_create_listings(amazon_listings_account(), array($item), $call, 1.0, amazon_listings_fetch($fetched, amazon_listings_held_schema()));

	pg_assert_true($result['ok']);
	pg_assert_same(array($sku => array('ok' => true, 'error' => '')), $result['data']['results']);
	pg_assert_same(4, count($calls), 'search, definition, preview, submission');
	pg_assert_same('LISTING', $calls[2]['body']['requirements']);
	pg_assert_same('de_DE', $calls[2]['body']['attributes']['item_name'][0]['language_tag'], 'the language the definition names');
	pg_assert_same('https://shop.example/a.jpg', $calls[2]['body']['attributes']['main_product_image_locator'][0]['media_location']);
	pg_assert_same($calls[2]['body'], $calls[3]['body']);

	// A schema that cannot be downloaded gives the article back to the queue.
	$calls = array();
	$failing = function ($url) {
		return array('ok' => false, 'status' => 503, 'data' => array(), 'error' => '');
	};
	$result = mp_amazon_create_listings(amazon_listings_account(), array($item), $call, 1.0, $failing);
	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);

	// No paired product type: the item is refused, nothing asked.
	$calls = array();
	$item['category_id'] = '';
	$result = mp_amazon_create_listings(amazon_listings_account(), array($item), $call, 1.0, $failing);
	pg_assert_contains('no Amazon product type', $result['data']['results'][$sku]['error']);
	pg_assert_same(1, count($calls));
}

function test_amazon_create_listings_refuses_the_article_before_any_call()
{
	$calls = array();
	$call = amazon_listings_call(array(), $calls);

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('A', ''), amazon_listings_item('B', 'x')), $call, 1.0);
	pg_assert_false($result['ok']);
	pg_assert_contains('A has no barcode', $result['error'], 'no barcode anywhere: the article is refused');

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('A', '4006381333931', 0)), $call, 1.0);
	pg_assert_contains('has no price', $result['error']);

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('A', '4006381333931')), $call, 0);
	pg_assert_contains('exchange rate', $result['error']);

	$result = mp_amazon_create_listings(array('provider' => 'amazon', 'credentials' => array('marketplace' => 'A1PA6795UKMFR9')), array(amazon_listings_item('A', '4006381333931')), $call, 1.0);
	pg_assert_contains('Merchant Token', $result['error']);

	pg_assert_same(array(), $calls);
}

function test_amazon_create_listings_several_asins_and_retry()
{
	$calls = array();
	$search = amazon_listings_fixture('catalog-search.json');
	$search['items'][1]['identifiers'][0]['identifiers'][] = array('identifierType' => 'EAN', 'identifier' => '4006381333931');
	$call = function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use ($search, &$calls) {
		$calls[] = $method;

		return array('ok' => true, 'status' => 200, 'data' => $search, 'error' => '');
	};

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);
	pg_assert_contains('B07N4M94X4, B0CXYZ1234', $result['data']['results']['KOFFER-55-BLAU']['error']);
	pg_assert_same(array('GET'), $calls, 'no offer is guessed');

	$calls = array();
	$call = amazon_listings_call(array(
		AMAZON_LISTINGS_SEARCH_EAN => array(200, 'catalog-search.json'),
		AMAZON_LISTINGS_PREVIEW    => array(429, 'unauthorized.json'),
	), $calls);
	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);
	pg_assert_false($result['ok']);
	pg_assert_true($result['retry'], 'a rate limit gives the article back to the queue');

	$call = amazon_listings_call(array(AMAZON_LISTINGS_SEARCH_EAN => array(503, 'unauthorized.json')), $calls);
	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);
	pg_assert_true($result['retry']);
}

// Twenty barcodes can match more than twenty catalogue products: the search
// walks the pages by their token, so a second product of a barcode on the
// next page is still seen and the offer is not guessed.
function test_amazon_create_listings_reads_every_catalogue_page()
{
	$first = amazon_listings_fixture('catalog-search.json');
	$second = $first;
	$first['items'] = array($first['items'][0]);
	$first['pagination'] = array('nextToken' => 'page/2+');
	$second['items'] = array($second['items'][1]);
	$second['items'][0]['identifiers'][0]['identifiers'][] = array('identifierType' => 'EAN', 'identifier' => '4006381333931');
	$paths = array();
	$call = function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use ($first, $second, &$paths) {
		$paths[] = $method . ' ' . $path;

		if ($method !== 'GET') {
			return array('ok' => true, 'status' => 200, 'data' => amazon_listings_fixture('listing-accepted.json'), 'error' => '');
		}

		return array('ok' => true, 'status' => 200, 'data' => (strpos($path, 'pageToken=') !== false) ? $second : $first, 'error' => '');
	};

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);

	pg_assert_true($result['ok']);
	pg_assert_contains('B07N4M94X4, B0CXYZ1234', $result['data']['results']['KOFFER-55-BLAU']['error']);
	pg_assert_same(2, count($paths), 'two pages read, no offer sent');
	pg_assert_contains('&pageToken=page%2F2%2B', $paths[1]);
}

/* --------------------------------------------------------- listing_status */

function test_amazon_listing_status_reads_each_sku()
{
	$calls = array();
	$call = amazon_listings_call(array(
		'GET eu /listings/2021-08-01/items/A2EXAMPLE1SELLER/KOFFER-55-BLAU?marketplaceIds=A1PA6795UKMFR9&includedData=summaries,issues' => array(200, 'listing-item.json'),
		'GET eu /listings/2021-08-01/items/A2EXAMPLE1SELLER/RUCKSACK-20?marketplaceIds=A1PA6795UKMFR9&includedData=summaries,issues' => array(200, 'listing-item-issues.json'),
	), $calls);

	$result = mp_amazon_listing_status(amazon_listings_account(), array('KOFFER-55-BLAU', 'RUCKSACK-20', 'GONE 1', 'KOFFER-55-BLAU', ''), $call);

	pg_assert_true($result['ok']);
	pg_assert_same('approved', $result['data']['listings']['KOFFER-55-BLAU']['state']);
	pg_assert_same('rejected', $result['data']['listings']['RUCKSACK-20']['state']);
	pg_assert_same(array('state' => 'unknown'), $result['data']['listings']['GONE 1'], '404: not there yet');
	pg_assert_same(3, count($calls), 'each SKU once');
	pg_assert_contains('/GONE%201?', $calls[2]['key'], 'the SKU is encoded in the path');

	$call = amazon_listings_call(array(), $calls);
	$failing = function () {
		return array('ok' => false, 'status' => 500, 'data' => array(), 'error' => 'down');
	};
	$result = mp_amazon_listing_status(amazon_listings_account(), array('A'), $failing);
	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);
}

// A token that could not be had between the search and the listing (status
// -1) gives the article back to the queue; it is no verdict on the item.
function test_amazon_create_listings_without_a_token_waits()
{
	$calls = array();
	$call = amazon_listings_call(array(
		AMAZON_LISTINGS_SEARCH_EAN => array(200, 'catalog-search.json'),
		AMAZON_LISTINGS_PREVIEW    => array(-1, 'unauthorized.json'),
	), $calls);

	$result = mp_amazon_create_listings(amazon_listings_account(), array(amazon_listings_item('KOFFER-55-BLAU', '4006381333931')), $call, 1.0);

	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);
}
