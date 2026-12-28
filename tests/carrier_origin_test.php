<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A carrier is asked for a rate or a delivery date only when the place parcels
 * are sent from is known: USPS, UPS and FedEx with an organization's address
 * nobody typed, with one that lacks a part, and in a country without postal
 * codes. A rate in another currency than the shop's is refused. No carrier is called: shipping.php runs in a process of its own with
 * the network and the database replaced.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

/**
 * Asks each carrier as the checkout does, twice, with the organization's
 * address given.
 *
 * @param array $address address_1, city, state, zip_code, country, and
 *                       zip_used (countries.zip_code_required), base (the
 *                       shop's currency), charged (the currency UPS answers
 *                       a rate in, '' for a refusal), kept (a rate in the
 *                       cache)
 * @return array|null sent (carrier => URLs), rates, dates, log, currency_log;
 *                    null when a process cannot be started here
 */
function carrier_origin_test_run(array $address)
{
	$address += array('address_1' => '', 'city' => '', 'state' => '', 'zip_code' => '', 'country' => 'United States', 'zip_used' => '1', 'base' => 'USD', 'charged' => '', 'kept' => '');

	return pg_test_php_run('$address = ' . var_export($address, true) . ";\n" . <<<'PHP'
$dir = sys_get_temp_dir() . '/pg_origin_' . getmypid();
mkdir($dir . '/data/temp', 0777, true);

if (!@symlink($pg_dir . '/includes', $dir . '/includes')) {
	echo 'null';
	exit;
}

register_shutdown_function(function () use ($dir) {
	@unlink($dir . '/data/temp/carrier_origin.json');
	@unlink($dir . '/includes');
	@rmdir($dir . '/data/temp');
	@rmdir($dir . '/data');
	@rmdir($dir);
});

define('PG_FUNCTIONS_DIR', $dir);
define('UPS', true);
define('FEDEX', true);
define('BASE_CURRENCY_CODE', $address['base']);
define('ORGANIZATION_NAME', 'Shop');
define('ORGANIZATION_ADDRESS_1', $address['address_1']);
define('ORGANIZATION_ADDRESS_2', '');
define('ORGANIZATION_CITY', $address['city']);
define('ORGANIZATION_STATE', $address['state']);
define('ORGANIZATION_ZIP_CODE', $address['zip_code']);
define('ORGANIZATION_COUNTRY', $address['country']);

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function pg_log_lang($text) { return lang($text); }
function pg_staff_lang($build) { return $build(); }
function e($text) { return $text; }
function h($text) { return $text; }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function pg_order_log_money($cents) { return (string) $cents; }
function get_shipping_service_name($service) { return $service; }
function pg_shipping_rates_purge($now) { }
function db($sql) { return true; }
function db_items($sql) { return array(); }
function db_values($sql) { return array('usps_priority', 'ups_ground', 'fedex_ground'); }
function db_value($sql)
{
	if (strpos($sql, 'zip_code_required') !== false) {
		return $GLOBALS['address']['zip_used'];
	}

	return (strpos($sql, 'FROM shipping_rates') !== false) ? $GLOBALS['address']['kept'] : '1';
}
function pg_sales_map_country_code($country)
{
	$codes = array('United States' => 'US', 'Hong Kong' => 'HK', 'Germany' => 'DE');

	return $codes[$country] ?? '';
}
function pg_connect_schema_ready() { return true; }
function pg_connect_app($key) { return array('client_id' => 'id', 'client_secret' => 'secret', 'secret_stored' => true, 'options' => array(), 'enabled' => true); }
function pg_connect_service_get($key) { return $GLOBALS['kept'][$key] ?? array(); }
function pg_connect_service_put($key, $label, $value) { $GLOBALS['kept'][$key] = $value; }
function pg_curl_tls_hint($errno) { return ''; }

// Gives a token and refuses every question after it.
function pg_curl_run($method, $url, $options)
{
	$GLOBALS['sent'][] = $url;
	$GLOBALS['bodies'][] = json_encode($options);

	if ((strpos($url, '/api/rating/') !== false) && ($GLOBALS['address']['charged'] !== '')) {
		return array('ok' => true, 'status' => 200, 'errno' => 0, 'error' => '', 'body' => json_encode(array('RateResponse' => array('RatedShipment' => array(
			array('Service' => array('Code' => '03'), 'TotalCharges' => array('CurrencyCode' => $GLOBALS['address']['charged'], 'MonetaryValue' => '23.10')))))));
	}

	return (strpos($url, 'token') !== false)
		? array('ok' => true, 'status' => 200, 'body' => '{"access_token":"t","expires_in":3600}', 'errno' => 0, 'error' => '')
		: array('ok' => false, 'status' => 400, 'body' => '{}', 'errno' => 0, 'error' => '');
}

// The sales map is not needed for the country's code here.
$GLOBALS['address'] = $address;
$GLOBALS['log'] = $GLOBALS['kept'] = array();
$carrier_api = (string) file_get_contents($pg_dir . '/includes/fn/carrier_api.php');
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');", '', $carrier_api));
$shipping = (string) file_get_contents($pg_dir . '/shipping.php');
eval('?>' . $shipping);

$items = array(array('quantity' => 1, 'name' => 'Box', 'weight' => 1, 'length' => 1, 'width' => 1, 'height' => 1, 'container_required' => 0));
$out = array('sent' => array(), 'rates' => array(), 'dates' => array());

for ($visit = 1; $visit <= 2; $visit++) {
	foreach (array('usps' => 'usps_priority', 'ups' => 'ups_ground') as $carrier => $service) {
		$GLOBALS['sent'] = $GLOBALS['bodies'] = array();
		$out['rates'][$carrier] = get_shipping_realtime_rate(array('service' => $service, 'realtime_rate' => 1, 'state' => 'NY', 'zip_code' => '10001', 'country' => 'US', 'items' => $items));
		$out['sent'][$carrier] = $GLOBALS['sent'];
	}

	$GLOBALS['sent'] = $GLOBALS['bodies'] = array();
	$out['dates']['usps'] = get_usps_delivery_date(array('service' => 'usps_priority', 'ship_date' => '2026-12-28', 'zip_code' => '10001'))['status'];
	$out['sent']['usps_date'] = $GLOBALS['sent'];
	$GLOBALS['sent'] = $GLOBALS['bodies'] = array();
	$out['dates']['fedex'] = get_fedex_delivery_date(array('service' => 'fedex_ground', 'ship_date' => '2026-12-28', 'zip_code' => '10001', 'country' => 'US', 'weight' => 1))['status'];
	$out['sent']['fedex'] = $GLOBALS['sent'];
	$out['fedex_body'] = implode('', $GLOBALS['bodies']);
}

$out['log'] = array_values(array_filter($GLOBALS['log'], function ($line) {
	return strpos($line, 'is not asked') !== false;
}));

$out['currency_log'] = array_values(array_filter($GLOBALS['log'], function ($line) {
	return strpos($line, 'gives its rates in') !== false;
}));

echo json_encode($out);
PHP
	);
}

