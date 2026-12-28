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
function ws_ai_request_turns($row, $state) { return 12; }
function ws_ai_denied_told($row, &$state, $text) { return ""; }
function ws_ai_claims_done($text, $state) { return false; }
function ws_ai_asks_for_task($state) { return false; }
function ws_contact_values_refusal($row, $error, $proposals) { return $error; }
function ws_ai_refused_told() { return ""; }
function ws_ai_tool_message($id, $result, $error = "") { return $error; }
function ws_ai_save($row, $state, $steps) { $GLOBALS["saved"] = $state; }
function ws_ai_deliver($row, $text, $proposals) { $GLOBALS["under"] = $proposals; return array("ok" => true); }
take("ai", array("ws_ai_finish_answer", "ws_ai_propose_change", "ws_ai_propose_task"));
take("task_whole", array("ws_ai_task_whole_parts", "ws_ai_task_whole_fields", "ws_ai_task_whole_propose", "ws_task_whole_refs"));
take("ai_change_fields");
take("ai_standing", array("ws_ai_standing_id"));
take("ai_change_kinds", array("ws_ai_change_kinds_gate"));
take("ai_request_asks", array("ws_ai_only_asks"));
take("ai_new_records");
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
		pg_assert_contains('a task is a step of type task, action create, with its title, description and the rest in fields, the record\'s tag in its description or refs', is_string($text) ? $text : '', $case);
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
		"no turn left" => $run(array(array("propose_change", $tie), array("propose_change", $reply), array("answer", array("step" => 11)))),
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

	foreach (array('two records', 'one card', 'no turn left', 'a job') as $case) {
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

// The files are loaded where they are used, and the one place each is asked.
function test_workspace_ai_chain_apart_is_asked_in_both_places()
{
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php'), 'ws_ai_apart_told($row, $state)'));
	pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), 'ws_ai_apart_told($row, $state, $settled[\'proposals\'])'));
	pg_assert_true(ws_ai_holds_answer('propose_change', array('ok' => true, 'mend' => 'x')), 'the answer of the same turn waits');
}
