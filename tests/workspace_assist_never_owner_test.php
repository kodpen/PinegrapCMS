<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose record a change of an assistant job counts for in "Do not touch"
 * (ws_assist_never_type(), includes/workspace/assist_areas.php). The main test
 * sends every kind of the register, as a site with every module has it,
 * through a whole job: the proposal by each door, the gate and the applying.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

// Every kind a site can have (tests/helpers/change_kinds_all.php), read in a
// process of its own: its probes answer for the whole run.
function workspace_assist_never_owner_test_kinds()
{
	static $kinds = null;

	if ($kinds === null) {
		$kinds = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>&1'), true);
	}

	return (array) $kinds;
}

function test_workspace_assist_never_owner_publication()
{
	$listed = array(array('type' => 'page', 'id' => 5));

	pg_assert_true(ws_assist_never_has($listed, 'page_publish', 5), 'a publication is a change of its page');
	pg_assert_false(ws_assist_never_has($listed, 'page_publish', 6), 'another page');
	pg_assert_false(ws_assist_never_has(array(array('type' => 'form', 'id' => 5)), 'page_publish', 5), 'another record with the number');
	pg_assert_false(ws_assist_never_has(array(array('type' => 'page', 'id' => 0)), 'page_new', 0), 'a page not made yet is on no list');
	pg_assert_same('page_publish', ws_assist_item_type('page_publish'), 'an entry of its own in the job');
}

// Whose record a change of each kind a job can make is. A kind added to an
// area of the box is settled here before it is added.
function workspace_assist_never_owner_test_owners()
{
	return array(
		'page' => 'page', 'page_text' => 'page', 'page_new' => 'page', 'page_publish' => 'page', 'form_new' => 'page', 'translation' => 'page', 'review_date' => 'page',
		'form' => 'form', 'record_new' => 'form', 'record_translation' => 'form', 'record_review_date' => 'form',
		'product' => 'product', 'product_new' => 'product', 'stock' => 'product',
		'product_group' => 'product_group', 'variant_set' => 'product_group',
		'file' => 'file', 'offer' => 'offer', 'calendar_event' => 'calendar_event',
		'task' => 'task', 'task_note' => 'task', 'task_file' => 'task',
		// Records of their own: an answer to a visitor, an address, a note.
		'comment' => 'comment', 'redirect' => 'redirect', 'note' => 'note',
	);
}

