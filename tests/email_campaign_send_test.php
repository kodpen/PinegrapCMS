<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail campaign send helpers (includes/fn/email_campaign_send.php)
 * shared by Send now (send_email_campaign.php) and the campaign job: the
 * mail properties carry the campaign's purpose (a commercial campaign gets
 * the one-click unsubscribe headers on both paths), a refused delivery is
 * recorded as an attempt rather than as sent, and the finish counts only
 * accepted deliveries. Saving a campaign with the job off reads no missing
 * start_time. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

function email_campaign_send_test_campaign($purpose)
{
	return array(
		'from_name'           => 'Shop',
		'from_email_address'  => 'shop@example.com',
		'reply_email_address' => 'reply@example.com',
		'bcc_email_address'   => '',
		'format'              => 'html',
		'purpose'             => $purpose,
	);
}

function test_email_campaign_properties_carry_purpose()
{
	$properties = pg_email_campaign_mail_properties(email_campaign_send_test_campaign('commercial'), 'a@example.com', 'A', 'Hi', '<p>Hi</p>');

	pg_assert_same('campaign', $properties['type'], 'a campaign mail is typed campaign');
	pg_assert_same('commercial', $properties['purpose'], 'the purpose reaches email(), which adds List-Unsubscribe for commercial');
	pg_assert_same('a@example.com', $properties['to'], 'to');
	pg_assert_same('reply@example.com', $properties['reply_to'], 'reply-to comes from the campaign');
	pg_assert_same('html', $properties['format'], 'format');
	pg_assert_false(array_key_exists('notify_sender', $properties), 'the caller decides about the sender notice');

	$properties = pg_email_campaign_mail_properties(email_campaign_send_test_campaign('transactional'), 'a@example.com', 'A', 'Hi', 'Hi');
	pg_assert_same('transactional', $properties['purpose'], 'a transactional purpose is kept as it is');
}

function test_email_campaign_both_paths_use_the_shared_properties()
{
	$send_now = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/send_email_campaign.php');
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');

	pg_assert_contains('pg_email_campaign_mail_properties(', $send_now, 'Send now builds the mail through the shared helper');
	pg_assert_contains('pg_email_campaign_mail_properties(', $job, 'the job builds the mail through the shared helper');
	pg_assert_contains('pg_email_campaign_record_failure(', $send_now, 'Send now records a refused delivery');
	pg_assert_contains('pg_email_campaign_record_failure(', $job, 'the job records a refused delivery the same way');
	pg_assert_false((bool) preg_match('/\n\s*email\(array\(/', $send_now), 'Send now no longer calls email() with an inline array and ignores the answer');
}

function test_email_campaign_failure_first_attempt_waits()
{
	$failure = pg_email_campaign_failure(0, 'SMTP connect() failed');

	pg_assert_same(1, $failure['attempts'], 'the first refusal is attempt 1');
	pg_assert_false($failure['given_up'], 'the first refusal is not given up');
	pg_assert_same(pg_mail_backoff(1), $failure['retry_in'], 'it waits the mail backoff');
	pg_assert_same('SMTP connect() failed', $failure['last_error'], 'the reason is kept');
}

function test_email_campaign_failure_last_attempt_gives_up()
{
	$failure = pg_email_campaign_failure(pg_mail_max_attempts() - 1, str_repeat('x', 700));

	pg_assert_same(pg_mail_max_attempts(), $failure['attempts'], 'the last attempt is counted');
	pg_assert_true($failure['given_up'], 'the last refusal gives the recipient up');
	pg_assert_same(0, $failure['retry_in'], 'no further attempt');
	pg_assert_true(strlen($failure['last_error']) <= 500, 'the reason is clipped to the column');
}

function test_email_campaign_summary_all_delivered()
{
	$summary = pg_email_campaign_send_summary(2, 2, 0, 0);

	pg_assert_same(100, $summary['percent'], 'all delivered is 100%');
	pg_assert_true($summary['all_sent'], 'all sent');
	pg_assert_true($summary['complete'], 'the campaign is complete');
}