function test_carrier_origin_no_address_asks_nobody()
{
	$run = carrier_origin_test_run(array());

	if ($run === null) {
		return;
	}

	if (!pg_assert_true(isset($run['sent']), 'the carriers were tried: ' . json_encode($run))) {
		return;
	}

	pg_assert_same(array('usps' => array(), 'ups' => array(), 'usps_date' => array(), 'fedex' => array()), $run['sent'], 'nothing is sent, no token either');
	pg_assert_same(array('usps' => false, 'ups' => false), $run['rates'], 'checkout reads it as a carrier without a rate');
	pg_assert_same(array('usps' => 'error', 'fedex' => 'error'), $run['dates'], 'and counts the delivery date itself');
	pg_assert_same(3, count($run['log']), 'the Site Log says it once a carrier, not at every visit: ' . json_encode($run['log']));
}

function test_carrier_origin_sample_address_asks_nobody()
{
	$run = carrier_origin_test_run(array('address_1' => '1234 Any Street', 'city' => 'Anytown', 'state' => 'Any State', 'zip_code' => '99999'));

	if ($run !== null) {
		pg_assert_same(array(), array_merge(array(), ...array_values($run['sent'] ?? array(array('no run')))), 'a sample is an address nobody typed');
	}
}

function test_carrier_origin_typed_address_is_asked_as_before()
{
	$run = carrier_origin_test_run(array('address_1' => '1 Peachtree St', 'city' => 'Atlanta', 'state' => 'GA', 'zip_code' => '30301'));

	if ($run === null) {
		return;
	}

	foreach (array('usps', 'ups', 'usps_date', 'fedex') as $question) {
		pg_assert_true(!empty($run['sent'][$question]), $question . ' is asked');
	}

	pg_assert_same(array(), $run['log'], 'and nobody is told anything');
	pg_assert_contains('30301', $run['fedex_body'] ?? '');
}

