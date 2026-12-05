<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for eBay orders (includes/fn/ebay.php and the connector's
 * pull_orders, order_stage and ship_package): the window the feed is asked
 * on, an order as the importer's package in its own currency and minor
 * units, unpaid and cancelled orders, paging, and the shipment sent back
 * with carrier and tracking number.
 *
 * eBay is never called. The answers in tests/fixtures/ebay/orders*.json and
 * fulfillment-error.json follow the response shapes of eBay's public
 * Fulfillment API documentation (November 2026) and have not been recorded
 * from a live account.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/ebay.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ebay.php');

function ebay_orders_test_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/ebay/' . $name), true);
}

// A call answering each GET from $answers in turn (array(status, data)) and
// writing each call into $calls.
function ebay_orders_test_call($answers, &$calls)
{
	return function ($method, $path, $body = null) use (&$answers, &$calls) {
		$calls[] = array('call' => $method . ' ' . $path, 'body' => $body);
		$answer = $answers ? array_shift($answers) : array(200, ebay_orders_test_fixture('orders-empty.json'));

		return array('ok' => ($answer[0] >= 200 && $answer[0] < 300), 'status' => $answer[0],
			'data' => is_array($answer[1]) ? $answer[1] : array(), 'error' => '');
	};
}

function ebay_orders_test_account()
{
	return array('id' => 7, 'provider' => 'ebay', 'credentials' => array('environment' => 'production', 'site' => 'EBAY_DE'));
}

// The account's stored credentials as a fake of mp_account_credentials_store():
// $text is the stored JSON, each write that went through lands in $writes.
function ebay_orders_test_store(&$text, &$writes)
{
	return array(
		'read' => function ($account_id) use (&$text) {
			$values = json_decode((string) $text, true);

			return array('stored' => (string) $text, 'credentials' => is_array($values) ? $values : array());
		},
		'write' => function ($account_id, $stored, $credentials) use (&$text, &$writes) {
			if ((string) $stored !== (string) $text) {
				return false;
			}

			$text = json_encode($credentials);
			$writes[] = $credentials;

			return true;
		}
	);
}

// The resume state the fake store holds, or null.
function ebay_orders_test_resume($text)
{
	$values = json_decode((string) $text, true);

	return isset($values['order_pull_resume']) ? $values['order_pull_resume'] : null;
}

// A page of $count paid orders with eBay's total, each order id unique.
function ebay_orders_test_page($total, $count = 1)
{
	static $serial = 0;
	$data = ebay_orders_test_fixture('orders.json');
	$order = $data['orders'][0];
	$data['total'] = $total;
	$data['orders'] = array();

	for ($i = 0; $i < $count; $i++) {
		$serial++;
		$order['orderId'] = 'R-' . $serial;
		$data['orders'][] = $order;
	}

	return $data;
}

function ebay_orders_test_offset($call)
{
	return preg_match('/&offset=(\d+)$/', $call['call'], $m) ? (int) $m[1] : -1;
}

function test_ebay_orders_connector_names_the_order_entries()
{
	pg_assert_true(mp_can('ebay', 'pull_orders'));
	pg_assert_true(mp_can('ebay', 'order_stage'));
	pg_assert_true(mp_can('ebay', 'ship_package'));
	pg_assert_false(mp_can('ebay', 'approve_lines'), 'eBay has no acceptance step');
	pg_assert_true(mp_account_ships_itself(ebay_orders_test_account()), 'an eBay seller always ships with a carrier of its own');
	pg_assert_false(mp_account_ships_itself(array('provider' => 'trendyol', 'credentials' => array())));
}

