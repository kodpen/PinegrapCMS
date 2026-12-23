<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Shippo label driver (includes/shipping/shippo.php), every
 * operation called through pg_label_call(). Shippo is never called: a
 * stand-in transport answers with the answers of tests/fixtures/shippo/,
 * built in the shape of its public reference (docs.goshippo.com), and keeps
 * the requests it was sent.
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
pg_label_load('shippo');

function carrier_label_shippo_test_fixture($name)
{
	return (string) file_get_contents(dirname(__FILE__) . '/fixtures/shippo/' . $name);
}

function carrier_label_shippo_test_account($changes = array())
{
	return array_merge(array(
		'api_token'       => 'shippo_test_5f1a9c0b7e2d4c3b8a6f',
		'label_file_type' => 'PDF_A6',
		'service'         => '',
		'sender_name'     => 'Example Shop',
		'sender_company'  => '',
		'sender_street1'  => 'Friedrichstraße 10',
		'sender_street2'  => '',
		'sender_city'     => 'Berlin',
		'sender_state'    => '',
		'sender_zip'      => '10117',
		'sender_country'  => 'de',
		'sender_phone'    => '+49 30 1234567',
		'sender_email'    => 'shop@example.com',
	), $changes);
}

// Answers each request with the next answer queued for it: "METHOD path"
// (the path without the API base; a label address as host and path, no
// query) => list of array(status, body) or a fixture file name for a 200
// answer. A request with nothing queued times out after it was sent.
function carrier_label_shippo_test_stub($answers)
{
	$GLOBALS['carrier_label_shippo_test_sent'] = array();

	pg_label_shippo_transport(function ($method, $url, $headers, $body) use (&$answers) {
		$path = (strncmp($url, 'https://api.goshippo.com', 24) === 0)
			? substr($url, 24)
			: parse_url($url, PHP_URL_HOST) . parse_url($url, PHP_URL_PATH);
		$key = $method . ' ' . $path;
		$GLOBALS['carrier_label_shippo_test_sent'][] = array('request' => $key, 'headers' => $headers, 'body' => ($body === null) ? null : json_decode($body, true));

		if (empty($answers[$key])) {
			return array('status' => 0, 'body' => '', 'error' => 'Operation timed out', 'sent' => true);
		}

		$answer = array_shift($answers[$key]);

		if (is_string($answer)) {
			$answer = array(200, carrier_label_shippo_test_fixture($answer));
		}

		return array('status' => $answer[0], 'body' => $answer[1], 'error' => '', 'sent' => true);
	});
}

function carrier_label_shippo_test_sent()
{
	return array_map(function ($sent) {
		return $sent['request'];
	}, $GLOBALS['carrier_label_shippo_test_sent']);
}

function carrier_label_shippo_test_done()
{
	pg_label_shippo_transport(null, true);
}

function carrier_label_shippo_test_shipment()
{
	return array(
		'order_number' => '10042',
		'recipient'    => array(
			'name'       => 'Jane Doe',
			'email'      => 'jane@example.com',
			'phone'      => '+44 20 7946 0000',
			'address_1'  => '10 Downing Street',
			'address_2'  => 'Flat 2',
			'city'       => 'London',
			'state'      => '',
			'state_code' => '',
			'zip'        => 'SW1A 2AA',
			'country'    => 'gb',
		),
		'parcel'       => array('length' => 30, 'width' => 20, 'height' => 10.5, 'weight' => 1.25),
		'items'        => array(array('title' => 'Mug', 'quantity' => 2)),
		'total'        => 4990,
		'currency'     => 'EUR',
	);
}

function test_carrier_label_shippo_is_a_builtin_driver()
{
	pg_assert_true(pg_label_driver('shippo') !== null);
	pg_assert_same(array('carriers' => array('ups', 'fedex', 'usps', 'dhl', 'deutschepost', 'dpd', 'royalmail'), 'formats' => array('pdf', 'zpl'), 'services' => array(), 'rates' => 'address', 'collects' => false), pg_label_info('shippo'));

	foreach (array('test', 'create', 'label', 'cancel', 'track', 'pickup') as $operation) {
		pg_assert_true(pg_label_can('shippo', $operation), $operation);
	}

	$fields = array();

	foreach (pg_label_fields('shippo') as $field) {
		$fields[$field['name']] = $field['type'] . (empty($field['required']) ? '' : ' required');
	}

	pg_assert_same(array(
		'api_token'       => 'secret required',
		'label_file_type' => 'select',
		'service'         => 'text',
		'sender_name'     => 'text required',
		'sender_company'  => 'text',
		'sender_street1'  => 'text required',
		'sender_street2'  => 'text',
		'sender_city'     => 'text required',
		'sender_state'    => 'text',
		'sender_zip'      => 'text required',
		'sender_country'  => 'text required',
		'sender_phone'    => 'text',
		'sender_email'    => 'text',
		'pickup_location' => 'select',
		'customs_contents'       => 'select',
		'customs_incoterm'       => 'select',
		'customs_non_delivery'   => 'select',
		'customs_hs_code'        => 'text',
		'customs_origin_country' => 'select',
		'customs_signer'         => 'text',
	), $fields);
}

