<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the days off read from a holiday calendar address
 * (ws_ical_events() in includes/workspace/workdays.php): a moved occurrence
 * of a yearly day shares the day's UID and must not replace it, a yearly rule
 * that is not the same date for ever is read as its days, and a cancelled
 * day is no day off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');

// A company calendar as Google and Outlook export it: a yearly day off with
// one year moved (same UID, RECURRENCE-ID), and a one-off day that was
// cancelled.
function ws_holiday_feed_test_sample()
{
	return implode("\r\n", array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'BEGIN:VEVENT',
		'UID:founding@example.com',
		'DTSTART;VALUE=DATE:20260512',
		'DTEND;VALUE=DATE:20260513',
		'RRULE:FREQ=YEARLY',
		'SUMMARY:Founding day',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:founding@example.com',
		'RECURRENCE-ID;VALUE=DATE:20270512',
		'DTSTART;VALUE=DATE:20270514',
		'DTEND;VALUE=DATE:20270515',
		'SUMMARY:Founding day',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:picnic@example.com',
		'DTSTART;VALUE=DATE:20261120',
		'DTEND;VALUE=DATE:20261121',
		'STATUS:CANCELLED',
		'SUMMARY:Company picnic',
		'END:VEVENT',
		'END:VCALENDAR',
	));
}

// The sync keys the rows by uid: every event must have its own. The year
// moved away leaves its own date: a yearly row would keep 12 May 2027 a day
// off beside the 14th, so the day is given year by year without it.
function test_workspace_holiday_feed_moved_occurrence_leaves_its_own_date()
{
	$by_uid = array();

	foreach (ws_ical_events(ws_holiday_feed_test_sample(), false, '2029-12-31') as $event) {
		$by_uid[$event['uid']] = $event;
	}

	pg_assert_true(isset($by_uid['founding@example.com|20260512']), 'the first year is read');
	pg_assert_same('2026-05-12', $by_uid['founding@example.com|20260512']['start'], 'the first year keeps its own date');
	pg_assert_false(isset($by_uid['founding@example.com|20270512']) && ($by_uid['founding@example.com|20270512']['start'] === '2027-05-12'), 'the moved year is not a day off on its old date');
	pg_assert_true(isset($by_uid['founding@example.com|20280512']), 'the years after it come back');
	pg_assert_true(isset($by_uid['founding@example.com|20290512']), 'up to the last day asked');
	pg_assert_false(isset($by_uid['founding@example.com|20300512']), 'not past it');
	pg_assert_true(isset($by_uid['founding@example.com|20270512']), 'the moved year has a uid of its own');
	pg_assert_same('2027-05-14', $by_uid['founding@example.com|20270512']['start'], 'the moved year is on its new day');
	pg_assert_false($by_uid['founding@example.com|20270512']['yearly'], 'the moved year is a one-off');
	pg_assert_false(isset($by_uid['founding@example.com']), 'no yearly row is left to bring the old date back');
}

// A calendar of one event, for the cases below.
function ws_holiday_feed_test_one($lines)
{
	return implode("\r\n", array_merge(array('BEGIN:VCALENDAR', 'VERSION:2.0', 'BEGIN:VEVENT', 'UID:day@example.com', 'SUMMARY:Day'), $lines, array('END:VEVENT', 'END:VCALENDAR')));
}

// The starts of the days read, in order.
function ws_holiday_feed_test_starts($text)
{
	$starts = array();

	foreach (ws_ical_events($text, false, '2028-12-31') as $event) {
		$starts[] = $event['start'] . ($event['yearly'] ? ' yearly' : '');
	}

	return $starts;
}