function test_ebay_orders_minor_units_round_half_away_from_zero()
{
	pg_assert_same(7980, pg_ebay_minor(array('value' => '79.80', 'currency' => 'EUR')));
	pg_assert_same(1999, pg_ebay_minor(array('value' => '19.99')));
	pg_assert_same(500, pg_ebay_minor(array('value' => '-5.00')), 'a discount given as a negative amount');
	pg_assert_same(1, pg_ebay_minor(array('value' => '0.005')));
	pg_assert_same(0, pg_ebay_minor(null));
	pg_assert_same(0, pg_ebay_minor(array('value' => 'abc')));
}

function test_ebay_orders_window()
{
	$now = 1795000000;

	pg_assert_same(array($now - 604800 - 300, $now), pg_ebay_order_window(0, $now), 'a first pull reads a week');
	pg_assert_same(array($now - 3600 - 300, $now), pg_ebay_order_window($now - 3600, $now), 'five minutes of overlap');

	$old = pg_ebay_order_window($now - 200 * 86400, $now);
	pg_assert_same($now - 90 * 86400 + 3600, $old[0], 'never older than the ninety days the feed keeps');
	pg_assert_same($old[0] + 604800, $old[1], 'a backlog is read a week a pass');
	pg_assert_same(array($now - 30 * 86400 - 300, $now - 23 * 86400), pg_ebay_order_window($now - 30 * 86400, $now));
}

function test_ebay_orders_path()
{
	$path = pg_ebay_orders_path(1795000000, 1795003600, 200);

	pg_assert_same('/sell/fulfillment/v1/order?filter=' . rawurlencode('lastmodifieddate:[' . gmdate('Y-m-d\TH:i:s', 1795000000) . '.000Z..'
		. gmdate('Y-m-d\TH:i:s', 1795003600) . '.000Z]') . '&limit=200&offset=200', $path);
}

function test_ebay_orders_package_of_a_paid_order()
{
	$data = ebay_orders_test_fixture('orders.json');
	$package = pg_ebay_order_package($data['orders'][0]);

	pg_assert_same('12-11111-22222', $package['remote_order_id']);
	pg_assert_same('12-11111-22222', $package['remote_package_id']);
	pg_assert_same('NOT_STARTED', $package['remote_status']);
	pg_assert_same(pg_ebay_seconds('2026-11-26T09:15:00.000Z'), $package['placed_at'], 'the modification time, the feed\'s scale');
	pg_assert_same(pg_ebay_seconds('2026-11-26T09:12:30.000Z'), $package['ordered_at'], 'the creation time dates the order');
	pg_assert_same('EUR', $package['currency'], 'the order\'s own currency');
	pg_assert_same(499, $package['shipping_cost']);

	pg_assert_same('Anna Maria', $package['customer']['first_name']);
	pg_assert_same('Schmidt', $package['customer']['last_name']);
	pg_assert_same('a1b2c3d4e5@members.ebay.com', $package['customer']['email']);
	pg_assert_same('+49 30 1234567', $package['customer']['phone']);

	pg_assert_same('Hauptstr. 1', $package['shipping_address']['address_1']);
	pg_assert_same('Hinterhaus', $package['shipping_address']['address_2']);
	pg_assert_same('Berlin', $package['shipping_address']['city']);
	pg_assert_same('BE', $package['shipping_address']['state']);
	pg_assert_same('10115', $package['shipping_address']['zip']);
	pg_assert_same('DE', $package['shipping_address']['country']);
	pg_assert_same($package['shipping_address'], $package['billing'], 'eBay gives no billing address; the delivery one stands in');

	pg_assert_same(1, count($package['lines']));
	$line = $package['lines'][0];
	pg_assert_same('10000000001001', $line['remote_line_id']);
	pg_assert_same('CHAIR-RED', $line['code'], 'the SKU the listing was sent with, the product\'s name here');
	pg_assert_same(2, $line['quantity']);
	pg_assert_same(3990, $line['price'], 'per unit');
	pg_assert_same(0, $line['tax']);
	pg_assert_same(500, $line['discount_total']);
	pg_assert_same(250, $line['discount']);

	$totals = mp_order_totals($package['lines'], $package['shipping_cost']);
	pg_assert_same(7979, $totals['total'], 'the total eBay gives');
}

