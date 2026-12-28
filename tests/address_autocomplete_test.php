<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for address autocomplete (includes/fn/address_autocomplete.php) and
 * its drivers (includes/geo/autocomplete/): each provider's answer mapped
 * from a fixture to the one address shape, the boxes a Turkish address
 * fills, the input clean-up, and what the settings card and the provider's
 * page on Connections decide. No provider is called and no database is used.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/wide_address_lines.php');

require_once(__DIR__ . '/helpers/source_reader.php');

foreach (array('google_places', 'mapbox', 'photon') as $addr_test_driver) {
	require_once(PG_FUNCTIONS_DIR . '/includes/geo/autocomplete/' . $addr_test_driver . '.php');
}

function addr_test_fixture($name)
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/address_autocomplete/' . $name . '.json'), true);
}

function addr_test_before()
{
	$apps = array();

	foreach (array_keys(pg_addr_providers()) as $provider) {
		$apps[$provider] = array('key' => '', 'key_stored' => false, 'host' => '', 'enabled' => false, 'exists' => false);
	}

	return $apps;
}

// Google: place predictions only, a malformed place id dropped.
function test_address_autocomplete_google_suggestions()
{
	$items = pg_addr_google_places_items(addr_test_fixture('google_autocomplete'));

	pg_assert_same(1, count($items));
	pg_assert_same('ChIJ7cv00DwsDogRAMDACa2m4K8', $items[0]['id']);
	pg_assert_same('Moda Caddesi 12, Kadıköy/İstanbul, Türkiye', $items[0]['label']);
	pg_assert_same(null, $items[0]['address'], 'Place Details fills it');
	pg_assert_same(array(), pg_addr_google_places_items(null));
}

// Google Turkey: the İlçe is administrative_area_level_2.
function test_address_autocomplete_google_details_tr()
{
	$address = pg_addr_google_places_address(addr_test_fixture('google_details_tr'));

	pg_assert_same('Moda Caddesi 12', $address['street']);
	pg_assert_same('Kadıköy', $address['district']);
	pg_assert_same('Kadıköy', $address['city'], 'no locality: the district');
	pg_assert_same('İstanbul', $address['state']);
	pg_assert_same('34710', $address['postcode']);
	pg_assert_same('TR', $address['country']);
}

// Google elsewhere: number first in the US, the subpremise as street 2.
function test_address_autocomplete_google_details_us()
{
	$address = pg_addr_google_places_address(addr_test_fixture('google_details_us'));

	pg_assert_same('1600 Amphitheatre Parkway', $address['street']);
	pg_assert_same('Suite 4', $address['street_2']);
	pg_assert_same('Mountain View', $address['city']);
	pg_assert_same('', $address['district']);
	pg_assert_same('California', $address['state']);
	pg_assert_same('CA', $address['state_code']);
	pg_assert_same('US', $address['country']);
}

// Mapbox: addresses with a street only, the place the İlçe in Turkey.
function test_address_autocomplete_mapbox_items()
{
	$items = pg_addr_mapbox_items(addr_test_fixture('mapbox_forward'));

	pg_assert_same(2, count($items), 'the place feature has no street');
	pg_assert_same('Hauptstraße 5, 10827 Berlin, Germany', $items[0]['label']);
	pg_assert_same('Hauptstraße 5', $items[0]['address']['street']);
	pg_assert_same('Berlin', $items[0]['address']['city']);
	pg_assert_same('Schöneberg', $items[0]['address']['district']);
	pg_assert_same('BE', $items[0]['address']['state_code']);
	pg_assert_same('DE', $items[0]['address']['country']);

	pg_assert_same('Bağdat Caddesi 100', $items[1]['address']['street']);
	pg_assert_same('Kadıköy', $items[1]['address']['district']);
	pg_assert_same('İstanbul', $items[1]['address']['state']);
}

// Photon: the country filtered here, repeated street segments dropped, the
// county the İlçe in Turkey.
function test_address_autocomplete_photon_items()
{
	$items = pg_addr_photon_items(addr_test_fixture('photon'), 'TR');

	pg_assert_same(2, count($items));
	pg_assert_same('Moda Caddesi', $items[0]['address']['street']);
	pg_assert_same('Kadıköy', $items[0]['address']['district']);
	pg_assert_same('Moda Caddesi 12', $items[1]['address']['street']);
	pg_assert_same('Moda Caddesi 12, Kadıköy, İstanbul, 34710, TR', $items[1]['label']);

	$all = pg_addr_photon_items(addr_test_fixture('photon'), '');
	pg_assert_same(3, count($all));
	pg_assert_same('12 Rue de Moda', $all[2]['address']['street']);
	pg_assert_same('Paris', $all[2]['address']['city']);
}

