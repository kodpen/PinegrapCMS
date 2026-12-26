<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the operations alerts (includes/fn/ops_alerts.php): who an alert
 * e-mail goes to, the once-a-day rule, the stored detail, the state file's
 * shape, when a backup is stale, which scheduled jobs count as stopped, how
 * the error log, the disk and the certificate are judged - and
 * pg_backup_newest() (includes/fn/backup.php), the one reading of the backup
 * folder the alert and the System Status tile share.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A typed list is used as typed: any separator, repeats and invalid entries out.
function test_ops_alerts_recipients_typed_list()
{
	pg_assert_same(
		array('a@example.com', 'b@example.com', 'c@example.com'),
		pg_ops_alert_recipients(" a@example.com, b@example.com;c@example.com  A@EXAMPLE.COM, not-an-address ", array('site@example.com'))
	);
}

// Nothing typed: the first valid fallback alone, never the whole list.
function test_ops_alerts_recipients_fallback_is_one_address()
{
	pg_assert_same(array('site@example.com'), pg_ops_alert_recipients('', array('', 'broken', 'site@example.com', 'other@example.com')));
	pg_assert_same(array(), pg_ops_alert_recipients('   ', array('')));
}

// The settings screen refuses what is not an address, and only that.
function test_ops_alerts_recipients_invalid_entries()
{
	pg_assert_same(array('nobody', 'x@'), pg_ops_alert_recipients_invalid('a@example.com, nobody; x@ ,'));
	pg_assert_same(array(), pg_ops_alert_recipients_invalid(''));
	pg_assert_same(array(), pg_ops_alert_recipients_invalid('a@example.com b@example.com'));
}

// Once per code per day; a clock set back does not hold an alert for ever.
function test_ops_alerts_due_once_a_day()
{
	$now = 2000000000;

	pg_assert_true(pg_ops_alert_due(0, $now));
	pg_assert_false(pg_ops_alert_due($now - 3600, $now));
	pg_assert_false(pg_ops_alert_due($now - 86399, $now));
	pg_assert_true(pg_ops_alert_due($now - 86400, $now));
	pg_assert_false(pg_ops_alert_due($now + 3600, $now));
	pg_assert_true(pg_ops_alert_due($now + 90000, $now));
	pg_assert_true(pg_ops_alert_due($now - 700, $now, 600));
}

// The detail is plain text on one line, short enough for notifications.title.
function test_ops_alerts_clean_detail()
{
	pg_assert_same('Disk <full> & more', pg_ops_alert_clean_detail("<b>Disk</b>\n  &lt;full&gt; &amp;\tmore "));

	$long = pg_ops_alert_clean_detail(str_repeat('ş', 400));

	pg_assert_same(250, mb_strlen($long, 'UTF-8'));
	pg_assert_true(strlen($long) <= 1000);
	pg_assert_same('…', mb_substr($long, -1, 1, 'UTF-8'));

	pg_assert_same('', pg_ops_alert_clean_detail('   '));
}

// A webhook address in an alert keeps its scheme and host only: Slack, Discord
// and Zapier carry the secret in the path, so path, query, fragment and any
// user:password part never reach the bell, the mail or System Status.
function test_ops_alerts_mask_webhook_url()
{
	pg_assert_same('https://hooks.slack.com/…', pg_ops_alert_mask_url('https://hooks.slack.com/services/T000/B000/XXXXSECRET'));
	pg_assert_same('https://hooks.example.com/…', pg_ops_alert_mask_url('https://hooks.example.com/?token=abc'));
	pg_assert_same('https://hooks.example.com/…', pg_ops_alert_mask_url('https://hooks.example.com#key'));
	pg_assert_same('https://hooks.example.com', pg_ops_alert_mask_url('https://hooks.example.com'));
	pg_assert_same('https://hooks.example.com', pg_ops_alert_mask_url('https://hooks.example.com/'));
	pg_assert_same('http://example.com:8080/…', pg_ops_alert_mask_url(' HTTP://user:pass@Example.com:8080/hook '));
	pg_assert_same('…', pg_ops_alert_mask_url('not a url'));
	pg_assert_same('…', pg_ops_alert_mask_url('/relative/path?secret=1'));
	pg_assert_same('…', pg_ops_alert_mask_url(''));
}

