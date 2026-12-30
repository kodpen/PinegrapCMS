<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places and devices section of the Visitors overview
 * (includes/visitors/places.php): the top lists and their shares, the split
 * into named parts and an unknown rest, the split bar and the country label.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_VISITORS_SCREEN')) {
	define('PG_VISITORS_SCREEN', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/places.php');

function test_visitors_places_top_skips_empty_values_and_keeps_the_limit()
{
	$rows = array(
		array('value' => '', 'visits' => 500),
		array('value' => 'Istanbul', 'visits' => 300),
		array('value' => 'Ankara', 'visits' => 150),
		array('value' => 'İzmir', 'visits' => 50),
	);

	$top = pg_visitors_places_top($rows, 1000, 2);

	pg_assert_same(2, count($top));
	pg_assert_same('Istanbul', $top[0]['label']);
	pg_assert_same(300, $top[0]['value']);
	pg_assert_same(pg_format_number(300, 0), $top[0]['figure']);
	pg_assert_same(pg_visitors_percent(30, 0), $top[0]['share'], 'share of all visits, not of the known ones');
	pg_assert_same('Ankara', $top[1]['label']);

	pg_assert_same(array(), pg_visitors_places_top(array(array('value' => '', 'visits' => 9)), 9, 10), 'only the empty value: no row');
}

function test_visitors_places_top_runs_the_label_callback()
{
	$top = pg_visitors_places_top(array(array('value' => 'tr', 'visits' => 4)), 4, 10, 'strtoupper');

	pg_assert_same('TR', $top[0]['label']);
}

function test_visitors_places_known_counts_visits_with_a_value()
{
	pg_assert_same(7, pg_visitors_places_known(array(
		array('value' => '', 'visits' => 10),
		array('value' => 'TR', 'visits' => 5),
		array('value' => ' ', 'visits' => 3),
		array('value' => 'DE', 'visits' => 2),
	), 20));
}

function test_visitors_places_known_counts_countries_past_the_listed_ones()
{
	// Visits from countries the top list does not reach still know a place:
	// the known count is every visit but the ones without a country.
	pg_assert_same(85, pg_visitors_places_known(array(
		array('value' => 'TR', 'visits' => 50),
		array('value' => '', 'visits' => 15),
		array('value' => 'DE', 'visits' => 10),
	), 100));

	pg_assert_same(100, pg_visitors_places_known(array(array('value' => 'TR', 'visits' => 60)), 100), 'no visit without a country');
	pg_assert_same(0, pg_visitors_places_known(array(array('value' => '', 'visits' => 12)), 10), 'never below none');
}

function test_visitors_places_reads_every_country()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/visitors/places.php');

	pg_assert_contains("pg_visitor_breakdown('country', \$period['from'], \$period['to'], PG_VISITORS_PLACES_COUNTRY_DEPTH)", $source);
	pg_assert_true(PG_VISITORS_PLACES_COUNTRY_DEPTH >= 250, 'deeper than the list of country codes');
}

function test_visitors_places_split_names_parts_and_puts_the_rest_in_unknown()
{
	$parts = pg_visitors_places_split(array(
		array('value' => 'mobile', 'visits' => 60),
		array('value' => 'Desktop', 'visits' => 30),
		array('value' => '', 'visits' => 5),
		array('value' => 'tv', 'visits' => 1),
	), 100, array('desktop' => 'Desktop', 'mobile' => 'Mobile', 'tablet' => 'Tablet'));

	pg_assert_same(array('desktop', 'mobile', 'tablet', 'unknown'), array_column($parts, 'key'));
	pg_assert_same(array(30, 60, 0, 10), array_column($parts, 'visits'), 'empty, unnamed and unlisted visits are unknown');
	pg_assert_same(array(30.0, 60.0, 0.0, 10.0), array_column($parts, 'share'));
}

function test_visitors_places_split_leaves_out_an_empty_unknown_part()
{
	$parts = pg_visitors_places_split(array(
		array('value' => '1', 'visits' => 3),
		array('value' => '0', 'visits' => 1),
	), 4, array('1' => 'First', '0' => 'Return'));

	pg_assert_same(array('1', '0'), array_column($parts, 'key'));
	pg_assert_same(array(75.0, 25.0), array_column($parts, 'share'));

	$over = pg_visitors_places_split(array(array('value' => '1', 'visits' => 5)), 3, array('1' => 'First'));
	pg_assert_same(100.0, $over[0]['share'], 'a total under the named visits never gives a share above 100');
}