// An account deletion notice names the buyer by eBay username and finds
// their orders by the contact's nickname (pg_ebay_buyer_orders()), so the
// package carries the username and the importer writes it there.
function test_ebay_orders_package_carries_the_buyer_username()
{
	$data = ebay_orders_test_fixture('orders.json');
	$package = pg_ebay_order_package($data['orders'][0]);

	pg_assert_same('buyer_one', $package['customer']['nickname']);
	pg_assert_same('buyer_one', mp_order_nickname($package['customer']), 'the contact\'s nickname');
	pg_assert_same(str_repeat('n', 50), mp_order_nickname(array('nickname' => ' ' . str_repeat('n', 60) . ' ')), 'the column\'s 50 characters, as the notice is matched');
	pg_assert_same('', mp_order_nickname(array('first_name' => 'Anna')), 'a marketplace that names none');

	$order = $data['orders'][0];
	unset($order['buyer']);
	pg_assert_same('', pg_ebay_order_package($order)['customer']['nickname']);
}

function test_ebay_orders_unpaid_order_is_not_a_package()
{
	$data = ebay_orders_test_fixture('orders.json');

	pg_assert_same(null, pg_ebay_order_package($data['orders'][1]), 'it comes back once paid: paying changes it');
	pg_assert_same(null, pg_ebay_order_package(array('lineItems' => array())), 'no order id');
}

function test_ebay_orders_status_and_stage()
{
	$data = ebay_orders_test_fixture('orders.json');

	pg_assert_same('CANCELED', pg_ebay_order_status($data['orders'][2]));
	pg_assert_same('cancelled', mp_ebay_order_stage('CANCELED'));
	pg_assert_same('open', mp_ebay_order_stage('NOT_STARTED'));
	pg_assert_same('open', mp_ebay_order_stage('IN_PROGRESS'), 'part of it shipped');
	pg_assert_same('shipped', mp_ebay_order_stage('FULFILLED'));
	pg_assert_same('open', mp_ebay_order_stage(''));

	// A cancellation asked for but not granted leaves the order open.
	pg_assert_same('NOT_STARTED', pg_ebay_order_status(array('orderFulfillmentStatus' => 'NOT_STARTED',
		'cancelStatus' => array('cancelState' => 'IN_PROGRESS'))));
}

function test_ebay_orders_pull_reads_one_page()
{
	$calls = array();
	$text = '{}';
	$writes = array();
	$now = pg_ebay_seconds('2026-11-27T10:00:00.000Z');
	$call = ebay_orders_test_call(array(array(200, ebay_orders_test_fixture('orders.json'))), $calls);

	$result = mp_ebay_pull_orders(ebay_orders_test_account(), $now - 3600, $call, $now, ebay_orders_test_store($text, $writes));

	pg_assert_true($result['ok']);
	pg_assert_true($result['data']['complete']);
	pg_assert_same($now, $result['data']['read_to']);
	pg_assert_same(1, count($calls), 'three orders of three: no second page');
	pg_assert_same(0, strpos($calls[0]['call'], 'GET /sell/fulfillment/v1/order?filter='));

	$ids = array_column($result['data']['packages'], 'remote_package_id');
	pg_assert_same(array('12-11111-22222', '12-55555-66666'), $ids, 'the unpaid order is left for later');
}