function test_address_autocomplete_photon_host()
{
	pg_assert_same(PG_ADDR_PHOTON_HOST, pg_addr_photon_host(''));
	pg_assert_same(PG_ADDR_PHOTON_HOST, pg_addr_photon_host('http://photon.example.com'), 'https only');
	pg_assert_same(PG_ADDR_PHOTON_HOST, pg_addr_photon_host('https://a.example.com/?x=1'));
	pg_assert_same('https://geo.example.com:2322/photon', pg_addr_photon_host('https://geo.example.com:2322/photon/'));
}

// The labels-by-country rule: a Turkish pick writes the İlçe into the city box.
function test_address_autocomplete_boxes_tr()
{
	$boxes = pg_addr_boxes(pg_addr_google_places_address(addr_test_fixture('google_details_tr')));

	pg_assert_same('Caferağa Mah. Moda Caddesi 12', $boxes['address_1']);
	pg_assert_same('Kadıköy', $boxes['city']);
	pg_assert_same('İstanbul', $boxes['state']);
	pg_assert_same('34710', $boxes['zip_code']);
	pg_assert_same('TR', $boxes['country']);

	$other = pg_addr_boxes(array('city' => 'Berlin', 'district' => 'Schöneberg', 'country' => 'de'));
	pg_assert_same('Berlin', $other['city'], 'elsewhere the city');
	pg_assert_same('DE', $other['country']);

	$tr_city_only = pg_addr_boxes(array('city' => 'Ankara', 'country' => 'TR'));
	pg_assert_same('Ankara', $tr_city_only['city'], 'no district: the city');
}

// Turkey: a district that is the province (İl) is no İlçe. Mapbox names the
// province as the place of some addresses; Photon's city tag is free text
// ("ISTANBUL" beside the state "İstanbul"). The city box keeps what was typed.
function test_address_autocomplete_boxes_tr_province_as_district()
{
	$boxes = pg_addr_boxes(array('street' => 'Moda Caddesi 12', 'district' => 'İstanbul', 'city' => 'İstanbul', 'state' => 'İstanbul', 'country' => 'TR'));
	pg_assert_same('', $boxes['city'], 'the İl is not written as the İlçe');
	pg_assert_same('İstanbul', $boxes['state']);

	$boxes = pg_addr_boxes(array('street' => 'Moda Caddesi 12', 'district' => 'ISTANBUL', 'state' => 'İstanbul', 'country' => 'TR'));
	pg_assert_same('', $boxes['city'], 'case and dotted I ignored');

	$mapbox = pg_addr_mapbox_address(array('context' => array(
		'address' => array('address_number' => '100', 'street_name' => 'Bağdat Caddesi'),
		'place'   => array('name' => 'İstanbul'),
		'region'  => array('name' => 'İstanbul', 'region_code' => '34'),
		'country' => array('country_code' => 'TR'),
	)));
	pg_assert_same('', pg_addr_boxes($mapbox)['city'], 'Mapbox place that is the region');

	$photon = pg_addr_photon_address(array('type' => 'house', 'street' => 'Moda Caddesi', 'housenumber' => '12', 'county' => 'Kadıköy', 'city' => 'ISTANBUL', 'state' => 'İstanbul', 'countrycode' => 'TR'));
	pg_assert_same('Kadıköy', $photon['district']);
	pg_assert_same('Moda Caddesi 12, Kadıköy, İstanbul, TR', pg_addr_label($photon), 'the province named once');

	$photon = pg_addr_photon_address(array('type' => 'house', 'street' => 'Moda Caddesi', 'housenumber' => '12', 'city' => 'istanbul', 'state' => 'İstanbul', 'countrycode' => 'TR'));
	pg_assert_same('', $photon['district'], 'a city that is the province is no district');
	pg_assert_same('', pg_addr_boxes($photon)['city']);
}

// A field of the wrong type in one suggestion drops that suggestion only:
// the endpoint turns every warning into an error, and a cast of an array
// ended the whole answer as "no suggestions".
function test_address_autocomplete_wrong_field_types()
{
	$google = pg_addr_google_places_items(array('suggestions' => array(
		array('placePrediction' => array('placeId' => array('x'), 'text' => array('text' => 'A'))),
		array('placePrediction' => array('placeId' => 'ChIJ7cv00DwsDogRAMDACa2m4K8', 'text' => 'Moda')),
		array('placePrediction' => array('placeId' => 'ChIJ7cv00DwsDogRAMDACa2m4K8', 'text' => array('text' => array('Moda')))),
		array('placePrediction' => array('placeId' => 'ChIJ7cv00DwsDogRAMDACa2m4K9', 'text' => array('text' => 'Moda Caddesi'))),
	)));
	pg_assert_same(1, count($google));
	pg_assert_same('Moda Caddesi', $google[0]['label']);

	$address = pg_addr_google_places_address(array('addressComponents' => array(
		array('longText' => array('x'), 'shortText' => 'x', 'types' => array('route')),
		array('longText' => 'Ankara', 'shortText' => array('x'), 'types' => array('administrative_area_level_1')),
		array('longText' => 'Türkiye', 'shortText' => 'TR', 'types' => array('country')),
	)));
	pg_assert_same('', $address['street']);
	pg_assert_same('Ankara', $address['state']);
	pg_assert_same('', $address['state_code']);

	$mapbox = pg_addr_mapbox_items(array('features' => array(
		array('properties' => array('feature_type' => 'street', 'name' => array('x'), 'context' => array('country' => array('country_code' => 'DE')))),
		array('properties' => array('full_address' => array('x'), 'context' => array('street' => array('name' => 'Hauptstraße'), 'country' => array('country_code' => 'DE')))),
	)));
	pg_assert_same(1, count($mapbox));
	pg_assert_same('Hauptstraße, DE', $mapbox[0]['label']);
}

