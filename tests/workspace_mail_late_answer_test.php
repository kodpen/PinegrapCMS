<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a mail read long after it was written (its box was off, or its
 * server was away) comes in without an automatic answer
 * (ws_mail_auto_reply_late(), includes/workspace/mail_status.php).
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

function test_workspace_mail_late_answer_by_date()
{
	$now = 1798000000;

	pg_assert_true(ws_mail_auto_reply_late(array('date' => $now - (40 * 86400)), $now), 'forty days');
	pg_assert_true(ws_mail_auto_reply_late(array('date' => $now - WS_MAIL_AUTO_REPLY_LATE - 1), $now), 'just past the limit');
	pg_assert_false(ws_mail_auto_reply_late(array('date' => $now - WS_MAIL_AUTO_REPLY_LATE), $now), 'at the limit');
	pg_assert_false(ws_mail_auto_reply_late(array('date' => $now - 3 * 86400), $now), 'after a weekend');
	pg_assert_false(ws_mail_auto_reply_late(array('date' => $now + 3600), $now), 'a clock that runs ahead');
	pg_assert_false(ws_mail_auto_reply_late(array('date' => 0), $now), 'no date');
	pg_assert_false(ws_mail_auto_reply_late(array(), $now), 'no date at all');
}

function test_workspace_mail_late_answer_place()
{
	$ingest = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail.php');
	$late = strpos($ingest, 'ws_mail_auto_reply_late($parsed, $now)');

	pg_assert_true($late !== false);
	pg_assert_true($late > strpos($ingest, 'ws_mail_notice_tell($conversation_id, $channel, $message_id, $opened'), 'the notice still goes out');
	pg_assert_true($late < strpos($ingest, 'ws_mail_auto_reply($box, $item_id)'));
	pg_assert_true($late < strpos($ingest, 'ws_mail_away_reply($box, $item_id, $conversation)'));
}
