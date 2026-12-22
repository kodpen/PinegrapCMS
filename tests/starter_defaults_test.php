<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Starter site defaults: neither dump ships the AddThis script (the service
 * closed in 2023, so every page made a request that only failed), the
 * Turkish dump's site title and first arrival name are Turkish, and the
 * 2026.11.0 data step empties the sharing code only where it is still one
 * of the two stock scripts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function starter_defaults_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The dump line that starts with $prefix, or ''.
function starter_defaults_dump_line($dump, $prefix)
{
	foreach (explode("\n", (string) pg_test_read_source(pg_test_starter_path($dump, 'sql.sql'))) as $line) {
		if (strpos($line, $prefix) === 0) {
			return $line;
		}
	}

	return '';
}

function test_starter_defaults_no_addthis()
{
	foreach (array('english_default', 'turkish_default') as $dump) {
		$config = starter_defaults_dump_line($dump, 'INSERT INTO `config` VALUES');

		pg_assert_true($config !== '', $dump . ': the config INSERT is found');
		pg_assert_true(strpos($config, 'addthis.com') === false, $dump . ': no addthis.com in config');
		pg_assert_true(strpos($config, 'addthis_widget') === false, $dump . ': no addthis_widget in config');
	}
}

function test_starter_defaults_turkish_title_and_arrival()
{
	$config = starter_defaults_dump_line('turkish_default', 'INSERT INTO `config` VALUES');

	pg_assert_true(strpos($config, "'https://analytics.google.com','Web Sitem'") !== false, 'the Turkish site title is Web Sitem');
	pg_assert_true(strpos($config, 'My Website') === false, 'no English site title in the Turkish dump');

	$arrival = starter_defaults_dump_line('turkish_default', 'INSERT INTO `arrival_dates` VALUES');

	pg_assert_true(strpos($arrival, "(1,'En kısa sürede','") !== false, 'the first arrival name is En kısa sürede');
	pg_assert_true(strpos($arrival, 'Bir defada') === false, 'no Bir defada arrival name');
}

function test_starter_defaults_data_step_empties_only_stock_script()
{
	$source = starter_defaults_source('includes/migrations/2026.11.0.php');

	pg_assert_true(preg_match('/^\tupgrade_2026_11_0_starter_addthis\(\); +\/\/ 11\.0\.\d+$/m', $source) === 1, 'the step is called from upgrade_to_2026_11_0()');

	$start = strpos($source, 'function upgrade_2026_11_0_starter_addthis()');
	pg_assert_true($start !== false, 'the step is defined');

	$step = substr($source, (int) $start, 2000);

	foreach (array('ra-577d4f644c7cc90c\"></script>\r\n\r\n"', 'ra-5be52cac894a13b9\"></script>\r\n"') as $tail) {
		pg_assert_true(strpos($step, $tail) !== false, 'the step names the stock script ending ' . $tail);
	}

	pg_assert_true(strpos($step, "SET social_networking_code = ''") !== false, 'the step empties the code');
	pg_assert_true(strpos($step, 'WHERE BINARY social_networking_code IN') !== false, 'only a byte-identical stock script is emptied');
	pg_assert_true(strpos($step, 'title') === false && strpos($step, 'arrival_dates') === false, 'the title and arrival names are not migrated');
}

// A starter-site install switches the general job's dispatch on with the
// index, structure and accessibility jobs; a restored backup keeps its own.
function test_starter_defaults_install_switches_jobs_on()
{
	$source = starter_defaults_source('includes/fn/install_owed.php');

	$start = strpos($source, "install_column_exists('config', 'job_dispatch_enabled')");
	pg_assert_true($start !== false, 'the installer checks job_dispatch_enabled');

	$block = substr($source, (int) strrpos(substr($source, 0, (int) $start), 'if ('), 1600);

	pg_assert_true(strpos($source, "'scheduled_checks' => \$starter,") !== false, 'only a starter site');
	pg_assert_true(strpos($block, "install_column_exists('config', 'job_dispatch')") !== false, 'the list column is checked');
	pg_assert_true(strpos($block, 'pg_search_audits_new_site_list(') !== false, 'the list comes from the pure helper');
	pg_assert_true(strpos($block, 'pg_search_audits_dispatchable()') !== false, 'filtered against the catalogue');
	pg_assert_true(strpos($block, 'job_dispatch_enabled = 1') !== false, 'the master switch goes on');
	pg_assert_true(strpos($block, "lang('Site Settings › Updates and maintenance › Scheduled jobs')") !== false, 'the step names where the switch is');
	pg_assert_true(strpos($source, "includes/fn/search_audits.php") !== false, 'the installer loads the helper module');
}

// The classic sample site starts with its base currency only (owner
// 2026-12-13): no other currency with the dump's 2021 rates.
function test_starter_defaults_classic_site_has_only_its_base_currency()
{
	$currencies = starter_defaults_dump_line('english_default', 'INSERT INTO `currencies` VALUES');

	pg_assert_same("INSERT INTO `currencies` VALUES (1,'US Dollar','USD','$',1.00000,0,1621257507,0,1621257507,1);", $currencies);
}
