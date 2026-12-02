<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for TikTok Shop listings (create_listings and listing_status of
 * includes/api/outbound/connectors/tiktok_shop.php and their pure parts in
 * includes/fn/tiktok_shop.php): what is refused before any call, the
 * pictures uploaded as files, the product with its SKUs, the price in the
 * shop's currency, the package weight, an earlier product edited, and the
 * audit's outcome read back.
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

function tiktok_listings_test_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/tiktok_shop/' . $name), true);
}

// A call answering each "METHOD path" from $routes (=> array(status,
// fixture)) and writing each call, with its query, body and options, into
// $calls; an unknown one is 404.
function tiktok_listings_test_call($routes, &$calls)
{
	return function ($method, $path, $query = array(), $body = null, $options = array()) use ($routes, &$calls) {
		$key = $method . ' ' . $path;
		$calls[] = array('key' => $key, 'query' => $query, 'body' => $body, 'options' => $options);

		if (!isset($routes[$key])) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '');
		}

		$status = $routes[$key][0];
		$data = tiktok_listings_test_fixture($routes[$key][1]);

		return array('ok' => ($status === 200) && ((int) $data['code'] === 0), 'status' => $status, 'data' => $data, 'error' => '');
	};
}

function tiktok_listings_test_account($warehouse = '7068517275539719942')
{
	return array('id' => 1, 'provider' => 'tiktok_shop', 'credentials' => array(
		'shop'      => 'GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3',
		'warehouse' => $warehouse,
	));
}

function tiktok_listings_test_item($code, $colour_id, $quantity, $weight = 0.25)
{
	return array(
		'product_id'  => crc32($code),
		'code'        => $code,
		'group_title' => 'Short Boat Invisible Socks',
		'title'       => 'Socks ' . $code,
		'description' => '<p>Breathable cotton.</p>',
		'category_id' => '600001',
		'price_major' => 99,
		'quantity'    => $quantity,
		'weight'      => $weight,
		'images'      => array('https://shop.example/a.jpg', 'https://shop.example/' . $code . '.png'),
		'attributes'  => array(
			array('id' => '100089', 'value_id' => $colour_id, 'custom_value' => ''),
			array('id' => '100392', 'value_id' => '', 'custom_value' => 'Cotton'),
		),
	);
}

function tiktok_listings_test_read($url)
{
	return (substr($url, -4) === '.png') ? "\x89PNG\r\n\x1A\n" . 'png' : "\xFF\xD8\xFF" . 'jpeg';
}

function tiktok_listings_test_sales()
{
	return array('100089' => true);
}

/* ------------------------------------------------------------ pure parts */

function test_tiktok_shop_price_turns_the_stored_rate_round()
{
	// 3,850 TRY in a GBP shop, the table keeping 48.125 TRY a pound.
	pg_assert_same('80.00', pg_tiktok_shop_price(3850, pg_tiktok_shop_market_rate(48.125), 'GBP'));
	pg_assert_same('4.20', pg_tiktok_shop_price(4.2, 1, 'GBP'));
	pg_assert_same('0.71', pg_tiktok_shop_price(24.5, 0.029, 'EUR'), '2450 x 0.029 = 71.05 cents, rounded');
	pg_assert_same('1850', pg_tiktok_shop_price(12.34, 149.9, 'JPY'), 'no decimals in yen: 1849.77 rounded');
	pg_assert_same('', pg_tiktok_shop_price(0, 1, 'GBP'), 'no price');
	pg_assert_same('', pg_tiktok_shop_price(10, null, 'GBP'), 'no rate');
	pg_assert_same(null, pg_tiktok_shop_market_rate(0));
}

function test_tiktok_shop_weight_is_sent_in_kilograms()
{
	pg_assert_same('0.454', pg_tiktok_shop_weight_kg(1));
	pg_assert_same('0.113', pg_tiktok_shop_weight_kg(0.25));
	pg_assert_same('2.268', pg_tiktok_shop_weight_kg(5));
	pg_assert_same('0.001', pg_tiktok_shop_weight_kg(0.0001), 'never zero, which TikTok refuses');
	pg_assert_same('', pg_tiktok_shop_weight_kg(0));
	pg_assert_same('', pg_tiktok_shop_weight_kg(null));
}

