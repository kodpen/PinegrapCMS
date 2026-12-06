<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Amazon orders and shipment (includes/fn/amazon.php and the
 * connector's pull_orders, order_stage and ship_package): seller-shipped
 * orders as packages in the order's currency, an order without an address
 * imported with its notice, the pull's window, pace and pages, the parcel
 * confirmed back.
 *
 * Amazon is never called. The answers in tests/fixtures/amazon/ follow the
 * response shapes of the Selling Partner API documentation (Orders API
 * v2026-01-01 and v0 confirmShipment, November 2026) and have not been
 * recorded from a live account.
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

function amazon_orders_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/amazon/' . $name), true);
}

// A connector call answering in turn with $answers (array(status, fixture
// or data)), writing each call into $calls.
function amazon_orders_call($answers, &$calls)
{
	return function ($region, $path, $max_body = 1048576, $method = 'GET', $body = null) use (&$answers, &$calls) {
		$calls[] = array('region' => $region, 'path' => $path, 'method' => $method, 'body' => $body);
		$answer = array_shift($answers);
		$data = is_string($answer[1]) ? amazon_orders_fixture($answer[1]) : (array) $answer[1];

		return array('ok' => ($answer[0] >= 200 && $answer[0] < 300), 'status' => $answer[0], 'data' => $data, 'error' => '', 'headers' => array());
	};
}

// The account's stored credentials as a fake of mp_amazon_resume_store():
// the text is JSON, and a write lands only while the text is still the one
// that was read, as the real UPDATE ... WHERE credentials = the read text.
function amazon_orders_store(&$text, &$writes)
{
	return array(
		'read' => function ($account_id) use (&$text) {
			$values = json_decode((string) $text, true);

			return array('stored' => (string) $text, 'credentials' => is_array($values) ? $values : array());
		},
		'write' => function ($account_id, $stored, $credentials) use (&$text, &$writes) {
			$writes[] = $credentials;

			if ((string) $stored !== (string) $text) {
				return false;
			}

			$text = json_encode($credentials);

			return true;
		},
	);
}

// The resume state the fake store holds, or null.
function amazon_orders_resume($text)
{
	$values = json_decode((string) $text, true);

	return isset($values['order_pull_resume']) ? $values['order_pull_resume'] : null;
}

function amazon_orders_account()
{
	return array('id' => 7, 'provider' => 'amazon',
		'credentials' => array('seller_id' => 'A2EXAMPLE1SELLER', 'marketplace' => 'A1PA6795UKMFR9'));
}

function test_amazon_orders_connector_names_the_order_entries()
{
	$connector = mp_amazon_connector();

	pg_assert_same('mp_amazon_pull_orders', $connector['pull_orders']);
	pg_assert_same('mp_amazon_order_stage', $connector['order_stage']);
	pg_assert_same('mp_amazon_ship_package', $connector['ship_package']);
	pg_assert_true(mp_provider_ships_itself('amazon'));
	pg_assert_same(array('UNSHIPPED'), mp_ship_open_statuses('amazon'));
}

function test_amazon_orders_minor_units_and_times()
{
	pg_assert_same(1999, pg_amazon_minor(array('amount' => '19.99', 'currencyCode' => 'EUR')));
	pg_assert_same(248, pg_amazon_minor(array('amount' => '-2.48')));
	pg_assert_same(1235, pg_amazon_minor(array('amount' => '12.345')));
	pg_assert_same(150000, pg_amazon_minor(array('amount' => '1500', 'currencyCode' => 'JPY')));
	pg_assert_same(0, pg_amazon_minor(null));
	pg_assert_same(0, pg_amazon_minor(array('amount' => 'x')));

	pg_assert_same('2025-11-28T03:20:00Z', pg_amazon_iso_time(1764300000));
	pg_assert_same(1764300000, pg_amazon_unix_time('2025-11-28T03:20:00Z'));
	pg_assert_same(0, pg_amazon_unix_time(null));
}

// A first pull reads from a week ago a day at a time; a caught-up account
// waits ten minutes between pulls; the end stays three minutes behind.
function test_amazon_orders_window()
{
	$now = 1764300000;

	pg_assert_same(array($now - 604800 - 300, $now - 604800 + 86400), pg_amazon_order_window(0, $now));
	pg_assert_same(array($now - 900 - 300, $now - 180), pg_amazon_order_window($now - 900, $now));
	pg_assert_same(null, pg_amazon_order_window($now - 300, $now));
	pg_assert_same(null, pg_amazon_order_window($now + 60, $now));
	pg_assert_same(array($now - 3 * 86400 - 300, $now - 2 * 86400), pg_amazon_order_window($now - 3 * 86400, $now));
}

