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
	pg_assert_contains('ws_mail_answer_not_left($item', pg_test_function_source('ws_mail_send_outcome'), 'the queue gave up');
	pg_assert_contains('ws_mail_answer_leaves($item', pg_test_function_source('ws_mail_resend'), 'Send again');
	pg_assert_contains("send_state <> 'failed'", pg_test_function_source('ws_mail_undo_conversation'), 'another mail that did not leave is no answer either');
	pg_assert_contains("send_state <> 'failed'", pg_test_function_source('ws_mail_items_map'), 'nor its writer the one who answered');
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
