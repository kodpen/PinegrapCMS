<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who decides on the proposals of an assistant's job (the
 * "Limits and approval" tab of the flow box "Complete with an assistant"):
 * the keys kept with their defaults, a box saved before, one and all
 * approvals, one refusal, only a decider gets the buttons, and both
 * outcomes of the decision time's end. Read from the source where a
 * function runs a query.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');

function workspace_assist_deciders_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

function test_workspace_assist_deciders_saved_before()
{
	// A box saved before the keys: the flow's owner decides, the time's end
	// closes, the approved go on; today's routes decide it alone.
	$old = ws_step_assist_normalize(array('assistant' => 'ai', 'mode' => 'single', 'instruction' => 'x', 'channel_id' => 3));

	pg_assert_same(array('kind' => 'owner', 'ids' => array(), 'need' => 'one'), $old['deciders']);
	pg_assert_same('dismiss', $old['on_close']);
	pg_assert_same('go', $old['partial']);
	pg_assert_false(ws_assist_decide_routed($old), 'today\'s routes decide a box saved before');
	pg_assert_same(1, ws_assist_approvals_need($old['deciders']));
}

function test_workspace_assist_deciders_normalize()
{
	$kept = ws_step_assist_deciders_normalize(array('kind' => 'chosen', 'ids' => array('4', 4, 0, 'x', 9), 'need' => 'all'));

	pg_assert_same(array('kind' => 'chosen', 'ids' => array(4, 9), 'need' => 'all'), $kept);
	pg_assert_same('owner', ws_step_assist_deciders_normalize(array('kind' => 'chosen', 'ids' => array()))['kind'], 'chosen with nobody is the owner');
	pg_assert_same('one', ws_step_assist_deciders_normalize(array('kind' => 'chosen', 'ids' => array(4), 'need' => 'all'))['need'], 'all of one person is one');
	pg_assert_same(array(), ws_step_assist_deciders_normalize(array('kind' => 'channel', 'ids' => array(4)))['ids']);
	pg_assert_same('owner', ws_step_assist_deciders_normalize(array('kind' => 'everyone'))['kind']);
	pg_assert_same(WS_ASSIST_DECIDERS_MAX, count(ws_step_assist_deciders_normalize(array('kind' => 'chosen', 'ids' => range(1, 30)))['ids']));

	$box = ws_step_assist_normalize(array('on_close' => 'apply', 'partial' => 'none'));
	pg_assert_same('apply', $box['on_close']);
	pg_assert_same('none', $box['partial']);
	pg_assert_true(ws_assist_decide_routed($box), 'Apply none is decided here');
	pg_assert_true(ws_assist_decide_routed(ws_step_assist_normalize(array('deciders' => array('kind' => 'channel')))));
}

