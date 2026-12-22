<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP's zone rate of an account (includes/erp/products.php):
 * it answers as the checkout does for the same address (owner, poll 29). A
 * state that no zone names takes the zone that covers the whole country
 * where there is one, and no tax where there is none.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');

// A country is drawn by state only while no zone covers the whole country.
function test_erp_zone_drawn_by_state()
{
	pg_assert_true(erp_zone_drawn_by_state(4, 0), 'state links, no whole-country zone');
	pg_assert_false(erp_zone_drawn_by_state(4, 1), 'a whole-country zone');
	pg_assert_false(erp_zone_drawn_by_state(0, 0), 'no state links');
	pg_assert_false(erp_zone_drawn_by_state(0, 2), 'whole-country zones only');
}

// A known state always goes to the checkout's lookup: the zone naming it,
// else the whole-country zone, else none (0).
function test_erp_account_rate_known_state_goes_to_the_lookup()
{
	pg_assert_same('lookup', erp_account_zone_rate_source('US', 'NY', 'NY', true, 'US'), 'drawn by state, no whole zone');
	pg_assert_same('lookup', erp_account_zone_rate_source('TR', 'İzmir', '35', false, 'TR'), 'a whole-country zone');
}

// No state the site knows: with a whole-country zone the lookup takes it;
// drawn by state only, the store's rate at home with no state, else none.
function test_erp_account_rate_without_a_known_state()
{
	pg_assert_same('lookup', erp_account_zone_rate_source('TR', '', '', false, 'TR'), 'whole-country zone, no state');
	pg_assert_same('lookup', erp_account_zone_rate_source('DE', 'Bayern', '', false, 'TR'), 'abroad, an unknown state, a whole zone or none');
	pg_assert_same('store', erp_account_zone_rate_source('US', '', '', true, 'US'), 'home, no state, drawn by state');
	pg_assert_same('none', erp_account_zone_rate_source('US', 'Nowhere', '', true, 'US'), 'home, an unknown state, drawn by state');
	pg_assert_same('none', erp_account_zone_rate_source('US', '', '', true, 'TR'), 'abroad, no state, drawn by state');
}

// The state is handed to the lookup whenever the site knows it, so a state
// no zone names reaches the whole-country zone, and the drawn-by-state read
// counts the zones that cover the whole country.
function test_erp_readers_answer_as_the_checkout()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
	$start = strpos($source, 'function erp_zone_state(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains('erp_state_code($state, $country)', $body, 'any state the site knows');
	pg_assert_false(strpos($body, 'tax_zones_states_xref') !== false, 'not only a state a zone names');

	$start = strpos($source, 'function erp_country_has_state_zones(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains('NOT EXISTS', $body, 'the zones that cover the whole country');
	pg_assert_contains('erp_zone_drawn_by_state(', $body, 'decided by the pure function');
}
