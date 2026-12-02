<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for TikTok Shop stock and price through the queue (push_stock_price
 * of includes/api/outbound/connectors/tiktok_shop.php and its pure parts in
 * includes/fn/tiktok_shop.php): the SKUs looked up by seller SKU, one
 * Update Inventory and one Update Price a product, the price in the shop's
 * currency, what a product's status lets through, per-SKU refusals, and the
 * pace a throttled answer sets.
 *
 * TikTok is never called. The answers in tests/fixtures/tiktok_shop/ follow
 * the examples of TikTok Shop's Partner API documentation (December 2026)
 * and have not been recorded from a live shop.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');

function tiktok_stock_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/tiktok_shop/' . $name), true);
}

// A call answering each "METHOD path" from $routes (=> array(status,
// fixture, headers)), writing each call into $calls; an unknown one is 404.
// Search Products answers products-search.json unless routed otherwise.
function tiktok_stock_call($routes, &$calls)
{
	$routes += array('POST /product/202502/products/search' => array(200, 'products-search.json'));

	return function ($method, $path, $query = array(), $body = null, $options = array()) use ($routes, &$calls) {
		$key = $method . ' ' . $path;
		$calls[] = array('key' => $key, 'query' => $query, 'body' => $body);

		if (!isset($routes[$key])) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '', 'headers' => array());
		}

		$status = $routes[$key][0];
		$data = tiktok_stock_fixture($routes[$key][1]);

		return array('ok' => ($status === 200) && ((int) $data['code'] === 0), 'status' => $status, 'data' => $data, 'error' => '',
			'headers' => isset($routes[$key][2]) ? $routes[$key][2] : array());
	};
}

function tiktok_stock_account($push_price = true, $push_stock = true)
{
	return array('id' => 3, 'provider' => 'tiktok_shop', 'push_price' => $push_price, 'push_stock' => $push_stock,
		'credentials' => array('shop' => 'GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', 'warehouse' => '7068517275539719942'));
}

function tiktok_stock_row($product_id, $code, $overrides = array())
{
	return $overrides + array(
		'product_id'  => $product_id,
		'remote_code' => $code,
		'remote_id'   => '',
		'price'       => 420,
		'price_major' => 4.2,
		'quantity'    => 7,
		'tracked'     => true,
	);
}

function tiktok_stock_keys($calls)
{
	$keys = array();

	foreach ($calls as $call) {
		$keys[] = $call['key'];
	}

	return $keys;
}

function test_tiktok_shop_sku_index_and_update_scope()
{
	$index = pg_tiktok_shop_sku_index(tiktok_stock_fixture('products-search.json')['data']);

	pg_assert_same(array('product_id' => '1729592969712207008', 'sku_id' => '1729592969712207013', 'status' => 'ACTIVATE'), $index['SOCK-BLUE-M']);
	pg_assert_same('FAILED', $index['SCARF-01']['status']);
	pg_assert_same(4, count($index));
	pg_assert_same(array(), pg_tiktok_shop_sku_index(array('products' => array(array('id' => '9', 'status' => 'DELETED',
		'skus' => array(array('id' => '1', 'seller_sku' => 'X')))))), 'a deleted product is left out');

	pg_assert_same('all', pg_tiktok_shop_update_scope('ACTIVATE'));
	pg_assert_same('stock', pg_tiktok_shop_update_scope('PENDING'));
	pg_assert_same('stock', pg_tiktok_shop_update_scope('SELLER_DEACTIVATED'));
	pg_assert_same('', pg_tiktok_shop_update_scope('PLATFORM_DEACTIVATED'));
	pg_assert_same('', pg_tiktok_shop_update_scope('FREEZE'));
}

