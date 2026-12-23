<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A label service asked for its prices while a shopper waits at checkout gets
 * eight seconds, as Shippo's does, not the 45 or 60 seconds of buying a
 * label.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

pg_label_load('geliver');
pg_label_load('sendcloud');

// The seconds each request of a driver was given.
function label_rate_wait_test_seconds($driver, $account, $answers)
{
	$seconds = array();
	$setter = 'pg_label_' . $driver . '_transport';

	$setter(function ($method, $url, $headers, $body, $timeout = null) use (&$seconds, &$answers) {
		$seconds[] = $timeout;
		$answer = array_shift($answers);

		return ($answer === null)
			? array('status' => 0, 'body' => '', 'error' => 'Operation timed out', 'sent' => true)
			: array('status' => 200, 'body' => $answer, 'error' => '', 'sent' => true);
	});

	$shipment = array('recipient' => array('country' => 'NL', 'zip' => '1012AB'), 'parcel' => array('length' => 10, 'width' => 10, 'height' => 10, 'weight' => 1));
	$rate = pg_label_call($driver, 'rate', array($shipment, $account));
	$track = pg_label_call($driver, 'track', array('123e4567-e89b-12d3-a456-426614174000', $account));
	$setter(null, true);

	return array('seconds' => $seconds, 'rate' => $rate, 'track' => $track);
}

function test_label_rate_wait_geliver()
{
	$run = label_rate_wait_test_seconds('geliver', array('api_token' => 'token-1234', 'mode' => 'live', 'service' => ''), array());

	pg_assert_same(8, isset($run['seconds'][0]) ? $run['seconds'][0] : null, 'the price list');
	pg_assert_same(45, isset($run['seconds'][1]) ? $run['seconds'][1] : null, 'tracking keeps its time');
	pg_assert_false($run['rate']['success'], 'no answer, no price');
}

function test_label_rate_wait_sendcloud()
{
	$sender = '{"data":[{"id":1,"country_code":"NL","postal_code":"1012AB"}]}';
	$run = label_rate_wait_test_seconds('sendcloud', array('public_key' => 'public-1', 'secret_key' => 'secret-1', 'mode' => 'live', 'sender_address' => ''), array($sender));

	pg_assert_same(array(8, 8), array_slice($run['seconds'], 0, 2), 'the sender address and the prices');
	pg_assert_same(60, isset($run['seconds'][2]) ? $run['seconds'][2] : null, 'tracking keeps its time');
}