// A Turkish pick keeps its neighbourhood (mahalle): each provider's field.
function test_address_autocomplete_neighbourhood_by_provider()
{
	$google = pg_addr_google_places_address(addr_test_fixture('google_details_tr'));
	pg_assert_same('Caferağa', $google['neighbourhood'], 'administrative_area_level_4');

	$fixture = addr_test_fixture('google_details_tr');
	foreach ($fixture['addressComponents'] as $k => $c) {
		if (in_array('administrative_area_level_4', $c['types'], true)) {
			$fixture['addressComponents'][$k]['types'] = array('neighborhood', 'political');
		}
	}
	pg_assert_same('Caferağa', pg_addr_google_places_address($fixture)['neighbourhood'], 'else neighborhood');
	pg_assert_same('', pg_addr_google_places_address(addr_test_fixture('google_details_us'))['neighbourhood']);

	$mapbox = pg_addr_mapbox_items(addr_test_fixture('mapbox_forward'));
	pg_assert_same('', $mapbox[0]['address']['neighbourhood'], 'not Turkish');
	pg_assert_same('Schöneberg', $mapbox[0]['address']['district'], 'elsewhere still the district');
	pg_assert_same('Suadiye', $mapbox[1]['address']['neighbourhood'], 'no neighborhood: the locality');
	pg_assert_same('Kadıköy', $mapbox[1]['address']['district']);
	pg_assert_same('Suadiye Mah. Bağdat Caddesi 100', pg_addr_boxes($mapbox[1]['address'])['address_1']);

	$photon = pg_addr_photon_items(addr_test_fixture('photon'), '');
	pg_assert_same('Caferağa Mahallesi', $photon[0]['address']['neighbourhood']);
	pg_assert_same('Kadıköy', $photon[0]['address']['district']);
	pg_assert_same('Caferağa Mah. Moda Caddesi', pg_addr_boxes($photon[0]['address'])['address_1'], 'Mahallesi not doubled');
	pg_assert_same('', $photon[2]['address']['neighbourhood'], 'not Turkish');
}

// The suggestion's label names the neighbourhood after the street.
function test_address_autocomplete_neighbourhood_label()
{
	$photon = pg_addr_photon_items(addr_test_fixture('photon'), 'TR');
	pg_assert_same('Moda Caddesi, Caferağa Mahallesi, Kadıköy, İstanbul, 34710, TR', $photon[0]['label']);

	$mapbox = pg_addr_mapbox_items(addr_test_fixture('mapbox_forward'));
	pg_assert_same('Bağdat Caddesi 100, Suadiye, 34728 Kadıköy, İstanbul, Türkiye', $mapbox[1]['label']);
	pg_assert_same('Hauptstraße 5, 10827 Berlin, Germany', $mapbox[0]['label'], 'not Turkish: unchanged');

	$named = array('street' => 'Moda Caddesi 12', 'neighbourhood' => 'Caferağa', 'country' => 'TR');
	pg_assert_same('Moda Caddesi 12, CAFERAĞA MAH., Kadıköy', pg_addr_label_with_neighbourhood('Moda Caddesi 12, CAFERAĞA MAH., Kadıköy', $named), 'already named');
}