function test_ebay_orders_pull_walks_pages_and_keeps_what_it_read_on_a_fault()
{
	$calls = array();
	$text = '{}';
	$writes = array();
	$now = pg_ebay_seconds('2026-11-27T10:00:00.000Z');
	$page = ebay_orders_test_fixture('orders.json');
	$page['total'] = 450;
	$page['orders'] = array_slice($page['orders'], 0, 1);

	$call = ebay_orders_test_call(array(array(200, $page), array(503, ebay_orders_test_fixture('error-system.json'))), $calls);

	$result = mp_ebay_pull_orders(ebay_orders_test_account(), $now - 3600, $call, $now, ebay_orders_test_store($text, $writes));

	pg_assert_false($result['ok']);
	pg_assert_true($result['retry']);
	pg_assert_false($result['data']['complete'], 'the cursor stays');
	pg_assert_same(1, count($result['data']['packages']), 'the first page is still imported');
	pg_assert_same(2, count($calls));
	pg_assert_true(strpos($calls[1]['call'], '&offset=200') !== false);
	pg_assert_same(200, ebay_orders_test_resume($text)['offset'], 'the next pass goes on from the page that failed');
}

function test_ebay_orders_window_with_a_shorter_reach()
{
	$now = 1795000000;
	$since = $now - 30 * 86400;

	pg_assert_same(array($since - 300, $since + 3600), pg_ebay_order_window($since, $now, 3600), 'a kept span cuts the window short');
	pg_assert_same(pg_ebay_order_window($since, $now), pg_ebay_order_window($since, $now, 0), 'span 0 is a week');
}

// The pass a cursor and a stored state ask for: the state's window from its
// offset while it belongs to the cursor and is fresh, else a cut window.
function test_ebay_orders_pass_from_the_resume_state()
{
	$now = 1795000000;
	$since = $now - 30 * 86400;
	$window = pg_ebay_order_window($since, $now);
	$state = array('since' => $since, 'after' => $window[0], 'before' => $window[1], 'offset' => 10000, 'total' => 12000, 'saved' => $now - 600);

	pg_assert_same(array('start' => $window[0], 'end' => $window[1], 'offset' => 0, 'total' => 0, 'span' => 0, 'resumed' => false),
		pg_ebay_order_pass(null, $since, $now), 'no state: the window from the cursor');

	pg_assert_same(array('start' => $window[0], 'end' => $window[1], 'offset' => 10000, 'total' => 12000, 'span' => 0, 'resumed' => true),
		pg_ebay_order_pass($state, $since, $now), 'the kept window from its offset');

	$other = pg_ebay_order_pass($state, $since + 3600, $now);
	pg_assert_false($other['resumed'], 'a state of another cursor is ignored');
	pg_assert_same(0, $other['span']);

	$stale = $state;
	$stale['saved'] = $now - 43200;
	$pass = pg_ebay_order_pass($stale, $since, $now);
	pg_assert_false($pass['resumed'], 'a state twelve hours old is dropped');
	pg_assert_same(302400, $pass['span'], 'and the window reaches half as far');
	pg_assert_same($since + 302400, $pass['end']);

	$old = $state;
	$old['after'] = $now - 7776000;
	pg_assert_false(pg_ebay_order_pass($old, $since, $now)['resumed'], 'a window eBay no longer keeps is not asked again');

	$kept = pg_ebay_order_pass(array('since' => $since, 'span' => 1800), $since, $now);
	pg_assert_same(array($since - 300, $since + 1800), array($kept['start'], $kept['end']), 'a kept span cuts at that span');

	pg_assert_same(900, pg_ebay_order_span_halved(array('span' => 1000), $since), 'never under fifteen minutes');
	pg_assert_same(302400, pg_ebay_order_span_halved(null, $since));
}

