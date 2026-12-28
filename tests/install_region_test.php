<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region a new site starts with (includes/fn/install_region.php and
 * includes/install/regions/): which file a language takes, the shape of
 * every file, its names in the site's language and the statements written,
 * zones and shipping methods included.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

// The country codes the baseline's countries rows carry.
function install_region_test_baseline_countries()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match_all("/^\\('\\d+','[^']*','([A-Z]{2})',/m", $sql, $matches);

	return $matches[1];
}

function test_install_region_unknown_name_has_no_file()
{
	pg_assert_same('', pg_install_region_file('../tr'));
	pg_assert_same('', pg_install_region_file('xx'));
	pg_assert_same(array(), pg_install_region_data('xx'));
}

function test_install_region_every_file_is_whole_and_covers_the_baseline_countries()
{
	$countries = install_region_test_baseline_countries();
	pg_assert_same(240, count($countries), 'baseline countries');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$region = basename($file, '.php');
		$data = pg_install_region_data($region);

		pg_assert_same(array(), pg_install_region_problems($data), $region);
		pg_assert_same($countries, array_keys($data['transit_days']), $region . ' transit days');
		pg_assert_same(0, $data['transit_days'][$data['country']], $region . ' selected country');
	}
}

function test_install_region_tr_is_turkiye_with_the_current_vat_rate()
{
	$data = pg_install_region_data('tr');

	pg_assert_same('TR', $data['country']);
	pg_assert_same('Europe/Istanbul', $data['config']['timezone']);
	pg_assert_same('day_month', $data['config']['date_format']);
	pg_assert_same(0, $data['config']['ecommerce_tax_exempt']);

	$provinces = array();

	foreach ($data['states'] as $state) {
		if ($state['country'] === 'TR') {
			$provinces[$state['code']] = $state['plate_code'];
		}
	}

	pg_assert_same(81, count($provinces));
	pg_assert_same('35', $provinces['İzmir']);
	pg_assert_same('34', $provinces['İstanbul']);

	pg_assert_same(1, count($data['tax_zones']));
	$zone = $data['tax_zones'][0];
	pg_assert_same('Türkiye Sales Tax', $zone['name']['string']);
	pg_assert_same('20.000', $zone['tax_rate']);
	pg_assert_same(array('TR'), $zone['countries']);
	pg_assert_same(81, count($zone['states']['TR']));

	$base = array_values(array_filter($data['currencies'], function ($currency) {
		return !empty($currency['base']);
	}));
	pg_assert_same('TRY', $base[0]['code']);
}

// A new site starts with its base currency only, at rate 1 (owner
// 2026-12-13): a region file carries no other currency and no rate of its own.
function test_install_region_every_file_has_only_its_base_currency()
{
	$expected = array('tr' => 'TRY', 'default' => 'USD');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$region = basename($file, '.php');
		$currencies = pg_install_region_data($region)['currencies'];

		pg_assert_same(1, count($currencies), $region . ' currencies');
		pg_assert_same(1, $currencies[0]['base'], $region . ' base');
		pg_assert_same('1.00000', $currencies[0]['exchange_rate'], $region . ' rate');

		if (isset($expected[$region])) {
			pg_assert_same($expected[$region], $currencies[0]['code'], $region . ' code');
		}
	}
}

function test_install_region_default_is_the_united_states()
{
	$data = pg_install_region_data('default');

	pg_assert_same('US', $data['country']);
	pg_assert_same('US/Central', $data['config']['timezone']);
	pg_assert_same('month_day', $data['config']['date_format']);
	pg_assert_same('twelve_hours', $data['config']['time_format']);
	pg_assert_same(1, $data['config']['ecommerce_tax_exempt']);
	pg_assert_same(62, count($data['states']));
	pg_assert_same(1, count($data['tax_zones']));
	pg_assert_same('8.250', $data['tax_zones'][0]['tax_rate']);
	pg_assert_same(array('US' => array('TX')), $data['tax_zones'][0]['states']);
}

