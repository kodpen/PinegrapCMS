<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The maintenance scan's schedule (includes/fn/maintenance_scan.php): when a
 * scheduled run is due for each choice, the month's last day included; which
 * lines are new against what was told before, a line that comes back
 * included, and which lines this alert never tells; the operations alert's text
 * for none, one and several new lines; what a run leaves as told; the
 * Schedule row, the head's "No scheduled scan", the job that took the
 * Security Scan's place.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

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
		maintenance_scan_schedule_test_line('check:Write Permissions', 'high', 2000),
		maintenance_scan_schedule_test_line('security:file_php_unknown:a.php', 'high', 2100, 'security'),
		maintenance_scan_schedule_test_line('security:file_server_config:.htaccess', 'medium', 2200, 'security'),
		maintenance_scan_schedule_test_line('tool:clean_up', 'warning', 1000, 'tool'),
	);

	$new = pg_maintenance_scan_new_lines($lines, 1000);
	$ids = array();

	foreach ($new as $line) {
		$ids[] = $line['id'];
	}

	pg_assert_same(array('check:Write Permissions', 'security:file_server_config:.htaccess'), $ids, 'found after the told time; high and critical findings are the security alert\'s');
	pg_assert_same(array(), pg_maintenance_scan_new_lines($lines, 5000), 'nothing new');
	pg_assert_same(4, count(pg_maintenance_scan_new_lines($lines, 0)), 'never told: every line but the serious findings');
}

function test_maintenance_scan_schedule_line_back_after_one_scan_is_not_new()
{
	$day = 86400;
	$line = maintenance_scan_schedule_test_line('check:PHP Version', 'warning', 0);

	// Seen at 1000, told at 1000; gone at the next scan, back at the one after.
	$seen = pg_maintenance_scan_last_seen(array($line), array(), 1000);
	$found = pg_maintenance_scan_found_at(array($line), array(), 1000, $seen);

	$seen = pg_maintenance_scan_last_seen(array(), $seen, 1000 + $day);
	$found = pg_maintenance_scan_found_at(array(), $found, 1000 + $day, $seen);
	pg_assert_same(array('check:PHP Version' => 1000), $found, 'a line gone for one scan keeps its first sighting');

	$back = 1000 + 2 * $day;
	$merged = pg_maintenance_scan_merge(array(array('key' => 'PHP Version', 'state' => 'warn', 'title' => 'PHP Version', 'message' => '', 'value' => '', 'href' => '', 'detail' => array())), array(), array(), array(), $found, $back);
	pg_assert_same(1000, $merged[0]['found_at'], 'back with its old found_at');
	pg_assert_same(array(), pg_maintenance_scan_new_lines($merged, 1000 + $day), 'so it is not new');
}

function test_maintenance_scan_schedule_line_back_after_31_days_is_new()
{
	$day = 86400;
	$line = maintenance_scan_schedule_test_line('check:PHP Version', 'warning', 0);

	$seen = pg_maintenance_scan_last_seen(array($line), array(), 1000);
	$found = pg_maintenance_scan_found_at(array($line), array(), 1000, $seen);

	$at = 1000 + 30 * $day;
	$seen30 = pg_maintenance_scan_last_seen(array(), $seen, $at);
	pg_assert_same(array('check:PHP Version' => 1000), pg_maintenance_scan_found_at(array(), $found, $at, $seen30), 'still remembered on the 30th day');

	$at = 1000 + 31 * $day;
	$seen = pg_maintenance_scan_last_seen(array(), $seen, $at);
	$found = pg_maintenance_scan_found_at(array(), $found, $at, $seen);
	pg_assert_same(array(), $seen, 'last seen pruned after 30 days');
	pg_assert_same(array(), $found, 'first sighting forgotten with it');

	$merged = pg_maintenance_scan_merge(array(array('key' => 'PHP Version', 'state' => 'warn', 'title' => 'PHP Version', 'message' => '', 'value' => '', 'href' => '', 'detail' => array())), array(), array(), array(), $found, $at);
	pg_assert_same(1, count(pg_maintenance_scan_new_lines($merged, $at - 1)), 'back after 31 days: new');
}

function test_maintenance_scan_schedule_last_seen_seeded_from_the_run_before()
{
	$state = pg_maintenance_scan_state(array('finished' => 3000, 'found_at' => array('check:PHP Version' => 1000)));
	pg_assert_same(array('check:PHP Version' => 3000), $state['seen'], 'a row from before: its lines were seen by the run before');
	pg_assert_same(array('a' => 5), pg_maintenance_scan_state(array('seen' => array('a' => 5)))['seen'], 'kept');
}

