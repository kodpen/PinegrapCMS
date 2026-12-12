<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for TikTok Shop orders and shipment (pull_orders, order_stage and
 * ship_package of includes/api/outbound/connectors/tiktok_shop.php and their
 * pure parts in includes/fn/tiktok_shop.php): orders changed since the last
 * pull read oldest change first, their details 50 a call, one package a
 * TikTok package in the order's currency, an order still UNPAID or ON_HOLD
 * left for a later pull, the cursor moving past a pass cut short, and a
 * parcel reported with the shipping provider matched from its carrier.
 *
 * TikTok is never called. The answers in tests/fixtures/tiktok_shop/ follow
 * the examples of TikTok Shop's Partner API documentation (Get Order List
 * 202309, Get Order Detail 202507, Get Package Detail, Get Shipping
 * Providers and Ship Package 202309, December 2026) and have not been
 * recorded from a live shop.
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

function tiktok_orders_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/tiktok_shop/' . $name), true);
}

// A call answering in turn with $answers (array(status, fixture)), writing
// each call into $calls; past the last answer it is 404.
function tiktok_orders_call($answers, &$calls)
{
	return function ($method, $path, $query = array(), $body = null, $options = array()) use (&$answers, &$calls) {
		$calls[] = array('key' => $method . ' ' . $path, 'query' => $query, 'body' => $body);
		$next = array_shift($answers);

		if ($next === null) {
			return array('ok' => false, 'status' => 404, 'data' => array(), 'error' => '', 'headers' => array());
		}

		$data = tiktok_orders_fixture($next[1]);

		return array('ok' => ($next[0] === 200) && ((int) $data['code'] === 0), 'status' => $next[0], 'data' => $data, 'error' => '', 'headers' => array());
	};
}

// The map lookup of a shop nothing was imported from yet.
function tiktok_orders_no_rows()
{
	return function ($order_ids, $package_ids) {
		return array();
	};
}

function tiktok_orders_account()
{
	return array('id' => 4, 'provider' => 'tiktok_shop', 'pull_orders' => 1,
		'credentials' => array('shop' => 'GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', 'warehouse' => '7068517275539719942'));
}

function test_tiktok_shop_order_window_and_query()
{
	$now = 1764700000;

	pg_assert_same(array($now - 604800 - 300, $now), pg_tiktok_shop_order_window(0, $now));
	pg_assert_same(array(1764600000 - 300, $now), pg_tiktok_shop_order_window(1764600000, $now));
	// A backlog moves a week a pass.
	pg_assert_same(array(1700000000 - 300, 1700000000 + 604800), pg_tiktok_shop_order_window(1700000000, $now));

	pg_assert_same(array('shop_cipher' => 'C1', 'page_size' => '100', 'sort_field' => 'update_time', 'sort_order' => 'ASC'),
		pg_tiktok_shop_orders_query('C1', ''));
	pg_assert_same('T2', pg_tiktok_shop_orders_query('C1', 'T2')['page_token']);

	pg_assert_true(pg_tiktok_shop_order_waits('UNPAID'));
	pg_assert_true(pg_tiktok_shop_order_waits('ON_HOLD'));
	pg_assert_false(pg_tiktok_shop_order_waits('AWAITING_SHIPMENT'));

	pg_assert_same(1299, pg_tiktok_shop_minor('12.99'));
	pg_assert_same(500000, pg_tiktok_shop_minor('5000'));
	pg_assert_same(1, pg_tiktok_shop_minor('0.005'));
	pg_assert_same(0, pg_tiktok_shop_minor(''));
}

