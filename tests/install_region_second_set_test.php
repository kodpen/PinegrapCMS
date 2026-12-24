<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The regions of a new site in the United Arab Emirates, Poland, Czechia,
 * Romania, Greece, Saudi Arabia and Mexico (includes/install/regions/), and
 * that the regions of the other countries stay as they were.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_eu_rates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_country.php');

// Country => currency, time zone, tax rate, the tax's own word ('' for VAT),
// the sample price in hundredths.
function install_region_second_set_test_countries()
{
	return array(
		'AE' => array('AED', 'Asia/Dubai', '5.000', '', 1500),
		'PL' => array('PLN', 'Europe/Warsaw', '23.000', '', 2000),
		'CZ' => array('CZK', 'Europe/Prague', '21.000', 'DPH', 10500),
		'RO' => array('RON', 'Europe/Bucharest', '21.000', 'TVA', 3000),
		'GR' => array('EUR', 'Europe/Athens', '24.000', 'ΦΠΑ', 700),
		'SA' => array('SAR', 'Asia/Riyadh', '15.000', '', 2500),
		'MX' => array('MXN', 'America/Mexico_City', '16.000', 'IVA', 10000),
	);
}

function test_install_region_second_set_each_country_has_its_file()
{
	$countries = pg_install_countries_data();
	$default = pg_install_region_data('default')['states'];

	foreach (install_region_second_set_test_countries() as $country => $row) {
		$data = pg_install_region_for_country($country);
		$currency = $countries['currencies'][$row[0]];

		pg_assert_same(strtolower($country), pg_install_region_name($country));
		pg_assert_same(array(), pg_install_region_problems($data), $country);
		pg_assert_same($country, $data['country']);
		pg_assert_same(array($row[0], $row[1]), $countries['countries'][$country], $country . ': the installer suggests the same');
		pg_assert_same(array(array('code' => $row[0], 'name' => $currency['name'], 'symbol' => $currency['symbol'], 'exchange_rate' => '1.00000', 'base' => 1)), $data['currencies'], $country);
		pg_assert_same($row[1], $data['config']['timezone'], $country);
		pg_assert_same($row[3], isset($data['config']['erp_tax_name']) ? $data['config']['erp_tax_name'] : '', $country);
		pg_assert_same(array_merge($default, pg_country_states($country)), $data['states'], $country);
		pg_assert_same(($country === 'MX') ? 32 : 0, count(pg_country_states($country)), $country . ' states');

		pg_assert_same(1, count($data['tax_zones']), $country);
		pg_assert_same($row[2], $data['tax_zones'][0]['tax_rate'], $country);
		pg_assert_same(array($country), $data['tax_zones'][0]['countries']);
		pg_assert_same(array(), $data['tax_zones'][0]['states'], $country . ' is covered whole');

		pg_assert_same(1, count($data['zones']), $country);
		pg_assert_same(array($country), reset($data['zones'])['countries']);
		pg_assert_same(1, count($data['shipping_methods']), $country);
		pg_assert_same($country . '-STANDARD', $data['shipping_methods'][0]['code']);
		pg_assert_same($row[4], $data['shipping_methods'][0]['columns']['base_rate'], $country);
	}
}

// The list's newest row, as in install_region_euro_test.php.
function test_install_region_second_set_the_eu_rates_are_the_eu_lists()
{
	foreach (array('PL', 'CZ', 'RO', 'GR') as $country) {
		$zone = pg_install_region_for_country($country)['tax_zones'][0];

		pg_assert_same((float) pg_eu_vat_rate($country, 'standard', '9999-12-31'), (float) $zone['tax_rate'], $country);
	}
}

