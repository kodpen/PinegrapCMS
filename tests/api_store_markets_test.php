<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the read of the shop's markets over the external API
 * (includes/api/resources/store_markets.php): its route row, the shape a
 * market is told in, a shop in Canada selling to the US, the EU and Japan,
 * the ids the product routes' market_prices accept, and the missing write.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store_markets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/product_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');

// The markets of a shop in Canada, as pg_market_list() gives them: Japan is
// first in the list's order and switched off.
function api_store_markets_test_markets()
{
	return array(
		9 => array('id' => 9, 'name' => 'Japan', 'currency_code' => 'JPY', 'rounding' => 'whole', 'enabled' => 0, 'sort_order' => 1, 'countries' => array(30)),
		4 => array('id' => 4, 'name' => 'European Union', 'currency_code' => 'EUR', 'rounding' => 'end99', 'enabled' => 1, 'sort_order' => 2, 'countries' => array(21, 20)),
		7 => array('id' => 7, 'name' => 'United States', 'currency_code' => 'USD', 'rounding' => 'none', 'enabled' => 1, 'sort_order' => 3, 'countries' => array(10)),
	);
}

function api_store_markets_test_countries()
{
	return array(
		array('id' => '21', 'code' => 'FR', 'name' => 'France'),
		array('id' => '20', 'code' => 'DE', 'name' => 'Germany'),
		array('id' => '30', 'code' => 'JP', 'name' => 'Japan'),
		array('id' => '10', 'code' => 'US', 'name' => 'United States'),
	);
}

function test_api_store_markets_is_one_read_and_no_write()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['path'], '/store/markets') === 0) {
			$routes[] = $route;
		}
	}

	pg_assert_same(1, count($routes), 'the markets have the read alone');
	pg_assert_same('store.markets', $routes[0]['id']);
	pg_assert_same('GET', $routes[0]['method']);
	pg_assert_same('orders:read', $routes[0]['scope'], 'under the scope of the countries and currencies');
	pg_assert_same(array('list' => 'StoreMarket'), $routes[0]['returns']);
	pg_assert_true(function_exists($routes[0]['handler']), $routes[0]['handler'] . '() exists');
	pg_assert_true(isset(api_openapi_objects()['StoreMarket']), 'the answer is declared');
}

function test_api_store_markets_tells_each_market_in_the_lists_order()
{
	$out = api_store_markets_rows(api_store_markets_test_markets(), api_store_markets_test_countries());

	pg_assert_same(array('Japan', 'European Union', 'United States'), array_column($out, 'name'));
	pg_assert_same(array(
		'id'        => 9,
		'name'      => 'Japan',
		'currency'  => 'JPY',
		'rounding'  => 'whole',
		'enabled'   => false,
		'countries' => array(array('id' => 30, 'code' => 'JP', 'name' => 'Japan')),
	), $out[0], 'a switched-off market is listed too');
	pg_assert_same(array('FR', 'DE'), array_column($out[1]['countries'], 'code'), 'countries by name');
	pg_assert_same(array_keys(api_store_market_schema()), array_keys($out[0]), 'the declared fields are the told ones');
	pg_assert_same(array(), api_store_markets_rows(array(), array()), 'no market is an empty list');
}

function test_api_store_markets_leaves_out_a_country_that_is_gone()
{
	$markets = api_store_markets_test_markets();
	$markets[4]['countries'][] = 999;
	$out = api_store_markets_rows($markets, api_store_markets_test_countries());

	pg_assert_same(2, count($out[1]['countries']));
}

// Every id the read lists is accepted, switched off or not, and no other is.
function test_api_store_markets_lists_every_id_market_prices_accepts()
{
	$markets = api_store_markets_test_markets();
	$listed = array_column(api_store_markets_rows($markets, api_store_markets_test_countries()), 'id');
	$accepted = array();

	foreach (range(1, 12) as $id) {
		$read = api_product_market_prices_read(array($id => 1500), array(), $markets);

		if (isset($read['prices'])) {
			$accepted[] = $id;
		}
	}

	sort($listed);
	pg_assert_same($listed, $accepted);

	// Yen has no decimals: 15.50 is refused for it, taken for the euro.
	pg_assert_false(isset(api_product_market_prices_read(array(9 => 1550), array(), $markets)['prices']));
	pg_assert_true(isset(api_product_market_prices_read(array(4 => 1550), array(), $markets)['prices']));

	// Both sides start from the same rows.
	foreach (array('includes/api/resources/store_markets.php', 'includes/api/product_fields.php') as $file) {
		pg_assert_contains('pg_market_list()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_api_store_markets_is_named_where_market_prices_is_explained()
{
	$seen = 0;

	foreach (api_schema() as $route) {
		if (!in_array($route['id'], array('products.create', 'products.update'), true)) {
			continue;
		}

		$seen++;
		pg_assert_contains('store_markets', $route['mcp_brief']['market_prices'], $route['id'] . ' tool');

		foreach ($route['params'] as $param) {
			if ($param['name'] === 'market_prices') {
				pg_assert_contains('GET /store/markets', $param['description'], $route['id'] . ' parameter');
			}
		}
	}

	pg_assert_same(2, $seen);
}

function test_api_store_markets_is_read_by_pinegrap_ai()
{
	$kinds = ws_ai_reads_catalogue();

	pg_assert_same('store.markets', $kinds['markets']['list'] ?? '');
	pg_assert_same('orders:read', $kinds['markets']['scope']);
	pg_assert_true(in_array('store.markets', ws_ai_reads_unpaged(), true), 'the list takes no limit');
}
