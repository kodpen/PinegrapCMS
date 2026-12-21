<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a hunt of the dashboard's visitor map, sales map,
 * Recovered carts, Form submissions and Ecommerce summary cards found:
 * the sales map's best cities of a region, each city once.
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

// A region's orders arrive under several state spellings (Kocaeli, KOCAELİ,
// and the district Gebze typed as the state), each grouped with its own
// city: the tip names Gebze once with its whole revenue, and the third city
// is not pushed out by a repeat.
function test_sales_map_top_cities_each_city_once()
{
	$cities = array(
		array('name' => 'Gebze', 'total' => 1500.0),
		array('name' => 'Izmit', 'total' => 1300.0),
		array('name' => 'GEBZE', 'total' => 900.0),
		array('name' => 'Darıca', 'total' => 800.0),
		array('name' => 'gebze ', 'total' => 500.0),
		array('name' => 'İzmit', 'total' => 100.0),
	);

	$top = pg_sales_map_top_cities($cities, 3);

	pg_assert_same(array('Gebze', 'Izmit', 'Darıca'), array_column($top, 'name'), 'each city once, the best-selling spelling');
	pg_assert_same(array(2900.0, 1400.0, 800.0), array_column($top, 'total'), 'the spellings summed');
}

// The order the tip lists them in is the merged revenue, and a city without
// a name is left out.
function test_sales_map_top_cities_order_by_merged_total()
{
	$cities = array(
		array('name' => 'Alanya', 'total' => 700.0),
		array('name' => 'Manavgat', 'total' => 600.0),
		array('name' => '  ', 'total' => 5000.0),
		array('name' => 'alanya', 'total' => 100.0),
		array('name' => 'Kemer', 'total' => 750.0),
	);

	$top = pg_sales_map_top_cities($cities, 3);

	pg_assert_same(array('Alanya', 'Kemer', 'Manavgat'), array_column($top, 'name'));
	pg_assert_same(array(800.0, 750.0, 600.0), array_column($top, 'total'));
}

// pg_sales_map_collect() hands the region's cities to it.
function test_sales_map_collect_uses_top_cities()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

	pg_assert_contains("pg_sales_map_top_cities(\$regions[\$region_key]['cities'], 3)", $source);
}

// The site's country as its countries row writes it: one shop's single row
// carried the code "TÜRKİYE". Home is still Türkiye, its visits are not
// abroad and its provinces are drawn, not the world map at "abroad 100%".
function test_dashboard_v2_visitmap_own_country_as_the_row_writes_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/visitmap.php');

	$countries = array('totals' => array('visits' => 100), 'rows' => array(
		array('value' => 'TR', 'visits' => 80), array('value' => 'DE', 'visits' => 20)));
	$cities = array('totals' => array('visits' => 100), 'rows' => array(
		array('value' => 'Istanbul', 'visits' => 50), array('value' => 'Gebze', 'visits' => 30)));

	foreach (array('TÜRKİYE', 'Türkiye', 'tr', ' TR ') as $own) {
		$data = pg_dashboard_v2_visitmap_data($countries, $cities, 'Today', '/m/', '', $own);

		pg_assert_same('Today · 100 visits · abroad 20%', $data['sub'], $own);
		pg_assert_same('region', $data['map'], $own);
	}

	pg_assert_same('XK', pg_dashboard_v2_visitmap_own('xk'), 'a code the maps know stays');
	pg_assert_same('', pg_dashboard_v2_visitmap_own(''), 'no country');
}
