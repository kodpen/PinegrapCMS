<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for when an SMS one-time code leaves: as the request ends, through
 * the SMS queue's own sender, and by the general job when that did not get
 * through. The provider is a stand-in (helpers/sms_code_send_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/sms_code_send_run.php');

// The code is a queue row while the request runs, and is sent once the answer
// has left and the session with the code's hash is stored.
function test_sms_code_goes_at_once_after_the_answer()
{
	$run = pg_test_sms_code_send_run(array('answer_first' => true));
	if ($run === null) { return; }

	pg_assert_same('', $run['send']['error'] ?? $run);
	pg_assert_same('queued', $run['before']['status'], 'in the queue, as an otp row');
	pg_assert_same('otp', $run['before']['kind']);
	pg_assert_same(array('answer', 'send'), $run['events'], 'the answer goes first, and one message');
	pg_assert_true($run['session'], 'the hash was stored before the answer left');
	pg_assert_same('sent', $run['row']['status']);
	pg_assert_same('test', $run['row']['provider']);
	pg_assert_same(1, $run['row']['attempts']);
	pg_assert_same(array('timeout' => 20, 'connect_timeout' => 10), $run['limits'][0], 'nobody waits: the usual limits');
	pg_assert_same(array(), $run['errors']);
}

// Where the visitor waits for the provider, the wait is short and the limits
// are put back after it.
function test_sms_code_waits_shortly_where_the_answer_cannot_go_first()
{
	$run = pg_test_sms_code_send_run(array('answer_first' => false));
	if ($run === null) { return; }

	pg_assert_same('sent', $run['row']['status'] ?? $run);
	pg_assert_same(array('timeout' => 8, 'connect_timeout' => 3), $run['limits'][0]);
	pg_assert_same(array('timeout' => 20, 'connect_timeout' => 10), $run['limits_after']);
}

// A send that reached nobody is left to the job: queued again a minute later,
// well inside the code's ten minutes, and the job sends it.
function test_sms_code_left_to_the_job_when_it_could_not_go()
{
	$run = pg_test_sms_code_send_run(array('answer_first' => true, 'answers' => array('later'), 'then' => 'UPDATE sms_outbox SET send_after = send_after - 60'));
	if ($run === null) { return; }

	pg_assert_same('queued', $run['row']['status'] ?? $run);
	pg_assert_same(0, $run['row']['claimed_at']);
	pg_assert_true(($run['row']['send_after'] - $run['before']['send_after']) >= 60 && ($run['row']['send_after'] - $run['before']['send_after']) <= 65, 'a minute later');
	pg_assert_true($run['row']['send_after'] < $run['row']['expires_at']);
	pg_assert_same('sent', $run['later']['status']);
	pg_assert_same(array('answer', 'send', 'send'), $run['events']);
}

// The job drops it once the code has stopped working.
function test_sms_code_left_to_the_job_falls_when_it_expires()
{
	$run = pg_test_sms_code_send_run(array('answer_first' => true, 'answers' => array('later'), 'then' => 'UPDATE sms_outbox SET send_after = 0, expires_at = 1'));
	if ($run === null) { return; }

	pg_assert_same('failed', $run['later']['status'] ?? $run);
	pg_assert_same(array('answer', 'send'), $run['events'], 'not sent after its end');
}

// One message whoever gets to the row first: the job running while the code
// is being sent, or the request ending while the job is sending it.
function test_sms_code_not_sent_twice_beside_the_job()
{
	foreach (array('during', 'before') as $job) {
		$run = pg_test_sms_code_send_run(array('answer_first' => true, 'job' => $job, 'then' => ''));
		if ($run === null) { return; }

		$sent = array_values(array_filter($run['events'] ?? array(), function ($event) { return $event === 'send'; }));
		pg_assert_same(array('send'), $sent, $job);
		pg_assert_same('sent', $run['later']['status'] ?? $run, $job);
		pg_assert_same(1, $run['later']['attempts'], $job);
	}
}

// What the provider may have taken, and what it refused, is not sent again.
function test_sms_code_uncertain_or_refused_stays()
{
	foreach (array('uncertain' => 'uncertain', 'refused' => 'failed') as $answer => $status) {
		$run = pg_test_sms_code_send_run(array('answer_first' => true, 'answers' => array($answer), 'then' => ''));
		if ($run === null) { return; }

		pg_assert_same($status, $run['later']['status'] ?? $run, $answer);
		pg_assert_same(array('answer', 'send'), $run['events'], $answer);
	}
}

// An error on the way is logged, and the claimed row is not taken by the job
// again: how far the send got is not known.
function test_sms_code_error_is_logged()
{
	$run = pg_test_sms_code_send_run(array('answer_first' => false, 'answers' => array('throws'), 'then' => ''));
	if ($run === null) { return; }

	pg_assert_same(1, count($run['errors'] ?? array()));
	pg_assert_same('sending', $run['later']['status']);
	pg_assert_same(array('timeout' => 20, 'connect_timeout' => 10), $run['limits_after'], 'the limits are put back');
}

// Said before the message has left, so it does not say that it has.
function test_sms_code_sentence_says_it_is_on_its_way()
{
	pg_assert_contains('on its way', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms_codes.php'));
	pg_assert_same(pg_sms_code_sentence('', '•••• 67'), lang(array('string' => 'A code is on its way to your phone number ending in {var:1}. It works for 10 minutes.', 'vars' => array('67'))));
}