function test_install_region_second_set_ships_on_the_countrys_working_days()
{
	$german = pg_install_region_data('de')['shipping_methods'][0]['columns'];
	$days = array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat');

	foreach (install_region_second_set_test_countries() as $country => $row) {
		$columns = pg_install_region_for_country($country)['shipping_methods'][0]['columns'];
		$open = array();

		foreach ($days as $day) {
			pg_assert_same(!empty($columns['handle_' . $day]), !empty($columns['ship_' . $day]), $country . ' ' . $day);

			if (!empty($columns['ship_' . $day])) {
				$open[] = $day;
			}
		}

		if ($country === 'SA') {
			pg_assert_same(array('sun', 'mon', 'tue', 'wed', 'thu'), $open, 'the weekend is Friday and Saturday');
			pg_assert_same(1, $columns['transit_on_sunday']);
			pg_assert_false(isset($columns['transit_on_saturday']));
			continue;
		}

		pg_assert_same(array('mon', 'tue', 'wed', 'thu', 'fri'), $open, $country);
		$columns['base_rate'] = $german['base_rate'];
		pg_assert_same($german, $columns, $country);
	}
}

function test_install_region_second_set_the_installers_line_names_the_tax()
{
	$starts = pg_install_country_starts();

	foreach (install_region_second_set_test_countries() as $country => $row) {
		$word = ($row[3] !== '') ? $row[3] : lang('VAT');

		pg_assert_contains(pg_install_country_rate($row[2]) . ' ' . $word, pg_install_country_line($starts, array(), $country), $country);
	}

	// Germany's word stays the installer's own language's, Australia's GST.
	pg_assert_contains(lang(array('string' => '{var:1} VAT', 'vars' => array(pg_install_country_rate('19.000')))), pg_install_country_line($starts, array(), 'DE'));
	pg_assert_contains(pg_install_country_rate('10.000') . ' GST', pg_install_country_line($starts, array(), 'AU'));
}

function test_install_region_second_set_names_are_written_in_the_site_language()
{
	foreach (array_keys(install_region_second_set_test_countries()) as $country) {
		$name = pg_install_region_for_country($country)['tax_zones'][0]['name'];

		foreach (array('tr', 'de', 'es', 'fr') as $language) {
			pg_assert_true(lang($name + array('language' => $language)) !== $name['string'], $language . ': ' . $name['string']);
		}
	}

	$statements = implode("\n", pg_install_region_statements(pg_install_region_for_country('GR'), 'de'));
	pg_assert_contains("'MwSt. Griechenland', '24.000'", $statements);
	pg_assert_contains("erp_tax_name = 'ΦΠΑ'", $statements);

	$statements = implode("\n", pg_install_region_statements(pg_install_region_for_country('MX'), 'es'));
	pg_assert_contains("'IVA México', '16.000'", $statements);
	pg_assert_contains("erp_tax_name = 'IVA'", $statements);
}

// The English statements of the five older files, as they were written before
// this set. A file changed on purpose brings its new value here.
function test_install_region_second_set_the_older_files_write_the_same()
{
	$before = array(
		'US' => '2c5c84654f4849df59e91cb04c643655',
		'TR' => '9f9df5e287a02d65ffde50da34f1c662',
		'DE' => '8d6794c5fa707b17b33e459dd8bbe42b',
		'ES' => 'de6834596aafd4a1305e333d325184e2',
		'FR' => 'e86ea194098e92292216010f8d4232ea',
	);

	foreach ($before as $country => $digest) {
		pg_assert_same($digest, md5(implode("\n", pg_install_region_statements(pg_install_region_for_country($country), 'en'))), $country);
	}
}

function test_install_region_second_set_a_country_without_a_file_is_built_as_before()
{
	foreach (array('BR', 'UA', 'NO', 'GB', 'HU', 'EG', 'JP') as $country) {
		$built = pg_install_region_tax_named(pg_install_region_build($country));

		pg_assert_same('', pg_install_region_name($country));

		foreach (array('en', 'tr') as $language) {
			pg_assert_same(pg_install_region_statements($built, $language), pg_install_region_statements(pg_install_region_for_country($country), $language), $country);
		}

		pg_assert_same(array(array(), array(), array()), array($built['tax_zones'], $built['zones'], $built['shipping_methods']), $country);
		pg_assert_false(isset($built['config']['erp_tax_name']) && ($country !== 'JP'), $country);
	}
}