function test_carrier_origin_country_without_postal_codes()
{
	$run = carrier_origin_test_run(array('address_1' => '1 Queen\'s Road', 'city' => 'Central', 'country' => 'Hong Kong', 'zip_used' => '0'));

	if ($run === null) {
		return;
	}

	pg_assert_true(!empty($run['sent']['fedex']), 'FedEx is asked by the town');
	pg_assert_contains('HK', $run['fedex_body'] ?? '');
	pg_assert_contains('Central', $run['fedex_body'] ?? '');
	pg_assert_same(array(), array_merge($run['sent']['usps'], $run['sent']['ups'], $run['sent']['usps_date']), 'USPS and UPS price parcels inside the United States alone');
}

function test_carrier_origin_missing_names_the_part()
{
	$address = array('address_1' => '1 Main St', 'city' => '', 'state' => '', 'zip_code' => '');
	$cases = array(
		array('usps', array('zip_code' => ' '), true, 'address'),
		array('fedex', array(), false, 'address'),
		array('usps', $address, true, 'zip_code'),
		array('ups', array('city' => 'Dubai') + $address, false, 'zip_code'),
		array('fedex', array('city' => 'Dubai') + $address, false, ''),
		array('fedex', $address, false, 'city'),
		array('fedex', array('city' => 'Berlin') + $address, true, 'postal_code'),
		array('fedex', array('zip_code' => '10115') + $address, true, ''),
		array('ups', array('zip_code' => '30301') + $address, true, ''),
		// The owner typed the ZIP code over the sample's.
		array('ups', array('address_1' => '1234 Any Street', 'zip_code' => '30301') + $address, true, ''),
	);

	foreach ($cases as $i => $case) {
		pg_assert_same($case[3], pg_carrier_origin_missing($case[0], $case[1], $case[2]), 'case ' . $i);
	}
}

function test_carrier_origin_fedex_shipper()
{
	$shipper = function ($origin) {
		return pg_fedex_rate_request($origin, array('zip_code' => '10001', 'country' => 'US'), '2026-12-28', 1, '1')['requestedShipment']['shipper']['address'];
	};

	pg_assert_same(array('postalCode' => '30301', 'countryCode' => 'US'), $shipper(array('zip_code' => '30301', 'city' => 'Atlanta', 'country' => 'US')), 'as before in the United States');
	pg_assert_same(array('city' => 'Central', 'countryCode' => 'HK'), $shipper(array('zip_code' => '', 'city' => 'Central', 'country' => 'HK')));
}

function test_carrier_origin_owner_is_told()
{
	foreach (array('address', 'zip_code', 'postal_code', 'city') as $missing) {
		pg_assert_contains('FedEx', pg_carrier_origin_line('fedex', $missing), $missing);
	}

	pg_assert_same('', pg_carrier_origin_line('fedex', ''));

	$connections = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');
	$fields = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/carrier_api.php');

	pg_assert_contains('pg_carrier_origin_notice($id', $connections, 'the carrier\'s page of Connections');
	pg_assert_contains('$notice = pg_carrier_origin_notice($carrier);', $fields, 'the Shipping card');
}

function test_carrier_currency_another_one_is_refused()
{
	$typed = array('address_1' => '1 Peachtree St', 'city' => 'Atlanta', 'state' => 'GA', 'zip_code' => '30301');

	// The shop's own currency: charged as before.
	$run = carrier_origin_test_run($typed + array('charged' => 'USD'));

	if ($run === null) {
		return;
	}

	pg_assert_same(2310, $run['rates']['ups'] ?? null, 'a rate in the shop\'s currency: ' . json_encode($run));
	pg_assert_same(array(), $run['currency_log'] ?? null);

	// A shop in euros: neither is asked for a rate, nor is one kept from
	// before charged; USPS's delivery date has no currency.
	$run = carrier_origin_test_run($typed + array('base' => 'EUR', 'charged' => 'USD', 'kept' => '2310'));
	pg_assert_same(array('usps' => false, 'ups' => false), $run['rates'] ?? null, 'dollars are not euros');
	pg_assert_same(array(), array_merge($run['sent']['usps'], $run['sent']['ups']), 'nobody waits for a rate that is refused');
	pg_assert_true(!empty($run['sent']['usps_date']), 'the date is still asked');
	pg_assert_same(2, count($run['currency_log']), 'said once a carrier in two visits: ' . json_encode($run['currency_log']));
	pg_assert_contains('EUR', $run['currency_log'][0] ?? '');

	// UPS answers in another currency than a shop in dollars.
	$run = carrier_origin_test_run($typed + array('charged' => 'CAD'));
	pg_assert_same(false, $run['rates']['ups'] ?? null, 'Canadian dollars are refused');
	pg_assert_same(1, count($run['currency_log'] ?? array()), 'and said once');
	pg_assert_contains('CAD', $run['currency_log'][0] ?? '');
}

