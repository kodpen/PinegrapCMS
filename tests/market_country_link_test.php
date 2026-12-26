<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the link that names the country a page is priced for
 * (includes/fn/markets_site.php): the country a market's feed links with, the
 * address it is written into and taken out of, and what the page accepts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function market_country_link_test_markets()
{
	return array(
		7 => array('id' => 7, 'currency_code' => 'EUR', 'rounding' => 'end99', 'countries' => array('FR', 'DE', 'AT')),
		9 => array('id' => 9, 'currency_code' => 'GBP', 'rounding' => 'none', 'countries' => array('GB')),
	);
}

function market_country_link_test_item($market)
{
	return pg_product_feed_item(
		array(
			'id' => '12', 'name' => 'CHR-01', 'title' => '', 'short_description' => 'Chair',
			'full_description' => '', 'meta_description' => '', 'price' => '10010',
			'image_name' => 'chair.jpg', 'address_name' => 'chair', 'selection_type' => 'quantity',
			'recurring' => '0', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0',
			'gtin' => '', 'brand' => 'Kodpen', 'mpn' => '', 'google_product_category' => '',
		),
		array(),
		array('base_url' => 'https://shop.example/', 'detail_page' => 'product', 'currency' => 'USD', 'default_brand' => '', 'market' => $market)
	);
}

// The shop's own country where the market holds it, else the market's first
// by name, as the Markets screen lists them.
function test_market_country_link_country()
{
	$names = array('DE' => 'Germany', 'FR' => 'France', 'AT' => 'Austria', 'GB' => 'United Kingdom', 'US' => 'United States');
	$markets = market_country_link_test_markets();

	pg_assert_same('DE', pg_market_link_country($markets[7], 'DE', $names), 'the shop is in Germany');
	pg_assert_same('DE', pg_market_link_country($markets[7], ' de ', $names));
	pg_assert_same('AT', pg_market_link_country($markets[7], 'US', $names), 'a shop in the United States: the first by name');
	pg_assert_same('AT', pg_market_link_country($markets[7], '', $names), 'no country of its own');
	pg_assert_same('GB', pg_market_link_country($markets[9], 'US', $names));
	pg_assert_same('', pg_market_link_country(array('countries' => array()), 'US', $names), 'a market with no country names none');
}

// A feed's link names the country; one in the base currency stays plain.
function test_market_country_link_feed_item()
{
	$market = array('id' => 7, 'currency' => 'EUR', 'rate' => 0.9, 'rounding' => 'none', 'step' => 1);

	pg_assert_same('https://shop.example/product/chair', market_country_link_test_item(null)['url'], 'the base currency');
	pg_assert_same('https://shop.example/product/chair?pg_country=DE', market_country_link_test_item($market + array('country' => 'DE'))['url']);
	pg_assert_same('https://shop.example/product/chair', market_country_link_test_item($market + array('country' => ''))['url'], 'no country to name');

	// Every format writes the item's own link.
	$item = market_country_link_test_item($market + array('country' => 'DE'));
	$row = pg_product_feed_openai_row($item, array('name' => 'Shop', 'url' => 'https://shop.example/', 'privacy_policy' => '', 'terms' => ''));
	pg_assert_same('https://shop.example/product/chair?pg_country=DE', $row['url'], 'OpenAI');
	pg_assert_same('https://shop.example/product/chair?pg_country=DE', pg_product_feed_google_row($item)['link'], 'Google');
}

function test_market_country_link_address()
{
	pg_assert_same('/chair?pg_country=DE', pg_market_link_url('/chair', 'DE'));
	pg_assert_same('/chair?size=2&pg_country=DE#top', pg_market_link_url('/chair?size=2#top', 'DE'), 'a query and a fragment');
	pg_assert_same('/chair?size=2&pg_country=DE', pg_market_link_url('/chair?pg_country=FR&size=2', 'DE'), 'named once');
	pg_assert_same('/chair?size=2&pg_country=DE', pg_market_link_url('/chair?size=2', 'DE'));
	pg_assert_same('/chair', pg_market_link_url('/chair', ''));

	pg_assert_same('/chair', pg_market_link_strip('/chair?pg_country=DE'));
	pg_assert_same('/chair?a=1&b=%C3%A7', pg_market_link_strip('/chair?a=1&pg_country=DE&b=%C3%A7'), 'the rest as it came');
	pg_assert_same('/chair', pg_market_link_strip('/chair?pg_country[]=DE&pg%5Fcountry=x&pg_country'), 'an array, an encoded name, no value');
	pg_assert_same('/chair?country=DE&pg_country2=1', pg_market_link_strip('/chair?country=DE&pg_country2=1'), 'other names stay');
	pg_assert_same('/chair?', pg_market_link_strip('/chair?'));
}

// Only what the country list offers, and never over a choice or a cart.
function test_market_country_link_read()
{
	$markets = market_country_link_test_markets();
	$empty = function () {
		return false;
	};
	$filled = function () {
		return true;
	};

	pg_assert_same('DE', pg_market_link_read('DE', array(), $markets, $empty));
	pg_assert_same('DE', pg_market_link_read('de', array('order_id' => 5), $markets, $empty), 'lower case, a cart with nothing in it');

	pg_assert_same('', pg_market_link_read('TR', array(), $markets, $empty), 'a country in no market');
	pg_assert_same('', pg_market_link_read('GB', array(), array(7 => $markets[7]), $empty), 'its market is switched off');
	pg_assert_same('', pg_market_link_read('DE', array(), array(), $empty), 'a site without markets');

	pg_assert_same('', pg_market_link_read('DE', array('market_country' => 'GB'), $markets, $empty), 'another country was chosen');
	pg_assert_same('', pg_market_link_read('DE', array('market_country' => ''), $markets, $empty), 'other countries was chosen');
	pg_assert_same('', pg_market_link_read('DE', array('order_id' => 5), $markets, $filled), 'the cart holds something');

	foreach (array(array('DE'), null, '', ' DE', "DE\n", 'DEU', 'Germany', '1', str_repeat('DE', 50000)) as $value) {
		pg_assert_same('', pg_market_link_read($value, array(), $markets, $empty));
	}
}

function test_market_country_link_wiring()
{
	$init = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/init.php');
	$take = strpos($init, 'pg_market_link_take()');
	pg_assert_true(($take !== false) && ($take < strpos($init, 'pg_market_visitor()')), 'taken before the visitor\'s market is worked out');

	$update = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_market.php');
	pg_assert_contains('pg_market_choose(', $update, 'the list and the link keep the choice through one function');

	$feeds = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');
	pg_assert_contains('pg_market_link_country_of(', $feeds, 'the feed asks for the country its links name');
}
