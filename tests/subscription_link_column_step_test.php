<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step that gives subscription_events.detail room for a whole
 * confirmation link (upgrade_2026_11_0_subscription_link_room(), 11.0.462):
 * the statement for a column of the earlier width, nothing on a second run,
 * and one definition in the table's own step, in this one and in the install
 * baseline, as wide as the longest link the store keeps. The step runs in a
 * PHP process of its own.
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

// The statements of two runs on a column of the given type; '' is no column.
function subscription_link_column_test_runs($type)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$type = ' . var_export($type, true) . ';
$out = array("changes" => array(), "skipped" => 0, "notes" => 0);
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function install_column_info($table, $column) { return ($GLOBALS["type"] === "") ? false : array("Field" => $column, "Type" => $GLOBALS["type"]); }
function install_skipped($text) { $GLOBALS["out"]["skipped"]++; }
function install_note($text) { $GLOBALS["out"]["notes"]++; }
function install_modify_column($table, $column, $definition) {
	$GLOBALS["out"]["changes"][] = array($table, $column, $definition);
	$GLOBALS["type"] = strtolower(strtok($definition, " "));
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
upgrade_2026_11_0_subscription_link_room();
upgrade_2026_11_0_subscription_link_room();
echo json_encode($out);');
}

function test_subscription_link_column_step_widens_once()
{
	$changed = subscription_link_column_test_runs('varchar(255)');

	if ($changed === null) {
		return;
	}

	pg_assert_same(array('changes' => array(array('subscription_events', 'detail', "VARCHAR(2048) NOT NULL DEFAULT ''")), 'skipped' => 1, 'notes' => 2), $changed, 'the first run widens, the second has nothing to do');
	pg_assert_same(array('changes' => array(), 'skipped' => 2, 'notes' => 2), subscription_link_column_test_runs('varchar(2048)'), 'a table created with the width is left as it is');
	pg_assert_same(array('changes' => array(), 'skipped' => 2, 'notes' => 2), subscription_link_column_test_runs(''), 'no column, no statement');
}

function test_subscription_link_column_has_one_width_everywhere()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$width = (string) pg_subscription_confirm_link_limit();

	pg_assert_same(1, preg_match('/CREATE TABLE subscription_events \((.*?)ENGINE=/s', $source, $created));
	pg_assert_same(1, preg_match('/^\s*detail\s+VARCHAR\((\d+)\) NOT NULL DEFAULT \'\',$/m', $created[1], $in_step));
	pg_assert_same($width, $in_step[1], 'the step that creates the table');

	pg_assert_same(1, preg_match('/CREATE TABLE `subscription_events` \((.*?)ENGINE=/s', $baseline, $new_site));
	pg_assert_same(1, preg_match('/^\s*`detail` varchar\((\d+)\) NOT NULL DEFAULT \'\',$/m', $new_site[1], $in_baseline));
	pg_assert_same($width, $in_baseline[1], 'the install baseline');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_subscription_link_room\(\);\s+\/\/ 11\.0\.462$/m', $source), 'called once, its label beside the call');
}