function test_amazon_orders_path()
{
	$path = pg_amazon_orders_path('A1PA6795UKMFR9', 1764300000, 1764303600);

	pg_assert_same('/orders/2026-01-01/orders?lastUpdatedAfter=2025-11-28T03%3A20%3A00Z&lastUpdatedBefore=2025-11-28T04%3A20%3A00Z'
		. '&marketplaceIds=A1PA6795UKMFR9&fulfilledBy=MERCHANT&includedData=BUYER%2CRECIPIENT%2CPROCEEDS%2CFULFILLMENT&maxResultsPerPage=100', $path);
	pg_assert_same($path . '&paginationToken=a%2Bb%3D', pg_amazon_orders_path('A1PA6795UKMFR9', 1764300000, 1764303600, 'a+b='));
}

function test_amazon_orders_package_of_an_unshipped_order()
{
	$order = amazon_orders_fixture('orders.json')['orders'][0];
	$package = pg_amazon_order_package($order, 'EUR', 'no address');

	pg_assert_same('302-1234567-1234567', $package['remote_order_id']);
	pg_assert_same('302-1234567-1234567', $package['remote_package_id']);
	pg_assert_same('UNSHIPPED', $package['remote_status']);
	pg_assert_same(pg_amazon_unix_time('2026-11-27T09:30:00Z'), $package['placed_at']);
	pg_assert_same(pg_amazon_unix_time('2026-11-27T08:10:00Z'), $package['ordered_at'], 'the creation time dates the order');
	pg_assert_same('EUR', $package['currency']);
	pg_assert_same(array('first_name' => 'Anna Maria', 'last_name' => 'Schmidt', 'email' => 'abc123xyz@marketplace.amazon.de',
		'phone' => '+49 30 1234567', 'company' => ''), $package['customer']);
	pg_assert_same('Hauptstrasse 5', $package['shipping_address']['address_1']);
	pg_assert_same('Hinterhaus', $package['shipping_address']['address_2']);
	pg_assert_same('DE', $package['shipping_address']['country']);
	pg_assert_same($package['shipping_address'], $package['billing']);
	pg_assert_false(isset($package['notice']));

	// The shipping less its share of the discount; the rest of the discount
	// is the line's.
	pg_assert_same(399, $package['shipping_cost']);
	pg_assert_same(2, count($package['lines']));

	$line = $package['lines'][0];
	pg_assert_same('11122233344455', $line['remote_line_id']);
	pg_assert_same('MUG-BLUE', $line['code']);
	pg_assert_same('MUG-BLUE', $line['sku']);
	pg_assert_same('Blue mug', $line['name']);
	pg_assert_same(2, $line['quantity']);
	pg_assert_same(1999, $line['price']);
	pg_assert_same(0, $line['tax']);
	pg_assert_same(148, $line['discount_total']);
	pg_assert_same(74, $line['discount']);
	pg_assert_same('', $line['status']);

	pg_assert_same(1500, $package['lines'][1]['price']);
	pg_assert_same(0, $package['lines'][1]['discount_total']);
}

function test_amazon_orders_unpaid_unnamed_or_amazon_shipped_is_no_package()
{
	pg_assert_same(null, pg_amazon_order_package(amazon_orders_fixture('orders.json')['orders'][1], 'EUR', ''));

	$order = amazon_orders_fixture('orders.json')['orders'][0];
	$order['fulfillment']['fulfillmentStatus'] = 'PENDING_AVAILABILITY';
	pg_assert_same(null, pg_amazon_order_package($order, 'EUR', ''));

	$order = amazon_orders_fixture('orders.json')['orders'][0];
	$order['fulfillment']['fulfilledBy'] = 'AMAZON';
	pg_assert_same(null, pg_amazon_order_package($order, 'EUR', ''));

	$order = amazon_orders_fixture('orders.json')['orders'][0];
	$order['orderId'] = '';
	pg_assert_same(null, pg_amazon_order_package($order, 'EUR', ''));
}