function test_tiktok_shop_inventory_and_price_bodies()
{
	pg_assert_same(array('skus' => array(
		array('id' => '11', 'inventory' => array(array('warehouse_id' => 'W1', 'quantity' => 999999))),
		array('id' => '12', 'inventory' => array(array('warehouse_id' => 'W1', 'quantity' => 0))),
	)), pg_tiktok_shop_inventory_body(array('11' => 1500000, '12' => -3), 'W1'), 'held to 0..999,999');

	pg_assert_same(array('skus' => array(array('id' => '11', 'price' => array('amount' => '4.20', 'currency' => 'GBP')))),
		pg_tiktok_shop_price_body(array('11' => '4.20'), 'GBP'));

	pg_assert_same(array('1729592969712207013' => 'TikTok Shop: 12052097 The warehouse does not exist'),
		pg_tiktok_shop_inventory_errors(tiktok_stock_fixture('inventory-update-errors.json')['data']));
	pg_assert_same(array(), pg_tiktok_shop_inventory_errors(array()));
}

function test_tiktok_shop_pace_reads_a_throttled_answer()
{
	pg_assert_same(array('wait' => 1000000, 'stop' => 0), pg_tiktok_shop_pace(array('status' => 200, 'data' => array('code' => 0)), 0));
	pg_assert_same(array('wait' => 0, 'stop' => 60), pg_tiktok_shop_pace(array('status' => 200, 'data' => tiktok_stock_fixture('error-rate-limit.json')), 0), 'code 36009002 without Retry-After');
	pg_assert_same(array('wait' => 0, 'stop' => 7), pg_tiktok_shop_pace(array('status' => 429, 'headers' => array('retry-after' => '7')), 0));

	$now = 1764590400;
	pg_assert_same(array('wait' => 0, 'stop' => 90), pg_tiktok_shop_pace(array('status' => 429, 'headers' => array('retry-after' => gmdate('D, d M Y H:i:s', $now + 90) . ' GMT')), $now), 'an HTTP date');
	pg_assert_same(array('wait' => 0, 'stop' => 3600), pg_tiktok_shop_pace(array('status' => 429, 'headers' => array('retry-after' => '86400')), 0), 'capped at an hour');
}

function test_tiktok_shop_push_sends_one_inventory_and_one_price_call_a_product()
{
	$calls = array();
	$slept = array();
	$base = '/product/202309/products/1729592969712207008';

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(
		tiktok_stock_row(1, 'SOCK-RED-M'),
		tiktok_stock_row(2, 'SOCK-BLUE-M', array('quantity' => 1500000, 'price_major' => 3850)),
	), tiktok_stock_call(array(
		'POST ' . $base . '/inventory/update' => array(200, 'inventory-update.json'),
		'POST ' . $base . '/prices/update'    => array(200, 'price-update.json'),
	), $calls), pg_tiktok_shop_market_rate(48.125), function ($us) use (&$slept) {
		$slept[] = $us;
	}, 60);

	pg_assert_true($result['ok']);
	pg_assert_same(array(1, 2), $result['data']['pushed']);
	pg_assert_same(array(), $result['data']['refused']);
	pg_assert_same(array('POST /product/202502/products/search', 'POST ' . $base . '/inventory/update', 'POST ' . $base . '/prices/update'), tiktok_stock_keys($calls));
	pg_assert_same(array('seller_skus' => array('SOCK-RED-M', 'SOCK-BLUE-M')), $calls[0]['body']);
	pg_assert_same(array('shop_cipher' => 'GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3'), $calls[1]['query']);
	pg_assert_same(array(
		array('id' => '1729592969712207012', 'inventory' => array(array('warehouse_id' => '7068517275539719942', 'quantity' => 7))),
		array('id' => '1729592969712207013', 'inventory' => array(array('warehouse_id' => '7068517275539719942', 'quantity' => 999999))),
	), $calls[1]['body']['skus']);
	pg_assert_same(array(
		array('id' => '1729592969712207012', 'price' => array('amount' => '0.09', 'currency' => 'GBP')),
		array('id' => '1729592969712207013', 'price' => array('amount' => '80.00', 'currency' => 'GBP')),
	), $calls[2]['body']['skus'], 'the stored rate turned round, as listings');
	pg_assert_same(array(1000000, 1000000), $slept, 'a second between writes');
}