function test_workspace_assist_deciders_one_and_all_approvals()
{
	$lines = array(
		array('kind' => 'approved', 'values' => array('change' => 7, 'by' => 4)),
		array('kind' => 'approved', 'values' => array('change' => 7, 'by' => 4)),
		array('kind' => 'approved', 'values' => array('change' => 8, 'by' => 9)),
		array('kind' => 'decided', 'values' => array('change' => 7, 'by' => 9)),
	);

	pg_assert_same(array(4), ws_assist_approvals_of($lines, 7), 'one person counts once');
	pg_assert_same(array(), ws_assist_approvals_of($lines, 5));

	// One is enough: applied at the first approval.
	pg_assert_same(1, ws_assist_approvals_need(array('kind' => 'chosen', 'ids' => array(4, 9), 'need' => 'one')));
	pg_assert_same('apply', ws_assist_approval_next(1, 1, 'go', false));

	// Everyone approves: the row waits until the last one.
	$need = ws_assist_approvals_need(array('kind' => 'chosen', 'ids' => array(4, 9), 'need' => 'all'));
	pg_assert_same(2, $need);
	pg_assert_same('wait', ws_assist_approval_next(1, $need, 'go', false));
	pg_assert_same('apply', ws_assist_approval_next(2, $need, 'go', false));

	// Apply none: held until every proposal of the job has its approvals.
	pg_assert_same('wait', ws_assist_approval_next(2, $need, 'none', false));
	pg_assert_same('apply_all', ws_assist_approval_next(2, $need, 'none', true));

	pg_assert_same('1 / 2 approvals (Ayşe)', ws_assist_approvals_label(1, 2, array('Ayşe'), false));
	pg_assert_same('', ws_assist_approvals_label(0, 1, array(), false), 'one approval needs no count');
	pg_assert_same('Approved, waits for the other proposals', ws_assist_approvals_label(1, 1, array('Ayşe'), true));

	$approve = workspace_assist_deciders_test_source('ws_assist_decide_count');
	pg_assert_contains("ws_assist_log((int) \$job['id'], 'approved', \$values)", $approve, 'an approval is a log line');
	pg_assert_contains("(\$next === 'apply_all') ? \$pending : array((int) \$id)", $approve);
	pg_assert_contains('You have already approved this change.', workspace_assist_deciders_test_source('ws_assist_decide_check'));

	// An approval that waits for the other deciders writes nothing: it says
	// so, so Approve all does not count it as applied.
	pg_assert_contains("'decision_id' => 0, 'waiting' => true", $approve, 'a waiting approval is marked');

	// Written in the name of the person the flow runs for, once.
	$apply = workspace_assist_deciders_test_source('ws_assist_decide_apply');
	pg_assert_contains("ws_ai_viewer((int) \$job['actor_id'])", $apply);
	pg_assert_contains('ws_change_apply($actor, (int) $id, $by_app)', $apply);
	pg_assert_contains("ws_assist_deciding(((int) \$by > 0) ? 'person' : true)", $apply, 'an approval is a person\'s, the end of the time is not');
}

function test_workspace_assist_deciders_one_refusal()
{
	$refuse = workspace_assist_deciders_test_source('ws_assist_decide_count');

	pg_assert_contains("'declined'", $refuse, 'a refusal is a log line');
	pg_assert_contains("ws_assist_decide_set_aside(\$job, array((int) \$id), (int) \$viewer['id'], '')", $refuse, 'one refusal refuses the row whatever its approvals');
	pg_assert_contains("if (\$settings['partial'] === 'none')", $refuse, 'Apply none sets the others aside');

	// The routes of changes.php hand a job's change here first.
	pg_assert_contains("ws_assist_decide(\$viewer, \$change_id, 'apply')", workspace_assist_deciders_test_source('ws_change_apply'));
	pg_assert_contains("ws_assist_decide(\$viewer, \$change_id, 'dismiss')", workspace_assist_deciders_test_source('ws_change_dismiss'));
	pg_assert_contains("ws_assist_decide_check(\$viewer, \$change, 'apply')", workspace_assist_deciders_test_source('ws_change_apply_check'));
	pg_assert_contains("ws_assist_decide_check(\$viewer, \$change, 'dismiss')", workspace_assist_deciders_test_source('ws_change_dismiss_check'));

	// Nor does a change the job applies itself turn through here.
	pg_assert_contains('ws_assist_applying()', workspace_assist_deciders_test_source('ws_assist_decide_context'));
}

