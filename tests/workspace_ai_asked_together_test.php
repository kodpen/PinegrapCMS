<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Changes asked for together go as one chain, in the order they were asked
 * for: what a change or a task proposed on its own is told of it, and the
 * single cards a chain takes the place of.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/change_chain_scene.php');

/**
 * A scene with the assistant's own reader of a chain.
 *
 * @param string $scene
 * @return mixed what it returned, null where PHP cannot be started
 */
function workspace_ai_asked_together_ran($scene)
{
	$ran = pg_test_change_chain('
function ws_ai_propose_refusal() { return ""; }
function ws_ai_answer_place($row) { return array("alone" => true); }
function ws_change_item_show($type, $item, $most, $id) { return ws_change_show($type, $item["name"], is_array($item["to"]) ? implode(", ", $item["to"]) : $item["to"], $most); }
function ws_task_whole_sent($viewer, $action, $record, $fields) { return array("error" => "", "fields" => $fields); }
function ws_change_measures_unsaid($kind, $fields) { return ""; }
function ws_ai_mk_fields($fields) { return $fields; }
function ws_off_sale_told($rows, $viewer) { return array(); }
function ws_ai_viewer($id) { return null; }
function ws_ai_apart_told() { return ""; }
take("ai", array("ws_ai_change_out", "ws_ai_changes_count"));
take("ai_standing", array("ws_ai_standing_id"));
take("ai_change_kinds", array("ws_ai_change_kinds_gate", "ws_ai_change_kinds_job", "ws_ai_change_kind_mapped"));
take("ai_chain", array("ws_ai_propose_chain", "ws_ai_chain_told", "ws_ai_chain_task_told", "ws_ai_chain_beside"));
take("ai_chain_apart", array("ws_ai_apart_named"));
$row = array("requested_by" => 1, "channel_id" => 3, "task_id" => 0, "assist_job_id" => 0);
$single = function ($type, $action, $id, $fields, $new = "") { return array("type" => $type, "action" => $action, "id" => $id, "fields" => $fields, "product_ids" => array(), "reason" => "") + (($new !== "") ? array("new" => $new) : array()); };
$order = array("type" => "order", "id" => 7, "fields" => array("title" => "B"));
$visit = array("type" => "visit", "action" => "create", "fields" => array("title" => "Call them", "order" => 7));
$task = array("type" => "task", "action" => "create", "fields" => array("title" => "Ara", "description" => "About <#order:7>"));
' . $scene);

	return $ran['out'] ?? null;
}

// The order asked for is the order of the steps, and the cards proposed one
// by one before, in whatever order, go.
function test_workspace_ai_asked_together_takes_the_single_cards()
{
	$out = workspace_ai_asked_together_ran('
$state = array("proposals" => array(
	"tasks" => array(array("title" => " ara ", "new" => "1"), array("title" => "Something else", "new" => "2")),
	"changes" => array("visit:create:3" => $single("visit", "create", 0, array("title" => "Call  them"), "3"), "order:update:7" => $single("order", "update", 7, array("title" => "Old words"))),
));
$told = ws_ai_propose_chain($row, $state, array("chain" => array($order, $visit, $task)));
return array($told, $state["proposals"]);');

	if ($out === null) { return; }

	list($told, $kept) = $out;
	pg_assert_true(!empty($told['ok']), json_encode($told));
	pg_assert_same(array('chain'), array_keys($kept['changes']), 'no card stands twice');
	pg_assert_same(array('order', 'visit', 'task'), array_column($kept['changes']['chain']['chain'], 'type'));
	pg_assert_same(array('Something else'), array_column($kept['tasks'], 'title'), 'a task the chain does not hold stays');
	pg_assert_contains('still stand: task create new:2 "Something else".', $told['note']);
}

// Nothing asked for is lost: what no step does stays, and the model is told.
function test_workspace_ai_asked_together_keeps_what_no_step_does()
{
	$out = workspace_ai_asked_together_ran('
$cards = array(
	"order:update:7" => $single("order", "update", 7, array("title" => "B", "place" => "Hall")),
	"order:update:8" => $single("order", "update", 8, array("title" => "B")),
	"order:invoice:7" => $single("order", "invoice", 7, array()),
	"visit:create:a" => $single("visit", "create", 0, array("title" => "Another"), "a"),
	"note:create:n" => $single("note", "create", 0, array("title" => "N", "visit" => "new:a"), "n"),
);
$state = array("proposals" => array("changes" => $cards));
$told = ws_ai_propose_chain($row, $state, array("chain" => array($order, $visit)));
$named = array("proposals" => array("changes" => $cards));
$steps = array(array("new" => "a", "fields" => array("title" => "Said otherwise", "order" => 7)) + $visit, $order);
$refused = array("proposals" => array("changes" => $cards));
$error = ws_ai_propose_chain($row, $refused, array("chain" => array($order, array("id" => 8) + $order)));
$product = array("type" => "group", "action" => "add", "id" => 4, "fields" => array(), "product_ids" => array(5, 6));
$add = function ($ids) use ($product) { return array("type" => "group", "action" => "add", "id" => 4, "fields" => array("product_ids" => $ids)); };
return array($told["note"], array_keys($state["proposals"]["changes"]),
	array_keys(ws_ai_chain_beside($named["proposals"], ws_ai_chain_steps($steps))["changes"]),
	isset($error["error"]), array_keys($refused["proposals"]["changes"]),
	ws_ai_chain_step_does($add("5, 6,7"), $product), ws_ai_chain_step_does($add(array(5)), $product),
	ws_ai_chain_beside(array("changes" => array("chain" => array())), array()));');

	if ($out === null) { return; }

	$all = array('order:update:7', 'order:update:8', 'order:invoice:7', 'visit:create:a', 'note:create:n');
	pg_assert_same(array_merge($all, array('chain')), $out[1], 'a field no step sets, another record, another action, another new record');
	pg_assert_contains('order update 7, order update 8, order invoice 7, visit create new:a, note create new:n.', $out[0]);
	pg_assert_same($all, $out[2], 'a new record another card names stays, or that card could not be applied');
	pg_assert_true($out[3], 'steps about two records are no chain');
	pg_assert_same($all, $out[4], 'a refused chain takes nothing');
	pg_assert_same(array(true, false), array($out[5], $out[6]), 'products are added by the step only when it names them all');
	pg_assert_same(array('changes' => array()), $out[7], 'the chain before it goes');
}

function test_workspace_ai_asked_together_is_told()
{
	$out = workspace_ai_asked_together_ran('
$state = array("proposals" => array());
$held = array("proposals" => array("changes" => array("chain" => array("chain" => array($order, $visit)))));
$ok = array("ok" => true, "note" => "Proposed.");
return array(
	ws_ai_chain_told($row, $state, "order", "update", array("title" => "B"), 7),
	ws_ai_chain_told($row, $held, "order", "update", array("title" => "B"), 7),
	ws_ai_chain_told(array("assist_job_id" => 4) + $row, $state, "order", "update", array(), 7),
	ws_ai_chain_told($row, $state, "secret", "update", array(), 7),
	ws_ai_chain_told($row, $state, "visit", "delete", array(), 7),
	ws_ai_chain_task_told($row, $state, $ok)["note"],
	ws_ai_chain_task_told($row, $state, array("ok" => true, "note" => "One chain."))["note"],
	ws_ai_chain_task_told($row, $state, array("error" => "No.")),
	ws_ai_chain_told($row, $state, "visit", "create", array(), 0),
);');

	if ($out === null) { return; }

	list($change, $held, $job, $secret, $gone, $task, $once, $error, $new) = $out;
	pg_assert_contains('call propose_change now with action chain, every change in the order asked for, this one among them', $change);
	pg_assert_contains('the record\'s tag, <#order:7>, in its refs', $change);
	pg_assert_contains('Only a task about something else goes with propose_task', $change);
	pg_assert_contains('send the whole chain again with this as a step', $held);
	pg_assert_same(array('', '', ''), array($job, $secret, $gone), 'a job, and a kind or a deletion that is never a step');
	pg_assert_contains('Proposed. When the request also asks to change the record this task is about', $task);
	pg_assert_same('One chain.', $once, 'told once');
	pg_assert_same(array('error' => 'No.'), $error);
	pg_assert_false(strpos($new, '<#') !== false, 'a new record has no tag yet');
}

// The tool's own first lines, and the loop's use of the above.
function test_workspace_ai_asked_together_in_the_tool()
{
	$tools = pg_test_function_source('ws_ai_tools');
	pg_assert_contains('Two or more changes asked for together, on one record and what hangs on it, are one call too: action chain, its steps in the order asked for.', $tools);
	$propose = pg_test_function_source('ws_ai_propose_change');
	pg_assert_contains('$rest = ws_ai_chain_told($row, $state, $type, $action, $change[\'fields\']', $propose);
	pg_assert_contains('if the request also asks for a task, call propose_task', $propose, 'where no chain can be');
	pg_assert_contains('ws_ai_chain_task_told($row, $state, ws_ai_propose_task(', pg_test_function_source('ws_ai_tool_run'));
}
