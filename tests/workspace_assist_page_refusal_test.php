<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a flow's assistant job is told when read_record is refused for a page
 * (ws_assist_refused_told(), includes/workspace/assist_design.php): it is led
 * to read_page where that tool would read the page, by the job's own gate,
 * and every other refusal keeps its words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
require_once(__DIR__ . '/helpers/function_text.php');

// The job's own code: its tool, its gate and the page tools. The actor, the
// record, the site and the page tools' own work are answered here.
function workspace_assist_page_refusal_test_load()
{
	if (function_exists('PgTestPageRefusal\\ws_assist_tool_run')) {
		return;
	}

	$own = '
		class S { public static $job = array(), $log = array(), $told = array(), $site = array(), $designer = true, $review = 0, $keeper = false, $hidden = array(); }

		function ws_change_types() { return array("page" => array("tag" => "page"), "product" => array("tag" => "product")); }
		function ws_record_kinds() { return array("page" => array(), "product" => array()); }
		function ws_assist_job($id) { return S::$job; }
		function ws_assist_job_settings($job) { return \\ws_step_assist_normalize(json_decode($job["config"], true)); }
		function ws_assist_site_settings() { return \\ws_assist_site_normalize(S::$site); }
		function ws_assist_log($id, $kind, $values = array()) { S::$log[] = array($kind, $values); }
		function ws_assist_told_keep() {}
		function ws_ai_answer_place() { return array(); }
		function ws_assist_reads_of() { return array(); }
		function ws_assist_memory_note() {}
		function ws_assist_agents_kind() { return ""; }
		function ws_assist_record_ref($actor, $type, $id) { return in_array($id, S::$hidden, true) ? null : array("label" => "Record"); }
		function ws_assist_scope_reaches($scope, $type, $action, $id) { return empty($scope["page_design"]) || ($id !== 9); }
		function ws_ai_viewer($id) { return array("id" => 1, "role" => 1); }
		function ws_ai_readable_types($actor) { return array("page" => "", "product" => ""); }
		function ws_change_allowed() { return true; }
		function ws_outside_words_mark() {}
		function ws_outside_words_read() { return false; }
		function ws_design_ai() { return true; }
		function pg_design_ai_user_may($actor) { return S::$designer; }
		function pg_design_ai_tools_allowed($row, $actor) { return S::$designer; }

		function ws_keeper_job_is($job) { return S::$keeper; }
		function ws_keeper_call_refused() { return ""; }
		function ws_keeper_job_duty() { return null; }
		function ws_keeper_gate_allows($duty, $type, $action, $fields, $area = null) { return ($area === "page_design") ? "propose" : "off"; }
		function ws_keeper_gate_level($allowed, $level) { return ($allowed === "off") ? "off" : $level; }
		function ws_keeper_tell_not_done($job, $type, $action, $id) { S::$told[] = array($type, $action, $id); }

		function db_value($sql) { return S::$review; }
	';
	$code = implode("\n", pg_test_functions_followed(array('ws_assist_tool_run', 'ws_assist_gate', 'ws_assist_design_run', 'ws_assist_design_tools'), $own));

	eval('namespace PgTestPageRefusal;' . $own . $code);
}

/**
 * What read_record (or another tool) of a job is answered.
 *
 * @param array $areas  the levels beside every area off
 * @param array $args   the call's
 * @param array $config the box's other settings
 * @param string $name
 * @return string
 */
function workspace_assist_page_refusal_test_ask($areas, $args = array(), $config = array(), $name = 'read_record')
{
	workspace_assist_page_refusal_test_load();
	\PgTestPageRefusal\S::$log = array();
	\PgTestPageRefusal\S::$told = array();
	\PgTestPageRefusal\S::$job = array('id' => 1, 'assistant' => 'ai', 'actor_id' => 1, 'channel_id' => 1, 'message_id' => 1, 'trial' => 0,
		'config' => json_encode($config + array('areas' => $areas + array_fill_keys(array_keys(ws_assist_areas()), 'off'), 'changes_max' => 5)));
	$state = array('changes_max' => 5);
	$told = \PgTestPageRefusal\ws_assist_tool_run(array('id' => 1, 'assist_job_id' => 1, 'channel_id' => 1, 'requested_by' => 1), $state, $name, $args + array('type' => 'page', 'id' => 4));

	return (string) ($told['error'] ?? '');
}

// Puts back what a test changed of the site around the job.
function workspace_assist_page_refusal_test_reset()
{
	workspace_assist_page_refusal_test_load();
	\PgTestPageRefusal\S::$site = array();
	\PgTestPageRefusal\S::$designer = true;
	\PgTestPageRefusal\S::$review = 0;
	\PgTestPageRefusal\S::$keeper = false;
	\PgTestPageRefusal\S::$hidden = array();
}

