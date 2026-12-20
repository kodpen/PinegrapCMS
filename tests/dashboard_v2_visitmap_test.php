<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Visitor map card (includes/dashboard/v2/
 * cards/visitmap.php): the home country, the share from abroad, the bubbles
 * by province, and the world map with the countries shaded when no city can
 * be placed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/visitmap.php');

function dashboard_v2_visitmap_list($visits, $rows)
{
	$list = array();

	foreach ($rows as $value => $n) {
		$list[] = array('value' => (string) $value, 'visits' => $n);
	}

	return array('totals' => array('visits' => $visits), 'rows' => $list);
}

function test_dashboard_v2_visitmap_is_built()
{
	$cards = pg_dashboard_v2_cards();

	pg_assert_true($cards['visitmap']['built'], 'built');
	pg_assert_same(2, $cards['visitmap']['period'], 'last 30 days by default');
}

// The home country is the one most visits came from; its visits are not
// abroad, visits without a country count in neither.
function test_dashboard_v2_visitmap_bubbles_by_province()
{
	$countries = dashboard_v2_visitmap_list(1300, array('TR' => 940, 'DE' => 40, 'tr' => 20, '' => 300));
	$cities = dashboard_v2_visitmap_list(1300, array('Istanbul' => 400, 'Ankara' => 200, 'Berlin' => 40, 'Kadikoy' => 10, '' => 650));
	$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Last 30 Days', '/m/', 'visitors.php?p=30d');

	pg_assert_same('1,300', $data['figure']);
	pg_assert_same('Last 30 Days · 1,300 visits · abroad 4%', $data['sub'], '40 of 1,000 placed visits');
	pg_assert_same('/m/tr-regions.svg', $data['map_url']);
	pg_assert_same('region', $data['map']);
	pg_assert_same(array(), (array) $data['shades'], 'no country shading over the provinces');
	pg_assert_same(array('TR-34', 'TR-06'), array_column($data['bubbles'], 'code'), 'the places a province matches, most first');
	pg_assert_same(array(1.0, 0.488), array_map('floatval', array_column($data['bubbles'], 'share')), '200 of 410');
	pg_assert_same('İstanbul: 410 visits', $data['bubbles'][0]['tip'], 'Kadıköy counts on İstanbul');
	pg_assert_same('Cities', $data['rows_title']);
	pg_assert_same(array('Istanbul', 'Ankara', 'Kadikoy'), array_column($data['rows'], 'text'));
	pg_assert_same('', $data['none']);
}

// CF-IPCity names a district: its visits go to the district's province.
function test_dashboard_v2_visitmap_districts_on_their_province()
{
	$countries = dashboard_v2_visitmap_list(100, array('TR' => 100));
	$cities = dashboard_v2_visitmap_list(100, array('Gebze' => 30, 'BODRUM' => 25, 'Alanya' => 20, 'Antalya' => 10, 'Tarsus' => 8, 'iskenderun' => 7));
	$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Today', '/m/', '', 'TR');

	pg_assert_same('region', $data['map']);
	pg_assert_same(array('TR-41', 'TR-07', 'TR-48', 'TR-33', 'TR-31'), array_column($data['bubbles'], 'code'));
	pg_assert_same('Antalya: 30 visits', $data['bubbles'][1]['tip'], 'Alanya and Antalya together');
	pg_assert_same(array('Gebze', 'BODRUM', 'Alanya', 'Antalya', 'Tarsus', 'iskenderun'), array_column($data['rows'], 'text'));
}

// No city matches a province (no Cloudflare): the world map with the
// countries shaded by their share, the countries as bars under it.
function test_dashboard_v2_visitmap_countries_without_cities()
{
	$countries = dashboard_v2_visitmap_list(100, array('TR' => 60, 'DE' => 30, 'US' => 10));
	$cities = dashboard_v2_visitmap_list(100, array('' => 100));
	$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Today', '/m/', 'visitors.php?p=today');

	pg_assert_same('/m/world-countries.svg', $data['map_url'], 'the world map');
	pg_assert_same('world', $data['map']);
	pg_assert_same('Visits by country', $data['map_label']);
	pg_assert_same(array(), $data['bubbles']);
	pg_assert_same(array('TR' => 4, 'DE' => 3, 'US' => 2), (array) $data['shades'], 'each country in its step, the busiest darkest');
	pg_assert_same(array('TR', 'DE', 'US'), array_column($data['places'], 'id'));
	pg_assert_same(pg_geo_country_name('DE') . ': 30 visits', $data['places'][1]['text'], 'the tip names the country and its visits');
	pg_assert_same(array('Few', 'Many'), $data['legend']);
	pg_assert_same('Countries', $data['rows_title']);
	pg_assert_same(array(pg_geo_country_name('TR'), pg_geo_country_name('DE'), pg_geo_country_name('US')), array_column($data['rows'], 'text'), 'countries named in the panel language, as the rest of the panel names them');
	pg_assert_same('Today · 100 visits · abroad 40%', $data['sub']);
}