// The neighbourhood's spellings, and when it is not written.
function test_address_autocomplete_neighbourhood_boxes()
{
	foreach (array('Caferağa Mahallesi', 'Caferağa Mah.', 'Caferağa Mah', 'Caferağa Mh.', 'Caferağa Mh', 'Caferağa MAHALLESİ', 'Caferağa') as $spelling) {
		$boxes = pg_addr_boxes(array('street' => 'Moda Caddesi 12', 'neighbourhood' => $spelling, 'district' => 'Kadıköy', 'state' => 'İstanbul', 'country' => 'TR'));
		pg_assert_same('Caferağa Mah. Moda Caddesi 12', $boxes['address_1'], $spelling);
		pg_assert_same('', $boxes['address_2'], $spelling);
	}

	$tr = array('street' => 'Moda Caddesi 12', 'neighbourhood' => 'Caferağa', 'district' => 'Kadıköy', 'state' => 'İstanbul', 'country' => 'TR');

	$no_street = pg_addr_boxes(array_merge($tr, array('street' => '')));
	pg_assert_same('', $no_street['address_1'], 'no street: nothing written');
	pg_assert_same('', $no_street['address_2']);

	pg_assert_same('Caferaga Mah. Moda Caddesi 12', pg_addr_boxes(array_merge($tr, array('street' => 'Caferaga Mah. Moda Caddesi 12')))['address_1'], 'already in the street, accents ignored');
	pg_assert_same('Moda Caddesi 12', pg_addr_boxes(array_merge($tr, array('neighbourhood' => 'KADIKÖY Mahallesi')))['address_1'], 'the İlçe\'s own name');

	// Longer than 50 characters: the street stays, the neighbourhood goes to Address 2.
	$long = array_merge($tr, array('street' => 'Bağdat Caddesi Şaşkınbakkal Apartmanı 100', 'neighbourhood' => 'Feneryolu Mahallesi'));
	$boxes = pg_addr_boxes($long);
	pg_assert_same('Bağdat Caddesi Şaşkınbakkal Apartmanı 100', $boxes['address_1']);
	pg_assert_same('Feneryolu Mah.', $boxes['address_2']);

	$with_2 = pg_addr_boxes(array_merge($long, array('street_2' => 'Daire 4')));
	pg_assert_same('Daire 4', $with_2['address_2'], 'an answer with street_2 keeps it');

	$fits = pg_addr_boxes(array_merge($tr, array('street' => str_repeat('a', 36))));
	pg_assert_same(50, mb_strlen($fits['address_1'], 'UTF-8'), '50 characters still fit');
	$over = pg_addr_boxes(array_merge($tr, array('street' => str_repeat('a', 37))));
	pg_assert_same(str_repeat('a', 37), $over['address_1'], '51 do not');
	pg_assert_same('Caferağa Mah.', $over['address_2']);

	// Not Turkish: unchanged, even with a neighbourhood field.
	$other = pg_addr_boxes(array('street' => 'Hauptstraße 5', 'neighbourhood' => 'Schöneberg', 'district' => 'Schöneberg', 'city' => 'Berlin', 'country' => 'DE'));
	pg_assert_same('Hauptstraße 5', $other['address_1']);
	pg_assert_same('', $other['address_2']);
	pg_assert_same('Berlin', $other['city']);
}

function test_address_autocomplete_street_line()
{
	pg_assert_same('Moda Caddesi 12', pg_addr_street_line('Moda Caddesi', '12', 'TR'));
	pg_assert_same('10 Downing Street', pg_addr_street_line('Downing Street', '10', 'gb'));
	pg_assert_same('Main Street', pg_addr_street_line('Main Street', '', 'US'));
	pg_assert_same('', pg_addr_street_line('', '5', 'US'), 'a number alone is no street');
}

function test_address_autocomplete_input()
{
	pg_assert_same('', pg_addr_text('ab'), 'too short');
	pg_assert_same('', pg_addr_text(array('Moda')));
	pg_assert_same('', pg_addr_text("Mod\xC3"), 'not UTF-8');
	pg_assert_same('Moda Cd 12', pg_addr_text("  Moda\tCd\n12 "));
	pg_assert_same(200, mb_strlen(pg_addr_text(str_repeat('ş', 300)), 'UTF-8'));

	pg_assert_same('TR', pg_addr_country(' tr '));
	pg_assert_same('', pg_addr_country('Turkey'));
	pg_assert_same('', pg_addr_country(null));

	pg_assert_same('tr', pg_addr_lang('tr-TR'));
	pg_assert_same('de', pg_addr_lang('DE'));
	pg_assert_same('en', pg_addr_lang('x"><'));
}

// The browser gets ids and labels only; the session keeps the addresses.
function test_address_autocomplete_items_split()
{
	$split = pg_addr_items_split(array(
		array('id' => 'ChIJ7cv00DwsDogRAMDACa2m4K8', 'label' => 'A', 'address' => null),
		array('id' => '', 'label' => 'B', 'address' => array('street' => 'Moda Caddesi')),
	));

	pg_assert_same(2, count($split['items']));
	pg_assert_same(array('id', 'label'), array_keys($split['items'][1]));
	pg_assert_same(null, $split['store']['ChIJ7cv00DwsDogRAMDACa2m4K8']);
	pg_assert_same('Moda Caddesi', $split['store'][$split['items'][1]['id']]['street']);

	$many = array_fill(0, 9, array('id' => '', 'label' => 'x', 'address' => array()));
	pg_assert_same(PG_ADDR_SUGGESTIONS, count(pg_addr_items_split($many)['items']));
}

