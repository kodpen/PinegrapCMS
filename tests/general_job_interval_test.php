<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The general job on a host that does not start it every minute: its
 * ten-minute step runs whatever minutes the schedule line names, and the
 * Scheduled jobs card says the interval measured from the job's last runs
 * (pg_maintenance_cron_interval()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

// The ten-minute look with the settings texts kept in an array: $race makes
// another tick write its time between this one's read and its claim.
function general_job_interval_world()
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		eval('namespace PgGeneralJobInterval;'
			. 'class world { public static $kept = ""; public static $race = false; public static $drained = 0; }'
			. 'function pg_config_text($name) { return world::$kept; }'
			. 'function pg_config_text_claim($name, $expected, $value) {'
			. ' if (world::$race) { world::$kept = "other"; }'
			. ' if (world::$kept !== $expected) { return false; } world::$kept = $value; return true; }'
			. 'function pg_profile_flow_followers_drain() { world::$drained++; return 0; }'
			. "\n" . pg_test_function_source('pg_profile_flow_followers_look'));
	}

	\PgGeneralJobInterval\world::$kept = '';
	\PgGeneralJobInterval\world::$race = false;
	\PgGeneralJobInterval\world::$drained = 0;
}

// The minutes, from a full hour on, at which the step ran.
function general_job_interval_ran(array $minutes)
{
	general_job_interval_world();
	$hour = mktime(10, 0, 0, 1, 15, 2026);

	return array_values(array_filter($minutes, function ($minute) use ($hour) {
		return \PgGeneralJobInterval\pg_profile_flow_followers_look($hour + ($minute * 60));
	}));
}

function test_general_job_ten_minute_step_on_any_schedule_line()
{
	pg_assert_same(array(7, 22, 37, 52), general_job_interval_ran(array(7, 22, 37, 52)), '7-59/15: every tick');
	pg_assert_same(array(1, 11, 21, 31, 41, 51), general_job_interval_ran(range(1, 59, 5)), '1-59/5: every second tick');
	pg_assert_same(array(0, 10, 20, 30, 40, 50), general_job_interval_ran(range(0, 59)), 'every minute: once in ten');
	pg_assert_same(6, \PgGeneralJobInterval\world::$drained, 'the step itself ran as often');
}

function test_general_job_ten_minute_step_once_of_two_ticks()
{
	$now = mktime(10, 7, 0, 1, 15, 2026);

	general_job_interval_world();
	\PgGeneralJobInterval\world::$race = true;
	pg_assert_false(\PgGeneralJobInterval\pg_profile_flow_followers_look($now), 'the other tick took it');
	pg_assert_same(0, \PgGeneralJobInterval\world::$drained);

	general_job_interval_world();
	\PgGeneralJobInterval\world::$kept = (string) ($now + 7200);
	pg_assert_true(\PgGeneralJobInterval\pg_profile_flow_followers_look($now), 'a clock set back holds nothing up');
}

// A minute or an hour a tick must hit to run a step: job.php has none.
function test_general_job_waits_for_no_fixed_minute()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');

	pg_assert_same(0, preg_match('/\b(gm)?date\(\s*[\'"][iGHhg:]+[\'"]/', $source), 'no step asks for the clock\'s minute or hour');
	pg_assert_contains('pg_profile_flow_followers_look(time())', $source);
}

// Run times newest first from the gaps in minutes before the last run, one
// minute ago.
function general_job_interval_of(array $gaps, $age = 60)
{
	$now = 1800000000;
	$runs = array($now - $age);

	foreach ($gaps as $gap) {
		$runs[] = (int) (end($runs) - ($gap * 60));
	}

	return pg_maintenance_cron_interval($runs, $now);
}

