<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A carrier whose API is closed (UPS, USPS, FedEx) is asked once in a
 * request: checkout asks for every shipping method and recipient, and each
 * one waited the full time limit for the same silence.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Three calls to UPS and one to USPS; $answers is what each request gets.
function carrier_api_down_test_run($answers)
{
	return pg_test_php_run('$answers = ' . var_export($answers, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return $text; }
function db_value($sql) { return '1'; }
function pg_connect_schema_ready() { return true; }
function pg_connect_app($key) { return array('client_id' => 'id', 'client_secret' => 'secret', 'secret_stored' => true, 'options' => array(), 'enabled' => true); }
function pg_connect_service_get($key) { return isset($GLOBALS['kept'][$key]) ? $GLOBALS['kept'][$key] : array(); }
function pg_connect_service_put($key, $label, $value) { $GLOBALS['kept'][$key] = $value; }
function pg_curl_tls_hint($errno) { return ''; }

function pg_curl_run($method, $url, $options)
{
	$GLOBALS['sent'][] = $url;
	$answer = array_shift($GLOBALS['answers']);

	if ($answer === null) {
		return array('ok' => false, 'status' => 0, 'body' => '', 'errno' => 28, 'error' => 'Operation timed out');
	}

	return array('ok' => ($answer[0] === 200), 'status' => $answer[0], 'body' => $answer[1], 'errno' => 0, 'error' => '');
}

$GLOBALS['answers'] = $answers;
$GLOBALS['sent'] = array();
$GLOBALS['kept'] = array();

require $pg_dir . '/includes/fn/carrier_api.php';

$errors = array();

foreach (array('ups', 'ups', 'ups', 'usps') as $carrier) {
	$result = pg_carrier_api_call($carrier, 'POST', '/rate', array('a' => 1));
	$errors[] = $result['error'];
}

echo json_encode(array('sent' => $GLOBALS['sent'], 'errors' => $errors));
PHP
	);
}

function test_carrier_api_down_asks_a_closed_carrier_once()
{
	$run = carrier_api_down_test_run(array());

	if ($run === null) {
		return;
	}

	if (!pg_assert_true(isset($run['sent']), 'the calls ran: ' . json_encode($run))) {
		return;
	}

	pg_assert_same(array('https://onlinetools.ups.com/security/v1/oauth/token', 'https://apis.usps.com/oauth2/v3/token'), $run['sent'], 'one try for each carrier');
	pg_assert_contains('Operation timed out', $run['errors'][2], 'the later calls say why');
}

// The token is there and the rate call itself gets no answer.
function test_carrier_api_down_stops_after_an_unanswered_call()
{
	$run = carrier_api_down_test_run(array(array(200, '{"access_token":"t","expires_in":"3600"}')));

	if ($run === null) {
		return;
	}

	pg_assert_same(3, isset($run['sent']) ? count($run['sent']) : json_encode($run), 'token, one rate call, the other carrier');
}

// A refusal of one parcel says nothing about the next one.
function test_carrier_api_down_asks_again_after_a_refusal()
{
	$run = carrier_api_down_test_run(array(
		array(200, '{"access_token":"t","expires_in":"3600"}'),
		array(400, '{"errors":[{"code":"1","message":"no such parcel"}]}'),
		array(200, '{}'),
		array(200, '{}'),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('1: no such parcel', '', ''), isset($run['errors']) ? array_slice($run['errors'], 0, 3) : json_encode($run));
}