function test_tiktok_shop_order_packages_from_the_detail()
{
	$orders = tiktok_orders_fixture('orders-detail.json')['data']['orders'];
	$packages = pg_tiktok_shop_order_packages($orders[0], 'GBP', 'no address');

	pg_assert_same(1, count($packages));

	$package = $packages[0];

	pg_assert_same('576461413038785752', $package['remote_order_id']);
	pg_assert_same('1152321127278713123', $package['remote_package_id']);
	pg_assert_same('AWAITING_SHIPMENT', $package['remote_status']);
	pg_assert_same(1764600000, $package['placed_at']);
	pg_assert_same(1764590000, $package['ordered_at'], 'the creation time dates the order');
	pg_assert_same('GBP', $package['currency']);
	pg_assert_false(isset($package['notice']));
	pg_assert_false(isset($package['tracking']));

	// Two items of one SKU are one line of two; the platform's discount is
	// left out, the seller's is the line's.
	pg_assert_same(2, count($package['lines']));
	pg_assert_same(array(
		'remote_line_id' => '577086512123755001',
		'code'           => 'red-m',
		'sku'            => 'red-m',
		'name'           => 'Women\'s Winter Crochet Clothes (Red, M)',
		'quantity'       => 2,
		'price'          => 1299,
		'tax'            => 0,
		'discount'       => 75,
		'discount_total' => 150,
		'status'         => '',
	), $package['lines'][0]);
	pg_assert_same(800, $package['lines'][1]['price']);
	pg_assert_same(0, $package['lines'][1]['discount_total']);

	// Shipping before discounts less the seller's own discount.
	pg_assert_same(299, $package['shipping_cost']);

	pg_assert_same('1 High Street', $package['shipping_address']['address_1']);
	pg_assert_same('Flat 2', $package['shipping_address']['address_2']);
	pg_assert_same('Preston', $package['shipping_address']['city']);
	pg_assert_same('England', $package['shipping_address']['state']);
	pg_assert_same('PR2 6AA', $package['shipping_address']['zip']);
	pg_assert_same('GB', $package['shipping_address']['country']);
	pg_assert_same('Jane', $package['customer']['first_name']);
	pg_assert_same('Smith', $package['customer']['last_name']);
	pg_assert_same('v2b2V5@chat.seller.tiktok.com', $package['customer']['email']);

	$cancelled = pg_tiktok_shop_order_packages($orders[1], 'GBP', 'no address');

	pg_assert_same('CANCELLED', $cancelled[0]['remote_status']);
	pg_assert_same(1, $cancelled[0]['lines'][0]['quantity']);
}

function test_tiktok_shop_order_packages_split_waiting_and_without_address()
{
	$order = tiktok_orders_fixture('orders-detail-split.json')['data']['orders'][0];
	$packages = pg_tiktok_shop_order_packages($order, 'GBP', 'no address');

	pg_assert_same(2, count($packages));
	pg_assert_same('1152321127278713301', $packages[0]['remote_package_id']);
	pg_assert_same('IN_TRANSIT', $packages[0]['remote_status']);
	pg_assert_same('shipped', $packages[0]['lines'][0]['status']);
	// TikTok's carrier took it: its number comes in.
	pg_assert_same(array('number' => 'RM123456785GB', 'carrier' => 'Royal Mail'), $packages[0]['tracking']);
	pg_assert_same('1152321127278713302', $packages[1]['remote_package_id']);
	pg_assert_same('AWAITING_SHIPMENT', $packages[1]['remote_status']);
	pg_assert_false(isset($packages[1]['tracking']));

	$order['status'] = 'UNPAID';
	pg_assert_same(array(), pg_tiktok_shop_order_packages($order, 'GBP', 'no address'));
	$order['status'] = 'ON_HOLD';
	pg_assert_same(array(), pg_tiktok_shop_order_packages($order, 'GBP', 'no address'));

	// No street: imported with the notice. Items without a package id go
	// under the order's id.
	$order['status'] = 'AWAITING_SHIPMENT';
	$order['recipient_address'] = array('region_code' => 'GB');
	$order['packages'] = array();
	foreach ($order['line_items'] as $i => $item) {
		$order['line_items'][$i]['package_id'] = '';
	}
	$packages = pg_tiktok_shop_order_packages($order, 'GBP', 'no address');

	pg_assert_same(1, count($packages));
	pg_assert_same('576461413038785800', $packages[0]['remote_package_id']);
	pg_assert_same('no address', $packages[0]['notice']);
	pg_assert_same(array(), $packages[0]['shipping_address']);
}

