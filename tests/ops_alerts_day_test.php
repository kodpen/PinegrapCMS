<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an operations alert still says months later
 * (includes/fn/ops_alerts.php): the backup's and the stopped jobs' alerts name
 * the day and hour in the site's zone, and the alert about e-mails opens the
 * list with the whole month a refused message is kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');

// The alert's words are stored once and read for months, by everyone: the
// moment is named, in the site's zone even when the check runs in the request
// of a person whose own zone is another.
function test_ops_alerts_day_names_the_moment_in_the_site_zone()
{
	$result = pg_test_php_run('
		define("DATE_FORMAT", "day_month");
		define("TIME_FORMAT", "twenty_four_hours");
		define("USER_LOGGED_IN", true);
		define("USER_TIMEZONE", "Asia/Tokyo");
		require($pg_dir . "/functions.php");
		date_default_timezone_set("Europe/Berlin");
		$now = time();
		$jobs = array("job" => array("label" => "General job"), "mail" => array("label" => "Mail job"));
		$runs = array("job" => $now - 10800, "mail" => $now - 7200);
		echo json_encode(array(
			"backup" => pg_ops_backup_stale_text($now - 3456000),
			"cron"   => pg_ops_cron_stalled_text(array("job", "mail"), $jobs, $runs),
			"times"  => array(date("H:i T", $now - 3456000), date("H:i T", $now - 10800), date("H:i T", $now - 7200)),
			"years"  => array(date("Y", $now - 3456000), date("Y", $now - 10800)),
		));
	');

	if ($result === null) {
		return;
	}

	pg_assert_same('', (string) ($result['error'] ?? ''), 'the run');

	if (isset($result['error'])) {
		return;
	}

	pg_assert_contains($result['years'][0] . ' ' . $result['times'][0], $result['backup'], 'the backup\'s day and hour');
	pg_assert_contains('General job (last finished ', $result['cron']);
	pg_assert_contains($result['years'][1] . ' ' . $result['times'][1], $result['cron'], 'the first job\'s day and hour');
	pg_assert_contains($result['times'][2], $result['cron'], 'the second job\'s hour');
	pg_assert_false(strpos($result['backup'] . $result['cron'], 'ago'), 'no time counted from the day of the alert');
	pg_assert_false(strpos($result['backup'] . $result['cron'], '<'), 'plain text');
}

// Both checks store those sentences.
function test_ops_alerts_day_checks_store_the_moment()
{
	pg_assert_contains('pg_ops_backup_stale_text(', pg_test_function_source('pg_ops_alerts_check_backup'));
	pg_assert_contains('pg_ops_cron_stalled_text(', pg_test_function_source('pg_ops_alerts_check_cron'));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
	pg_assert_false(strpos($source, 'get_relative_time('), 'no alert is worded from the moment it is written');
}

// Refused messages are kept for 30 days and the list opens on 7: the alert's
// address names the e-mail channel and the period that holds them all.
function test_ops_alerts_day_mail_alert_opens_the_kept_month()
{
	$url = pg_ops_alert_bell_url('mail_failures', 1, 0, false, false);
	pg_assert_same('messages_sends.php?channel=email&period=30', $url);

	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
	$filters = pg_messages_sends_filters($query);
	pg_assert_same('email', $filters['channel']);
	pg_assert_same('30', (string) $filters['period']);
	pg_assert_same('', $filters['state'], 'failed, and queued to be tried again');
	pg_assert_same($url, pg_messages_sends_url($filters), 'the address the screen builds itself');

	pg_assert_contains((string) ((int) $filters['period'] * 86400), pg_test_function_source('pg_mail_queue_sweep'), 'as long as a failed message is kept');
}