function test_address_autocomplete_http_answer()
{
	$ok = pg_addr_http_answer(array('ok' => true, 'status' => 200, 'body' => '{"features":[]}', 'error' => ''));
	pg_assert_true($ok['ok']);

	$google = pg_addr_http_answer(array('ok' => false, 'status' => 403, 'body' => '{"error":{"code":403,"message":"API key not valid."}}', 'error' => ''));
	pg_assert_false($google['ok']);
	pg_assert_true($google['refused']);
	pg_assert_same('API key not valid.', $google['error']);

	$mapbox = pg_addr_http_answer(array('ok' => false, 'status' => 401, 'body' => '{"message":"Not Authorized - Invalid Token"}', 'error' => ''));
	pg_assert_same('Not Authorized - Invalid Token', $mapbox['error']);

	$down = pg_addr_http_answer(array('ok' => false, 'status' => 0, 'body' => '', 'error' => 'Operation timed out'));
	pg_assert_false($down['refused']);
	pg_assert_same('Operation timed out', $down['error']);
}

function test_address_autocomplete_settings_decide()
{
	$before = addr_test_before();

	pg_assert_same(null, pg_addr_settings_decide(array(), $before, ''), 'no card');
	pg_assert_same(null, pg_addr_settings_decide(array('addr_provider' => 'nope'), $before, ''));

	// On with a provider not connected: the switch is marked, nothing written.
	$d = pg_addr_settings_decide(array('addr_provider' => 'google_places', 'addr_enabled' => '1'), $before, '');
	pg_assert_true(isset($d['marks']['addr_enabled']));
	pg_assert_contains('Connections', $d['marks']['addr_enabled']);
	pg_assert_same('none', $d['action']);

	// A stored key: switched on, the others off.
	$stored = $before;
	$stored['google_places'] = array('key' => 'K', 'key_stored' => true, 'host' => '', 'enabled' => false, 'exists' => true);
	$stored['mapbox'] = array('key' => 'M', 'key_stored' => true, 'host' => '', 'enabled' => true, 'exists' => true);
	$d = pg_addr_settings_decide(array('addr_provider' => 'google_places', 'addr_enabled' => '1'), $stored, '');
	pg_assert_same(array(), $d['marks']);
	pg_assert_same('switch', $d['action']);
	pg_assert_false($d['create'], 'its row is there');

	// Already on alone: nothing written, an unreadable key included.
	$on = $before;
	$on['google_places'] = array('key' => '', 'key_stored' => true, 'host' => '', 'enabled' => true, 'exists' => true);
	$d = pg_addr_settings_decide(array('addr_provider' => 'google_places', 'addr_enabled' => '1'), $on, '');
	pg_assert_same(array(), $d['marks'], 'a running store keeps saving');
	pg_assert_same('none', $d['action']);

	// Off: always written, never refused.
	$d = pg_addr_settings_decide(array('addr_provider' => 'google_places'), $on, 'No key.');
	pg_assert_same('switch', $d['action']);
	pg_assert_same(array(), $d['marks']);
	pg_assert_same('none', pg_addr_settings_decide(array('addr_provider' => 'mapbox'), $before, '')['action'], 'off and off');

	// Photon needs no account; switched on with no row, the row is made.
	$d = pg_addr_settings_decide(array('addr_provider' => 'photon', 'addr_enabled' => '1'), $before, '');
	pg_assert_same(array(), $d['marks']);
	pg_assert_same('switch', $d['action']);
	pg_assert_true($d['create']);

	$d = pg_addr_settings_decide(array('addr_provider' => 'photon', 'addr_enabled' => '1'), $before, 'No key.');
	pg_assert_same('No key.', $d['marks']['addr_enabled'], 'a row that cannot be kept is refused on the switch');
}