function workspace_assist_page_refusal_test_words()
{
	return 'Outside the job\'s permission: this record cannot be read in this job. Leave it and go on.';
}

function test_workspace_assist_page_refusal_leads_to_read_page()
{
	workspace_assist_page_refusal_test_reset();

	foreach (array('read', 'propose', 'apply') as $level) {
		$told = workspace_assist_page_refusal_test_ask(array('page_design' => $level));

		pg_assert_contains('read_page with page_id 4', $told, $level);
		pg_assert_contains('load_tools', $told, 'the first step may lack it');
		pg_assert_same(false, strpos($told, 'Leave it'), $level);
		// The job's rules say to leave what is told so.
		pg_assert_same(false, strpos($told, 'Outside the job'), $level);
		pg_assert_same(array(array('refused', array('tool' => 'read_record', 'record_type' => 'page', 'action' => 'read', 'record_id' => 4))), \PgTestPageRefusal\S::$log, 'logged as before');
	}
}

// The sentence is there exactly where read_page is let through.
function test_workspace_assist_page_refusal_only_where_read_page_reads()
{
	workspace_assist_page_refusal_test_reset();
	$words = workspace_assist_page_refusal_test_words();

	pg_assert_same($words, workspace_assist_page_refusal_test_ask(array()), 'the area is off');

	\PgTestPageRefusal\S::$hidden = array(4);
	pg_assert_same($words, workspace_assist_page_refusal_test_ask(array('page_design' => 'propose')), 'a page the person may not open');
	pg_assert_contains('read_page', workspace_assist_page_refusal_test_ask(array('page_design' => 'propose'), array('id' => 5)), 'another page');
	workspace_assist_page_refusal_test_reset();

	\PgTestPageRefusal\S::$designer = false;
	pg_assert_same($words, workspace_assist_page_refusal_test_ask(array('page_design' => 'propose')), 'the person is no designer: no page tools');
	workspace_assist_page_refusal_test_reset();

	\PgTestPageRefusal\S::$review = 1;
	pg_assert_same($words, workspace_assist_page_refusal_test_ask(array('page_design' => 'propose')), 'a review has no page tools');
	workspace_assist_page_refusal_test_reset();

	pg_assert_same($words, workspace_assist_page_refusal_test_ask(array('page_design' => 'propose'), array('id' => 0)), 'no page named');
}

// A folder the box is narrowed to holds its changes, not what it reads:
// read_page is let through there and its change is not.
function test_workspace_assist_page_refusal_outside_the_folder()
{
	workspace_assist_page_refusal_test_reset();
	$config = array('scope' => array('page_design' => array('folder' => 3)));

	pg_assert_contains('read_page with page_id 9', workspace_assist_page_refusal_test_ask(array('page_design' => 'propose'), array('id' => 9), $config));
	$job = \PgTestPageRefusal\S::$job;
	pg_assert_same('read', \PgTestPageRefusal\ws_assist_gate($job, 'page', 'read', 9, array(), 'page_design'));
	pg_assert_same('read', \PgTestPageRefusal\ws_assist_gate($job, 'page', 'design', 9, array('text'), 'page_design'), 'its design stays as it is');
	pg_assert_same('propose', \PgTestPageRefusal\ws_assist_gate($job, 'page', 'design', 4, array('text'), 'page_design'));
}

function test_workspace_assist_page_refusal_others_keep_their_words()
{
	workspace_assist_page_refusal_test_reset();
	$words = workspace_assist_page_refusal_test_words();
	$areas = array('page_design' => 'propose');

	pg_assert_same($words, workspace_assist_page_refusal_test_ask($areas, array('type' => 'product')), 'another kind of record');
	pg_assert_same($words, workspace_assist_page_refusal_test_ask($areas, array(), array(), 'search_records'), 'a search');
	pg_assert_same('Outside the job\'s permission: this change cannot be proposed in this job. Leave it and go on.',
		workspace_assist_page_refusal_test_ask($areas, array('action' => 'update', 'fields' => array('title' => 'x')), array(), 'propose_change'), 'a proposal');
}

// A site keeper's refusal is still told as not done; it has no load_tools.
function test_workspace_assist_page_refusal_site_keeper()
{
	workspace_assist_page_refusal_test_reset();
	\PgTestPageRefusal\S::$keeper = true;
	$told = workspace_assist_page_refusal_test_ask(array('page_design' => 'propose'));

	pg_assert_contains('read_page with page_id 4', $told);
	pg_assert_same(false, strpos($told, 'load_tools'));
	pg_assert_same(array(array('page', 'read', 4)), \PgTestPageRefusal\S::$told);
	pg_assert_same(array(), \PgTestPageRefusal\S::$log);
	workspace_assist_page_refusal_test_reset();
}
