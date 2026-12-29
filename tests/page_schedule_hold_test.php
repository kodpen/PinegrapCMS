<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the general job's page schedule (pg_page_schedule_run(),
 * includes/fn/page_schedule.php) leaves a draft that an open experiment or a
 * release bundle holds where it is. The pass runs in a namespace whose
 * database and page functions are the stand-ins below.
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

function _page_schedule_hold_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;

	eval('namespace PgTestScheduleHold;
		const PG_PAGE_SCHEDULE_BATCH = 100;
		class db { public static $con; }
		class Calls { public static $row = array(); public static $hold = ""; public static $said = array(); public static $sql = array(); public static $moved = array(); }
		function pg_page_schedule_ready() { return true; }
		function pg_page_draft_ready() { return true; }
		function pg_designer_not_binned_sql() { return ""; }
		function pg_page_visual_design_sql() { return "1 = 1"; }
		function pg_audit_as_job() { return false; }
		function pg_audit_fetch() { return array(); }
		function pg_audit_record() {}
		function pg_page_is_draft($folder) { return (int) $folder === 9; }
		function db_items($sql) { return (strpos($sql, "publish_at AS due") !== false && strpos($sql, "unpublish_at") === false) ? array(Calls::$row) : array(); }
		function db($sql) { Calls::$sql[] = $sql; }
		function mysqli_affected_rows() { return 1; }
		function pg_page_draft_move($id, $on) { Calls::$moved[] = array($id, $on); return empty(Calls::$said["refusal"]); }
		function pg_page_draft_folder_said($id, $name) { return Calls::$said + array("refusal" => "", "note" => ""); }
		function pg_proto_approval_hold() { return null; }
		function pg_experiment_variant_hold_message($id, $name) { return Calls::$hold; }
		function pg_page_cache_bump() {}
		function function_exists($name) { return true; }
		' . pg_test_function_source('pg_page_schedule_run'));
}

function _page_schedule_hold_run($hold, $said = array())
{
	_page_schedule_hold_load();

	\PgTestScheduleHold\Calls::$row = array('page_id' => '12', 'page_name' => 'about', 'page_folder' => '9', 'page_home' => 'no', 'due' => '1000');
	\PgTestScheduleHold\Calls::$hold = $hold;
	\PgTestScheduleHold\Calls::$said = $said;
	\PgTestScheduleHold\Calls::$sql = array();
	\PgTestScheduleHold\Calls::$moved = array();

	return \PgTestScheduleHold\pg_page_schedule_run(2000);
}

// The draft of an open release bundle, or an experiment's variant, stays a
// draft at its own time and the reason comes back for the Site Log.
function test_page_schedule_leaves_a_held_draft_off_the_site()
{
	$out = _page_schedule_hold_run('The page "about" waits in the bundle "Spring".');

	pg_assert_same(array(), \PgTestScheduleHold\Calls::$moved, 'not moved');
	pg_assert_same(array(), $out['published']);
	pg_assert_same(array('The page "about" waits in the bundle "Spring".'), $out['kept']);
	pg_assert_same(1, count(\PgTestScheduleHold\Calls::$sql), 'its time is spent');
}

function test_page_schedule_publishes_a_draft_nothing_holds()
{
	$out = _page_schedule_hold_run('');

	pg_assert_same(array(array(12, false)), \PgTestScheduleHold\Calls::$moved);
	pg_assert_same(array('about'), $out['published']);
	pg_assert_same(array(), $out['kept']);
}

// A draft whose folder a person has to choose stays a draft and the reason is
// logged; one that goes to the top folder is published and that is logged.
function test_page_schedule_says_a_folder_that_is_gone()
{
	$out = _page_schedule_hold_run('', array('refusal' => 'Choose a folder.'));

	pg_assert_same(array(), $out['published']);
	pg_assert_same(array(), $out['held'], 'not said to wait for an approval');
	pg_assert_same(array('Choose a folder.'), $out['kept']);

	$out = _page_schedule_hold_run('', array('note' => 'It goes to the folder "Site".'));

	pg_assert_same(array('about'), $out['published']);
	pg_assert_same(array('It goes to the folder "Site".'), $out['kept']);
}

// The job writes the reason to the Site Log.
function test_page_schedule_job_logs_a_held_draft()
{
	pg_assert_contains("\$page_schedule['kept']", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php'));
}
