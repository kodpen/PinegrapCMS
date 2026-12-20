<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for placing a district on its region (includes/sales_map.php,
 * pg_sales_map_match_place()): Turkish districts as Cloudflare's CF-IPCity
 * and hand-typed billing states name them, folded like provinces, a name of
 * several provinces left unplaced, and the province-only matcher unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

function test_sales_map_districts_land_on_their_province()
{
	$cases = array(
		'Gebze' => 'TR-41', 'Bodrum' => 'TR-48', 'Alanya' => 'TR-07', 'Tarsus' => 'TR-33', 'İskenderun' => 'TR-31',
		'GEBZE' => 'TR-41', 'bodrum' => 'TR-48', 'ALANYA' => 'TR-07', 'İSKENDERUN' => 'TR-31', 'iskenderun' => 'TR-31',
		'Iskenderun' => 'TR-31', 'Kadıköy' => 'TR-34', 'KADIKÖY' => 'TR-34', 'kadikoy' => 'TR-34', ' Muğla ' => 'TR-48');

	foreach ($cases as $value => $code) {
		pg_assert_same($code, pg_sales_map_match_place('TR', $value), $value);
		pg_assert_same($code, pg_sales_map_match_place('tr', $value), $value . ' (lower-case country)');
	}
}

// Province names and their known spellings still win, and nothing else is
// placed by guess: a district of several provinces, "Merkez", a foreign city.
function test_sales_map_districts_leave_the_rest()
{
	pg_assert_same('TR-31', pg_sales_map_match_place('TR', 'Antakya'), 'alias of Hatay and its district');
	pg_assert_same('TR-41', pg_sales_map_match_place('TR', 'İzmit'), 'alias of Kocaeli and its district');
	pg_assert_same('TR-65', pg_sales_map_match_place('TR', 'Van'), 'a province');

	foreach (array('Gölbaşı', 'Kemer', 'Yenişehir', 'Ereğli', 'Merkez', 'Berlin', '', '  ') as $value) {
		pg_assert_same('', pg_sales_map_match_place('TR', $value), $value);
	}

	pg_assert_same('', pg_sales_map_match_place('DE', 'Bodrum'), 'a country without a region map');
	pg_assert_same('', pg_sales_map_match_place('', 'Bodrum'), 'no country');
}

// Shipping, labels and the place list ask whether a value IS a province.
function test_sales_map_districts_province_matcher_unchanged()
{
	foreach (array('Gebze', 'Bodrum', 'Alanya', 'Tarsus', 'İskenderun') as $value) {
		pg_assert_same('', pg_sales_map_match_region('TR', $value), $value);
	}
}

// No district of the list shares a folded name with another province, so
// "province first" never moves a district's visits elsewhere.
function test_sales_map_districts_never_shadow_another_province()
{
	foreach (pg_places_pack('TR') as $code => $place) {
		foreach ($place['districts'] as $name) {
			$region = pg_sales_map_match_region('TR', $name);
			pg_assert_true(in_array($region, array('', $code), true), $name . ' in ' . $code . ' is ' . $region);
		}
	}
}

function test_sales_map_district_index_shape()
{
	$pack = array(
		'XX-01' => array('name' => 'One', 'districts' => array('Merkez', 'Alpha', 'Shared')),
		'XX-02' => array('name' => 'Two', 'districts' => array('Merkez', 'Beta', 'SHARED', '')));

	pg_assert_same(array('alpha' => 'XX-01', 'beta' => 'XX-02'), pg_sales_map_district_index($pack));
	pg_assert_same(array(), pg_sales_map_district_index(array()));
}

// The sales map names a region typed as one of its districts by the region.
function test_sales_map_districts_label()
{
	pg_assert_same('Muğla', pg_sales_map_label('TR', 'Bodrum'));
	pg_assert_same('Muğla', pg_sales_map_label('TR', 'Muğla'));
}
