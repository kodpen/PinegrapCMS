<?php

/**
 * The order of the scheduled jobs while work of an assistant waits: the work
 * itself, a job that sends, the job due longest (pg_cron_due_choice(),
 * pg_cron_pick()).
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/cron.php';

function cron_order_test_jobs()
{
	return array(
		'campaign' => array('dispatch' => true, 'interval' => 300, 'lane' => 'light', 'sends' => true),
		'rates'    => array('dispatch' => true, 'interval' => 86400, 'lane' => 'light'),
		'reminder' => array('dispatch' => true, 'interval' => 86400, 'lane' => 'light', 'sends' => true),
		'backup'   => array('dispatch' => true, 'interval' => 86400, 'lane' => 'heavy'),
	);
}

// The due list: senders before the rest, the one due longest among equals.
function test_cron_order_due_choice()
{
	$due = array('rates' => 100, 'campaign' => 900, 'backup' => 50, 'reminder' => 800);
	$first = array('campaign', 'reminder');

	pg_assert_same('backup', pg_cron_due_choice($due), 'nothing waits: due longest');
	pg_assert_same('reminder', pg_cron_due_choice($due, $first), 'the sender due longest');
	pg_assert_same('campaign', pg_cron_due_choice(array('rates' => 100, 'campaign' => 900), $first), 'the only sender');
	pg_assert_same('backup', pg_cron_due_choice(array('rates' => 100, 'backup' => 50), $first), 'no sender due');
	pg_assert_same('a', pg_cron_due_choice(array('a' => 5, 'b' => 5)), 'the catalogue decides a tie');
	pg_assert_same(null, pg_cron_due_choice(array(), $first), 'nothing due');
}

// The same through both lanes; a sender that is not due or whose lane is
// taken holds nobody up.
function test_cron_order_through_the_lanes()
{
	$jobs = cron_order_test_jobs();
	$first = pg_cron_senders($jobs);
	$now = 10000000;
	$ran = function ($campaign) use ($now) {
		return array(
			'campaign' => array('last_run_at' => $campaign, 'locked_until' => 0),
			'rates'    => array('last_run_at' => $now - 100000, 'locked_until' => 0),
			'reminder' => array('last_run_at' => $now - 100, 'locked_until' => 0),
			'backup'   => array('last_run_at' => $now - 200000, 'locked_until' => 0),
		);
	};
	$next = function ($runs, $first) use ($jobs, $now) {
		return pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now, null, $first), $first);
	};

	pg_assert_same(array('campaign', 'reminder'), $first);
	pg_assert_same('backup', $next($ran($now - 400), array()), 'as before');
	pg_assert_same('campaign', $next($ran($now - 400), $first), 'before both lanes');
	pg_assert_same('backup', $next($ran($now - 10), $first), 'not due');

	$locked = $ran($now - 400);
	$locked['rates']['locked_until'] = $now + 60;
	pg_assert_same('backup', $next($locked, $first), 'its lane is taken');
}

// The catalogue's senders, in full: the list the memory file gives.
function test_cron_order_catalogue_senders()
{
	pg_assert_same(array(
		'email_campaign_job', 'recurring_payment_job', 'membership_job', 'erp_overdue_job',
		'erp_accountant_job', 'erp_stock_alert_job', 'return_reminder_job', 'shipment_tracking_job',
	), pg_cron_senders(pg_cron_jobs()));
}

// Three jobs in a row at most: the campaign job is due in every tick of a
// site whose cron runs each five minutes.
function test_cron_order_nobody_starves()
{
	$jobs = cron_order_test_jobs();
	$first = pg_cron_senders($jobs);
	$now = 10000000;
	$runs = array_fill_keys(array_keys($jobs), array('last_run_at' => $now - 100000, 'locked_until' => 0));
	$sent = 0;
	$order = array();

	for ($tick = 0; $tick < 9; $tick++, $now += 300) {
		$longest = pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now));
		$name = ($sent < PG_CRON_ORDER_MOST) ? pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now, null, $first), $first) : $longest;
		$sent = ($name !== $longest) ? $sent + 1 : 0;
		$runs[$name]['last_run_at'] = $now;
		$order[] = $name;
	}

	pg_assert_true(in_array('rates', $order, true) && in_array('backup', $order, true), implode(' ', $order));
}

// Both counts in one stored text.
function test_cron_order_counts()
{
	pg_assert_same(array('left_out' => 0, 'sent' => 0), pg_cron_order_counts(''));
	pg_assert_same(array('left_out' => 2, 'sent' => 1), pg_cron_order_counts('2,1'));
	pg_assert_same(array('left_out' => 0, 'sent' => 0), pg_cron_order_counts('-4,x'));
}

// job.php: the assistants' work before the dispatcher, the parts closed first.
function test_cron_order_job_script()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$done = strpos($source, 'pg_job_parts_done();');
	$carry = strpos($source, 'ws_requests_carry_first();');

	pg_assert_true(($done !== false) && ($done < $carry) && ($carry < strpos($source, '$dispatch_script = ')));
}
