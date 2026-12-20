<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Basit Kargo label driver (includes/shipping/basitkargo.php),
 * every operation called through pg_label_call(). Basit Kargo has no test
 * mode and is never called: a stand-in transport answers with the answers of
 * tests/fixtures/basitkargo/, built in the shape of its public reference
 * (basitkargo.com/api), and keeps the requests it was sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The driver file is loaded here, not by the first test that calls
// pg_label_call(): a test run on its own (a filter) must find its functions.
pg_label_load('basitkargo');

function carrier_label_basitkargo_test_fixture($name)
{
	return (string) file_get_contents(dirname(__FILE__) . '/fixtures/basitkargo/' . $name);
}

function carrier_label_basitkargo_test_account($changes = array())
{
	return array_merge(array(
		'api_token'  => 'bk-token-9876543210',
		'handler'    => 'ECONOMIC',
		'address_id' => '',
		'brand_id'   => '',
	), $changes);
}

// Answers each request with the next answer queued for it: "METHOD path"
// (the path without the API base) => list of array(status, body[, headers])
// or a fixture file name for a 200 answer. A request with nothing queued
// times out after it was sent.
function carrier_label_basitkargo_test_stub($answers)
{
	$GLOBALS['carrier_label_basitkargo_test_sent'] = array();

	pg_label_basitkargo_transport(function ($method, $url, $headers, $body) use (&$answers) {
		$path = (strncmp($url, 'https://basitkargo.com/api', 26) === 0) ? substr($url, 26) : $url;
		$key = $method . ' ' . $path;
		$GLOBALS['carrier_label_basitkargo_test_sent'][] = array('request' => $key, 'headers' => $headers, 'body' => ($body === null) ? null : json_decode($body, true));

		if (empty($answers[$key])) {
			return array('status' => 0, 'body' => '', 'error' => 'Operation timed out', 'sent' => true, 'headers' => '');
		}

		$answer = array_shift($answers[$key]);

		if (is_string($answer)) {
			$answer = array(200, carrier_label_basitkargo_test_fixture($answer));
		}

		return array('status' => $answer[0], 'body' => $answer[1], 'error' => '', 'sent' => true, 'headers' => isset($answer[2]) ? $answer[2] : '');
	});
}

function carrier_label_basitkargo_test_sent()
{
	return array_map(function ($sent) {
		return $sent['request'];
	}, $GLOBALS['carrier_label_basitkargo_test_sent']);
}

function carrier_label_basitkargo_test_done()
{
	pg_label_basitkargo_transport(null, true);
}

function carrier_label_basitkargo_test_shipment()
{
	return array(
		'order_number' => '10042',
		'recipient'    => array(
			'name'       => 'Ayşe Yılmaz',
			'email'      => 'ayse@example.com',
			'phone'      => '+905051234567',
			'address_1'  => 'Kıbrıs Şehitleri Cad. No: 12',
			'address_2'  => 'Daire 4',
			'city'       => 'Konak',
			'state'      => 'İzmir',
			'state_code' => 'TR-35',
			'zip'        => '35220',
			'country'    => 'TR',
		),
		'parcel'       => array('length' => 30, 'width' => 20, 'height' => 10.5, 'weight' => 1.25),
		'items'        => array(array('title' => 'Mug', 'quantity' => 2), array('title' => '', 'quantity' => 1)),
		'total'        => 34990,
		'currency'     => 'TRY',
	);
}

function test_carrier_label_basitkargo_is_a_builtin_driver()
{
	pg_assert_true(pg_label_driver('basitkargo') !== null);
	pg_assert_same(array('carriers' => array('yurtici', 'surat', 'aras', 'mng', 'ptt'), 'formats' => array('svg'), 'services' => array(), 'rates' => 'address', 'collects' => false), pg_label_info('basitkargo'));

	foreach (array('test', 'create', 'label', 'cancel', 'track') as $operation) {
		pg_assert_true(pg_label_can('basitkargo', $operation), $operation);
	}

	pg_assert_false(pg_label_can('basitkargo', 'pickup'));

	$fields = array();

	foreach (pg_label_fields('basitkargo') as $field) {
		$fields[$field['name']] = $field['type'];
	}

	pg_assert_same(array('api_token' => 'secret', 'handler' => 'text', 'address_id' => 'text', 'brand_id' => 'text'), $fields);
}

