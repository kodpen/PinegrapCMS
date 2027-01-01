<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one e-mail conversation several colleagues handle at once
 * (includes/workspace/mail_later.php, mail_reply.php, mail_status.php,
 * mail_remind.php, mail_pane.php): an answer that did not leave is no
 * answer, one written or a state changed on an old screen is asked about,
 * and the times are those of the mails that left. No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');

// ── An answer that did not leave ─────────────────────────────────────────

function test_workspace_mail_three_first_answer_of_a_colleague_stays()
{
	$conversation = array('status' => 'waiting', 'first_reply_at' => 1000, 'last_out_at' => 1000);
	$item = array('created_at' => 1000);

	pg_assert_same(array('status' => 'waiting', 'first_reply_at' => 4000, 'last_out_at' => 4000),
		ws_mail_undo_conversation_fields($conversation, $item, 4000, 'out', 4000), 'a colleague\'s answer becomes the first');
	pg_assert_same(500, ws_mail_undo_conversation_fields(array('first_reply_at' => 500) + $conversation, $item, 4000, 'out', 500)['first_reply_at'], 'an earlier one stays');
	pg_assert_same(0, ws_mail_undo_conversation_fields(array('first_reply_at' => 2000) + $conversation, $item, 0, 'in', 0)['first_reply_at'], 'nobody else answered, whatever time it was given');
}

function test_workspace_mail_three_unsent_answer_wiring()
{
	pg_assert_contains('ws_mail_answer_not_left($item', pg_test_function_source('ws_mail_later_cancel'), 'Cancel sending');
	pg_assert_contains('ws_mail_answer_outcome($item', pg_test_function_source('ws_mail_send_outcome'), 'the queue gave up');
	pg_assert_contains('ws_mail_answer_not_left($item', pg_test_function_source('ws_mail_answer_outcome'), 'the queue gave up');
	pg_assert_contains('ws_mail_answer_leaves($item', pg_test_function_source('ws_mail_resend'), 'Send again');
	pg_assert_contains('ws_mail_refused_sql()', pg_test_function_source('ws_mail_undo_conversation'), 'another mail that did not leave is no answer either');
	pg_assert_contains('!ws_mail_refused($mail)', pg_test_function_source('ws_mail_items_map'), 'nor its writer the one who answered');
}

// ── The time an answer leaves ────────────────────────────────────────────

function test_workspace_mail_three_answer_leaves()
{
	$item = array('created_at' => 1000);
	$conversation = array('status' => 'waiting', 'first_reply_at' => 1000, 'last_out_at' => 1000, 'last_in_at' => 900);

	pg_assert_same(array('status' => 'waiting', 'first_reply_at' => 9000, 'last_out_at' => 9000),
		ws_mail_answer_leaves_fields($conversation, $item, 0, 9000), 'the customer was answered when it left, not when it was written');
	pg_assert_same(5000, ws_mail_answer_leaves_fields($conversation, $item, 5000, 9000)['first_reply_at'], 'a colleague answered before it left');
	pg_assert_same(800, ws_mail_answer_leaves_fields(array('first_reply_at' => 800) + $conversation, $item, 800, 9000)['first_reply_at'], 'an earlier first answer stays');
	pg_assert_same(array('status' => 'open', 'first_reply_at' => 9000, 'last_out_at' => 1000),
		ws_mail_answer_leaves_fields(array('status' => 'open', 'last_in_at' => 3000) + $conversation, $item, 0, 9000), 'the customer wrote since: their mail still waits');
	pg_assert_same('waiting', ws_mail_answer_leaves_fields(array('status' => 'open', 'first_reply_at' => 0) + $conversation, $item, 0, 9000)['status'], 'Send again');
	pg_assert_same('closed', ws_mail_answer_leaves_fields(array('status' => 'closed') + $conversation, $item, 0, 9000)['status'], 'closed meanwhile');
	pg_assert_contains('ws_mail_answer_leaves($item', pg_test_function_source('ws_mail_later_release'), 'Send now and the job');
}

function test_workspace_mail_three_pane_order_of_a_later_answer()
{
	$row = function ($id, $direction, $created_at, $sent_at, $state = '') {
		return array('id' => $id, 'direction' => $direction, 'created_at' => $created_at, 'sent_at' => $sent_at, 'send_state' => $state);
	};
	$ids = function ($items) {
		return array_column(ws_mail_pane_order($items), 'id');
	};

	pg_assert_same(array(1, 3, 2), $ids(array($row(1, 'in', 100, 90), $row(2, 'out', 200, 900, 'sent'), $row(3, 'in', 500, 490))), 'under the mail that came before it left');
	pg_assert_same(array(1, 2, 3), $ids(array($row(1, 'in', 100, 90), $row(2, 'out', 200, 0, 'later'), $row(3, 'in', 500, 490))), 'still waiting: where it was written');
	pg_assert_same(array(1, 2, 3), $ids(array($row(1, 'in', 100, 90), $row(2, 'out', 200, 201, 'sent'), $row(3, 'in', 500, 100))), 'a customer\'s wrong clock moves nothing');
	pg_assert_same(array(1, 3, 2, 4), $ids(array($row(1, 'in', 100, 90), $row(2, 'out', 200, 900, 'sent'), $row(3, 'out', 500, 501, 'sent'), $row(4, 'in', 950, 940))), 'before what came after it');
}

function test_workspace_mail_three_no_answer_reminder_outlives_an_early_mail()
{
	pg_assert_contains("send_state = '" . WS_MAIL_LATER_STATE . "'", ws_mail_no_answer_over_sql(7, true), 'its mail has not left yet');
	pg_assert_contains("conversation_id = '7'", ws_mail_no_answer_over_sql(7, true));
	pg_assert_true(strpos(ws_mail_no_answer_over_sql(7, false), 'send_state') === false, 'before the send time is kept');
	pg_assert_contains('ws_mail_no_answer_over_sql(', pg_test_function_source('ws_mail_remind_new_mail'));
}

