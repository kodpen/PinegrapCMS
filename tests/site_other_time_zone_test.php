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

// Site in Los Angeles, person in Tokyo: 21 December 16:30 on the site is
// 22 December 09:30 for them. The greeting card said "21 December · 09:30",
// and called a sign-in of their yesterday evening "today".
function test_site_other_time_zone_greeting_has_the_persons_day()
{
	$answer = site_other_time_zone_run('America/Los_Angeles', 'Asia/Tokyo', <<<'PHP'
require_once($pg_dir . '/includes/dashboard/v2/layout.php');
require_once($pg_dir . '/includes/dashboard/v2/page_greeting.php');
$now = strtotime('2026-12-21 16:30:00');
$answer = array(
	'when' => strip_tags(pg_dashboard_v2_local_when($now, ' · ', 'long')),
	'evening' => strip_tags(pg_dashboard_v2_since_text(strtotime('2026-12-21 06:00:00'), $now)),
	'morning' => strip_tags(pg_dashboard_v2_since_text(strtotime('2026-12-21 15:30:00'), $now)),
	'older' => strip_tags(pg_dashboard_v2_since_text(strtotime('2026-12-18 16:30:00'), $now)),
	'older_is' => strip_tags(get_absolute_time(array('timestamp' => strtotime('2026-12-19 12:00:00'), 'type' => 'date'))) . ' 09:30',
);
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_contains('22', (string) ($answer['when'] ?? json_encode($answer)));
	pg_assert_contains(' · 09:30', (string) ($answer['when'] ?? ''));
	pg_assert_same('yesterday 23:00', $answer['evening'] ?? null);
	pg_assert_same('today 08:30', $answer['morning'] ?? null);
	pg_assert_same($answer['older_is'] ?? '', $answer['older'] ?? null);
}

// A record of 1 October 00:20 read in winter said 30 September 23:20 on the
// form views and widgets, and a filter by day left it out.
function test_site_other_time_zone_record_dates_follow_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	foreach (get_standard_fields_for_view() as $field) {
		if ($field['type'] === 'date and time') {
			pg_assert_contains('FROM_UNIXTIME(CASE WHEN ', $field['sql_name'], $field['value']);
		}
	}

	date_default_timezone_set($zone);
}

// The figures over the Orders list counted an order of a day's first hour on
// the day before, beside a list that has it on its own day.
function test_site_other_time_zone_orders_figures_follow_a_clock_change()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_figures.php');

	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	$days = pg_order_list_spark_days(array('start_month' => 10, 'start_day' => 20, 'start_year' => 2026, 'stop_month' => 10, 'stop_day' => 28, 'stop_year' => 2026));
	$expected = pg_site_time_sql('orders.order_date', '%Y-%m-%d', mktime(0, 0, 0, 10, 20, 2026), mktime(23, 59, 59, 10, 28, 2026));

	date_default_timezone_set($zone);

	pg_assert_same($expected, $days['bucket']);
	pg_assert_contains('CASE WHEN', $days['bucket'], 'an offset on each side of the change');
	pg_assert_same(9, count($days['keys']), 'the day of the change is one day');
	pg_assert_contains('pg_order_list_spark_days($vo)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php'));
}

// The daily counts of an accounting or ad service, over a change.
function test_site_other_time_zone_daily_counts_follow_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	$counts = pg_accounting_sync_counts_sql(strtotime('2026-10-15 00:00:00'), strtotime('2026-10-28 12:00:00'));
	pg_assert_contains("THEN IF(status = 'sent', sent_at, updated_at) + 7200 ELSE", $counts);

	date_default_timezone_set($zone);
	pg_assert_contains("pg_site_day_number_sql('created_at', \$since, (int) \$now)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions_log.php'));
}

// A waiting send's next time was an hour off when its start lies past a change.
function test_site_other_time_zone_waiting_send_follows_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	$sends = pg_messages_sends_branch_sql('automatic', pg_messages_sends_filters(array()), array('id' => 4, 'role' => 2), strtotime('2026-03-20 12:00:00'));
	pg_assert_contains('COALESCE(CASE WHEN UNIX_TIMESTAMP(c.start_time) < ', $sends['sql']);

	date_default_timezone_set($zone);
}

// "Unpublish N days after it ends" is N calendar days: 86400 seconds each put
// the hour off across a clock change, and the daily check a whole day late.
function test_site_other_time_zone_event_leaves_on_its_day()
{
	pg_assert_contains("strtotime(\$event['end_date_and_time'] . ' +' . (int) \$event['unpublish_days'] . ' days')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php'));
}

// A weekend let from Friday 10:00 to Monday 10:00, read by staff in Tokyo:
// the mail to those waiting for a freed place carried the <time> element in
// its subject and named Saturday 03:00, the clock of whoever cancelled.
function test_site_other_time_zone_freed_place_mail_keeps_the_events_days()
{
	$answer = site_other_time_zone_run('America/Los_Angeles', 'Asia/Tokyo', <<<'PHP'
require_once($pg_dir . '/includes/fn/stock_notify.php');
$event = array('name' => 'Camera') + pg_calendar_event_date_range(0, '2027-01-08', '2027-01-11', '2027-01-08 10:00:00', '2027-01-11 10:00:00', 1, 1);
$mail = pg_stock_notify_event_mail('Camera', pg_stock_notify_event_when($event, false), '');
$answer = array('subject' => $mail['subject'], 'body' => $mail['body'], 'shared' => pg_stock_notify_event_when($event, true));
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_contains('Friday, 8 January 2027 10:00 - Monday, 11 January 2027 10:00', (string) ($answer['subject'] ?? json_encode($answer)));
	pg_assert_true(strpos((string) ($answer['subject'] ?? '<'), '<') === false, 'no markup in the subject');
	pg_assert_true(strpos((string) ($answer['body'] ?? '&lt;'), '&lt;') === false, 'no markup printed in the body');
	pg_assert_same('', $answer['shared'] ?? null, 'shared places name no date');
	pg_assert_contains('pg_stock_notify_event_when(', (string) strstr((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/stock_notify.php'), 'function pg_stock_notify_event_send('), 'the send asks it');
}

// The door's list of dates named the same let by the reader's own clock.
function test_site_other_time_zone_check_in_keeps_the_events_clock()
{
	$answer = site_other_time_zone_run('America/Los_Angeles', 'Asia/Tokyo', <<<'PHP'
require_once($pg_dir . '/includes/fn/event_check_in.php');
$answer = array('date' => pg_check_in_event_date(array('start_date_and_time' => '2027-01-08 10:00:00')));
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_contains('Friday, 8 January 2027 at 10:00', (string) ($answer['date'] ?? json_encode($answer)));
}

// Staff read "06:30 EST" for an answer of 14:30 beside "14:30" of the same
// e-mail: a format that names the zone took that of the signed-in sender.
function test_site_other_time_zone_form_mail_names_the_sites_clock()
{
	$answer = site_other_time_zone_run('Europe/Istanbul', 'America/New_York', <<<'PHP'
$answer = array();
foreach (array('mail' => array('email' => true), 'text' => array(), 'page' => array('email' => false)) as $where => $context) {
	$previous = pg_sw_render_context($context);
	$answer[$where] = prepare_form_data_for_output('2027-03-05 14:30', 'date and time', false, 'j H:i T');
	pg_sw_render_context($previous);
}
PHP
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('mail' => '5 14:30 +03', 'text' => '5 14:30 +03', 'page' => '5 06:30 EST'), $answer);
}