function test_maintenance_scan_schedule_software_update_alone_sends_nothing()
{
	$lines = array(
		maintenance_scan_schedule_test_line('check:Software Update', 'warning', 2000),
		maintenance_scan_schedule_test_line('check:PHP Version', 'warning', 900),
	);

	pg_assert_same(array(), pg_maintenance_scan_new_lines($lines, 1000), 'Software Update is never told');
	pg_assert_same(5000, pg_maintenance_scan_report($lines, pg_maintenance_scan_state(array('told' => 1000, 'finished' => 1000)), 5000, true), 'told moves as for a run with nothing new');
}

function test_maintenance_scan_schedule_facts_with_their_own_alert_are_not_told()
{
	$ids = pg_maintenance_scan_untold_ids();

	foreach (array('Software Update', 'Operations Alerts', 'Last Backup', 'Scheduled Tasks', 'Object Storage', 'Directory File Integrity', 'SSL Status', 'Webhooks') as $key) {
		pg_assert_true(in_array('check:' . $key, $ids, true), $key . ' is not told by this alert');
	}

	$lines = array();

	foreach ($ids as $id) {
		$lines[] = maintenance_scan_schedule_test_line($id, 'high', 2000);
	}

	pg_assert_same(array(), pg_maintenance_scan_new_lines($lines, 1000), 'none of them is new');

	$lines[] = maintenance_scan_schedule_test_line('check:Write Permissions', 'high', 2000);
	$new = pg_maintenance_scan_new_lines($lines, 1000);
	pg_assert_same(1, count($new), 'a new Write Permissions line is still told');
	pg_assert_same('check:Write Permissions', $new[0]['id'], 'by its id');
}