function test_tiktok_shop_order_stage()
{
	pg_assert_same('open', mp_tiktok_shop_order_stage('AWAITING_SHIPMENT'));
	pg_assert_same('shipped', mp_tiktok_shop_order_stage('AWAITING_COLLECTION'));
	pg_assert_same('shipped', mp_tiktok_shop_order_stage('IN_TRANSIT'));
	pg_assert_same('delivered', mp_tiktok_shop_order_stage('DELIVERED'));
	pg_assert_same('delivered', mp_tiktok_shop_order_stage('COMPLETED'));
	pg_assert_same('cancelled', mp_tiktok_shop_order_stage('CANCELLED'));
	pg_assert_same(array('AWAITING_SHIPMENT'), mp_ship_open_statuses('tiktok_shop'));
	pg_assert_true(mp_provider_ships_itself('tiktok_shop'));
}

function test_tiktok_shop_pull_reads_pages_and_details()
{
	$calls = array();
	$call = tiktok_orders_call(array(
		array(200, 'orders-search.json'),
		array(200, 'orders-detail.json'),
		array(200, 'orders-search-last.json'),
		array(200, 'orders-detail-split.json'),
	), $calls);

	$result = mp_tiktok_shop_pull_orders(tiktok_orders_account(), 1764599000, $call, 1764700000, tiktok_orders_no_rows());

	pg_assert_true($result['ok']);
	pg_assert_true($result['data']['complete']);
	pg_assert_same(1764700000, $result['data']['read_to']);
	pg_assert_same(4, count($result['data']['packages']));

	pg_assert_same('POST /order/202309/orders/search', $calls[0]['key']);
	pg_assert_same(array('update_time_ge' => 1764599000 - 300, 'update_time_lt' => 1764700000), $calls[0]['body']);
	pg_assert_same('update_time', $calls[0]['query']['sort_field']);
	// The UNPAID and ON_HOLD orders are not read in detail.
	pg_assert_same('GET /order/202507/orders', $calls[1]['key']);
	pg_assert_same('576461413038785752,576461413038785799', $calls[1]['query']['ids']);
	pg_assert_same('6AsPQsUMvH3RkchNUPPh22NROHkE0D8pmq/N5M1kHYcZmtRyv9aVrNv65W7Q6tFA+7D1ud64MPNz5OaT', $calls[2]['query']['page_token']);
}

function test_tiktok_shop_pull_details_fifty_a_call()
{
	$list = tiktok_orders_fixture('orders-search-last.json');
	$list['data']['orders'] = array();

	for ($i = 0; $i < 60; $i++) {
		$list['data']['orders'][] = array('id' => (string) (900 + $i), 'status' => 'AWAITING_SHIPMENT', 'update_time' => 1764600000 + $i);
	}

	$calls = array();
	$call = function ($method, $path, $query = array(), $body = null, $options = array()) use ($list, &$calls) {
		$calls[] = array('key' => $method . ' ' . $path, 'query' => $query);

		return array('ok' => true, 'status' => 200, 'error' => '', 'headers' => array(),
			'data' => ($method === 'POST') ? $list : array('code' => 0, 'data' => array('orders' => array())));
	};

	$result = mp_tiktok_shop_pull_orders(tiktok_orders_account(), 1764599000, $call, 1764700000, tiktok_orders_no_rows());

	pg_assert_true($result['ok']);
	pg_assert_same(3, count($calls));
	pg_assert_same(50, count(explode(',', $calls[1]['query']['ids'])));
	pg_assert_same(10, count(explode(',', $calls[2]['query']['ids'])));
}