function test_ebay_orders_resume_state_and_offset()
{
	pg_assert_same(array('since' => 5, 'after' => 1, 'before' => 9, 'offset' => 400, 'total' => 900, 'saved' => 7),
		pg_ebay_order_resume_state(5, 1, 9, 400, 900, 0, 7));
	pg_assert_same(null, pg_ebay_order_resume_state(5, 1, 9, 0, 900, 0, 7), 'nothing read: nothing to keep');
	pg_assert_same(array('since' => 5, 'span' => 1800), pg_ebay_order_resume_state(5, 1, 9, 0, 0, 1800, 7));

	pg_assert_same(9950, pg_ebay_order_resume_offset(10000, 12000, 11950), 'fifty orders left the window: fifty back');
	pg_assert_same(10000, pg_ebay_order_resume_offset(10000, 12000, 12000));
	pg_assert_same(0, pg_ebay_order_resume_offset(100, 12000, 100));

	pg_assert_same(array('site' => 'EBAY_DE', 'order_pull_resume' => array('since' => 1)),
		pg_ebay_credentials_resume(array('site' => 'EBAY_DE'), array('since' => 1)));
	pg_assert_same(array('site' => 'EBAY_DE'), pg_ebay_credentials_resume(array('site' => 'EBAY_DE', 'order_pull_resume' => array()), null));
}

// A window of 10,100 orders: fifty pages in the first pass, the last page in
// the second, and only then the cursor moves.
function test_ebay_orders_pull_resumes_its_window()
{
	$calls = array();
	$text = '{"site":"EBAY_DE"}';
	$writes = array();
	$now = pg_ebay_seconds('2026-11-27T10:00:00.000Z');
	$since = $now - 30 * 86400;
	$window = pg_ebay_order_window($since, $now);
	$answers = array();

	for ($i = 0; $i < 50; $i++) {
		$answers[] = array(200, ebay_orders_test_page(10100));
	}

	$first = mp_ebay_pull_orders(ebay_orders_test_account(), $since, ebay_orders_test_call($answers, $calls), $now, ebay_orders_test_store($text, $writes));

	pg_assert_true($first['ok']);
	pg_assert_false($first['data']['complete'], 'the page cap: the cursor stays');
	pg_assert_false(isset($first['data']['read_to']));
	pg_assert_same(50, count($first['data']['packages']));
	pg_assert_same(50, count($calls));
	pg_assert_same(array('since' => $since, 'after' => $window[0], 'before' => $window[1], 'offset' => 10000, 'total' => 10100, 'saved' => $now),
		ebay_orders_test_resume($text));
	pg_assert_same(1, count($writes));

	$calls = array();
	$later = $now + 600;
	$second = mp_ebay_pull_orders(ebay_orders_test_account(), $since, ebay_orders_test_call(array(array(200, ebay_orders_test_page(10100))), $calls),
		$later, ebay_orders_test_store($text, $writes));

	pg_assert_true($second['ok']);
	pg_assert_true($second['data']['complete']);
	pg_assert_same($window[1], $second['data']['read_to'], 'the kept window\'s end, not the new now');
	pg_assert_same(1, count($calls));
	pg_assert_same(10000, ebay_orders_test_offset($calls[0]));
	pg_assert_true(strpos($calls[0]['call'], rawurlencode(pg_ebay_iso_time($window[1]))) !== false, 'the same window is asked');
	pg_assert_same(null, ebay_orders_test_resume($text), 'the state is removed');
	pg_assert_same('EBAY_DE', json_decode($text, true)['site'], 'the rest of the credentials stay');
}

// Orders modified since the offset was kept left the window and moved the
// rest forward: the pass goes back by as many before reading on.
function test_ebay_orders_pull_goes_back_by_the_orders_that_left()
{
	$calls = array();
	$now = pg_ebay_seconds('2026-11-27T10:00:00.000Z');
	$since = $now - 30 * 86400;
	$window = pg_ebay_order_window($since, $now);
	$text = json_encode(array('order_pull_resume' => array('since' => $since, 'after' => $window[0], 'before' => $window[1],
		'offset' => 10000, 'total' => 10100, 'saved' => $now - 600)));
	$writes = array();

	$result = mp_ebay_pull_orders(ebay_orders_test_account(), $since,
		ebay_orders_test_call(array(array(200, ebay_orders_test_page(10060)), array(200, ebay_orders_test_page(10060))), $calls),
		$now, ebay_orders_test_store($text, $writes));

	pg_assert_true($result['data']['complete']);
	pg_assert_same(array(10000, 9960), array_map('ebay_orders_test_offset', $calls));
	pg_assert_same(1, count($result['data']['packages']), 'the page before the step back is not imported twice');
}