// The date order and the clock are the language's, by the Unicode CLDR data;
// every other value of the region stays as its file has it.
function test_install_region_date_order_and_clock_follow_the_language()
{
	$expected = array(
		'en' => array('month_day', 'twelve_hours'),
		'tr' => array('day_month', 'twenty_four_hours'),
		'de' => array('day_month', 'twenty_four_hours'),
		'es' => array('day_month', 'twenty_four_hours'),
		'fr' => array('day_month', 'twenty_four_hours'),
	);

	pg_assert_same(array(), array_values(array_diff(array_keys(pg_software_language_catalog()), array_keys($expected))), 'every shipped language is listed here');

	foreach ($expected as $language => $formats) {
		$data = pg_install_region_for_country(pg_install_country_for_language($language));
		$statements = pg_install_region_statements($data, $language);
		$config = end($statements);

		pg_assert_contains("date_format = '" . $formats[0] . "'", $config, $language . ' date order');
		pg_assert_contains("time_format = '" . $formats[1] . "'", $config, $language . ' clock');
		pg_assert_contains("timezone = '" . $data['config']['timezone'] . "'", $config, $language . ' time zone');
		pg_assert_contains("organization_country = '" . pg_install_region_config($data['config'], $language)['organization_country'] . "'", $config, $language . ' country');
		foreach (array('address_1', 'city', 'state', 'zip_code') as $part) {
			pg_assert_same('', $data['config']['organization_' . $part], $language . ': no ' . $part . ' nobody typed');
		}
	}
}

// English and Turkish sites start with the values of their region file.
function test_install_region_english_and_turkish_config_is_the_region_files()
{
	foreach (array('en' => 'default', 'tr' => 'tr') as $language => $region) {
		$config = pg_install_region_data($region)['config'];
		pg_assert_same($config, pg_install_region_config($config, $language), $language);
	}
}

function test_install_region_language_outside_the_list_keeps_the_region_values()
{
	$config = pg_install_region_data('default')['config'];

	pg_assert_same($config, pg_install_region_config($config, 'xx'));
	pg_assert_same($config, pg_install_region_config($config, ''));
}

// The US territory MP is spelt as its name is (the starter dumps had
// "Northern Ariana Is"); only the United States' region lists it.
function test_install_region_us_territory_names_are_spelt_right()
{
	$names = array_column(pg_install_region_data('default')['states'], 'name', 'code');

	pg_assert_same('Northern Mariana Islands', $names['MP']);
}

function test_install_region_problems_names_a_broken_file()
{
	$data = pg_install_region_data('default');
	$data['tax_zones'][0]['states'] = array('US' => array('ZZ'));
	$data['currencies'][0]['base'] = 0;

	$problems = pg_install_region_problems($data);

	pg_assert_contains('unknown state US ZZ', implode('; ', $problems));
	pg_assert_contains('0 base currencies', implode('; ', $problems));
	pg_assert_same(array('no country', 'no transit_days', 'no states', 'no currencies', 'no tax_zones', 'no zones', 'no shipping_methods', 'no config'), pg_install_region_problems(array()));
}

function test_install_region_names_are_written_in_the_site_language()
{
	$turkish = implode("\n", pg_install_region_statements(pg_install_region_data('tr'), 'tr'));
	pg_assert_contains("'Türkiye Satış Vergisi', '20.000'", $turkish);
	pg_assert_contains("'Türk Lirası', 'TRY'", $turkish);
	pg_assert_contains("UPDATE countries SET default_selected = 1 WHERE code = 'TR'", $turkish);

	$english = implode("\n", pg_install_region_statements(pg_install_region_data('default'), 'en'));
	pg_assert_contains("'Texas Sales Tax', '8.250'", $english);
	pg_assert_contains("'US Dollar', 'USD'", $english);
	pg_assert_contains("timezone = 'US/Central'", $english);
}

