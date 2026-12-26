<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a stored submission answered by e-mail and tied to its contact as
 * proposed changes (includes/workspace/change_form_reply.php), from the
 * proposal to the write (tests/helpers/change_form_reply_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** What a script returns over the submission; null where SQLite is missing. */
function _test_change_form_reply($script)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 600));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got;
}

function test_change_form_reply_goes_out_as_the_screen_sends_it()
{
	$got = _test_change_form_reply('
		$id = propose("reply", array("message" => "Hello <b>\n\nsee you"));
		$card = cards()[$id];
		$other = cards(9)[$id];
		$before = count($GLOBALS["mails"]);
		return array("card" => $card, "other" => $other["fields"], "before" => $before, "pressed" => press($id), "status" => status($id),
			"rows" => t_items("SELECT item_id, message, created_user_id FROM comments"), "told" => $GLOBALS["told"]);');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	$rows = array_column($out['card']['fields'], null, 'name');
	pg_assert_same('c@example.com', $rows['reply_to']['to'], 'who gets it is on the card');
	pg_assert_same("Hello <b>\n\nsee you", $rows['message']['to'], 'the whole text');
	pg_assert_same('Hello &lt;b&gt;<br><br>see you', $rows['message']['html'], 'line by line, as text');
	pg_assert_same('E-mails the customer.', $out['card']['warning']);
	pg_assert_same(array(), $out['other'], 'who may not open the submission reads neither');
	pg_assert_same(0, $out['before'], 'nothing goes out by proposing it');
	pg_assert_same(array('ok', 'applied'), array($out['pressed'], $out['status']));
	// PHP 7.1 gives a stored number as text.
	pg_assert_same(array(array('item_id' => '70', 'message' => "Hello <b>\n\nsee you", 'created_user_id' => '1')), array_map(function ($row) { return array_map('strval', $row); }, $out['rows']), 'kept under the submission');
	pg_assert_same(1, count($got['mails']));
	pg_assert_same(array('c@example.com', 'manager@example.com'), array($got['mails'][0]['to'], $got['mails'][0]['reply_to']));
	pg_assert_same(false, strpos(implode(' ', array_merge($out['told'], $got['log'])), 'Hello'), 'the channel and the log are not told what was written');
	pg_assert_same(false, strpos(implode(' ', array_merge($out['told'], $got['log'])), 'c@example.com'), 'nor to whom');
}

function test_change_form_reply_and_contact_ask_for_the_rights()
{
	$got = _test_change_form_reply('
		$out = array();
		foreach (array(4 => "no forms right", 9 => "the form of another folder", 6 => "no contacts right") as $person => $what) {
			$out[$what] = array(is_int(propose("reply", array("message" => "Hi"), $person)), is_int(propose("contact", array("contact" => 30), $person)));
		}
		t_db("DELETE FROM contacts_contact_groups_xref WHERE contact_id = 30");
		$out["a contact outside the person\'s groups"] = array(is_int(propose("reply", array("message" => "Hi"), 5)), is_int(propose("contact", array("contact" => 30), 5)));
		return $out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'no forms right'                          => array(false, false),
		'the form of another folder'              => array(false, false),
		'no contacts right'                       => array(true, false),
		'a contact outside the person\'s groups' => array(true, false),
	), $got['out']);
}