// Whatever the file held, the state has its keys, typed, and no foreign codes.
function test_ops_alerts_state_normalize()
{
	pg_assert_same(array('sent' => array(), 'pass' => 0), pg_ops_alert_state_normalize(null));
	pg_assert_same(array('sent' => array(), 'pass' => 0), pg_ops_alert_state_normalize('garbage'));

	$state = pg_ops_alert_state_normalize(array(
		'sent' => array('backup_stale' => '1700000000', '../x' => 5, 'Upper' => 3, 7 => 9),
		'pass' => '1700000500',
		'other' => 'kept',
	));

	pg_assert_same(array('backup_stale' => 1700000000), $state['sent']);
	pg_assert_same(1700000500, $state['pass']);
	pg_assert_same('kept', $state['other']);
}

// A backup is stale after a month (pg_backup_age_state()); never having one
// is not this alert.
function test_ops_alerts_backup_stale()
{
	$now = 2000000000;

	pg_assert_false(pg_ops_backup_stale(0, $now));
	pg_assert_false(pg_ops_backup_stale($now - (8 * 86400), $now));
	pg_assert_false(pg_ops_backup_stale($now - 2592000, $now));
	pg_assert_true(pg_ops_backup_stale($now - 2592001, $now));
}

// A catalogue shaped like pg_cron_jobs(), without its lang() calls.
function pg_test_ops_alerts_jobs()
{
	return array(
		'job'             => array('stale_after' => 7200, 'dispatch' => false),
		'auto_backup'     => array('stale_after' => 1209600, 'dispatch' => true),
		'api_webhook_job' => array('stale_after' => 3600, 'dispatch' => true, 'inline' => true),
		'mail_job'        => array('stale_after' => 3600, 'dispatch' => false, 'inline' => true),
		'seo_score_job'   => array('stale_after' => 172800, 'dispatch' => true),
	);
}

// A stopped general job is the only answer: the rest stopped because it did.
function test_ops_alerts_cron_general_job_first()
{
	$now = 2000000000;

	$runs = array(
		'job'             => $now - 7201,
		'api_webhook_job' => $now - 7201,
		'mail_job'        => $now - 7201,
	);

	pg_assert_same(array('job'), pg_ops_cron_stalled(pg_test_ops_alerts_jobs(), $runs, $now, array('api_webhook_job'), true));

	$runs['job'] = $now - 7200;

	pg_assert_same(array('api_webhook_job', 'mail_job'), pg_ops_cron_stalled(pg_test_ops_alerts_jobs(), $runs, $now, array('api_webhook_job'), true));
}

// Never run is not a failure; a job silent for a week past its limit is retired.
function test_ops_alerts_cron_never_and_retired()
{
	$now = 2000000000;
	$jobs = pg_test_ops_alerts_jobs();

	pg_assert_same(array(), pg_ops_cron_stalled($jobs, array(), $now, array(), false));
	pg_assert_same(array(), pg_ops_cron_stalled($jobs, array('job' => $now - 7200 - 604801), $now, array(), false));
	pg_assert_same(array('job'), pg_ops_cron_stalled($jobs, array('job' => $now - 7200 - 604800), $now, array(), false));
}

// An inline job counts while it is switched on; the mail pass always is.
function test_ops_alerts_cron_inline_switch()
{
	$now = 2000000000;
	$jobs = pg_test_ops_alerts_jobs();

	$runs = array(
		'job'             => $now - 60,
		'api_webhook_job' => $now - 4000,
		'mail_job'        => $now - 4000,
	);

	pg_assert_same(array('mail_job'), pg_ops_cron_stalled($jobs, $runs, $now, array(), true));
	pg_assert_same(array('mail_job'), pg_ops_cron_stalled($jobs, $runs, $now, array(), false));
	pg_assert_same(array('api_webhook_job', 'mail_job'), pg_ops_cron_stalled($jobs, $runs, $now, array('api_webhook_job'), true));
}

// A dispatched job counts when it is selected, or while dispatching is off
// (then it has a schedule of its own); deselected, it was switched off.
function test_ops_alerts_cron_dispatched_selection()
{
	$now = 2000000000;
	$jobs = pg_test_ops_alerts_jobs();

	$runs = array(
		'job'           => $now - 60,
		'seo_score_job' => $now - 172801,
	);

	pg_assert_same(array('seo_score_job'), pg_ops_cron_stalled($jobs, $runs, $now, array('seo_score_job'), true));
	pg_assert_same(array(), pg_ops_cron_stalled($jobs, $runs, $now, array('auto_backup'), true));
	pg_assert_same(array('seo_score_job'), pg_ops_cron_stalled($jobs, $runs, $now, array(), false));
}

