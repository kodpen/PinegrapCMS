<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order's e-mails do not wait for a job that comes once an hour: which
 * runs on record say that the next one is near (pg_mail_job_comes_soon()),
 * how much one request sends itself (pg_mail_now_room()), and what
 * email()'s 'queue' does with a message (pg_mail_queue_or_send()), run with
 * its neighbours replaced.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The last four runs of a job, newest first, from the ages in minutes.
function mail_hourly_runs($now, array $minutes)
{
	return array_map(function ($age) use ($now) {
		return (int) ($now - ($age * 60));
	}, $minutes);
}

function test_mail_hourly_which_runs_say_the_next_is_near()
{
	$now = 1800000000;

	foreach (array(
		'every five minutes'                        => array(true, array(2, 7, 12, 17)),
		'every five minutes, one run missed'        => array(true, array(2, 12, 17, 22)),
		'every fifteen minutes'                     => array(true, array(14, 29, 44, 59)),
		'every five minutes, a run of two minutes'  => array(true, array(1, 4, 11, 16)),
		'once an hour'                              => array(false, array(10, 70, 130, 190)),
		'once an hour, two runs by hand'            => array(false, array(1, 2, 10, 70)),
		'every half hour'                           => array(false, array(1, 31, 61, 91)),
		'the job stopped'                           => array(false, array(16, 21, 26, 31)),
		'one run on record'                         => array(false, array(2)),
		'three runs on record'                      => array(false, array(2, 7, 12)),
		'the clock was set back between two runs'   => array(false, array(2, -51, -46, -41)),
		'the last run lies an hour ahead'           => array(false, array(-60, -55, -50, -45)),
	) as $case => $row) {
		pg_assert_same($row[0], pg_mail_job_comes_soon(mail_hourly_runs($now, $row[1]), $now), $case);
	}

	pg_assert_false(pg_mail_job_comes_soon(array(), $now), 'never ran');
	pg_assert_false(pg_mail_job_comes_soon(array($now - 60, 0, 0, 0), $now), 'the earlier runs are not known');
}

function test_mail_hourly_a_request_has_room_for_a_few()
{
	pg_assert_true(pg_mail_now_room(0, 0.0), 'nothing sent yet');
	pg_assert_true(pg_mail_now_room(4, 4.0), 'four quick ones');
	pg_assert_false(pg_mail_now_room(5, 1.0), 'the sixth waits');
	pg_assert_false(pg_mail_now_room(1, 15.0), 'one that waited for a silent server');
}

function test_mail_hourly_the_earlier_runs_are_kept()
{
	pg_assert_same(array('job_before3' => 'job_before2', 'job_before2' => 'job_before1', 'job_before1' => 'job'), pg_cron_kept_runs('job'), 'the oldest is written first');
	pg_assert_same(array('mail_job_before3', 'mail_job_before2', 'mail_job_before1'), array_keys(pg_cron_kept_runs('mail_job')));
	pg_assert_same(array(), pg_cron_kept_runs('auto_backup'), 'no other job keeps them');

	$source = pg_test_function_source('pg_cron_ran');
	pg_assert_true(strpos($source, 'pg_cron_kept_runs(') < strpos($source, 'VALUES " . $values'), 'moved before the new time is written');
}

// pg_mail_queue_or_send() with a job, a mail server and a queue of the test.
function mail_hourly_world(array $world)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$code = 'namespace PgMailHourly;'
			. 'class world { public static $alive; public static $soon; public static $server; public static $seconds; public static $log; public static $error; public static $permanent; public static $clock; }'
			. 'function pg_mail_job_alive() { return world::$alive; }'
			. 'function pg_mail_job_soon() { return world::$alive && world::$soon; }'
			. 'function pg_mail_now_room($count, $seconds) { return \pg_mail_now_room($count, $seconds); }'
			. 'function pg_mail_last_error($set = null) { if ($set !== null) { world::$error = $set; } return world::$error; }'
			. 'function pg_mail_last_error_permanent($set = null) { if ($set !== null) { world::$permanent = $set; } return world::$permanent; }'
			. 'function pg_mail_clip($text, $length) { return $text; }'
			. 'function microtime($float) { return world::$clock; }'
			. 'function email($message) { world::$clock += world::$seconds; world::$log[] = array("sent", $message);'
			. ' world::$error = (world::$server === "ok") ? "" : world::$server; world::$permanent = (world::$server === "refused"); return world::$server === "ok"; }'
			. 'function pg_mail_enqueue($message, $state = null) { world::$log[] = array("queued", $message, $state); return count(world::$log); }'
			. 'function pg_mail_keep_refused($message, $error, $permanent) { world::$log[] = array("kept", $message); return count(world::$log); }';

		foreach (array('pg_mail_now_spent', 'pg_mail_waits_for_job', 'pg_mail_last_queued', 'pg_mail_queue_or_send') as $name) {
			$code .= "\n" . pg_test_function_source($name);
		}

		eval($code);
	}

	\PgMailHourly\pg_mail_now_spent(false);

	foreach ($world + array('alive' => true, 'soon' => false, 'server' => 'ok', 'seconds' => 0.5, 'log' => array(), 'error' => '', 'permanent' => false, 'clock' => 100.0) as $name => $value) {
		\PgMailHourly\world::$$name = $value;
	}
}

function mail_hourly_done()
{
	return array_column(\PgMailHourly\world::$log, 0);
}