function test_workspace_assist_deciders_only_a_decider_gets_buttons()
{
	$owner = array('kind' => 'owner', 'ids' => array(), 'need' => 'one');
	$chosen = array('kind' => 'chosen', 'ids' => array(4, 9), 'need' => 'all');
	$channel = array('kind' => 'channel', 'ids' => array(), 'need' => 'one');

	// The flow's owner: the person it runs for approves; staff may set aside.
	pg_assert_true(ws_assist_decider_is($owner, 2, 2, true, false, false, 'apply'));
	pg_assert_false(ws_assist_decider_is($owner, 5, 2, true, true, true, 'apply'));
	pg_assert_true(ws_assist_decider_is($owner, 5, 2, true, false, true, 'dismiss'));

	// Chosen people: only those named, who write in the channel.
	pg_assert_true(ws_assist_decider_is($chosen, 4, 2, true, false, false, 'apply'));
	pg_assert_false(ws_assist_decider_is($chosen, 2, 2, true, true, true, 'apply'), 'not even the owner');
	pg_assert_false(ws_assist_decider_is($chosen, 4, 2, false, true, false, 'apply'), 'one who no longer writes there');

	// Everyone who writes in the channel and may change the record.
	pg_assert_true(ws_assist_decider_is($channel, 5, 2, true, true, false, 'dismiss'));
	pg_assert_false(ws_assist_decider_is($channel, 5, 2, true, false, false, 'apply'));
	pg_assert_false(ws_assist_decider_is($channel, 0, 2, true, true, false, 'apply'));

	// The card draws a row's buttons from the entry the box decided.
	$change = array('id' => 7, 'status' => 'pending', 'error' => '');
	$none = ws_assist_card_change_row('waiting', 'Page', 'page', $change, array('can_apply' => false, 'can_dismiss' => false, 'approvals' => '1 / 2 approvals (Ayşe)'), true);
	pg_assert_same(array('diff'), $none['buttons'], 'a reader who decides nothing has See the difference only');
	pg_assert_contains('1 / 2 approvals (Ayşe)', $none['line']);

	$noted = array('can_apply' => true, 'type_label' => 'Page', 'note' => 'It waits for a person.');
	pg_assert_same('Page · It waits for a person.', ws_assist_card_change_row('waiting', 'Page', 'page', $change, $noted, true)['line'], 'the row says why it waits');
	pg_assert_same('Page', ws_assist_card_change_row('waiting', 'Page', 'page', $change, $noted, false)['line'], 'not to who cannot open the record');
	pg_assert_same('Page', ws_assist_card_change_row('done', 'Page', 'page', array('status' => 'applied') + $change, $noted, true)['line'], 'nor once it was applied');

	$decider = ws_assist_card_change_row('waiting', 'Page', 'page', $change, array('can_apply' => true, 'can_dismiss' => true), true);
	pg_assert_same(array('diff', 'apply', 'dismiss'), $decider['buttons']);

	$entries = workspace_assist_deciders_test_source('ws_assist_decide_entries');
	pg_assert_contains("!in_array((int) \$viewer['id'], \$approvals, true)", $entries, 'Approve is not offered twice');
	pg_assert_contains('ws_assist_decide_entries($viewer, $job, $entries)', workspace_assist_deciders_test_source('ws_assist_cards_map'));
}

function test_workspace_assist_deciders_time_ends()
{
	// Close: every pending proposal is set aside.
	pg_assert_same(array('apply' => array(), 'close' => array(7, 8)), ws_assist_close_plan('dismiss', 'go', array(7 => true, 8 => false)));

	// Apply: what may be written is, the rest closes.
	pg_assert_same(array('apply' => array(7), 'close' => array(8)), ws_assist_close_plan('apply', 'go', array(7 => true, 8 => false)));
	pg_assert_same(array('apply' => array(7, 8), 'close' => array()), ws_assist_close_plan('apply', 'none', array(7 => true, 8 => true)));

	// Apply none: one that may not be written closes them all.
	pg_assert_same(array('apply' => array(), 'close' => array(7, 8)), ws_assist_close_plan('apply', 'none', array(7 => true, 8 => false)));

	// Only where the gate answers "Applies", never a tier 3 change, undoable.
	$close = workspace_assist_deciders_test_source('ws_assist_decide_close');
	pg_assert_contains('< WS_TIER_IRREVERSIBLE', $close);
	pg_assert_contains("=== 'apply')", $close);
	pg_assert_contains("ws_agent_undo_ready() ? 'assist' : false", $close);
	pg_assert_contains("lang('Closed unanswered.')", $close);

	// The flow's own wait closes the job: the hourly look, no new clock.
	pg_assert_contains('ws_assist_decide_close($job)', workspace_assist_deciders_test_source('ws_assist_recheck'));
}

