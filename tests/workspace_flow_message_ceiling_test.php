<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ceiling on the messages a flow writes into channels in an
 * hour (includes/workspace/flow_message_ceiling.php): the box that would write
 * the next one writes nothing, its run stops there whole with the reason, its
 * owner is told, and Try again goes on with everything the run still had.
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
require_once(__DIR__ . '/helpers/flow_runner_run.php');

const WORKSPACE_FLOW_CEILING_SENTENCE = 'This flow has written 1.200 messages in the last hour; the run stopped here.';

// $steps between the same flow each time: a start and two posts in a row.
function workspace_flow_message_ceiling_test_posts($steps)
{
	return pg_test_flow_runner_run('
$line = array("start" => array("manual"), "first" => array("post"), "second" => array("post"));
$arrows = array(array("start", "first", "next"), array("first", "second", "done"));
$flow(1, $line, $arrows); $flow(2, $line, $arrows);
' . $steps);
}

function test_workspace_flow_message_ceiling_stops_the_1201st()
{
	$run = workspace_flow_message_ceiling_test_posts('
$wrote(1199, 1, 1800);
$id = $start(1); $go($id);
$out["run"] = $status($id);
$out["written"] = array($messages(), $messages("first"), $messages("second"));
$out["boxes"] = $boxes($id);
$out["told"] = $told;
$other = $start(2); $go($other);
$out["another flow of the same owner"] = array($status($other), $messages("second"));
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'run' => 'failed',
		'written' => array(1200, 1, 0),
		'boxes' => array('start' => 'done: ', 'first' => 'done: written', 'second' => 'failed: ' . WORKSPACE_FLOW_CEILING_SENTENCE),
		'told' => array('1 failed at second: ' . WORKSPACE_FLOW_CEILING_SENTENCE),
		'another flow of the same owner' => array('done', 1),
	), $run);
}

// Within the hour Try again says the same and writes nothing; after it the
// run goes on from the box, and the next start runs as usual.
function test_workspace_flow_message_ceiling_try_again()
{
	$run = workspace_flow_message_ceiling_test_posts('
$wrote(1199, 1, 1800);
$id = $start(1); $go($id);
$again = ws_flow_step_mend(array("id" => 5), ws_flow_run($id), "second", "retry");
$out["again"] = array($again["ok"], $status($id), $boxes($id)["second"], $messages(), count($told));
$clock += 3600;
ws_flow_step_mend(array("id" => 5), ws_flow_run($id), "second", "retry");
$out["after the hour"] = array($status($id), $boxes($id)["second"], $messages("first"), $messages("second"));
$next = $start(1); $go($next);
$out["next start"] = $status($next);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'again' => array(true, 'failed', 'failed: ' . WORKSPACE_FLOW_CEILING_SENTENCE, 1200, 2),
		'after the hour' => array('done', 'done: written', 1, 1),
		'next start' => 'done',
	), $run);
}

// A failed box fails its item alone; the ceiling stops the loop and the run,
// and gives the reason although an item failed before it. Tried again, the
// loop goes on with that item and those after it.
function test_workspace_flow_message_ceiling_stops_a_loop_whole()
{
	$run = pg_test_flow_runner_run('
$flow(1, array("start" => array("manual"), "each" => array("for_each", array("mode" => "count", "count" => "6", "list" => "", "path" => "", "fields" => array())),
	"post" => array("post"), "end" => array("for_each_end", array("for_each" => "each", "collect" => "")), "last" => array("post")),
	array(array("start", "each", "next"), array("each", "post", "each"), array("post", "end", "done"), array("end", "last", "done")));
$fails["post"] = 1;
$wrote(1198, 1, 1800);
$id = $start(1); $go($id);
$out["stopped"] = array($status($id), $messages(), array_keys($boxes($id)), $boxes($id)["post@4"]);
$out["told"] = $told;
$clock += 3600;
ws_flow_step_mend(array("id" => 5), ws_flow_run($id), "post", "retry");
$go($id);
$out["after the hour"] = array($status($id), $messages("post"), $messages("last"), $boxes($id)["end"]);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'stopped' => array('failed', 1200, array('start', 'each', 'post@1', 'post@2', 'post@3', 'post@4'), 'failed: ' . WORKSPACE_FLOW_CEILING_SENTENCE),
		'told' => array('1 failed at post: ' . WORKSPACE_FLOW_CEILING_SENTENCE),
		'after the hour' => array('done', 5, 1, 'done: Went through 6 items: 5 done, 1 failed.'),
	), $run);
}

