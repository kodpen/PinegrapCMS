<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mark of the e-mail campaign profiles' conversion to flows
 * (includes/fn/campaign_profile_switch.php): kept in config_text, written
 * again for a database restored from before the update, taken over from an
 * earlier beta's file only where the database shows the conversion ran. The
 * step's part runs on tables kept in memory in a PHP process of its own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

/**
 * What $code echoes as JSON. $profiles (id => enabled), $flows (profile id =>
 * flow id), $rows (config_text) and $bell are the database; file_state()
 * writes an earlier beta's file, state() reads what is kept, mark() runs the
 * step's part and tells whether it marked.
 */
function campaign_profile_switch_mark_test_run($code)
{
	return pg_test_php_run('
$root = sys_get_temp_dir() . "/pg_mark_" . getmypid();
mkdir($root . "/data", 0777, true);
define("PG_FUNCTIONS_DIR", $root);
define("DB_DATABASE", "site");
define("DB_HOST", "localhost");
$profiles = array(1 => 1, 2 => 1, 3 => 0);
$flows = array();
$rows = array();
$bell = 0;
$saved = 500;
$actions = array();
function e($text) { return addslashes($text); }
function escape_like($text) { return str_replace(array("\\\\", "%", "_"), array("\\\\\\\\", "\\\\%", "\\\\_"), $text); }
function pg_schema_has($table) { return $table === "config_text"; }
function db_value($sql) {
	global $bell, $profiles;
	if (strpos($sql, "FROM notifications") !== false) { return $bell; }
	if (strpos($sql, "MAX(id)") !== false) { return $profiles ? max(array_keys($profiles)) : 0; }
	return count($profiles);
}
function db_items($sql) {
	global $profiles, $flows, $rows, $saved, $actions;
	$out = array();
	if (strpos($sql, "FROM config_text") !== false) {
		foreach ($rows as $name => $value) { $out[] = array("name" => $name, "value" => $value); }
	} elseif (strpos($sql, "FROM ws_flows") !== false) {
		foreach ($flows as $head => $id) {
			$out[] = array("id" => $id, "version_id" => 1, "draft" => json_encode(array("nodes" => array(array("kind" => "event", "config" => array("profile_id" => $head))))));
		}
	} else {
		foreach ($profiles as $id => $on) { $out[] = array("id" => $id, "enabled" => $on, "last_modified_timestamp" => $saved, "action" => $actions[$id] ?? "order_shipped", "action_item_id" => 0); }
	}
	return $out;
}
function db($sql) {
	global $rows;
	preg_match_all("/\(\'(\w+)\', \'((?:[^\'\\\\\\\\]|\\\\\\\\.)*)\'\)/s", $sql, $found, PREG_SET_ORDER);
	foreach ($found as $row) { $rows[$row[1]] = stripslashes($row[2]); }
	return true;
}
mkdir($root . "/includes/fn", 0777, true);
copy($pg_dir . "/includes/fn/campaign_profile_flow.php", $root . "/includes/fn/campaign_profile_flow.php");
require $pg_dir . "/includes/fn/campaign_profile_switch.php";
function file_state($state) { file_put_contents(pg_profile_flow_switch_file(), pg_profile_flow_switch_guard() . json_encode($state)); }
function state() { return pg_profile_flow_switch_state(); }
function more() { return pg_profile_flow_switch_mark_learned(3000)["marked"]; }
function mark() { return pg_profile_flow_switch_mark(2000)["marked"]; }
$done = array("status" => "done", "done_at" => 1500, "switched" => array(1 => 11, 2 => 12, 3 => 13), "report" => array("plan" => array())) + pg_profile_flow_switch_due(3, 1000);
$finish = function () use (&$profiles, &$flows, &$done) { $flows = $done["switched"]; $profiles = array(1 => 0, 2 => 0, 3 => 0); pg_profile_flow_switch_write($done); };
' . $code . '
foreach (glob($root . "/data/*") as $left) { unlink($left); }
unlink($root . "/includes/fn/campaign_profile_flow.php");
rmdir($root . "/includes/fn");
rmdir($root . "/includes");
rmdir($root . "/data");
rmdir($root);');
}

function test_campaign_profile_switch_mark_is_in_the_database()
{
	$run = campaign_profile_switch_mark_test_run('
$said = array(mark(), $rows ? state()["status"] : null, $rows ? state()["ceiling"] : null, glob($root . "/data/*"), mark());
$finish();
$said[] = mark();
$said[] = state()["status"];
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 'due', 3, array(), false, false, 'done'), $run, 'marked once, no file, a run of the steps again leaves it, a finished one too');
}

