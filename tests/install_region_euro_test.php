<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The regions of a new site in Germany, Spain and France
 * (includes/install/regions/de.php, es.php, fr.php): the euro, the standard
 * VAT rate as the EU list has it, one home zone with one sample method,
 * Spain's provinces, and which places the tax zone leaves out.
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

function install_region_euro_test_zones()
{
	return array('DE' => 'Europe/Berlin', 'ES' => 'Europe/Madrid', 'FR' => 'Europe/Paris');
}

// The states of the region's own country: code => name.
function install_region_euro_test_states($data)
{
	$states = array();

	foreach ($data['states'] as $state) {
		if ($state['country'] === $data['country']) {
			$states[$state['code']] = $state['name'];
		}
	}

	return $states;
}

// Whether an address of the region's own country is in a zone of its file, by
// the shop's own rule; $state is a code of the country, '' for none.
function install_region_euro_test_covers($data, $zone, $state)
{
	$ids = array_flip(array_keys(install_region_euro_test_states($data)));
	$listed = array();

	foreach (isset($zone['states'][$data['country']]) ? $zone['states'][$data['country']] : array() as $code) {
		$listed[] = $ids[$code] + 1;
	}

	return in_array($data['country'], $zone['countries'], true)
		&& (pg_zone_address_zones(array(7 => $listed), isset($ids[$state]) ? $ids[$state] + 1 : 0) === array(7));
}

function test_install_region_euro_each_country_has_its_own_file()
{
	foreach (install_region_euro_test_zones() as $country => $timezone) {
		$data = pg_install_region_for_country($country);

		pg_assert_same(strtolower($country), pg_install_region_name($country), $country . ' has a file');
		pg_assert_same(array(), pg_install_region_problems($data), $country);
		pg_assert_same($country, $data['country']);
		pg_assert_same($timezone, $data['config']['timezone'], $country);
		pg_assert_same(array('EUR'), array_column($data['currencies'], 'code'), $country);
		pg_assert_same('€', html_entity_decode($data['currencies'][0]['symbol'], ENT_QUOTES, 'UTF-8'), $country);
		pg_assert_same(0, $data['config']['ecommerce_tax_exempt'], $country);
		pg_assert_same(array(), array_filter($data['transit_days']), $country . ' adds no days');
	}
}

// The list's newest row, whatever day the test runs on: a change of rate
// fails in the pull request that adds its row, not on the day it starts.
function test_install_region_euro_the_rate_is_the_eu_lists_standard_rate()
{
	foreach (array_keys(install_region_euro_test_zones()) as $country) {
		$zones = pg_install_region_for_country($country)['tax_zones'];

		pg_assert_same(1, count($zones), $country . ' tax zones');
		pg_assert_same(array($country), $zones[0]['countries'], $country);
		pg_assert_same((float) pg_eu_vat_rate($country, 'standard', '9999-12-31'), (float) $zones[0]['tax_rate'], $country . ' rate');
	}
}

function test_install_region_euro_one_home_zone_with_one_priced_method()
{
	foreach (array_keys(install_region_euro_test_zones()) as $country) {
		$data = pg_install_region_for_country($country);
		$zone = reset($data['zones']);

		pg_assert_same(1, count($data['zones']), $country . ' zones');
		pg_assert_same(array($country), $zone['countries'], $country);
		pg_assert_same(array(), $zone['states'], $country . ': the zone holds the whole country');
		pg_assert_same(1, count($data['shipping_methods']), $country . ' methods');

		$method = $data['shipping_methods'][0];
		pg_assert_same('Standard Shipping', $method['name']['string'], $country);
		pg_assert_same(array_keys($data['zones']), $method['zones'], $country);
		pg_assert_same(3, $method['columns']['base_transit_days'], $country);
		pg_assert_true($method['columns']['base_rate'] > 0, $country . ' price');
		pg_assert_same(0, $method['columns']['base_rate'] % 100, $country . ' price in whole euros');
	}
}

// A method's columns are those of the Türkiye sample but for its price.
function test_install_region_euro_the_method_ships_on_the_days_of_the_turkish_sample()
{
	$methods = pg_install_region_data('tr')['shipping_methods'];
	$sample = end($methods)['columns'];

	foreach (array_keys(install_region_euro_test_zones()) as $country) {
		$columns = pg_install_region_for_country($country)['shipping_methods'][0]['columns'];
		unset($columns['base_rate']);
		ksort($sample);
		ksort($columns);
		pg_assert_same($sample, $columns, $country);
	}
}