// eBay refuses the kept offset: the state is dropped and the next window
// reaches half as far past the cursor.
function test_ebay_orders_pull_refused_offset_halves_the_window()
{
	$calls = array();
	$now = pg_ebay_seconds('2026-11-27T10:00:00.000Z');
	$since = $now - 30 * 86400;
	$window = pg_ebay_order_window($since, $now);
	$text = json_encode(array('order_pull_resume' => array('since' => $since, 'after' => $window[0], 'before' => $window[1],
		'offset' => 10000, 'total' => 10100, 'saved' => $now - 600)));
	$writes = array();

	$result = mp_ebay_pull_orders(ebay_orders_test_account(), $since,
		ebay_orders_test_call(array(array(400, ebay_orders_test_fixture('error-system.json'))), $calls), $now, ebay_orders_test_store($text, $writes));

	pg_assert_true($result['ok'], 'a refused offset is not the account\'s fault');
	pg_assert_false($result['data']['complete']);
	pg_assert_same(array('since' => $since, 'span' => 302400), ebay_orders_test_resume($text));

	$calls = array();
	mp_ebay_pull_orders(ebay_orders_test_account(), $since, ebay_orders_test_call(array(), $calls), $now, ebay_orders_test_store($text, $writes));
	pg_assert_same(0, ebay_orders_test_offset($calls[0]));
	pg_assert_true(strpos($calls[0]['call'], rawurlencode(pg_ebay_iso_time($since + 302400))) !== false, 'half a week past the cursor');
	pg_assert_same(null, ebay_orders_test_resume($text), 'a window read through clears the span');
}

// A settings save between the read and the write wins: the state is lost.
function test_ebay_orders_pull_settings_save_wins()
{
	$calls = array();
	$text = '{"site":"EBAY_DE"}';
	$writes = array();
	$now = pg_ebay_seconds('2026-11-27T10:00:00.000Z');
	$store = ebay_orders_test_store($text, $writes);
	$read = $store['read'];
	$store['read'] = function ($account_id) use ($read, &$text) {
		$stored = $read($account_id);
		$text = '{"site":"EBAY_US"}';

		return $stored;
	};

	mp_ebay_pull_orders(ebay_orders_test_account(), $now - 3600,
		ebay_orders_test_call(array(array(200, ebay_orders_test_page(450)), array(503, ebay_orders_test_fixture('error-system.json'))), $calls), $now, $store);

	pg_assert_same('{"site":"EBAY_US"}', $text);
	pg_assert_same(array(), $writes);
}

function test_ebay_orders_pull_without_connection()
{
	$text = '{}';
	$writes = array();
	$result = mp_ebay_pull_orders(ebay_orders_test_account(), 0, false, null, ebay_orders_test_store($text, $writes));

	pg_assert_false($result['ok']);
}

function test_ebay_orders_carrier_code()
{
	pg_assert_same('DHL', pg_ebay_carrier_code('dhl', 'DHL'));
	pg_assert_same('DeutschePost', pg_ebay_carrier_code('deutschepost', 'Deutsche Post'));
	pg_assert_same('RoyalMail', pg_ebay_carrier_code('royalmail', 'Royal Mail'));
	pg_assert_same('FedEx', pg_ebay_carrier_code('fedex', 'FedEx'));
	pg_assert_same('Hermes', pg_ebay_carrier_code('', 'Hermes'), 'a carrier typed on the row is sent as typed');
	pg_assert_same('Yurtiçi Kargo', pg_ebay_carrier_code('yurtici', 'Yurtiçi Kargo'));
	pg_assert_same('', pg_ebay_carrier_code('', ''));
}