function test_tiktok_shop_pull_cut_short_moves_to_the_last_change_read()
{
	// The page cap: every page has a next token. The cursor moves to the
	// latest change read, never stays to read the same pages again.
	$calls = array();
	$answers = array();
	for ($i = 0; $i < pg_tiktok_shop_order_pages(); $i++) {
		$answers[] = array(200, 'orders-search.json');
		$answers[] = array(200, 'orders-detail.json');
	}
	$result = mp_tiktok_shop_pull_orders(tiktok_orders_account(), 1764599000, tiktok_orders_call($answers, $calls), 1764700000, tiktok_orders_no_rows());

	pg_assert_true($result['ok']);
	pg_assert_true($result['data']['complete']);
	pg_assert_same(1764601000, $result['data']['read_to']);
	pg_assert_same(pg_tiktok_shop_order_pages() * 2, count($calls));

	// Throttled on the second page: the first page counts.
	$calls = array();
	$result = mp_tiktok_shop_pull_orders(tiktok_orders_account(), 1764599000, tiktok_orders_call(array(
		array(200, 'orders-search.json'), array(200, 'orders-detail.json'), array(429, 'error-rate-limit.json')), $calls), 1764700000, tiktok_orders_no_rows());

	pg_assert_true($result['ok']);
	pg_assert_same(1764601000, $result['data']['read_to']);

	// A detail call failing: its page's packages are kept but the cursor
	// does not pass them; with nothing read through the error is answered.
	$calls = array();
	$result = mp_tiktok_shop_pull_orders(tiktok_orders_account(), 1764599000, tiktok_orders_call(array(
		array(200, 'orders-search.json'), array(500, 'error-rate-limit.json')), $calls), 1764700000, tiktok_orders_no_rows());

	pg_assert_true($result['ok']);
	pg_assert_false($result['data']['complete']);

	$calls = array();
	$result = mp_tiktok_shop_pull_orders(tiktok_orders_account(), 1764599000, tiktok_orders_call(array(
		array(400, 'error-scope.json')), $calls), 1764700000, tiktok_orders_no_rows());

	pg_assert_false($result['ok']);
	pg_assert_false($result['data']['complete']);
}

function test_tiktok_shop_pull_without_shop()
{
	$account = tiktok_orders_account();
	$account['credentials']['shop'] = '';
	$calls = array();
	$result = mp_tiktok_shop_pull_orders($account, 0, tiktok_orders_call(array(), $calls), 1764700000, tiktok_orders_no_rows());

	pg_assert_false($result['ok']);
	pg_assert_same(0, count($calls));
}

function test_tiktok_shop_provider_match()
{
	$providers = tiktok_orders_fixture('shipping-providers.json')['data']['shipping_providers'];

	pg_assert_same('7117858858072016686', pg_tiktok_shop_provider_match($providers, array('Royal Mail', 'royalmail'))['id']);
	pg_assert_same('7117858858072016687', pg_tiktok_shop_provider_match($providers, array('dpd'))['id']);
	pg_assert_same('7117858858072016688', pg_tiktok_shop_provider_match($providers, array('EVRI'))['id']);

	// DHL starts two of them: neither is chosen.
	$dhl = pg_tiktok_shop_provider_match($providers, array('DHL', 'dhl'));
	pg_assert_same('', $dhl['id']);
	pg_assert_same(array('DHL Parcel UK', 'DHL Express'), $dhl['several']);

	// An exact name wins over a prefix.
	pg_assert_same('7117858858072016690', pg_tiktok_shop_provider_match($providers, array('DHL Express'))['id']);

	$none = pg_tiktok_shop_provider_match($providers, array('Yurtiçi Kargo'));
	pg_assert_same('', $none['id']);
	pg_assert_same(array(), $none['several']);

	pg_assert_same(array('self_shipment' => array('tracking_number' => 'RM1', 'shipping_provider_id' => '9')), pg_tiktok_shop_ship_body(' RM1 ', '9'));
}

function tiktok_orders_package($carrier = 'royalmail', $name = 'Royal Mail')
{
	return array('remote_order_id' => '576461413038785752', 'remote_package_id' => '1152321127278713123', 'remote_status' => 'AWAITING_SHIPMENT',
		'lines' => array(), 'parcel' => array('number' => 'RM123456785GB', 'url' => 'https://example.test/t', 'carrier' => $carrier, 'carrier_name' => $name));
}

