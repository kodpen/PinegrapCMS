<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Amazon stock and price sent from the queue (includes/fn/amazon.php
 * and the connector's push_stock_price): one patchListingsItem a SKU with the
 * quantity the seller ships and the price in the marketplace's currency, the
 * pace the answers' rate limits ask for, refusals and what waits.
 *
 * Amazon is never called. The answers in tests/fixtures/amazon/ follow the
 * response shapes of the Selling Partner API documentation (November 2026)
 * and have not been recorded from a live account.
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

function amazon_stock_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/amazon/' . $name), true);
}

// A connector call answering each SKU from $routes (=> array(status,
// fixture, headers)), writing each call into $calls; an unknown SKU is 404.
function amazon_stock_call($routes, &$calls)
{
	return function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use ($routes, &$calls) {
		$calls[] = array('key' => $method . ' ' . $region . ' ' . $path, 'body' => $body);
		$sku = rawurldecode((string) preg_replace('#^/listings/2021-08-01/items/[^/]+/([^?]+)\?.*$#', '$1', $path));

		if (!isset($routes[$sku])) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '', 'headers' => array());
		}

		$status = $routes[$sku][0];

		return array('ok' => ($status >= 200 && $status < 300), 'status' => $status,
			'data' => ($routes[$sku][1] !== null) ? amazon_stock_fixture($routes[$sku][1]) : array(), 'error' => '',
			'headers' => isset($routes[$sku][2]) ? $routes[$sku][2] : array('x-amzn-ratelimit-limit' => '5.0'));
	};
}

function amazon_stock_account($push_price = true, $push_stock = true)
{
	return array('id' => 7, 'provider' => 'amazon', 'push_price' => $push_price, 'push_stock' => $push_stock,
		'credentials' => array('seller_id' => 'A2EXAMPLE1SELLER', 'marketplace' => 'A1PA6795UKMFR9'));
}

function amazon_stock_row($product_id, $sku, $overrides = array())
{
	return $overrides + array(
		'product_id'  => $product_id,
		'remote_code' => $sku,
		'remote_id'   => 'B07N4M94X4',
		'price'       => 3990,
		'price_major' => 39.9,
		'quantity'    => 5,
		'tracked'     => true,
	);
}

function amazon_stock_sleep(&$slept)
{
	return function ($microseconds) use (&$slept) {
		$slept[] = $microseconds;
	};
}

function test_amazon_stock_price_patch_body()
{
	$body = pg_amazon_stock_price_patch('A1PA6795UKMFR9', 'EUR', 43.89, 5);

	pg_assert_same('PRODUCT', $body['productType']);
	pg_assert_same(array('op' => 'replace', 'path' => '/attributes/fulfillment_availability',
		'value' => array(array('fulfillment_channel_code' => 'DEFAULT', 'quantity' => 5))), $body['patches'][0]);
	pg_assert_same(array('op' => 'replace', 'path' => '/attributes/purchasable_offer', 'value' => array(array(
		'marketplace_id' => 'A1PA6795UKMFR9', 'currency' => 'EUR',
		'our_price' => array(array('schedule' => array(array('value_with_tax' => 43.89))))))), $body['patches'][1]);

	pg_assert_same(1, count(pg_amazon_stock_price_patch('A1PA6795UKMFR9', 'EUR', null, -3)['patches']), 'stock only');
	pg_assert_same(0, pg_amazon_stock_price_patch('A1PA6795UKMFR9', 'EUR', null, -3)['patches'][0]['value'][0]['quantity'], 'never below 0');
	pg_assert_same('/attributes/purchasable_offer', pg_amazon_stock_price_patch('A1PA6795UKMFR9', 'EUR', 10, null)['patches'][0]['path'], 'price only');
	pg_assert_same(null, pg_amazon_stock_price_patch('A1PA6795UKMFR9', 'EUR', null, null));
}

function test_amazon_pace_reads_the_rate_limit()
{
	pg_assert_same(array('wait' => 200000, 'stop' => 0), pg_amazon_pace(array('status' => 200, 'headers' => array('x-amzn-ratelimit-limit' => '5.0'))));
	pg_assert_same(array('wait' => 200000, 'stop' => 0), pg_amazon_pace(array('status' => 200)), 'no header: the documented five a second');
	pg_assert_same(array('wait' => 1000000, 'stop' => 0), pg_amazon_pace(array('status' => 200, 'headers' => array('x-amzn-ratelimit-limit' => '1'))));
	pg_assert_same(array('wait' => 0, 'stop' => 179), pg_amazon_pace(array('status' => 200, 'headers' => array('x-amzn-ratelimit-limit' => '0.0056'))), 'a slow limit stops');
	pg_assert_same(array('wait' => 0, 'stop' => 60), pg_amazon_pace(array('status' => 429, 'headers' => array())));
	pg_assert_same(array('wait' => 0, 'stop' => 5), pg_amazon_pace(array('status' => 429, 'headers' => array('retry-after' => '5'))));
}