// The dump from before the update: no row, no flow, the profiles on again.
function test_campaign_profile_switch_mark_after_a_restore()
{
	$run = campaign_profile_switch_mark_test_run('
$said = array();
foreach (array("none", "file") as $case) {
	$finish();
	if ($case === "file") { file_state($done); }
	$rows = array(); $flows = array(); $profiles = array(1 => 1, 2 => 1, 3 => 0);
	$said[] = array(mark(), state()["status"] ?? null, state()["switched"] ?? null, mark());
}
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	$marked = array(true, 'due', array(), false);
	pg_assert_same(array($marked, $marked), $run, 'marked again, with an earlier beta\'s file saying "done" too');
}

// An earlier beta's dump from the middle, its file from the end; and a dump
// of before the update loaded over the finished site, whose flows stay.
function test_campaign_profile_switch_mark_keeps_the_flows_made()
{
	$run = campaign_profile_switch_mark_test_run('
file_state($done);
$flows = array(3 => 13);
$said = array(array(mark(), state()["status"] ?? null, state()["switched"] ?? null));
$finish();
$profiles = array(1 => 1, 2 => 1, 3 => 0);
$said[] = array(mark(), state()["status"], state()["switched"]);
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 'due', array(3 => 13)), $run[0], 'from the middle: the flow made is kept as made');
	pg_assert_same(array(true, 'due', array(1 => 11, 2 => 12, 3 => 13)), $run[1], 'over the finished site: every flow is kept, the profiles wait to be turned off');
}

// The file is taken over, report and all, only where the flows are there.
function test_campaign_profile_switch_mark_takes_over_a_file_that_fits()
{
	$run = campaign_profile_switch_mark_test_run('
file_state($done);
$flows = $done["switched"]; $profiles = array(1 => 0, 2 => 0, 3 => 0);
$said = array(array(mark(), state() == $done));
$rows = array(); $flows = array(1 => 11);
file_state(array("status" => "running", "switched" => array(1 => 11)) + pg_profile_flow_switch_due(3, 1000));
$said[] = array(mark(), state()["status"]);
$rows = array(); unlink(pg_profile_flow_switch_file());
$said[] = array(mark(), state());
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(false, true), $run[0], 'a finished one');
	pg_assert_same(array(false, 'running'), $run[1], 'one under way goes on');
	pg_assert_same(array(false, null), $run[2], 'a flow, no row and no file: nothing is opened');
}

function test_campaign_profile_switch_mark_what_the_database_shows()
{
	$off = array(1 => array('enabled' => 0, 'last_modified_timestamp' => 500));
	$on = array(1 => array('enabled' => 1, 'last_modified_timestamp' => 500));
	$saved = array(1 => array('enabled' => 1, 'last_modified_timestamp' => 1600));
	$done = array('status' => 'done', 'done_at' => 1500, 'switched' => array(1 => 11)) + pg_profile_flow_switch_due(3, 1000);
	$none = array('switched' => array()) + $done;

	pg_assert_false(pg_profile_flow_switch_came_back($done, array(1 => 11), $off));
	pg_assert_false(pg_profile_flow_switch_came_back($done, array(1 => 11), array()), 'its profile was deleted');
	pg_assert_true(pg_profile_flow_switch_came_back($done, array(1 => 11), $on), 'on again as it was');
	pg_assert_false(pg_profile_flow_switch_came_back($done, array(1 => 11), $saved), 'turned on by a save since');
	pg_assert_true(pg_profile_flow_switch_came_back($done, array(1 => 12), $off), 'another flow');
	pg_assert_false(pg_profile_flow_switch_came_back(array('status' => 'running') + $done, array(1 => 11), $on), 'the next tick turns it off');

	pg_assert_true(pg_profile_flow_switch_shown($done, array(1 => 11), $off, false));
	pg_assert_false(pg_profile_flow_switch_shown($done, array(), $on, true), 'its flow is not there');
	pg_assert_false(pg_profile_flow_switch_shown($none, array(), $on, false), 'nothing shows it');
	pg_assert_true(pg_profile_flow_switch_shown($none, array(), $on, true), 'no flow made, its bell line is there');
	pg_assert_false(pg_profile_flow_switch_shown(pg_profile_flow_switch_due(3, 1000), array(), $on, false), 'due, never run');
	pg_assert_true(pg_profile_flow_switch_shown(array('status' => 'running') + $none, array(1 => 11), $off, false), 'a tick cut before it wrote the file');
}

