<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one person's several devices in the push queue
 * (pg_push_queue_run() in includes/push.php): news the phone's push service
 * did not take waits for the phone although the computer got it, the
 * computer is not woken a second time for it, and two runs of the queue at
 * the same moment send it once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/push.php');

// A row on its first try wakes every device, whenever each was last woken.
function test_push_two_devices_first_try_wakes_all()
{
	pg_assert_false(pg_push_device_woken(0, array(array('attempts' => 0, 'created_timestamp' => 100))));
	pg_assert_false(pg_push_device_woken(500, array(array('attempts' => 0, 'created_timestamp' => 100))));
}

// Tried again, it is for the device that did not get it.
function test_push_two_devices_second_try_leaves_the_woken_one()
{
	$rows = array(array('attempts' => '1', 'created_timestamp' => '100'));

	pg_assert_true(pg_push_device_woken('100', $rows), 'woken in the second the row was written');
	pg_assert_true(pg_push_device_woken('130', $rows), 'woken since');
	pg_assert_false(pg_push_device_woken('99', $rows), 'last woken before the row');
	pg_assert_false(pg_push_device_woken(0, $rows), 'never woken');
}

// Newer news beside the waiting row is for every device.
function test_push_two_devices_newer_row_wakes_all()
{
	$rows = array(
		array('attempts' => 2, 'created_timestamp' => 100),
		array('attempts' => 0, 'created_timestamp' => 140),
	);

	pg_assert_false(pg_push_device_woken(130, $rows));
	pg_assert_false(pg_push_device_woken(130, array(array('attempts' => 1, 'created_timestamp' => 100), array('attempts' => 1, 'created_timestamp' => 140))));
	pg_assert_false(pg_push_device_woken(130, array()), 'no rows named: a test push');
}

// What still waits after a run: a device that answered neither ok nor gone.
function test_push_two_devices_unreached()
{
	pg_assert_false(pg_push_unreached(array()), 'no device');
	pg_assert_false(pg_push_unreached(array(array('ok' => true, 'status' => 201))));
	pg_assert_false(pg_push_unreached(array(array('ok' => true, 'status' => 201), array('ok' => false, 'status' => 410))), 'a device gone for good is not waited for');
	pg_assert_true(pg_push_unreached(array(array('ok' => true, 'status' => 201), array('ok' => false, 'status' => 503))));
	pg_assert_true(pg_push_unreached(array(array('ok' => false, 'status' => 429))));
	pg_assert_true(pg_push_unreached(array(array('ok' => false, 'status' => 0))));
}

function test_push_two_devices_wiring()
{
	$run = pg_test_function_source('pg_push_queue_run');
	$notify = pg_test_function_source('pg_push_notify_user');

	pg_assert_contains('created_timestamp', $run);
	pg_assert_contains('pg_push_unreached($sent)', $run);
	pg_assert_contains('pg_push_device_woken($subscription[\'last_ok_timestamp\'] ?? 0, $rows)', $notify);
	pg_assert_contains('last_ok_timestamp', pg_test_function_source('pg_push_subscriptions_for_user'));
	// Sent again, a row still waiting for one device is news for all.
	pg_assert_contains('created_timestamp = VALUES(created_timestamp), attempts = 0', pg_test_function_source('pg_push_enqueue'));
}

// Two runs read the same due rows: only the one that moves them sends.
function test_push_two_devices_rows_are_claimed_before_the_send()
{
	$run = pg_test_function_source('pg_push_queue_run');
	$claim = strpos($run, "SET send_after = '\" . (\$now + PG_PUSH_CLAIM) . \"'");

	pg_assert_true($claim !== false, 'the rows are moved on');
	pg_assert_true($claim < strpos($run, 'pg_push_notify_user($user_id, '), 'before any device is woken');
	pg_assert_contains("AND send_after <= '\" . \$now . \"'\");", substr($run, $claim, 200));
	pg_assert_contains('mysqli_affected_rows(db::$con) < 1', substr($run, $claim, 400));
	// Longer than one person's devices may keep a run: 10 s each.
	pg_assert_true(defined('PG_PUSH_CLAIM') && (PG_PUSH_CLAIM >= 60));
}

// The claim has counted the try before the ladder reads it: the first wait is
// a minute, and the write after the send counts nothing again.
function test_push_two_devices_first_wait_is_a_minute()
{
	$run = pg_test_function_source('pg_push_queue_run');
	$case = strpos($run, 'WHEN attempts < 2 THEN 60');
	$count = strpos($run, 'attempts = attempts + 1');

	pg_assert_true($case !== false, 'the ladder begins with a minute');
	pg_assert_true(($count !== false) && ($count < strpos($run, 'pg_push_notify_user($user_id, ')), 'the try is counted before any device is woken');
	pg_assert_same(1, substr_count($run, 'attempts = attempts + 1'), 'and only there');
}
