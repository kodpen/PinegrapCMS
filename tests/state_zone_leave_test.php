<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a state's delete or move to another country does to the
 * shipping and tax zones that list it (pg_store_state_zone_changes() and
 * its sentences in includes/fn/store_regions.php): a zone that loses its
 * last listed state of a country lets go of that country too, so it never
 * widens to the whole country.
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

// Country 1 (United States) with states 10 (California) and 11 (Texas);
// country 2 (Canada) with state 20 (Ontario).
function state_zone_leave_test_zones()
{
	return array(
		// The last listed state of country 1: the country goes too.
		array('id' => 5, 'name' => 'California 7%', 'countries' => array(1), 'states' => array(10 => 1)),
		// One of two states of country 1: the country stays.
		array('id' => 6, 'name' => 'West', 'countries' => array(1), 'states' => array(10 => 1, 11 => 1)),
		// The last state of country 1, while another country's state stays.
		array('id' => 7, 'name' => 'Mixed', 'countries' => array(1, 2), 'states' => array(10 => 1, 20 => 2)),
		// Lists the country alone: not touched.
		array('id' => 8, 'name' => 'United States', 'countries' => array(1), 'states' => array()),
		// Lists the state but not its country: it loses the state only.
		array('id' => 9, 'name' => 'Orphan', 'countries' => array(2), 'states' => array(10 => 1)),
	);
}

function test_state_zone_leave_last_state_drops_the_country()
{
	$changes = pg_store_state_zone_changes(10, 1, state_zone_leave_test_zones());

	pg_assert_same(array(5 => 'California 7%', 6 => 'West', 7 => 'Mixed', 9 => 'Orphan'), $changes['left'], 'every zone that lists the state loses it');
	pg_assert_same(array(5 => 'California 7%', 7 => 'Mixed'), $changes['dropped'], 'the zones with no other state of the country drop it');
	pg_assert_false(isset($changes['dropped'][6]), 'one of two states leaves: the country stays');
	pg_assert_false(isset($changes['left'][8]) || isset($changes['dropped'][8]), 'a zone that lists the country alone is untouched');
}

function test_state_zone_leave_other_state_or_country()
{
	// Texas leaves: West keeps California, so it keeps the country.
	$changes = pg_store_state_zone_changes(11, 1, state_zone_leave_test_zones());

	pg_assert_same(array(6 => 'West'), $changes['left'], 'only the zone that lists Texas');
	pg_assert_same(array(), $changes['dropped'], 'California is still listed');

	// A state no zone lists changes nothing.
	pg_assert_same(array('left' => array(), 'dropped' => array()), pg_store_state_zone_changes(99, 1, state_zone_leave_test_zones()), 'no zone');
}

function test_state_zone_leave_move_uses_the_old_country()
{
	// California moved to Canada: the zone links go, and the rule runs for
	// the country it left. Nothing is added for Canada.
	$zones = state_zone_leave_test_zones();
	$changes = pg_store_state_zone_changes(10, 1, $zones);

	pg_assert_true(isset($changes['dropped'][5]), 'the old country is dropped');
	pg_assert_false(isset($changes['dropped'][9]), 'a zone that does not list the old country drops nothing');

	// The rule reads the country passed, the one the state belonged to
	// before the move, not the one each zone row stored for it.
	pg_assert_same(array(9 => 'Orphan'), pg_store_state_zone_changes(10, 2, $zones)['dropped'], 'the country passed decides');
}

function test_state_zone_leave_sentences_name_the_zones()
{
	$none = array('shipping' => array('left' => array(), 'dropped' => array()), 'tax' => array('left' => array(), 'dropped' => array()));
	pg_assert_same(array(), pg_store_state_zone_sentences($none, 'United States'), 'no zone, no sentence');

	$sentences = pg_store_state_zone_sentences(array(
		'shipping' => array('left' => array(6 => 'West'), 'dropped' => array()),
		'tax' => array('left' => array(5 => 'California 7%', 7 => 'Mixed'), 'dropped' => array(5 => 'California 7%', 7 => 'Mixed')),
	), 'United States');

	$keys = array();

	foreach ($sentences as $sentence) {
		$keys[] = $sentence['string'];
	}

	pg_assert_same(array(
		'Shipping zones that lose this state: {var:1}.',
		'Tax zones that lose this state: {var:1}.',
		'Tax zones that no longer cover {var:1}: {var:2}.',
	), $keys, 'the zones that lose the state, then those that drop the country');
	pg_assert_same(array('West'), $sentences[0]['vars'], 'shipping zone names');
	pg_assert_same(array('United States', 'California 7%, Mixed'), $sentences[2]['vars'], 'the country and the zone names');

	$map = pg_test_language_map('tr');

	foreach ($sentences as $sentence) {
		pg_assert_true(isset($map[$sentence['string']]), 'Turkish value for: ' . $sentence['string']);
	}

	pg_assert_true(isset($map['Shipping zones that no longer cover {var:1}: {var:2}.']), 'Turkish value for the shipping drop');
}

// The delete and the move run the rule; the screens and the API carry the
// lists.
function test_state_zone_leave_wired()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/store_regions.php');

	foreach (array('pg_store_state_save', 'pg_store_state_delete') as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$end = strpos($source, "\nfunction ", $start + 1);
		$body = substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
		pg_assert_contains('pg_store_state_zone_effect(', $body, $name . ' reads the zones');
		pg_assert_contains('pg_store_state_drop_countries(', $body, $name . ' drops the countries');
	}

	pg_assert_contains('pg_store_state_zone_effect(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_state.php'), 'the Delete confirmation names the zones');
	pg_assert_contains("'notice'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/state_list_edit.php'), 'the quick edit tells the move');
	pg_assert_contains('zone_changes', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/store_regions.php'), 'the API answer carries the lists');

	// Only the state routes answer with them; a country delete does not.
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/store_regions.php');
	$start = strpos($api, "\nfunction api_store_countries_delete(");
	$country_delete = substr($api, $start, strpos($api, "\nfunction ", $start + 1) - $start);
	pg_assert_false(strpos($country_delete, 'zone_changes') !== false, 'the country delete answers without zone_changes');
}