function test_tiktok_shop_push_reads_every_search_page()
{
	$calls = array();
	$slept = array();
	$base = '/product/202309/products/1729592969712207008';
	$inner = tiktok_stock_call(array(
		'POST ' . $base . '/inventory/update' => array(200, 'inventory-update.json'),
		'POST ' . $base . '/prices/update'    => array(200, 'price-update.json'),
	), $calls);

	// Page 1 holds a deleted product with the codes; the live one is on
	// page 2, behind the next page token.
	$call = function ($method, $path, $query = array(), $body = null, $options = array()) use ($inner, &$calls) {
		if (($method . ' ' . $path) !== 'POST /product/202502/products/search') {
			return call_user_func($inner, $method, $path, $query, $body, $options);
		}

		$calls[] = array('key' => $method . ' ' . $path, 'query' => $query, 'body' => $body);
		$name = (isset($query['page_token']) && ($query['page_token'] === 'b2Zmc2V0PTE=')) ? 'products-search.json' : 'products-search-page-1.json';

		return array('ok' => true, 'status' => 200, 'data' => tiktok_stock_fixture($name), 'error' => '', 'headers' => array());
	};

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(
		tiktok_stock_row(1, 'SOCK-RED-M'),
		tiktok_stock_row(2, 'SOCK-BLUE-M'),
	), $call, 1, function ($us) use (&$slept) {
		$slept[] = $us;
	}, 60);

	pg_assert_true($result['ok']);
	pg_assert_same(array(1, 2), $result['data']['pushed'], 'not refused as unlisted');
	pg_assert_same(array(), $result['data']['refused']);
	pg_assert_same(array('POST /product/202502/products/search', 'POST /product/202502/products/search', 'POST ' . $base . '/inventory/update', 'POST ' . $base . '/prices/update'), tiktok_stock_keys($calls));
	pg_assert_same('b2Zmc2V0PTE=', $calls[1]['query']['page_token']);
	pg_assert_same(array(1000000, 1000000, 1000000), $slept, 'a second between pages as between writes');
}

function test_tiktok_shop_push_refuses_skus_inventory_names()
{
	$calls = array();
	$base = '/product/202309/products/1729592969712207008';

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(false, true), array(
		tiktok_stock_row(1, 'SOCK-RED-M'),
		tiktok_stock_row(2, 'SOCK-BLUE-M'),
		tiktok_stock_row(3, 'SOCK-GREEN-M', array('tracked' => false)),
	), tiktok_stock_call(array(
		'POST ' . $base . '/inventory/update' => array(200, 'inventory-update-errors.json'),
	), $calls), null, function () {}, 60);

	pg_assert_same(array(1), $result['data']['pushed']);
	pg_assert_same(array(2 => 'TikTok Shop: 12052097 The warehouse does not exist'), $result['data']['refused']);
	pg_assert_same(2, count($calls), 'untracked stock with no prices sends nothing; no price call');
}

function test_tiktok_shop_push_keeps_to_what_a_status_lets_through()
{
	$calls = array();

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(
		tiktok_stock_row(4, 'SCARF-01'),
		tiktok_stock_row(5, 'HAT-01', array('tracked' => false)),
		tiktok_stock_row(6, 'GONE-01'),
		tiktok_stock_row(7, ''),
		tiktok_stock_row(8, 'SOCK-RED-M', array('price_major' => 0)),
	), tiktok_stock_call(array(
		'POST /product/202309/products/1729592969712207100/inventory/update' => array(200, 'inventory-update.json'),
	), $calls), 1, function () {}, 60);

	pg_assert_same(array(), $result['data']['pushed']);
	pg_assert_contains('stock of SCARF-01 was sent', $result['data']['refused'][4], 'stock goes during the audit, the price waits');
	pg_assert_contains('price of HAT-01 is sent once', $result['data']['refused'][5]);
	pg_assert_contains('GONE-01 is not listed on TikTok Shop yet', $result['data']['refused'][6]);
	pg_assert_contains('7 is not listed on TikTok Shop yet', $result['data']['refused'][7]);
	pg_assert_contains('SOCK-RED-M has no price', $result['data']['refused'][8]);
	pg_assert_same(array('POST /product/202502/products/search', 'POST /product/202309/products/1729592969712207100/inventory/update'), tiktok_stock_keys($calls));
	pg_assert_same(array('SCARF-01', 'HAT-01', 'GONE-01'), $calls[0]['body']['seller_skus']);
}