function test_address_autocomplete_page_decide()
{
	$none = array('key' => '', 'key_stored' => false, 'host' => '', 'enabled' => false, 'exists' => false);

	pg_assert_same(null, pg_addr_page_decide('nope', array(), $none, ''));

	// A key provider: the key is required while none is stored.
	$d = pg_addr_page_decide('google_places', array('addr_google_places_key' => ''), $none, '');
	pg_assert_same(array('addr_google_places_key'), array_keys($d['marks']));
	pg_assert_false($d['changed']);

	$d = pg_addr_page_decide('google_places', array('addr_google_places_key' => ' K2 '), $none, '');
	pg_assert_same(array(), $d['marks']);
	pg_assert_same('K2', $d['key']);
	pg_assert_true($d['changed']);

	// A stored key is kept by an empty box; nothing changed, nothing written.
	$stored = array('key' => 'K', 'key_stored' => true, 'host' => '', 'enabled' => true, 'exists' => true);
	$d = pg_addr_page_decide('mapbox', array(), $stored, '');
	pg_assert_same(array(), $d['marks']);
	pg_assert_false($d['changed']);

	$unreadable = array('key' => '', 'key_stored' => true, 'host' => '', 'enabled' => true, 'exists' => true);
	pg_assert_contains('encryption key', pg_addr_page_decide('mapbox', array(), $unreadable, '')['marks']['addr_mapbox_key']);

	// Photon: the public server needs nothing typed; its first save keeps a row.
	$d = pg_addr_page_decide('photon', array('addr_photon_host' => ''), $none, '');
	pg_assert_same(array(), $d['marks']);
	pg_assert_true($d['changed']);

	$photon = array('key' => '', 'key_stored' => false, 'host' => 'https://p.example', 'enabled' => false, 'exists' => true);
	pg_assert_false(pg_addr_page_decide('photon', array('addr_photon_host' => 'https://p.example/'), $photon, '')['changed'], 'the same server');
	pg_assert_true(isset(pg_addr_page_decide('photon', array('addr_photon_host' => 'http://x'), $photon, '')['marks']['addr_photon_host']));

	// A change that cannot be kept is refused on its box.
	pg_assert_same('No key.', pg_addr_page_decide('google_places', array('addr_google_places_key' => 'K'), $none, 'No key.')['marks']['addr_google_places_key']);

	// Save and try needs a test address; it is asked whether the provider is on or not.
	$d = pg_addr_page_decide('mapbox', array('submit_try' => '1', 'addr_test_text' => 'a'), $stored, '');
	pg_assert_true(isset($d['marks']['addr_test_text']));

	$d = pg_addr_page_decide('mapbox', array('submit_try' => '1', 'addr_test_text' => 'Moda Caddesi'), array('enabled' => false) + $stored, '');
	pg_assert_same(array(), $d['marks']);
	pg_assert_same('Moda Caddesi', $d['test']);
	pg_assert_same('', pg_addr_page_decide('mapbox', array('addr_test_text' => 'Moda Caddesi'), $stored, '')['test'], 'Save alone tries nothing');
}