function test_visitors_places_share_text_rounds_by_size()
{
	pg_assert_same(pg_visitors_percent(33, 0), pg_visitors_places_share_text(1, 3));
	pg_assert_same(pg_visitors_percent(2.5, 1), pg_visitors_places_share_text(1, 40));
	pg_assert_same('< ' . pg_visitors_percent(0.1, 1), pg_visitors_places_share_text(1, 5000), 'a tiny part is not shown as 0');
	pg_assert_same(pg_visitors_percent(0, 1), pg_visitors_places_share_text(0, 10));
	pg_assert_same(pg_visitors_percent(0, 1), pg_visitors_places_share_text(0, 0));
}

function test_visitors_cards_bars_measure_against_the_largest()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/visitors/cards.php');

	$rows = pg_visitors_card_bar_rows(array(
		array('label' => 'A', 'value' => 200, 'figure' => '200', 'share' => ''),
		array('label' => 'B', 'value' => 25, 'figure' => '25', 'share' => '12%'),
		array('label' => 'C', 'value' => 0, 'figure' => '0', 'share' => ''),
	));

	pg_assert_same(array(100, 12.5, 0), array_map(function ($row) { return $row['width'] + 0; }, $rows));
	pg_assert_same(array(), pg_visitors_card_bar_rows(array()));
	pg_assert_same('12.5', pg_visitors_card_width(12.5));
	pg_assert_same(2, substr_count(pg_visitors_card_bars($rows, 'List'), 'style="width:'), 'no bar for a zero');

	$zero = pg_visitors_card_bar_rows(array(array('label' => 'A', 'value' => 0, 'figure' => '0', 'share' => '')));
	pg_assert_same(0, $zero[0]['width'], 'no division by zero');
}

function test_visitors_cards_table_names_rows_and_folds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/visitors/cards.php');

	$html = pg_visitors_card_table('<Title>', array('Name', 'Count'), array(array('<a>', 3), array('b', 2)), array('limit' => 1));

	pg_assert_contains('<h3 class="pg-report-frame-title">&lt;Title&gt;</h3>', $html);
	pg_assert_contains('<th scope="row">&lt;a&gt;</th>', $html);
	pg_assert_contains('is-collapsed', $html);
	pg_assert_contains('data-pg-more=', $html);
}

function test_visitors_places_split_bars_draw_a_row_a_part_and_escapes_labels()
{
	$html = pg_visitors_places_split_bars(array(
		array('key' => 'desktop', 'label' => '<b>Desk</b>', 'visits' => 3, 'share' => 75.0),
		array('key' => 'tablet', 'label' => 'Tablet', 'visits' => 0, 'share' => 0.0),
		array('key' => 'unknown', 'label' => 'Unknown', 'visits' => 1, 'share' => 25.0),
	), 'Devices');

	pg_assert_contains('&lt;b&gt;Desk&lt;/b&gt;', $html);
	pg_assert_true(strpos($html, '<b>Desk') === false, 'label escaped');
	pg_assert_contains('style="width:75%"', $html);
	pg_assert_contains('style="width:25%"', $html);
	pg_assert_same(2, substr_count($html, 'style="width:'), 'no bar for a part without visits');
	pg_assert_contains('is-unknown', $html);
	pg_assert_contains('aria-label="Devices"', $html);

	pg_assert_contains('pg-visitors-empty', pg_visitors_places_split_bars(array(), 'Devices'));
}

function test_visitors_places_country_label_names_codes_and_keeps_names()
{
	pg_assert_same(pg_geo_country_name('TR'), pg_visitors_places_country_label('tr'));
	pg_assert_same('Narnia', pg_visitors_places_country_label('Narnia'));
}

function test_visitors_places_city_hint_drawn_when_visits_are_located_and_no_city_exists()
{
	$html = pg_visitors_places_city_hint(120, array());
	pg_assert_contains('pg-visitors-places-note', $html);
	pg_assert_contains('Cloudflare', $html);
	pg_assert_contains('Add visitor location headers', $html, 'names the Cloudflare setting by its own label');
}

function test_visitors_places_city_hint_not_drawn_with_a_city_or_no_located_visit()
{
	$cities = pg_visitors_places_top(array(array('value' => 'Ankara', 'visits' => 3)), 120, 10);
	pg_assert_same('', pg_visitors_places_city_hint(120, $cities), 'a city exists');
	pg_assert_same('', pg_visitors_places_city_hint(0, array()), 'no visit is located');
}

// DB-IP is credited after the visits note while a visit is located and the
// location database exists.
function test_visitors_places_credit_needs_a_located_visit_and_the_database()
{
	pg_assert_same('', pg_visitors_places_credit(0, true), 'no located visit');
	pg_assert_same('', pg_visitors_places_credit(12, false), 'no database');
	pg_assert_true(strpos(pg_visitors_places_credit(12, true), 'https://db-ip.com') !== false, 'credited');
}
