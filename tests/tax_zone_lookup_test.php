<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the zones an address falls in (pg_zone_address_zones() and its
 * reader pg_zone_address_zone_ids() in includes/fn/forms.php), which both
 * the tax lookup get_tax_rate_for_address() and the shipping lookup
 * get_valid_zones_for_destination() use: a zone that names the state wins,
 * a zone that lists the country and none of its states covers the whole
 * country (owner, poll 29), and of several zones on one level the oldest
 * comes first.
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

// A known state: the zones that name it, the oldest first, even when a zone
// covers the whole country.
function test_zone_address_zones_a_state_a_zone_names()
{
	// 3 covers the whole country, 9 and 5 name state 40, 7 names state 41.
	$zones = array(9 => array(40), 3 => array(), 5 => array(40, 41), 7 => array(41));

	pg_assert_same(array(5, 9), pg_zone_address_zones($zones, 40), 'the zones naming the state, oldest first');
	pg_assert_same(array(5, 7), pg_zone_address_zones($zones, 41), 'another state');
}

// A known state no zone names: the zones on the whole country; none when the
// country has no such zone.
function test_zone_address_zones_a_state_no_zone_names()
{
	pg_assert_same(array(3, 8), pg_zone_address_zones(array(8 => array(), 3 => array(), 5 => array(40)), 42), 'the whole-country zones, oldest first');
	pg_assert_same(array(), pg_zone_address_zones(array(5 => array(40), 7 => array(41)), 42), 'no whole-country zone: in no zone');
}

// No state, or one the site does not know: the whole-country zones first,
// then every other zone that lists the country.
function test_zone_address_zones_no_state_or_unknown()
{
	$zones = array(2 => array(40), 6 => array(), 4 => array(41), 3 => array());

	pg_assert_same(array(3, 6, 2, 4), pg_zone_address_zones($zones, 0), 'whole first, then the rest, each oldest first');
	pg_assert_same(array(2, 4), pg_zone_address_zones(array(4 => array(41), 2 => array(40)), 0), 'no whole zone: every zone on the country');
	pg_assert_same(array(), pg_zone_address_zones(array(), 0), 'no zone on the country');
	pg_assert_same(array(), pg_zone_address_zones(array(), 40), 'no zone on the country, a known state');
}

// Ids arrive as text from the database.
function test_zone_address_zones_text_ids()
{
	pg_assert_same(array(3), pg_zone_address_zones(array('3' => array('40'), '9' => array()), '40'), 'text ids read as numbers');
}

// #12948: a zone lists the United States and Western Australia (WA). An
// address in Washington (WA, US) is found among the United States' states
// and its links are read by its id, so Western Australia's link is never
// counted as one of the country's states.
function test_zone_address_zone_ids_reads_the_state_in_its_country()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$start = strpos($source, 'function pg_zone_address_zone_ids(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains('WHERE states.country_id = ?', $body, 'the zones\' states read within the country');
	pg_assert_contains('(code = ?) AND (country_id = ?)', $body, 'the address\'s state found in its country');
	pg_assert_false(strpos($body, 'states.code = ?') !== false, 'never by the code alone');
	pg_assert_contains('ORDER BY', $body, 'the country\'s zones in id order');
	pg_assert_contains('pg_zone_address_zones(', $body, 'the pure function decides');
	pg_assert_contains("'tax_zones_states_xref'", $body, 'tax zones');
	pg_assert_contains("'zones_states_xref'", $body, 'shipping zones');
}

// Both lookups go through it: tax takes the first zone, shipping all.
function test_both_lookups_use_the_zones_of_the_address()
{
	$forms = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$start = strpos($forms, 'function get_tax_rate_for_address(');
	$tax = substr($forms, $start, strpos($forms, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("pg_zone_address_zone_ids('tax'", $tax, 'the tax lookup');
	pg_assert_contains('$zone_ids[0]', $tax, 'tax takes the first');

	$ecommerce = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($ecommerce, 'function get_valid_zones_for_destination(');
	$shipping = substr($ecommerce, $start, strpos($ecommerce, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("return pg_zone_address_zone_ids('shipping'", $shipping, 'the shipping lookup takes all');
}
