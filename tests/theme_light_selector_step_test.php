<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 data step that splits the Themes panel's old light
 * block in stored designs (upgrade_2026_11_0_theme_light_selector(),
 * 11.0.32): nothing outside the database says what is done. The step runs in PHP processes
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
 * @param int   $before  the pass's second the step begins at
 * @param array|null $texts config_text, null before the step that makes it
 * @return array|null site, texts, paused, read; null when PHP cannot be started again
 */
function theme_light_selector_step_test_pass(array $site, $seconds = 0, $before = 0, $texts = null)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$site = ' . var_export($site, true) . ';
$texts = ' . var_export($texts, true) . ';
$clock = ' . (int) $before . ';
$read = 0;
class Paused extends Exception {}
function install_pass_seconds() { global $clock; return $clock; }
function install_pause_budget() { return 30; }
function install_slice_spent($since) { global $clock; return ($clock >= 30) && (($clock - $since) >= 10); }
function install_pause($text, $wait = 0) { throw new Paused($text); }
function install_note($text) {}
function install_ran($text) {}
function install_skipped($text) {}
function install_table_exists($table) { global $texts; return ($table !== "config_text") || ($texts !== null); }
function install_place($name) { global $texts; return isset($texts[$name]) ? $texts[$name] : ""; }
function install_place_keep($name, $value) { global $texts; $texts[$name] = $value; }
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
echo json_encode(array("site" => $site, "texts" => $texts, "paused" => $paused, "read" => $read));');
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

// The steps before it, or the finished rows, may use the budget up: a pass
// then still rewrites for ten seconds, not one row.
function test_theme_light_selector_step_has_a_share_of_a_spent_pass()
{
	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site(), 4, 40);

	if ($run === null) {
		return;
	}

	$left = array_sum(array_map(function ($rows) { return count(array_keys($rows, 'old', true)); }, $run['site']));

	pg_assert_same(array(true, 2), array($run['paused'], $left), 'three of the five rows are split before the pause');
}

// The end is kept in the database once config_text is there, so the passes the
// later steps ask for do not read every design again.
function test_theme_light_selector_step_reads_nothing_once_done()
{
	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site());

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['texts'], 'no table, no end kept');

	$run = theme_light_selector_step_test_pass($run['site'], 0, 0, array());
	pg_assert_same(7, $run['read'], 'so the next pass reads every row');

	$run = theme_light_selector_step_test_pass($run['site'], 0, 0, $run['texts']);
	pg_assert_same(0, $run['read'], 'and the one after it none');

	$run = theme_light_selector_step_test_pass(theme_light_selector_step_test_site(), 10, 0, array());
	pg_assert_same(array(true, array()), array($run['paused'], $run['texts']), 'a pass that pauses is not the end');
}

function test_theme_light_selector_step_keeps_no_file()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_false(strpos($source, 'upgrade_theme_light_selector.json') !== false, 'no place in data/temp');
	pg_assert_false(strpos($source, 'theme_light_selector_progress') !== false, 'nor its functions');
}