// A home country without a map of its own draws its countries.
function test_dashboard_v2_visitmap_home_without_a_map()
{
	$countries = dashboard_v2_visitmap_list(10, array('DE' => 9, 'TR' => 1));
	$cities = dashboard_v2_visitmap_list(10, array('Ankara' => 1, 'Berlin' => 9));
	$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Today', '/m/', '');

	pg_assert_same('/m/world-countries.svg', $data['map_url'], 'the world map, not the home country\'s');
	pg_assert_same('world', $data['map']);
	pg_assert_same(array('DE', 'TR'), array_keys((array) $data['shades']));
	pg_assert_same('Countries', $data['rows_title']);
}

// A country the world map has no outline for keeps its mark in the data;
// the renderer draws only the ids the file has, and its bar stays.
function test_dashboard_v2_visitmap_world_marks_every_country_with_visits()
{
	$world = pg_dashboard_v2_visitmap_world(array('TR' => 5, 'XK' => 1), function ($n) {
		return $n . ' visits';
	});

	pg_assert_same(array('TR', 'XK'), array_column($world['places'], 'id'));
	pg_assert_same(array('shades' => array(), 'places' => array()), pg_dashboard_v2_visitmap_world(array(), 'strval'), 'no country, no marks');
}

function test_dashboard_v2_visitmap_without_locations()
{
	$data = pg_dashboard_v2_visitmap_data(dashboard_v2_visitmap_list(5, array('' => 5)), dashboard_v2_visitmap_list(5, array('' => 5)), 'Today', '/m/', '');

	pg_assert_same('Today · 5 visits', $data['sub']);
	pg_assert_same('', $data['map_url'], 'no map without a known country');
	pg_assert_same('', $data['map']);
	pg_assert_same(array(), $data['rows']);
	pg_assert_same('No visit in this period has a known location.', $data['none']);
}

function test_dashboard_v2_visitmap_empty()
{
	$data = pg_dashboard_v2_visitmap_data(dashboard_v2_visitmap_list(0, array()), dashboard_v2_visitmap_list(0, array()), 'Today', '/m/', '');

	pg_assert_same(array('empty' => 'No visits in this period yet.'), $data);
}

// Home is the site's own country; the busiest country only while none is
// set. The world map replaces the home country's map once a foreign country
// has at least 1.5 times the home country's located visits.
function test_dashboard_v2_visitmap_home_is_the_sites_own_country()
{
	$by_country = array('US' => 750, 'DE' => 200, 'TR' => 110);

	pg_assert_same(array('home' => 'TR', 'world' => true), pg_dashboard_v2_visitmap_home($by_country, 'TR'), 'own country set, a foreign one far ahead');
	pg_assert_same(array('home' => 'US', 'world' => false), pg_dashboard_v2_visitmap_home($by_country, ''), 'no own country: the busiest');
	pg_assert_same(array('home' => 'TR', 'world' => false), pg_dashboard_v2_visitmap_home(array('TR' => 100, 'US' => 149), 'tr'), 'below 1.5 times');
	pg_assert_same(array('home' => 'TR', 'world' => true), pg_dashboard_v2_visitmap_home(array('US' => 150, 'TR' => 100), 'TR'), 'at 1.5 times');
	pg_assert_same(array('home' => 'TR', 'world' => true), pg_dashboard_v2_visitmap_home(array('US' => 5), 'TR'), 'no located visit from the own country');
	pg_assert_same(array('home' => '', 'world' => false), pg_dashboard_v2_visitmap_home(array(), ''), 'nothing known');
}

// A Turkish site whose busiest country is the United States: abroad is
// measured against Türkiye, and the world map is drawn.
function test_dashboard_v2_visitmap_abroad_against_own_country()
{
	$countries = dashboard_v2_visitmap_list(1000, array('US' => 750, 'TR' => 110, 'DE' => 140));
	$cities = dashboard_v2_visitmap_list(1000, array('Istanbul' => 100, '' => 900));
	$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Today', '/m/', '', 'TR');

	pg_assert_same('Today · 1,000 visits · abroad 89%', $data['sub'], '890 of 1,000 placed visits are not from Türkiye');
	pg_assert_same('world', $data['map'], 'a foreign country far ahead: the world map');
	pg_assert_same('Countries', $data['rows_title']);

	$countries = dashboard_v2_visitmap_list(1000, array('TR' => 700, 'US' => 300));
	$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Today', '/m/', '', 'TR');

	pg_assert_same('region', $data['map'], 'home ahead: the home country\'s map');
	pg_assert_same('Today · 1,000 visits · abroad 30%', $data['sub']);
}

// DB-IP's credit goes with the data while a visit has a known country.
function test_dashboard_v2_visitmap_credit_with_a_known_country()
{
	$credit = pg_visitor_country_credit(true);
	$cities = dashboard_v2_visitmap_list(10, array('' => 10));

	$data = pg_dashboard_v2_visitmap_data(dashboard_v2_visitmap_list(10, array('DE' => 6, '' => 4)), $cities, 'Today', '/m/', 'u', 'TR', 6, $credit);
	pg_assert_same($credit, $data['credit'], 'located visits');

	$data = pg_dashboard_v2_visitmap_data(dashboard_v2_visitmap_list(10, array('' => 10)), $cities, 'Today', '/m/', 'u', 'TR', 6, $credit);
	pg_assert_same(null, $data['credit'], 'no known country');

	$data = pg_dashboard_v2_visitmap_data(dashboard_v2_visitmap_list(10, array('DE' => 10)), $cities, 'Today', '/m/', 'u', 'TR');
	pg_assert_same(null, $data['credit'], 'no database');
}
