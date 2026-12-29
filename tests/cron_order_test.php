<?php

/**
 * The order of the scheduled jobs while work of an assistant waits: the work
 * itself, a job that sends, the job due longest (pg_cron_due_choice(),
 * pg_cron_pick()).
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/cron.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php';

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

/**
 * Four weeks of a site with every job of the catalogue on.
 *
 * @param int    $step     seconds between two ticks
 * @param string $work     none: no assistant's work; short: calls that leave
 *                         the job its turn; long: calls that use up the tick
 * @param bool   $campaign the campaign job has something to send in every tick
 * @return array runs (name => count), late (hours, the daily jobs), often (hours, those due more often)
 */
function cron_order_test_weeks($step, $work, $campaign = true, $new = '')
{
	$jobs = array_filter(pg_cron_jobs(), function ($job) {
		return !empty($job['dispatch']) && empty($job['inline']);
	});
	$first = array_diff(pg_cron_senders($jobs), $campaign ? array() : array('email_campaign_job'));
	$now = 100000000;
	$end = $now + 28 * 86400;
	$runs = $late = $began = array();
	$count = $place = 0;

	foreach ($jobs as $name => $job) {
		$runs[$name] = array('last_run_at' => $now - (int) ($job['interval'] * (7 - $place++ % 7) / 7), 'locked_until' => 0);
		$late[$name] = 0;

		// A job switched on now: no run to its name.
		if (($new !== '') && (($new === '*') || (strpos($name, $new) === 0))) {
			$runs[$name]['last_run_at'] = 0;
		}
	}

	$start = $now;
	$ran = array_fill_keys(array_keys($jobs), 0);

	for (; $now < $end; $now += $step) {
		$longest = pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now));

		if ($longest === null) {
			$count = 0;
			continue;
		}

		$name = $longest;
		$waited = pg_cron_overdue($jobs, $runs, $longest, $now);

		if (($work !== 'none') && !pg_cron_order_job_first($count, $waited)) {
			$count = max(0, $count) + 1;

			if ($work === 'long') {
				continue;
			}

			$name = pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now, null, $first), $first);
			$count = ($name === $longest) ? 0 : $count;
		} else {
			$count = pg_cron_order_job_went($count, $waited);
		}

		if ($runs[$name]['last_run_at'] > 0) {
			$late[$name] = max($late[$name], pg_cron_overdue($jobs, $runs, $name, $now));
		} else {
			$began[] = $now - $start;
		}

		$runs[$name]['last_run_at'] = $now;
		$ran[$name]++;
	}

	$most = array('late' => 0, 'often' => 0);

	foreach ($jobs as $name => $job) {
		$kind = ($job['interval'] >= 86400) ? 'late' : 'often';
		$most[$kind] = max($most[$kind], $late[$name], pg_cron_overdue($jobs, $runs, $name, $end));
	}

	return array('runs' => $ran, 'late' => round($most['late'] / 3600, 1), 'often' => round($most['often'] / 3600, 1), 'began' => round(($began ? max($began) : 0) / 3600, 1));
}

// Every job of the catalogue runs, whatever the assistants and the campaigns
// have to do. The hours are the latest a job comes; with cron each hour and
// calls that use up the tick two ticks of three are the late job's.
function test_cron_order_weeks_of_the_catalogue()
{
	foreach (array(300 => array(4, 8), 900 => array(13, 17), 3600 => array(25, 38)) as $step => $most) {
		foreach (array('short' => $most[0], 'long' => $most[1]) as $work => $hours) {
			foreach (array(true, false) as $campaign) {
				$weeks = cron_order_test_weeks($step, $work, $campaign);
				$said = $step . ' s, ' . $work . ($campaign ? ', campaign' : '') . ': ' . $weeks['late'] . ' h, ' . $weeks['often'] . ' h';

				pg_assert_true(min($weeks['runs']) > 0, $said . ', never: ' . implode(' ', array_keys($weeks['runs'], 0, true)));
				pg_assert_true(max($weeks['late'], $weeks['often']) <= $hours, $said);
			}
		}
	}

	pg_assert_true(cron_order_test_weeks(3600, 'none')['late'] > 15, 'an hourly cron is late without an assistant too');
}