// The other branches stop with it: a ready box does not run, a request for
// approval decided meanwhile moves nothing. Tried again after the hour, each
// goes on as it stood, and the approval is not asked twice.
function test_workspace_flow_message_ceiling_holds_the_other_branches()
{
	$run = pg_test_flow_runner_run('
$flow(1, array("start" => array("manual"), "ask" => array("approval", array("rule" => "any", "approvers" => array(7))), "yes" => array("post"), "post" => array("post"), "mail" => array("notify", array("text" => "x")), "mailed" => array("post")),
	array(array("start", "ask", "next"), array("start", "post", "next"), array("start", "mail", "next"), array("ask", "yes", "approved"), array("mail", "mailed", "done")));
$wrote(1199, 1, 1800);
$id = $start(1); $go($id);
$out["stopped"] = array($status($id), $messages(), $boxes($id));
$out["nothing is due"] = (bool) ws_flow_due();
foreach ($approvals as $at => $row) { $approvals[$at] = array("closed_at" => 1, "outcome" => "approved") + $row; }
$out["decided meanwhile"] = array(ws_flow_wake("workspace.approval.decided", array("approval_id" => key($approvals), "id" => key($approvals))), $boxes($id)["ask"]);
$out["told"] = count($told);
$clock += 3600;
ws_flow_step_mend(array("id" => 5), ws_flow_run($id), "post", "retry");
$go($id); $go($id);
$out["after the hour"] = array($status($id), $messages("ask"), $messages("yes"), $messages("post"), $messages("mailed"));
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'stopped' => array('failed', 1200, array('start' => 'done: ', 'ask' => 'waiting: written', 'post' => 'failed: ' . WORKSPACE_FLOW_CEILING_SENTENCE, 'mail' => 'waiting: Not reached in this run.')),
		'nothing is due' => false,
		'decided meanwhile' => array(0, 'waiting: written'),
		'told' => 1,
		'after the hour' => array('done', 1, 1, 1, 1),
	), $run);
}