function test_amazon_push_sends_one_patch_a_sku_paced()
{
	$calls = array();
	$slept = array();
	$routes = array('KOFFER-55-BLAU' => array(200, 'listing-accepted.json'), 'KOFFER-70-ROT' => array(200, 'listing-accepted.json', array('x-amzn-ratelimit-limit' => '2')),
		'KOFFER-90' => array(200, 'listing-accepted.json'));

	$result = mp_amazon_push_stock_price(amazon_stock_account(), array(
		amazon_stock_row(1, 'KOFFER-55-BLAU'),
		amazon_stock_row(2, 'KOFFER-70-ROT', array('tracked' => false, 'quantity' => 0)),
		amazon_stock_row(3, 'KOFFER-90', array('quantity' => -2)),
	), amazon_stock_call($routes, $calls), 1.1, amazon_stock_sleep($slept), 30);

	pg_assert_true($result['ok']);
	pg_assert_same(array(1, 2, 3), $result['data']['pushed']);
	pg_assert_same(array(), $result['data']['refused']);
	pg_assert_same(3, count($calls));
	pg_assert_same('PATCH eu /listings/2021-08-01/items/A2EXAMPLE1SELLER/KOFFER-55-BLAU?marketplaceIds=A1PA6795UKMFR9&includedData=issues', $calls[0]['key']);
	pg_assert_same(43.89, $calls[0]['body']['patches'][1]['value'][0]['our_price'][0]['schedule'][0]['value_with_tax'], '39.90 x 1.1 to the cent');
	pg_assert_same(1, count($calls[1]['body']['patches']), 'untracked: price only');
	pg_assert_same(0, $calls[2]['body']['patches'][0]['value'][0]['quantity']);
	pg_assert_same(array(200000, 500000), $slept, 'each call spaced by the answer before it');
}

function test_amazon_push_refusals_and_skips()
{
	$calls = array();
	$slept = array();
	$routes = array('INVALID-1' => array(400, 'listing-preview-invalid.json'), 'PLAIN-400' => array(400, 'unauthorized.json'));

	$result = mp_amazon_push_stock_price(amazon_stock_account(), array(
		amazon_stock_row(1, 'INVALID-1'),
		amazon_stock_row(2, 'PLAIN-400'),
		amazon_stock_row(3, 'GONE'),
		amazon_stock_row(4, 'NOPRICE', array('price_major' => 0)),
		amazon_stock_row(5, ''),
	), amazon_stock_call($routes, $calls), 1.0, amazon_stock_sleep($slept), 30);

	pg_assert_true($result['ok']);
	pg_assert_same(array(), $result['data']['pushed']);
	pg_assert_true(strpos($result['data']['refused'][1], 'not approved to sell this brand') !== false, 'the issues are the verdict');
	pg_assert_true(strpos($result['data']['refused'][2], 'Amazon') === 0);
	pg_assert_same('GONE is not listed on Amazon yet.', $result['data']['refused'][3]);
	pg_assert_same('NOPRICE has no price.', $result['data']['refused'][4]);
	pg_assert_same('5 is not listed on Amazon yet.', $result['data']['refused'][5]);
	pg_assert_same(3, count($calls), 'refused before a call: no price, no SKU');

	$calls = array();
	$stock_only = mp_amazon_push_stock_price(amazon_stock_account(false, true), array(amazon_stock_row(1, 'A', array('tracked' => false))),
		amazon_stock_call(array(), $calls), null, amazon_stock_sleep($slept), 30);
	pg_assert_same(array(), $stock_only['data']['pushed'], 'untracked stock, no prices: nothing to send');
	pg_assert_same(0, count($calls));

	pg_assert_same('', mp_amazon_push_stock_price(amazon_stock_account(false, false), array(amazon_stock_row(1, 'A')))['data']['task_id']);

	$no_rate = mp_amazon_push_stock_price(amazon_stock_account(), array(amazon_stock_row(1, 'A')), amazon_stock_call(array(), $calls), 0, amazon_stock_sleep($slept), 30);
	pg_assert_false($no_rate['ok'], 'no rate refuses the batch');
}

function test_amazon_push_defers_after_a_rate_limit()
{
	$calls = array();
	$slept = array();
	$routes = array('A' => array(200, 'listing-accepted.json'), 'B' => array(429, 'quota-exceeded.json', array()), 'C' => array(200, 'listing-accepted.json'));

	$result = mp_amazon_push_stock_price(amazon_stock_account(), array(amazon_stock_row(1, 'A'), amazon_stock_row(2, 'B'), amazon_stock_row(3, 'C')),
		amazon_stock_call($routes, $calls), 1.0, amazon_stock_sleep($slept), 30);

	pg_assert_true($result['ok']);
	pg_assert_same(array(1), $result['data']['pushed']);
	pg_assert_same(array(2, 3), $result['data']['deferred']);
	pg_assert_same(60, $result['data']['retry_after']);
	pg_assert_same(2, count($calls), 'no call after the 429');

	$calls = array();
	$all = mp_amazon_push_stock_price(amazon_stock_account(), array(amazon_stock_row(2, 'B')), amazon_stock_call($routes, $calls), 1.0, amazon_stock_sleep($slept), 30);
	pg_assert_false($all['ok'], 'nothing through, nothing refused: the batch fails');
	pg_assert_true($all['retry']);
	pg_assert_same(60, $all['data']['retry_after']);

	$calls = array();
	$late = mp_amazon_push_stock_price(amazon_stock_account(), array(amazon_stock_row(1, 'A')), amazon_stock_call($routes, $calls), 1.0, amazon_stock_sleep($slept), 0);
	pg_assert_same(array(1), $late['data']['deferred'], 'past the budget: waits');
	pg_assert_same(0, count($calls));
}

function test_amazon_push_without_a_connection_waits()
{
	$calls = array();
	$slept = array();
	$call = function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use (&$calls) {
		$calls[] = $path;

		return array('ok' => false, 'status' => -1, 'data' => array(), 'error' => 'Connect an Amazon account on Connections first.', 'headers' => array());
	};

	$result = mp_amazon_push_stock_price(amazon_stock_account(), array(amazon_stock_row(1, 'A'), amazon_stock_row(2, 'B')),
		$call, 1.0, amazon_stock_sleep($slept), 30);

	pg_assert_false($result['ok'], 'no connection or no token fails the batch, never each SKU');
	pg_assert_true($result['retry']);
	pg_assert_same(30, $result['data']['retry_after']);
	pg_assert_same(1, count($calls), 'no call after the first one without a token');
}