function test_email_campaign_summary_all_failed_is_not_complete()
{
	$summary = pg_email_campaign_send_summary(2, 0, 0, 2);

	pg_assert_same(0, $summary['percent'], 'nothing delivered is 0%');
	pg_assert_false($summary['all_sent'], 'not all sent');
	pg_assert_false($summary['complete'], 'recipients waiting for another attempt keep the campaign open');
	pg_assert_false(strpos($summary['message'], 'all recipients') !== false, 'the finish does not claim every recipient got it');
	pg_assert_contains('2', $summary['message'], 'the finish names how many could not be delivered');
}

function test_email_campaign_summary_never_rounds_up_to_100()
{
	$summary = pg_email_campaign_send_summary(200, 199, 1, 0);

	pg_assert_same(99, $summary['percent'], 'one given-up recipient of 200 is not shown as 100%');
	pg_assert_false($summary['all_sent'], 'not all sent');
	pg_assert_true($summary['complete'], 'given-up recipients let the campaign finish, as in the job');
}

function test_email_campaign_save_reads_start_time_only_when_posted()
{
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');

	pg_assert_false(strpos($add, "prepare_form_data_for_input(\$_POST['start_time'],") !== false, 'create reads no missing start_time');
	pg_assert_true((bool) preg_match('/if \(isset\(\$_POST\[\'start_time\'\]\)[^{]*\{\s*\$start_time_check = /', $edit), 'edit reads start_time only when it is posted');
	pg_assert_true((bool) preg_match('/if \(\$start_time_check !== null\) \{\s*\$sql_start_time = /', $edit), 'edit writes start_time only when it was posted and checked');
	pg_assert_contains("isset(\$_POST['start_time'])", $edit, 'edit keeps the stored start time when the field is not posted');
}

// The reason line names delivery errors only: a recipient the send gate
// skipped (attempts = 0, "the address bounced or complained") is counted in
// the summary already, and its text must not hide the SMTP error behind a
// link to SMTP Settings.
function test_email_campaign_problem_reason_leaves_out_suppressed()
{
	$where = pg_email_campaign_problem_where(42);

	pg_assert_contains("(email_campaign_id = '42')", $where);
	pg_assert_contains("(last_error != '')", $where);
	pg_assert_contains("((complete = '0') OR (failed = '1'))", $where);
	pg_assert_contains('(attempts > 0)', $where, 'a suppressed recipient has no attempt');
	pg_assert_contains("(email_campaign_id = '1')", pg_email_campaign_problem_where("1' OR '1"), 'the id is a number');
}

function test_email_campaign_claim_query_takes_only_free_due_rows()
{
	$sql = pg_email_campaign_claim_query(array('7', 3, '7', "4' OR '1", 0, -2), 'abc');

	pg_assert_contains('(id IN (7,3,4))', $sql, 'ids are numbers, kept once, positive only');
	pg_assert_contains("claim_token = 'abc'", $sql);
	pg_assert_contains("(complete = '0')", $sql);
	pg_assert_contains('(claimed_at = 0)', $sql, 'a row another run holds is not taken');
	pg_assert_contains('(next_attempt_at <= UNIX_TIMESTAMP())', $sql);
	pg_assert_same('', pg_email_campaign_claim_query(array(), 'abc'), 'nothing to claim');
}

function test_email_campaign_stale_claim_query_scopes_to_campaign()
{
	$all = pg_email_campaign_stale_claim_query();
	pg_assert_contains('(claimed_at < (UNIX_TIMESTAMP() - 900))', $all);
	pg_assert_false(strpos($all, 'email_campaign_id') !== false, 'the job frees every campaign');

	pg_assert_contains("(email_campaign_id = '12')", pg_email_campaign_stale_claim_query('12'), 'Send now frees its own campaign');
}

function test_email_campaign_claim_token_is_hex()
{
	pg_assert_true(preg_match('/^[0-9a-f]{32}$/', pg_email_campaign_claim_token()) === 1);
}