function test_tiktok_shop_push_refuses_a_locked_price()
{
	$calls = array();
	$base = '/product/202309/products/1729592969712207008';

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(tiktok_stock_row(1, 'SOCK-RED-M')), tiktok_stock_call(array(
		'POST ' . $base . '/inventory/update' => array(200, 'inventory-update.json'),
		'POST ' . $base . '/prices/update'    => array(200, 'error-price-locked.json'),
	), $calls), 1, function () {}, 60);

	pg_assert_same(array(), $result['data']['pushed']);
	pg_assert_same(array(1 => 'TikTok Shop: 12052038 Product price locked due to ongoing promotion.'), $result['data']['refused']);
}

function test_tiktok_shop_push_defers_the_rest_when_throttled()
{
	$calls = array();

	// The socks go first; the scarf's call is throttled and the hat waits.
	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(false, true), array(
		tiktok_stock_row(1, 'SOCK-RED-M'),
		tiktok_stock_row(4, 'SCARF-01'),
		tiktok_stock_row(5, 'HAT-01'),
	), tiktok_stock_call(array(
		'POST /product/202309/products/1729592969712207008/inventory/update' => array(200, 'inventory-update.json'),
		'POST /product/202309/products/1729592969712207100/inventory/update' => array(429, 'error-rate-limit.json', array('retry-after' => '12')),
	), $calls), null, function () {}, 60);

	pg_assert_true($result['ok']);
	pg_assert_same(array(1), $result['data']['pushed']);
	pg_assert_same(array(4, 5), $result['data']['deferred']);
	pg_assert_same(12, $result['data']['retry_after']);
	pg_assert_same(3, count($calls), 'nothing called after the limit');

	// Nothing through at all: the batch fails as retryable.
	$calls = array();
	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(false, true), array(tiktok_stock_row(4, 'SCARF-01')), tiktok_stock_call(array(
		'POST /product/202309/products/1729592969712207100/inventory/update' => array(200, 'error-rate-limit.json'),
	), $calls), null, function () {}, 60);

	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);
	pg_assert_same(60, $result['data']['retry_after']);

	// A throttled look-up sends nothing.
	$calls = array();
	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(tiktok_stock_row(1, 'SOCK-RED-M')), tiktok_stock_call(array(
		'POST /product/202502/products/search' => array(429, 'error-rate-limit.json', array('retry-after' => '5')),
	), $calls), 1, function () {}, 60);

	pg_assert_true($result['retry']);
	pg_assert_same(5, $result['data']['retry_after']);
	pg_assert_same(1, count($calls));
}

function test_tiktok_shop_push_defers_past_the_budget_and_refuses_the_batch()
{
	$calls = array();

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(tiktok_stock_row(1, 'SOCK-RED-M')), tiktok_stock_call(array(), $calls), 1, function () {}, 0);

	pg_assert_same(array(1), $result['data']['deferred']);
	pg_assert_same(1, count($calls), 'only the look-up');

	$result = mp_tiktok_shop_push_stock_price(tiktok_stock_account(), array(tiktok_stock_row(1, 'SOCK-RED-M')), tiktok_stock_call(array(), $calls), 0, function () {}, 60);
	pg_assert_false($result['ok']);
	pg_assert_contains('no exchange rate', $result['error']);

	$account = tiktok_stock_account();
	$account['credentials']['warehouse'] = '';
	pg_assert_false(mp_tiktok_shop_push_stock_price($account, array(tiktok_stock_row(1, 'SOCK-RED-M')), tiktok_stock_call(array(), $calls), 1)['ok']);

	pg_assert_same(array('task_id' => ''), mp_tiktok_shop_push_stock_price(tiktok_stock_account(false, false), array(tiktok_stock_row(1, 'SOCK-RED-M')))['data']);
}