function test_tiktok_shop_seller_sku_and_title_follow_the_market()
{
	pg_assert_same('', pg_tiktok_shop_sku_problem('SOCK-RED-M', 'GB'));
	pg_assert_true(pg_tiktok_shop_sku_problem('SOCK RED', 'GB') !== '', 'a space outside the EU');
	pg_assert_same('', pg_tiktok_shop_sku_problem('SOCK RED', 'DE'), 'a space inside the EU');
	pg_assert_true(pg_tiktok_shop_sku_problem('SOCK', 'DE') !== '', 'under 6 in the EU');
	pg_assert_true(pg_tiktok_shop_sku_problem('SOCK!RED', 'FR') !== '', 'a character the EU refuses');
	pg_assert_true(pg_tiktok_shop_sku_problem(str_repeat('A', 51), 'US') !== '');

	pg_assert_same('', pg_tiktok_shop_title_problem('Socks', 'GB'));
	pg_assert_true(pg_tiktok_shop_title_problem('Socks', 'MY') !== '', 'at least 25 in South-East Asia');
	pg_assert_same('', pg_tiktok_shop_title_problem(str_repeat('a', 300), 'BR'));
	pg_assert_true(pg_tiktok_shop_title_problem(str_repeat('a', 256), 'US') !== '');
}

function test_tiktok_shop_audit_state_is_read_as_listing_status()
{
	pg_assert_same(array('state' => 'approved', 'content_id' => '17'), pg_tiktok_shop_listing_state('ACTIVATE', '17'));
	pg_assert_same('pending', pg_tiktok_shop_listing_state('PENDING', '17')['state']);
	pg_assert_same('pending', pg_tiktok_shop_listing_state('DRAFT', '17')['state']);
	pg_assert_same(array('state' => 'rejected', 'reasons' => array('product: bad')), pg_tiktok_shop_listing_state('FAILED', '17', array('product: bad')));
	pg_assert_same('rejected', pg_tiktok_shop_listing_state('FREEZE', '17')['state']);
	pg_assert_true(!empty(pg_tiktok_shop_listing_state('SELLER_DEACTIVATED', '17')['locked']));
	pg_assert_same('unknown', pg_tiktok_shop_listing_state('DELETED', '17')['state']);

	pg_assert_same(
		array('product: violate listing rules The product violates TikTok Shopping listing rules, please check and resubmit.'),
		pg_tiktok_shop_audit_reasons(tiktok_listings_test_fixture('product-failed.json')['data'])
	);
}

/* ------------------------------------------------------- create_listings */

function test_tiktok_shop_listing_uploads_pictures_then_creates_the_product()
{
	$calls = array();
	$call = tiktok_listings_test_call(array(
		'POST /product/202502/products/search' => array(200, 'products-search-none.json'),
		'POST /product/202309/images/upload'   => array(200, 'image-upload.json'),
		'POST /product/202309/products'        => array(200, 'product-created.json'),
	), $calls);

	$items = array(
		tiktok_listings_test_item('SOCK-RED-M', '1729592969712207123', 12),
		tiktok_listings_test_item('SOCK-BLUE-M', '1729592969712207124', 120000),
	);

	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), $items, $call, pg_tiktok_shop_market_rate(23.57),
		'tiktok_listings_test_read', tiktok_listings_test_sales());

	pg_assert_true($result['ok']);
	pg_assert_same('', $result['data']['task_id']);
	pg_assert_same(array('ok' => true, 'error' => ''), $result['data']['results']['SOCK-RED-M'], 'accepted for the audit');

	$keys = array_column($calls, 'key');
	pg_assert_same(array(
		'POST /product/202502/products/search',
		'POST /product/202309/images/upload',
		'POST /product/202309/images/upload',
		'POST /product/202309/images/upload',
		'POST /product/202309/products',
	), $keys, 'three distinct pictures uploaded before the product');

	pg_assert_same(array('seller_skus' => array('SOCK-RED-M', 'SOCK-BLUE-M')), $calls[0]['body']);
	pg_assert_true(strpos($calls[1]['options']['multipart']['body'], 'name="use_case"' . "\r\n\r\nMAIN_IMAGE") !== false);
	pg_assert_true(strpos($calls[1]['options']['multipart']['body'], 'name="data"; filename="a.jpg"') !== false);

	$body = $calls[4]['body'];
	pg_assert_same(array('shop_cipher' => 'GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3'), $calls[4]['query']);
	pg_assert_same('Short Boat Invisible Socks', $body['title'], 'the group\'s title for several products');
	pg_assert_same('600001', $body['category_id']);
	pg_assert_same('v2', $body['category_version']);
	pg_assert_same(array('value' => '0.113', 'unit' => 'KILOGRAM'), $body['package_weight']);
	pg_assert_same(3, count($body['main_images']));
	pg_assert_same(array(array('id' => '100392', 'values' => array(array('name' => 'Cotton')))), $body['product_attributes']);
	pg_assert_same(array(
		'seller_sku'       => 'SOCK-RED-M',
		'inventory'        => array(array('warehouse_id' => '7068517275539719942', 'quantity' => 12)),
		'price'            => array('amount' => '4.20', 'currency' => 'GBP'),
		'sales_attributes' => array(array('id' => '100089', 'value_id' => '1729592969712207123')),
	), $body['skus'][0], '99 TRY at 23.57 TRY a pound is 4.20 GBP');
	pg_assert_same(99999, $body['skus'][1]['inventory'][0]['quantity'], 'held to what TikTok takes');
}