function test_mail_hourly_an_order_mail_leaves_at_once()
{
	$mail = array('to' => 'buyer@example.test', 'subject' => 'Your order');

	mail_hourly_world(array());
	pg_assert_true(\PgMailHourly\pg_mail_queue_or_send($mail, true, true));
	pg_assert_same(array('sent'), mail_hourly_done(), 'the job runs, but not soon');
	pg_assert_false(\PgMailHourly\pg_mail_last_queued(), 'and the caller can tell');

	mail_hourly_world(array('soon' => true));
	pg_assert_true(\PgMailHourly\pg_mail_queue_or_send($mail, true, true));
	pg_assert_same(array('queued'), mail_hourly_done(), 'a job every five minutes takes it');
	pg_assert_true(\PgMailHourly\pg_mail_last_queued());
}

function test_mail_hourly_many_mails_go_through_the_queue()
{
	mail_hourly_world(array());

	for ($number = 1; $number <= 40; $number++) {
		\PgMailHourly\pg_mail_queue_or_send(array('to' => 'reader' . $number . '@example.test'), true, true);
	}

	pg_assert_same(array('sent' => 5, 'queued' => 35), array_count_values(mail_hourly_done()));

	mail_hourly_world(array());
	\PgMailHourly\pg_mail_queue_or_send(array('to' => 'reader@example.test'), true, 'wait');
	pg_assert_same(array('queued'), mail_hourly_done(), 'a message that may wait does, for any job that runs');

	mail_hourly_world(array('alive' => false));
	\PgMailHourly\pg_mail_queue_or_send(array('to' => 'reader@example.test'), true, 'wait');
	pg_assert_same(array('sent'), mail_hourly_done(), 'but not where no job runs');
}

function test_mail_hourly_a_silent_server_holds_the_request_once()
{
	mail_hourly_world(array('server' => 'no answer', 'seconds' => 15.0));

	for ($number = 1; $number <= 3; $number++) {
		pg_assert_true(\PgMailHourly\pg_mail_queue_or_send(array('to' => 'buyer@example.test', 'number' => $number), true, true), 'the job tries it again');
	}

	pg_assert_same(array('sent', 'queued', 'queued', 'queued'), mail_hourly_done(), 'tried once, every message kept for the job');

	$log = \PgMailHourly\world::$log;
	pg_assert_same('permanent', $log[0][1]['notify_sender'], 'the sender is told only of a failure for good');
	pg_assert_true($log[0][1]['sent_again'], 'the server gets the short wait');
	pg_assert_same(array('to' => 'buyer@example.test', 'number' => 1), $log[1][1], 'the kept message is as it was asked');
	pg_assert_same(array('status' => 'queued', 'attempts' => 1, 'last_error' => 'no answer'), $log[1][2]);
}

function test_mail_hourly_a_refusal_for_good_is_kept_as_before()
{
	mail_hourly_world(array('server' => 'refused'));
	pg_assert_false(\PgMailHourly\pg_mail_queue_or_send(array('to' => 'buyer@example.test'), true, true));
	pg_assert_same(array('sent', 'kept'), mail_hourly_done());

	mail_hourly_world(array('server' => 'refused'));
	pg_assert_true(\PgMailHourly\pg_mail_queue_or_send(array('to' => 'buyer@example.test'), 'handed', true));

	mail_hourly_world(array('server' => 'refused'));
	pg_assert_false(\PgMailHourly\pg_mail_queue_or_send(array('to' => 'buyer@example.test'), false, true));
	pg_assert_same(array('sent'), mail_hourly_done(), 'a caller that keeps its own record');
}

function test_mail_hourly_without_a_job_everything_is_sent_as_before()
{
	mail_hourly_world(array('alive' => false));

	for ($number = 1; $number <= 12; $number++) {
		\PgMailHourly\pg_mail_queue_or_send(array('to' => 'reader@example.test'), true, true);
	}

	pg_assert_same(array('sent' => 12), array_count_values(mail_hourly_done()));

	mail_hourly_world(array('alive' => false, 'server' => 'no answer', 'seconds' => 15.0));
	pg_assert_false(\PgMailHourly\pg_mail_queue_or_send(array('to' => 'buyer@example.test'), true, true));
	pg_assert_same(array('sent', 'kept'), mail_hourly_done());
	pg_assert_same(array('to' => 'buyer@example.test'), \PgMailHourly\world::$log[0][1], 'no short wait: nobody would send it again');
}

// A sale plans up to five hundred back-in-stock notices because a job runs;
// none of them may leave in the checkout request.
function test_mail_hourly_callers_ask_the_right_question()
{
	$stock = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/stock_notify.php');
	pg_assert_same(2, substr_count($stock, "=> \$queued ? 'wait' : false,"), 'the notices wait for any job that runs');
	pg_assert_same(0, preg_match("/'queue'\s*=> \\\$queued,/", $stock));

	pg_assert_contains('pg_mail_waits_for_job()', pg_test_function_source('pg_mail_queue_retry'));
	pg_assert_contains('pg_mail_queue_or_send(', pg_test_function_source('email'));
	pg_assert_contains('pg_mail_last_queued()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php'));
	pg_assert_contains('pg_mail_waits_for_job()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_send.php'));
	pg_assert_contains('pg_mail_waits_for_job()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/comment_announce.php'));
	pg_assert_contains('pg_mail_job_soon()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php'));
}