function test_carrier_label_basitkargo_test_reads_the_firm_status()
{
	carrier_label_basitkargo_test_stub(array('GET /firm/status' => array('firm_status.json')));

	$answer = pg_label_call('basitkargo', 'test', array(carrier_label_basitkargo_test_account()));
	$sent = $GLOBALS['carrier_label_basitkargo_test_sent'];
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same('Kurumsal (Onaylandı)', $answer['account']);
	pg_assert_contains('Authorization: Bearer bk-token-9876543210', $sent[0]['headers']);
}

// A service that echoes the token back cannot put it into the notice or the log.
function test_carrier_label_basitkargo_refused_token_is_masked()
{
	carrier_label_basitkargo_test_stub(array('GET /firm/status' => array(array(401, '{"message":"Geçersiz token: bk-token-9876543210"}'))));

	$answer = pg_label_call('basitkargo', 'test', array(carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_contains('Geçersiz token', $answer['error']);
	pg_assert_false(strpos(json_encode($answer), 'bk-token-9876543210'), 'the token is masked');
	pg_assert_contains('****', $answer['error']);
}

function test_carrier_label_basitkargo_create_opens_the_order_and_reads_the_svg()
{
	carrier_label_basitkargo_test_stub(array(
		'POST /v2/order/barcode'   => array('order_barcode.json'),
		'GET /label/svg/888-6AR-OUP' => array('label.svg'),
	));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account(array('address_id' => 'abc-123'))));
	$sent = $GLOBALS['carrier_label_basitkargo_test_sent'];
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(array('POST /v2/order/barcode', 'GET /label/svg/888-6AR-OUP'), carrier_label_basitkargo_test_sent(), 'two calls');
	pg_assert_same('888-6AR-OUP', $answer['reference']);
	pg_assert_same('SRT7700112233', $answer['tracking_number'], 'the carrier\'s number');
	pg_assert_same('BK4815162342', $answer['barcode']);
	pg_assert_same('surat', $answer['carrier']);
	pg_assert_same('created', $answer['status']);
	pg_assert_same('svg', $answer['label_format']);
	pg_assert_same(carrier_label_basitkargo_test_fixture('label.svg'), $answer['label']);

	$body = $sent[0]['body'];
	pg_assert_same('OUTGOING', $body['type']);
	pg_assert_same('ECONOMIC', $body['handlerCode']);
	pg_assert_same('10042', $body['content']['code']);
	pg_assert_same(array(array('name' => 'Mug', 'quantity' => 2)), $body['content']['items']);
	pg_assert_same(array(array('height' => 10.5, 'width' => 20, 'depth' => 30, 'weight' => 1.25)), $body['content']['packages']);
	pg_assert_same(array('name' => 'Ayşe Yılmaz', 'phone' => '5051234567', 'email' => 'ayse@example.com', 'city' => 'İzmir', 'town' => 'Konak', 'address' => 'Kıbrıs Şehitleri Cad. No: 12 Daire 4'), $body['client']);
	pg_assert_same(349.9, $body['orderTotal']);
	pg_assert_same('abc-123', $body['addressId']);
	pg_assert_false(isset($body['brandId']));

	$keys = preg_grep('/^Idempotency-Key: [0-9a-f-]{36}$/', $sent[0]['headers']);
	pg_assert_same(1, count($keys), 'the create carries an idempotency key');
}