// The path of a change through a job, its own code: the tool of the site's
// models, the route of an outside assistant, the answer of an MCP agent, the
// gate and the applying. What lies outside the job (the actor, the record,
// the change's own writer, the store) is answered here.
function workspace_assist_never_owner_test_job()
{
	if (function_exists('PgTestNeverJob\\ws_assist_gate')) {
		return;
	}

	$own = '
		class S { public static $kinds = array(), $never = array(), $job = array(), $kept = array(), $applied = array(); }
		class Refused extends \\Exception {}

		function ws_change_types() { return S::$kinds; }
		function ws_assist_job($id) { return S::$job; }
		function ws_assist_api_job() { return S::$job; }
		function ws_assist_job_settings($job) { return \\ws_step_assist_normalize(json_decode($job["config"], true)); }
		function ws_assist_site_settings() { return \\ws_assist_site_normalize(array("tier3" => true, "never" => S::$never)); }
		function ws_assist_log() {}
		function ws_assist_pn_own_draft() { return true; }
		function ws_outside_words_read() { return false; }
		function ws_outside_words_mark() {}
		function ws_assist_pn_held_why() { return ""; }
		function ws_assist_item() { return 1; }
		function ws_message_touch() {}
		function ws_assist_changes_cap($max) { return $max; }
		function ws_assist_proposed_count() { return 0; }

		function ws_ai_viewer($id) { return array("id" => 1, "role" => 0); }
		function ws_ai_readable_types($actor) { return array_fill_keys(array_column(S::$kinds, "tag"), ""); }
		function ws_assist_agents_kind() { return ""; }
		function ws_assist_record_ref($actor, $type, $id) { return array("label" => "Record"); }
		function ws_assist_told_keep() {}
		function ws_change_allowed($actor, $type, $id) { return true; }
		function ws_assist_scope_reaches() { return true; }
		function ws_agent_undo_ready() { return true; }

		function ws_assist_tr_propose_refusal() { return ""; }
		function ws_ai_propose_change($row, &$state, $args) { S::$kept[] = "tool"; return array("ok" => true); }
		function ws_changes_input($changes) { return array("ok" => true, "error" => "", "rows" => $changes); }
		function ws_changes_store($request, $message_id, $rows) { S::$kept[] = "stored"; }
		function ws_changes_store_rows($request, $message_id, $rows, $made, $within) { S::$kept[] = "stored"; }
		function ws_change_apply($actor, $id, $by) { S::$applied[] = $by; return array("ok" => true, "error" => ""); }

		function ws_api_proposal_scopes() {}
		function ws_assist_api_refuse() { throw new Refused("refused"); }
		function ws_assist_api_change_present($change) { return $change; }
		function api_fail($status, $code) { throw new \\Exception($code); }
		function api_dry_run_requested() { return false; }
		function api_dry_run_stop() {}
		function api_ok() {}
		function db_value($sql) { return (strpos($sql, "GET_LOCK") !== false) ? 1 : 0; }
		function db_item($sql) { return null; }
		function db_items($sql) { return array(S::$job["change"]); }
	';
	$code = implode("\n", pg_test_functions_followed(array('ws_assist_gate', 'ws_assist_never_type', 'ws_assist_never_has', 'ws_assist_tool_run', 'ws_assist_api_changes_propose', 'ws_assist_mcp_store', 'ws_assist_apply_at_once'), $own));

	eval('namespace PgTestNeverJob;' . $own . $code);
}

// One change sent through a job by each of its doors.
function workspace_assist_never_owner_test_send($type, $action)
{
	$row = array('id' => 1, 'assist_job_id' => 1, 'channel_id' => 1, 'requested_by' => 1);
	$change = array('type' => $type, 'action' => $action, 'record_id' => 7, 'fields' => array());
	$stored = array('id' => 1, 'record_type' => $type, 'action' => $action, 'record_id' => 7, 'status' => 'pending', 'fields' => '[]');
	$job = array('id' => 1, 'assistant' => 'ai', 'actor_id' => 1, 'channel_id' => 1, 'message_id' => 1, 'trial' => 0, 'change' => $stored,
		'config' => json_encode(array('areas' => array_fill_keys(array_keys(ws_assist_areas()), 'apply'), 'publish' => true, 'tier3' => true, 'changes_max' => 5)));
	\PgTestNeverJob\S::$job = $job;
	\PgTestNeverJob\S::$kept = array();
	\PgTestNeverJob\S::$applied = array();
	$state = array('changes_max' => 5);

	\PgTestNeverJob\ws_assist_tool_run($row, $state, 'propose_change', array('type' => $type, 'action' => $action, 'id' => 7));
	\PgTestNeverJob\ws_assist_apply_at_once($job, array('id' => 1), $stored, 1);
	$keep = \PgTestNeverJob\ws_assist_mcp_store($row, $job, array('id' => 1), array($change));

	if ($keep) {
		$keep();
	}

	try {
		\PgTestNeverJob\ws_assist_api_changes_propose(array('id' => 1, 'changes' => array($change)));
	} catch (\PgTestNeverJob\Refused $refused) {
		// Nothing of the call is kept.
	}

	return array('kept' => \PgTestNeverJob\S::$kept, 'applied' => \PgTestNeverJob\S::$applied);
}