function test_tiktok_shop_listing_edits_the_product_an_earlier_send_made()
{
	$calls = array();
	$call = tiktok_listings_test_call(array(
		'POST /product/202502/products/search'               => array(200, 'products-search.json'),
		'POST /product/202309/images/upload'                 => array(200, 'image-upload.json'),
		'PUT /product/202309/products/1729592969712207008'   => array(200, 'product-created.json'),
	), $calls);

	$items = array(
		tiktok_listings_test_item('SOCK-RED-M', '1729592969712207123', 12),
		tiktok_listings_test_item('SOCK-BLUE-M', '1729592969712207124', 3),
	);

	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), $items, $call, 1, 'tiktok_listings_test_read', tiktok_listings_test_sales());

	pg_assert_true($result['data']['results']['SOCK-BLUE-M']['ok']);
	$last = end($calls);
	pg_assert_same('PUT /product/202309/products/1729592969712207008', $last['key']);
	pg_assert_same('1729592969712207012', $last['body']['skus'][0]['id'], 'the SKU kept by its id');
}

// Search Products answering page 1 (a deleted product with the codes and a
// next page token) and, for that token, page 2 (products-search.json).
function tiktok_listings_test_paged_call($routes, &$calls)
{
	$inner = tiktok_listings_test_call($routes, $calls);

	return function ($method, $path, $query = array(), $body = null, $options = array()) use ($inner, &$calls) {
		if (($method . ' ' . $path) !== 'POST /product/202502/products/search') {
			return call_user_func($inner, $method, $path, $query, $body, $options);
		}

		$calls[] = array('key' => $method . ' ' . $path, 'query' => $query, 'body' => $body, 'options' => $options);
		$name = (isset($query['page_token']) && ($query['page_token'] === 'b2Zmc2V0PTE=')) ? 'products-search.json' : 'products-search-page-1.json';

		return array('ok' => true, 'status' => 200, 'data' => tiktok_listings_test_fixture($name), 'error' => '');
	};
}

function test_tiktok_shop_listing_finds_the_product_on_a_later_search_page()
{
	$calls = array();
	$call = tiktok_listings_test_paged_call(array(
		'POST /product/202309/images/upload'               => array(200, 'image-upload.json'),
		'PUT /product/202309/products/1729592969712207008' => array(200, 'product-created.json'),
	), $calls);

	$items = array(
		tiktok_listings_test_item('SOCK-RED-M', '1729592969712207123', 12),
		tiktok_listings_test_item('SOCK-BLUE-M', '1729592969712207124', 3),
	);

	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), $items, $call, 1, 'tiktok_listings_test_read', tiktok_listings_test_sales());

	pg_assert_true($result['ok']);
	pg_assert_same('b2Zmc2V0PTE=', $calls[1]['query']['page_token'], 'the second page is asked for');
	$last = end($calls);
	pg_assert_same('PUT /product/202309/products/1729592969712207008', $last['key'], 'the live product on page 2 is edited, no second one made');
}

function test_tiktok_shop_listing_status_reads_every_search_page()
{
	$calls = array();
	$call = tiktok_listings_test_paged_call(array(), $calls);

	$result = mp_tiktok_shop_listing_status(tiktok_listings_test_account(), array('SOCK-RED-M', 'HAT-01'), $call);

	pg_assert_true($result['ok']);
	pg_assert_same(array('state' => 'approved', 'content_id' => '1729592969712207008'), $result['data']['listings']['SOCK-RED-M']);
	pg_assert_same('pending', $result['data']['listings']['HAT-01']['state']);
	pg_assert_same(2, count(array_filter($calls, function ($one) {
		return $one['key'] === 'POST /product/202502/products/search';
	})), 'two pages, then the last page\'s empty token stops');
}

