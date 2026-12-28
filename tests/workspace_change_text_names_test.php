<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a proposed change whose text names records by their tags (a
 * task's description, a note) says their names on its card, alone and as a
 * step of a chain (ws_plain_field_named() in
 * includes/workspace/change_plain_fields.php), over the product's own code
 * from the proposal to the card (tests/helpers/change_form_reply_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** What a script returns over the site of the helper with its Workspace on; null where SQLite is missing. */
function _workspace_change_text_names_run($script)
{
	$before = 'db::$con = true;
		$GLOBALS["has"] = array_merge($GLOBALS["has"], array("ws_channels", "ws_messages", "ws_tasks", "ws_inbox", "ws_event_people", "user.manage_workspace_settings"));
		t_db("ALTER TABLE ws_profiles ADD COLUMN excluded INTEGER DEFAULT 0");
		t_db("INSERT INTO contacts (id, email_address, first_name) VALUES (33, \'m@example.com\', \'Size <M> & Co\')");
		$task = function ($description, $refs = array("form:70")) { return array("type" => "task", "action" => "create", "fields" => array("title" => "Call them", "description" => $description, "refs" => $refs)); };
		$tie = array("type" => "form", "action" => "contact", "id" => 70, "fields" => array("contact" => 30));
		$row = function ($fields, $name = "description") { return array_column($fields, "to", "name")[$name] ?? null; };
		$kept = function () { return array_column(json_decode((string) t_value("SELECT fields FROM ws_ai_changes ORDER BY id DESC LIMIT 1"), true), "to", "name"); };
		$alone = function ($change, $asker = 1) {
			$checked = ws_changes_input(array($change), $asker, 3);
			if (!$checked["ok"]) { return $checked["error"]; }
			ws_changes_store(array("id" => 1, "channel_id" => 3, "requested_by" => $asker), 9, $checked["rows"]);
			return (int) t_value("SELECT MAX(id) FROM ws_ai_changes");
		};
		';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($before . $script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

function test_workspace_change_text_names_a_chains_task_says_the_records()
{
	$out = _workspace_change_text_names_run('
		$chain = chain(array($tie, $task("Answer the question (<#form:70>).\n\nPerson: <#contact:30>.")));
		$card = ws_change_chain_card(ws_change_viewer_for_id(1), $chain);
		return array("card" => $row($card["steps"][1]["fields"]), "kept" => $kept()["description"], "refs" => $kept()["refs"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same('Answer the question (Repair request ABC123). Person: Ada.', $out['card']);
	pg_assert_same("Answer the question (<#form:70>).\n\nPerson: <#contact:30>.", $out['kept'], 'the task holds the tags, which its screen draws');
	pg_assert_same(array('form:70'), $out['refs']);
}

function test_workspace_change_text_names_a_card_of_its_own_says_them_too()
{
	$out = _workspace_change_text_names_run('
		$said = function ($text) use ($alone, $task, $row) { $id = $alone($task($text)); return is_int($id) ? $row(cards()[$id]["fields"]) : $id; };
		$whole = $alone($task("One <#contact:30>\n\nTwo"));
		return array(
			$said("Ask <#contact:33>"), $said("Ask Ada (<#contact:30>) today"), $said("Ask <#contact:999>"),
			$said("Ask &lt;#contact:30&gt; and #contact:32"), $kept()["description"], $said("5 < 7 & no tag, colour #aabbcc"),
			$row(ws_changes_map(ws_change_viewer_for_id(1), array(9), "message_id", $whole)[9][0]["fields"]),
		);');

	if ($out === null) {
		return;
	}

	pg_assert_same('Ask Size <M> & Co', $out[0], 'a name that looks like markup stands whole');
	pg_assert_same('Ask Ada today', $out[1], 'a name is not said twice');
	pg_assert_same('Ask Deleted record', $out[2]);
	pg_assert_same('Ask Ada and Cem', $out[3], 'a tag written loosely');
	pg_assert_same('Ask <#contact:30> and <#contact:32>', $out[4], 'is kept as the tag');
	pg_assert_same('5 < 7 & no tag, colour #aabbcc', $out[5]);
	pg_assert_same("One Ada\n\nTwo", $out[6], '"Compare" shows its lines');
}

function test_workspace_change_text_names_only_what_the_reader_may_open()
{
	$out = _workspace_change_text_names_run('
		t_db("ALTER TABLE user ADD COLUMN manage_workspace INTEGER DEFAULT 1");
		foreach (array("assign", "board", "settings") as $right) { t_db("ALTER TABLE user ADD COLUMN manage_workspace_" . $right . " INTEGER DEFAULT 0"); }
		$said = function ($person) use ($alone, $task, $row) { $id = $alone($task("Ask <#contact:30>"), $person); return is_int($id) ? $row(cards($person)[$id]["fields"]) : $id; };
		return array($said(1), $said(6));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Ask Ada', 'Ask Contact'), $out, 'who may not open contacts reads the kind, as in a message');
}

function test_workspace_change_text_names_other_texts()
{
	$out = _workspace_change_text_names_run('
		$event = array("name" => "Visit &lt;#contact:30&gt;", "location" => "At #contact:32");
		$fields = array("name" => array("text", 100, "Name", "name"), "location" => array("text", 100, "Location", "location"));
		$long = array("text" => array("long", 100, "Text", ""));
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/change_plain_fields.php");
		$me = ws_change_viewer_for_id(1);
		$note = array("text" => "See #contact:30");
		return array(
			ws_plain_fields_worded($me, "calendar_event", null, $event, $fields),
			ws_plain_fields_worded($me, "task_note", null, $note, $long),
			propose("reply", array("message" => "Dear &lt;#contact:30&gt;")),
			propose("reply", array("message" => "Dear Ada")),
			ws_ai_wk_check($me, "mail_reply", "create", null, array("conversation_id" => 5, "send" => true, "text" => "Dear <#contact:30>")),
		);');

	if ($out === null) {
		return;
	}

	$refused = 'The customer reads this text: write it without tags of people or records.';
	pg_assert_same(array('name' => 'Visit Ada', 'location' => 'At Cem'), $out[0], 'a calendar event holds the names');
	pg_assert_same(array('text' => 'See <#contact:30>'), $out[1], 'a note holds the tag');
	pg_assert_contains($refused, (string) $out[2], 'a customer is sent no tag, however it is written');
	pg_assert_same(true, is_int($out[3]));
	pg_assert_same($refused, $out[4]);
}
