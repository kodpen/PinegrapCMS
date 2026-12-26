<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the place a data step keeps in the database and for when its
 * walk ends a pass (install_place(), install_place_keep(),
 * install_slice_spent() in includes/migrations/runner.php), on a
 * config_text kept in memory in a PHP process of its own.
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

/** @return mixed what $code echoes as JSON, the runner loaded */
function migration_place_test_run($code)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
$table = true;
$rows = array();
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function e($text) { return addslashes($text); }
function db_value($sql) {
	global $table, $rows;
	if (strpos($sql, "information_schema") !== false) { return $table ? "1" : "0"; }
	return preg_match("/name = \'(\w+)\'/", $sql, $m) && isset($rows[$m[1]]) ? $rows[$m[1]] : null;
}
function db($sql) {
	global $rows;
	if (!preg_match("/^INSERT INTO config_text .*VALUES \(\'(\w+)\', \'(.*)\'\) ON DUPLICATE KEY UPDATE/", $sql, $m)) { throw new Exception($sql); }
	$rows[$m[1]] = stripslashes($m[2]);
	return true;
}
require $pg_dir . "/includes/migrations/runner.php";
' . $code);
}

function test_migration_place_is_a_row_of_the_database()
{
	$run = migration_place_test_run('
$said = array(install_place("walk"));
install_place_keep("walk", "{\"last\":7}");
$said[] = install_place("walk");
$rows = array();
$said[] = install_place("walk");
$table = false;
$said[] = install_place("walk");
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', '{"last":7}', '', ''), $run, 'none, the one kept, none once the rows are another database\'s, none without the table');
}

function test_migration_walk_has_ten_seconds_of_its_own()
{
	$run = migration_place_test_run('
$said = array();
foreach (array(array(5, 0), array(29, 0), array(31, 0), array(45, 40), array(51, 40)) as $case) {
	$GLOBALS["install_runner"]["pass_started"] = microtime(true) - $case[0];
	$said[] = install_slice_spent($case[1]);
}
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, false, true, false, true), $run, 'the budget spent, and ten seconds since the walk began');
}