function test_carrier_label_basitkargo_return_is_incoming_with_the_chosen_carrier()
{
	carrier_label_basitkargo_test_stub(array(
		'POST /v2/order/barcode'     => array('order_barcode.json'),
		'GET /label/svg/888-6AR-OUP' => array(array(200, '<html>not a label</html>')),
	));

	$shipment = carrier_label_basitkargo_test_shipment();
	$shipment['return'] = true;
	$shipment['service'] = 'self_aras';
	$answer = pg_label_call('basitkargo', 'create', array($shipment, carrier_label_basitkargo_test_account()));
	$sent = $GLOBALS['carrier_label_basitkargo_test_sent'];
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], 'the order is bought; label() fetches the label again');
	pg_assert_same('', $answer['label']);
	pg_assert_same('INCOMING', $sent[0]['body']['type']);
	pg_assert_same('SELF_ARAS', $sent[0]['body']['handlerCode']);
}

function test_carrier_label_basitkargo_refusal_is_plain()
{
	carrier_label_basitkargo_test_stub(array('POST /v2/order/barcode' => array(array(400, 'Geçerli bir telefon numarası giriniz.'))));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_contains('Geçerli bir telefon numarası giriniz.', $answer['error']);
}

function test_carrier_label_basitkargo_abroad_is_refused_before_a_call()
{
	carrier_label_basitkargo_test_stub(array());

	$shipment = carrier_label_basitkargo_test_shipment();
	$shipment['recipient']['country'] = 'DE';
	$answer = pg_label_call('basitkargo', 'create', array($shipment, carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_same(array(), $sent);
}

// A timeout after the request went out is asked once more with the same
// key; a second silence or an order still in progress (409) is unclear.
function test_carrier_label_basitkargo_unclear_answers()
{
	carrier_label_basitkargo_test_stub(array());

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	$sent = $GLOBALS['carrier_label_basitkargo_test_sent'];
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_true($answer['unclear']);
	pg_assert_same(2, count($sent));
	pg_assert_same(array_values(preg_grep('/^Idempotency-Key/', $sent[0]['headers'])), array_values(preg_grep('/^Idempotency-Key/', $sent[1]['headers'])), 'the same key');

	carrier_label_basitkargo_test_stub(array('POST /v2/order/barcode' => array(array(409, ''), array(409, ''))));
	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();
	pg_assert_true($answer['unclear'], '409');
	pg_assert_same(2, count($sent), 'a 409 is asked once more, not again and again');

	carrier_label_basitkargo_test_stub(array('POST /v2/order/barcode' => array(array(502, '<html>Bad gateway</html>'))));
	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();
	pg_assert_true($answer['unclear'], '5xx');
}

function test_carrier_label_basitkargo_429_waits_for_retry_after_once()
{
	carrier_label_basitkargo_test_stub(array(
		'POST /v2/order/barcode'     => array(array(429, 'Çok fazla istek', "HTTP/1.1 429 Too Many Requests\r\nRetry-After: 7\r\n"), 'order_barcode.json'),
		'GET /label/svg/888-6AR-OUP' => array('label.svg'),
	));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	$sent = $GLOBALS['carrier_label_basitkargo_test_sent'];
	$waits = pg_label_basitkargo_waits();
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(3, count($sent), 'three calls');
	pg_assert_same(array(7), $waits, 'waited as asked');
	pg_assert_same(array_values(preg_grep('/^Idempotency-Key/', $sent[0]['headers'])), array_values(preg_grep('/^Idempotency-Key/', $sent[1]['headers'])), 'the same key');

	// A long wait is not taken in the request; a second 429 is not retried.
	carrier_label_basitkargo_test_stub(array('GET /v2/order/888-6AR-OUP' => array(array(429, '', "Retry-After: 120\r\n"))));
	$answer = pg_label_call('basitkargo', 'track', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_contains('120', $answer['error']);
	pg_assert_same(1, count($sent));
}

function test_carrier_label_basitkargo_retry_after_and_window()
{
	pg_assert_same(7, pg_label_basitkargo_retry_after("HTTP/1.1 429\r\nretry-after: 7\r\n", 1000));
	pg_assert_same(30, pg_label_basitkargo_retry_after("Retry-After: " . gmdate('D, d M Y H:i:s', 1030) . " GMT\r\n", 1000));
	pg_assert_same(0, pg_label_basitkargo_retry_after('', 1000));

	$times = array_fill(0, 600, 100.0);
	pg_assert_same(0.0, pg_label_basitkargo_window_wait(array_slice($times, 0, 599), 101.0), 'under the limit');
	pg_assert_same(59.0, pg_label_basitkargo_window_wait($times, 101.0), 'the 600th call in the minute waits');
	pg_assert_same(0.0, pg_label_basitkargo_window_wait($times, 160.5), 'a minute later');
}

function test_carrier_label_basitkargo_label_and_track()
{
	carrier_label_basitkargo_test_stub(array(
		'GET /label/svg/888-6AR-OUP' => array('label.svg'),
		'GET /v2/order/888-6AR-OUP'  => array(
			'order_shipped.json',
			'order_lost.json',
			array(200, '{"id": "888-6AR-OUP", "barcode": "BK4815162342", "status": "", "traces": []}'),
			array(200, '{"id": "888-6AR-OUP", "barcode": "BK4815162342", "status": "TELEPORTED", "traces": []}'),
		),
	));

	$label = pg_label_call('basitkargo', 'label', array('888-6AR-OUP', 'svg', carrier_label_basitkargo_test_account()));
	$track = pg_label_call('basitkargo', 'track', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$lost = pg_label_call('basitkargo', 'track', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$fresh = pg_label_call('basitkargo', 'track', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$new = pg_label_call('basitkargo', 'track', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$pdf = pg_label_call('basitkargo', 'label', array('888-6AR-OUP', 'pdf', carrier_label_basitkargo_test_account()));
	$bad = pg_label_call('basitkargo', 'label', array('../firm/balance', 'svg', carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();

	pg_assert_true($label['success'], $label['error']);
	pg_assert_same('svg', $label['label_format']);

	pg_assert_true($track['success'], $track['error']);
	pg_assert_same('out_for_delivery', $track['status']);
	pg_assert_same(pg_label_basitkargo_time('2026-10-31T08:40:10'), $track['status_at']);
	pg_assert_same('SRT7700112233', $track['tracking_number']);
	pg_assert_same('surat', $track['carrier'], 'an own-contract code names the carrier too');

	pg_assert_true($lost['success']);
	pg_assert_same('exception', $lost['status']);

	// An order the carrier has not scanned yet is created, not a failure.
	pg_assert_true($fresh['success'], $fresh['error']);
	pg_assert_same('created', $fresh['status']);
	pg_assert_same(0, $fresh['status_at']);
	pg_assert_same('888-6AR-OUP', $fresh['reference']);
	pg_assert_false($new['success'], 'a status Basit Kargo added later is not read as created');
	pg_assert_false($new['unclear']);
	pg_assert_false(pg_label_basitkargo_track_answer(array('status' => ''), '888-6AR-OUP')['success'], 'a webhook message without a status moves nothing');

	pg_assert_false($pdf['success'], 'SVG only');
	pg_assert_false($bad['success']);
	pg_assert_same(5, count($sent), 'nothing sent for a PDF or a reference of another shape');

	foreach (array('NEW' => 'created', 'READY_TO_SHIP' => 'created', 'SHIPPED' => 'in_transit', 'DELAYED' => 'in_transit',
		'DELIVERED' => 'delivered', 'RETURNING' => 'returned', 'RETURNED' => 'returned', 'NEEDS_SUPPORT' => 'exception', 'ODD' => '') as $code => $status) {
		pg_assert_same($status, pg_label_basitkargo_status($code), $code);
	}
}

function test_carrier_label_basitkargo_track_takes_the_latest_trace()
{
	$order = json_decode(carrier_label_basitkargo_test_fixture('order_shipped.json'), true);
	$order['traces'] = array_reverse($order['traces']);

	carrier_label_basitkargo_test_stub(array(
		'GET /v2/order/888-6AR-OUP' => array(array(200, json_encode($order))),
	));

	$track = pg_label_call('basitkargo', 'track', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();

	pg_assert_true($track['success'], $track['error']);
	pg_assert_same(pg_label_basitkargo_time('2026-10-31T08:40:10'), $track['status_at'], 'newest first, as the reference lists them');
	pg_assert_same(array('Basit Kargo: Konak Şube.'), $track['log']);

	$trace = pg_label_basitkargo_latest_trace(array('traces' => array(
		array('time' => 'not a time', 'location' => 'A'),
		array('time' => '2026-10-30T09:12:00', 'location' => 'B'),
	)));
	pg_assert_same('B', $trace['location'], 'a trace without a readable time never wins');
	pg_assert_same(array(), pg_label_basitkargo_latest_trace(array()));
}

function test_carrier_label_basitkargo_cancel_takes_the_barcode_back()
{
	carrier_label_basitkargo_test_stub(array(
		'GET /v2/order/888-6AR-OUP'             => array('order_shipped.json'),
		'DELETE /order/barcode/BK4815162342'    => array(array(200, '')),
		'DELETE /order/888-6AR-OUP'             => array(array(200, '')),
	));

	$answer = pg_label_call('basitkargo', 'cancel', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(array('GET /v2/order/888-6AR-OUP', 'DELETE /order/barcode/BK4815162342', 'DELETE /order/888-6AR-OUP'), $sent);

	// Collected already: refused, and the order is not deleted.
	carrier_label_basitkargo_test_stub(array(
		'GET /v2/order/888-6AR-OUP'          => array('order_shipped.json'),
		'DELETE /order/barcode/BK4815162342' => array(array(400, '{"message":"Kargo firması teslim aldı."}')),
	));

	$answer = pg_label_call('basitkargo', 'cancel', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_contains('teslim aldı', $answer['error']);
	pg_assert_same(2, count($sent));

	// An order without a barcode is only deleted.
	carrier_label_basitkargo_test_stub(array(
		'GET /v2/order/888-6AR-OUP'    => array('order_new.json'),
		'DELETE /order/888-6AR-OUP'    => array(array(200, '')),
	));

	$answer = pg_label_call('basitkargo', 'cancel', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(array('GET /v2/order/888-6AR-OUP', 'DELETE /order/888-6AR-OUP'), $sent);
}

// A long plain Turkish refusal is cut on a character, not a byte: a broken
// last letter would make htmlspecialchars() print the whole notice empty.
function test_carrier_label_basitkargo_long_refusal_is_cut_on_a_character()
{
	carrier_label_basitkargo_test_stub(array('POST /v2/order/barcode' => array(array(400, 'A' . str_repeat('ş', 150)))));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_true(mb_check_encoding($answer['error'], 'UTF-8'), 'the error is valid UTF-8');
	pg_assert_contains('A' . str_repeat('ş', 99), htmlspecialchars($answer['error'], ENT_QUOTES, 'UTF-8'));
}

// The client's town is the recipient's district when one was entered, else the city.
function test_carrier_label_basitkargo_town_is_the_district_else_the_city()
{
	pg_label_load('basitkargo');
	$shipment = carrier_label_basitkargo_test_shipment();
	$body = pg_label_basitkargo_order_body($shipment, carrier_label_basitkargo_test_account(), 'ECONOMIC');
	pg_assert_same('Konak', $body['client']['town'], 'no district key');

	$shipment['recipient']['district'] = 'Karşıyaka';
	$body = pg_label_basitkargo_order_body($shipment, carrier_label_basitkargo_test_account(), 'ECONOMIC');
	pg_assert_same('Karşıyaka', $body['client']['town']);
	pg_assert_same('İzmir', $body['client']['city']);
}

// Basit Kargo writes its times without a zone, in Turkish time: a trace read
// on a site set to another zone is at the same moment, not hours off.
function test_carrier_label_basitkargo_times_are_turkish_time()
{
	$zone = date_default_timezone_get();
	$expected = gmmktime(5, 40, 10, 10, 31, 2026);

	foreach (array('UTC', 'America/New_York', 'Asia/Tokyo') as $site_zone) {
		date_default_timezone_set($site_zone);
		pg_assert_same($expected, pg_label_basitkargo_time('2026-10-31T08:40:10'), $site_zone);
		pg_assert_same($expected, pg_label_basitkargo_time('2026-10-31T08:40:10.755'), 'fraction, ' . $site_zone);
	}

	date_default_timezone_set($zone);

	pg_assert_same(gmmktime(8, 40, 10, 10, 31, 2026), pg_label_basitkargo_time('2026-10-31T08:40:10Z'), 'a named zone is kept');
	pg_assert_same(gmmktime(6, 40, 10, 10, 31, 2026), pg_label_basitkargo_time('2026-10-31T08:40:10+02:00'));
	pg_assert_same(0, pg_label_basitkargo_time('not a time'));
	pg_assert_same(0, pg_label_basitkargo_time('2026-02-30T08:40:10'));
	pg_assert_same(0, pg_label_basitkargo_time(null));

	$order = json_decode(carrier_label_basitkargo_test_fixture('order_shipped.json'), true);
	date_default_timezone_set('UTC');
	$answer = pg_label_basitkargo_track_answer($order, '888-6AR-OUP');
	date_default_timezone_set($zone);
	pg_assert_same($expected, $answer['status_at'], 'track() and the webhook read the trace in Turkish time');
}

// Basit Kargo counts ten digits once all but digits are taken out: the
// country code or the leading zero a Turkish number is written with is
// dropped; a number of another shape goes as typed, so its refusal names it.
function test_carrier_label_basitkargo_phone_is_ten_digits()
{
	foreach (array(
		'+90 505 123 45 67'  => '5051234567',
		'+905051234567'      => '5051234567',
		'0090 505 1234567'   => '5051234567',
		'0 (505) 123-45-67'  => '5051234567',
		'05051234567'        => '5051234567',
		'5051234567'         => '5051234567',
		'0232 444 55 66'     => '2324445566',
		'+49 30 1234567'     => '+49 30 1234567',
		''                   => '',
	) as $typed => $sent) {
		pg_assert_same($sent, pg_label_basitkargo_phone($typed), $typed);
	}
}

// The reference: while the first request with a key is still being made the
// service answers 409; the same key is asked again a few seconds later. A
// timeout followed by a 409 then gets the order, not an unclear failure.
function test_carrier_label_basitkargo_in_progress_is_asked_again()
{
	carrier_label_basitkargo_test_stub(array(
		'POST /v2/order/barcode'     => array(array(0, ''), array(409, '{"message":"İstek işleniyor."}'), 'order_barcode.json'),
		'GET /label/svg/888-6AR-OUP' => array('label.svg'),
	));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	$sent = $GLOBALS['carrier_label_basitkargo_test_sent'];
	$waits = pg_label_basitkargo_waits();
	carrier_label_basitkargo_test_done();

	pg_assert_true($answer['success'], isset($answer['error']) ? $answer['error'] : '');
	pg_assert_same('888-6AR-OUP', $answer['reference']);
	pg_assert_same(4, count($sent));
	pg_assert_same(1, count(array_unique(array_map(function ($request) {
		return implode('', preg_grep('/^Idempotency-Key/', $request['headers']));
	}, array_slice($sent, 0, 3)))), 'the same key each time');
	pg_assert_same(array(5), $waits, 'a wait of a few seconds before the 409 is asked again');

	// A request without a key (a cancel) is not asked again on a 409.
	carrier_label_basitkargo_test_stub(array(
		'GET /v2/order/888-6AR-OUP'          => array('order_shipped.json'),
		'DELETE /order/barcode/BK4815162342' => array(array(409, '')),
	));
	$answer = pg_label_call('basitkargo', 'cancel', array('888-6AR-OUP', carrier_label_basitkargo_test_account()));
	$sent = carrier_label_basitkargo_test_sent();
	carrier_label_basitkargo_test_done();
	pg_assert_false($answer['success']);
	pg_assert_same(2, count($sent));
}

// A create that went out without an answer may have opened the order: when
// the second ask meets the rate limit, the failure is unclear, not a plain
// refusal a merchant would answer by buying the label again.
function test_carrier_label_basitkargo_rate_limit_after_a_lost_answer_is_unclear()
{
	carrier_label_basitkargo_test_stub(array(
		'POST /v2/order/barcode' => array(array(0, ''), array(429, '', "HTTP/1.1 429 Too Many Requests\r\nRetry-After: 34\r\n")),
	));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_true($answer['unclear'], 'the first request may have opened the order');

	// A 429 to the first request opened nothing: still a plain refusal.
	carrier_label_basitkargo_test_stub(array(
		'POST /v2/order/barcode' => array(array(429, '', "HTTP/1.1 429 Too Many Requests\r\nRetry-After: 34\r\n")),
	));

	$answer = pg_label_call('basitkargo', 'create', array(carrier_label_basitkargo_test_shipment(), carrier_label_basitkargo_test_account()));
	carrier_label_basitkargo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_contains('34', $answer['error']);
}

// orderTotal is in lira (the reference): an order in another currency sends
// none rather than its amount read as lira.
function test_carrier_label_basitkargo_order_total_is_lira_only()
{
	$shipment = carrier_label_basitkargo_test_shipment();
	$account = carrier_label_basitkargo_test_account();

	pg_assert_same(349.9, pg_label_basitkargo_order_body($shipment, $account, 'ECONOMIC')['orderTotal']);

	$shipment['currency'] = '';
	pg_assert_same(349.9, pg_label_basitkargo_order_body($shipment, $account, 'ECONOMIC')['orderTotal'], 'TRY when empty');

	$shipment['currency'] = 'try';
	pg_assert_same(349.9, pg_label_basitkargo_order_body($shipment, $account, 'ECONOMIC')['orderTotal']);

	$shipment['currency'] = 'EUR';
	pg_assert_false(array_key_exists('orderTotal', pg_label_basitkargo_order_body($shipment, $account, 'ECONOMIC')), 'EUR');
}

// Basit Kargo's order rule takes an address of 11 to 200 characters and
// refuses a longer one ("Adres Çok Uzun") on every create: the joined
// address lines are cut to 200 characters, on a character, not refused.
function test_carrier_label_basitkargo_long_address_is_cut_to_200()
{
	$shipment = carrier_label_basitkargo_test_shipment();
	$shipment['recipient']['address_1'] = 'Kıbrıs Şehitleri Caddesi ' . str_repeat('ş', 170);
	$shipment['recipient']['address_2'] = 'Daire 4, zil çalışmıyor, lütfen arayın';

	$address = pg_label_basitkargo_order_body($shipment, carrier_label_basitkargo_test_account(), 'ECONOMIC')['client']['address'];

	pg_assert_same(200, mb_strlen($address, 'UTF-8'));
	pg_assert_true(mb_check_encoding($address, 'UTF-8'), 'valid UTF-8');
	pg_assert_same(0, strpos($address, 'Kıbrıs Şehitleri Caddesi şş'), 'the first line is kept from its start');

	$shipment['recipient']['address_1'] = str_repeat('a', 199);
	$shipment['recipient']['address_2'] = 'b';
	pg_assert_same(str_repeat('a', 199), pg_label_basitkargo_order_body($shipment, carrier_label_basitkargo_test_account(), 'ECONOMIC')['client']['address'], 'no space left at the end');

	$shipment = carrier_label_basitkargo_test_shipment();
	pg_assert_same('Kıbrıs Şehitleri Cad. No: 12 Daire 4', pg_label_basitkargo_order_body($shipment, carrier_label_basitkargo_test_account(), 'ECONOMIC')['client']['address'], 'a short one as it is');
}