// Every address form prints pg_ship_to_district_script(), which carries the
// suggestion list's script, so checkout, the address book and the panel's
// verified form get it without a hook of their own.
function test_address_autocomplete_form_hook_rides_the_district_script()
{
	$shipping = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
	$start = strpos($shipping, "\nfunction pg_ship_to_district_script(");
	pg_assert_true($start !== false);
	pg_assert_contains("pg_addr_suggest_script()", substr($shipping, $start, 3000));

	foreach (array('includes/fn/widgets_shipping_address.php', 'includes/fn/widgets_account.php', 'includes/fn/widgets_express_order.php', 'includes/fn/widgets_billing_information.php', 'includes/forms/verified_shipping_address_form.php') as $file) {
		pg_assert_contains('pg_ship_to_district_script()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The script: the form's own token, the boxes by the street box's prefix,
// the panel's state_id pick list, the country before the state, and no new
// request for the street box it fills itself.
function test_address_autocomplete_form_hook_script()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
	$start = strpos($source, "\nfunction pg_addr_suggest_script(");
	pg_assert_true($start !== false);
	$script = substr($source, $start, 9000);

	pg_assert_contains('f.elements.token', $script);
	pg_assert_contains('/^(.*)address_1$/', $script);
	pg_assert_contains('e[p+"state"]||e[p+"state_id"]', $script);
	pg_assert_contains('if(!typed(ev)){if(ev.isTrusted){clearTimeout(timer);++seq;close();}return;}', $script);
	pg_assert_contains('put(e[p+"address_2"],b.address_2,true)', $script, 'the second line only while empty');
	pg_assert_true(strpos($script, 'p+"country"') < strpos($script, 'e[p+"state"]'), 'country first');
	pg_assert_contains('role","combobox"', $script);
	pg_assert_contains('!pg_addr_ready()', $script, 'nothing while no provider is on');
}

// Runs the form script's fill in Node on a stand-in form: $controls is name
// => value (an input) or array('value' => …, 'options' => array(value =>
// text)) (a pick list). Returns name => value after the fill and the events
// each control got; null when Node cannot run.
function addr_test_fill_run($controls, $boxes, $prefix = '')
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
	$start = strpos($source, "<<<'JS'\n", strpos($source, "\nfunction pg_addr_suggest_script("));
	$end = strpos($source, "\nJS\n", $start);
	$body = substr($source, $start + 8, $end - $start - 8);

	$script = 'var document = { readyState: "complete", documentElement: { lang: "" }, querySelectorAll: function () { return []; } };' . "\n"
		. 'function control(name, c) {' . "\n"
		. '    var el = { name: name, tagName: "INPUT", value: "", events: [], dispatchEvent: function (e) { this.events.push(e.type); } };' . "\n"
		. '    if (c !== null && typeof c === "object" && "maxLength" in c) { el.value = c.value; el.maxLength = c.maxLength; }' . "\n"
		. '    else if (c !== null && typeof c === "object") { el.tagName = "SELECT"; el.value = c.value;' . "\n"
		. '        el.options = Object.keys(c.options).map(function (v) { return { value: v, text: c.options[v] }; }); } else { el.value = c; }' . "\n"
		. '    return el;' . "\n"
		. '}' . "\n"
		. 'var given = ' . json_encode((object) $controls, JSON_UNESCAPED_UNICODE) . ', elements = {};' . "\n"
		. 'Object.keys(given).forEach(function (n) { elements[n] = control(n, given[n]); });' . "\n"
		. '(function () { var C = { url: "", label: "" };' . "\n" . $body . "\n"
		. 'fill({ elements: elements }, ' . json_encode((string) $prefix) . ', ' . json_encode($boxes, JSON_UNESCAPED_UNICODE) . ');' . "\n"
		. '})();' . "\n"
		. 'var result = { values: {}, events: {} };' . "\n"
		. 'Object.keys(elements).forEach(function (n) { result.values[n] = elements[n].value; result.events[n] = elements[n].events; });' . "\n"
		. 'console.log(JSON.stringify(result));';

	$file = @tempnam(sys_get_temp_dir(), 'pgaddr');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A box's maxlength holds only what the visitor types; a value the script
// sets past it was posted whole and cut to the column's 50 characters on
// save, out of the visitor's sight. The fill cuts it as the box does, so
// what is seen is what is kept.
function test_address_autocomplete_fill_keeps_the_box_maxlength()
{
	$street = 'Profesör Doktor Ahmet Taner Kışlalı Caddesi Uzun Sokak 12';
	$boxes = array('address_1' => $street, 'address_2' => '', 'city' => 'Çankaya', 'state' => '', 'state_code' => '', 'zip_code' => '06810', 'country' => 'TR');
	$controls = array(
		'address_1' => array('value' => '', 'maxLength' => 50),
		'city'      => array('value' => '', 'maxLength' => -1),
		'zip_code'  => '',
	);

	$result = addr_test_fill_run($controls, $boxes);

	if ($result === null) {
		return;
	}

	pg_assert_same(mb_substr($street, 0, 50, 'UTF-8'), $result['values']['address_1']);
	pg_assert_same('Çankaya', $result['values']['city'], 'no maxlength (-1): whole');
	pg_assert_same('06810', $result['values']['zip_code']);
}

// The panel's verified address form picks its state from a list of state
// ids. A provider's state code is no id: Mapbox answers İstanbul's code as
// "34", which is the id of New Mexico on the Turkish install, and the name
// has to win. A name written with a dotless ı matches its list entry when the
// provider wrote it with a plain i.
function test_address_autocomplete_fill_state_matched_by_name_before_code()
{
	$boxes = array('address_1' => 'Bağdat Caddesi 100', 'address_2' => '', 'city' => 'Kadıköy', 'state' => 'İstanbul', 'state_code' => '34', 'zip_code' => '34728', 'country' => 'TR');
	$controls = array(
		'address_1' => '', 'city' => '', 'zip_code' => '',
		'state_id'  => array('value' => '', 'options' => array('' => '', '34' => 'New Mexico', '70' => 'İstanbul')),
	);

	$result = addr_test_fill_run($controls, $boxes);

	if ($result === null) {
		return;
	}

	pg_assert_same('70', $result['values']['state_id'], 'the state named İstanbul, not the id 34');
	pg_assert_same('Kadıköy', $result['values']['city']);

	// A list of codes still matches by code (Google's US state).
	$us = addr_test_fill_run(array('state' => array('value' => '', 'options' => array('' => '', 'CA' => 'Kaliforniya'))), array('state' => 'California', 'state_code' => 'CA') + $boxes);
	pg_assert_same('CA', $us['values']['state']);

	$dotless = addr_test_fill_run(array('state' => array('value' => '', 'options' => array('' => '', 'Kırklareli' => 'Kırklareli'))), array('state' => 'Kirklareli', 'state_code' => '') + $boxes);
	pg_assert_same('Kırklareli', $dotless['values']['state']);
}

// A picked address whose state the list does not hold must not keep the
// state of the address picked before it: the customer would send Kadıköy to
// Ankara. The list is emptied, so a required state is asked for again; an
// answer with no state leaves the box as it was.
function test_address_autocomplete_fill_unmatched_state_is_not_kept()
{
	$boxes = array('address_1' => 'Bağdat Caddesi 100', 'address_2' => '', 'city' => 'Kadıköy', 'state' => 'Istanbul Province', 'state_code' => '', 'zip_code' => '34728', 'country' => 'TR');
	$list = array('value' => 'Ankara', 'options' => array('' => '', 'Ankara' => 'Ankara', 'İstanbul' => 'İstanbul'));

	$result = addr_test_fill_run(array('shipping_address_1' => '', 'shipping_state' => $list), $boxes, 'shipping_');

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['values']['shipping_state'], 'Ankara is not kept');
	pg_assert_contains('change', implode(',', $result['events']['shipping_state']));

	$none = addr_test_fill_run(array('shipping_state' => $list), array('state' => '') + $boxes, 'shipping_');
	pg_assert_same('Ankara', $none['values']['shipping_state'], 'no state in the answer: as it was');
}

// A Turkish answer with no district whose city is the province (Google's
// locality or Mapbox's place "İstanbul" without administrative_area_level_2)
// must not write the İl into the İlçe box: the box keeps what was typed.
function test_address_autocomplete_boxes_tr_province_is_no_district()
{
	$boxes = pg_addr_boxes(array('street' => 'Moda Caddesi 12', 'city' => 'İstanbul', 'state' => 'Istanbul', 'country' => 'TR'));
	pg_assert_same('', $boxes['city'], 'the province is not the district');
	pg_assert_same('Istanbul', $boxes['state']);

	$google = addr_test_fixture('google_details_tr');
	$google['addressComponents'] = array_values(array_filter($google['addressComponents'], function ($c) {
		return !in_array('administrative_area_level_2', $c['types'], true);
	}));
	$google['addressComponents'][] = array('longText' => 'İstanbul', 'shortText' => 'İstanbul', 'types' => array('locality', 'political'));
	pg_assert_same('', pg_addr_boxes(pg_addr_google_places_address($google))['city']);

	pg_assert_same('Ankara', pg_addr_boxes(array('city' => 'Ankara', 'country' => 'TR'))['city'], 'no state to tell: the city');
	pg_assert_same('Kadıköy', pg_addr_boxes(array('city' => 'İstanbul', 'district' => 'Kadıköy', 'state' => 'İstanbul', 'country' => 'TR'))['city']);
}

// A pick or a box cut under three characters cancels the request still
// waiting (its timer and its answer): the list must not open again over the
// filled boxes, and a later list would replace the suggestions the session
// keeps, so the pick's fill found no suggestion.
function test_address_autocomplete_form_hook_cancels_the_waiting_request()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
	$script = substr($source, strpos($source, "\nfunction pg_addr_suggest_script("), 9000);

	pg_assert_contains('function choose(k){var it=items[k];clearTimeout(timer);++seq;close();', $script);
	pg_assert_contains('[]).length<3){++seq;close();return;}', $script);
}