function test_install_region_links_follow_their_zone()
{
	$statements = pg_install_region_statements(pg_install_region_data('default'), 'en');
	$zone = null;

	foreach ($statements as $index => $statement) {
		if (strpos($statement, 'INSERT INTO tax_zones ') === 0) {
			$zone = $index;
		}
	}

	pg_assert_contains('INSERT INTO tax_zones_countries_xref', $statements[$zone + 1]);
	pg_assert_contains("countries.code = 'US' AND states.code IN ('TX')", $statements[$zone + 2]);
	pg_assert_contains('UPDATE config SET ', end($statements));
}

// The columns the baseline's shipping_methods table has.
function install_region_test_shipping_method_columns()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match('/^CREATE TABLE `shipping_methods` \\((.*?)\n\\)/ms', $sql, $table);
	preg_match_all('/^  `([a-z0-9_]+)`/m', $table[1], $columns);

	return $columns[1];
}

function test_install_region_default_has_the_us_and_international_zones_and_methods()
{
	$data = pg_install_region_data('default');

	pg_assert_same(array('us_domestic', 'us_territories', 'international'), array_keys($data['zones']));
	pg_assert_same(49, count($data['zones']['us_domestic']['states']['US']));
	pg_assert_same(13, count($data['zones']['us_territories']['states']['US']));
	pg_assert_same(205, count($data['zones']['international']['countries']));
	pg_assert_true(!in_array('US', $data['zones']['international']['countries'], true), 'the US is not international');

	$codes = array();
	$dates = 0;

	foreach ($data['shipping_methods'] as $method) {
		$codes[] = $method['code'];
		$dates += count($method['excluded_transit_dates']);
	}

	pg_assert_same(array('UPS-5DAY', 'FEDEX-OVERNIGHT', 'UPS-2DAY', 'PARCEL', 'INTL', 'UPS-5DAY', 'UPS-2DAY'), $codes);
	pg_assert_same(14, $dates);
	pg_assert_same(array('international'), $data['shipping_methods'][4]['zones']);
}

// The next day costs more than every slower method inside the United States, and abroad more
// than that, for one product without weight points (the design templates' have none).
function test_install_region_default_overnight_and_international_cost_the_most()
{
	$cost = array();

	foreach (pg_install_region_data('default')['shipping_methods'] as $method) {
		$cost[$method['name']['string']] = ($method['columns']['base_rate'] ?? 0) + ($method['columns']['item_rate'] ?? 0);
	}

	pg_assert_same(array(3600, 4600), array($cost['FEDEX Overnight'], $cost['International']), 'the base rate and 1.00 an item');

	$slower = array_diff_key($cost, array('FEDEX Overnight' => 1, 'International' => 1));

	pg_assert_same(5, count($slower));
	pg_assert_true(max($slower) < $cost['FEDEX Overnight'], 'no slower method costs as much as the next day');
}

// A template's products have no weight points, so a method that charges by weight alone
// would ship them free. The base rates of the three follow their speed, around the two flat
// methods; the rate per weight point stays beside them.
function test_install_region_default_carriers_have_a_base_rate_in_the_order_of_their_speed()
{
	$rates = array();
	$weight = array();

	foreach (pg_install_region_data('default')['shipping_methods'] as $method) {
		$name = $method['name']['string'];
		$rates[$name] = $method['columns']['base_rate'] ?? 0;
		$weight[$name] = $method['columns']['primary_weight_rate'] ?? 0;

		pg_assert_true($rates[$name] + ($method['columns']['item_rate'] ?? 0) > 0, $name . ' charges for a product without weight points');
	}

	$slowest_first = array('Parcel Post', 'Regular Delivery', 'UPS 5-Day Ground', 'Express Delivery', 'UPS 2nd Day');
	$figures = array();

	foreach ($slowest_first as $name) {
		$figures[] = $rates[$name];
	}

	$sorted = $figures;
	sort($sorted);

	pg_assert_same($sorted, $figures, 'a faster method costs more');
	pg_assert_same(count($figures), count(array_unique($figures)), 'no two cost the same');
	pg_assert_same(array(1000, 2000), array($rates['Regular Delivery'], $rates['Express Delivery']), 'the flat methods keep theirs');
	pg_assert_same(array(156, 210, 397), array($weight['Parcel Post'], $weight['UPS 5-Day Ground'], $weight['UPS 2nd Day']), 'the rates per weight point stay');
}

