<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cards a model leaves outside the chain they belong to
 * (includes/workspace/ai_chain_apart.php): the model is told once, what it
 * proposed stays kept meanwhile, and no card is lost or stands twice. A
 * stand-in provider plays the calls of a real model's runs over the real
 * proposing and the real end of an answer.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain_apart.php');

/**
 * A scene with the assistant's own proposing and the end of its answer.
 * $asked is the request; play($turns) runs the provider's calls one a turn
 * and returns what each was told, the proposals after each, and what stood
 * under the answer (null when it was not taken).
 *
 * @param string $scene
 * @param string $asked
 * @return mixed what it returned, null where PHP cannot be started
 */
function workspace_ai_chain_apart_ran($scene, $asked = '907C6BE240 numaralı form gönderisini kişisine bağla, müşteriyi kısa bir teşekkürle yanıtla ve onu aramam için bana bir görev oluştur.')
{
	$ran = pg_test_change_chain('
$GLOBALS["kinds"]["form"] = array("label" => "Submission", "tag" => "form", "actions" => array("update", "reply", "contact"), "names" => array("title"), "fields" => array(
	"title" => array("text", 50, "Title", "title"),
	"contact" => array("text", 50, "Contact", "place"),
	"body" => array("long", 5000, "Reply", ""),
));
$GLOBALS["kinds"]["task"] = array("label" => "Task", "tag" => "task", "actions" => array("create", "update"), "names" => array("title"), "fields" => array(
	"title" => array("text", 200, "Title", "title"),
	"description" => array("long", 5000, "Description", "place"),
	"assignees" => array("ids", "person", "Assigned to", ""),
	"refs" => array("task_refs", 20, "Tagged records", ""),
));
$GLOBALS["room"] = array("kind" => "assistant");
$GLOBALS["pdo"]->exec("INSERT INTO records (id, kind, title) VALUES (765, \'form\', \'907C6BE240\'), (760, \'form\', \'Another\'), (1, \'person\', \'Me\')");
function ws_task_ref_kinds() { return array("form", "contact", "message", "order"); }
function ws_ai_request_channel_id($row) { return (int) $row["channel_id"]; }
function ws_change_form_reply_check($viewer, $action, $record, $values) { return ""; }
function ws_change_form_reply_fill($viewer, $action, $record, $list) { return array("list" => $list, "error" => ""); }
function ws_ai_tool_groups() { return array("change" => array("words" => ' . var_export(ws_ai_tool_groups()['change']['words'], true) . ')); }
function ws_change_form_reply_warning($viewer, $action, $id, $values) { return ""; }
function ws_ai_propose_refusal($row, $state, $type) { return in_array($type, $GLOBALS["no_scope"] ?? array(), true) ? "No permission." : ""; }
function ws_ai_answer_place($row) { return array("alone" => true); }
function ws_change_item_show($type, $item, $most, $id) { return ws_change_show($type, $item["name"], is_array($item["to"]) ? implode(", ", $item["to"]) : $item["to"], $most); }
function ws_task_whole_sent($viewer, $action, $record, $fields) { return array("error" => "", "fields" => $fields); }
function ws_change_measures_unsaid($kind, $fields) { return ""; }
function ws_ai_mk_fields($fields) { return $fields; }
function ws_off_sale_told($rows, $viewer) { return array(); }
function ws_ai_viewer($id) { return null; }
function ws_team_ids() { return array(1, 2); }
function ws_tokens_normalise($text) { return $text; }
function ws_booking_move_half() { return ""; }
function ws_change_twins_told() { return ""; }
function ws_change_twins_left_told() { return ""; }
function ws_change_twins_whole($rows) { return array(); }
function ws_design_ai() { return false; }
function ws_digest_ai_is_request($row) { return !empty($row["digest"]); }
function ws_ai_tool_names() { return array(); }
function ws_change_twins_before($request, $types) { return array(); }
function ws_ai_test_site($row) { return false; }
function ws_talk_person_words($text) { return (string) $text; }
define("WS_AI_MAX_STEPS", 8);
define("WS_AI_MAX_ATTEMPTS", 3);
function ws_ai_denied_told($row, &$state, $text) { return ""; }
function ws_ai_claims_done($text, $state) { return false; }
function ws_ai_asks_for_task($state) { return false; }
function ws_contact_values_refusal($row, $error, $proposals) { return $error; }
function ws_ai_refused_told() { return ""; }
function ws_ai_tool_message($id, $result, $error = "") { return $error; }
function ws_ai_save($row, $state, $steps) { $GLOBALS["saved"] = $state; $GLOBALS["row"] = array("ai_steps" => $steps, "ai_state" => json_encode($state)) + $GLOBALS["row"]; }
function ws_ai_deliver($row, $text, $proposals) { $GLOBALS["under"] = $proposals; $GLOBALS["said"] = $text; return array("ok" => true); }
// What ws_ai_step() asks beside the cards, for a request nothing stands in the way of.
function ws_ai_refusal_last() { return ""; }
function ws_ai_loop_sentence($which) { return "sentence " . $which; }
function ws_request_step_ends($row) { return false; }
function ws_request_still_runs($row) { return true; }
function ws_content_rules_private_read($id, $read) { return false; }
function ws_content_rules_told($row, &$state) { return null; }
function ws_content_rules_hold(&$state, $name, $args, $step, $most) { return ""; }
function ws_content_rules_answer_read($row, &$state, $name, $args, $result) {}
function ws_ai_model() { return "stand-in"; }
function ws_talk_added_take($row, &$state) {}
function ws_ai_tools_offered($row, $state) { return array("tools"); }
function ws_ai_answer_rest_told($tools) { return $tools; }
function ws_ai_step_room($state, $tools) { return 100; }
function ws_ai_call_timeout() { return 60; }
function ws_ai_switched_off() { return false; }
function ws_ai_response_problem($response) { return $response["problem"] ?? ""; }
function ws_ai_quota_sentence($which) { return "sentence " . $which; }
function ws_ai_clean($text) { return trim($text); }
function ws_ai_text_calls($text) { return array(); }
function ws_ai_mentions_tools($text) { return false; }
function ws_ai_text_answer($text) { return $text; }
function ws_ai_file_parts_flush(&$state) {}
function ws_ai_answer_shaped($name, $args, $result) { return $result; }
function ws_side_read_hint($row, &$state, $name, $args, $result) { return ""; }
function ws_talk_job_settle($row) {}
function ws_talk_job_settled($row) {}
function ws_talk_job_answered($row, $more) {}
function ws_talk_work_tool($row, $name, $args, $result) { $GLOBALS["ran_as"] = $result; }
function ws_request_language_remind($state) { return $state; }
function ws_canvas_ai_tool_names() { return array(); }
function ws_page_ai_tool_names() { return array(); }
function ws_assistant_abilities() { return array("design" => array(), "voice" => array("send_voice_message"), "change" => array("propose_change", "propose_task", "propose_flow")); }
function ws_change_twins_refused_told($row, $state, $args) { return ""; }
function ws_assist_turns($row) { return 8; }
function ws_assist_words_note($row, $type, $action, $id, $fields) { return ""; }
function ws_assist_turn_ends($row, $state, $steps, $most) { return false; }
function ws_ai_finish_fail($row, $reason) { $GLOBALS["failed"] = $reason; }
function ws_ai_permission_tool_run($row, &$state, $name, $args)
{
	$GLOBALS["gate_read"] = $args;
	if ($name === "send_voice_message") { return empty($args["refused"]) ? array("ok" => true) : array("error" => "The voice message cannot be posted there."); }
	if ($name === "propose_flow") {
		if (!empty($args["refused"])) { return array("error" => "Not drafted yet."); }
		$state["proposals"]["flows"][] = array("type" => "flow", "action" => "draft");
		return array("ok" => true);
	}
	if ($name === "propose_task") { return ws_ai_chain_task_told($row, $state, ws_ai_propose_task($state, $args, $row)); }

	return ($name === "propose_change") ? ws_ai_propose_change($row, $state, $args) : array("read" => 1);
}
function ws_keeper_model_answered($row, $json, $now) {}
function ws_keeper_step_cost($row, $json) {}
function ws_ai_http($method, $path, $sent, $timeout)
{
	$GLOBALS["sent"][] = $sent;
	$turn = $GLOBALS["script"][count($GLOBALS["sent"]) - 1] ?? array(array("answer", array("text" => "Proposed.")));

	if (isset($turn["problem"])) { return $turn; }
	if (!isset($sent["tools"])) { $turn = "Proposed."; }

	$calls = array();
	foreach (is_array($turn) ? $turn : array() as $at => $call) { $calls[] = array("id" => count($GLOBALS["sent"]) . "_" . $at, "function" => array("name" => $call[0], "arguments" => json_encode($call[1] ?? array("id" => 1)))); }

	return array("json" => array("choices" => array(array("message" => array("content" => is_string($turn) ? $turn : "", "tool_calls" => $calls)))));
}
take("ai", array("ws_ai_finish_answer", "ws_ai_propose_change", "ws_ai_propose_task", "ws_ai_request_turns", "ws_ai_step", "ws_ai_final", "ws_ai_turn_order", "ws_ai_holds_answer", "ws_ai_quota_step_end", "ws_ai_quota_close", "ws_ai_written_answer"));
take("task_whole", array("ws_ai_task_whole_parts", "ws_ai_task_whole_fields", "ws_ai_task_whole_propose", "ws_task_whole_refs"));
take("assistant_talk_added", array("ws_talk_added_answer_hold", "ws_talk_added_answer_whole", "ws_talk_added_answer_tool"));
take("ai_change_fields");
take("ai_form_answers");
take("ai_standing", array("ws_ai_standing_id"));
take("ai_change_kinds", array("ws_ai_change_kinds_gate", "ws_ai_change_kinds_job", "ws_ai_change_kind_mapped"));
take("ai_request_asks", array("ws_ai_only_asks"));
take("ai_new_records");
take("ai_writes_at_once");
function ws_assist_trial_tool_kinds() { return array(); }
take("change_twins", array("ws_change_twin_draft", "ws_change_twin_row", "ws_change_twins_chain_told"));
take("ai_chain", array("ws_ai_propose_chain", "ws_ai_chain_told", "ws_ai_chain_task_told", "ws_ai_chain_beside"));
take("ai_chain_apart");
$row = &$GLOBALS["row"];
$state = &$GLOBALS["state"];
$row = array("id" => 1, "requested_by" => 1, "channel_id" => 3, "task_id" => 0, "assist_job_id" => 0);
$state = array("request" => ' . var_export($asked, true) . ', "messages" => array(), "proposals" => array());
function cards($proposals)
{
	$cards = array();
	$step = function ($one) { return $one["type"] . "." . $one["action"] . (isset($one["fields"]["title"]) ? " " . $one["fields"]["title"] : ""); };

	foreach ((array) ($proposals["tasks"] ?? array()) as $task) { $cards[] = "card " . $step(array("type" => "task", "action" => "create", "fields" => $task)); }
	foreach ((array) ($proposals["changes"] ?? array()) as $one) { $cards[] = isset($one["chain"]) ? "chain " . implode(", ", array_map($step, $one["chain"])) : "card " . $step($one); }

	return $cards;
}
function play($turns)
{
	global $row, $state;
	$out = array();

	foreach ($turns as $step => $turn) {
		list($tool, $args) = $turn;
		$row["ai_steps"] = $step;

		if ($tool === "answer") {
			$GLOBALS["under"] = null;
			$done = ws_ai_finish_answer($row, $state, $args["text"] ?? "Proposed.", $args["step"] ?? $step, "", "c" . $step, $args["proposals"] ?? null);
			$state = ($done === "done") ? $state : $GLOBALS["saved"];
			$out[] = ($done === "done") ? cards($GLOBALS["under"]) : end($state["messages"]);
			continue;
		}

		$told = ($tool === "propose_task") ? ws_ai_chain_task_told($row, $state, ws_ai_propose_task($state, $args, $row)) : ws_ai_propose_change($row, $state, $args);
		$out[] = $told + array("kept" => cards($state["proposals"]));
	}

	return $out;
}
// A whole request by ws_ai_step(): $script is what the model does a turn, each its
// calls, its words, or the problem the call ended with; answered after them.
function request($script, $with = array())
{
	global $row, $state;
	$keep = array($row, $state);
	$row = array("ai_steps" => 0, "ai_attempts" => 0, "ai_state" => json_encode(array("messages" => array(array("role" => "user", "content" => "Ask"))) + $state)) + $with + $row;
	$GLOBALS["script"] = $script;
	$GLOBALS["sent"] = array();
	$GLOBALS["under"] = $GLOBALS["failed"] = null;

	for ($most = 0; ($most < 20) && (ws_ai_step($row) === "step"); $most++) {
		if (($with["down after"] ?? 0) === count($GLOBALS["sent"])) { $row["ai_attempts"] = WS_AI_MAX_ATTEMPTS; }
	}

	$told = array();
	foreach ($GLOBALS["sent"] as $at => $sent) {
		// The hint came after the call before this one.
		if (!$told && (strpos(json_encode($sent["messages"]), "Asked for together") !== false)) { $told[] = $at + 1; }
	}
	$tools = array_map(function ($sent) { return isset($sent["tools"]) ? 1 : 0; }, $GLOBALS["sent"]);
	$out = array("calls" => count($tools), "told" => $told ? $told[0] : 0, "tools" => array_sum($tools), "under" => cards($GLOBALS["under"]), "failed" => $GLOBALS["failed"], "kept" => json_decode($row["ai_state"], true));
	unset($out["kept"]["messages"], $out["kept"]["proposals"], $out["kept"]["request"]);
	list($row, $state) = $keep;

	return $out;
}
$reads = function ($count) { return array_fill(0, $count, array(array("read_record"))); };
$tie = array("type" => "form", "action" => "contact", "id" => 765, "fields" => array("contact" => "44"));
$reply = array("type" => "form", "action" => "reply", "id" => 765, "fields" => array("body" => "Thank you."));
$call = array("title" => "Müşteriyi ara", "description" => "About <#form:765>", "assignees" => "1");
$task = array("type" => "task", "action" => "create", "fields" => array_diff_key($call, array("assignees" => 1)));
// As a real model writes it: the submission in words, its tag in refs alone.
$linked = array("description" => "Call the customer about the submission 907C6BE240", "refs" => array("<#contact:175>", "<#form:765>")) + $call;
$linked_task = array("type" => "task", "action" => "create", "fields" => array_diff_key($linked, array("assignees" => 1)));
' . $scene);

	return $ran['out'] ?? null;
}

// Runs 186 to 188: the task first, then a chain of the other two.
function test_workspace_ai_chain_apart_the_task_comes_into_the_chain()
{
	$out = workspace_ai_chain_apart_ran('return play(array(
		array("propose_task", $call),
		array("propose_change", array("chain" => json_encode(array($tie, $reply)))),
		array("propose_change", array("chain" => json_encode(array($tie, $reply, $task)))),
		array("answer", array("proposals" => 1)),
	));');

	if ($out === null) { return; }

	list($first, $chain, $whole, $under) = $out;
	pg_assert_true(!empty($first['ok']), json_encode($first));
	pg_assert_true(!empty($chain['ok']), json_encode($chain));
	pg_assert_contains('left outside it: task create new:1 "Müşteriyi ara". Call propose_change with action chain and the whole chain again, with this in it, in the order asked for', $chain['mend'] ?? '');
	pg_assert_contains('Or say in your answer why they stand apart', $chain['mend'] ?? '');
	pg_assert_false(strpos($chain['note'], 'Then call answer') !== false, 'one thing to do');
	pg_assert_same(array('card task.create Müşteriyi ara', 'chain form.contact, form.reply'), $chain['kept'], 'both stay kept while the model is asked');
	pg_assert_false(isset($whole['mend']), 'nothing stands beside it');
	pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara'), $whole['kept']);
	pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara'), $under);
}