// The browser's autofill writes the street box with a trusted input event
// that has no inputType (Firefox: insertReplacementText); only what the
// visitor types or pastes asks the provider and opens the list.
function test_address_autocomplete_form_hook_skips_the_browser_fill()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
	pg_assert_same(1, preg_match('/^function typed\(ev\)\{.*\}$/m', $source, $match), 'the script tells the two apart');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$events = '[{isTrusted:true,inputType:"insertText"},{isTrusted:true,inputType:"insertFromPaste"},{isTrusted:true,inputType:"insertCompositionText"},'
		. '{isTrusted:true},{isTrusted:true,inputType:"insertReplacementText"},{isTrusted:false,inputType:"insertText"}]';
	$out = array();
	exec('node -e ' . escapeshellarg($match[0] . 'console.log(JSON.stringify(' . $events . '.map(typed)))') . ' 2>&1', $out, $code);
	pg_assert_same('[true,true,true,false,false,false]', implode("\n", $out));
}

// Where Address 1 holds 255 characters a long street keeps its
// neighbourhood in front of it.
function test_address_autocomplete_line_takes_the_columns_width()
{
	$address = array('street' => 'Bağdat Caddesi Şaşkınbakkal Apartmanı 100', 'neighbourhood' => 'Feneryolu Mahallesi', 'district' => 'Kadıköy', 'state' => 'İstanbul', 'country' => 'TR');

	$boxes = pg_test_with_address_lines(255, function () use ($address) { return pg_addr_boxes($address); });
	pg_assert_same('Feneryolu Mah. Bağdat Caddesi Şaşkınbakkal Apartmanı 100', $boxes['address_1']);
	pg_assert_same('', $boxes['address_2']);

	$address['street'] = str_repeat('a', 241);
	$boxes = pg_test_with_address_lines(255, function () use ($address) { return pg_addr_boxes($address); });
	pg_assert_same('Feneryolu Mah.', $boxes['address_2'], '256 characters');
}

// The box stands in a padded column: a list pinned to the column's two edges
// was wider than the box. The mouse and the arrow keys move one mark, so two
// rows are never lit at once.
function test_address_autocomplete_list_is_as_wide_as_its_box()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
	$script = substr($source, strpos($source, "\nfunction pg_addr_suggest_script("), 9000);

	pg_assert_contains('list.style.left=inp.offsetLeft+"px"', $script);
	pg_assert_contains('list.style.width=inp.offsetWidth+"px"', $script);
	pg_assert_same(0, preg_match('/left:0;right:0/', $script), 'not pinned to the column');
	pg_assert_contains('addEventListener("mousemove"', $script);
}