function test_install_region_euro_only_spain_has_states_of_its_own()
{
	pg_assert_same(array(), install_region_euro_test_states(pg_install_region_for_country('DE')));
	pg_assert_same(array(), install_region_euro_test_states(pg_install_region_for_country('FR')));

	$provinces = install_region_euro_test_states(pg_install_region_for_country('ES'));
	pg_assert_same(52, count($provinces));

	// An address prints a state's code: it is the province's name.
	foreach ($provinces as $code => $name) {
		pg_assert_same($name, $code);
		pg_assert_true(mb_strlen($name, 'UTF-8') <= 50, $name);
	}

	foreach (array('Madrid', 'Las Palmas', 'Santa Cruz de Tenerife', 'Ceuta', 'Melilla', 'A Coruña', 'La Rioja', 'Illes Balears', 'Araba/Álava', 'Valencia/València') as $name) {
		pg_assert_true(isset($provinces[$name]), $name);
	}

	// The United States' states stay in every region.
	$default = pg_install_region_data('default')['states'];

	foreach (array_keys(install_region_euro_test_zones()) as $country) {
		pg_assert_same($default, array_slice(pg_install_region_for_country($country)['states'], 0, count($default)), $country);
	}
}

function test_install_region_euro_spanish_vat_stops_at_the_canaries_ceuta_and_melilla()
{
	$data = pg_install_region_for_country('ES');
	$known = array_keys(install_region_euro_test_states($data));
	$outside = array('Las Palmas', 'Santa Cruz de Tenerife', 'Ceuta', 'Melilla');
	$taxed = $data['tax_zones'][0]['states']['ES'];

	pg_assert_same(48, count($taxed));
	pg_assert_same($outside, array_values(array_diff($known, $taxed)));

	foreach ($known as $state) {
		pg_assert_same(!in_array($state, $outside, true), install_region_euro_test_covers($data, $data['tax_zones'][0], $state), $state . ' tax');
		pg_assert_true(install_region_euro_test_covers($data, $data['zones']['spain'], $state), $state . ' shipping');
	}
}

function test_install_region_euro_a_countrys_overseas_code_is_in_no_zone()
{
	$data = pg_install_region_for_country('FR');

	foreach (array('GP', 'MQ', 'RE', 'GF', 'YT') as $code) {
		pg_assert_true(isset($data['transit_days'][$code]), $code . ' is a country of the table');
		pg_assert_false(in_array($code, $data['tax_zones'][0]['countries'], true), $code . ' tax');
		pg_assert_false(in_array($code, $data['zones']['france']['countries'], true), $code . ' shipping');
	}
}

function test_install_region_euro_names_are_written_in_the_site_language()
{
	$expected = array(
		'de' => array('DE', "'MwSt. Deutschland', '19.000'", "'Deutschland', 0", "'Standardversand'"),
		'es' => array('ES', "'IVA España (península y Baleares)', '21.000'", "'España', 0", "'Envío estándar'"),
		'fr' => array('FR', "'TVA France', '20.000'", "'France', 0", "'Livraison standard'"),
		'tr' => array('DE', "'Almanya KDV', '19.000'", "'Almanya', 0", "'Standart Kargo'"),
	);

	foreach ($expected as $language => $row) {
		$data = pg_install_region_for_country($row[0]);
		$statements = implode("\n", pg_install_region_statements($data, $language));

		pg_assert_contains($row[1], $statements, $language);
		pg_assert_contains('INSERT INTO zones (name, base_rate, primary_weight_rate, secondary_weight_rate, item_rate, user, timestamp) VALUES (' . $row[2], $statements, $language);
		pg_assert_contains($row[3], $statements, $language);
		pg_assert_contains("default_selected = 1 WHERE code = '" . $row[0] . "'", $statements, $language);

		foreach (array($data['tax_zones'][0]['name'], $data['shipping_methods'][0]['description']) as $text) {
			pg_assert_true(lang($text + array('language' => $language)) !== $text['string'], $language . ': ' . $text['string']);
		}
	}
}
