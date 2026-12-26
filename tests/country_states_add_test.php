<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the states of a country added to a running site by a press
 * (pinegrap/includes/fn/country_states_add.php): what is missing, what a zone
 * does with the new states, what the screen says before, and how an address
 * saved with a state's name is read.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states_add.php');

function test_country_states_add_every_listed_country_has_a_list_to_add()
{
	foreach (array_keys(pg_country_state_lists()) as $country) {
		$states = pg_country_states_current($country);
		pg_assert_true(count($states) > 1, $country);
		pg_assert_same(array($country), array_values(array_unique(array_column($states, 'country'))), $country);
		pg_assert_same(array(), pg_country_states_missing($states, $states), $country . ': a full list lacks nothing');
		pg_assert_same($states, pg_country_states_missing($states, array()), $country . ': an empty one lacks it all');
	}

	pg_assert_true(in_array('Telangana', array_column(pg_country_states_current('IN'), 'name'), true), 'the region file\'s own list');
}

function test_country_states_add_only_what_is_missing_comes()
{
	$list = array(array('code' => '東京都', 'name' => '東京都 (Tokyo)'), array('code' => '大阪府', 'name' => '大阪府 (Osaka)'), array('code' => 'SP', 'name' => 'São Paulo'));

	pg_assert_same(array('大阪府', 'SP'), array_column(pg_country_states_missing($list, array(array('code' => '13', 'name' => 'tokyo'))), 'code'), 'typed by hand, found by its Latin name');
	pg_assert_same(array('東京都', '大阪府'), array_column(pg_country_states_missing($list, array(array('code' => 'sp', 'name' => 'Sampa'))), 'code'), 'found by its code');
	pg_assert_same(array('東京都', '大阪府'), array_column(pg_country_states_missing($list, array(array('code' => 'São Paulo', 'name' => 'S. Paulo'))), 'code'), 'a name kept as the code');
}

function test_country_states_add_zones_take_them_along()
{
	pg_assert_same('whole', pg_country_states_zone_reach(array(), array()));
	pg_assert_same('whole', pg_country_states_zone_reach(array(), array(1, 2)));
	pg_assert_same('all', pg_country_states_zone_reach(array(2, 1), array(1, 2)));
	pg_assert_same('some', pg_country_states_zone_reach(array(1), array(1, 2)));
}

function test_country_states_add_says_what_the_press_does()
{
	$offer = array('id' => 5, 'code' => 'IT', 'label' => 'Italy', 'have' => 0, 'ships' => true, 'states' => array_slice(pg_country_states_current('IT'), 0, 4));
	$said = implode("\n", pg_country_states_sentences($offer, array(
		'shipping' => array(array('id' => 1, 'name' => 'Europe', 'reach' => 'whole'), array('id' => 2, 'name' => 'Rome', 'reach' => 'some')),
		'tax' => array(),
	)));

	foreach (array('4', 'Agrigento', 'Europe', 'Rome') as $word) {
		pg_assert_contains($word, $said);
	}

	pg_assert_contains(lang(array('string' => 'From then on a buyer in {var:1} must pick a state at the checkout. Now they type it, or leave it empty.', 'vars' => 'Italy')), $said);
	pg_assert_contains(lang(array('string' => 'No tax zone holds {var:1}: no tax is charged there.', 'vars' => 'Italy')), $said);

	$some = implode("\n", pg_country_states_sentences(array('have' => 2) + $offer, array('shipping' => array(), 'tax' => array())));
	pg_assert_false(strpos($some, lang(array('string' => 'From then on a buyer in {var:1} must pick a state at the checkout. Now they type it, or leave it empty.', 'vars' => 'Italy'))), 'required before too');
}

function test_country_states_add_a_saved_state_is_read_by_name_or_code()
{
	$row = array('code' => '東京都', 'name' => '東京都 (Tokyo)');

	foreach (array('東京都', 'Tokyo', ' TOKYO') as $text) {
		pg_assert_true(pg_state_is($row, $text), $text);
	}

	pg_assert_false(pg_state_is($row, 'Osaka'));

	foreach (array('São Paulo' => 'sao paulo', 'Timiș' => 'TIMIS', 'Călărași' => 'Calarasi', 'İzmir' => 'izmir', 'Forlì-Cesena' => 'forli-cesena', 'Álava' => 'alava') as $name => $text) {
		pg_assert_true(pg_state_name_is($name, $text), $text);
	}

	// No text is read as two states of one country.
	foreach (array_keys(pg_country_state_lists()) as $country) {
		$states = pg_country_states_current($country);

		foreach ($states as $state) {
			foreach (array_merge(array($state['code'], $state['name']), pg_state_name_parts($state['name'])) as $text) {
				pg_assert_same(1, count(array_filter($states, function ($other) use ($text) {
					return pg_state_is($other, $text);
				})), $country . ' ' . $text);
			}
		}
	}

	// The zone lookup asks it when no state has the code.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$body = substr($source, strpos($source, 'function pg_zone_address_zone_ids('), 4000);
	pg_assert_contains('pg_state_is($row, $state_code)', $body);
}

function test_country_states_add_no_update_adds_states()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents($file), 'pg_country_states_add'), basename($file));
	}
}