function test_install_region_tr_has_turkiye_and_international()
{
	$data = pg_install_region_data('tr');

	pg_assert_same(array('international', 'turkiye'), array_keys($data['zones']));
	pg_assert_same(array('TR'), $data['zones']['turkiye']['countries']);
	pg_assert_true(in_array('US', $data['zones']['international']['countries'], true) && in_array('PR', $data['zones']['international']['countries'], true), 'the United States is abroad');
	pg_assert_false(in_array('TR', $data['zones']['international']['countries'], true));
	pg_assert_same(array(), $data['zones']['international']['states']);
	pg_assert_same(81, count($data['zones']['turkiye']['states']['TR']));

	$method = end($data['shipping_methods']);
	pg_assert_same('ABC Kargo', $method['name']['string']);
	pg_assert_same('TR-STANDART', $method['code']);
	pg_assert_same(array('turkiye'), $method['zones']);
	pg_assert_same(array('INTL', 'TR-STANDART'), array_column($data['shipping_methods'], 'code'));

	foreach ($data['shipping_methods'] as $method) {
		pg_assert_same(array(), $method['excluded_transit_dates'], $method['code'] . ' keeps no day that has passed');
	}
}

// Each site starts with its own country: only the United States' file names a
// state, a zone or a tax of theirs.
function test_install_region_only_the_us_file_names_us_states_and_zones()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$region = basename($file, '.php');
		$data = pg_install_region_data($region);
		$is_us = ($region === 'default');

		pg_assert_same($is_us, in_array('US', array_column($data['states'], 'country'), true), $region . ' states');
		pg_assert_same($is_us, isset($data['zones']['us_domestic']) || isset($data['zones']['us_territories']), $region . ' zones');

		foreach (array_merge(array_values($data['zones']), $data['tax_zones']) as $zone) {
			pg_assert_true($is_us || !isset($zone['states']['US']), $region . ' ' . $zone['name']['string']);
		}

		foreach ($data['tax_zones'] as $zone) {
			pg_assert_same($is_us, in_array('US', $zone['countries'], true), $region . ' ' . $zone['name']['string']);
		}
	}
}

function test_install_region_shipping_method_columns_are_in_the_baseline()
{
	$known = install_region_test_shipping_method_columns();
	pg_assert_true(in_array('carrier', $known, true), 'baseline shipping_methods columns read');

	foreach (array('default', 'tr') as $region) {
		foreach (pg_install_region_data($region)['shipping_methods'] as $method) {
			foreach (array_keys($method['columns']) as $column) {
				pg_assert_true(in_array($column, $known, true), $region . ' ' . $method['code'] . ' ' . $column);
			}
		}
	}
}

function test_install_region_problems_names_a_broken_zone_or_method()
{
	$data = pg_install_region_data('default');
	$data['zones']['Bad Key'] = array('name' => array('string' => 'Bad'), 'countries' => array('ZZ'), 'states' => array());
	$data['shipping_methods'][0]['zones'] = array('nowhere');
	$data['shipping_methods'][1]['columns']['id; DROP'] = 1;
	$data['shipping_methods'][2]['excluded_transit_dates'] = array('25.12.2019');

	$problems = implode('; ', pg_install_region_problems($data));

	pg_assert_contains('a zone key Bad Key', $problems);
	pg_assert_contains('names an unknown country ZZ', $problems);
	pg_assert_contains('names an unknown zone nowhere', $problems);
	pg_assert_contains('a column id; DROP that cannot be written', $problems);
	pg_assert_contains('a date 25.12.2019 that is not YYYY-MM-DD', $problems);
}

