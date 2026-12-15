<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what stopped scheduled jobs cost the System Status figure
 * (pg_ops_cron_score_charge() in includes/fn/ops_alerts.php and
 * pg_system_status_score() in includes/fn/system_status.php): a stopped
 * general job is a failure of its own, and every stopped job behind it
 * weighs as a failed check does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The general job and 24 jobs it dispatches, each selected for it.
 *
 * @return array pg_cron_jobs()'s shape
 */
function pg_test_cron_score_jobs()
{
	$jobs = array('job' => array('stale_after' => 7200, 'dispatch' => false));

	for ($n = 1; $n <= 24; $n++) {
		$jobs['job_' . $n] = array('stale_after' => 86400, 'dispatch' => true);
	}

	return $jobs;
}

/**
 * Every job's last finish set $age seconds back.
 *
 * @param int $now
 * @param int $age
 * @return array key => unix time
 */
function pg_test_cron_score_runs($now, $age)
{
	$runs = array();

	foreach (array_keys(pg_test_cron_score_jobs()) as $key) {
		$runs[$key] = $now - $age;
	}

	return $runs;
}

// The figure of a site whose other checks all pass: the weights that ran
// total 271, Scheduled Tasks' own 6 among them.
function pg_test_cron_score_figure(array $runs, $now, $penalty = 0)
{
	$jobs = pg_test_cron_score_jobs();
	$charge = pg_ops_cron_score_charge($jobs, $runs, $now, array_keys($jobs), true, array(), 6, 18);
	$stalled = $charge['general'] || $charge['behind'];

	return pg_system_status_score($penalty + ($stalled ? 6 : 0) + $charge['extra'], 271 + $charge['extra']);
}

// The site of the report: the general job and every job behind it last
// finished 7 days ago. The figure read 98; it is now far from full.
function test_system_status_cron_score_general_job_week_old()
{
	$now = 2000000000;
	$runs = pg_test_cron_score_runs($now, 7 * 86400);
	$jobs = pg_test_cron_score_jobs();

	$charge = pg_ops_cron_score_charge($jobs, $runs, $now, array_keys($jobs), true, array(), 6, 18);

	pg_assert_true($charge['general'], 'the general job has stopped');
	pg_assert_same(24, count($charge['behind']), 'every job behind it is counted');
	pg_assert_same(18 + 23 * 6, $charge['extra'], 'its own weight, and a failed check for each job past the first');

	$figure = pg_test_cron_score_figure($runs, $now);
	pg_assert_true($figure < 70, 'far from full: ' . $figure);
}

// Every job fresh: nothing is charged and the figure is as it was.
function test_system_status_cron_score_fresh_jobs_as_before()
{
	$now = 2000000000;
	$runs = pg_test_cron_score_runs($now, 60);
	$jobs = pg_test_cron_score_jobs();

	$charge = pg_ops_cron_score_charge($jobs, $runs, $now, array_keys($jobs), true, array(), 6, 18);

	pg_assert_false($charge['general']);
	pg_assert_same(array(), $charge['behind']);
	pg_assert_same(0, $charge['extra']);
	pg_assert_same(100, (int) round(pg_test_cron_score_figure($runs, $now)));
	pg_assert_same((int) round(100 - (100 * 18 / 271)), (int) round(pg_test_cron_score_figure($runs, $now, 18)), 'another failure weighs as before');
}

// The general job alone stopped: its own failure beside the tile's.
function test_system_status_cron_score_general_job_alone()
{
	$now = 2000000000;
	$runs = pg_test_cron_score_runs($now, 60);
	$runs['job'] = $now - 7201;

	$charge = pg_ops_cron_score_charge(pg_test_cron_score_jobs(), $runs, $now, array(), true, array(), 6, 18);

	pg_assert_true($charge['general']);
	pg_assert_same(array(), $charge['behind']);
	pg_assert_same(18, $charge['extra']);

	$runs['job'] = $now - 7200;
	pg_assert_false(pg_ops_cron_score_charge(pg_test_cron_score_jobs(), $runs, $now, array(), true, array(), 6, 18)['general'], 'at its warning time it has not stopped yet');
}

// One job behind a running general job costs what the tile always cost.
function test_system_status_cron_score_one_job_costs_the_tile()
{
	$now = 2000000000;
	$runs = pg_test_cron_score_runs($now, 60);
	$runs['job_3'] = $now - 86401;
	$jobs = pg_test_cron_score_jobs();

	$charge = pg_ops_cron_score_charge($jobs, $runs, $now, array_keys($jobs), true, array(), 6, 18);

	pg_assert_same(array('job_3'), $charge['behind']);
	pg_assert_same(0, $charge['extra']);
}

// What the alert would not count is not charged either: a job switched
// off, a job not selected for the general job, a job that never ran. A week
// past its limit still counts here: the tile keeps saying so.
function test_system_status_cron_score_agrees_with_the_alert()
{
	$now = 2000000000;
	$jobs = pg_test_cron_score_jobs();
	$runs = pg_test_cron_score_runs($now, 30 * 86400);
	$runs['job'] = $now - 60;
	unset($runs['job_4']);

	$charge = pg_ops_cron_score_charge($jobs, $runs, $now, array('job_1', 'job_2', 'job_3', 'job_4'), true, array('job_2'), 6, 18);

	pg_assert_same(array('job_1', 'job_3'), $charge['behind']);
	pg_assert_same(6, $charge['extra']);
}

// The figure is the share of what ran that is in trouble, within 0 to 100.
function test_system_status_score_share_of_what_ran()
{
	pg_assert_same(100, (int) round(pg_system_status_score(0, 271)));
	pg_assert_same(50, (int) round(pg_system_status_score(50, 100)));
	pg_assert_same(100, (int) round(pg_system_status_score(0, 0)), 'nothing ran');
	pg_assert_same(0, (int) round(pg_system_status_score(150, 100)));
	pg_assert_same(100, (int) round(pg_system_status_score(-5, 100)));
}

// The Scheduled Tasks chip opens on what is wrong, then its rows, then the
// Scheduled jobs row one press away.
function test_system_status_cron_chip_leads_with_the_general_job()
{
	$check = array('group' => 'maintenance', 'key' => 'Scheduled Tasks', 'icon' => 'bi-clock-fill', 'state' => 'fail', 'title' => 'Scheduled Tasks', 'label' => 'Scheduled Tasks', 'message' => 'm', 'value' => '25 stopped', 'generic' => false, 'href' => 'settings.php#pgset-cron', 'priority' => false, 'job' => false,
		'detail' => array(array('label' => 'General job', 'state' => 'fail', 'when' => '7 days ago')),
		'lead' => 'The general job has not finished for 7 days.');

	$chips = pg_system_status_chips(array($check), 0);
	$lead = strpos($chips, '<p class="pg-job-panel-note fg-danger">The general job has not finished for 7 days.</p>');

	pg_assert_true($lead !== false, 'the first line');
	pg_assert_true($lead < strpos($chips, 'General job'), 'ahead of the rows');
	pg_assert_contains('href="settings.php#pgset-cron"', $chips, 'the way out');

	unset($check['lead']);
	pg_assert_false(strpos(pg_system_status_chips(array($check), 0), 'fg-danger">') !== false, 'no line without one');
}