// The card's line names the people the box chose, not the person the flow
// runs for, who may be the one reading it.
function test_workspace_assist_deciders_card_names_whom_it_waits_for()
{
	$job = array('id' => 1, 'status' => 'waiting', 'outcome' => '', 'mode' => 'one', 'config' => '{}', 'log' => '', 'created_at' => 1000, 'started_at' => 1000, 'finished_at' => 0, 'decide_until' => 0);
	$changes = array(array('id' => 101, 'record_type' => 'page', 'record_id' => 1, 'status' => 'pending', 'error' => ''));
	$others = function ($waits_for, $can = false) use ($job, $changes) {
		$reader = array('told' => true, 'sees' => array('page' => true), 'may_stop' => true, 'run_url' => '', 'actor' => 'Ayşe', 'stopped_by' => '') + (($waits_for === null) ? array() : array('waits_for' => $waits_for));

		return ws_assist_card_data($job, array(), $changes, array(101 => array('id' => 101, 'type_label' => 'Page', 'status' => 'pending', 'can_apply' => $can, 'can_dismiss' => $can)), $reader, 2000)['foot']['others'];
	};

	pg_assert_same('Waiting for Ayşe to decide.', $others(null), 'the person the flow runs for');
	pg_assert_same('Waiting for Mehmet, Zehra to decide.', $others('Mehmet, Zehra'), 'the people chosen');
	pg_assert_same('1 of them wait for another person.', $others(''), 'anybody of the channel');
	pg_assert_same('', $others('Mehmet', true), 'nothing for who decides');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
	$ran = pg_test_php_run('function ws_step_assist_deciders_normalize($deciders) { return $deciders; }
function ws_assist_job_settings($job) { return array("deciders" => $job["deciders"]); }
function ws_assist_log_lines($log) { return json_decode($log, true); }
function ws_person_name($id) { return array(2 => "Mehmet", 4 => "Zehra")[$id] ?? ""; }
function ws_channel($id) { return array("id" => $id); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_ai_viewers($ids) { return array_map(function ($id) { return array("id" => $id); }, array_combine($ids, $ids)); }
' . pg_test_function_source('ws_assist_approvals_of') . pg_test_function_source('ws_assist_decide_waits_for') . '
$job = function ($kind, $ids = array(), $by = array()) { return array("channel_id" => 3, "deciders" => array("kind" => $kind, "ids" => $ids, "need" => "one"), "log" => json_encode(array_map(function ($one) { return array("kind" => "approved", "values" => array("change" => $one[0], "by" => $one[1])); }, $by))); };
echo json_encode(array(ws_assist_decide_waits_for($job("owner"), array(5)), ws_assist_decide_waits_for($job("channel"), array(5)), ws_assist_decide_waits_for($job("chosen", array(2, 4, 9)), array(5)),
	ws_assist_decide_waits_for($job("chosen", array(2, 4), array(array(5, 2))), array(5)), ws_assist_decide_waits_for($job("chosen", array(2, 4), array(array(5, 2))), array(5, 6))));');

	if ($ran !== null) {
		pg_assert_same(array(null, '', 'Mehmet, Zehra', 'Zehra', 'Mehmet, Zehra'), $ran);
	}
}

// The dashboard's Assistant card and GET /workspace/my-day count a job's
// change for the person it runs for only while that person decides on it.
function test_workspace_assist_deciders_waits_for_the_person()
{
	$ran = pg_test_php_run('$context = null; $may = true;
function ws_assist_decide_context($change) { return $GLOBALS["context"]; }
function ws_assist_decider_may($viewer, $job, $settings, $change, $decision) { return $GLOBALS["may"] && ($decision === "apply"); }
function ws_assist_log_lines($log) { return json_decode($log, true); }
' . pg_test_function_source('ws_assist_approvals_of') . pg_test_function_source('ws_assist_decide_mine') . '
$mine = function () { return ws_assist_decide_mine(array("id" => 2), array("id" => 5)); };
$out = array($mine()); $context = array("job" => array("log" => "[]"), "settings" => array()); $out[] = $mine(); $may = false; $out[] = $mine(); $may = true;
$context["job"]["log"] = json_encode(array(array("kind" => "approved", "values" => array("change" => 5, "by" => 2)))); $out[] = $mine(); echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array(true, true, false, false), $ran, 'no job or the asker decides; one of the chosen; others alone; approved already');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_day.php');

	foreach (array('includes/dashboard/v2/cards/ai.php' => 'pg_dashboard_v2_ai_proposals', 'includes/workspace/api_day.php' => 'ws_api_my_day_get_for') as $file => $function) {
		pg_assert_contains('ws_assist_decide_mine($viewer, $change)', pg_test_function_text($file, $function), $function);
	}
}