function test_ebay_orders_fulfillment_body()
{
	$package = array('remote_package_id' => '12-11111-22222', 'lines' => array(
		array('remote_line_id' => '10000000001001', 'quantity' => 2),
		array('remote_line_id' => '', 'quantity' => 1),
	));

	$body = pg_ebay_fulfillment_body($package, ' 00340434161234567890 ', 'DHL', 1795000000);

	pg_assert_same(array(array('lineItemId' => '10000000001001', 'quantity' => 2)), $body['lineItems']);
	pg_assert_same('00340434161234567890', $body['trackingNumber']);
	pg_assert_same('DHL', $body['shippingCarrierCode']);
	pg_assert_same(gmdate('Y-m-d\TH:i:s', 1795000000) . '.000Z', $body['shippedDate']);

	pg_assert_same(null, pg_ebay_fulfillment_body($package, '', 'DHL', 1795000000), 'no number');
	pg_assert_same(null, pg_ebay_fulfillment_body($package, '123', '', 1795000000), 'no carrier');
	pg_assert_same(null, pg_ebay_fulfillment_body(array('remote_package_id' => 'x', 'lines' => array()), '123', 'DHL', 1795000000), 'no line');
}

function test_ebay_orders_ship_package()
{
	$parcel = array('number' => '00340434161234567890', 'carrier' => 'dhl', 'carrier_name' => 'DHL', 'url' => 'https://example.com/t');
	$package = array('remote_package_id' => '12-11111-22222', 'remote_status' => 'NOT_STARTED',
		'lines' => array(array('remote_line_id' => '10000000001001', 'quantity' => 2)), 'parcel' => $parcel);

	$calls = array();
	$result = mp_ebay_ship_package(ebay_orders_test_account(), $package, $parcel['url'],
		ebay_orders_test_call(array(array(201, array())), $calls), 1795000000);

	pg_assert_true($result['ok']);
	pg_assert_same('FULFILLED', $result['data']['remote_status']);
	pg_assert_same('POST /sell/fulfillment/v1/order/12-11111-22222/shipping_fulfillment', $calls[0]['call']);
	pg_assert_same('DHL', $calls[0]['body']['shippingCarrierCode']);

	// eBay's refusal is written on the package; a fault waits for the next pass.
	$calls = array();
	$refused = mp_ebay_ship_package(ebay_orders_test_account(), $package, $parcel['url'],
		ebay_orders_test_call(array(array(400, ebay_orders_test_fixture('fulfillment-error.json'))), $calls), 1795000000);
	pg_assert_false($refused['ok']);
	pg_assert_false($refused['retry']);
	pg_assert_true(strpos($refused['error'], 'Invalid shipping carrier code.') !== false);

	$calls = array();
	$later = mp_ebay_ship_package(ebay_orders_test_account(), $package, $parcel['url'],
		ebay_orders_test_call(array(array(503, array())), $calls), 1795000000);
	pg_assert_true($later['retry']);

	// No carrier, no call.
	$calls = array();
	$none = mp_ebay_ship_package(ebay_orders_test_account(), array('parcel' => array('number' => '1', 'carrier' => '', 'carrier_name' => '')) + $package, $parcel['url'],
		ebay_orders_test_call(array(), $calls), 1795000000);
	pg_assert_false($none['ok']);
	pg_assert_same(0, count($calls));
}

function test_ebay_orders_ship_statuses()
{
	pg_assert_same(array('NOT_STARTED', 'IN_PROGRESS'), mp_ship_open_statuses('ebay'));
	pg_assert_same(array('Created', 'Picking', 'Invoiced'), mp_ship_open_statuses('trendyol'));
}

function test_ebay_orders_relay_address_matches_no_customer()
{
	pg_assert_false(mp_order_email_is_personal('a1b2c3d4e5@members.ebay.com'));
	pg_assert_true(mp_order_email_is_personal('anna@example.de'));
}