// A job whose own setting stops it (E-mail Campaigns with campaign mail off)
// is never started by the dispatcher and ends at once from its own crontab
// line: it has not stopped, it was switched off.
function test_ops_alerts_cron_inactive_job()
{
	$now = 2000000000;
	$jobs = pg_test_ops_alerts_jobs();

	$runs = array(
		'job'           => $now - 60,
		'seo_score_job' => $now - 172801,
	);

	pg_assert_same(array(), pg_ops_cron_stalled($jobs, $runs, $now, array('seo_score_job'), true, array('seo_score_job')));
	pg_assert_same(array(), pg_ops_cron_stalled($jobs, $runs, $now, array(), false, array('seo_score_job')));
	pg_assert_same(array('seo_score_job'), pg_ops_cron_stalled($jobs, $runs, $now, array('seo_score_job'), true, array('auto_backup')));
}

// The callers pass the jobs whose own setting stops them.
function test_ops_alerts_cron_callers_pass_inactive()
{
	foreach (array('includes/fn/ops_alerts.php', 'includes/fn/launch_journey_site.php', 'includes/fn/problem_report.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true(strpos($source, 'pg_cron_inactive_jobs()') !== false, $file);
	}
}

// The general job's limit is two hours, the number the alert and the System
// Status tile read from the same catalogue.
function test_ops_alerts_general_job_limit_in_catalogue()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');

	pg_assert_true(preg_match("/'job' => array\\(\\s*'label'\\s*=> lang\\('General job'\\),\\s*'script'\\s*=> 'job\\.php',\\s*'interval'\\s*=> 60,\\s*'stale_after' => 7200,/", $source) === 1);
}

// The folder reading: folders holding their dump and automatic archives
// count, at the dump's time and the archive's; the install fixtures, stray
// files and folders without a dump do not, and the newest stamp wins.
function test_ops_alerts_backup_newest_reads_the_folder()
{
	$directory = sys_get_temp_dir() . '/pg_backup_newest_' . getmypid() . '_' . mt_rand(1000, 9999);

	pg_assert_same(array('count' => 0, 'newest' => 0), pg_backup_newest($directory));

	mkdir($directory);
	mkdir($directory . '/english_default');
	mkdir($directory . '/manual_backup');
	file_put_contents($directory . '/manual_backup/sql.sql', 'x');
	file_put_contents($directory . '/auto_backup_2026-10-42.zip', 'x');
	file_put_contents($directory . '/notes.txt', 'x');

	touch($directory . '/english_default', 1900000000);
	touch($directory . '/manual_backup/sql.sql', 1700000000);
	touch($directory . '/manual_backup', 1700000000);
	touch($directory . '/auto_backup_2026-10-42.zip', 1800000000);
	touch($directory . '/notes.txt', 1950000000);

	$found = pg_backup_newest($directory);
	pg_assert_same(array('count' => 2, 'newest' => 1800000000), $found);

	// A folder without its dump (the Backup Manager's "incomplete" row) is
	// no backup, however new its own time; and a backup folder written into
	// later (its download archive, a write probe) keeps its dump's time.
	mkdir($directory . '/incomplete');
	touch($directory . '/incomplete', 1990000000);
	touch($directory . '/manual_backup/sql.sql', 1850000000);
	touch($directory . '/manual_backup', 1995000000);

	$moved = pg_backup_newest($directory);

	unlink($directory . '/auto_backup_2026-10-42.zip');
	unlink($directory . '/notes.txt');
	unlink($directory . '/manual_backup/sql.sql');
	rmdir($directory . '/manual_backup');
	rmdir($directory . '/incomplete');
	rmdir($directory . '/english_default');
	rmdir($directory);

	pg_assert_same(array('count' => 2, 'newest' => 1850000000), $moved, 'the dump\'s time, and no empty folder');
}

