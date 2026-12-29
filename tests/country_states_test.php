<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the states of every country whose addresses require one: the
 * shipped data and the tool that builds it (tools/build_country_states.php),
 * the states a new site lists, the zones their addresses fall in, and how a
 * state named in two scripts is found, sorted and printed
 * (pinegrap/includes/fn/country_states.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/build_country_states.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/geo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_shipping_address.php');

// Country => number of states in the source.
function country_states_test_counts()
{
	return array('AU' => 8, 'BR' => 27, 'CA' => 13, 'CN' => 31, 'ES' => 52, 'HK' => 3, 'ID' => 38, 'IN' => 35, 'IT' => 113,
		'JM' => 14, 'JP' => 47, 'KN' => 2, 'KR' => 17, 'KY' => 3, 'MX' => 32, 'NR' => 14, 'SO' => 18, 'SV' => 14, 'TW' => 22, 'US' => 62, 'VE' => 25);
}

// The country's own states of a region: code => name.
function country_states_test_own($country)
{
	$states = array();

	foreach (pg_install_region_for_country($country)['states'] as $state) {
		if ($state['country'] === $country) {
			$states[$state['code']] = $state['name'];
		}
	}

	return $states;
}

function test_country_states_data_file()
{
	$lists = include PG_FUNCTIONS_DIR . '/includes/geo/country_states.php';

	pg_assert_same(country_states_test_counts(), array_map('count', $lists));

	foreach ($lists as $country => $states) {
		foreach ($states as $code => $name) {
			pg_assert_true((trim($name) !== '') && (mb_strlen($name, 'UTF-8') <= 50) && (mb_strlen($code, 'UTF-8') <= 50), $country . ' ' . $code);
		}
	}

	pg_assert_same('São Paulo', $lists['BR']['SP']);
	pg_assert_same('東京都 (Tokyo)', $lists['JP']['東京都']);
	pg_assert_same('서울 (Seoul)', $lists['KR']['서울특별시']);
	pg_assert_false(isset($lists['CN']['台湾']) || isset($lists['CN']['香港']) || isset($lists['CN']['澳门']), 'countries of their own');
	pg_assert_same('Ciudad de México', $lists['MX']['D.F.']);
	pg_assert_same('桃園市 (Taoyuan City)', $lists['TW']['桃園縣']);
	pg_assert_true(isset($lists['ID']['Papua Pegunungan']) && isset($lists['ID']['Kalimantan Utara']), 'every province of today');
	pg_assert_same('St. Kitts', $lists['KN']['ST. KITTS']);
	pg_assert_same("L'Aquila", $lists['IT']['AQ']);

	$head = file_get_contents(PG_FUNCTIONS_DIR . '/includes/geo/country_states.php');
	pg_assert_contains(substr(PG_COUNTRY_STATES_COMMIT, 0, 12), $head);
	pg_assert_contains('CC-BY 4.0', $head);
	pg_assert_same(pg_country_states_file($lists), $head, 'the file is the tool\'s own writing');
}

function test_country_states_countries_added_by_the_second_file()
{
	$more = include PG_FUNCTIONS_DIR . '/includes/geo/country_states_more.php';
	$lists = include PG_FUNCTIONS_DIR . '/includes/geo/country_states.php';

	pg_assert_same(array('AE' => 7, 'RO' => 42), array_map('count', $more));
	pg_assert_same(array(), array_intersect_key($more, $lists), 'a country stands in one file');
	pg_assert_same('București', $more['RO']['B']);
	pg_assert_same(array('دبي', 'Dubai'), pg_state_name_parts($more['AE']['Dubai']));

	foreach ($more as $country => $states) {
		pg_assert_same($states, country_states_test_own($country), $country);

		foreach (array_keys($states) as $i => $code) {
			$ids = array_flip(array_keys($states));

			foreach (array('zones', 'tax_zones') as $part) {
				pg_assert_same(1, count(country_states_test_zones(pg_install_region_for_country($country)[$part], $country, $code, array_map(function ($id) {
					return $id + 1;
				}, $ids))), $country . ' ' . $code . ' ' . $part);
			}
		}
	}
}

function test_country_states_tool_reads_the_source()
{
	$source = pg_country_states_source(implode("\n", array(
		'data={"id":"data","countries":"JP~MX"}',
		'data/ZZ={"id":"data/ZZ","require":"AC"}',
		'data/XB={"key":"XB","require":"ACS","sub_keys":"ONE~ST. TWO"}',
		'data/XA={"key":"XA","require":"ACSZ","sub_keys":"京都府~大阪府","sub_lnames":"KYOTO~OSAKA"}',
		'data/XA/京都府={"key":"京都府","require":"S"}',
		'data/XC={"key":"XC","require":"AC","sub_keys":"A~B"}',
		'data/XD={"key":"XD","require":"ACS"}',
		'data/XE={"key":"XE","fmt":"%N"}',
	)));

	pg_assert_same(array('XA', 'XB', 'XC', 'XD', 'XE'), array_keys($source));
	pg_assert_same(array('京都府' => '京都府 (Kyoto)', '大阪府' => '大阪府 (Osaka)'), pg_country_states_list($source['XA']));
	pg_assert_same(array('ONE' => 'One', 'ST. TWO' => 'St. Two'), pg_country_states_list($source['XB']));

	foreach (array('XC', 'XD', 'XE') as $code) {
		pg_assert_same(array(), pg_country_states_list($source[$code]), $code . ' requires none, or has no list');
	}
}

function test_country_states_a_new_site_lists_its_own()
{
	$files = array('AU', 'CA', 'ES', 'IN', 'US');

	foreach (country_states_test_counts() as $country => $count) {
		$data = pg_install_region_for_country($country);
		pg_assert_same(array(), pg_install_region_problems($data), $country);
		pg_assert_same(array($country), array_values(array_unique(array_column($data['states'], 'country'))), $country . ' lists no other country\'s');

		if (!in_array($country, $files, true)) {
			pg_assert_same($count, count(country_states_test_own($country)), $country);
			pg_assert_contains("WHERE code = '" . $country . "' ORDER BY id LIMIT 1", implode("\n", pg_install_region_statements($data, 'en')));
		}
	}

	// A region file that lists its country's states is newer than the source.
	foreach (array('AU', 'CA', 'US') as $country) {
		$codes = array_column(pg_country_states($country), 'code');
		$own = array_keys(country_states_test_own($country));
		sort($codes);
		sort($own);
		pg_assert_same($codes, $own, $country);
	}

	pg_assert_true(isset(country_states_test_own('IN')['Telangana']) && isset(country_states_test_own('ES')['Bizkaia']), 'the file\'s own');
	pg_assert_same(81, count(country_states_test_own('TR')), 'Türkiye\'s provinces stay');
}

function test_country_states_a_country_that_requires_none_lists_none()
{
	foreach (array('AD', 'DE', 'FR', 'CH', 'PL', 'SA', 'GB', 'HN', 'IQ', 'CO', 'RU', 'VN') as $country) {
		pg_assert_same(array(), pg_country_states($country), $country);
		pg_assert_same(array(), country_states_test_own($country), $country);
	}
}

// The zones an address of the state falls in, as pg_zone_address_zone_ids()
// reads them from the tables.
function country_states_test_zones($zones, $country, $code, $ids)
{
	$country_zones = array();

	foreach (array_values($zones) as $i => $zone) {
		if (in_array($country, $zone['countries'], true)) {
			$country_zones[$i + 1] = array_map(function ($state) use ($ids) {
				return $ids[$state];
			}, $zone['states'][$country] ?? array());
		}
	}

	return pg_zone_address_zones($country_zones, $ids[$code]);
}

function test_country_states_every_state_is_in_its_countrys_zones()
{
	// Outside Spain's VAT area; the shipping zone holds them.
	$no_tax = array('Las Palmas', 'Santa Cruz de Tenerife', 'Ceuta', 'Melilla');
	$international = array('zone' => pg_install_region_data('default')['zones']['international']);

	foreach (array_keys(country_states_test_counts()) as $country) {
		$data = pg_install_region_for_country($country);
		$codes = array_map('strval', array_keys(country_states_test_own($country)));
		$ids = array_combine($codes, range(1, count($codes)));
		$made = array('zone' => array('countries' => array($country), 'states' => array()));

		foreach ($codes as $code) {
			// The first zone an owner makes on the country alone.
			pg_assert_same(array(1), country_states_test_zones($made, $country, $code, $ids), $country . ' ' . $code);

			if ($country !== 'US') {
				pg_assert_same(array(1), country_states_test_zones($international, $country, $code, $ids), 'a shop abroad: ' . $country . ' ' . $code);
				pg_assert_same($data['zones'] ? 1 : 0, count(country_states_test_zones($data['zones'], $country, $code, $ids)), $country . ' ' . $code . ' shipping');
				pg_assert_same(($data['tax_zones'] && !in_array($code, $no_tax, true)) ? 1 : 0,
					count(country_states_test_zones($data['tax_zones'], $country, $code, $ids)), $country . ' ' . $code . ' tax');
			}
		}
	}
}

function test_country_states_a_state_is_found_by_either_name()
{
	$list = array(array('大阪府', '大阪府 (Osaka)'), array('東京都', '東京都 (Tokyo)'));

	foreach (array('東京都', 'Tokyo', ' tokyo ', '東京都 (Tokyo)') as $text) {
		pg_assert_same('東京都', pg_sa_state_pick($text, $list), $text);
	}

	pg_assert_same('서울특별시', pg_sa_state_pick('서울', array(array('서울특별시', '서울 (Seoul)'))));
	pg_assert_same('SP', pg_sa_state_pick('são paulo', array(array('SP', 'São Paulo'))));
	pg_assert_same('', pg_sa_state_pick('US', array(array('VI', 'Virgin Islands (US)'))), 'brackets after a Latin name name nothing');
	pg_assert_same('', pg_sa_state_pick('Kyoto', $list));
}

function test_country_states_order_follows_the_pages_language()
{
	$rows = array();

	foreach (array('北海道 (Hokkaido)', '青森県 (Aomori)', '東京都 (Tokyo)', 'Texas', 'Alabama') as $i => $name) {
		$rows[] = array('id' => $i + 1, 'name' => $name);
	}

	shuffle($rows);
	pg_assert_same(array('Alabama', '青森県 (Aomori)', '北海道 (Hokkaido)', 'Texas', '東京都 (Tokyo)'), array_column(pg_state_rows_sorted($rows, 'en'), 'name'));
	pg_assert_same(array('北海道 (Hokkaido)', '青森県 (Aomori)', '東京都 (Tokyo)', 'Alabama', 'Texas'), array_column(pg_state_rows_sorted($rows, 'ja-JP'), 'name'));
}

function test_country_states_a_latin_address_prints_the_latin_name()
{
	$address = array('name' => 'Ada Lee', 'address_1' => '1-2 Marunouchi', 'city' => 'Chiyoda', 'state' => '東京都', 'zip_code' => '100-0005', 'country' => 'JP');
	$lines = implode("\n", pg_address_lines($address));

	pg_assert_contains('Tokyo', $lines);
	pg_assert_false(pg_address_has_script($lines, 'Han'), $lines);
	pg_assert_true(strpos($lines, 'Ada Lee') === 0, 'the person stands first');

	$own = implode("\n", pg_address_lines(array('address_1' => '丸の内1-2', 'city' => '千代田区') + $address));
	pg_assert_contains('東京都', $own);
	pg_assert_false(strpos($own, 'Tokyo'), $own);

	pg_assert_same('NSW', pg_state_in_script('CN', 'NSW', '1 Mill Street', 'Han'), 'an unknown state stays');
	pg_assert_same('東京都', pg_state_in_script('JP', '東京都', '', 'Han'), 'a state alone stays');
}

// A state whose country was deleted has no country to be listed under: the
// address forms key their state lists by the country's code, so its row
// would be put under none.
function test_country_states_of_a_deleted_country_are_not_listed()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/country_states.php');

	pg_assert_same(1, preg_match('/function pg_state_rows\(\)\s*\{(.*?)\n\}/s', $source, $body));
	pg_assert_same(1, preg_match('/FROM states INNER JOIN countries ON countries\.id = states\.country_id/', $body[1]));
}