// Without the roles for buyer data Amazon gives the city but no street: the
// order is imported without an address and carries the notice; a cancelled
// one needs none.
function test_amazon_orders_order_without_address_carries_the_notice()
{
	$orders = amazon_orders_fixture('orders-no-address.json')['orders'];
	$package = pg_amazon_order_package($orders[0], 'EUR', 'no address');

	pg_assert_same(array(), $package['shipping_address']);
	pg_assert_same('', $package['billing']['address_1']);
	pg_assert_same('no address', $package['notice']);
	pg_assert_same('', $package['customer']['first_name']);
	pg_assert_same(1200, $package['lines'][0]['price']);
	pg_assert_same('shipped', $package['lines'][0]['status']);
	pg_assert_same('SHIPPED', $package['remote_status']);

	$cancelled = pg_amazon_order_package($orders[1], 'EUR', 'no address');
	pg_assert_same('CANCELLED', $cancelled['remote_status']);
	pg_assert_false(isset($cancelled['notice']));

	// No currency on the order: the marketplace's.
	unset($orders[0]['proceeds']);
	pg_assert_same('GBP', pg_amazon_order_package($orders[0], 'gbp', '')['currency']);
}

function test_amazon_orders_stage()
{
	pg_assert_same('cancelled', mp_amazon_order_stage('CANCELLED'));
	pg_assert_same('shipped', mp_amazon_order_stage('SHIPPED'));
	pg_assert_same('open', mp_amazon_order_stage('UNSHIPPED'));
	pg_assert_same('open', mp_amazon_order_stage('PARTIALLY_SHIPPED'));
	pg_assert_same('open', mp_amazon_order_stage('UNFULFILLABLE'));
}

