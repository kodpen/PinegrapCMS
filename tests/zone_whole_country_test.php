<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the update's notice of the zones that now cover a whole country
 * (owner, poll 29; pg_zone_whole_country_rows() and its lines in
 * includes/fn/store_zones.php, step 11.0.301).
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

// The finder keeps a zone and country only when the zone lists none of that
// country's states.
function test_zone_whole_country_rows()
{
	$rows = array(
		array('kind' => 'tax', 'zone_id' => '1', 'zone_name' => 'Türkiye', 'country_name' => 'Turkey', 'country_code' => 'TR', 'named' => '0'),
		array('kind' => 'tax', 'zone_id' => '2', 'zone_name' => 'California', 'country_name' => 'United States', 'country_code' => 'US', 'named' => '1'),
		array('kind' => 'shipping', 'zone_id' => '5', 'zone_name' => 'Domestic', 'country_name' => 'Turkey', 'country_code' => 'TR', 'named' => '0'),
	);

	$whole = pg_zone_whole_country_rows($rows);

	pg_assert_same(2, count($whole), 'the two zones with no state named');
	pg_assert_same(array('1', '5'), array_column($whole, 'zone_id'), 'in their order');
	pg_assert_same(array(), pg_zone_whole_country_rows(array($rows[1])), 'a site with no such zone: nothing to tell');
	pg_assert_same(array(), pg_zone_whole_country_rows(array()), 'no zone at all');
}

// Each line names the kind, the zone and the country.
function test_zone_whole_country_line()
{
	$line = pg_zone_whole_country_line(array('kind' => 'shipping', 'zone_name' => 'Domestic', 'country_name' => 'Germany', 'country_code' => 'DE'));

	pg_assert_contains('Shipping zone Domestic: ', $line, 'a shipping zone');
	pg_assert_contains('Tax zone EU: ', pg_zone_whole_country_line(array('kind' => 'tax', 'zone_name' => 'EU', 'country_name' => 'Germany', 'country_code' => 'DE')), 'a tax zone');
}

// The step tells once: the claim comes before the read, and only a country
// with states is read.
function test_zone_whole_country_step_tells_once()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/store_zones.php');
	$start = strpos($source, 'function pg_zone_whole_country_notice_run(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_true(strpos($body, "pg_config_text_claim('zones_whole_country_told'") < strpos($body, 'pg_zone_whole_country_read()'), 'claimed before it is read');
	pg_assert_contains("'action'      => 'zone_whole_country'", $body, 'the bell line');
	pg_assert_contains('pg_zone_whole_country_mail(', $body, 'the mail');
	pg_assert_contains('log_activity(', $body, 'the Site Log line');

	$read = substr($source, strpos($source, 'function pg_zone_whole_country_read('));
	pg_assert_contains('WHERE EXISTS (SELECT 1 FROM states s2 WHERE s2.country_id = c.id)', $read, 'only a country with states');

	$migration = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains("upgrade_2026_11_0_zones_whole_country();     // 11.0.301", $migration, 'the step is called');
}

// A new installation from a starter site is told nothing; a restored backup
// (no starter language) and a running site are.
function test_zone_whole_country_new_site()
{
	pg_assert_true(pg_zone_whole_country_new_site(array('phase' => 'upgrade', 'owed' => array('language' => 'tr'))), 'a starter installation');
	pg_assert_false(pg_zone_whole_country_new_site(array('phase' => 'upgrade', 'owed' => array('language' => ''))), 'a restored backup');
	pg_assert_false(pg_zone_whole_country_new_site(null), 'a running site, no installation state');
	pg_assert_false(pg_zone_whole_country_new_site(array('phase' => 'done', 'owed' => array('language' => 'tr'))), 'an installation already done');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/store_zones.php');
	$start = strpos($source, 'function pg_zone_whole_country_notice_run(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_true(strpos($body, '|| $new_site)') > strpos($body, "pg_config_text_claim('zones_whole_country_told'"), 'the new site takes the mark, then stops');
}