function test_carrier_label_shippo_test_lists_the_carrier_accounts()
{
	carrier_label_shippo_test_stub(array('GET /carrier_accounts?results=50' => array('carrier_accounts.json')));
	$answer = pg_label_call('shippo', 'test', array(carrier_label_shippo_test_account()));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'][0];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same('usps, dhl_express', $answer['account'], 'active accounts only');
	pg_assert_contains('test mode', implode(' ', $answer['log']));
	pg_assert_contains('Authorization: ShippoToken shippo_test_5f1a9c0b7e2d4c3b8a6f', $sent['headers']);
	pg_assert_contains('SHIPPO-API-VERSION: 2018-02-08', $sent['headers']);
}

function test_carrier_label_shippo_refused_token_is_masked()
{
	carrier_label_shippo_test_stub(array('GET /carrier_accounts?results=50' => array(array(401, '{"detail": "Token shippo_test_5f1a9c0b7e2d4c3b8a6f does not exist."}'))));
	$answer = pg_label_call('shippo', 'test', array(carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_false(strpos(json_encode($answer), 'shippo_test_5f1a9c0b7e2d4c3b8a6f'), 'the token is masked');
	pg_assert_contains('****', $answer['error']);
}

function test_carrier_label_shippo_create_buys_the_cheapest_rate()
{
	carrier_label_shippo_test_stub(array(
		'POST /shipments/'                                => array('shipment.json'),
		'POST /transactions/'                             => array('transaction.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.pdf' => array('label.pdf'),
	));
	$answer = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same('915d94940ea54c3a80cbfa328722f5a1', $answer['reference']);
	pg_assert_same('01234567890123', $answer['tracking_number']);
	pg_assert_same('dpd', $answer['carrier'], 'DPD DE');
	pg_assert_same('https://tracking.dpd.de/parcelstatus?query=01234567890123&locale=en_DE', $answer['tracking_url']);
	pg_assert_same('created', $answer['status']);
	pg_assert_same('pdf', $answer['label_format']);
	pg_assert_same(0, strpos($answer['label'], '%PDF-'));

	$shipment = $sent[0]['body'];
	pg_assert_same(array('name' => 'Example Shop', 'street1' => 'Friedrichstraße 10', 'city' => 'Berlin', 'zip' => '10117', 'country' => 'DE', 'phone' => '+49 30 1234567', 'email' => 'shop@example.com'), $shipment['address_from']);
	pg_assert_same('GB', $shipment['address_to']['country']);
	pg_assert_same('Flat 2', $shipment['address_to']['street2']);
	pg_assert_same(array('length' => '30', 'width' => '20', 'height' => '10.5', 'distance_unit' => 'cm', 'weight' => '1.25', 'mass_unit' => 'kg'), $shipment['parcels'][0]);
	pg_assert_same(array('reference_1' => '10042'), $shipment['extra']);
	pg_assert_false($shipment['async']);

	pg_assert_same(array('rate' => 'a7e5b9c39c3b4b9a8e0a4b5b7c5d6e1f', 'label_file_type' => 'PDF_A6', 'async' => false, 'metadata' => 'Order 10042'), $sent[1]['body']);
	pg_assert_false(strpos(implode("\n", $sent[2]['headers']), 'ShippoToken'), 'the label address is fetched without the token');
	pg_assert_same(array(), $answer['price'], 'a test label is charged nothing');
}

// A live label gives the price of the rate bought, in the account's
// currency when Shippo gives it.
function test_carrier_label_shippo_create_gives_the_price_of_a_live_label()
{
	$live = json_decode(carrier_label_shippo_test_fixture('transaction.json'), true);
	$live['test'] = false;

	carrier_label_shippo_test_stub(array(
		'POST /shipments/'                                => array('shipment.json'),
		'POST /transactions/'                             => array(array(200, json_encode($live))),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.pdf' => array('label.pdf'),
	));
	$answer = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(array('value' => '11.90', 'currency' => 'EUR'), $answer['price'], 'the cheapest rate bought');

	// amount is the sender's currency, the one Shippo charges; amount_local
	// is the recipient's and is read only when amount is missing.
	pg_assert_same(array('value' => '11.90', 'currency' => 'EUR'), pg_label_shippo_price(array('amount' => '11.90', 'currency' => 'EUR', 'amount_local' => '9.80', 'currency_local' => 'GBP'), array('test' => false)));
	pg_assert_same(array('value' => '9.80', 'currency' => 'GBP'), pg_label_shippo_price(array('amount' => '', 'currency' => '', 'amount_local' => '9.80', 'currency_local' => 'GBP'), array()));
	pg_assert_same(array(), pg_label_shippo_price(array('amount' => 'free', 'currency' => 'EUR'), array()));
}

function test_carrier_label_shippo_create_takes_the_asked_service_and_zpl()
{
	carrier_label_shippo_test_stub(array(
		'POST /shipments/'                                => array('shipment.json'),
		'POST /transactions/'                             => array('transaction_zpl.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.zpl' => array('label.zpl'),
	));
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['return'] = true;
	$answer = pg_label_call('shippo', 'create', array($shipment, carrier_label_shippo_test_account(array('service' => 'DHL_Express_Worldwide', 'label_file_type' => 'ZPLII'))));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same('zpl', $answer['label_format']);
	pg_assert_contains('^XA', $answer['label']);
	pg_assert_same(true, $sent[0]['body']['extra']['is_return'], 'a return label');
	pg_assert_same('545ab0a1a6ea4c9f9adb2512a57d6d8b', $sent[1]['body']['rate'], 'the asked service level');
	pg_assert_same('ZPLII', $sent[1]['body']['label_file_type']);
}

function test_carrier_label_shippo_asked_service_not_offered_buys_nothing()
{
	// The method the customer paid for is linked to usps_priority, which
	// Shippo does not offer for this parcel: no other service is bought.
	carrier_label_shippo_test_stub(array('POST /shipments/' => array('shipment.json')));
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['service'] = 'usps_priority';
	$answer = pg_label_call('shippo', 'create', array($shipment, carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear'], 'nothing was bought');
	pg_assert_contains('usps_priority', $answer['error']);
	pg_assert_same(array('POST /shipments/'), $sent);

	pg_assert_same(null, pg_label_shippo_rate_pick(array(array('object_id' => 'aaaa1111', 'amount' => '5.00', 'currency' => 'EUR', 'servicelevel' => array('token' => 'dpd_de_classic'))), 'usps_priority'));
}

function test_carrier_label_shippo_refusals_are_plain()
{
	// No rate: nothing is bought.
	carrier_label_shippo_test_stub(array('POST /shipments/' => array('shipment_no_rates.json')));
	$none = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($none['success']);
	pg_assert_false($none['unclear']);
	pg_assert_contains('Destination postal code is not valid.', $none['error']);
	pg_assert_same(array('POST /shipments/'), $sent);

	// The carrier refused the label: Shippo charges nothing for it.
	carrier_label_shippo_test_stub(array('POST /shipments/' => array('shipment.json'), 'POST /transactions/' => array('transaction_error.json')));
	$error = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($error['success']);
	pg_assert_false($error['unclear']);
	pg_assert_contains('postal code does not match', $error['error']);

	// A refused request names the field.
	carrier_label_shippo_test_stub(array('POST /shipments/' => array(array(400, '{"address_to": {"zip": ["This field is required."]}}'))));
	$bad = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($bad['success']);
	pg_assert_false($bad['unclear'], 'a shipment costs nothing');
	pg_assert_contains('address_to.zip: This field is required.', $bad['error']);

	// No country: refused before a call.
	carrier_label_shippo_test_stub(array());
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['recipient']['country'] = '';
	$nowhere = pg_label_call('shippo', 'create', array($shipment, carrier_label_shippo_test_account()));
	pg_assert_same(array(), carrier_label_shippo_test_sent());
	carrier_label_shippo_test_done();
	pg_assert_false($nowhere['success']);
}

function test_carrier_label_shippo_error_list_and_form_errors_are_not_named_by_a_blank()
{
	// A refusal answered as a plain list, or with the form-wide error keys,
	// reads as its sentences, not ": Invalid token" or "__all__: ...".
	pg_assert_same(array('Invalid token.'), pg_label_shippo_error_texts(array('Invalid token.')));
	pg_assert_same(array('The rate has expired.'), pg_label_shippo_error_texts(array('__all__' => array('The rate has expired.'))));
	pg_assert_same(array('Weight is too low.'), pg_label_shippo_error_texts(array('non_field_errors' => array('Weight is too low.'))));
	pg_assert_same(array('parcels.weight: Weight is too low.'), pg_label_shippo_error_texts(array('parcels' => array(array('weight' => array('Weight is too low.'))))));

	carrier_label_shippo_test_stub(array('POST /shipments/' => array(array(400, '["Invalid token."]'))));
	$bad = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_contains('(Invalid token.)', $bad['error']);
}

function test_carrier_label_shippo_unclear_answers()
{
	// The purchase went out and no answer came.
	carrier_label_shippo_test_stub(array('POST /shipments/' => array('shipment.json')));
	$lost = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($lost['success']);
	pg_assert_true($lost['unclear']);

	// A server error on the purchase.
	carrier_label_shippo_test_stub(array('POST /shipments/' => array('shipment.json'), 'POST /transactions/' => array(array(502, '<html>Bad Gateway</html>'))));
	$down = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($down['success']);
	pg_assert_true($down['unclear']);

	// Still queued after asking again: it may yet be bought.
	carrier_label_shippo_test_stub(array(
		'POST /shipments/'                                 => array('shipment.json'),
		'POST /transactions/'                              => array('transaction_queued.json'),
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction_queued.json', 'transaction_queued.json', 'transaction_queued.json'),
	));
	$queued = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	$waits = pg_label_shippo_waits();
	carrier_label_shippo_test_done();

	pg_assert_false($queued['success']);
	pg_assert_true($queued['unclear']);
	pg_assert_same(array(2, 2, 2), $waits, 'waits recorded, not slept');

	// Queued, then made.
	carrier_label_shippo_test_stub(array(
		'POST /shipments/'                                 => array('shipment.json'),
		'POST /transactions/'                              => array('transaction_queued.json'),
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.pdf' => array(array(403, 'AccessDenied')),
	));
	$made = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_true($made['success'], $made['error']);
	pg_assert_same('', $made['label'], 'a label that cannot be read does not fail the purchase');
}

function test_carrier_label_shippo_label_reads_the_transaction()
{
	carrier_label_shippo_test_stub(array(
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction.json', 'transaction.json', 'transaction_refunded.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.pdf' => array('label.pdf', 'label.pdf'),
	));
	$pdf = pg_label_call('shippo', 'label', array('915d94940ea54c3a80cbfa328722f5a1', 'pdf', carrier_label_shippo_test_account()));
	$zpl = pg_label_call('shippo', 'label', array('915d94940ea54c3a80cbfa328722f5a1', 'zpl', carrier_label_shippo_test_account()));
	$refunded = pg_label_call('shippo', 'label', array('915d94940ea54c3a80cbfa328722f5a1', 'pdf', carrier_label_shippo_test_account()));
	$bad = pg_label_call('shippo', 'label', array('../carrier_accounts', 'pdf', carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_true($pdf['success'], $pdf['error']);
	pg_assert_same('pdf', $pdf['label_format']);
	// A label row without a format (its download failed when it was bought)
	// is asked for the driver's first format: Shippo cannot redraw a label,
	// so the one it made is given, never a refusal that leaves it unprintable.
	pg_assert_true($zpl['success'], $zpl['error']);
	pg_assert_same('pdf', $zpl['label_format'], 'the label was made as a PDF');
	pg_assert_false($refunded['success']);
	pg_assert_false($bad['success']);
	pg_assert_same(5, count($sent), 'nothing sent for a reference that is no id');
}

function test_carrier_label_shippo_zpl_label_not_downloaded_at_purchase_is_printed_later()
{
	// The ZPL label could not be downloaded when it was bought: the store
	// asks again for the driver's first format (pdf) and gets the ZPL one.
	carrier_label_shippo_test_stub(array(
		'POST /shipments/'                                => array('shipment.json'),
		'POST /transactions/'                             => array('transaction_zpl.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.zpl' => array(array(503, ''), 'label.zpl'),
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction_zpl.json'),
	));
	$account = carrier_label_shippo_test_account(array('label_file_type' => 'ZPLII'));
	$created = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), $account));
	$again = pg_label_call('shippo', 'label', array($created['reference'], 'pdf', $account));
	carrier_label_shippo_test_done();

	pg_assert_true($created['success'], $created['error']);
	pg_assert_same('', $created['label']);
	pg_assert_true($again['success'], $again['error']);
	pg_assert_same('zpl', $again['label_format']);
	pg_assert_contains('^XA', $again['label']);
}

function test_carrier_label_shippo_label_address_off_shippo_hosts_is_not_fetched()
{
	$transaction = json_decode(carrier_label_shippo_test_fixture('transaction.json'), true);
	$transaction['label_url'] = 'https://evil.example/label.pdf';

	carrier_label_shippo_test_stub(array('GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array(array(200, json_encode($transaction)))));
	$answer = pg_label_call('shippo', 'label', array('915d94940ea54c3a80cbfa328722f5a1', 'pdf', carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_same(array('GET /transactions/915d94940ea54c3a80cbfa328722f5a1'), $sent);

	foreach (array('https://shippo-delivery.s3.amazonaws.com/a.pdf', 'https://shippo-delivery-east.s3.amazonaws.com/a.pdf', 'https://deliver.goshippo.com/a.pdf') as $url) {
		pg_assert_true(pg_label_shippo_label_host($url), $url);
	}

	foreach (array('http://shippo-delivery.s3.amazonaws.com/a.pdf', 'https://evil.s3.amazonaws.com/a.pdf', 'https://goshippo.com.evil.example/a.pdf', 'https://shippo-delivery.s3.amazonaws.com.evil.example/a.pdf') as $url) {
		pg_assert_false(pg_label_shippo_label_host($url), $url);
	}
}

function test_carrier_label_shippo_cancel_asks_for_a_refund()
{
	carrier_label_shippo_test_stub(array('POST /refunds/' => array('refund.json')));
	$answer = pg_label_call('shippo', 'cancel', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(array('transaction' => '915d94940ea54c3a80cbfa328722f5a1', 'async' => false), $sent[0]['body']);
	pg_assert_contains('QUEUED', implode(' ', $answer['log']));

	// Refused (used, or refunded already).
	carrier_label_shippo_test_stub(array('POST /refunds/' => array(array(400, '{"transaction": ["Transaction has already been refunded."]}'))));
	$refused = pg_label_call('shippo', 'cancel', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($refused['success']);
	pg_assert_false($refused['unclear']);
	pg_assert_contains('already been refunded', $refused['error']);

	// An ERROR refund.
	carrier_label_shippo_test_stub(array('POST /refunds/' => array(array(201, '{"object_id": "b1c2", "status": "ERROR", "transaction": "915d94940ea54c3a80cbfa328722f5a1"}'))));
	$error = pg_label_call('shippo', 'cancel', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($error['success']);

	// No answer: it may have been refunded.
	carrier_label_shippo_test_stub(array());
	$lost = pg_label_call('shippo', 'cancel', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($lost['success']);
	pg_assert_true($lost['unclear']);
}

function test_carrier_label_shippo_track_reads_the_transaction_status()
{
	carrier_label_shippo_test_stub(array('GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array(
		'transaction_transit.json',
		'transaction.json',
		array(200, str_replace('"UNKNOWN"', '"SOMETHING_NEW"', carrier_label_shippo_test_fixture('transaction.json'))),
	)));
	$transit = pg_label_call('shippo', 'track', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	$unknown = pg_label_call('shippo', 'track', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	$new = pg_label_call('shippo', 'track', array('915d94940ea54c3a80cbfa328722f5a1', carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_true($transit['success'], $transit['error']);
	pg_assert_same('in_transit', $transit['status']);
	pg_assert_same('01234567890123', $transit['tracking_number']);
	pg_assert_true($unknown['success'], 'UNKNOWN is a label not scanned yet: created, not a failure');
	pg_assert_same('created', $unknown['status']);
	pg_assert_same(0, $unknown['status_at']);
	pg_assert_same('915d94940ea54c3a80cbfa328722f5a1', $unknown['reference']);
	pg_assert_false($new['success'], 'a code Shippo added later is not read as created');
	pg_assert_false($new['unclear']);
	pg_assert_false(pg_label_shippo_track_answer(array('tracking_status' => 'UNKNOWN'), array())['success'], 'a webhook message without a status moves nothing');

	pg_assert_same('created', pg_label_shippo_status('PRE_TRANSIT'));
	pg_assert_same('delivered', pg_label_shippo_status(array('status' => 'DELIVERED')));
	pg_assert_same('out_for_delivery', pg_label_shippo_status(array('status' => 'TRANSIT', 'substatus' => array('code' => 'out_for_delivery'))));
	pg_assert_same('returned', pg_label_shippo_status('RETURNED'));
	pg_assert_same('exception', pg_label_shippo_status('FAILURE'));
	pg_assert_same('', pg_label_shippo_status('UNKNOWN'));
}

function test_carrier_label_shippo_carrier_of_a_provider()
{
	$providers = array(
		'USPS' => 'usps', 'UPS' => 'ups', 'FedEx' => 'fedex', 'DHL Express' => 'dhl', 'DHL Germany' => 'dhl',
		'Deutsche Post' => 'deutschepost', 'DPD UK' => 'dpd', 'dpd_de' => 'dpd', 'Royal Mail' => 'royalmail',
		'Evri UK' => '', 'Colissimo' => '', '' => '',
	);

	foreach ($providers as $provider => $carrier) {
		pg_assert_same($carrier, pg_label_shippo_carrier($provider), $provider);
	}
}

// Order lines as pg_shipment_label_shipment() gives them for customs: the
// unit price in minor units, the unit weight in kg.
function carrier_label_shippo_test_goods()
{
	return array(
		array('name' => 'Kaffeebecher „Berlin“', 'quantity' => 2, 'price' => 1249.5, 'weight' => 0.4, 'hs_code' => '6912.00', 'origin_country' => 'PT'),
		array('name' => 'Untersetzer', 'quantity' => 1, 'price' => 1, 'weight' => 0, 'hs_code' => '', 'origin_country' => ''),
	);
}

// A parcel from Germany to Great Britain carries the declaration of
// tests/fixtures/shippo/customs_declaration.json with the shipment: the
// product's values first, the shop defaults for the line with none, total
// value and net weight per line.
function test_carrier_label_shippo_create_declares_customs()
{
	carrier_label_shippo_test_stub(array(
		'POST /shipments/'    => array('shipment.json'),
		'POST /transactions/' => array('transaction.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.pdf' => array('label.pdf'),
	));
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['goods'] = carrier_label_shippo_test_goods();
	$account = carrier_label_shippo_test_account(array(
		'customs_contents'       => 'merchandise',
		'customs_incoterm'       => 'DDU',
		'customs_non_delivery'   => 'return',
		'customs_hs_code'        => '4823.90',
		'customs_origin_country' => 'DE',
		'customs_signer'         => '',
	));
	$answer = pg_label_call('shippo', 'create', array($shipment, $account));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(json_decode(carrier_label_shippo_test_fixture('customs_declaration.json'), true), $sent[0]['body']['customs_declaration']);

	// A return is declared as returned goods; the shop's choices are mapped.
	$shipment['return'] = true;
	$customs = pg_label_shippo_customs($shipment, array_merge($account, array('customs_incoterm' => 'DAP', 'customs_non_delivery' => 'abandon', 'customs_signer' => 'Jane Roe')));

	pg_assert_same('RETURN_MERCHANDISE', $customs['declaration']['contents_type']);
	pg_assert_same('DAP', $customs['declaration']['incoterm']);
	pg_assert_same('ABANDON', $customs['declaration']['non_delivery_option']);
	pg_assert_same('Jane Roe', $customs['declaration']['certify_signer']);
}

// A line with no HS code anywhere refuses the label before Shippo is asked.
function test_carrier_label_shippo_create_refuses_a_line_without_hs_code()
{
	carrier_label_shippo_test_stub(array());
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['goods'] = carrier_label_shippo_test_goods();
	$answer = pg_label_call('shippo', 'create', array($shipment, carrier_label_shippo_test_account(array('customs_origin_country' => 'DE'))));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false(!empty($answer['unclear']), 'nothing was bought');
	pg_assert_contains('Untersetzer', $answer['error']);
	pg_assert_same(array(), $sent, 'no request');
}

// A domestic or EU route, or a shop that has filled nothing yet, sends the
// shipment as before: no declaration.
function test_carrier_label_shippo_routes_without_customs_are_unchanged()
{
	$filled = carrier_label_shippo_test_account(array('customs_hs_code' => '6912', 'customs_origin_country' => 'DE'));
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['goods'] = carrier_label_shippo_test_goods();

	foreach (array('DE' => 'domestic', 'FR' => 'within the EU') as $country => $route) {
		$shipment['recipient']['country'] = $country;
		pg_assert_same(array('declaration' => null, 'error' => ''), pg_label_shippo_customs($shipment, $filled), $route);
	}

	$shipment['recipient']['country'] = 'GB';
	$plain = carrier_label_shippo_test_goods();
	$plain[0]['hs_code'] = '';
	$plain[0]['origin_country'] = '';
	$shipment['goods'] = $plain;
	pg_assert_same(array('declaration' => null, 'error' => ''), pg_label_shippo_customs($shipment, carrier_label_shippo_test_account()), 'nothing filled yet');

	carrier_label_shippo_test_stub(array(
		'POST /shipments/'    => array('shipment.json'),
		'POST /transactions/' => array('transaction.json'),
		'GET shippo-delivery-east.s3.amazonaws.com/915d94940ea54c3a80cbfa328722f5a1.pdf' => array('label.pdf'),
	));
	$shipment['recipient']['country'] = 'DE';
	$shipment['goods'] = carrier_label_shippo_test_goods();
	pg_label_call('shippo', 'create', array($shipment, $filled));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_false(array_key_exists('customs_declaration', $sent[0]['body']), 'a domestic shipment carries none');
}

function carrier_label_shippo_test_pickup_request($references = array('915d94940ea54c3a80cbfa328722f5a1'))
{
	return array('references' => $references, 'start' => gmmktime(8, 0, 0, 11, 2, 2026), 'end' => gmmktime(16, 0, 0, 11, 2, 2026));
}

// A pickup reads the carrier account from each label's rate, then books one
// pickup at it with the sender address and the window in UTC; the answer's
// reference is the carrier's confirmation code.
function test_carrier_label_shippo_pickup_books_at_the_rate_carrier_account()
{
	carrier_label_shippo_test_stub(array(
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction.json'),
		'GET /rates/a7e5b9c39c3b4b9a8e0a4b5b7c5d6e1f'        => array('rate.json'),
		'POST /pickups/'                                     => array(array(201, carrier_label_shippo_test_fixture('pickup.json'))),
	));
	$answer = pg_label_call('shippo', 'pickup', array(carrier_label_shippo_test_pickup_request(), carrier_label_shippo_test_account(array('pickup_location' => 'Reception'))));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same('PRG4711', $answer['reference']);
	pg_assert_contains('CONFIRMED', implode(' ', $answer['log']));
	pg_assert_same('POST /pickups/', $sent[2]['request']);
	pg_assert_same(array(
		'carrier_account'      => '1a2b3c4d5e6f40718293a4b5c6d7e8f9',
		'location'             => array(
			'building_location_type' => 'Reception',
			'address'                => array(
				'name'    => 'Example Shop',
				'street1' => 'Friedrichstraße 10',
				'city'    => 'Berlin',
				'zip'     => '10117',
				'country' => 'DE',
				'phone'   => '+49 30 1234567',
				'email'   => 'shop@example.com',
			),
		),
		'transactions'         => array('915d94940ea54c3a80cbfa328722f5a1'),
		'requested_start_time' => '2026-11-02T08:00:00Z',
		'requested_end_time'   => '2026-11-02T16:00:00Z',
	), $sent[2]['body']);
	pg_assert_false(strpos(json_encode($answer), 'shippo_test_5f1a9c0b7e2d4c3b8a6f') !== false, 'the token is masked');
}

// Labels bought at two carrier accounts, a refunded label, a carrier that
// refuses and a window that is no window book nothing; a booking without a
// readable answer is unclear, since a pickup may be charged.
function test_carrier_label_shippo_pickup_refusals_and_unclear()
{
	$two = array('915d94940ea54c3a80cbfa328722f5a1', '7a1b2c3d4e5f60718293a4b5c6d7e8f9');
	carrier_label_shippo_test_stub(array(
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction.json'),
		'GET /transactions/7a1b2c3d4e5f60718293a4b5c6d7e8f9' => array(array(200, str_replace(array('915d94940ea54c3a80cbfa328722f5a1', 'a7e5b9c39c3b4b9a8e0a4b5b7c5d6e1f'), array('7a1b2c3d4e5f60718293a4b5c6d7e8f9', '545ab0a1a6ea4c9f9adb2512a57d6d8b'), carrier_label_shippo_test_fixture('transaction.json')))),
		'GET /rates/a7e5b9c39c3b4b9a8e0a4b5b7c5d6e1f'        => array('rate.json'),
		'GET /rates/545ab0a1a6ea4c9f9adb2512a57d6d8b'        => array(array(200, '{"object_id": "545ab0a1a6ea4c9f9adb2512a57d6d8b", "carrier_account": "078870331023437cb917f5187429b093"}')),
	));
	$mixed = pg_label_call('shippo', 'pickup', array(carrier_label_shippo_test_pickup_request($two), carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($mixed['success']);
	pg_assert_false($mixed['unclear']);
	pg_assert_false(in_array('POST /pickups/', $sent, true), 'nothing booked');

	carrier_label_shippo_test_stub(array('GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction_refunded.json')));
	$refunded = pg_label_call('shippo', 'pickup', array(carrier_label_shippo_test_pickup_request(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($refunded['success']);
	pg_assert_false($refunded['unclear']);

	$window = carrier_label_shippo_test_pickup_request();
	$window['end'] = $window['start'];
	carrier_label_shippo_test_stub(array());
	$empty = pg_label_call('shippo', 'pickup', array($window, carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($empty['success']);
	pg_assert_same(array(), $sent, 'nothing asked');

	$reads = array(
		'GET /transactions/915d94940ea54c3a80cbfa328722f5a1' => array('transaction.json'),
		'GET /rates/a7e5b9c39c3b4b9a8e0a4b5b7c5d6e1f'        => array('rate.json'),
	);

	carrier_label_shippo_test_stub($reads + array('POST /pickups/' => array(array(201, '{"object_id": "e3b5", "status": "ERROR", "messages": [{"text": "No pickup available on this date."}]}'))));
	$error = pg_label_call('shippo', 'pickup', array(carrier_label_shippo_test_pickup_request(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($error['success']);
	pg_assert_false($error['unclear']);
	pg_assert_contains('No pickup available', $error['error']);

	carrier_label_shippo_test_stub($reads);
	$lost = pg_label_call('shippo', 'pickup', array(carrier_label_shippo_test_pickup_request(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($lost['success']);
	pg_assert_true($lost['unclear']);

	carrier_label_shippo_test_stub($reads + array('POST /pickups/' => array(array(201, 'not json'))));
	$unread = pg_label_call('shippo', 'pickup', array(carrier_label_shippo_test_pickup_request(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($unread['success']);
	pg_assert_true($unread['unclear']);
}

// A long accented refusal is cut on a character, not a byte: a broken last
// letter would make htmlspecialchars() print the whole notice empty.
function test_carrier_label_shippo_long_refusal_is_cut_on_a_character()
{
	carrier_label_shippo_test_stub(array('POST /shipments/' => array(array(400, json_encode(array('detail' => 'A' . str_repeat('ş', 200)))))));
	$answer = pg_label_call('shippo', 'create', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_true(mb_check_encoding($answer['error'], 'UTF-8'), 'the error is valid UTF-8');
	pg_assert_contains('A' . str_repeat('ş', 149), htmlspecialchars($answer['error'], ENT_QUOTES, 'UTF-8'));
}

// The rates of a shipment are quoted without buying one, within 8 seconds.
function test_carrier_label_shippo_rate_quotes_the_shipment_rates()
{
	$GLOBALS['carrier_label_shippo_test_timeouts'] = array();
	$answers = array('POST /shipments/' => array('shipment.json'));
	carrier_label_shippo_test_stub($answers);
	$stub = pg_label_shippo_transport();

	pg_label_shippo_transport(function ($method, $url, $headers, $body, $timeout = 60) use ($stub) {
		$GLOBALS['carrier_label_shippo_test_timeouts'][] = $timeout;

		return $stub($method, $url, $headers, $body);
	});

	$answer = pg_label_call('shippo', 'rate', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	$sent = $GLOBALS['carrier_label_shippo_test_sent'];
	carrier_label_shippo_test_done();

	pg_assert_true($answer['success'], $answer['error']);
	pg_assert_same(array('POST /shipments/'), carrier_label_shippo_test_sent(), 'nothing is bought');
	pg_assert_same(array(8), $GLOBALS['carrier_label_shippo_test_timeouts']);
	pg_assert_false(isset($sent[0]['body']['extra']), 'no order reference on a quote');
	pg_assert_same(array(
		array('service' => 'dpd_de_classic', 'carrier' => 'dpd', 'amount' => 1190, 'currency' => 'EUR'),
		array('service' => 'deutsche_post_paket_international', 'carrier' => 'deutschepost', 'amount' => 1420, 'currency' => 'EUR'),
		array('service' => 'dhl_express_worldwide', 'carrier' => 'dhl', 'amount' => 3250, 'currency' => 'EUR'),
	), $answer['quotes']);
}

function test_carrier_label_shippo_rate_quotes_take_the_sender_amount_and_the_lower()
{
	// A US shop shipping to Germany: amount is in USD (what Shippo charges,
	// the shop's base currency), amount_local in EUR (the recipient's), which
	// checkout drops when the shop keeps no EUR exchange rate.
	$quotes = pg_label_shippo_rate_quotes(array(
		array('servicelevel' => array('token' => 'usps_priority'), 'provider' => 'USPS', 'amount' => '9.00', 'currency' => 'USD', 'amount_local' => '8.30', 'currency_local' => 'eur'),
		array('servicelevel' => array('token' => 'usps_priority'), 'provider' => 'USPS', 'amount' => '8.00', 'currency' => 'usd', 'amount_local' => '7.40', 'currency_local' => 'EUR'),
		array('servicelevel' => array('token' => 'fedex_ground'), 'provider' => 'FedEx', 'amount_local' => '15.00', 'currency_local' => 'EUR'),
		array('servicelevel' => array('token' => 'ups_ground'), 'provider' => 'UPS', 'amount' => '12.005', 'currency' => 'USD'),
		array('servicelevel' => array('token' => ''), 'amount' => '1.00', 'currency' => 'USD'),
		array('servicelevel' => array('token' => 'free_text'), 'amount' => 'free', 'currency' => 'USD'),
		'nothing',
	));

	pg_assert_same(array(
		array('service' => 'usps_priority', 'carrier' => 'usps', 'amount' => 800, 'currency' => 'USD'),
		array('service' => 'ups_ground', 'carrier' => 'ups', 'amount' => 1201, 'currency' => 'USD'),
		array('service' => 'fedex_ground', 'carrier' => 'fedex', 'amount' => 1500, 'currency' => 'EUR'),
	), $quotes);

	// The cheapest is bought by what Shippo charges, not the local price.
	$picked = pg_label_shippo_rate_pick(array(
		array('object_id' => 'aaaa1111', 'amount' => '9.00', 'currency' => 'USD', 'amount_local' => '7.00', 'currency_local' => 'EUR'),
		array('object_id' => 'bbbb2222', 'amount' => '8.00', 'currency' => 'USD', 'amount_local' => '8.50', 'currency_local' => 'EUR'),
	), '');
	pg_assert_same('bbbb2222', $picked['object_id']);
}

function test_carrier_label_shippo_rate_without_rates_or_answer()
{
	carrier_label_shippo_test_stub(array('POST /shipments/' => array('shipment_no_rates.json')));
	$empty = pg_label_call('shippo', 'rate', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	$unreached = pg_label_call('shippo', 'rate', array(carrier_label_shippo_test_shipment(), carrier_label_shippo_test_account()));
	carrier_label_shippo_test_done();

	foreach (array('empty' => $empty, 'unreached' => $unreached) as $case => $answer) {
		pg_assert_false($answer['success'], $case);
		pg_assert_false($answer['unclear'], $case . ': a shipment costs nothing');
	}
}

// Shippo takes 121 characters in street1 and 100 in street2: what does not
// fit in the first goes on in the second, and an address both cannot hold is
// refused with its length before a call.
function test_carrier_label_shippo_long_address_goes_on_in_the_second_line()
{
	$shipment = carrier_label_shippo_test_shipment();
	$shipment['recipient']['address_1'] = str_repeat('Lange Straße ', 10) . '12';
	$shipment['recipient']['address_2'] = 'Hinterhaus';
	$to = pg_label_shippo_shipment_body($shipment, carrier_label_shippo_test_account())['address_to'];

	pg_assert_same(trim(str_repeat('Lange Straße ', 9)), $to['street1'], 'cut between two words');
	pg_assert_same('Lange Straße 12 Hinterhaus', $to['street2']);

	$shipment['recipient']['address_1'] = str_repeat('a', 121);
	$shipment['recipient']['address_2'] = str_repeat('b', 101);
	carrier_label_shippo_test_stub(array());
	$answer = pg_label_call('shippo', 'create', array($shipment, carrier_label_shippo_test_account()));
	$rate = pg_label_call('shippo', 'rate', array($shipment, carrier_label_shippo_test_account()));
	$sent = carrier_label_shippo_test_sent();
	carrier_label_shippo_test_done();

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_contains('Shippo takes an address of at most 221 characters and this one has 223', $answer['error']);
	pg_assert_false($rate['success']);
	pg_assert_same(array(), $sent, 'nothing reaches Shippo');
}