function test_tiktok_shop_listing_refuses_before_any_call()
{
	$calls = array();
	$call = tiktok_listings_test_call(array(), $calls);
	$sales = tiktok_listings_test_sales();
	$item = tiktok_listings_test_item('SOCK-RED-M', '1', 12);

	$no_weight = tiktok_listings_test_item('SOCK-RED-M', '1', 12, 0);
	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array($no_weight), $call, 1, 'tiktok_listings_test_read', $sales);
	pg_assert_true(!$result['ok'] && (strpos($result['error'], 'weight') !== false), 'no weight');

	$no_picture = $item;
	$no_picture['images'] = array();
	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array($no_picture), $call, 1, 'tiktok_listings_test_read', $sales);
	pg_assert_true(!$result['ok'] && (strpos($result['error'], 'picture') !== false), 'no picture');

	$unpaired = $item;
	$unpaired['category_id'] = '';
	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array($unpaired), $call, 1, 'tiktok_listings_test_read', $sales);
	pg_assert_true(!$result['ok'] && (strpos($result['error'], 'category') !== false), 'no paired category');

	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(''), array($item), $call, 1, 'tiktok_listings_test_read', $sales);
	pg_assert_true(!$result['ok'], 'no warehouse chosen');

	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array($item), $call, null, 'tiktok_listings_test_read', $sales);
	pg_assert_true(!$result['ok'] && (strpos($result['error'], 'exchange rate') !== false), 'no rate');

	$gif = function () {
		return 'GIF89a';
	};
	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array($item), $call, 1, $gif, $sales);
	pg_assert_true(!$result['ok'], 'a picture TikTok does not take');

	$plain = tiktok_listings_test_item('SOCK-BLUE-M', '2', 3);
	$plain['attributes'] = array();
	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array($item, $plain), $call, 1, 'tiktok_listings_test_read', $sales);
	pg_assert_true(!$result['ok'], 'a variant without a sales attribute');

	pg_assert_same(array(), $calls, 'TikTok was never called');
}

function test_tiktok_shop_listing_refusal_is_every_skus_verdict()
{
	$calls = array();
	$call = tiktok_listings_test_call(array(
		'POST /product/202502/products/search' => array(200, 'products-search-none.json'),
		'POST /product/202309/images/upload'   => array(200, 'image-upload.json'),
		'POST /product/202309/products'        => array(200, 'error-product-weight.json'),
	), $calls);

	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array(tiktok_listings_test_item('SOCK-RED-M', '1', 12)),
		$call, 1, 'tiktok_listings_test_read', tiktok_listings_test_sales());

	pg_assert_true($result['ok']);
	pg_assert_same(array('ok' => false, 'error' => 'TikTok Shop: 12052181 The package weight of the product can not be zero.'),
		$result['data']['results']['SOCK-RED-M']);
	$sent = end($calls);
	pg_assert_true(!isset($sent['body']['skus'][0]['sales_attributes']), 'a single SKU sends no sales attribute');
	pg_assert_same('Socks SOCK-RED-M', $sent['body']['title'], 'a single product\'s own title');

	$calls = array();
	$busy = tiktok_listings_test_call(array(
		'POST /product/202502/products/search' => array(429, 'error-rate-limit.json'),
	), $calls);
	$result = mp_tiktok_shop_create_listings(tiktok_listings_test_account(), array(tiktok_listings_test_item('SOCK-RED-M', '1', 12)),
		$busy, 1, 'tiktok_listings_test_read', tiktok_listings_test_sales());
	pg_assert_true(!$result['ok'] && !empty($result['retry']), 'a limit gives the article back to the queue');
}

/* -------------------------------------------------------- listing_status */

function test_tiktok_shop_listing_status_reads_the_audit_by_seller_sku()
{
	$calls = array();
	$call = tiktok_listings_test_call(array(
		'POST /product/202502/products/search'            => array(200, 'products-search.json'),
		'GET /product/202309/products/1729592969712207100' => array(200, 'product-failed.json'),
	), $calls);

	pg_assert_true(mp_can('tiktok_shop', 'create_listings'));
	pg_assert_true(mp_can('tiktok_shop', 'listing_status'));

	$result = mp_tiktok_shop_listing_status(tiktok_listings_test_account(), array('SOCK-RED-M', 'SCARF-01', 'HAT-01', 'GONE-01'), $call);

	pg_assert_true($result['ok']);
	$listings = $result['data']['listings'];
	pg_assert_same(array('state' => 'approved', 'content_id' => '1729592969712207008'), $listings['SOCK-RED-M']);
	pg_assert_same('rejected', $listings['SCARF-01']['state']);
	pg_assert_same('product: violate listing rules The product violates TikTok Shopping listing rules, please check and resubmit.', $listings['SCARF-01']['reasons'][0]);
	pg_assert_same('pending', $listings['HAT-01']['state']);
	pg_assert_same('unknown', $listings['GONE-01']['state']);
	pg_assert_same(2, count($calls), 'one search, one detail for the refused product');
}