// A report longer than a row goes on in the next ones; what a longer state
// left behind is not read, a part missing is no state.
function test_campaign_profile_switch_mark_rows()
{
	$long = array('status' => 'done', 'report' => array('profiles' => array(1 => array('name' => str_repeat('Şükran’ın ', 40))))) + pg_profile_flow_switch_due(9, 1000);
	$rows = pg_profile_flow_switch_rows($long, 500);

	pg_assert_true(count($rows) > 2);
	pg_assert_same($long, pg_profile_flow_switch_from_rows($rows));

	$short = pg_profile_flow_switch_due(9, 1000);
	pg_assert_same($short, pg_profile_flow_switch_from_rows(pg_profile_flow_switch_rows($short) + $rows), 'the rows behind are left over');
	unset($rows['campaign_profile_flows_2']);
	pg_assert_same(null, pg_profile_flow_switch_from_rows($rows));
	pg_assert_same(null, pg_profile_flow_switch_from_rows(array()));
}

// The step after the converter learned more actions: once, and only where a
// profile of one of them is left.
function test_campaign_profile_switch_mark_learned_once()
{
	$run = campaign_profile_switch_mark_test_run('
$said = array();
$profiles[4] = 1;
$finish();
$profiles[4] = 1;
$said["nothing of them left"] = more();
$actions[4] = "order_abandoned";
$said["one left"] = more();
$state = state();
$said["state"] = array($state["status"], $state["ceiling"], $state["switched"], $state["before"], $state["report"]);
$said["due already"] = more();
pg_profile_flow_switch_write(array("status" => "done", "knows" => PG_PROFILE_FLOW_KNOWS) + $state);
$said["done since"] = more();
$rows = array();
$said["no state"] = array(more(), state()["switched"]);
$profiles = array(); $flows = array(); $rows = array();
$said["no profile"] = more();
echo json_encode($said);');

	if ($run === null) {
		return;
	}

	$flows = array('1' => 11, '2' => 12, '3' => 13);
	pg_assert_same(array('nothing of them left' => false, 'one left' => true, 'state' => array('due', 4, $flows, 3, null), 'due already' => false,
		'done since' => false, 'no state' => array(true, $flows), 'no profile' => false), $run);
}

function test_campaign_profile_switch_mark_wired()
{
	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	$step = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(0, substr_count($job, 'pg_profile_flow_switch_file('), 'the general job asks the state, not the file');
	pg_assert_same(1, substr_count($job, 'pg_profile_flow_switch_tick('));
	pg_assert_same(1, substr_count($step, 'pg_profile_flow_switch_mark_learned(time())'));
	pg_assert_true(strpos($step, "\tupgrade_2026_11_0_campaign_profile_flows();") < strpos($step, "\tupgrade_2026_11_0_campaign_profile_flows_more();"), 'after the first mark, which a site of an older release is due by');
	pg_assert_true(strpos($step, "pg_schema_forget('config_text');") < strpos($step, 'pg_profile_flow_switch_mark(time())'), 'the table made in the same run is seen');
}
