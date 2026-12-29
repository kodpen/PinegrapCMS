<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units a new site starts with follow the country chosen at the
 * installation: pounds and inches in the United States and Liberia,
 * kilograms and centimetres everywhere else. A restored backup and a running
 * site that is updated keep the units they have.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_install_units_only_two_countries_start_in_pounds()
{
	$pounds = array();

	foreach (array_keys(pg_install_seed_country_names()) as $code) {
		if (!pg_install_metric_country($code)) {
			$pounds[] = $code;
		}
	}

	sort($pounds);
	pg_assert_same(array('LR', 'US'), $pounds, 'every other country of the installer starts in kilograms');
	pg_assert_true(pg_install_metric_country(''), 'no country is not one of the two');
}

// Runs the last steps an installation owes, for the country and language
// given, on a site whose Units choice is $units; $older: its state was begun
// with a package that did not know the units step. Returns the units after
// it and the line the screen shows.
function install_units_test_run($language, $country, $units, $older = false)
{
	return pg_test_php_run(strtr(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$units = __UNITS__;
class db { public static $con = null; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function install_column_exists($table, $column) { return ($table === 'config') && ($column === 'ecommerce_metric_units'); }
function db($sql) {
	global $units;
	if (preg_match('/^UPDATE config SET ecommerce_metric_units = ([01])$/', $sql, $found)) { $units = (int) $found[1]; }
	return true;
}
require $pg_dir . '/includes/fn/install_first_day.php';
require $pg_dir . '/includes/fn/install_owed.php';
$owed = pg_install_owed_new(__LANGUAGE__, array(), 1, false, null);
$owed['chosen_language'] = __LANGUAGE__;
$owed['country'] = pg_install_owed_country($owed, __COUNTRY__);
if (__OLDER__) { unset($owed['metric_units']); }
$line = null;
foreach (array_intersect(pg_install_owed_pending($owed), array('metric_units')) as $key) {
	$step = pg_install_owed_step($key, $owed);
	$line = $step['line'];
}
echo json_encode(array('units' => $units, 'line' => $line));
PHP
	, array(
		'__UNITS__' => (int) $units,
		'__LANGUAGE__' => var_export($language, true),
		'__COUNTRY__' => var_export($country, true),
		'__OLDER__' => $older ? 'true' : 'false',
	)));
}

function test_install_units_follow_the_country_of_a_new_site()
{
	$cases = array(
		'the United States' => array('en', 'US', 0),
		'the United States in Spanish' => array('es', 'US', 0),
		'Liberia' => array('en', 'LR', 0),
		'English without a country, whose home is the United States' => array('en', '', 0),
		'Germany' => array('de', 'DE', 1),
		'Germany in English' => array('en', 'DE', 1),
		'the United Kingdom' => array('en', 'GB', 1),
		'Turkish without a country' => array('tr', '', 1),
	);

	foreach ($cases as $name => $case) {
		// From either value, so what the loaded rows say does not matter.
		foreach (array(0, 1) as $before) {
			$result = install_units_test_run($case[0], $case[1], $before);

			if ($result === null) {
				return;
			}

			pg_assert_same($case[2], isset($result['units']) ? $result['units'] : $result, $name);
			pg_assert_same($case[2] ? 'Weights and sizes are in kilograms and centimetres' : 'Weights and sizes are in pounds and inches', $result['line'][0], $name . ': the screen says it');
		}
	}
}

function test_install_units_of_a_running_site_stay()
{
	foreach (array('US', 'DE') as $country) {
		foreach (array(0, 1) as $units) {
			// Updated while the state of its installation, begun with an older package, still waits.
			$updated = install_units_test_run('en', $country, $units, true);

			if ($updated === null) {
				return;
			}

			pg_assert_same(array('units' => $units, 'line' => null), $updated, $country . ': an update leaves the units');
			pg_assert_same(array('units' => $units, 'line' => null), install_units_test_run('', $country, $units), $country . ': a restored backup keeps its own');
		}
	}

	// The upgrade itself only adds the column, whose default is pounds and inches.
	$migration = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, preg_match('/function upgrade_2026_11_0_metric_units\(\) \{(.*?)\n\}/s', $migration, $found), 'the step of the upgrade');
	pg_assert_contains("install_add_column('config', 'ecommerce_metric_units', \"TINYINT(1) UNSIGNED NOT NULL DEFAULT 0\")", $found[1]);
	pg_assert_false(stripos($found[1], 'UPDATE') !== false, 'it writes no value');

	$done = pg_install_owed_new('en', array(), 1, true, null);
	$done['done'] = array('metric_units');
	pg_assert_false(in_array('metric_units', pg_install_owed_pending($done), true), 'never twice: units changed in Site Settings stay');
}