function test_general_job_interval_is_measured()
{
	foreach (array(
		'every minute'                       => array(60, array(1, 1, 1, 1, 1, 1, 1, 1, 1)),
		'every minute, some seconds apart'   => array(60, array(1.2, 0.8, 1, 1.1, 0.9, 1, 1.3, 0.7, 1)),
		'every 5 minutes'                    => array(300, array(5, 5, 5, 5, 5, 5, 5, 5, 5)),
		'every 15 minutes'                   => array(900, array(15, 15, 15, 15, 15, 15, 15, 15, 15)),
		'every 15 minutes, runs of a minute' => array(900, array(16, 14, 15, 15.5, 14.5, 15, 15, 16, 14)),
		'once an hour'                       => array(3600, array(60, 60, 60, 60)),
		'four runs known'                    => array(900, array(15, 15, 15)),
		'one missed'                         => array(300, array(5, 5, 10, 5, 5, 5, 5, 5, 5)),
		'the last but one missed, few known' => array(900, array(30, 15, 15, 15)),
		'a night without the job'            => array(60, array(1, 1, 480, 1, 1, 1, 1, 1, 1)),
		'one late'                           => array(900, array(6, 24, 15, 15, 15, 15, 15, 15, 15)),
		'one by hand'                        => array(900, array(4, 11, 15, 15, 15)),
		'two by hand in one gap'             => array(900, array(4, 1, 10, 15, 15, 15, 15, 15, 15)),
		'two by hand in two gaps'            => array(900, array(4, 11, 15, 7, 8, 15, 15, 15, 15)),
		'the line changed a while ago'       => array(900, array(15, 15, 15, 15, 15, 1, 1, 1, 1)),
	) as $case => $row) {
		pg_assert_same($row[0], general_job_interval_of($row[1]), $case);
	}
}

function test_general_job_interval_is_not_guessed()
{
	foreach (array(
		'one run alone'               => array(),
		'two runs by hand'            => array(3),
		'three runs'                  => array(15, 15),
		'four clicks within a minute' => array(0.2, 0.2, 0.3),
		'no two gaps alike'           => array(1, 7, 20, 45, 3, 90),
	) as $case => $gaps) {
		pg_assert_same(0, general_job_interval_of($gaps), $case);
	}

	pg_assert_same(0, pg_maintenance_cron_interval(array(), 1800000000), 'never ran');
	pg_assert_same(0, pg_maintenance_cron_interval(array(1799999940, 1799999880, 0, 0, 0), 1800000000), 'the earlier runs are not known');
	pg_assert_same(0, general_job_interval_of(array(1, 1, -60, 1, 1, 1)), 'runs before the clock was set back are not compared');
	pg_assert_same(0, general_job_interval_of(array(1, 1, 1, 1, 1), 5400), 'every minute, but silent for an hour and a half');
	pg_assert_same(900, general_job_interval_of(array(15, 15, 15, 15), 1740), 'every 15 minutes, one tick overdue');
}

function test_general_job_card_says_the_measured_interval()
{
	$now = mktime(14, 6, 0, 1, 15, 2026);
	$line = function ($interval) use ($now) {
		return pg_maintenance_fold_cron($now - 60, $now, 7200, true, 6, 'H:i', 'j/n', $interval)['line'];
	};

	pg_assert_same('Runs every minute · 6 jobs with it', $line(60));
	pg_assert_same('Runs every 5 minutes · 6 jobs with it', $line(300));
	pg_assert_same('Runs every 15 minutes · 6 jobs with it', $line(900));
	pg_assert_same('Runs every 90 minutes · 6 jobs with it', $line(5400));
	pg_assert_same('Runs every hour · 6 jobs with it', $line(3600));
	pg_assert_same('Runs, last at 14:05 · 6 jobs with it', $line(0), 'the interval is not known');
}

// The runs the card measures: kept in cron_runs, all moved in one write.
function test_general_job_keeps_its_last_ten_runs()
{
	$kept = pg_cron_kept_runs('job');

	pg_assert_same(9, count($kept), 'nine runs before the last one');
	pg_assert_same('job', $kept['job_before1']);
	pg_assert_same('job_before8', $kept['job_before9']);
	pg_assert_same(1, substr_count(pg_test_function_source('pg_cron_ran'), 'INSERT INTO'), 'one write a run');

	pg_assert_same(array(900, 840, 0, 0, 0, 0, 0, 0, 0, 0), pg_maintenance_cron_runs(array('job_before1' => 840, 'job' => 900, 'mail_job' => 5)), 'newest first');
	pg_assert_same(0, array_sum(pg_maintenance_cron_runs(null)), 'before the table');
}