// A box another request had taken, or comes to look at, as the run stopped is
// held as well, not let go.
function test_workspace_flow_message_ceiling_holds_a_box_taken_meanwhile()
{
	$run = pg_test_flow_runner_run('
$flow(1, array("start" => array("manual"), "post" => array("post"), "mail" => array("notify", array("text" => "x"))), array(array("start", "post", "next"), array("start", "mail", "next")));
$wrote(1200, 1, 1800);
$id = $start(1);
$rows = array_column(ws_flow_run_steps($id), null, "node_id");
ws_flow_step_claim($rows["mail"]);
ws_flow_step_claim($rows["post"]);
ws_flow_step_run(ws_flow_step_claimed($rows["post"], time()));
ws_flow_step_run(ws_flow_step_claimed($rows["mail"], time()));
$mail = array_column(ws_flow_run_steps($id), null, "node_id")["mail"];
$out["held"] = array($status($id), $mail["status"], intval($mail["attempt"]), intval($mail["wake_at"]));
ws_flow_step_mend(array("id" => 5), ws_flow_run($id), "post", "skip");
$go($id);
$out["skipped by hand"] = array($status($id), $boxes($id)["mail"]);
');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('held' => array('failed', 'waiting', 0, 0), 'skipped by hand' => array('done', 'done: told')), $run);
}

// Under the ceiling nothing changes: runs of a flow's largest loop.
function test_workspace_flow_message_ceiling_leaves_a_flow_under_it_alone()
{
	$run = pg_test_flow_runner_run('
$flow(1, array("start" => array("manual"), "each" => array("for_each", array("mode" => "count", "count" => "50", "list" => "", "path" => "", "fields" => array())),
	"post" => array("post"), "end" => array("for_each_end", array("for_each" => "each", "collect" => ""))),
	array(array("start", "each", "next"), array("each", "post", "each"), array("post", "end", "done")));
for ($i = 0; $i < 4; $i++) { $id = $start(1); $go($id); $out[] = array($status($id), $boxes($id)["end"]); }
$out["written"] = $messages();
$out["told"] = $told;
');

	if ($run === null) {
		return;
	}

	$done = array('done', 'done: Went through 50 items: 50 done, 0 failed.');
	pg_assert_same(array($done, $done, $done, $done, 'written' => 200, 'told' => array('1 done', '2 done', '3 done', '4 done')), $run);
}

// Every box that writes into a channel is counted before it writes; one that
// writes none is never stopped.
function test_workspace_flow_message_ceiling_boxes_that_write()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_message_ceiling.php');

	foreach (array('post', 'checkin', 'approval', 'agent') as $kind) {
		pg_assert_same(1, ws_flow_box_messages($kind, array('channel_id' => 3), array()), $kind);
	}

	pg_assert_same(1, ws_flow_box_messages('report', array('channel_id' => 3), array()));
	pg_assert_same(0, ws_flow_box_messages('report', array('channel_id' => 0, 'to' => array('a@example.com')), array()), 'a summary by e-mail alone');
	pg_assert_same(1, ws_flow_box_messages('assist', array('channel_id' => 3), array()));
	pg_assert_same(1, ws_flow_box_messages('mcp', array('asks' => true), array()));
	pg_assert_same(0, ws_flow_box_messages('mcp', array('asks' => false), array()));
	pg_assert_same(1, ws_flow_box_messages('change', array('asks' => true), array('channel_id' => 0)));
	pg_assert_same(1, ws_flow_box_messages('change', array(), array('channel_id' => 3)), "a converted action's channel is told");
	pg_assert_same(0, ws_flow_box_messages('change', array(), array('channel_id' => 0)));
	pg_assert_same(3, ws_flow_box_messages('lead', array(), array()), "a new customer's channel: welcome, pinned line and note");

	foreach (array('email', 'sms', 'whatsapp', 'notify', 'task_open', 'webhook', 'row_add', 'record_get', 'ai', 'write_post') as $kind) {
		pg_assert_same(0, ws_flow_box_messages($kind, array('channel_id' => 3), array('channel_id' => 3)), $kind);
	}

	pg_assert_same('', ws_flow_messages_refusal(1199, 1));
	pg_assert_same('', ws_flow_messages_refusal(5000, 0));
	pg_assert_true(ws_flow_messages_refusal(1200, 1) !== '');
	pg_assert_true(ws_flow_messages_refusal(1198, 3) !== '');
	pg_assert_same(1200, WS_FLOW_MESSAGES_HOURLY);
}

// The line of a run, its notice, its card and its event name the box it
// stopped at, whatever failed before it.
function test_workspace_flow_message_ceiling_is_the_reason_given()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$rows = array(
		array('id' => 1, 'node_id' => 'a', 'status' => 'failed', 'effect' => '', 'finished_at' => 100),
		array('id' => 2, 'node_id' => 'b', 'status' => 'failed', 'effect' => WS_FLOW_STOPPED, 'finished_at' => 200),
	);

	pg_assert_same('b', ws_flow_run_result_step('failed', $rows, array())['node_id']);
	pg_assert_same('the ceiling', ws_flow_run_result_pick('failed', array(
		array('status' => 'failed', 'text' => 'no channel', 'finished_at' => 100, 'id' => 1),
		array('status' => 'failed', 'text' => 'the ceiling', 'finished_at' => 200, 'id' => 2, 'stopped' => true),
	)));

	foreach (array('ws_flow_run_failure', 'ws_flow_run_cards_failed_boxes') as $function) {
		pg_assert_contains("ORDER BY effect = '\" . WS_FLOW_STOPPED . \"' DESC, finished_at, id", pg_test_function_source($function));
	}
}
