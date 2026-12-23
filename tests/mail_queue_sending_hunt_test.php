<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults found in e-mail sending and the mail queue: a message too large for
 * the connected account it leaves through is given up at once, and a Retry
 * while no scheduled job works the queue says how the message ended.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A message over the account's size limit fails the same way on every
// attempt: the refusal is permanent, as a sending service's is.
function test_mail_connection_request_too_big_is_permanent()
{
	$purpose = pg_connect_purpose('mail');

	$too_big = pg_mail_connection_request($purpose['send']['microsoft'], str_repeat('x', 3200000));

	pg_assert_false($too_big['ok'], 'refused');
	pg_assert_true(!empty($too_big['permanent']), 'a size refusal is permanent');

	$fits = pg_mail_connection_request($purpose['send']['microsoft'], "To: a@example.org\r\n\r\nHello");

	pg_assert_true($fits['ok'], 'taken');
	pg_assert_true(empty($fits['permanent']), 'nothing to give up');
}

// The provider's own "too large" answer is permanent too; an expired
// sign-in, a rate limit or a server fault can pass, so the queue tries again.
function test_mail_connection_status_permanent()
{
	pg_assert_true(pg_mail_connection_status_permanent(413), '413 too large');
	pg_assert_false(pg_mail_connection_status_permanent(401), 'sign-in');
	pg_assert_false(pg_mail_connection_status_permanent(403), 'permission');
	pg_assert_false(pg_mail_connection_status_permanent(429), 'rate limit');
	pg_assert_false(pg_mail_connection_status_permanent(500), 'server fault');
	pg_assert_false(pg_mail_connection_status_permanent(0), 'no answer');
}

// The Retry's outcome while no scheduled job works the queue: sent, waiting
// for another try, given up, or stopped by the send gate.
function test_mail_queue_retry_outcome()
{
	pg_assert_same('sent', pg_mail_queue_retry_outcome(1, 'sent'), 'sent');
	pg_assert_same('unsent', pg_mail_queue_retry_outcome(0, 'queued'), 'waits for another try');
	pg_assert_same('given_up', pg_mail_queue_retry_outcome(0, 'failed'), 'a permanent failure is not tried again');
	pg_assert_same('blocked', pg_mail_queue_retry_outcome(0, 'suppressed'), 'the send gate stopped it');
	pg_assert_same('unsent', pg_mail_queue_retry_outcome(0, 'sending'), 'still being sent elsewhere');
	pg_assert_same('unsent', pg_mail_queue_retry_outcome(0, ''), 'row gone');
}

// A database restarted while the mail server answered left the row in
// 'sending', and the message went out again fifteen minutes later.
function test_mail_queue_waits_for_the_database_before_the_row_is_sent()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');
	$send = (int) strpos($source, 'if (email($properties)) {');
	$mark = (int) strpos($source, "status = 'sent',", $send);

	pg_assert_true(($send > 0) && ($mark > $send), 'the row is marked after the send');
	pg_assert_contains('pg_db_guard_wait_back(', substr($source, $send, $mark - $send));
}