// Runs 189 to 191: three cards one by one and no chain.
function test_workspace_ai_chain_apart_single_cards_become_a_chain()
{
	$out = workspace_ai_chain_apart_ran('return play(array(
		array("propose_change", $tie),
		array("propose_task", $call),
		array("propose_change", $reply),
		array("answer", array("proposals" => 3)),
		array("propose_change", array("chain" => array($tie, $reply, $task))),
		array("answer", array("proposals" => 1)),
	));');

	if ($out === null) { return; }

	pg_assert_same(array('card task.create Müşteriyi ara', 'card form.contact', 'card form.reply'), $out[2]['kept']);
	pg_assert_true(is_string($out[3]), 'the answer is not taken yet: ' . json_encode($out[3]));
	pg_assert_contains('form contact 765, form reply 765, task create new:1 "Müşteriyi ara". Call propose_change with action chain and all of them as its steps', is_string($out[3]) ? $out[3] : '');
	pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara'), $out[4]['kept']);
	pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara'), $out[5]);
}

// The task says which submission it is about in words, and ties it by refs
// alone, beside another record: before a chain, after one, and with none.
function test_workspace_ai_chain_apart_refs_tie_a_task_to_the_record()
{
	$out = workspace_ai_chain_apart_ran('$pair = array("propose_change", array("chain" => array($tie, $reply)));
	$whole = array("propose_change", array("chain" => array($tie, $reply, $linked_task)));
	$again = function ($turns) use (&$state) {
		$state["proposals"] = array();
		unset($state["chain_apart"], $state["new_last"]);
		return play($turns);
	};
	return array(
		"task first" => $again(array(array("propose_task", $linked), $pair, $whole, array("answer", array()))),
		"task last" => $again(array($pair, array("propose_task", $linked), array("answer", array()), $whole, array("answer", array()))),
		"cards" => $again(array(array("propose_change", $tie), array("propose_change", $reply), array("propose_task", $linked), array("answer", array()), $whole, array("answer", array()))),
	);');

	if ($out === null) { return; }

	$one = array('chain form.contact, form.reply, task.create Müşteriyi ara');
	$told = array('task first' => $out['task first'][1]['mend'] ?? '', 'task last' => $out['task last'][2], 'cards' => $out['cards'][3]);

	foreach ($told as $case => $text) {
		pg_assert_true(is_string($text) && ($text !== ''), $case . ' is told: ' . json_encode($text));
		pg_assert_contains('task create new:1', is_string($text) ? $text : '', $case);
		pg_assert_contains('a task is a step of type task, action create, with its title, description and the rest in fields, the record\'s tag in its refs', is_string($text) ? $text : '', $case);
		pg_assert_same($one, end($out[$case]), $case . ': one card of three');
	}
}

// One record in common ties a step, whatever else its refs name.
function test_workspace_ai_chain_apart_refs_of_a_step()
{
	$out = workspace_ai_chain_apart_ran('$with = function ($refs, $steps = null) use ($tie, $reply, $linked_task) {
		$linked_task["fields"]["refs"] = $refs;
		$checked = ws_changes_input(array(array("chain" => array_merge($steps ?? array($tie, $reply), array($linked_task)))), 1, 3);
		return $checked["ok"] ? $checked["rows"][0]["chain"]["about"] : "refused";
	};
	return array(
		$with(array("form:765")), $with(array("contact:175", "form:765")), $with("<#message:4> <#form:765>"),
		$with(array("form:760", "form:765")), $with(array("form:760")), $with(array("contact:175")), $with(array()),
		$with(array("form:765"), array($tie, array("id" => 760) + $reply)),
	);');

	if ($out === null) { return; }

	pg_assert_same(array('form:765', 'form:765', 'form:765', 'form:765', 'refused', 'refused', 'refused', 'refused'), $out);
}

// Runs 192 to 194: as the first, and the model keeps to its chain. It is
// told once, and the second time all is taken as it was sent.
function test_workspace_ai_chain_apart_is_told_once()
{
	$out = workspace_ai_chain_apart_ran('$same = array("propose_change", array("chain" => array($tie, $reply)));
	$out = play(array(array("propose_task", $call), $same, $same, array("answer", array())));
	$state["proposals"] = array();
	unset($state["chain_apart"]);
	return array($out, play(array(array("propose_change", $tie), array("propose_change", $reply), array("answer", array()), array("answer", array()))));');

	if ($out === null) { return; }

	list($chain, $single) = $out;
	pg_assert_true(isset($chain[1]['mend']));
	pg_assert_false(isset($chain[2]['mend']), 'told once');
	pg_assert_contains('still stand: task create new:1', $chain[2]['note']);
	pg_assert_same(array('card task.create Müşteriyi ara', 'chain form.contact, form.reply'), $chain[3], 'taken as it was sent');
	pg_assert_true(is_string($single[2]));
	pg_assert_same(array('card form.contact', 'card form.reply'), $single[3]);
}

// The card goes in the same write as the chain that holds it comes.
function test_workspace_ai_chain_apart_loses_and_doubles_nothing()
{
	$out = workspace_ai_chain_apart_ran('$first = array(array("propose_task", $call), array("propose_change", array("chain" => array($tie, $reply))));
	$again = function ($chain) use ($first, &$state) {
		$state["proposals"] = array();
		unset($state["chain_apart"], $state["new_last"]);
		$out = play(array_merge($first, array(array("propose_change", array("chain" => $chain)), array("answer", array()))));
		return array($out[2], $out[3]);
	};
	$named = function ($title, $new = "") use ($task) { return array("fields" => array("title" => $title, "description" => "About <#form:765>")) + $task + (($new !== "") ? array("new" => $new) : array()); };
	return array(
		"refused" => $again(array($tie, $reply, $named("never"))),
		"elsewhere" => $again(array($tie, array("id" => 760) + $reply, $task)),
		"renamed" => $again(array($tie, $reply, $named("Call the customer"))),
		"by its name" => $again(array($tie, $reply, $named("Call the customer", "1"))),
		"another name" => $again(array($tie, $reply, $named("Call the customer", "task"))),
		"two" => $again(array($tie, $reply, $task, $named("Write a report"))),
		"another kind" => $again(array($tie, $reply, array("type" => "note", "action" => "create", "fields" => array("title" => "About <#form:765>")))),
	);');

	if ($out === null) { return; }

	$before = array('card task.create Müşteriyi ara', 'chain form.contact, form.reply');

	foreach (array('refused', 'elsewhere') as $case) {
		pg_assert_true(isset($out[$case][0]['error']), $case);
		pg_assert_same($before, $out[$case][0]['kept'], $case . ': a chain that is not taken takes nothing');
		pg_assert_same($before, $out[$case][1], $case . ': under the answer');
	}

	foreach (array('renamed', 'by its name', 'another name') as $case) {
		pg_assert_same(array('chain form.contact, form.reply, task.create Call the customer'), $out[$case][1], $case);
	}

	pg_assert_contains('A step of the same kind took the place of: task create new:1 "Müşteriyi ara". When that is another record, propose it again.', $out['renamed'][0]['note']);
	pg_assert_false(strpos($out['by its name'][0]['note'], 'took the place') !== false);
	pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara, task.create Write a report'), $out['two'][1]);
	pg_assert_false(strpos($out['two'][0]['note'], 'took the place') !== false, 'the card went with its own step');
	pg_assert_same(array('card task.create Müşteriyi ara', 'chain form.contact, form.reply, note.create About <#form:765>'), $out['another kind'][1], 'a step of another kind stands for no task');
}

// Before anything was told a step called otherwise is another record.
function test_workspace_ai_chain_apart_untold_names_stay_names()
{
	$out = workspace_ai_chain_apart_ran('$other = array("fields" => array("title" => "Write a report", "description" => "About <#form:765>")) + $task;
	return play(array(array("propose_task", $call), array("propose_change", array("chain" => array($tie, $reply, $other)))));');

	if ($out === null) { return; }

	pg_assert_same(array('card task.create Müşteriyi ara', 'chain form.contact, form.reply, task.create Write a report'), $out[1]['kept']);
	pg_assert_contains('"Müşteriyi ara"', $out[1]['mend'] ?? '');
}

// Only what the chain could really hold is sent back.
function test_workspace_ai_chain_apart_only_what_a_chain_holds()
{
	$scene = '$run = function ($turns, $with = array()) use (&$state, &$row) {
		$keep = array($state, $row, $GLOBALS["rights"]);
		$state = ($with["state"] ?? array()) + $state;
		$row = ($with["row"] ?? array()) + $row;
		$GLOBALS["rights"] = $with["rights"] ?? array();
		$GLOBALS["no_scope"] = $with["no_scope"] ?? array();
		$out = play($turns);
		list($state, $row, $GLOBALS["rights"]) = $keep;
		$GLOBALS["no_scope"] = array();
		return end($out);
	};
	$chain = array("propose_change", array("chain" => array($tie, $reply)));
	$about = function ($text) use ($call) { return array("propose_task", array("description" => $text) + $call); };
	$steps = array($tie, $reply);
	foreach (array("a", "b", "c", "d", "e", "f") as $title) { $steps[] = array("type" => "note", "action" => "create", "fields" => array("title" => $title . " <#form:765>")); }
	$secret = array("type" => "secret", "action" => "create", "fields" => array("title" => "About <#form:765>"));
	return array(
		"held" => $run(array($about("<#form:765>"), $chain)),
		"no record" => $run(array($about("Call them"), $chain)),
		"another record" => $run(array($about("About <#form:760>"), $chain)),
		"held by refs" => $run(array(array("propose_task", $linked), $chain)),
		"refs of another record" => $run(array(array("propose_task", array("refs" => array("form:760", "contact:175")) + $linked), $chain)),
		"no right to the kind" => $run(array($about("<#form:765>"), $chain), array("rights" => array("task" => false))),
		"no permission of the application" => $run(array($about("<#form:765>"), $chain), array("no_scope" => array("task"))),
		"too many steps" => $run(array($about("<#form:765>"), array("propose_change", array("chain" => $steps)))),
		"too many changes" => $run(array($about("<#form:765>"), $chain), array("state" => array("changes_max" => 2))),
		"kept out" => $run(array(array("propose_change", $secret), $chain)),
		"two records" => $run(array(array("propose_change", $tie), array("propose_change", array("id" => 760) + $reply), array("answer", array()))),
		"one card" => $run(array(array("propose_change", $tie), array("answer", array()))),
		"a job" => $run(array(array("propose_change", $tie), array("propose_change", $reply), array("answer", array())), array("row" => array("assist_job_id" => 4))),
		"one apart, two together" => $run(array(array("propose_change", array("id" => 760) + $reply), array("propose_change", $tie), array("propose_change", $reply), array("answer", array()))),
	);';
	$out = workspace_ai_chain_apart_ran($scene);

	if ($out === null) { return; }

	pg_assert_true(isset($out['held']['mend']), json_encode($out['held']));
	pg_assert_true(isset($out['held by refs']['mend']), json_encode($out['held by refs']));

	foreach (array('no record', 'another record', 'refs of another record', 'no right to the kind', 'no permission of the application', 'too many steps', 'too many changes', 'kept out') as $case) {
		pg_assert_true(!empty($out[$case]['ok']), $case . ': ' . json_encode($out[$case]));
		pg_assert_false(isset($out[$case]['mend']), $case);
	}

	foreach (array('two records', 'one card', 'a job') as $case) {
		pg_assert_true(is_array($out[$case]), $case . ' is taken: ' . json_encode($out[$case]));
	}

	pg_assert_true(is_string($out['one apart, two together']));
	pg_assert_contains('one chain: form contact 765, form reply 765. ', (string) $out['one apart, two together']);
}

// The same calls, asked for apart: nothing is sent back.
function test_workspace_ai_chain_apart_leaves_what_was_asked_apart()
{
	foreach (array(
		'907C6BE240 numaralı form gönderisini kişisine bağla. Onu aramam için de bana bir görev oluştur.',
		'907C6BE240 gönderisini kişisine bağla, yanıtla ve bana bir görev oluştur, ama ayrı ayrı öner.',
	) as $asked) {
		$out = workspace_ai_chain_apart_ran('$plain = play(array(array("propose_change", $tie), array("propose_task", $call), array("answer", array())));
		$state["proposals"] = array();
		return array($plain, play(array(array("propose_change", $tie), array("propose_task", $linked), array("answer", array()))));', $asked);

		if ($out === null) { return; }

		pg_assert_same(array('card task.create Müşteriyi ara', 'card form.contact'), $out[0][2], $asked);
		pg_assert_same(array('card form.contact', 'card task.create Müşteriyi ara'), $out[1][2], $asked . ' (refs)');
	}
}

function test_workspace_ai_chain_apart_reads_what_was_asked_together()
{
	foreach (array(
		// The three of the issue.
		array(true, 3, '4BA55787C7 numaralı form gönderisini kişisine bağla, müşteriye bir teşekkür yanıtı gönder ve onu aramam için bana bir görev ver.'),
		array(true, 3, '907C6BE240 numaralı form gönderisini kişisine bağla, müşteriyi kısa bir teşekkürle yanıtla ve onu aramam için bana bir görev oluştur.'),
		array(true, 3, '2C7D44214D numaralı form gönderisini kişisine bağla, müşteriyi kısa bir teşekkürle yanıtla ve onu aramam için bana bir görev oluştur.'),
		array(true, 2, 'Fatura kes ve kâğıt irsaliyesini hazırla: sipariş 1707'),
		array(true, 3, 'Merhaba! Siparişi iptal et, müşteriye yaz ve bana görev aç. Teşekkürler.'),
		array(true, 2, 'Müşteri bugün aradı. Siparişi iptal et ve bana bir görev aç.'),
		array(true, 2, 'Cancel the order and open me a task. When is it paid back?'),
		array(true, 2, 'Bana "ayrı ayrı" adında bir görev aç ve siparişi iptal et.'),
		array(true, 2, 'Siparişi iptal et, ayrıca bana görev aç.'),
		// Sentences of their own.
		array(false, 2, 'Siparişi iptal et. Bana da bir görev aç.'),
		array(false, 2, "Siparişi iptal et
Bana bir görev aç"),
		array(false, 3, 'Gönderiyi kişisine bağla ve yanıtla. Bana da bir görev aç.'),
		array(false, 2, 'Change the address of the order. Open me a task about it.'),
		// Told to keep them apart.
		array(false, 2, 'Siparişi iptal et ve bana görev aç, ikisini ayrı ayrı öner.'),
		array(false, 2, 'Siparişi iptal et ve AYRI bir kartta görev aç.'),
		array(false, 2, 'Siparişi iptal et, görevi aç; tek tek onaylayacağım.'),
		array(false, 2, 'Cancel the order and open me a task, separately.'),
		array(false, 2, 'Cancel the order and open a task, I will apply them one by one.'),
		// Nothing is asked for.
		array(false, 2, 'Bu siparişin durumu nedir?'),
		array(false, 2, ''),
	) as $case) {
		pg_assert_same($case[0], ws_ai_apart_together($case[2], $case[1]), $case[2]);
	}
}

// However many calls the reading took, the hint is given and one chain comes:
// the answer with the 5th to the 8th call, whose last has no tools left, as in
// the three runs of issue #22312. It costs two calls at most, once.
function test_workspace_ai_chain_apart_is_told_however_long_the_reading_took()
{
	$out = workspace_ai_chain_apart_ran('$cards = array(array("propose_change", $tie), array("propose_change", $reply), array("propose_task", $linked));
	$whole = array(array("propose_change", array("chain" => array($tie, $reply, $linked_task))));
	$answer = array(array("answer", array("text" => "Proposed.", "proposals" => 3)));
	$out = array();
	foreach (array(3, 4, 5, 6) as $read) { $out[$read + 2] = request(array_merge($reads($read), array($cards, $answer, $whole))); }
	// The 8th: the answer would be the last call\'s, so the hint comes first.
	$out[8] = request(array_merge($reads(6), array($cards, $whole)));
	// As the run whose state was kept: a card again after a wrong name.
	$out["again"] = request(array_merge($reads(5), array(array($cards[0], $cards[1], array("propose_task", array("title" => "") + $linked)), array($cards[2]), $whole)));
	$out["words"] = request(array_merge($reads(5), array($cards, "Proposed.", $whole)));
	return $out;');

	if ($out === null) { return; }

	// Answered with the call => calls in all, the call that knew of the hint.
	foreach (array(5 => array(7, 6), 6 => array(8, 7), 7 => array(9, 8), 8 => array(9, 8), 'again' => array(9, 8), 'words' => array(9, 8)) as $case => $want) {
		pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara'), $out[$case]['under'], $case . ': one card');
		pg_assert_same($want, array($out[$case]['calls'], $out[$case]['told']), $case . ': ' . json_encode($out[$case]));
	}

	pg_assert_false(isset($out[5]['kept']['chain_turns']) || isset($out[6]['kept']['chain_turns']), 'nothing is added where two calls are left');
	pg_assert_same(1, $out[7]['kept']['chain_turns'] ?? null);
	pg_assert_same(1, $out[8]['kept']['chain_turns'] ?? null);
}

// No chain comes of the hint: each card stays under the answer, and the
// request ends within the two calls.
function test_workspace_ai_chain_apart_keeps_the_cards_when_no_chain_comes()
{
	$out = workspace_ai_chain_apart_ran('$cards = array(array("propose_change", $tie), array("propose_change", $reply), array("propose_task", $linked));
	$answer = array(array("answer", array("text" => "Proposed.", "proposals" => 3)));
	$never = array(array("propose_change", array("chain" => array($tie, array("id" => 760) + $reply))));
	$from = array("7" => array_merge($reads(5), array($cards, $answer)), "8" => array_merge($reads(6), array($cards)));
	$out = array();
	foreach ($from as $at => $turns) {
		$out[$at . " says why"] = request(array_merge($turns, array($answer)));
		$out[$at . " refused"] = request(array_merge($turns, array($never, $never, $never)));
		$out[$at . " reads on"] = request(array_merge($turns, $reads(9)));
	}
	$out["7 too large"] = request(array_merge($from["7"], array(array("problem" => "too_large"))));
	$out["7 out of reach"] = request($from["7"], array("down after" => 7));
	$out["never answered"] = request(array($cards), array("down after" => 1));
	return $out;');

	if ($out === null) { return; }

	$none = $out['never answered'];
	unset($out['never answered']);

	foreach ($out as $case => $ran) {
		sort($ran['under']);
		pg_assert_same(array('card form.contact', 'card form.reply', 'card task.create Müşteriyi ara'), $ran['under'], $case . ': ' . json_encode($ran));
		pg_assert_same(null, $ran['failed'], $case);
		pg_assert_true($ran['calls'] <= 9, $case . ' ends: ' . $ran['calls']);
	}

	pg_assert_same('sentence unreachable', $none['failed'], 'with no answer written the request fails as ever');
}

// The calls are added for the hint alone: not for cards that make no chain,
// for a job, or for what else asks whether a call is left.
function test_workspace_ai_chain_apart_turns_are_the_hints_alone()
{
	$out = workspace_ai_chain_apart_ran('$other = array("id" => 760) + $reply;
	$apart = array(array("propose_change", $tie), array("propose_change", $other));
	$cards = array(array("propose_change", $tie), array("propose_change", $reply));
	$answer = array(array("answer", array("text" => "Proposed.")));
	$out = array(
		"no chain" => request(array_merge($reads(5), array($apart, $answer))),
		"no chain, last" => request(array_merge($reads(6), array($apart))),
		"a job" => request(array_merge($reads(6), array($cards)), array("assist_job_id" => 4)),
		"nothing proposed" => request($reads(9)),
	);
	// A chain kept without the task, in one turn with an answer.
	$left = array(array("propose_task", $linked), array("propose_change", array("chain" => array($tie, $reply))), $answer[0]);
	$whole = array(array("propose_change", array("chain" => array($tie, $reply, $linked_task))));
	$out["left outside"] = request(array_merge($reads(6), array($left, $whole)));
	$rooms = array();
	foreach (array(3, 5, 6, 7) as $next) {
		$one = array("request" => $state["request"], "proposals" => array("changes" => array("a" => $tie, "b" => $reply)));
		ws_ai_apart_told($row, $one, null, $next);
		$rooms[] = array($one["chain_turns"] ?? 0, $next < ws_ai_request_turns($row, $one) - 2);
	}
	$out["rooms"] = $rooms;
	return $out;');

	if ($out === null) { return; }

	foreach (array('no chain' => 7, 'no chain, last' => 8, 'a job' => 8, 'nothing proposed' => 8) as $case => $calls) {
		pg_assert_same(array($calls, 0), array($out[$case]['calls'], $out[$case]['told']), $case . ': ' . json_encode($out[$case]));
		pg_assert_false(isset($out[$case]['kept']['chain_turns']), $case);
	}

	pg_assert_same(array('chain form.contact, form.reply, task.create Müşteriyi ara'), $out['left outside']['under'], json_encode($out['left outside']));
	pg_assert_same(9, $out['left outside']['calls']);
	// Turns added, and whether another hint finds room in the call after.
	pg_assert_same(array(array(0, true), array(0, true), array(0, false), array(1, false)), $out['rooms']);
}

// The files are loaded where they are used, and the one place each is asked.
function test_workspace_ai_chain_apart_is_asked_in_both_places()
{
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php'), 'ws_ai_apart_told($row, $state)'));
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), 'ws_ai_apart_told($row, $state, $settled[\'proposals\'], $steps + 1)'));
	pg_assert_true(ws_ai_holds_answer('propose_change', array('ok' => true, 'mend' => 'x')), 'the answer of the same turn waits');
}

// A flow refused beside an answer that tells of it: the answer waits, the
// model mends the call, and where it never does, the words are put right.
function test_workspace_ai_chain_apart_a_refused_flow_holds_the_answer()
{
	$out = workspace_ai_chain_apart_ran('$told = array("answer", array("text" => "I prepared a flow draft."));
	$refused = array("propose_flow", array("refused" => 1));
	$play = function ($script) {
		$GLOBALS["said"] = "";
		$ran = request($script);
		return array("calls" => $ran["calls"], "flows" => count($GLOBALS["under"]["flows"] ?? array()), "said" => $GLOBALS["said"]);
	};
	return array(
		"mended" => $play(array(array($refused, $told), array(array("propose_flow", array("name" => "x"))), array($told))),
		"mended with its answer" => $play(array(array($refused, $told), array(array("propose_flow", array("name" => "x")), $told))),
		"kept at once" => $play(array(array(array("propose_flow", array("name" => "x")), $told))),
		"never mended" => $play(array(array($refused, $told), array($told), array($told))),
	);', 'Prepare a flow that sets the price on 5 January');

	if ($out === null) { return; }

	pg_assert_same(array('calls' => 3, 'flows' => 1, 'said' => 'I prepared a flow draft.'), $out['mended']);
	pg_assert_same(array('calls' => 2, 'flows' => 1, 'said' => 'I prepared a flow draft.'), $out['mended with its answer']);
	pg_assert_same(array('calls' => 1, 'flows' => 1, 'said' => 'I prepared a flow draft.'), $out['kept at once']);
	pg_assert_same(array(3, 0), array($out['never mended']['calls'], $out['never mended']['flows']));
	pg_assert_contains('No proposal stands under this answer.', $out['never mended']['said']);
}

// A tool that writes at once, refused beside an answer that tells of it: the
// answer waits once; what is claimed after that gets the plain line.
function test_workspace_ai_chain_apart_a_refused_write_holds_the_answer()
{
	$out = workspace_ai_chain_apart_ran('$told = array("answer", array("text" => "I sent the voice message."));
	$open = array("answer", array("text" => "The voice message could not be sent there."));
	$refused = array("send_voice_message", array("refused" => 1));
	$sent = array("send_voice_message", array("text" => "x"));
	$play = function ($script, $with = array()) {
		$GLOBALS["said"] = "";
		$ran = request($script, $with);
		return array($ran["calls"], $GLOBALS["said"]);
	};
	return array(
		"open" => $play(array(array($refused, $told), array($open))),
		"claimed" => $play(array(array($refused, $told), array($told))),
		"claimed in words" => $play(array(array($refused, $told), "I sent the voice message.")),
		"mended" => $play(array(array($refused, $told), array($sent), array($told))),
		"one of two" => $play(array(array($sent, $refused, $told), array($told))),
		"the other first" => $play(array(array($refused, $sent, $told), array($told))),
		"sent" => $play(array(array($sent, $told))),
		"job" => $play(array(array($refused, $told), array($told)), array("assist_job_id" => 4)),
		"never ends" => $play(array_fill(0, 9, array($refused, $told))),
	);', 'Tell the channel by voice');

	if ($out === null) { return; }

	$line = 'No voice message was sent.';
	pg_assert_same(array(2, 'The voice message could not be sent there.'), $out['open']);
	pg_assert_same(array(2, "I sent the voice message.\n\n" . $line), $out['claimed']);
	pg_assert_same(array(2, "I sent the voice message.\n\n" . $line), $out['claimed in words']);
	pg_assert_same(array(3, 'I sent the voice message.'), $out['mended']);
	pg_assert_same(array(2, 'I sent the voice message.'), $out['one of two'], 'told of the refusal once');
	pg_assert_same(array(2, 'I sent the voice message.'), $out['the other first']);
	pg_assert_same(array(1, 'I sent the voice message.'), $out['sent']);
	pg_assert_same(array(2, $line . "\n\nI sent the voice message."), $out['job'], 'a list keeps the first sentences');
	pg_assert_contains($line, $out['never ends'][1], 'the last turns go out, with the line');
}

// The form's own field by its name, through the whole turn of a made-up
// provider: the card stands as with answers, and a wrong name is told.
function test_workspace_ai_chain_apart_a_forms_field_by_its_name_is_proposed()
{
	$out = workspace_ai_chain_apart_ran('$GLOBALS["kinds"]["form"]["fields"]["answers"] = array("object", 5000, "Answers", "place");
	$GLOBALS["pdo"]->exec("CREATE TABLE forms (id INT, page_id INT)");
	$GLOBALS["pdo"]->exec("INSERT INTO forms VALUES (765, 7)");
	$GLOBALS["pdo"]->exec("CREATE TABLE form_fields (id INT, page_id INT, name TEXT, type TEXT, sort_order INT)");
	$GLOBALS["pdo"]->exec("INSERT INTO form_fields VALUES (1, 7, \'note\', \'text area\', 1)");
	function ws_answer_form_open($viewer, $form_id) { return $form_id === 7; }
	function ws_answer_types($record, $fields) { return array(); }
	function ws_answer_dates_read($answers, $types, $typed) { return array("error" => "", "answers" => $answers); }
	function ws_answers_pointed($asker, $answers, $form_id, $new) { return array("error" => "", "answers" => $answers); }
	function ws_answers_several($answers, $form_id, $record) { return array("error" => "", "answers" => $answers); }
	$told = function ($seen, $field, $value) use (&$state) {
		$keep = $state;
		$state["seen"] = $seen;
		$out = request(array(array(array("propose_change", array("type" => "form", "action" => "update", "id" => 765, "field" => $field, "value" => $value)))));
		$state = $keep;
		return array($out["under"], $GLOBALS["gate_read"], $GLOBALS["ran_as"]);
	};
	return array($told(array("form:765"), "note", "Hi"), $told(array("form:765"), "answers", "{\"note\":\"Hi\"}"), $told(array("form:765"), "nothing", "Hi"), $told(array(), "nothing", "Hi"));');

	if ($out === null) { return; }

	list($named, $answers, $wrong, $unread) = $out;
	pg_assert_same(array('field' => 'answers', 'value' => '{"note":"Hi"}'), array_intersect_key($named[1], array('field' => 1, 'value' => 1)));
	pg_assert_same(array('card form.update'), $named[0], json_encode($named[2]));
	pg_assert_same($answers, $named);
	pg_assert_same(array(), $wrong[0]);
	pg_assert_contains('"nothing" is no field of this form, nor one of the record. A form\'s answers go together in field answers', $wrong[2]['error'] ?? '');
	pg_assert_same(array(), $unread[0]);
	pg_assert_true(!empty($unread[2]['error']) && (strpos($unread[2]['error'], 'no field of this form') === false), json_encode($unread[2]));
}
