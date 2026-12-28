<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The regions of a new site in Australia, Switzerland, Canada and India
 * (includes/install/regions/au.php, ch.php, ca.php, in.php): their currency,
 * states and tax, and the date order of an English site by its country.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_country.php');

// Country => currency, its sign, time zone, number of states, tax rate or
// null, one of its states' codes and that state's name (null for a country
// whose addresses name no state).
function install_region_own_states_test_countries()
{
	return array(
		'AU' => array('AUD', '$', 'Australia/Sydney', 8, '10.000', 'NSW', 'New South Wales'),
		'CH' => array('CHF', "CHF\u{00A0}", 'Europe/Zurich', 0, '8.100', null, null),
		'CA' => array('CAD', '$', 'America/Toronto', 13, null, 'QC', 'Quebec'),
		'IN' => array('INR', '₹', 'Asia/Kolkata', 36, null, 'Karnataka', 'Karnataka'),
	);
}

function install_region_own_states_test_states($data)
{
	$states = array();

	foreach ($data['states'] as $state) {
		if ($state['country'] === $data['country']) {
			$states[$state['code']] = $state['name'];
		}
	}

	return $states;
}

// The date order a site in this language and country is written with.
function install_region_own_states_test_order($language, $country)
{
	$statements = pg_install_region_statements(pg_install_region_for_country(pg_install_region_country($language, $country)), $language);
	preg_match("/date_format = '([a-z_]+)', time_format = '([a-z_]+)'/", end($statements), $found);

	return array($found[1], $found[2]);
}

function test_install_region_own_states_each_country_has_its_file()
{
	$table = pg_install_countries_data()['countries'];

	foreach (install_region_own_states_test_countries() as $country => $row) {
		$data = pg_install_region_for_country($country);
		$states = install_region_own_states_test_states($data);

		pg_assert_same(strtolower($country), pg_install_region_name($country));
		pg_assert_same(array(), pg_install_region_problems($data), $country);
		pg_assert_same($country, $data['country']);
		pg_assert_same($row[0], $data['currencies'][0]['code'], $country);
		pg_assert_same($row[1], html_entity_decode($data['currencies'][0]['symbol'], ENT_QUOTES, 'UTF-8'), $country);
		pg_assert_same($row[2], $data['config']['timezone'], $country);
		pg_assert_same(array($row[0], $row[2]), $table[$country], $country . ': the installer suggests the same');
		pg_assert_same($row[3], count($states), $country . ' states');

		if ($row[5] !== null) {
			pg_assert_same($row[6], $states[$row[5]], $country);
		}

		pg_assert_same($row[3], count($data['states']), $country . ' lists no other country\'s');

		foreach ($states as $code => $name) {
			pg_assert_true((mb_strlen($name, 'UTF-8') <= 50) && (mb_strlen((string) $code, 'UTF-8') <= 50), $name);
		}
	}
}

function test_install_region_own_states_australia_and_switzerland_have_tax_and_shipping()
{
	$names = array('AU' => 'Australia GST', 'CH' => 'Switzerland VAT');
	$methods = pg_install_region_data('de')['shipping_methods'];

	foreach ($names as $country => $name) {
		$data = pg_install_region_for_country($country);
		$row = install_region_own_states_test_countries()[$country];

		pg_assert_same(1, count($data['tax_zones']), $country);
		pg_assert_same($name, $data['tax_zones'][0]['name']['string']);
		pg_assert_same($row[4], $data['tax_zones'][0]['tax_rate']);
		pg_assert_same(array($country), $data['tax_zones'][0]['countries']);
		pg_assert_same(array(), $data['tax_zones'][0]['states'], $country . ' is covered whole');
		pg_assert_same(1, count($data['zones']), $country);
		pg_assert_same(array($country), reset($data['zones'])['countries']);
		pg_assert_same(1, count($data['shipping_methods']), $country);
		pg_assert_same($country . '-STANDARD', $data['shipping_methods'][0]['code']);

		$columns = $data['shipping_methods'][0]['columns'];
		pg_assert_true($columns['base_rate'] > 0, $country . ' price');
		$columns['base_rate'] = $methods[0]['columns']['base_rate'];
		pg_assert_same($methods[0]['columns'], $columns, $country . ' ships on the same days');

		foreach (array('tr', 'de', 'es', 'fr') as $language) {
			pg_assert_true(lang($data['tax_zones'][0]['name'] + array('language' => $language)) !== $name, $language . ': ' . $name);
		}
	}
}

// India's rate hangs on the goods and on the seller's own state: nobody's rate
// is guessed, and the installer says that taxes and shipping are left to do.
function test_install_region_own_states_india_has_no_tax()
{
	$data = pg_install_region_for_country('IN');

	pg_assert_same(array(), $data['tax_zones']);
	pg_assert_same(array(), $data['zones']);
	pg_assert_same(array(), $data['shipping_methods']);
	pg_assert_same(null, pg_install_country_tax($data));
	pg_assert_contains(lang('Taxes and shipping are set up after installation.'), pg_install_country_line(pg_install_country_starts(), array(), 'IN'));
}