function test_tiktok_shop_ship_package()
{
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package(), '', tiktok_orders_call(array(
		array(200, 'package-detail.json'), array(200, 'shipping-providers.json'), array(200, 'ship-package.json')), $calls));

	pg_assert_true($result['ok']);
	pg_assert_same('AWAITING_COLLECTION', $result['data']['remote_status']);
	pg_assert_same('GET /fulfillment/202309/packages/1152321127278713123', $calls[0]['key']);
	pg_assert_same('GET /logistics/202309/delivery_options/7091146663229654785/shipping_providers', $calls[1]['key']);
	pg_assert_same('POST /fulfillment/202309/packages/1152321127278713123/ship', $calls[2]['key']);
	pg_assert_same(array('self_shipment' => array('tracking_number' => 'RM123456785GB', 'shipping_provider_id' => '7117858858072016686')), $calls[2]['body']);
	pg_assert_same('GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', $calls[2]['query']['shop_cipher']);
}

function test_tiktok_shop_ship_package_refusals()
{
	// No provider matches the carrier: refused with the reason, nothing sent.
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package('yurtici', 'Yurtiçi Kargo'), '', tiktok_orders_call(array(
		array(200, 'package-detail.json'), array(200, 'shipping-providers.json')), $calls));

	pg_assert_false($result['ok']);
	pg_assert_false($result['retry']);
	pg_assert_true(strpos($result["error"], "Yurtiçi Kargo") !== false);
	pg_assert_true(strpos($result['error'], 'Royal Mail, DPD, Evri') !== false);
	pg_assert_same(2, count($calls));

	// Several match a carrier the list does not know.
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package('', 'DHL'), '', tiktok_orders_call(array(
		array(200, 'package-detail.json'), array(200, 'shipping-providers.json')), $calls));

	pg_assert_false($result['ok']);
	pg_assert_true(strpos($result['error'], 'DHL Parcel UK, DHL Express') !== false);

	// TikTok's own carrier ships it.
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package(), '', tiktok_orders_call(array(
		array(200, 'package-detail-tiktok.json')), $calls));

	pg_assert_false($result['ok']);
	pg_assert_false($result['retry']);
	pg_assert_same(1, count($calls));

	// TikTok refuses the number: its message is the reason.
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package(), '', tiktok_orders_call(array(
		array(200, 'package-detail.json'), array(200, 'shipping-providers.json'), array(200, 'error-ship-package.json')), $calls));

	pg_assert_false($result['ok']);
	pg_assert_false($result['retry']);
	pg_assert_true(strpos($result['error'], '21011022') !== false);

	// Throttled: waits for the next pass.
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package(), '', tiktok_orders_call(array(
		array(429, 'error-rate-limit.json')), $calls));

	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);

	// No package of TikTok's, no number: no call.
	$calls = array();
	$package = tiktok_orders_package();
	$package['remote_package_id'] = $package['remote_order_id'];
	pg_assert_false(mp_tiktok_shop_ship_package(tiktok_orders_account(), $package, '', tiktok_orders_call(array(), $calls))['ok']);
	$package = tiktok_orders_package();
	$package['parcel']['number'] = '';
	pg_assert_false(mp_tiktok_shop_ship_package(tiktok_orders_account(), $package, '', tiktok_orders_call(array(), $calls))['ok']);
	pg_assert_same(0, count($calls));
}

function test_tiktok_shop_ship_package_already_shipped()
{
	// A Ship Package whose answer was lost got through: the package is
	// shipped with the parcel's number, so it is not sent a second time.
	$calls = array();
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), tiktok_orders_package(), '', tiktok_orders_call(array(
		array(200, 'package-detail-shipped.json')), $calls));

	pg_assert_true($result['ok']);
	pg_assert_same('AWAITING_COLLECTION', $result['data']['remote_status']);
	pg_assert_same(1, count($calls));

	// Shipped in Seller Center with another number: refused with that
	// number, nothing sent.
	$calls = array();
	$package = tiktok_orders_package();
	$package['parcel']['number'] = 'RM999999999GB';
	$result = mp_tiktok_shop_ship_package(tiktok_orders_account(), $package, '', tiktok_orders_call(array(
		array(200, 'package-detail-shipped.json')), $calls));

	pg_assert_false($result['ok']);
	pg_assert_false($result['retry']);
	pg_assert_true(strpos($result['error'], 'RM123456785GB') !== false);
	pg_assert_same(1, count($calls));
}