// A host that gives a request thirty seconds: a batch starts its last message
// after ten, and a silent mail server is given up before the request is cut.
function test_email_campaign_batch_fits_the_request()
{
	pg_assert_same(10, pg_email_campaign_batch_seconds('30'));
	pg_assert_same(15, pg_email_campaign_answer_wait('30', 10));
	pg_assert_same(5, pg_email_campaign_batch_seconds(10), 'a short request still sends');
	pg_assert_same(20, pg_email_campaign_batch_seconds(300), 'a long limit does not make a long request');
	pg_assert_same(60, pg_email_campaign_answer_wait(300, 20));
	pg_assert_same(20, pg_email_campaign_batch_seconds('0'), 'no limit');
	pg_assert_same(60, pg_email_campaign_answer_wait('0', 20));
}

function test_email_campaign_stops_when_the_server_takes_nothing()
{
	pg_assert_true(pg_email_campaign_server_refuses(0, 10, 1.0, 10), 'ten refused, none accepted');
	pg_assert_true(pg_email_campaign_server_refuses(0, 1, 15.2, 10), 'one that took all the time');
	pg_assert_false(pg_email_campaign_server_refuses(0, 9, 1.0, 10), 'a few refused addresses');
	pg_assert_false(pg_email_campaign_server_refuses(1, 24, 40.0, 10), 'one was accepted: the server works');
	pg_assert_false(pg_email_campaign_server_refuses(0, 0, 40.0, 10), 'nothing was tried');
}

// The same reason is one reason, whoever it was given for.
function test_email_campaign_error_leaves_the_address_out()
{
	$text = 'SMTP Error: The following recipients failed: Too many messages';

	pg_assert_same($text, pg_email_campaign_error_text('SMTP Error: The following recipients failed: p1@shop.test: Too many messages', 'p1@shop.test'));
	pg_assert_same('550 5.1.1 User unknown', pg_email_campaign_error_text('550 5.1.1 <P1@shop.test>: User unknown', 'p1@shop.test'));
	pg_assert_same('Could not connect.', pg_email_campaign_error_text('Could not connect.', 'p1@shop.test'));
	pg_assert_same('failed: ap1@shop.test: full', pg_email_campaign_error_text('failed: ap1@shop.test: full', 'p1@shop.test'), 'another address stays');
	pg_assert_same('full', pg_email_campaign_error_text('full', ''));
}

// Recipients another window holds are not undelivered: the window waits.
function test_email_campaign_window_waits_for_held_recipients()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/send_email_campaign.php');

	pg_assert_contains("(mysqli_num_rows(\$result) > 0) || (\$number_of_held_email_recipients > 0)", $src);
	pg_assert_contains("'waiting' =>", $src);
	pg_assert_true(strpos($src, 'pg_session_release();') < strpos($src, 'email($properties)'), 'the session is let go before the mail server is waited for');
}

function test_email_campaign_is_announced_after_its_follow_ups()
{
	foreach (array('send_email_campaign.php', 'email_campaign_job.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true((int) strpos($source, "pg_announce('campaign.sent'") > (int) strpos($source, 'pg_email_campaign_create_follow_ups('), $file . ': a listener that ends the request takes nothing with it');
	}
}

function test_email_campaign_progress_percent()
{
	pg_assert_same(0, pg_email_campaign_percent(0, 0), 'nothing sent to nobody is not 100%');
	pg_assert_same(99, pg_email_campaign_percent(999, 1000), 'one still waits');
	pg_assert_same(100, pg_email_campaign_percent(1000, 1000));
	pg_assert_same(100, pg_email_campaign_percent(5, 4), 'an estimate below what was sent');
	pg_assert_same(33, pg_email_campaign_percent(1, 3));

	foreach (array('includes/fn/messages_campaigns.php', 'edit_email_campaign.php') as $file) {
		pg_assert_contains('pg_email_campaign_percent(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
