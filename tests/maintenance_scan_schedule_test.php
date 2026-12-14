<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The maintenance scan's schedule (includes/fn/maintenance_scan.php): when a
 * scheduled run is due for each choice, the month's last day included; which
 * lines are new against what was told before; the operations alert's text
 * for none, one and several new lines; what a run leaves as told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');

function maintenance_scan_schedule_test_line($id, $severity, $found_at, $source = 'check')
{
	return array('id' => $id, 'source' => $source, 'severity' => $severity, 'title' => 'Title of ' . $id, 'found_at' => $found_at);
}

function test_maintenance_scan_schedule_unknown_is_daily()
{
	pg_assert_same(array('daily', 'weekly', 'monthly', 'manual'), pg_maintenance_scan_schedules(), 'the four choices');
	pg_assert_same('weekly', pg_maintenance_scan_schedule_value('weekly'), 'a known choice');
	pg_assert_same('daily', pg_maintenance_scan_schedule_value('hourly'), 'an unknown one');
	pg_assert_same('daily', pg_maintenance_scan_schedule_value(array('manual')), 'no string');
}

function test_maintenance_scan_schedule_next_daily_and_weekly()
{
	$finished = mktime(3, 0, 0, 3, 10, 2027);

	pg_assert_same(mktime(3, 0, 0, 3, 11, 2027), pg_maintenance_scan_next_due('daily', $finished), 'a day later');
	pg_assert_same(mktime(3, 0, 0, 3, 17, 2027), pg_maintenance_scan_next_due('weekly', $finished), 'seven days later');
	pg_assert_same(0, pg_maintenance_scan_next_due('daily', 0), 'never scanned: due at once');
	pg_assert_same(null, pg_maintenance_scan_next_due('manual', $finished), 'by hand only: never');
	pg_assert_same(null, pg_maintenance_scan_next_due('manual', 0), 'by hand only, never scanned: never');
}

function test_maintenance_scan_schedule_next_monthly_month_end()
{
	pg_assert_same(mktime(3, 0, 0, 2, 10, 2027), pg_maintenance_scan_next_due('monthly', mktime(3, 0, 0, 1, 10, 2027)), 'the same day next month');
	pg_assert_same(mktime(3, 0, 0, 2, 28, 2027), pg_maintenance_scan_next_due('monthly', mktime(3, 0, 0, 1, 31, 2027)), 'January 31 to the last day of February');
	pg_assert_same(mktime(3, 0, 0, 2, 29, 2028), pg_maintenance_scan_next_due('monthly', mktime(3, 0, 0, 1, 30, 2028)), 'a leap year keeps February 29');
	pg_assert_same(mktime(3, 0, 0, 4, 30, 2027), pg_maintenance_scan_next_due('monthly', mktime(3, 0, 0, 3, 31, 2027)), 'March 31 to April 30');
	pg_assert_same(mktime(3, 0, 0, 1, 31, 2028), pg_maintenance_scan_next_due('monthly', mktime(3, 0, 0, 12, 31, 2027)), 'over the year end');
}

function test_maintenance_scan_schedule_due()
{
	$finished = mktime(3, 0, 0, 3, 10, 2027);
	$state = pg_maintenance_scan_state(array('schedule' => 'daily', 'finished' => $finished));

	pg_assert_false(pg_maintenance_scan_due($state, $finished + 3600), 'an hour after the last run');
	pg_assert_false(pg_maintenance_scan_due($state, $finished + 86400 - PG_MAINTENANCE_SCAN_DUE_EARLY - 1), 'just before the day is over');
	pg_assert_true(pg_maintenance_scan_due($state, $finished + 86400 - PG_MAINTENANCE_SCAN_DUE_EARLY), 'a day later, less the margin');

	$weekly = pg_maintenance_scan_state(array('schedule' => 'weekly', 'finished' => $finished));
	pg_assert_false(pg_maintenance_scan_due($weekly, $finished + 6 * 86400), 'six days later');
	pg_assert_true(pg_maintenance_scan_due($weekly, $finished + 7 * 86400), 'seven days later');

	$monthly = pg_maintenance_scan_state(array('schedule' => 'monthly', 'finished' => mktime(3, 0, 0, 1, 31, 2027)));
	pg_assert_false(pg_maintenance_scan_due($monthly, mktime(2, 0, 0, 2, 27, 2027)), 'not before the month is over');
	pg_assert_true(pg_maintenance_scan_due($monthly, mktime(3, 0, 0, 2, 28, 2027)), 'the last day of February');

	pg_assert_true(pg_maintenance_scan_due(pg_maintenance_scan_state(array('schedule' => 'monthly')), 1000), 'never scanned');
	pg_assert_false(pg_maintenance_scan_due(pg_maintenance_scan_state(array('schedule' => 'manual')), 1000), 'by hand only, never scanned');

	$cut = pg_maintenance_scan_state(array('schedule' => 'weekly', 'finished' => $finished, 'started' => $finished + 60, 'phase' => 'security'));
	pg_assert_true(pg_maintenance_scan_due($cut, $finished + 120), 'a run cut short goes on');

	$cut['schedule'] = 'manual';
	pg_assert_false(pg_maintenance_scan_due($cut, $finished + 120), 'by hand only: the job does not carry it on');
}

