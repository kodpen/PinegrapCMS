<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a country or state delete takes beside the zones
 * (includes/fn/store_regions.php) and for the activity log lines of the
 * country and state screens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function store_regions_cleanup_test_source($relative)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
}

// The source of one top-level function, up to the next one.
function store_regions_cleanup_test_body($relative, $name)
{
	$source = store_regions_cleanup_test_source($relative);
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// A deleted country leaves its market: the row would keep a market that
// sold only to it looking set up, and count a country nobody can pick.
function test_store_country_delete_takes_its_market_place()
{
	$body = store_regions_cleanup_test_body('includes/fn/store_regions.php', 'pg_store_country_delete');

	pg_assert_contains("pg_schema_has('market_countries')", $body, 'only where the markets upgrade ran');
	pg_assert_contains('DELETE FROM market_countries WHERE country_id = ?', $body);
}