function test_maintenance_scan_schedule_alert_text()
{
	$counts = array('lines' => 3, 'critical' => 0, 'high' => 1, 'medium' => 0, 'warning' => 2);

	pg_assert_same('', pg_maintenance_scan_alert_text(array(), $counts), 'nothing new, nothing sent');

	$one = pg_maintenance_scan_alert_text(array(maintenance_scan_schedule_test_line('check:SSL Status', 'high', 2000)), $counts);
	pg_assert_contains('a new problem: Title of check:SSL Status', $one, 'one line is named');
	pg_assert_contains('Open now: 3 (1 high, 2 warning)', $one, 'the counts by severity');
	pg_assert_contains('Site Settings > Maintenance scan', $one, 'where to look');

	$several = pg_maintenance_scan_alert_text(array(
		maintenance_scan_schedule_test_line('check:Write Permissions', 'high', 2000),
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

function test_maintenance_scan_schedule_daily_alert_not_held_by_the_day_rule()
{
	// A daily run is due half an hour before the day is over and may end in
	// less time than the run before, so its alert can come a little under a
	// day after the last one; it still goes out.
	$sent = mktime(3, 2, 0, 3, 10, 2027);
	$next = $sent + 86400 - PG_MAINTENANCE_SCAN_DUE_EARLY - 600;

	pg_assert_true(pg_ops_alert_due($sent, $next, pg_ops_alert_window('maintenance_scan')), 'the next daily run tells its new lines');
	pg_assert_false(pg_ops_alert_due($sent, $sent + 3600, pg_ops_alert_window('maintenance_scan')), 'never twice within a day');
	pg_assert_same(86400, pg_ops_alert_window('backup_stale'), 'other alerts keep their day');
	pg_assert_same(86400, pg_ops_alert_window('no_such_code'), 'an unknown code keeps the day');
}

function test_maintenance_scan_schedule_told_seeded_from_the_run_before()
{
	pg_assert_same(3000, pg_maintenance_scan_state(array('finished' => 3000))['told'], 'a row from before: the run before counts as told');
	pg_assert_same(2000, pg_maintenance_scan_state(array('finished' => 3000, 'told' => 2000))['told'], 'kept');
	pg_assert_same(0, pg_maintenance_scan_state(null)['told'], 'never scanned');
}

function test_maintenance_scan_schedule_row_faces()
{
	$now = mktime(12, 0, 0, 3, 10, 2027);

	$daily = pg_maintenance_scan_fold_schedule('daily', $now + 3600, $now);
	pg_assert_same(lang('Every day') . ' · ' . lang('scans and reports, fixes nothing by itself'), $daily['line'], 'every day');
	pg_assert_same(array(lang('On'), 'pg-tone-teal'), $daily['pill'], 'teal On');

	// March 15, 2027 is a Monday.
	$weekly = pg_maintenance_scan_fold_schedule('weekly', mktime(3, 0, 0, 3, 15, 2027), $now);
	pg_assert_contains(lang(array('string' => 'Every week, on {var:1}', 'vars' => lang('Monday'))), $weekly['line'], 'the weekday of the next run');

	$monthly = pg_maintenance_scan_fold_schedule('monthly', mktime(3, 0, 0, 4, 1, 2027), $now);
	pg_assert_contains(lang(array('string' => 'Every month, on day {var:1}', 'vars' => 1)), $monthly['line'], 'the day of the next run');

	$manual = pg_maintenance_scan_fold_schedule('manual', null, $now);
	pg_assert_same(lang('By hand only'), $manual['line'], 'by hand only');
	pg_assert_same(array(lang('Off'), 'pg-tone-amber'), $manual['pill'], 'amber Off');
	pg_assert_same('pg-tone-amber', $manual['tone'], 'amber tile');
}

function test_maintenance_scan_schedule_row_opened()
{
	$html = pg_maintenance_scan_schedule_html('weekly', true);

	foreach (pg_maintenance_scan_schedules() as $choice) {
		pg_assert_contains('name="maintenance_scan_schedule" id="maintenance_scan_schedule_' . $choice . '" value="' . $choice . '"', $html, $choice . ' is offered');
	}

	pg_assert_contains('value="weekly" checked="checked"', $html, 'the stored choice');
	pg_assert_contains('class="pg-seg flex-wrap"', $html, 'a segmented control');
	pg_assert_same(false, strpos($html, 'pgset-alerts'), 'alerts on: no way to them');

	$off = pg_maintenance_scan_schedule_html('daily', false);
	pg_assert_contains(h(lang('Alerts are off: nobody is told.')), $off, 'alerts off is said');
	pg_assert_contains('data-pg-settings="maintenance" data-pg-settings-section="pgset-alerts"', $off, 'and they open in the dialog');
	pg_assert_contains('no-submit', $off, 'the button does not save');

	$pane = file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance_scan.php');
	pg_assert_contains('id="pgset-scan-schedule"', $pane, 'the row is drawn');
	pg_assert_contains("post_value('maintenance_scan_schedule')", file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance_scan.save.php'), 'and saved under the same name');
}

function test_maintenance_scan_schedule_job_standing()
{
	$jobs = pg_cron_jobs();
	$now = 1000000000;
	$job = 'maintenance_scan_job';
	$state = function ($runs, $dispatched, $enabled) use ($jobs, $now, $job) {
		return pg_cron_job_standing($job, $jobs, $runs, $dispatched, $enabled, $now)['state'];
	};
	$old = $now - 30 * 86400;

	pg_assert_same('ok', $state(array('job' => $now - 60), array($job), true), 'switched on and the general job runs');
	pg_assert_same('ok', $state(array('job' => $now - 60, $job => $old), array($job), true), 'switched on again after a long time');
	pg_assert_same('off', $state(array('job' => $now - 60), array('auto_backup'), true), 'switched off');
	pg_assert_same('off', $state(array('job' => $now - 60, $job => $now - 3 * 3600), array(), true), 'switched off, last run three hours ago');
	pg_assert_same('aside', $state(array('job' => $now - 60, $job => $now - 1800), array(), true), 'switched off, run within the last two hours');
	pg_assert_same('general', $state(array(), array($job), true), 'switched on, the general job never ran');
	pg_assert_same('general', $state(array('job' => $old, $job => $old), array($job), true), 'the general job stopped');
	pg_assert_same('ok', $state(array($job => $now - 1800), array($job), true), 'a server task of its own runs it');
	pg_assert_same('task', $state(array('job' => $now - 60), array(), false), 'no job started by the general job, no task of its own');
	pg_assert_same('task', $state(array('job' => $now - 60, $job => $old), array(), false), 'its own task stopped');
	pg_assert_same('ok', $state(array($job => $now - 86400), array(), false), 'its own task runs');
	pg_assert_same('ok', $state(null, array(), true), 'before the run table');
	pg_assert_same($old, pg_cron_job_standing($job, $jobs, array($job => $old), array(), true, $now)['last'], 'its last finish');
}

function test_maintenance_scan_schedule_says_nothing_scans()
{
	$now = mktime(12, 0, 0, 3, 10, 2027);

	pg_assert_same('', pg_maintenance_scan_unkept_line(array('state' => 'ok', 'last' => 0), $now, 'H:i', 'j/n'), 'kept: nothing to say');
	$off = pg_maintenance_scan_unkept_line(array('state' => 'off', 'last' => 0), $now, 'H:i', 'j/n');
	pg_assert_same(lang('Nothing scans: the "Maintenance scan" job is off'), $off, 'the job is off');
	pg_assert_same(lang('Nothing scans: the general job is not running'), pg_maintenance_scan_unkept_line(array('state' => 'general', 'last' => 0), $now, 'H:i', 'j/n'), 'the general job');
	pg_assert_same(lang('Nothing scans: no server task runs the "Maintenance scan" job'), pg_maintenance_scan_unkept_line(array('state' => 'task', 'last' => 0), $now, 'H:i', 'j/n'), 'no task of its own');
	pg_assert_same(lang(array('string' => 'The "Maintenance scan" job is off; it last ran {var:1}', 'vars' => '11:30')), pg_maintenance_scan_unkept_line(array('state' => 'aside', 'last' => $now - 1800), $now, 'H:i', 'j/n'), 'off, with its last run');

	$face = pg_maintenance_scan_fold_schedule('daily', 0, $now, $off);
	pg_assert_same($off, $face['line'], 'the row does not say every day');
	pg_assert_same(array(lang('Off'), 'pg-tone-amber'), $face['pill'], 'nor On');
	pg_assert_same(lang('By hand only'), pg_maintenance_scan_fold_schedule('manual', null, $now, $off)['line'], 'by hand only needs no job');

	$html = pg_maintenance_scan_schedule_html('daily', true, $off);
	pg_assert_contains(h(lang('The schedule is kept only while Scheduled jobs runs the "Maintenance scan" job.')), $html, 'opened: what the schedule needs');
	pg_assert_contains('data-pg-settings="maintenance" data-pg-settings-section="pgset-cron"', $html, 'and the way to the switch');
	pg_assert_contains('value="daily" checked="checked"', $html, 'the choice stays');
	pg_assert_same(false, strpos(pg_maintenance_scan_schedule_html('daily', true), 'pgset-cron'), 'kept: no way');
	pg_assert_same(false, strpos(pg_maintenance_scan_schedule_html('manual', true, $off), 'pgset-cron'), 'by hand only: no way');

	$counts = pg_maintenance_scan_counts(array(), 26, 0);
	$security = pg_security_scan_state(array('last_finished' => 100));
	pg_assert_contains(lang('No scheduled scan'), pg_maintenance_scan_head_face($counts, 100, '', 'today', $security, 'daily', false)['line'], 'the head says it too');
	pg_assert_true(pg_maintenance_scan_kept_by(array('state' => 'aside', 'last' => 1)), 'run a moment ago');
	pg_assert_false(pg_maintenance_scan_kept_by(array('state' => 'general', 'last' => 0)), 'the general job stopped');
}

function test_maintenance_scan_schedule_head_says_no_scheduled_scan()
{
	$counts = pg_maintenance_scan_counts(array(), 26, 0);
	$security = pg_security_scan_state(array('last_finished' => 100));

	pg_assert_contains(lang('No scheduled scan'), pg_maintenance_scan_head_face($counts, 100, '', 'today', $security, 'manual')['line'], 'by hand only');
	pg_assert_contains(lang('No scheduled scan'), pg_maintenance_scan_head_face($counts, 0, '', '', $security, 'manual')['line'], 'never scanned');
	pg_assert_same(false, strpos(pg_maintenance_scan_head_face($counts, 100, '', 'today', $security, 'daily')['line'], lang('No scheduled scan')), 'a schedule runs');
	pg_assert_same(lang('Scanning now'), pg_maintenance_scan_head_face($counts, 100, lang('Scanning now'), 'today', $security, 'manual')['line'], 'a running scan says only its phase');
}

function test_maintenance_scan_schedule_job_took_the_security_scan_place()
{
	$jobs = pg_cron_jobs();

	pg_assert_true(isset($jobs['maintenance_scan_job']), 'the job is in the catalogue');
	pg_assert_same('heavy', $jobs['maintenance_scan_job']['lane'], 'heavy lane');
	pg_assert_same('maintenance_scan_job.php', $jobs['maintenance_scan_job']['script'], 'its script');
	pg_assert_false(isset($jobs['security_scan_job']), 'the Security Scan has no clock of its own');
	pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/maintenance_scan_job.php'), 'the script is there');
	pg_assert_contains('maintenance_scan_job.php', file_get_contents(PG_FUNCTIONS_DIR . '/security_scan_job.php'), 'a server task naming the old script runs the new one');

	pg_assert_same(array('maintenance_scan_job', 'auto_backup'), pg_cron_dispatch_names(true, 'security_scan_job, auto_backup'), 'a choice made before holds');
	pg_assert_same(array('maintenance_scan_job'), pg_cron_dispatch_names(true, 'security_scan_job,maintenance_scan_job'), 'named once');
	pg_assert_same(array(), pg_cron_dispatch_names(false, 'auto_backup'), 'master off');
	pg_assert_same(array(), pg_cron_dispatch_names(true, ''), 'nothing chosen');
}
