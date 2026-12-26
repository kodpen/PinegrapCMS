<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 data step that splits the Themes panel's old light
 * block in stored designs (upgrade_2026_11_0_theme_light_selector(),
 * 11.0.32): the rows alone say what is done. The step runs in PHP processes
 * of its own on rows kept in memory: whole, pass by pass, and again after the
 * rows were put back. The split itself is tested in
 * designer_theme_vars_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * One pass of the step on rows in memory: "old" is rewritten to "new",
 * "other" is left.
 *
 * @param array $site    table => id => text
 * @param int   $seconds what reading one row takes; the budget is 30
 * @return array|null site, paused, read; null when PHP cannot be started again
 */
function theme_light_selector_step_test_pass(array $site, $seconds = 0)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$site = ' . var_export($site, true) . ';
$clock = 0;
$read = 0;
class Paused extends Exception {}
function install_pass_seconds() { global $clock; return $clock; }
function install_pause_budget() { return 30; }
function install_pause($text, $wait = 0) { throw new Paused($text); }
function install_note($text) {}
function install_ran($text) {}
function install_skipped($text) {}
function install_table_exists($table) { return true; }
function install_column_exists($table, $column) { return $table !== "files"; }
function e($text) { return $text; }
function split_text($text) { return ($text === "old") ? "new" : $text; }
function pg_theme_vars_upgrade_assets_json($text) { return split_text($text); }
function pg_theme_vars_upgrade_template_json($text) { return split_text($text); }
function db_item($sql) {
	global $site, $clock, $read;
	preg_match("/FROM `(\w+)`/", $sql, $table);
	preg_match("/> \'(\d+)\'/", $sql, $after);
	foreach ($site[$table[1]] as $id => $text) {
		if ($id > (int) $after[1]) { $clock += ' . (int) $seconds . '; $read++; return array("id" => $id, "value" => $text); }
	}
	return array();
}
function db($sql) {
	global $site;
	preg_match("/UPDATE `(\w+)` SET `\w+` = \'(\w+)\' WHERE `\w+` = \'(\d+)\'/", $sql, $match);
	$site[$match[1]][(int) $match[3]] = $match[2];
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
$paused = false;
try { upgrade_2026_11_0_theme_light_selector(); } catch (Paused $e) { $paused = true; }
echo json_encode(array("site" => $site, "paused" => $paused, "read" => $read));');
}

function theme_light_selector_step_test_site($old = 'old')
{
	return array(
		'style'           => array(1 => $old, 2 => 'other', 5 => $old, 6 => $old),
		'page'            => array(3 => $old, 4 => 'other'),
		'design_template' => array(7 => $old),
	);
}

function test_theme_light_selector_step_goes_on_after_a_pause()
{
	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site(), 10);

	if ($run === null) {
		return;
	}

	$passes = 1;

	while (!empty($run['paused']) && ($passes < 20)) {
		$run = theme_light_selector_step_test_pass($run['site'], 10);
		$passes++;
	}

	pg_assert_same(theme_light_selector_step_test_site('new'), isset($run['site']) ? $run['site'] : $run, 'every row is split');
	pg_assert_true(($passes > 1) && ($passes < 20), 'over several passes');
}

// A pass pauses, the dump comes back, and the upgrade starts again at once.
function test_theme_light_selector_step_leaves_no_row_out_of_a_restored_database()
{
	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site(), 10);

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['paused'], 'the first run pauses');

	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site());

	pg_assert_same(theme_light_selector_step_test_site('new'), $run['site'], 'every row of the restored database is split');
}

// Rows that are right already are read, and reading alone asks for no pass:
// otherwise a site whose rows take longer than the budget never ends.
function test_theme_light_selector_step_never_pauses_with_nothing_split()
{
	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site('new'), 40);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, 7), array($run['paused'], $run['read']), 'every row read in one pass');
}

function test_theme_light_selector_step_keeps_no_file()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_false(strpos($source, 'upgrade_theme_light_selector.json') !== false, 'no place in data/temp');
	pg_assert_false(strpos($source, 'theme_light_selector_progress') !== false, 'nor its functions');
}
