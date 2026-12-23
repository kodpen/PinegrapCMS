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