// Each province and territory has one zone with its GST or HST by name.
function test_install_region_own_states_canada_has_a_zone_for_each_province()
{
	$data = pg_install_region_for_country('CA');
	$zones = array();

	foreach ($data['tax_zones'] as $zone) {
		pg_assert_same(array('CA'), $zone['countries']);
		pg_assert_same(1, count($zone['states']['CA']), $zone['name']['string']);
		pg_assert_same(1, count($zone['taxes']), $zone['name']['string']);

		$code = $zone['states']['CA'][0];
		pg_assert_same(false, isset($zones[$code]), $code . ' stands in one zone');
		pg_assert_same(install_region_own_states_test_states($data)[$code], $zone['name']['string']);
		pg_assert_same($zone['tax_rate'], $zone['taxes'][0]['rate'], $code);

		$zones[$code] = $zone['taxes'][0]['name']['string'] . ' ' . $zone['tax_rate'];
	}

	ksort($zones);

	pg_assert_same(array(
		'AB' => 'GST 5.000', 'BC' => 'GST 5.000', 'MB' => 'GST 5.000', 'NB' => 'HST 15.000', 'NL' => 'HST 15.000',
		'NS' => 'HST 14.000', 'NT' => 'GST 5.000', 'NU' => 'GST 5.000', 'ON' => 'HST 13.000', 'PE' => 'HST 15.000',
		'QC' => 'GST 5.000', 'SK' => 'GST 5.000', 'YT' => 'GST 5.000',
	), $zones);
}

// An address in each province falls in its own zone alone; Quebec is charged
// the GST.
function test_install_region_own_states_canada_each_address_meets_its_zone()
{
	$data = pg_install_region_for_country('CA');
	$ids = array_flip(array_column($data['states'], 'code'));
	$zones = array();

	foreach ($data['tax_zones'] as $index => $zone) {
		$zones[$index + 1] = array($ids[$zone['states']['CA'][0]] + 1);
	}

	foreach ($ids as $code => $id) {
		$met = pg_zone_address_zones($zones, $id + 1);

		pg_assert_same(1, count($met), $code);
		pg_assert_same(array('CA' => array($code)), $data['tax_zones'][$met[0] - 1]['states'], $code);

		if ($code === 'QC') {
			pg_assert_same('5.000', $data['tax_zones'][$met[0] - 1]['tax_rate']);
		}
	}
}

// The provinces' own taxes are data with their page and day: no zone holds one.
function test_install_region_own_states_canada_names_the_provincial_taxes()
{
	$data = pg_install_region_for_country('CA');
	$provincial = $data['provincial_taxes'];
	$taxes = array();

	foreach ($provincial['taxes'] as $tax) {
		$taxes[$tax['state']] = $tax['name'] . ' ' . $tax['rate'];
	}

	pg_assert_same(array('BC' => 'PST 7.000', 'MB' => 'RST 7.000', 'QC' => 'QST 9.975', 'SK' => 'PST 6.000'), $taxes);
	pg_assert_contains('https://www.canada.ca/en/revenue-agency/', $provincial['page']);
	pg_assert_same('2026-12-25', $provincial['read']);

	$written = implode("\n", pg_install_region_statements($data, 'en'));
	pg_assert_same(13, substr_count($written, 'INSERT INTO tax_zones ('));
	pg_assert_same(13, substr_count($written, 'INSERT INTO tax_zone_taxes'));
	pg_assert_same(false, strpos($written, 'QST'), 'written into no zone');

	unset($data['provincial_taxes']['page']);
	$data['provincial_taxes']['taxes'][0]['state'] = 'XX';
	pg_assert_same(2, count(pg_install_region_problems($data)), 'a missing page and an unknown province are told');

	foreach (array('US', 'AU', 'IN', 'TR', 'DE') as $country) {
		pg_assert_same(false, isset(pg_install_region_for_country($country)['provincial_taxes']), $country);
	}
}

// The installer names no single rate for Canada, and says shipping is left.
function test_install_region_own_states_canada_is_said_by_province()
{
	$data = pg_install_region_for_country('CA');

	pg_assert_same('states', pg_install_country_tax($data)['where']);
	pg_assert_same(array(), $data['zones']);
	pg_assert_same(array(), $data['shipping_methods']);

	$line = pg_install_country_line(pg_install_country_starts(), array(), 'CA');
	pg_assert_contains(lang('the GST or HST of each province'), $line);
	pg_assert_contains(lang('Shipping is set up after installation.'), $line);
	pg_assert_same(false, strpos($line, pg_install_country_rate('5.000')));
	pg_assert_same('most', pg_install_country_tax(pg_install_region_for_country('ES'))['where'], 'Spain as before');
}

function test_install_region_own_states_english_takes_its_countrys_date_order()
{
	foreach (array('US', 'AS', 'GU', 'MP', 'PR', 'UM', 'VI', 'CA', 'PH') as $country) {
		pg_assert_same(array('month_day', 'twelve_hours'), install_region_own_states_test_order('en', $country), $country);
	}

	foreach (array('AU', 'GB', 'IN', 'CH', 'IE', 'NZ', 'ZA', 'DE', 'TR', 'JP') as $country) {
		pg_assert_same(array('day_month', 'twelve_hours'), install_region_own_states_test_order('en', $country), $country);
	}

	foreach (pg_install_countries_data()['month_first'] as $country) {
		pg_assert_true(isset(pg_install_countries_data()['countries'][$country]), $country . ' is in the countries table');
	}
}

function test_install_region_own_states_other_languages_keep_their_order()
{
	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		foreach (array('US', 'CA', 'CH') as $country) {
			pg_assert_same(array('day_month', 'twenty_four_hours'), install_region_own_states_test_order($language, $country), $language . ' ' . $country);
		}
	}
}

// Nobody named a country: the language's home country, month first in English.
function test_install_region_own_states_without_a_country_english_stays_month_first()
{
	pg_assert_same(array('month_day', 'twelve_hours'), install_region_own_states_test_order('en', ''));

	$config = array('date_format' => 'day_month', 'time_format' => 'twenty_four_hours');
	pg_assert_same(array('date_format' => 'month_day', 'time_format' => 'twelve_hours'), pg_install_region_config($config, 'en'));
}
