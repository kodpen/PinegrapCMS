<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The performance monitor's shutdown work runs last and lets go of the
 * session before its database work, so a request that has already answered
 * no longer holds the session lock the next request of the same browser
 * waits for in session_start(); session_state.php closes the session once
 * it has read it.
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

function test_perf_monitor_shutdown_defers_once()
{
	$state = array('start_time' => 1.0);

	pg_assert_true(pg_perf_shutdown_defer($state), 'the first call puts the monitor at the end of the queue');
	pg_assert_false(pg_perf_shutdown_defer($state), 'the second call records');
	pg_assert_false(pg_perf_shutdown_defer($state), 'and so does any later one');
	pg_assert_same(1.0, $state['start_time'], 'the timer is left alone');
}

function test_perf_monitor_shutdown_closes_session_before_database_work()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/seo.php');
	$start = strpos($source, "\nfunction perf_monitor_shutdown()");
	pg_assert_true($start !== false, 'perf_monitor_shutdown() is found');

	$end = strpos($source, "\nfunction ", $start + 1);
	$body = substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
	$defer = strpos($body, 'pg_perf_shutdown_defer(');
	$close = strpos($body, 'session_write_close()');
	$finish = strpos($body, 'fastcgi_finish_request()');
	$insert = strpos($body, 'INSERT INTO perf_stats');

	pg_assert_true($defer !== false && $close !== false && $finish !== false, 'deferral, close and finish are all there');
	pg_assert_true($defer < $close, 'the session is closed only on the last pass');
	pg_assert_true($close < $finish, 'the session is closed before the response is finished');
	pg_assert_true($insert !== false && $close < $insert, 'and before the bucket insert');
}

function test_session_state_closes_session_once_read()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/session_state.php');
	$close = strpos($source, 'session_write_close()');
	$view = strpos($source, 'pg_session_view_key()');
	$echo = strpos($source, 'echo json_encode');

	pg_assert_true($close !== false, 'session_state.php closes the session');
	pg_assert_true($view < $close, 'after the view key, which may write its nonce, is read');
	pg_assert_true($close < $echo, 'before the answer is written');
}