function test_tiktok_shop_order_shipping_on_a_package_that_is_not_cancelled()
{
	// The first package's items were all cancelled: no order is written for
	// it, so the shipping goes on the package that ships.
	$order = tiktok_orders_fixture('orders-detail-split.json')['data']['orders'][0];
	$order['payment']['original_shipping_fee'] = '2.99';
	$order['line_items'][0]['display_status'] = 'CANCELLED';
	$packages = pg_tiktok_shop_order_packages($order, 'GBP', 'no address');

	pg_assert_same('CANCELLED', $packages[0]['remote_status']);
	pg_assert_same(0, $packages[0]['shipping_cost']);
	pg_assert_same('AWAITING_SHIPMENT', $packages[1]['remote_status']);
	pg_assert_same(299, $packages[1]['shipping_cost']);

	// Every package cancelled: the first keeps it, as nothing ships.
	$order['line_items'][1]['display_status'] = 'CANCELLED';
	$packages = pg_tiktok_shop_order_packages($order, 'GBP', 'no address');

	pg_assert_same(299, $packages[0]['shipping_cost']);
	pg_assert_same(0, $packages[1]['shipping_cost']);
}

// A package of a partly shipped order whose first item was cancelled keeps
// the status of the items it still holds: read from the cancelled item, the
// whole package came in CANCELLED and its local order was cancelled while
// TikTok still waits for it to ship.
function test_tiktok_shop_package_status_skips_a_cancelled_item()
{
	$cancelled = array('display_status' => 'CANCELLED', 'package_status' => 'CANCELLED');
	$waiting = array('display_status' => 'AWAITING_SHIPMENT', 'package_status' => 'TO_FULFILL');

	pg_assert_same('AWAITING_SHIPMENT', pg_tiktok_shop_package_status('PARTIALLY_SHIPPING', array($cancelled, $waiting)));
	pg_assert_same('IN_TRANSIT', pg_tiktok_shop_package_status('PARTIALLY_SHIPPING', array($cancelled, array('display_status' => 'IN_TRANSIT', 'package_status' => 'FULFILLING'))));
	pg_assert_same('CANCELLED', pg_tiktok_shop_package_status('PARTIALLY_SHIPPING', array($cancelled, $cancelled)));
	pg_assert_same('AWAITING_SHIPMENT', pg_tiktok_shop_package_status('PARTIALLY_SHIPPING', array($waiting, $cancelled)));
}

// One item of a package cancelled while the package goes on: the package
// keeps its other lines and names the cancelled one, which is what lets an
// imported order drop it (mp_tiktok_shop_order_line_cancels()).
function test_tiktok_shop_order_cancelled_item_is_named()
{
	$order = tiktok_orders_fixture('orders-detail.json')['data']['orders'][0];

	$packages = pg_tiktok_shop_order_packages($order, 'GBP', 'no address');
	pg_assert_same(array(), $packages[0]['cancelled_lines'], 'nothing cancelled');
	pg_assert_same(array(), mp_tiktok_shop_order_line_cancels($packages[0]));

	$order['line_items'][2]['display_status'] = 'CANCELLED';
	$packages = pg_tiktok_shop_order_packages($order, 'GBP', 'no address');

	pg_assert_same('AWAITING_SHIPMENT', $packages[0]['remote_status']);
	pg_assert_same(array('red-m'), array_column($packages[0]['lines'], 'code'));
	pg_assert_same(array('hat-blue'), array_column($packages[0]['cancelled_lines'], 'code'));
	pg_assert_same(1, $packages[0]['cancelled_lines'][0]['quantity']);
	pg_assert_same($packages[0]['cancelled_lines'], mp_tiktok_shop_order_line_cancels($packages[0]));
	pg_assert_true(mp_can('tiktok_shop', 'order_line_cancels'));
	pg_assert_false(mp_can('trendyol', 'order_line_cancels'), 'a marketplace that does not name cancelled lines');
	pg_assert_same(array(), mp_tiktok_shop_order_line_cancels(array('lines' => array())));
}
