<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax lookup (get_tax_rate_for_address() and its pure pick
 * pg_tax_zone_pick() in includes/fn/forms.php): the oldest of several zones
 * on one level is charged, a state picks among its country's zones, and a
 * state's zones are read by its id, so a state of another country with the
 * same code does not match.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Two zones on one country: with no state known the oldest one is charged.
function test_tax_zone_pick_oldest_zone_of_the_country()
{
	pg_assert_same(3, pg_tax_zone_pick(array('3', '9'), array(), false), 'lowest id first');
	pg_assert_same(0, pg_tax_zone_pick(array(), array(), false), 'no zone on the country');
}

// A known state picks the zone of its country that names it, even when an
// older zone lists the country too.
function test_tax_zone_pick_the_zone_that_names_the_state()
{
	pg_assert_same(9, pg_tax_zone_pick(array('3', '9'), array('9'), true), 'the zone naming the state');
	pg_assert_same(3, pg_tax_zone_pick(array('3', '9'), array('3', '9'), true), 'both name it: the oldest');
	pg_assert_same(0, pg_tax_zone_pick(array('3', '9'), array('12'), true), 'a zone naming the state but not its country');
}

// #12948: a zone lists the United States and Western Australia (WA). An
// address in Washington (WA, US) is in no zone: the state's zones are read
// by Washington's id, so Western Australia's link is not among them.
function test_tax_zone_pick_state_code_another_country_shares()
{
	pg_assert_same(0, pg_tax_zone_pick(array('7'), array(), true), 'Washington named by no zone');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$start = strpos($source, 'function get_tax_rate_for_address(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains('WHERE state_id = ?', $body, 'the state\'s zones read by its id');
	pg_assert_false(strpos($body, 'states.code = ?') !== false, 'never by the code alone');
	pg_assert_same(2, substr_count($body, 'ORDER BY'), 'both reads in the zone\'s id order');
	pg_assert_contains('pg_tax_zone_pick(', $body, 'the pick decides');
}