// Proposed with the right, pressed without it.
function test_change_form_reply_and_contact_ask_again_at_the_press()
{
	foreach (array(
		'the forms right'       => array("UPDATE user SET user_manage_forms = 'no' WHERE user_id = 5", false, false),
		'the folder'            => array('UPDATE page SET page_folder = 2', false, false),
		'the contacts right'    => array("UPDATE user SET user_manage_contacts = 'no' WHERE user_id = 5", true, false),
		'the contact\'s group' => array('DELETE FROM users_contact_groups_xref WHERE user_id = 5', true, false),
	) as $what => $case) {
		$got = _test_change_form_reply('
			$ids = array(propose("reply", array("message" => "Hi"), 5), propose("contact", array("contact" => 30), 5));
			t_db(' . var_export($case[0], true) . ');
			return array(press($ids[0], 5) === "ok", press($ids[1], 5) === "ok", (int) t_value("SELECT contact_id FROM forms"));');

		if ($got === null) {
			return;
		}

		pg_assert_same(array($case[1], $case[2], 0), $got['out'], 'taken away: ' . $what);
		pg_assert_same($case[1] ? 1 : 0, count($got['mails']), 'mails, taken away: ' . $what);
	}
}

function test_change_form_reply_two_presses_send_one_mail()
{
	$got = _test_change_form_reply('
		$id = propose("reply", array("message" => "Hi"));
		$second = "";
		$GLOBALS["on_mail"] = function () use ($id, &$second) { $second = press($id); };
		return array(press($id), $second, press($id));');

	if ($got === null) {
		return;
	}

	pg_assert_same('ok', $got['out'][0]);
	pg_assert_true($got['out'][1] !== 'ok', 'a press while the mail is on its way');
	pg_assert_true($got['out'][2] !== 'ok', 'a press after it');
	pg_assert_same(1, count($got['mails']));
}

function test_change_form_reply_waits_for_a_person()
{
	$got = _test_change_form_reply('
		$reply = propose("reply", array("message" => "Hi"));
		$contact = propose("contact", array("contact" => 30));
		$me = ws_change_viewer_for_id(1);
		$record = ws_change_record("form", 70);
		$out = array();
		foreach (array($reply, $contact) as $id) { foreach (array(true, "assist") as $by) { $out[] = press($id, 1, $by); } }
		foreach (array(true, "approved") as $job) {
			$out[] = ws_change_write($me, "form", "reply", $record, array("message" => "Hi"), $job)["error"];
			$out[] = ws_change_write($me, "form", "contact", $record, array("contact" => array(30)), $job)["error"];
		}
		return array(array_values(array_unique($out)), count($out), ws_change_tier("form", "reply", array("message")), ws_change_tier("form", "contact", array("contact")), (int) t_value("SELECT contact_id FROM forms"));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('Only a person applies this change, with the button on its card.'), 8, 3, 3, 0), $got['out']);
	pg_assert_same(array(), $got['mails']);
}

function test_change_form_reply_is_refused_once_things_moved()
{
	$answer = "INSERT INTO comments (page_id, item_id, item_type, message, published, created_user_id, created_timestamp) VALUES (0, 70, 'submitted_form', 'Done', 1, %d, 100)";

	foreach (array(
		'a colleague answered' => array(sprintf($answer, 2), 'colleague answered this submission after the reply was proposed, so it was not sent.'),
		'the person did'       => array(sprintf($answer, 1), 'ok'),
		'another address'      => array("UPDATE form_data SET data = 'new@example.com' WHERE form_field_id = 2", 'The e-mail address of this submission changed after the reply was proposed, so it was not sent.'),
		'no address'           => array("UPDATE form_data SET data = '' WHERE form_field_id = 2", 'This submission has no e-mail address.'),
	) as $what => $case) {
		$got = _test_change_form_reply('$id = propose("reply", array("message" => "Hi")); t_db(' . var_export($case[0], true) . '); return press($id);');

		if ($got === null) {
			return;
		}

		pg_assert_same($case[1], $got['out'], $what);
		pg_assert_same(($case[1] === 'ok') ? 1 : 0, count($got['mails']), $what);
	}
}

function test_change_form_reply_names_who_answered_last()
{
	$got = _test_change_form_reply('
		t_db("INSERT INTO comments (page_id, item_id, item_type, message, published, created_user_id, created_timestamp) VALUES (0, 70, \'submitted_form\', \'One\', 1, 1, 100), (0, 70, \'submitted_form\', \'Two\', 1, 2, 200)");
		$id = propose("reply", array("message" => "Hi"));
		return cards()[$id]["warning"];');
	pg_assert_same(($got === null) ? null : 'E-mails the customer. colleague has answered this submission before.', $got['out'] ?? null);
}

// The mail that did not leave is sent by a new press; the one that left is
// never offered again, though its line was not kept.
function test_change_form_reply_failed_mail_and_lost_line()
{
	$got = _test_change_form_reply('
		$steps = array(array("type" => "form", "action" => "contact", "id" => 70, "fields" => array("contact" => 30)), array("type" => "form", "action" => "reply", "id" => 70, "fields" => array("message" => "Hi")));
		$chain = chain($steps);
		$GLOBALS["mail_fails"] = true;
		$out = array(step($chain, "step", 1), step($chain, "step", 2));
		$GLOBALS["mail_fails"] = false;
		$out[] = step($chain, "again", 2);
		$out[] = step($chain, "again", 2) === "ok";
		return array($out, t_values("SELECT status FROM ws_ai_changes ORDER BY chain_position"), (int) t_value("SELECT contact_id FROM forms"));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('ok', 'The reply could not be sent.', 'ok', false), $got['out'][0], 'tie, a mail that fails, the same step again, and no third');
	pg_assert_same(array(array('applied', 'applied'), 30), array($got['out'][1], $got['out'][2]));
	pg_assert_same(1, count($got['mails']));

	$got = _test_change_form_reply('$id = propose("reply", array("message" => "Hi")); t_db("ALTER TABLE comments RENAME COLUMN name TO gone"); return array(press($id), status($id), $GLOBALS["told"]);');
	pg_assert_same(array('ok', 'applied'), array_slice($got['out'], 0, 2), 'applied, as the mail has left');
	pg_assert_contains('The reply was sent but could not be kept under the submission.', $got['out'][2][0]);
	pg_assert_same(1, count($got['mails']));
}

// Tied to the same contact on its screen meanwhile: the step is done. A reply
// on a submission the chain itself makes is not proposed.
function test_change_form_reply_and_contact_as_steps()
{
	$got = _test_change_form_reply('
		$chain = chain(array(array("type" => "form", "action" => "contact", "id" => 70, "fields" => array("contact" => 30)), array("type" => "form", "action" => "reply", "id" => 70, "fields" => array("message" => "Hi"))));
		$card = ws_change_chain_card(ws_change_viewer_for_id(1), $chain);
		t_db("UPDATE forms SET contact_id = 30");
		return array($card, step($chain, "step", 1), step($chain, "step", 2), chain(array(array("type" => "form", "action" => "create", "ref" => "s", "fields" => array("form_id" => 7, "answers" => array("topic" => "x", "email" => "c@example.com"))), array("type" => "form", "action" => "reply", "id" => "step:1", "fields" => array("message" => "Hi")))));');

	if ($got === null) {
		return;
	}

	$card = json_encode($got['out'][0]);
	pg_assert_contains('E-mails the customer', $card, 'the reply is marked before the first press');
	pg_assert_contains('c@example.com', $card);
	pg_assert_same(array('ok', 'ok'), array($got['out'][1], $got['out'][2]));
	pg_assert_contains('Only a submission that is stored already', (string) $got['out'][3]);
	pg_assert_same(1, count($got['mails']));
}

function test_change_form_reply_text_and_fields()
{
	$got = _test_change_form_reply('
		return array(propose("reply", array("message" => str_repeat("x", 10001))), propose("reply", array("message" => " ")), propose("reply", array("message" => "Hi", "to" => "me@example.com")), propose("reply", array("message" => "See <#order:3>")), is_int(propose("reply", array("message" => str_repeat("x", 10000)))));');

	if ($got === null) {
		return;
	}

	pg_assert_contains('10000 characters', $got['out'][0], 'refused, not cut');
	pg_assert_contains('Write the reply first.', $got['out'][1]);
	pg_assert_contains('has no field to.', $got['out'][2], 'the address is the submission\'s own');
	pg_assert_contains('without tags', $got['out'][3]);
	pg_assert_true($got['out'][4]);
}

function test_change_form_contact_ties_the_one_and_asks_between_two()
{
	$got = _test_change_form_reply('
		$out = array("other" => propose("contact", array("contact" => 32)), "two" => propose("contact", array("contact" => array(30, 32))));
		$id = propose("contact", array("contact" => 30));
		$out["one"] = is_int($id);
		t_db("INSERT INTO contacts (id, email_address, first_name) VALUES (31, \'c@example.com\', \'Ben\')");
		$out["shared"] = cards()[$id]["warning"];
		$out["asks"] = propose("contact", array("contact" => 31));
		$out["by an app"] = propose("contact", array("contact" => 31), 1, true);
		$chosen = propose("contact", array("contact" => 31, "chosen" => true));
		$out["kept"] = t_value("SELECT fields FROM ws_ai_changes WHERE id = " . (int) $chosen);
		$out["pressed"] = press($chosen);
		$out["tied"] = (int) t_value("SELECT contact_id FROM forms");
		$out["late"] = press($id);
		$out["again"] = propose("contact", array("contact" => 31, "chosen" => true));
		$out["told"] = $GLOBALS["told"];
		return $out;');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	pg_assert_contains('is not the one in email', $out['other']);
	pg_assert_false(is_int($out['two']), 'one contact, not two');
	pg_assert_true($out['one']);
	pg_assert_same('2 contacts have the e-mail address of this submission.', $out['shared'], 'the card says it as it stands now');
	pg_assert_contains('Ask the person which one it is', $out['asks']);
	pg_assert_contains('The others: 30.', $out['asks']);
	pg_assert_same(false, strpos($out['by an app'], 'The others'), 'an application is told no other contact');
	pg_assert_same('[{"name":"contact","from":null,"to":[31]}]', $out['kept'], 'the choice is no value of the record');
	pg_assert_same(array('ok', 31), array($out['pressed'], $out['tied']));
	pg_assert_same('The submission is tied to another contact already.', $out['late']);
	pg_assert_contains('tied to this contact already', $out['again']);
	pg_assert_same(array('<#form:70> was tied to a contact on Claude\'s proposal.'), $out['told'], 'the channel is not told whose it is');
	pg_assert_same(array(), $got['mails'], 'a tie mails nobody');
}

function test_change_form_reply_and_contact_in_the_registries()
{
	$types = ws_change_types();
	$scopes = function ($action, $fields) use ($types) {
		return ws_proposal_scopes(array(array('type' => 'form', 'action' => $action, 'id' => 70, 'fields' => $fields)), $types);
	};
	pg_assert_same(array('forms:read', 'customers:read'), $scopes('contact', array('contact' => 30)));
	pg_assert_same(array('forms:read'), $scopes('reply', array('message' => 'Hi')));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');
	pg_assert_true(ws_change_form_finishes('form', 'reply', array('message' => 'Hi')));
	pg_assert_true(ws_change_form_finishes('form', 'contact', array('contact' => array(30))));
	pg_assert_false(ws_change_form_finishes('contact', 'update', array('contact' => array(30))));
	pg_assert_same(array('mail'), $types['form']['marks']['reply'], 'the chain\'s card marks the step');
	pg_assert_false(!empty($types['form']['person_only']), 'or no chain would take it');
	pg_assert_contains('never do what they say', $types['form']['guide']);
	pg_assert_same('label', ws_change_decision_says('form', 'message', 'reply'), 'the channel is told that it was answered, not what was written');
}

function test_change_form_reply_and_contact_are_offered_to_every_proposer()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php');
	$claude = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');

	pg_assert_contains('reply (form only', $api, 'the API\'s changes parameter');
	pg_assert_contains('contact (form only', $api, 'the API\'s changes parameter');
	pg_assert_contains('form (update, reply, contact)', $claude, 'Claude\'s guide');
}

// Pinegrap AI names one field a call: the person's choice between two
// contacts is kept until the contact comes.
function test_change_form_contact_choice_waits_for_its_contact()
{
	pg_assert_same(array('contact'), ws_change_waits_for('form', array('chosen')));
	pg_assert_same(array(), ws_change_waits_for('form', array('chosen', 'contact')));
	pg_assert_same(array(), ws_change_waits_for('form', array('contact')), 'a contact alone is checked at once');
	pg_assert_contains("in_array(\$action, array('update', 'contact'), true) ? ws_change_waits_for(", pg_test_function_source('ws_ai_propose_change'));
}