function test_maintenance_scan_schedule_new_lines()
{
	$lines = array(
		maintenance_scan_schedule_test_line('check:PHP Version', 'warning', 900),
		maintenance_scan_schedule_test_line('check:SSL Status', 'high', 2000),
		maintenance_scan_schedule_test_line('security:file_php_unknown:a.php', 'high', 2100, 'security'),
		maintenance_scan_schedule_test_line('security:file_server_config:.htaccess', 'medium', 2200, 'security'),
		maintenance_scan_schedule_test_line('tool:clean_up', 'warning', 1000, 'tool'),
	);

	$new = pg_maintenance_scan_new_lines($lines, 1000);
	$ids = array();

	foreach ($new as $line) {
		$ids[] = $line['id'];
	}

	pg_assert_same(array('check:SSL Status', 'security:file_server_config:.htaccess'), $ids, 'found after the told time; high and critical findings are the security alert\'s');
	pg_assert_same(array(), pg_maintenance_scan_new_lines($lines, 5000), 'nothing new');
	pg_assert_same(4, count(pg_maintenance_scan_new_lines($lines, 0)), 'never told: every line but the serious findings');
}

function test_maintenance_scan_schedule_alert_text()
{
	$counts = array('lines' => 3, 'critical' => 0, 'high' => 1, 'medium' => 0, 'warning' => 2);

	pg_assert_same('', pg_maintenance_scan_alert_text(array(), $counts), 'nothing new, nothing sent');

	$one = pg_maintenance_scan_alert_text(array(maintenance_scan_schedule_test_line('check:SSL Status', 'high', 2000)), $counts);
	pg_assert_contains('a new problem: Title of check:SSL Status', $one, 'one line is named');
	pg_assert_contains('3 problems are open: 1 high, 2 warning', $one, 'the counts by severity');
	pg_assert_contains('Site Settings > Maintenance scan', $one, 'where to look');

	$several = pg_maintenance_scan_alert_text(array(
		maintenance_scan_schedule_test_line('check:SSL Status', 'high', 2000),
		maintenance_scan_schedule_test_line('check:PHP Version', 'warning', 2000),
	), $counts);
	pg_assert_contains('2 new problems', $several, 'several are counted');
	pg_assert_contains('1 high, 2 warning', $several, 'the counts by severity');
}

function test_maintenance_scan_schedule_told_after()
{
	pg_assert_same(5000, pg_maintenance_scan_told_after(1000, 5000, false, 0, false), 'a run by hand: the person saw the list');
	pg_assert_same(5000, pg_maintenance_scan_told_after(1000, 5000, true, 0, false), 'scheduled, nothing new');
	pg_assert_same(5000, pg_maintenance_scan_told_after(1000, 5000, true, 2, true), 'scheduled, the alert was sent');
	pg_assert_same(1000, pg_maintenance_scan_told_after(1000, 5000, true, 2, false), 'held back, silenced or alerts off: told at a later run');
}

function test_maintenance_scan_schedule_told_seeded_from_the_run_before()
{
	pg_assert_same(3000, pg_maintenance_scan_state(array('finished' => 3000))['told'], 'a row from before: the run before counts as told');
	pg_assert_same(2000, pg_maintenance_scan_state(array('finished' => 3000, 'told' => 2000))['told'], 'kept');
	pg_assert_same(0, pg_maintenance_scan_state(null)['told'], 'never scanned');
}
