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

require_once(__DIR__ . '/helpers/source_reader.php');

function store_regions_cleanup_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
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

// The activity log names what was deleted, not what was left typed in the
// name box when Delete was pressed (Delete skips the form's checks), and
// a save names the trimmed name it stored.
function test_store_region_screens_log_the_stored_name()
{
	foreach (array('add_country.php', 'edit_country.php', 'add_state.php', 'edit_state.php') as $file) {
		$source = store_regions_cleanup_test_source($file);

		pg_assert_true(strpos($source, "\$_POST['name']") === false, $file . ' logs the raw posted name');
	}

	foreach (array('edit_country.php', 'edit_state.php') as $file) {
		$source = store_regions_cleanup_test_source($file);
		$delete = strpos($source, 'was deleted');

		pg_assert_true($delete !== false, $file . ' logs a delete');
		pg_assert_contains("\$row['name']", substr($source, $delete, 120), $file . ' logs the stored name on delete');
	}
}