// An alert row reaches the bell of a manager and above, nobody below.
function test_ops_alerts_notification_visibility()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$rights = function ($role) {
		return array('id' => 5, 'role' => $role, 'manage_ecommerce' => true, 'manage_forms' => true, 'manage_erp' => true, 'manage_erp_cash' => true);
	};

	pg_assert_true(pg_notification_visible(array('action' => 'ops'), $rights(0)));
	pg_assert_true(pg_notification_visible(array('action' => 'ops'), $rights(2)));
	pg_assert_false(pg_notification_visible(array('action' => 'ops'), $rights(3)));
}

// Error log lines inside the hour are counted, the cut first line of a tail
// and the older lines are not, and the most frequent message is named.
function test_ops_alerts_error_lines_since()
{
	$since = strtotime('2026-10-19 10:00:00');

	$line = function ($time, $message) {
		return '[' . $time . '] ' . json_encode(array('level' => 'warning', 'message' => $message));
	};

	$text = implode("\n", array(
		'ning","message":"cut in half"}',
		$line('2026-10-19 09:59:59', 'Too old'),
		$line('2026-10-19 10:00:00', 'Undefined index: a'),
		$line('2026-10-19 10:10:00', 'Division by zero'),
		$line('2026-10-19 10:20:00', 'Undefined index: a'),
		'[2026-10-19 10:30:00] not json',
		'',
	));

	pg_assert_same(array('count' => 4, 'top' => 'Undefined index: a', 'top_count' => 2), pg_ops_error_lines_since($text, $since));
	pg_assert_same(array('count' => 0, 'top' => '', 'top_count' => 0), pg_ops_error_lines_since('', $since));
}

// A tail starts at the first whole line; a short file is read whole.
function test_ops_alerts_read_tail()
{
	$path = sys_get_temp_dir() . '/pg_ops_tail_' . getmypid() . '_' . mt_rand(1000, 9999) . '.log';

	file_put_contents($path, "first line\nsecond line\nthird\n");

	pg_assert_same("first line\nsecond line\nthird\n", pg_ops_read_tail($path, 1000));
	pg_assert_same("third\n", pg_ops_read_tail($path, 10));

	unlink($path);

	pg_assert_same('', pg_ops_read_tail($path, 10));
}

// Low disk: under the share of the disk or under 1 GB; 0 or an unknown
// reading says nothing.
function test_ops_alerts_disk_low()
{
	$gb = 1073741824;

	pg_assert_false(pg_ops_disk_low(50 * $gb, 100 * $gb, 10));
	pg_assert_true(pg_ops_disk_low(9 * $gb, 100 * $gb, 10));
	pg_assert_false(pg_ops_disk_low(10 * $gb, 100 * $gb, 10));
	pg_assert_true(pg_ops_disk_low(0.5 * $gb, 4 * $gb, 10));
	pg_assert_true(pg_ops_disk_low(0.5 * $gb, false, 10));
	pg_assert_false(pg_ops_disk_low(9 * $gb, 100 * $gb, 0));
	pg_assert_false(pg_ops_disk_low(false, 100 * $gb, 10));
	pg_assert_true(pg_ops_disk_low(150 * $gb, 2000 * $gb, 10));
}

// Only a public host name has a certificate to check.
function test_ops_alerts_certificate_host()
{
	pg_assert_same('www.example.com', pg_ops_certificate_host(' WWW.Example.com:8443 '));
	pg_assert_same('', pg_ops_certificate_host('127.0.0.1:8000'));
	pg_assert_same('', pg_ops_certificate_host('[::1]:443'));
	pg_assert_same('', pg_ops_certificate_host('localhost'));
	pg_assert_same('', pg_ops_certificate_host('site.localhost'));
	pg_assert_same('', pg_ops_certificate_host(''));
	pg_assert_same('', pg_ops_certificate_host('bad host.com'));
}

// A certificate is expiring within the days given, expired once its end has
// passed, unknown when it could not be read.
function test_ops_alerts_certificate_state()
{
	$now = 2000000000;

	pg_assert_same('unknown', pg_ops_certificate_state(0, $now, 14));
	pg_assert_same('expired', pg_ops_certificate_state($now, $now, 14));
	pg_assert_same('expiring', pg_ops_certificate_state($now + (13 * 86400), $now, 14));
	pg_assert_same('ok', pg_ops_certificate_state($now + (14 * 86400), $now, 14));
}

// Without the constants (no init.php here) the thresholds are the step's
// defaults.
function test_ops_alerts_threshold_defaults()
{
	pg_assert_same(array('error_rate' => 50, 'disk_percent' => 10, 'mail_failures' => 10, 'cert_days' => 14), pg_ops_alert_thresholds());
}