function test_carrier_currency_of_an_answer()
{
	$charge = function ($currency, $value) {
		return array('CurrencyCode' => $currency, 'MonetaryValue' => $value);
	};
	$data = array('RateResponse' => array('RatedShipment' => array(
		array('Service' => array('Code' => '03'), 'TotalCharges' => $charge('USD', '23.10'), 'NegotiatedRateCharges' => array('TotalCharge' => $charge('CAD', '19.75'))),
	)));

	pg_assert_same(array('ups_ground' => 2310), pg_ups_rate_parse($data, false, 'USD', $other));
	pg_assert_same('', $other);
	pg_assert_same(array(), pg_ups_rate_parse($data, true, 'USD', $other), 'the charge that is used is the one looked at');
	pg_assert_same('CAD', $other);

	pg_assert_same(array('usps' => 'USD', 'ups' => 'USD', 'fedex' => ''), array_combine(array('usps', 'ups', 'fedex'), array_map('pg_carrier_rate_currency', array('usps', 'ups', 'fedex'))), 'FedEx gives dates, no money');
}

// What the carrier's page of Connections and the shipping method's form say.
function test_carrier_rate_place()
{
	$html = function ($country, $base, array $carriers) {
		return pg_test_php_run('$given = ' . var_export(array($country, $base, $carriers), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ORGANIZATION_COUNTRY', $given[0]);
define('BASE_CURRENCY_CODE', $given[1]);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
function lang($text)
{
	return is_array($text) ? str_replace(array('{var:1}', '{var:2}', '{var:3}'), array_pad((array) $text['vars'], 3, ''), $text['string']) : $text;
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_connections_screen_list_url($query, $filter, $group) { return 'connections.php#connections-group-' . $group; }
function pg_sales_map_country_code($country) { return array('United States' => 'US', 'Germany' => 'DE')[$country] ?? ''; }
$source = (string) file_get_contents($pg_dir . '/includes/fn/carrier_api.php');
$source = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/(sales_map|fn\/connections_screen)\.php\'\);/m', '', $source);
eval('?>' . $source);
echo json_encode(array('html' => pg_carrier_rate_place_html($given[2], 'mb-4')));
PHP
		);
	};

	$home = $html('United States', 'USD', array('ups'));

	if ($home === null) {
		return;
	}

	pg_assert_contains('(UPS) are for parcels sent from the United States', $home['html'] ?? json_encode($home));
	pg_assert_same(false, strpos($home['html'] ?? 'alert', 'alert'), 'nothing more to say at home');
	pg_assert_contains('gives its rates in USD', $html('United States', 'EUR', array('ups'))['html'] ?? '', 'the currency is said where the carrier is set up');

	$away = $html('Germany', 'EUR', array('usps', 'ups', 'fedex'))['html'] ?? '';
	pg_assert_contains('(USPS, UPS)', $away);
	pg_assert_contains('Shippo, Sendcloud', $away);
	pg_assert_contains('href="/pinegrap/connections.php#connections-group-shipping"', $away);
	pg_assert_same(1, substr_count($away, 'class="alert'), 'one line');
	pg_assert_same('', $html('Germany', 'EUR', array('fedex'))['html'] ?? null, 'FedEx gives no rate');

	pg_assert_contains('pg_carrier_rate_place_html(array($id)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php'), 'the carrier\'s page');
	pg_assert_contains('are for parcels sent from the United States', pg_shipping_method_service_field(array('ups' => true), ''), 'the method\'s form');
}
