<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit on a line of a person's talk with an assistant: what a
 * line carries for it, the hold while the edit box is open, the site's own
 * run that keeps a held or started-over request from answering the words
 * of before, Claude's fail route meeting the edit as its answer does, and
 * the talk's script (assets/js/pg_assistant_talk.js). Reading the rows
 * needs the database and is held in source here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_assistant_talk_edit_line_carries_edit()
{
	$mine = array('id' => 9, 'mine' => true, 'kind' => 'message', 'html' => '<p>Hi</p>', 'raw' => 'Hi', 'timestamp' => 1000,
		'can_edit' => true, 'edited' => true, 'edited_time' => '10:04');
	$line = ws_talk_line($mine, '', 1000);

	pg_assert_true($line['can_edit'], 'the person\'s own line may be edited');
	pg_assert_same('Hi', $line['raw'], 'the edit box starts from the words as written');
	pg_assert_true($line['edited'], 'an edited line is marked');
	pg_assert_same('10:04', $line['edited_time']);

	$answer = array('id' => 10, 'mine' => false, 'kind' => 'message', 'html' => '<p>Hello</p>', 'raw' => '', 'timestamp' => 1000, 'can_edit' => true);
	pg_assert_false(ws_talk_line($answer, '', 1000)['can_edit'], 'an answer gets no Edit');

	$quiet = array('id' => 11, 'mine' => true, 'kind' => 'system', 'html' => 'x', 'timestamp' => 1000, 'can_edit' => true);
	pg_assert_false(ws_talk_line($quiet, '', 1000)['can_edit'], 'a quiet line gets no Edit');

	$plain = ws_talk_line(array('id' => 12, 'mine' => true, 'kind' => 'message', 'html' => 'x', 'timestamp' => 1000), '', 1000);
	pg_assert_false($plain['can_edit'], 'no Edit unless the server allows it');
	pg_assert_false($plain['edited']);
	pg_assert_same('', $plain['raw']);
}

function test_assistant_talk_edit_site_run_refusal()
{
	$now = 2000;
	$in_hand = array('id' => 5, 'message_id' => 70, 'assist_job_id' => 0, 'status' => 'running', 'claimed_at' => 1500);

	pg_assert_same('', ws_edit_hold_site_refusal($in_hand, array('status' => 'running', 'claimed_at' => 1500, 'held_until' => 0), $now), 'the run it took answers');
	pg_assert_same('held', ws_edit_hold_site_refusal($in_hand, array('status' => 'running', 'claimed_at' => 1500, 'held_until' => 2100), $now), 'the edit box is open: the answer waits');
	pg_assert_same('restarted', ws_edit_hold_site_refusal($in_hand, array('status' => 'queued', 'claimed_at' => 0, 'held_until' => 0), $now), 'saved meanwhile: the request was started over on the new words');
	pg_assert_same('restarted', ws_edit_hold_site_refusal($in_hand, array('status' => 'running', 'claimed_at' => 1900, 'held_until' => 0), $now), 'started over and taken again by another run');
	pg_assert_same('', ws_edit_hold_site_refusal(array('id' => 5, 'message_id' => 70, 'claimed_at' => 1500, 'assist_job_id' => 3), array('status' => 'queued', 'claimed_at' => 0, 'held_until' => 2100), $now), 'a flow job\'s request is never held');
	pg_assert_same('', ws_edit_hold_site_refusal(array('id' => 5, 'message_id' => 0, 'claimed_at' => 1500), array('status' => 'queued', 'claimed_at' => 0, 'held_until' => 0), $now), 'nor one no message asked');
	pg_assert_same('', ws_edit_hold_site_refusal(array('id' => 5, 'message_id' => 70, 'status' => 'queued', 'claimed_at' => 0), array('status' => 'queued', 'claimed_at' => 0, 'held_until' => 0), $now), 'a request answered without a claim');
	pg_assert_same('', ws_edit_hold_site_refusal($in_hand, null, $now), 'a row gone is the caller\'s to handle');
}

function test_assistant_talk_edit_site_run_keeps_the_hold()
{
	$deliver = pg_test_function_source('ws_ai_deliver');
	$at = strpos($deliver, 'ws_edit_hold_site_refusal($asked, $row, time())');
	pg_assert_true($at !== false, 'an answer of the site\'s own run meets the hold and a save');
	pg_assert_true($at < strpos($deliver, 'ws_digest_ai_is_request($row)'), 'before anything is written');

	pg_assert_contains('ws_edit_hold_site_refusal($row, ws_ai_request_row($row[\'id\']), time())', pg_test_function_source('ws_ai_finish_fail'), 'nor is a failure written for the words of before');
	pg_assert_contains('" AND claimed_at = \'" . (int) $row[\'claimed_at\'] . "\'"', pg_test_function_source('ws_ai_save'), 'a step of the run before keeps no conversation on a request started over');
}

function test_assistant_talk_edit_claude_fail_meets_the_edit()
{
	$fail = pg_test_function_source('ws_api_claude_fail');
	$at = strpos($fail, 'ws_edit_hold_answer_guard($row');
	pg_assert_true($at !== false, 'a fail while held answers 409 editing, after a save 409 edited');
	pg_assert_true($at < strpos($fail, "SET status = 'failed'"), 'before the request is closed');
}

function test_assistant_talk_edit_held_said()
{
	pg_assert_contains("'held'    => ws_talk_held_name(\$open),", pg_test_function_source('pg_assistant_talk_sync'), 'the talk says the assistant waits');
	pg_assert_contains("\$data['held'] = ws_talk_held_name(\$open);", pg_test_function_source('pg_assistant_talk_open'));

	$words = pg_assistant_panel_words();

	foreach (array('edit', 'save', 'cancel', 'edited', 'edit_waiting', 'edit_field') as $key) {
		pg_assert_true(isset($words[$key]) && ($words[$key] !== ''), 'the word ' . $key);
	}

	pg_assert_contains('{name}', $words['edit_waiting']);
}

function test_assistant_talk_edit_script()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_contains('send({action: "ws_edit", message_id: item.id, body: text})', $js, 'Save goes through the Workspace\'s edit');
	pg_assert_contains('send({action: "ws_edit_hold", message_id: editing.id})', $js, 'the box holds and beats');
	pg_assert_contains('send({action: "ws_edit_hold", message_id: editing.id, release: 1})', $js, 'Cancel ends the hold');
	pg_assert_contains('if (item.can_edit && !closed) {', $js, 'Edit only on a line the server allows');
	pg_assert_contains('words.edit_waiting', $js);
	pg_assert_true(strpos($js, 'words.delete') === false, 'no Delete');
}
