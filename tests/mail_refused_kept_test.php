<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a queued e-mail that is sent at once, because no scheduled job
 * runs, and is refused: it is kept to be sent again, told once on the panel
 * bell, and a server that did not answer is not asked again for the sender's
 * notice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The "Email delivery failed" notice would leave through the server that has
// just failed to answer: a second wait and a second failure in the Site Log.
function test_mail_refused_silent_server_gets_no_notice()
{
	$outcome = pg_mail_failure_outcome('SMTP Error: Could not connect to SMTP host.', false, false, true);

	pg_assert_false($outcome['notify']);
	pg_assert_false($outcome['permanent'], 'the server may answer later');
	pg_assert_same('SMTP Error: Could not connect to SMTP host.', $outcome['error']);

	pg_assert_true(pg_mail_failure_outcome('refused', true, false, false)['notify']);
}

// The notice is a system e-mail: a campaign server or a mailbox's own server
// that is down does not stand in its way, unless it is the same host.
function test_mail_refused_notice_leaves_through_another_server()
{
	pg_assert_true(pg_mail_notice_server_silent(true, 'system', 'smtp.example.test', 'smtp.example.test'));
	pg_assert_true(pg_mail_notice_server_silent(true, 'campaign', 'SMTP.example.test', 'smtp.example.test'));
	pg_assert_false(pg_mail_notice_server_silent(true, 'campaign', 'bulk.example.test', 'smtp.example.test'));
	pg_assert_false(pg_mail_notice_server_silent(true, 'mailbox', 'box.example.test', ''));
	pg_assert_false(pg_mail_notice_server_silent(true, '', '', ''), 'no SMTP server was asked');
	pg_assert_false(pg_mail_notice_server_silent(false, 'system', 'smtp.example.test', 'smtp.example.test'), 'the server answered');
}

// Kept as failed, never as waiting: no job would pick it up. Only a refusal
// for good reads Permanent on Communication › Sends.
function test_mail_refused_is_kept_as_failed()
{
	$passing = pg_mail_refused_state('SMTP Error: Could not connect to SMTP host.', false);
	$for_good = pg_mail_refused_state('Invalid address', true);

	pg_assert_same('failed', $passing['status']);
	pg_assert_same('SMTP Error: Could not connect to SMTP host.', $passing['last_error']);
	pg_assert_false(pg_mail_failed_permanently($passing['status'], $passing['attempts']));

	pg_assert_same('failed', $for_good['status']);
	pg_assert_true(pg_mail_failed_permanently($for_good['status'], $for_good['attempts']));

	pg_assert_same(500, mb_strlen(pg_mail_refused_state(str_repeat('ş', 600), false)['last_error'], 'UTF-8'));
}

// A burst: every refused message after the first joins the notice nobody has
// opened yet, which becomes their count.
function test_mail_refused_burst_is_one_notice()
{
	$now = 1800000000;

	pg_assert_same(null, pg_mail_refused_fold(null, false, $now), 'the first one is told');

	$notice = array('title' => 'Could not connect', 'form_id' => '41', 'timestamp' => $now);

	for ($i = 1; $i <= 200; $i++) {
		$fold = pg_mail_refused_fold($notice, false, $now + $i);
		pg_assert_true(is_array($fold), 'message ' . $i . ' joins');
		$notice = $fold + $notice;
	}

	pg_assert_same('201', $notice['title']);
	pg_assert_same('', $notice['form_id'], 'no single message is named');
	pg_assert_same('', $notice['order_total'], 'nor its recipient');
	pg_assert_same($now + 200, $notice['timestamp']);
}

// A notice somebody opened takes the rest of its hour without moving, so the
// next hour of the same outage is told again.
function test_mail_refused_opened_notice_ends_after_an_hour()
{
	$now = 1800000000;
	$notice = array('title' => '7', 'form_id' => '', 'timestamp' => $now);

	$fold = pg_mail_refused_fold($notice, true, $now + 3599);
	pg_assert_same('8', $fold['title']);
	pg_assert_same($now, $fold['timestamp'], 'its hour does not start again');

	pg_assert_same(null, pg_mail_refused_fold($notice, true, $now + 3600));
	pg_assert_same(null, pg_mail_refused_fold($notice, false, $now + 86400), 'an old unopened one is left as it is');
}

// What a person asks for again: the kept message goes, one already on its way
// or sent does not go twice, and a wrong address is not tried again.
function test_mail_refused_again_due()
{
	pg_assert_true(pg_mail_refused_again_due('failed', 0, false), 'refused, may pass');
	pg_assert_true(pg_mail_refused_again_due('failed', 0, true), 'a job runs by now');
	pg_assert_true(pg_mail_refused_again_due('failed', 6, true), 'the queue ran out of attempts');
	pg_assert_true(pg_mail_refused_again_due('queued', 1, false), 'waits for a job that does not run');
	pg_assert_false(pg_mail_refused_again_due('queued', 1, true), 'on its way');
	pg_assert_false(pg_mail_refused_again_due('sending', 0, false));
	pg_assert_false(pg_mail_refused_again_due('sent', 1, false));
	pg_assert_false(pg_mail_refused_again_due('suppressed', 0, false));
	pg_assert_false(pg_mail_refused_again_due('failed', 1, false), 'refused for good');
}

// Kept and still answered false, unless the caller says otherwise; a flow's
// box may try itself again, so its kept message counts as queued.
function test_mail_refused_mode()
{
	pg_assert_same(true, pg_mail_refused_mode(array('source' => 'order:7')));
	pg_assert_same('handed', pg_mail_refused_mode(array('source' => 'flow:7')));
	pg_assert_same('handed', pg_mail_refused_mode(array('keep_refused' => 'handed')));
	pg_assert_same(false, pg_mail_refused_mode(array('keep_refused' => false, 'source' => 'flow:7')));
}

// The confirmation of a new address is found again by the address it leaves,
// however that was typed; another person's change is not taken for it.
function test_mail_refused_address_confirmation_ref()
{
	pg_assert_same(pg_eap_resend_ref('ali@example.test'), pg_eap_resend_ref(' Ali@Example.test '));
	pg_assert_true(pg_eap_resend_ref('ali@example.test') !== pg_eap_resend_ref('veli@example.test'));
	pg_assert_false(strpos(pg_eap_resend_ref('ali@example.test'), 'ali') !== false);
}

// Callers with a waiting record of their own, or whose person sends again,
// keep no row: it could be sent as well. Callers that would send again on
// false, but have nothing to try later with, take the kept row as queued.
function test_mail_refused_callers_that_send_again_keep_no_row()
{
	foreach (array(
		'includes/workspace/approval_guests.php' => "/'queue'\s*=> true,[^)]*'keep_refused'\s*=> false/s",
		'includes/fn/application_decisions.php'  => "/'queue'\s*=> true,[^)]*'keep_refused'\s*=> false/s",
		'includes/erp/notify.php'                => "/'keep_refused'\s*=> !erp_overdue_digest_undelivered\(/",
	) as $file => $pattern) {
		pg_assert_true((bool) preg_match($pattern, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}

	foreach (array(
		'includes/fn/feedback_answer.php',
		'includes/workspace/mail_status.php',
		'includes/erp/notify.php',
	) as $file) {
		pg_assert_contains("'handed'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	// Sent at once without a job, they are asked for without the queue.
	pg_assert_false(pg_stock_notify_send_plan('change', false)['queue']);
}