function test_install_region_zones_and_methods_are_written_in_the_site_language()
{
	$turkish = implode("\n", pg_install_region_statements(pg_install_region_data('tr'), 'tr'));
	pg_assert_contains("INSERT INTO zones (name, base_rate, primary_weight_rate, secondary_weight_rate, item_rate, user, timestamp) VALUES ('Uluslararası'", $turkish);
	pg_assert_contains("VALUES ('ABC Kargo', 'ABC Kargo ile güvenli teslimat.', 'TR-STANDART'", $turkish);

	$english = implode("\n", pg_install_region_statements(pg_install_region_data('default'), 'en'));
	pg_assert_contains("VALUES ('US Domestic', 0, 0, 0, 0, 0, UNIX_TIMESTAMP())", $english);
	pg_assert_contains("VALUES ('FEDEX Overnight', 'Your shipment will be delivered the next business day.', 'FEDEX-OVERNIGHT'", $english);
}

function test_install_region_method_links_and_dates_follow_their_method()
{
	$statements = pg_install_region_statements(pg_install_region_data('default'), 'tr');
	$method = null;

	foreach ($statements as $index => $statement) {
		if (strpos($statement, 'INSERT INTO shipping_methods ') === 0 && $method === null) {
			$method = $index;
		}
	}

	pg_assert_same('SET @pg_shipping_method = LAST_INSERT_ID()', $statements[$method + 1]);
	pg_assert_same('INSERT INTO shipping_methods_zones_xref (shipping_method_id, zone_id) VALUES (@pg_shipping_method, @pg_zone_us_domestic)', $statements[$method + 2]);
	pg_assert_same("INSERT INTO excluded_transit_dates (shipping_method_id, date) VALUES (@pg_shipping_method, '2019-12-25'), (@pg_shipping_method, '2020-12-25')", $statements[$method + 3]);

	$statements = pg_install_region_statements(pg_install_region_data('tr'), 'tr');
	$method = array_search('SET @pg_shipping_method = LAST_INSERT_ID()', $statements, true);
	$zone = array_search('SET @pg_zone_turkiye = LAST_INSERT_ID()', $statements, true);
	pg_assert_true($zone !== false && $zone < $method, 'the zones come before the methods');
	pg_assert_contains("SELECT @pg_zone_turkiye, states.id FROM states INNER JOIN countries ON countries.id = states.country_id WHERE countries.code = 'TR'", $statements[$zone + 2]);
}

function test_install_region_words_region_detail_names_language_and_country()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');

	pg_assert_same('Türkçe · ' . lang(array('string' => 'Turkey', 'language' => 'tr')), pg_install_words_region_detail('tr'), 'the language\'s own name and its region\'s country');
	pg_assert_contains('English · ', pg_install_words_region_detail('en'));
	pg_assert_same('Deutsch · Deutschland', pg_install_words_region_detail('de'), 'the language\'s home country');
	pg_assert_same('Deutsch · Schweiz', pg_install_words_region_detail('de', 'CH'), 'the country asked for');
	pg_assert_same('Deutsch · Deutschland', pg_install_words_region_detail('de', 'AN'), 'the country the region was written for');
}

// A country adds its Extra Delivery Days to a method that adjusts its transit
// for it: a new shop must not promise a buyer abroad a parcel in months.
function test_install_region_adds_no_days_for_a_country()
{
	foreach (array('default', 'tr') as $region) {
		$data = require(PG_FUNCTIONS_DIR . '/includes/install/regions/' . $region . '.php');
		pg_assert_same(array(), array_filter($data['transit_days']), $region . ' extra delivery days');

		$adjusting = array();
		$names = array();
		foreach ($data['shipping_methods'] as $method) {
			$names[] = $method['name']['string'] ?? $method['name'];
			if (!empty($method['columns']['adjust_transit'])) {
				$adjusting[] = end($names);
			}
		}
		pg_assert_true(in_array('International', $names, true), $region . ' has the International method');
		pg_assert_same(array(), $adjusting, $region . ' methods adjusting transit for the country');
	}
}