// ── An old screen ────────────────────────────────────────────────────────

function test_workspace_mail_three_moved_text()
{
	$text = ws_mail_moved_text(array('direction' => 'in', 'from_name' => 'Deniz', 'from_email' => 'd@x.test', 'body_text' => "One\n\nmore  thing", 'created_at' => 1000));

	pg_assert_contains('Deniz', $text);
	pg_assert_contains('One more thing', $text, 'its words, on one line');
	pg_assert_contains('d@x.test', ws_mail_moved_text(array('direction' => 'in', 'from_name' => '', 'from_email' => 'd@x.test', 'body_text' => '', 'created_at' => 1000)), 'no name');
	pg_assert_true(mb_strlen(ws_mail_moved_text(array('direction' => 'out', 'from_name' => 'Bora', 'from_email' => '', 'body_text' => str_repeat('ab ', 5000), 'created_at' => 1000))) < 500, 'cut');
}

function test_workspace_mail_three_stale_answer_wiring()
{
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');
	$moved = pg_test_function_source('ws_mail_reply_moved');

	pg_assert_contains("ws_mail_reply_moved(\$viewer, \$conversation_id, \$request['seen']", $actions, 'Send asks');
	pg_assert_true(strpos($actions, 'ws_mail_reply_moved($viewer') < strpos($actions, '$result = ws_mail_send($viewer, array(\'conversation_id\''), 'before the mail is written');
	pg_assert_true(strpos($moved, 'ws_mail_reply_target(') < strpos($moved, 'SELECT'), 'nothing is read out to a person who may not answer');
	pg_assert_contains('ws_mail_auto_reply_sql()', $moved, 'an automatic answer is no colleague\'s');
	pg_assert_contains('post.seen', $script);
	pg_assert_contains("error.code === 'moved'", $script);
}

function test_workspace_mail_three_stale_state()
{
	$conversation = array('assignee_id' => 4, 'last_in_at' => 500, 'status' => 'open');

	pg_assert_same('', ws_mail_state_stale($conversation, array('status' => 'closed')), 'a caller that names nothing (the API)');
	pg_assert_same('', ws_mail_state_stale($conversation, array('status' => 'closed', 'seen_in' => '500')), 'the newest mail was on the screen');
	pg_assert_same('moved', ws_mail_state_stale($conversation, array('status' => 'closed', 'seen_in' => '400')), 'the customer wrote since');
	pg_assert_same('moved', ws_mail_state_stale($conversation, array('status' => 'waiting', 'seen_in' => '400')));
	pg_assert_same('', ws_mail_state_stale($conversation, array('status' => 'open', 'seen_in' => '400')), 'opening hides nothing');
	pg_assert_same('', ws_mail_state_stale($conversation, array('priority' => '3', 'seen_in' => '400', 'holder_was' => '0')));
	pg_assert_same('holder_moved', ws_mail_state_stale($conversation, array('assign' => 'me', 'holder_was' => '0')), 'a colleague took it meanwhile');
	pg_assert_same('holder_moved', ws_mail_state_stale($conversation, array('assign' => 'none', 'holder_was' => '7')));
	pg_assert_same('', ws_mail_state_stale($conversation, array('assign' => '9', 'holder_was' => '4')));
	pg_assert_same('', ws_mail_state_stale($conversation, array('assign' => '4', 'holder_was' => '0')), 'given to who holds it already');
	pg_assert_contains("AND assignee_id = '", pg_test_function_source('ws_mail_conversation_set'), 'two at the same moment: one of them');

	$offer = ws_mail_state_offer(array('conversation' => $conversation), 3, 7);
	pg_assert_same(500, $offer['last_in'], 'the screen knows which mail it shows');
}

// ── A month later ────────────────────────────────────────────────────────

function test_workspace_mail_three_search_finds_files_and_subjects()
{
	$where = ws_mail_list_where(array('view' => 'all', 'status' => 'all', 'holder' => 'all', 'overdue' => false, 'q' => 'lamp'), 7, array(3), '');

	pg_assert_contains("i.subject LIKE '%lamp%'", $where, 'a subject the customer changed on the way');
	pg_assert_contains("m.file_name LIKE '%lamp%'", $where, 'an attachment\'s name');
	pg_assert_contains('m.deleted_at = 0', $where, 'not a file taken away');
}

// ── An archived channel ──────────────────────────────────────────────────

function test_workspace_mail_three_answer_to_an_archived_channel()
{
	$ingest = pg_test_function_source('ws_mail_ingest');
	$place = strpos($ingest, 'ws_mail_phone_ingest_place($conversation, $conversation ? ws_channel((int) $conversation[\'channel_id\']) : null, ws_mail_route_channel($box, $parsed))');

	pg_assert_true($place !== false, 'placed as a WhatsApp or SMS message is: a new conversation in the mailbox\'s channel');
	pg_assert_true(($place !== false) && ($place < strpos($ingest, "'reason' => 'no_channel'")), 'refused only when the mailbox has no channel either');
	pg_assert_true(strpos($ingest, '$opened = !$conversation;') > strpos($ingest, "'reason' => 'no_channel'"), 'the conversation left there is not joined');

	$archived = array('id' => 9, 'archived_at' => 5);
	pg_assert_same(null, ws_mail_phone_ingest_place(array('id' => 41), array('id' => 3, 'archived_at' => 5), $archived)['channel']);
	pg_assert_same('stop', ws_mail_fetch_outcome(array('status' => 'refused', 'reason' => 'no_channel')), 'the mailbox\'s own channel archived: the reading stops as before');
}