// A plain yearly day stays one row that comes back every year.
function test_workspace_holiday_feed_plain_yearly_day_stays_one_row()
{
	pg_assert_same(array('2026-04-23 yearly'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20260423', 'DTEND;VALUE=DATE:20260424', 'RRULE:FREQ=YEARLY;BYMONTH=4;BYMONTHDAY=23'))), 'the same date every year');
}

// Thanksgiving falls on the fourth Thursday of November: 26 Nov 2026, not 27.
function test_workspace_holiday_feed_nth_weekday_rule_is_not_a_fixed_date()
{
	pg_assert_same(
		array('2025-11-27', '2026-11-26', '2027-11-25', '2028-11-23'),
		ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20251127', 'DTEND;VALUE=DATE:20251128', 'RRULE:FREQ=YEARLY;BYMONTH=11;BYDAY=4TH'))),
		'each year on its own Thursday'
	);
	pg_assert_same(
		array('2026-05-25', '2027-05-31', '2028-05-29'),
		ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20260525', 'RRULE:FREQ=YEARLY;BYMONTH=5;BYDAY=-1MO'))),
		'the last Monday of May'
	);
}

// A rule that ends is no day off after it.
function test_workspace_holiday_feed_ending_rule_stops()
{
	pg_assert_same(array('2025-03-10', '2026-03-10'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20250310', 'RRULE:FREQ=YEARLY;UNTIL=20260310'))), 'UNTIL');
	pg_assert_same(array('2025-03-10', '2026-03-10'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20250310', 'RRULE:FREQ=YEARLY;COUNT=2'))), 'COUNT');
	pg_assert_same(array('2024-03-10', '2026-03-10', '2028-03-10'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20240310', 'RRULE:FREQ=YEARLY;INTERVAL=2'))), 'every second year');
}

// A year left out with EXDATE is a working day that year.
function test_workspace_holiday_feed_exdate_leaves_the_year_out()
{
	pg_assert_same(array('2026-06-01', '2028-06-01'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20260601', 'RRULE:FREQ=YEARLY', 'EXDATE;VALUE=DATE:20270601'))), 'the year left out');
}

// A day kept on the last day of February, as Pinegrap's own calendars write it.
function test_workspace_holiday_feed_last_day_of_february()
{
	$expected = array('2024-02-29', '2025-02-28', '2026-02-28', '2027-02-28', '2028-02-29');

	pg_assert_same($expected, ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20240229', 'RRULE:FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=-1'))), 'the last day');
	pg_assert_same($expected, ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20240229', 'RRULE:FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=29,-1;BYSETPOS=1'))), 'the 29th or the last day');
	pg_assert_same(array('2026-02-28'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20260228', 'RRULE:FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=-1;BYSETPOS=1,2'))), 'several positions are not followed');
}

// A rule the reader does not follow gives its first day only, never a fixed date for ever.
function test_workspace_holiday_feed_unread_rule_gives_its_first_day()
{
	pg_assert_same(array('2026-01-05'), ws_holiday_feed_test_starts(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20260105', 'RRULE:FREQ=YEARLY;BYDAY=MO;BYSETPOS=1'))), 'BYSETPOS');
}

// Without DTEND a DURATION of days gives the last day.
function test_workspace_holiday_feed_duration_gives_the_last_day()
{
	$events = ws_ical_events(ws_holiday_feed_test_one(array('DTSTART;VALUE=DATE:20260330', 'DURATION:P3D')), false);

	pg_assert_same('2026-04-01', $events[0]['end'], 'three days off');
}

function test_workspace_holiday_feed_cancelled_day_is_no_day_off()
{
	foreach (ws_ical_events(ws_holiday_feed_test_sample(), false) as $event) {
		pg_assert_false($event['uid'] === 'picnic@example.com', 'a cancelled day is left out');
	}
}

// The same address added twice for the same people read its days twice: a
// day left out on one row still counted from the other.
function test_workspace_holiday_feed_same_address_is_known()
{
	$feeds = array(
		array('id' => 4, 'url' => 'https://calendar.example.com/tr.ics', 'department_id' => 0),
		array('id' => 5, 'url' => 'https://calendar.example.com/de.ics', 'department_id' => 3),
	);

	pg_assert_same(4, ws_holiday_feed_known('https://calendar.example.com/tr.ics', 0, $feeds), 'the same address for the company');
	pg_assert_same(4, ws_holiday_feed_known('webcal://calendar.example.com/tr.ics', 0, $feeds), 'webcal names the same address');
	pg_assert_same(4, ws_holiday_feed_known(' https://calendar.example.com/tr.ics ', 0, $feeds), 'spaces around it');
	pg_assert_same(0, ws_holiday_feed_known('https://calendar.example.com/tr.ics', 3, $feeds), 'the same address for a department is its own row');
	pg_assert_same(5, ws_holiday_feed_known('https://calendar.example.com/de.ics', 3, $feeds), 'the department\'s own address again');
	pg_assert_same(0, ws_holiday_feed_known('https://calendar.example.com/us.ics', 0, $feeds), 'a new address');
	pg_assert_same(0, ws_holiday_feed_known('', 0, $feeds), 'no address');
}

function test_workspace_holiday_feed_add_refuses_a_known_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');
	$from = strpos($source, 'function ws_holiday_feed_add(');
	$add = substr($source, (int) $from, (int) strpos($source, 'INSERT INTO ws_holiday_feeds', (int) $from) - (int) $from);

	pg_assert_contains('ws_holiday_feed_known($url, $department_id, ws_holiday_feeds())', $add, 'asked before the address is stored');

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.save.php');

	pg_assert_contains('ws_holiday_feed_known(', substr($save, 0, (int) strpos($save, '$liveform->check_form_errors()')), 'the dialog marks it before anything is written');
}

// A file read only in part, longer than the read keeps or cut off on its way,
// is not taken: the days after the cut would leave the working calendar.
function test_workspace_holiday_feed_cut_file_is_not_taken()
{
	$whole = ws_holiday_feed_test_sample();
	$cut = substr($whole, 0, (int) strpos($whole, 'UID:picnic@example.com'));

	pg_assert_true(ws_ical_is_whole($whole), 'a file read to its end');
	pg_assert_true(ws_ical_is_whole($whole . "\r\n\r\n"), 'blank lines after the end');
	pg_assert_true(ws_ical_is_whole(strtolower($whole)), 'names in small letters');
	pg_assert_false(ws_ical_is_whole($cut), 'a file cut in the middle, though it begins as a calendar');
	pg_assert_false(ws_ical_is_whole($whole . "\r\n" . $cut), 'a second calendar in the file cut off');
	pg_assert_false(ws_ical_is_whole(''), 'nothing');

	foreach (array('workdays.php', 'personal_ical.php') as $file) {
		pg_assert_contains('!ws_ical_is_whole($body)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file . ' asks before it writes the days read');
	}
}