// Jobs just switched on have no last run: they count as late, else the ones
// behind them would wait days with cron each hour.
function test_cron_order_weeks_with_new_jobs()
{
	foreach (array('erp_' => array(9, 34), '*' => array(39, 42)) as $new => $most) {
		$weeks = cron_order_test_weeks(3600, 'long', true, $new);
		$said = $new . ': first run ' . $weeks['began'] . ' h, late ' . $weeks['late'] . ' h, ' . $weeks['often'] . ' h';

		pg_assert_true(min($weeks['runs']) > 0, $said);
		pg_assert_true(($weeks['began'] > 0) && ($weeks['began'] <= $most[0]), $said);
		pg_assert_true(max($weeks['late'], $weeks['often']) <= $most[1], $said);
	}
}

// One count for the assistants' work and the sending jobs, and half a day.
function test_cron_order_job_first()
{
	pg_assert_same(false, pg_cron_order_job_first(0, 0));
	pg_assert_same(false, pg_cron_order_job_first(2, 43199));
	pg_assert_same(true, pg_cron_order_job_first(3, 0));
	pg_assert_same(true, pg_cron_order_job_first(0, 43200));
	pg_assert_same(true, pg_cron_order_job_first(-1, 43200));
	pg_assert_same(false, pg_cron_order_job_first(-2, 90000), 'every third tick is the assistants\'');
	pg_assert_same(-1, pg_cron_order_job_went(3, 43200));
	pg_assert_same(-2, pg_cron_order_job_went(-1, 43200));
	pg_assert_same(0, pg_cron_order_job_went(3, 43199));

	$jobs = cron_order_test_jobs();
	pg_assert_same(100, pg_cron_overdue($jobs, array('campaign' => array('last_run_at' => 1000)), 'campaign', 1400));
	pg_assert_same(0, pg_cron_overdue($jobs, array('campaign' => array('last_run_at' => 1000)), 'campaign', 1200), 'not due yet');
	pg_assert_same(43200, pg_cron_overdue($jobs, array(), 'campaign', 1400), 'never ran');
}

// The accountant's pack is built once a month: it waits for the repeats that
// belong in it, also where it goes first as a sender.
function test_cron_order_pack_waits_for_repeats()
{
	$jobs = array_intersect_key(pg_cron_jobs(), array_flip(array('erp_accountant_job', 'erp_invoice_recurring_job', 'erp_expense_recurring_job')));
	$now = 100000000;
	$day = function ($pack, $invoices, $expenses) use ($now) {
		return array(
			'erp_accountant_job'        => array('last_run_at' => $pack ? $now - $pack : 0),
			'erp_invoice_recurring_job' => array('last_run_at' => $now - $invoices),
			'erp_expense_recurring_job' => array('last_run_at' => $now - $expenses),
		);
	};
	$next = function ($runs, $allowed = null) use ($jobs, $now) {
		return pg_cron_pick($jobs, $runs, $now, $allowed, pg_cron_senders($jobs))['light'];
	};

	pg_assert_same('erp_invoice_recurring_job', $next($day(100000, 90000, 100)), 'a repeating invoice is due');
	pg_assert_same('erp_expense_recurring_job', $next($day(100000, 100, 90000)), 'a repeating expense is due');
	pg_assert_same('erp_invoice_recurring_job', $next($day(0, 90000, 100)), 'the pack never ran');
	pg_assert_same('erp_accountant_job', $next($day(100000, 100, 100)), 'both are done');
	pg_assert_same('erp_accountant_job', $next($day(100000, 90000, 90000), array('erp_accountant_job')), 'both are switched off');
	pg_assert_same('erp_accountant_job', $next($day(172800, 90000, 100)), 'a day late: it waits no longer');
}

// The campaign job goes ahead only with something to send, a request that did
// not come further puts no sender ahead, and the job gets its time limit back.
function test_cron_order_what_puts_a_sender_ahead()
{
	pg_assert_contains('pg_cron_campaign_waits()', pg_test_function_source('pg_cron_dispatch_next'));
	pg_assert_contains('$stand !== $began', pg_test_function_source('ws_requests_carry'));

	$first = pg_test_function_source('ws_requests_carry_first');
	pg_assert_contains('$moved = ws_requests_carry();', $first);
	pg_assert_contains('pg_time_limit((int) $limit)', $first);
}

// job.php: the assistants' work before the dispatcher, the parts closed first.
function test_cron_order_job_script()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	$done = strpos($source, 'pg_job_parts_done();');
	$carry = strpos($source, 'ws_requests_carry_first();');

	pg_assert_true(($done !== false) && ($done < $carry) && ($carry < strpos($source, '$dispatch_script = ')));
}