// Two pages by their token; the cursor moves to the window's end once the
// last page was read.
function test_amazon_orders_pull_walks_pages()
{
	$calls = array();
	$now = 1764300000;
	$since = $now - 3600;
	$text = '';
	$writes = array();
	$result = mp_amazon_pull_orders(amazon_orders_account(), $since,
		amazon_orders_call(array(array(200, 'orders.json'), array(200, 'orders-no-address.json')), $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_true($result['ok']);
	pg_assert_true($result['data']['complete']);
	pg_assert_same($now - 180, $result['data']['read_to']);
	pg_assert_same(3, count($result['data']['packages']));
	pg_assert_same(2, count($calls));
	pg_assert_same('eu', $calls[0]['region']);
	pg_assert_same(pg_amazon_orders_path('A1PA6795UKMFR9', $since - 300, $now - 180), $calls[0]['path']);
	pg_assert_same(pg_amazon_orders_path('A1PA6795UKMFR9', $since - 300, $now - 180, 'NEXT-PAGE-TOKEN'), $calls[1]['path']);
	pg_assert_true(strpos($result['data']['packages'][1]['notice'], 'Seller Central') !== false);
	// A window read in one pass leaves nothing to resume and writes nothing.
	pg_assert_same(array(), $writes);
}

// Not due: no call and the cursor kept. The rate limit keeps what was read
// with no error; another fault keeps it with its error.
function test_amazon_orders_pull_keeps_the_pace()
{
	$now = 1764300000;
	$calls = array();
	$text = '';
	$writes = array();
	$result = mp_amazon_pull_orders(amazon_orders_account(), $now - 120, amazon_orders_call(array(), $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_true($result['ok']);
	pg_assert_false($result['data']['complete']);
	pg_assert_same(0, count($calls));

	$calls = array();
	$result = mp_amazon_pull_orders(amazon_orders_account(), $now - 3600,
		amazon_orders_call(array(array(200, 'orders.json'), array(429, 'quota-exceeded.json')), $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_true($result['ok']);
	pg_assert_false($result['data']['complete']);
	pg_assert_false(isset($result['data']['read_to']));
	pg_assert_same(1, count($result['data']['packages']));
	pg_assert_same('NEXT-PAGE-TOKEN', amazon_orders_resume($text)['next_token']);

	$calls = array();
	$text = '';
	$result = mp_amazon_pull_orders(amazon_orders_account(), $now - 3600,
		amazon_orders_call(array(array(200, 'orders.json'), array(503, array())), $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);
	pg_assert_false($result['data']['complete']);
	pg_assert_same(1, count($result['data']['packages']));
}

// The pass a cursor and a stored state ask for: the state's window and
// token while it is the cursor's and younger than 12 hours; else a window
// cut from the cursor, halved after a stale state, never under 15 minutes.
function test_amazon_orders_pass_from_the_resume_state()
{
	$now = 1764300000;
	$since = $now - 3 * 86400;
	$state = array('since' => $since, 'after' => $since - 300, 'before' => $since + 86400,
		'next_token' => 'TOKEN-3', 'saved' => $now - 600);

	pg_assert_same(array('start' => $since - 300, 'end' => $since + 86400, 'token' => 'TOKEN-3', 'span' => 0, 'resumed' => true),
		pg_amazon_order_pass($state, $since, $now));

	// No state, or another cursor's ("Try again" moved it): cut from the cursor.
	pg_assert_same(array('start' => $since - 300, 'end' => $since + 86400, 'token' => '', 'span' => 0, 'resumed' => false),
		pg_amazon_order_pass(null, $since, $now));
	pg_assert_same(array('start' => $since - 3600 - 300, 'end' => $since - 3600 + 86400, 'token' => '', 'span' => 0, 'resumed' => false),
		pg_amazon_order_pass($state, $since - 3600, $now));

	// Stale: half the day.
	$stale = $state;
	$stale['saved'] = $now - 43200;
	pg_assert_same(array('start' => $since - 300, 'end' => $since + 43200, 'token' => '', 'span' => 43200, 'resumed' => false),
		pg_amazon_order_pass($stale, $since, $now));

	// A kept span without a token is cut at that span; a stale one halves it.
	pg_assert_same(array('start' => $since - 300, 'end' => $since + 1800, 'token' => '', 'span' => 1800, 'resumed' => false),
		pg_amazon_order_pass(array('since' => $since, 'span' => 1800), $since, $now));
	$stale['span'] = 1200;
	pg_assert_same(900, pg_amazon_order_pass($stale, $since, $now)['span']);
	pg_assert_same(900, pg_amazon_order_span_halved(array('since' => $since, 'span' => 900), $since));
	pg_assert_same(43200, pg_amazon_order_span_halved(array(), $since));

	// A state from the future or with a broken window is not resumed.
	$future = $state;
	$future['saved'] = $now + 60;
	pg_assert_false(pg_amazon_order_pass($future, $since, $now)['resumed']);
	$broken = $state;
	$broken['before'] = $broken['after'];
	pg_assert_false(pg_amazon_order_pass($broken, $since, $now)['resumed']);

	// Not due without a state to resume.
	pg_assert_same(null, pg_amazon_order_pass(null, $now - 120, $now));
}

function test_amazon_orders_resume_state_and_credentials()
{
	pg_assert_same(array('since' => 10, 'after' => 5, 'before' => 99, 'next_token' => 'T', 'saved' => 50),
		pg_amazon_order_resume_state(10, 5, 99, 'T', 0, 50));
	pg_assert_same(array('since' => 10, 'span' => 900),
		pg_amazon_order_resume_state(10, 5, 99, '', 900, 50));
	pg_assert_same(null, pg_amazon_order_resume_state(10, 5, 99, '', 0, 50));

	$credentials = array('seller_id' => 'S', 'order_pull_resume' => array('since' => 1));
	pg_assert_same(array('seller_id' => 'S'), pg_amazon_credentials_resume($credentials, null));
	pg_assert_same(array('seller_id' => 'S', 'order_pull_resume' => array('since' => 2)),
		pg_amazon_credentials_resume($credentials, array('since' => 2)));
}

// A window of three pages read over two passes: the first is cut by the
// rate limit and keeps its token; the second goes on from it, moves the
// cursor and removes the state.
function test_amazon_orders_pull_resumes_its_window()
{
	$now = 1764300000;
	$since = $now - 3 * 86400;
	$text = json_encode(amazon_orders_account()['credentials']);
	$writes = array();
	$calls = array();

	$result = mp_amazon_pull_orders(amazon_orders_account(), $since,
		amazon_orders_call(array(array(200, 'orders.json'), array(429, 'quota-exceeded.json')), $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_true($result['ok']);
	pg_assert_false($result['data']['complete']);
	pg_assert_same(array('since' => $since, 'after' => $since - 300, 'before' => $since + 86400,
		'next_token' => 'NEXT-PAGE-TOKEN', 'saved' => $now), amazon_orders_resume($text));
	pg_assert_same('A2EXAMPLE1SELLER', json_decode($text, true)['seller_id']);

	// The next pass, three minutes on, asks the second page of the same window.
	$calls = array();
	$page = array('orders' => array(), 'pagination' => array('nextToken' => 'TOKEN-3'));
	$result = mp_amazon_pull_orders(amazon_orders_account(), $since,
		amazon_orders_call(array(array(200, $page), array(200, 'orders-no-address.json')), $calls), $now + 180,
		amazon_orders_store($text, $writes));

	pg_assert_same(pg_amazon_orders_path('A1PA6795UKMFR9', $since - 300, $since + 86400, 'NEXT-PAGE-TOKEN'), $calls[0]['path']);
	pg_assert_same(pg_amazon_orders_path('A1PA6795UKMFR9', $since - 300, $since + 86400, 'TOKEN-3'), $calls[1]['path']);
	pg_assert_true($result['data']['complete']);
	pg_assert_same($since + 86400, $result['data']['read_to']);
	pg_assert_same(null, amazon_orders_resume($text));
	pg_assert_same('A2EXAMPLE1SELLER', json_decode($text, true)['seller_id']);
}

// The 20-page cap keeps the token it would have asked next.
function test_amazon_orders_pull_cap_keeps_the_token()
{
	$now = 1764300000;
	$since = $now - 3 * 86400;
	$text = '';
	$writes = array();
	$calls = array();
	$answers = array();

	for ($i = 1; $i <= 20; $i++) {
		$answers[] = array(200, array('orders' => array(), 'pagination' => array('nextToken' => 'TOKEN-' . ($i + 1))));
	}

	$result = mp_amazon_pull_orders(amazon_orders_account(), $since, amazon_orders_call($answers, $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_same(20, count($calls));
	pg_assert_false($result['data']['complete']);
	pg_assert_same('TOKEN-21', amazon_orders_resume($text)['next_token']);
}

// A refused token drops the state and keeps half the window's length; the
// next pass cuts that half from the cursor.
function test_amazon_orders_pull_refused_token_halves_the_window()
{
	$now = 1764300000;
	$since = $now - 3 * 86400;
	$text = json_encode(array('marketplace' => 'A1PA6795UKMFR9', 'order_pull_resume' => array('since' => $since,
		'after' => $since - 300, 'before' => $since + 86400, 'next_token' => 'GONE', 'saved' => $now - 3600)));
	$writes = array();
	$calls = array();

	$result = mp_amazon_pull_orders(amazon_orders_account(), $since,
		amazon_orders_call(array(array(400, 'pagination-token-invalid.json')), $calls), $now,
		amazon_orders_store($text, $writes));

	pg_assert_true($result['ok']);
	pg_assert_false($result['data']['complete']);
	pg_assert_same(array('since' => $since, 'span' => 43200), amazon_orders_resume($text));

	$calls = array();
	$result = mp_amazon_pull_orders(amazon_orders_account(), $since,
		amazon_orders_call(array(array(200, 'orders-no-address.json')), $calls), $now + 180,
		amazon_orders_store($text, $writes));

	pg_assert_same(pg_amazon_orders_path('A1PA6795UKMFR9', $since - 300, $since + 43200), $calls[0]['path']);
	pg_assert_same($since + 43200, $result['data']['read_to']);
	pg_assert_same(null, amazon_orders_resume($text));
}

// A settings save between the read and the write wins: the state is lost
// and the next pass starts the window again.
function test_amazon_orders_pull_settings_save_wins()
{
	$now = 1764300000;
	$since = $now - 3 * 86400;
	$text = json_encode(array('marketplace' => 'A1PA6795UKMFR9'));
	$writes = array();
	$calls = array();
	$store = amazon_orders_store($text, $writes);
	$read = $store['read'];
	$store['read'] = function ($account_id) use ($read, &$text) {
		$values = $read($account_id);
		$text = json_encode(array('marketplace' => 'A1PA6795UKMFR9', 'seller_id' => 'NEW'));

		return $values;
	};

	$result = mp_amazon_pull_orders(amazon_orders_account(), $since,
		amazon_orders_call(array(array(200, 'orders.json'), array(429, 'quota-exceeded.json')), $calls), $now, $store);

	pg_assert_true($result['ok']);
	pg_assert_same(1, count($writes));
	pg_assert_same(null, amazon_orders_resume($text));
	pg_assert_same('NEW', json_decode($text, true)['seller_id']);
}

function test_amazon_orders_pull_without_marketplace()
{
	$calls = array();
	$text = '';
	$writes = array();
	$result = mp_amazon_pull_orders(array('id' => 7, 'provider' => 'amazon', 'credentials' => array()), 0, amazon_orders_call(array(), $calls), 1764300000,
		amazon_orders_store($text, $writes));

	pg_assert_false($result['ok']);
	pg_assert_same(0, count($calls));
}

function test_amazon_orders_carrier_and_body()
{
	pg_assert_same(array('code' => 'UPS', 'name' => ''), pg_amazon_carrier('ups', 'UPS'));
	pg_assert_same(array('code' => 'Royal Mail', 'name' => ''), pg_amazon_carrier('royalmail', 'Royal Mail'));
	pg_assert_same(array('code' => 'Other', 'name' => 'Yurtiçi Kargo'), pg_amazon_carrier('yurtici', 'Yurtiçi Kargo'));
	pg_assert_same(null, pg_amazon_carrier('', ''));

	$package = array('lines' => array(array('remote_line_id' => '111', 'quantity' => 2), array('remote_line_id' => '', 'quantity' => 1)));

	pg_assert_same(array('marketplaceId' => 'A1PA6795UKMFR9', 'packageDetail' => array(
		'packageReferenceId' => '1', 'carrierCode' => 'Other', 'trackingNumber' => 'YK123',
		'shipDate' => '2025-11-28T03:20:00Z', 'orderItems' => array(array('orderItemId' => '111', 'quantity' => 2)),
		'carrierName' => 'Yurtiçi Kargo')),
		pg_amazon_shipment_body($package, 'A1PA6795UKMFR9', ' YK123 ', pg_amazon_carrier('yurtici', 'Yurtiçi Kargo'), 1764300000));

	pg_assert_same(null, pg_amazon_shipment_body($package, 'A1PA6795UKMFR9', '', pg_amazon_carrier('ups', ''), 1));
	pg_assert_same(null, pg_amazon_shipment_body($package, 'A1PA6795UKMFR9', 'YK1', null, 1));
	pg_assert_same(null, pg_amazon_shipment_body(array('lines' => array()), 'A1PA6795UKMFR9', 'YK1', pg_amazon_carrier('ups', ''), 1));
}

function test_amazon_orders_ship_package()
{
	$package = array('remote_package_id' => '302-1234567-1234567', 'lines' => array(array('remote_line_id' => '11122233344455', 'quantity' => 2)),
		'parcel' => array('number' => '1Z999AA10123456784', 'url' => 'https://www.ups.com/track?tracknum=1Z999AA10123456784', 'carrier' => 'ups', 'carrier_name' => 'UPS'));

	$calls = array();
	$result = mp_amazon_ship_package(amazon_orders_account(), $package, '', amazon_orders_call(array(array(204, array())), $calls), 1764300000);

	pg_assert_true($result['ok']);
	pg_assert_same('SHIPPED', $result['data']['remote_status']);
	pg_assert_same('POST', $calls[0]['method']);
	pg_assert_same('eu', $calls[0]['region']);
	pg_assert_same('/orders/v0/orders/302-1234567-1234567/shipmentConfirmation', $calls[0]['path']);
	pg_assert_same('UPS', $calls[0]['body']['packageDetail']['carrierCode']);
	pg_assert_same('A1PA6795UKMFR9', $calls[0]['body']['marketplaceId']);

	// Amazon's refusal is kept, not retried.
	$calls = array();
	$refused = mp_amazon_ship_package(amazon_orders_account(), $package, '', amazon_orders_call(array(array(400, 'shipment-error.json')), $calls), 1);
	pg_assert_false($refused['ok']);
	pg_assert_false($refused['retry']);
	pg_assert_true(strpos($refused['error'], 'order item id') !== false);

	// No answer or no connection waits for the next pass.
	$calls = array();
	pg_assert_true(mp_amazon_ship_package(amazon_orders_account(), $package, '', amazon_orders_call(array(array(-1, array())), $calls), 1)['retry']);

	// No carrier named: no call.
	$calls = array();
	$package['parcel'] = array('number' => '123', 'carrier' => '', 'carrier_name' => '');
	pg_assert_false(mp_amazon_ship_package(amazon_orders_account(), $package, '', amazon_orders_call(array(), $calls), 1)['ok']);
	pg_assert_same(0, count($calls));
}