// The integrity check stays quiet while an update's files wait for their
// database upgrade: they are compared with the old release otherwise.
function test_ops_alerts_integrity_waits_for_the_upgrade()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
	$start = strpos($source, 'function pg_ops_alerts_check_integrity(');
	$body = substr($source, $start, strpos($source, 'check_directory_file_integrity();', $start) - $start);

	pg_assert_contains('pg_schema_upgrade_pending()', $body);
}

// An alert about the shop (the sales watch, the delivery tower, a pack
// closed short) leaves the bell while commerce is switched off: its link
// opens a screen that refuses then. The software's own alerts stay.
function test_ops_alerts_shop_alerts_follow_commerce()
{
	pg_assert_true(pg_ops_alert_visible('pack_short', 1, true), 'a pack closed short, commerce on');
	pg_assert_false(pg_ops_alert_visible('pack_short', 1, false), 'a pack closed short, commerce off');
	pg_assert_false(pg_ops_alert_visible('return_spike', 0, false), 'a sales watch alert, commerce off');
	pg_assert_false(pg_ops_alert_visible('parcel_stuck', 0, false), 'a delivery tower alert, commerce off');
	pg_assert_true(pg_ops_alert_visible('backup_failed', 2, false), 'a software alert, commerce off');
	pg_assert_true(pg_ops_alert_visible('contacts_hot', 2, false), 'hot contacts, commerce off');
	pg_assert_false(pg_ops_alert_visible('pack_short', 3, true), 'never below manager');
	pg_assert_true(pg_ops_alert_visible('gone_code', 1, false), 'an unknown code still reaches the manager');

	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
	pg_assert_true(pg_notification_visible(array('action' => 'ops', 'order_total' => 'pack_short'), array('id' => 5, 'role' => 1)), 'the bell asks it');
}

// A sales watch row opens the product it names while the product is there,
// the alert's own screen once the product was deleted.
function test_ops_alerts_bell_url_of_a_deleted_product()
{
	pg_assert_same('edit_product.php?id=42', pg_ops_alert_bell_url('price_error', 1, 42, true, false), 'the product');
	pg_assert_same('view_products.php', pg_ops_alert_bell_url('price_error', 1, 42, false, false), 'the product was deleted');
	pg_assert_same('view_pick_waves.php', pg_ops_alert_bell_url('pack_short', 1, 42, true, false), 'only a sales row opens a product');
	pg_assert_same('welcome.php', pg_ops_alert_bell_url('integrity', 1, 0, false, false), 'the reader rule still holds');
}

// An alert told once a day per subject keeps its send times in the state
// file alone; when that file cannot be opened the code's newest bell row
// holds it instead, or every pass would send it again.
function test_ops_alerts_subject_alert_without_the_state_file()
{
	pg_assert_false(pg_ops_alert_reads_bell(true, true), 'a subject, the file read: the file alone');
	pg_assert_true(pg_ops_alert_reads_bell(false, true), 'a subject, no file: the bell row');
	pg_assert_true(pg_ops_alert_reads_bell(true, false), 'no subject: the bell row too');
	pg_assert_true(pg_ops_alert_reads_bell(false, false));
}

// A count of one reads as one in what the alerts say.
function test_ops_alerts_counts_of_one()
{
	pg_assert_same('The certificate of shop.test ends in 1 day (2 Jan)', pg_ops_certificate_ending_text('shop.test', 1, '2 Jan'));
	pg_assert_same('The certificate of shop.test ends in 9 days (2 Jan)', pg_ops_certificate_ending_text('shop.test', 9, '2 Jan'));
	pg_assert_same('PHP errors recorded in the last hour: 1. The most frequent (1 time): Undefined index', pg_ops_error_spike_text(array('count' => 1, 'top' => 'Undefined index', 'top_count' => 1)));
	pg_assert_same('PHP errors recorded in the last hour: 12. The most frequent (7 times): Undefined index', pg_ops_error_spike_text(array('count' => 12, 'top' => 'Undefined index', 'top_count' => 7)));
	pg_assert_same('PHP errors recorded in the last hour: 3.', pg_ops_error_spike_text(array('count' => 3, 'top' => '', 'top_count' => 0)));
}