// Every kind and action of the register through a whole job, its record on
// no list and then on the site's: "Do not touch" holds at every door.
function test_workspace_assist_never_owner_every_kind_through_a_job()
{
	workspace_assist_never_owner_test_job();
	$kinds = workspace_assist_never_owner_test_kinds();
	$owners = workspace_assist_never_owner_test_owners();
	$nothing = array('kept' => array(), 'applied' => array());
	\PgTestNeverJob\S::$kinds = $kinds;
	$made = 0;

	pg_assert_true(count($kinds) > 60, 'the whole register was read');

	foreach ($kinds as $type => $kind) {
		foreach ((array) $kind['actions'] as $action) {
			$of_a_job = (ws_assist_area_of($type, $action) !== '');

			\PgTestNeverJob\S::$never = array(array('type' => 'page', 'id' => 6), array('type' => 'channel', 'id' => 7));
			$free = workspace_assist_never_owner_test_send($type, $action);
			pg_assert_same($of_a_job ? array('kept' => array('tool', 'stored', 'stored'), 'applied' => array('assist', 'assist')) : $nothing, $free, $type . ' ' . $action . ', its record on no list');

			if ($of_a_job) {
				$made++;
				\PgTestNeverJob\S::$never = array(array('type' => $owners[$type] ?? 'not_settled', 'id' => 7));
				pg_assert_same($nothing, workspace_assist_never_owner_test_send($type, $action), $type . ' ' . $action . ', its record listed');
			}
		}
	}

	\PgTestNeverJob\S::$never = array();
	pg_assert_true($made > 25, 'the changes a job can make were sent');

	foreach (ws_assist_areas() as $area) {
		foreach (array_keys($area['kinds']) as $type) {
			pg_assert_true(isset($kinds[$type]) && isset($owners[$type]), $type . ' is in the register and has its owner');
		}
	}
}

// The gate itself, its reads answered here: the page on or off the site's list.
function test_workspace_assist_never_owner_gate()
{
	if (!function_exists('PgTestNeverOwner\\ws_assist_gate')) {
		$own = '
			class S { public static $never = array(); }
			function ws_assist_pn_own_draft() { return true; }
			function ws_outside_words_read() { return false; }
			function ws_outside_words_mark() {}
			function ws_assist_pn_held_why() { return ""; }
			function ws_ai_viewer($id) { return array("id" => 1, "role" => 0); }
			function ws_ai_readable_types($actor) { return array("page" => "Pages"); }
			function ws_assist_record_ref($actor, $type, $id) { return array("label" => "Draft"); }
			function ws_assist_told_keep() {}
			function ws_change_allowed($actor, $type, $id) { return true; }
			function ws_assist_scope_reaches() { return true; }
			function ws_assist_job_settings($job) { return \\ws_step_assist_normalize(json_decode($job["config"], true)); }
			function ws_assist_site_settings() { return \\ws_assist_site_normalize(array("tier3" => true, "never" => S::$never)); }
		';

		eval('namespace PgTestNeverOwner;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_gate'), $own)));
	}

	$gate = 'PgTestNeverOwner\\ws_assist_gate';
	$job = array('assistant' => 'ai', 'actor_id' => 1, 'config' => json_encode(array('areas' => array('page_new' => 'apply'), 'publish' => true, 'tier3' => true)));

	pg_assert_same('apply', $gate($job, 'page_publish', 'update', 7, array('published')), 'a page on no list is published as before');

	\PgTestNeverOwner\S::$never = array(array('type' => 'page', 'id' => 7));
	pg_assert_same('read', $gate($job, 'page_publish', 'update', 7, array('published')), 'a listed one is read');
	pg_assert_same('read', $gate($job, 'page_new', 'delete', 7), 'and not taken back');
	pg_assert_same('apply', $gate($job, 'page_publish', 'update', 8, array('published')), 'another page');
	pg_assert_same('apply', $gate($job, 'page_new', 'create', 0, array('title')), 'a new page is made');
	\PgTestNeverOwner\S::$never = array();

	$own = json_decode($job['config'], true) + array('never' => array(array('type' => 'page', 'id' => 7)));
	pg_assert_same('read', $gate(array('config' => json_encode($own)) + $job, 'page_publish', 'update', 7, array('published')), 'the box\'s own list too');

	// The change stored after the draft meets the same gate.
	pg_assert_contains("ws_assist_apply_at_once(array('made_page'", pg_test_function_source('ws_assist_pn_publish_after'));
	pg_assert_contains('ws_assist_gate($job,', pg_test_function_source('ws_assist_apply_at_once'));
}
