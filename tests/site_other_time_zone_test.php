<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a site whose time zone is not the server's, read by a person in
 * yet another zone: which clock and which day a panel screen shows, and the
 * days a query counts across a clock change.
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

/**
 * Runs $script in a fresh PHP as a signed-in person of $user_zone on a site
 * in $site_zone: both are constants, so one process holds one pair. The
 * script leaves its answer in $answer. Null when PHP cannot be started again.
 */
function site_other_time_zone_run($site_zone, $user_zone, $script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgzone');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. "define('SOFTWARE_LANGUAGE', 'en');\ndefine('DATE_FORMAT', 'day_month');\ndefine('TIME_FORMAT', 'twenty_four_hours');\n"
		. "define('USER_LOGGED_IN', true);\ndefine('USER_TIMEZONE', " . var_export($user_zone, true) . ");\n"
		. 'date_default_timezone_set(' . var_export($site_zone, true) . ");\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n" . 'echo json_encode($answer);' . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $lines), true);

	return is_array($answer) ? $answer : array('error' => implode("\n", $lines));
}

// An event at 09:00 on the site stood as "18:00" beside the site's day for a
// person in Berlin, while the calendar itself says 09:00.
function test_site_other_time_zone_calendars_card_keeps_the_events_clock()
{
	$answer = site_other_time_zone_run('America/Los_Angeles', 'Europe/Berlin', <<<'PHP'
require_once($pg_dir . '/includes/dashboard/v2/layout.php');
require_once($pg_dir . '/includes/dashboard/v2/cards/calendars.php');
$answer = array('time' => pg_dashboard_v2_calendar_time(strtotime('2026-12-22 09:00:00')));
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('time' => '09:00'), $answer);
	pg_assert_contains(': pg_dashboard_v2_calendar_time($start)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/calendars.php'), 'the card draws it');
}

// The shift's hours are the site's; "You can check in from" beside them was
// the person's own clock.
function test_site_other_time_zone_volunteer_check_in_keeps_the_shifts_clock()
{
	pg_assert_contains(
		"strtotime((string) \$time), 'type' => 'time', 'timezone_type' => 'site'",
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/volunteer_check_in.php')
	);
}
