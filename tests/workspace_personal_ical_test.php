<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's own calendar address shown as a read-only layer on
 * their Work Calendar (includes/workspace/personal_ical.php): only the
 * owner's rows are read for a person while the site-wide public holiday rows
 * keep their own filter, the sealed address round trip, the address check
 * (https and webcal only, no host inside the server's network), and the
 * events of a sample calendar landing in the person's layer and nowhere else.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ical_zone.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_ical.php');

// A personal calendar as Google and Outlook send it: a one-off meeting in UTC,
// a weekly meeting in a named zone with one week left out and one moved, an
// all-day trip over three days, and a cancelled event.
function ws_personal_ical_test_sample()
{
	return implode("\r\n", array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'BEGIN:VEVENT',
		'UID:one@example.com',
		'DTSTART:20261103T090000Z',
		'DTEND:20261103T100000Z',
		'SUMMARY:Dentist',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:weekly@example.com',
		'DTSTART;TZID=Europe/Istanbul:20261102T140000',
		'DTEND;TZID=Europe/Istanbul:20261102T150000',
		'RRULE:FREQ=WEEKLY;BYDAY=MO;COUNT=4',
		'EXDATE;TZID=Europe/Istanbul:20261109T140000',
		'SUMMARY:Choir',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:weekly@example.com',
		'RECURRENCE-ID;TZID=Europe/Istanbul:20261116T140000',
		'DTSTART;TZID=Europe/Istanbul:20261117T160000',
		'DTEND;TZID=Europe/Istanbul:20261117T170000',
		'SUMMARY:Choir (moved)',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:trip@example.com',
		'DTSTART;VALUE=DATE:20261105',
		'DTEND;VALUE=DATE:20261108',
		'SUMMARY:Trip to',
		'  Izmir',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:gone@example.com',
		'DTSTART:20261104T090000Z',
		'DTEND:20261104T100000Z',
		'STATUS:CANCELLED',
		'SUMMARY:Cancelled',
		'END:VEVENT',
		'END:VCALENDAR',
	));
}

function ws_personal_ical_test_events()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	$events = ws_personal_ical_events(ws_personal_ical_test_sample(), strtotime('2026-10-01 00:00:00'), strtotime('2027-01-01 00:00:00'));

	date_default_timezone_set($previous);

	return $events;
}

// A person reads only their own rows; the site-wide screens and counts keep reading the rows of nobody.
function test_workspace_personal_ical_owner_rows_only()
{
	pg_assert_same("user_id = '7'", ws_holiday_feed_owner_where(7), 'a person reads their own rows');
	pg_assert_same("user_id = '0'", ws_holiday_feed_owner_where(0), 'the site-wide screen reads the rows of nobody');
	pg_assert_same("user_id = '0'", ws_holiday_feed_owner_where(-3), 'a negative id never widens the filter');
	pg_assert_same("user_id = '12'", ws_holiday_feed_owner_where('12 OR 1=1'), 'the id is a number, never SQL');
}

// The address and the layer's days go in sealed and come back whole; another key opens nothing.
function test_workspace_personal_ical_seal_round_trip()
{
	$payload = array('url' => 'https://calendar.google.com/calendar/ical/me%40gmail.com/private-abc123/basic.ics', 'on' => true, 'events' => array());
	$sealed = ws_personal_ical_seal_with($payload, 'site-key-one');

	pg_assert_true($sealed !== '', 'something is sealed');
	pg_assert_false(strpos($sealed, 'private-abc123') !== false, 'the secret part is not in the stored text');
	pg_assert_false(strpos($sealed, 'google') !== false, 'not even the host is in the stored text');
	pg_assert_same($payload, ws_personal_ical_unseal_with($sealed, 'site-key-one'), 'read back whole');
	pg_assert_same(array(), ws_personal_ical_unseal_with($sealed, 'site-key-two'), 'another key opens nothing');
	pg_assert_same(array(), ws_personal_ical_unseal_with('https://plain.example.com/a.ics', 'site-key-one'), 'a plain address is not a sealed one');
	pg_assert_same('', ws_personal_ical_seal_with($payload, ''), 'no key, nothing sealed');
}

// Only https and webcal addresses, never a host inside the server's own network.
function test_workspace_personal_ical_address_check()
{
	$ok = ws_personal_ical_address('webcal://p52-caldav.icloud.com/published/2/abc');
	pg_assert_true($ok['ok'], 'webcal is accepted');
	pg_assert_same('https://p52-caldav.icloud.com/published/2/abc', $ok['url'], 'webcal is called as https');

	pg_assert_true(ws_personal_ical_address(' https://outlook.office365.com/owa/calendar/x/reachcalendar.ics ')['ok'], 'https is accepted, trimmed');

	foreach (array(
		'http://calendar.example.com/a.ics'  => 'plain http',
		'ftp://calendar.example.com/a.ics'   => 'another scheme',
		'file:///etc/passwd'                 => 'a file',
		'javascript:alert(1)'                => 'script',
		'https://127.0.0.1/a.ics'            => 'loopback',
		'https://10.0.0.5/a.ics'             => 'private range',
		'https://192.168.1.10/a.ics'         => 'home network',
		'https://169.254.169.254/latest'     => 'cloud metadata',
		'https://[::1]/a.ics'                => 'IPv6 loopback',
		'https://localhost/a.ics'            => 'localhost',
		'https://intranet.local/a.ics'       => 'a .local name',
		'https://user:pass@example.com/a'    => 'credentials in the address',
		''                                   => 'empty',
		'https://' . str_repeat('a', 2100)   => 'too long',
	) as $url => $why) {
		pg_assert_false(ws_personal_ical_address($url)['ok'], $why . ' is refused');
	}
}

// Timed and all-day events, a weekly rule with a week left out and a week moved, a cancelled event dropped.
function test_workspace_personal_ical_sample_events()
{
	pg_assert_same(array(
		'2026-11-02 14:00 Choir',
		'2026-11-03 12:00 Dentist',
		'2026-11-05 00:00 Trip to Izmir (day)',
		'2026-11-17 16:00 Choir (moved)',
		'2026-11-23 14:00 Choir',
	), ws_personal_ical_test_lines(ws_personal_ical_test_events()), 'the layer of the sample');
}

// Lines read in Istanbul time, whatever zone the runner has.
function ws_personal_ical_test_lines($events)
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$lines = array();

	foreach ($events as $event) {
		$lines[] = date('Y-m-d H:i', $event['starts_at']) . ' ' . $event['title'] . ($event['all_day'] ? ' (day)' : '');
	}

	date_default_timezone_set($previous);

	return $lines;
}

// The sample lands in the person's layer, read-only, and never counts as a day off.
function test_workspace_personal_ical_lands_in_layer_only()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	$days = array();

	foreach (array('2026-11-05', '2026-11-06', '2026-11-07', '2026-11-08') as $date) {
		$days[$date] = array('date' => $date, 'events' => array());
	}

	$events = ws_personal_ical_events(ws_personal_ical_test_sample(), strtotime('2026-10-01 00:00:00'), strtotime('2027-01-01 00:00:00'));
	$days = ws_personal_ical_place($days, $events, 'My Google calendar');

	pg_assert_same(1, count($days['2026-11-05']['events']), 'the trip is on its first day');
	pg_assert_same(1, count($days['2026-11-07']['events']), 'and on its last');
	pg_assert_same(0, count($days['2026-11-08']['events']), 'not on the day after (DTEND is exclusive)');

	$item = $days['2026-11-05']['events'][0];
	pg_assert_same(0, $item['id'], 'no plan item behind it');
	pg_assert_same('My Google calendar', $item['layer'], 'it names its layer');
	pg_assert_true($item['readonly'], 'read-only');
	pg_assert_same('', $item['time'], 'all day');
	pg_assert_false($item['kind'] === 'holiday' || $item['kind'] === 'leave', 'never a day off');

	// The public holiday reader takes nothing from a personal calendar's timed events.
	pg_assert_same(array('trip@example.com'), array_column(ws_ical_events(ws_personal_ical_test_sample(), false), 'uid'), 'the holiday reader keeps all-day events only');

	date_default_timezone_set($previous);
}

// The stored layer stays within the column, keeping the nearest events first.
function test_workspace_personal_ical_payload_fits()
{
	$events = array();

	for ($i = 0; $i < 2000; $i++) {
		$events[] = array('title' => str_repeat('x', 120), 'starts_at' => 1790000000 + $i * 3600, 'ends_at' => 1790000000 + $i * 3600 + 1800, 'all_day' => false);
	}

	$kept = ws_personal_ical_trim($events);

	pg_assert_true(count($kept) < 2000, 'some are left out');
	pg_assert_true(strlen(json_encode($kept)) <= WS_PERSONAL_ICAL_PAYLOAD_MAX, 'what is kept fits');
	pg_assert_same(1790000000, ws_personal_ical_trim($events, 1790000000)[0]['starts_at'], 'the one at this moment is kept');
}

// Lines of a calendar of the given VEVENT lines, read in Istanbul time.
function ws_personal_ical_test_read($lines)
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$text = implode("\r\n", array_merge(array('BEGIN:VCALENDAR', 'VERSION:2.0'), $lines, array('END:VCALENDAR')));
	$events = ws_personal_ical_events($text, strtotime('2026-10-01 00:00:00'), strtotime('2027-01-01 00:00:00'));
	$out = array();

	foreach ($events as $event) {
		$out[] = date('Y-m-d H:i', $event['starts_at']) . ' -> ' . date('H:i', $event['ends_at']) . ' ' . $event['title'];
	}

	date_default_timezone_set($previous);

	return $out;
}

// An e-mail reminder's SUMMARY and DESCRIPTION never take the event's place (Google).
function test_workspace_personal_ical_alarm_keeps_event_name()
{
	pg_assert_same(array('2026-11-03 12:00 -> 13:00 Dentist'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT',
		'DTSTART:20261103T090000Z',
		'DTEND:20261103T100000Z',
		'UID:g1@google.com',
		'SUMMARY:Dentist',
		'BEGIN:VALARM',
		'ACTION:EMAIL',
		'DESCRIPTION:This is an event reminder',
		'SUMMARY:Alarm notification',
		'TRIGGER:-P0DT0H30M0S',
		'END:VALARM',
		'END:VEVENT',
	)), 'the event keeps its own name');

	$vevents = ws_ical_vevents("BEGIN:VEVENT\r\nUID:a\r\nBEGIN:VALARM\r\nUID:b\r\nBEGIN:X-NESTED\r\nUID:c\r\nEND:X-NESTED\r\nEND:VALARM\r\nBEGIN:X-OTHER\r\nSUMMARY:x\r\nEND:X-OTHER\r\nEND:VEVENT");
	pg_assert_same(1, count($vevents), 'one event');
	pg_assert_same('a', $vevents[0]['UID']['value'], 'nested blocks at any depth are skipped');
	pg_assert_false(isset($vevents[0]['SUMMARY']), 'an unknown block is skipped too');
}

// Reminders carrying their own UID (Apple) leave the moved week's match intact.
function test_workspace_personal_ical_alarm_uid_moved_week()
{
	pg_assert_same(array(
		'2026-11-02 10:00 -> 11:00 Standup',
		'2026-11-10 14:00 -> 15:00 Standup (moved)',
		'2026-11-16 10:00 -> 11:00 Standup',
		'2026-11-23 10:00 -> 11:00 Standup',
	), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT',
		'UID:A1',
		'DTSTART;TZID=Europe/Istanbul:20261102T100000',
		'DTEND;TZID=Europe/Istanbul:20261102T110000',
		'RRULE:FREQ=WEEKLY;COUNT=4',
		'SUMMARY:Standup',
		'BEGIN:VALARM',
		'UID:AL-1',
		'ACTION:DISPLAY',
		'DESCRIPTION:Reminder',
		'TRIGGER:-PT15M',
		'END:VALARM',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:A1',
		'RECURRENCE-ID;TZID=Europe/Istanbul:20261109T100000',
		'DTSTART;TZID=Europe/Istanbul:20261110T140000',
		'DTEND;TZID=Europe/Istanbul:20261110T150000',
		'SUMMARY:Standup (moved)',
		'BEGIN:VALARM',
		'UID:AL-2',
		'ACTION:DISPLAY',
		'DESCRIPTION:Reminder',
		'TRIGGER:-PT15M',
		'END:VALARM',
		'END:VEVENT',
	)), 'the moved week shows once, at its new time');
}

// A quoted parameter value may hold ':' and ';' (RFC 5545 3.2).
function test_workspace_personal_ical_quoted_param()
{
	pg_assert_same(array('2026-11-04 10:00 -> 11:00 Review'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT',
		'UID:q1',
		'DTSTART;TZID="(UTC+03:00) Istanbul":20261104T100000',
		'DTEND;TZID="(UTC+03:00) Istanbul":20261104T110000',
		'SUMMARY:Review',
		'END:VEVENT',
	)), 'a display label is read at its offset');

	$vevents = ws_ical_vevents("BEGIN:VEVENT\nATTENDEE;CN=\"Doe; John: CEO\";ROLE=CHAIR:mailto:j@example.com\nEND:VEVENT");
	pg_assert_same('mailto:j@example.com', $vevents[0]['ATTENDEE']['value'], 'the value starts after the first colon outside quotes');
	pg_assert_same('CN="Doe; John: CEO";ROLE=CHAIR', $vevents[0]['ATTENDEE']['params'], 'the parameters are kept whole');
}

// DURATION gives the end when there is no DTEND.
function test_workspace_personal_ical_duration()
{
	pg_assert_same(array(
		'2026-11-05 12:00 -> 14:00 Workshop',
		'2026-11-06 12:00 -> 13:30 Call',
		'2026-11-07 00:00 -> 23:59 Retreat',
	), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT',
		'UID:d1',
		'DTSTART:20261105T090000Z',
		'DURATION:PT2H',
		'SUMMARY:Workshop',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:d2',
		'DTSTART:20261106T090000Z',
		'DURATION:PT1H30M',
		'SUMMARY:Call',
		'END:VEVENT',
		'BEGIN:VEVENT',
		'UID:d3',
		'DTSTART;VALUE=DATE:20261107',
		'DURATION:P2D',
		'SUMMARY:Retreat',
		'END:VEVENT',
	)), 'the end follows the duration');

	pg_assert_same(7200, ws_ical_duration('PT2H'), 'hours');
	pg_assert_same(5400, ws_ical_duration('PT1H30M'), 'hours and minutes');
	pg_assert_same(1209600, ws_ical_duration('P2W'), 'weeks');
	pg_assert_same(90061, ws_ical_duration('+P1DT1H1M1S'), 'days and time');
	pg_assert_same(0, ws_ical_duration('-PT15M'), 'a negative duration gives nothing');
	pg_assert_same(0, ws_ical_duration('P'), 'an empty duration gives nothing');
	pg_assert_same(0, ws_ical_duration('soon'), 'not a duration');
}

function ws_personal_ical_test_grid($dates)
{
	$days = array();

	foreach ($dates as $date) {
		$days[$date] = array('date' => $date, 'events' => array());
	}

	return $days;
}

function ws_personal_ical_test_placed($days)
{
	$out = array();

	foreach ($days as $date => $day) {
		foreach ($day['events'] as $event) {
			$out[] = trim($date . ' ' . $event['time']);
		}
	}

	return $out;
}

// An event that ends at midnight stays on its own day: the end is the moment it stops.
function test_workspace_personal_ical_midnight_end()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$grid = ws_personal_ical_test_grid(array('2026-11-09', '2026-11-10'));
	$event = function ($starts, $ends) {
		return array('title' => 'Dinner', 'starts_at' => strtotime($starts), 'ends_at' => strtotime($ends), 'all_day' => false);
	};

	pg_assert_same(array('2026-11-09 22:00'), ws_personal_ical_test_placed(ws_personal_ical_place($grid, array($event('2026-11-09 22:00:00', '2026-11-10 00:00:00')))), 'no 00:00 line on the next day');
	pg_assert_same(array('2026-11-09 22:00', '2026-11-10 00:00'), ws_personal_ical_test_placed(ws_personal_ical_place($grid, array($event('2026-11-09 22:00:00', '2026-11-10 01:00:00')))), 'past midnight it is on both days');
	pg_assert_same(array('2026-11-10 00:00'), ws_personal_ical_test_placed(ws_personal_ical_place($grid, array($event('2026-11-10 00:00:00', '2026-11-10 00:00:00')))), 'a moment at midnight stays on its day');

	$night = ws_personal_ical_place($grid, array($event('2026-11-09 22:00:00', '2026-11-10 01:00:00')));
	pg_assert_same(array(false, true), array($night['2026-11-09']['events'][0]['continues'], $night['2026-11-10']['events'][0]['continues']), 'the later day says it began before');
	pg_assert_same(array('2026-11-09', '2026-11-10'), array($night['2026-11-10']['events'][0]['first'], $night['2026-11-10']['events'][0]['last']));

	$day_start = strtotime('2026-11-10 00:00:00');
	$day_end = strtotime('2026-11-11 00:00:00');
	pg_assert_false(ws_personal_ical_touches($event('2026-11-09 22:00:00', '2026-11-10 00:00:00'), $day_start, $day_end), 'the Today card leaves out yesterday\'s event ending at midnight');
	pg_assert_true(ws_personal_ical_touches($event('2026-11-10 23:00:00', '2026-11-11 01:00:00'), $day_start, $day_end), 'and keeps tonight\'s');

	date_default_timezone_set($previous);
}

// A repeating all-day event covers its calendar day also on the day the clock changes.
function test_workspace_personal_ical_all_day_clock_change()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	$text = implode("\r\n", array(
		'BEGIN:VCALENDAR', 'VERSION:2.0',
		'BEGIN:VEVENT', 'UID:walk', 'DTSTART;VALUE=DATE:20261018', 'DTEND;VALUE=DATE:20261019', 'RRULE:FREQ=WEEKLY;COUNT=2', 'SUMMARY:Walk', 'END:VEVENT',
		'BEGIN:VEVENT', 'UID:run', 'DTSTART;VALUE=DATE:20270321', 'DTEND;VALUE=DATE:20270322', 'RRULE:FREQ=WEEKLY;COUNT=2', 'SUMMARY:Run', 'END:VEVENT',
		'END:VCALENDAR',
	));
	$lines = array();

	foreach (ws_personal_ical_events($text, strtotime('2026-10-01 00:00:00'), strtotime('2027-04-30 00:00:00')) as $event) {
		$lines[] = date('Y-m-d H:i:s', $event['starts_at']) . ' -> ' . date('Y-m-d H:i:s', $event['ends_at']) . ' ' . $event['title'];
	}

	date_default_timezone_set($previous);

	pg_assert_same(array(
		'2026-10-18 00:00:00 -> 2026-10-18 23:59:59 Walk',
		'2026-10-25 00:00:00 -> 2026-10-25 23:59:59 Walk',
		'2027-03-21 00:00:00 -> 2027-03-21 23:59:59 Run',
		'2027-03-28 00:00:00 -> 2027-03-28 23:59:59 Run',
	), $lines, 'the 25-hour and 23-hour days end at their own midnight');
}

// A rule that began long before the window still gives every occurrence inside it.
function test_workspace_personal_ical_old_rule_in_window()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$from = strtotime('2026-11-15 -62 days');
	$to = strtotime('2026-11-15 +366 days');
	$read = function ($start, $rule) use ($from, $to) {
		$text = implode("\r\n", array(
			'BEGIN:VCALENDAR', 'VERSION:2.0',
			'BEGIN:VEVENT', 'UID:a', 'SUMMARY:Standup',
			'DTSTART;TZID=Europe/Istanbul:' . $start . 'T093000',
			'DTEND;TZID=Europe/Istanbul:' . $start . 'T094500',
			'RRULE:' . $rule,
			'END:VEVENT', 'END:VCALENDAR',
		));

		return ws_personal_ical_events($text, $from, $to);
	};

	$daily = $read('20250101', 'FREQ=DAILY');
	pg_assert_same(428, count($daily), 'one a day over the whole window');
	pg_assert_same('2026-09-14 09:30', date('Y-m-d H:i', $daily[0]['starts_at']), 'from the window\'s first day');
	pg_assert_same('2027-11-15 09:30', date('Y-m-d H:i', $daily[427]['starts_at']), 'to its last');

	$weekly = $read('20150105', 'FREQ=WEEKLY;BYDAY=MO,TH');
	pg_assert_same('2026-09-14 09:30', date('Y-m-d H:i', $weekly[0]['starts_at']), 'a ten-year-old weekly rule starts in the window');
	pg_assert_same(123, count($weekly), 'two a week over the whole window');

	$monthly = $read('19800115', 'FREQ=MONTHLY');
	pg_assert_same('2026-09-15 09:30', date('Y-m-d H:i', $monthly[0]['starts_at']), 'a 46-year-old monthly rule starts in the window');
	pg_assert_same(15, count($monthly), 'one a month over the whole window');

	$yearly = $read('19000920', 'FREQ=YEARLY');
	pg_assert_same(array('2026-09-20 09:30', '2027-09-20 09:30'), array_map(function ($event) {
		return date('Y-m-d H:i', $event['starts_at']);
	}, $yearly), 'a yearly rule of 1900 still gives this and next year');

	pg_assert_same(0, count($read('20250101', 'FREQ=DAILY;COUNT=100')), 'COUNT still counts from the first occurrence');
	pg_assert_same(3, count($read('20260912', 'FREQ=DAILY;COUNT=5')), 'and keeps those inside the window');

	date_default_timezone_set($previous);
}

// A daily rule on named weekdays, as the site's own event file writes a class
// on Mondays, Wednesdays and Fridays: every date, not only the first.
function test_workspace_personal_ical_daily_on_weekdays()
{
	$read = function ($rule, $more = array()) {
		return ws_personal_ical_test_read(array_merge(array(
			'BEGIN:VEVENT', 'UID:d', 'SUMMARY:Class',
			'DTSTART:20261113T100000',
			'DTEND:20261113T110000',
			'RRULE:' . $rule,
		), $more, array('END:VEVENT')));
	};
	$at = function ($days) {
		return array_map(function ($day) {
			return '2026-11-' . $day . ' 10:00 -> 11:00 Class';
		}, $days);
	};

	pg_assert_same($at(array('13', '16', '18', '20')), $read('FREQ=DAILY;BYDAY=MO,WE,FR;COUNT=4'), 'counted over the named days');
	pg_assert_same($at(array('13', '16', '18', '23')), $read('FREQ=DAILY;BYDAY=MO,WE,FR;COUNT=5', array('EXDATE:20261120T100000')), 'COUNT before EXDATE');
	pg_assert_same($at(array('13')), $read('FREQ=DAILY;INTERVAL=2;BYDAY=MO,WE,FR;COUNT=4'), 'every second day on named days is not followed');
}

// A rule that ends on a day (UNTIL=20261120) keeps the meeting of that day,
// and an UNTIL without a zone is in the zone of the event's start.
function test_workspace_personal_ical_until_a_day()
{
	$read = function ($start, $until) {
		return array_map(function ($row) {
			return substr($row, 0, 16);
		}, ws_personal_ical_test_read(array(
			'BEGIN:VEVENT', 'UID:u', 'SUMMARY:Standup',
			'DTSTART' . $start,
			'DURATION:PT30M',
			'RRULE:FREQ=DAILY;UNTIL=' . $until,
			'END:VEVENT',
		)));
	};

	pg_assert_same(array('2026-11-19 10:00', '2026-11-20 10:00'), $read(';TZID=Europe/Istanbul:20261119T100000', '20261120'), 'the last day itself');
	pg_assert_same(array('2026-11-19 10:00', '2026-11-20 10:00'), $read(':20261119T070000Z', '20261120'), 'a start in UTC');
	// 20:00 in New York is 04:00 of the next day in Istanbul.
	pg_assert_same(array('2026-11-20 04:00', '2026-11-21 04:00'), $read(';TZID=America/New_York:20261119T200000', '20261120'), 'the day in the start\'s zone');
	pg_assert_same(array('2026-11-20 04:00', '2026-11-21 04:00'), $read(';TZID=America/New_York:20261119T200000', '20261120T200000'), 'a time in the start\'s zone');
	pg_assert_same(array('2026-11-19 10:00'), $read(';TZID=Europe/Istanbul:20261119T100000', '20261120T065959Z'), 'a time in UTC');
	pg_assert_same(array('2026-11-19 00:00', '2026-11-20 00:00'), $read(';VALUE=DATE:20261119', '20261120'), 'an all-day event');
}

// Outlook's Windows zone names and display labels keep the sender's time.
function test_workspace_personal_ical_windows_zone()
{
	pg_assert_same(array('2026-12-01 13:00 -> 14:00 London'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT', 'UID:w1', 'SUMMARY:London',
		'DTSTART;TZID="GMT Standard Time":20261201T100000',
		'DTEND;TZID="GMT Standard Time":20261201T110000',
		'END:VEVENT',
	)), 'GMT Standard Time is London, read on an Istanbul site');
	pg_assert_same(array('2026-11-04 12:00 -> 13:00 Berlin'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT', 'UID:w2', 'SUMMARY:Berlin',
		'DTSTART;TZID=W. Europe Standard Time:20261104T100000',
		'DTEND;TZID=W. Europe Standard Time:20261104T110000',
		'END:VEVENT',
	)), 'an unquoted Windows name');
	pg_assert_same(array('2026-11-04 14:30 -> 15:30 Label'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT', 'UID:w3', 'SUMMARY:Label',
		'DTSTART;TZID="(UTC-05:00) Eastern Time (US & Canada)":20261104T063000',
		'DTEND;TZID="(UTC-05:00) Eastern Time (US & Canada)":20261104T073000',
		'END:VEVENT',
	)), 'a display label at its offset');
	pg_assert_same(array('2026-11-04 10:00 -> 11:00 Unknown'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT', 'UID:w4', 'SUMMARY:Unknown',
		'DTSTART;TZID=Custom Zone 1:20261104T100000',
		'DTEND;TZID=Custom Zone 1:20261104T110000',
		'END:VEVENT',
	)), 'a name that matches nothing stays in the site zone');

	pg_assert_same('Europe/Istanbul', ws_ical_zone('turkey standard time')->getName(), 'any case');
	pg_assert_same('UTC', ws_ical_zone('(UTC) Coordinated Universal Time')->getName(), 'a label without an offset is UTC');
	pg_assert_same('America/New_York', ws_ical_zone('America/New_York')->getName(), 'an IANA name as it is');
	pg_assert_same(null, ws_ical_zone(''), 'no name');
	pg_assert_same(null, ws_ical_zone('(UTC+99:00) Nowhere'), 'an offset beyond any real one gives no zone');
	pg_assert_same(null, ws_ical_zone('(UTC+03:99) Nowhere'), 'and so do minutes past 59');
	pg_assert_same(array('2026-11-04 10:00 -> 11:00 Far'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT', 'UID:w5', 'SUMMARY:Far',
		'DTSTART;TZID="(UTC+99:00) Nowhere":20261104T100000',
		'DTEND;TZID="(UTC+99:00) Nowhere":20261104T110000',
		'END:VEVENT',
	)), 'such an event is read in the site zone, not dropped');

	foreach (ws_ical_windows_zones() as $windows => $iana) {
		$zone = ws_ical_zone($windows);
		pg_assert_true($zone && in_array($zone->getName(), explode('|', $iana), true), $windows . ' maps to a zone PHP knows');
	}
}

// Office 365 calendars name their zone tzone://Microsoft/<Windows name>;
// Evolution and older Thunderbird put a path before the IANA name; Outlook
// 2003-2007 wrote "(GMT+01.00) City" labels. Each is read as its zone, not
// in the site's.
function test_workspace_personal_ical_zone_prefixed_names()
{
	pg_assert_same('UTC', ws_ical_zone('tzone://Microsoft/Utc')->getName(), 'Office 365 UTC');
	pg_assert_same('Europe/Istanbul', ws_ical_zone('tzone://Microsoft/Turkey Standard Time')->getName(), 'Office 365 with a Windows name');
	pg_assert_same(null, ws_ical_zone('tzone://Microsoft/Custom'), 'a custom Office 365 zone stays unknown');
	pg_assert_same('Europe/London', ws_ical_zone('/freeassociation.sourceforge.net/Tzfile/Europe/London')->getName(), 'Evolution, Tzfile path');
	pg_assert_same('Europe/Berlin', ws_ical_zone('/freeassociation.sourceforge.net/Europe/Berlin')->getName(), 'Evolution, short path');
	pg_assert_same('Europe/Berlin', ws_ical_zone('/mozilla.org/20050126_1/Europe/Berlin')->getName(), 'older Thunderbird');
	pg_assert_same('America/Argentina/Buenos_Aires', ws_ical_zone('/citadel.org/20190914_1/America/Argentina/Buenos_Aires')->getName(), 'a three-part name after a path');
	pg_assert_same(null, ws_ical_zone('/example.org/Nowhere/Land'), 'a path ending in no zone stays unknown');
	pg_assert_same('Europe/London', ws_ical_zone('/Europe/London')->getName(), 'a bare path is its IANA name');
	pg_assert_same('+01:00', ws_ical_zone('(GMT+01.00) Amsterdam / Berlin / Bern / Rome / Stockholm / Vienna')->getName(), 'an older Outlook label with a dot');
	pg_assert_same('-05:00', ws_ical_zone('(GMT-05:00) Eastern Time (US & Canada)')->getName(), 'an older Outlook label with a colon');
	pg_assert_same('UTC', ws_ical_zone('(GMT) Greenwich Mean Time : Dublin, Edinburgh, Lisbon, London')->getName(), 'an older Outlook label without an offset');
	pg_assert_same(array('2026-11-04 13:00 -> 14:00 O365'), ws_personal_ical_test_read(array(
		'BEGIN:VEVENT', 'UID:p1', 'SUMMARY:O365',
		'DTSTART;TZID="tzone://Microsoft/Utc":20261104T100000',
		'DTEND;TZID="tzone://Microsoft/Utc":20261104T110000',
		'END:VEVENT',
	)), 'an Office 365 event in UTC is shown at the site time');
}

// A calendar too large for the column keeps the events nearest to now, not
// the oldest of the 62 past days: today's and the coming days' stay.
function test_workspace_personal_ical_trim_keeps_nearest()
{
	$now = 1796000000;
	$events = array();

	// Ten events a day from 62 days back to 366 ahead.
	for ($i = -62 * 10; $i < 366 * 10; $i++) {
		$at = $now + $i * 8640;
		$events[] = array('title' => 'Meeting ' . $i, 'starts_at' => $at, 'ends_at' => $at + 1800, 'all_day' => false);
	}

	$kept = ws_personal_ical_trim($events, $now);
	$starts = array_column($kept, 'starts_at');

	pg_assert_true(strlen(json_encode($kept)) <= WS_PERSONAL_ICAL_PAYLOAD_MAX, 'what is kept fits');
	pg_assert_true(in_array($now, $starts, true), 'the event at this moment is kept');
	pg_assert_true(in_array($now + 86400 * 7, $starts, true), 'and the next week\'s');
	pg_assert_true(!in_array($now - 86400 * 62, $starts, true), 'the oldest past day goes first');
	$sorted = $starts;
	sort($sorted);
	pg_assert_same($sorted, $starts, 'what is kept stays sorted by start');
}

// Outlook writes a monthly or yearly rule with the start's own day and month
// (BYMONTHDAY, BYMONTH), and Google and Outlook a monthly meeting on the nth
// weekday as BYDAY=2TU or BYDAY=TU;BYSETPOS=2: each occurrence is read, not
// only the first.
function test_workspace_personal_ical_outlook_monthly_rules()
{
	$read = function ($start, $rule) {
		return ws_personal_ical_test_read(array(
			'BEGIN:VEVENT', 'UID:m', 'SUMMARY:Review',
			'DTSTART;TZID=Europe/Istanbul:' . $start . 'T100000',
			'DTEND;TZID=Europe/Istanbul:' . $start . 'T110000',
			'RRULE:' . $rule,
			'END:VEVENT',
		));
	};

	pg_assert_same(array('2026-10-15 10:00 -> 11:00 Review', '2026-11-15 10:00 -> 11:00 Review', '2026-12-15 10:00 -> 11:00 Review'),
		$read('20260115', 'FREQ=MONTHLY;INTERVAL=1;BYMONTHDAY=15;WKST=SU'), 'BYMONTHDAY on the start\'s day');
	pg_assert_same(array('2026-11-20 10:00 -> 11:00 Review'),
		$read('20201120', 'FREQ=YEARLY;INTERVAL=1;BYMONTHDAY=20;BYMONTH=11'), 'BYMONTH and BYMONTHDAY on the start\'s date');
	pg_assert_same(array('2026-10-13 10:00 -> 11:00 Review', '2026-11-10 10:00 -> 11:00 Review', '2026-12-08 10:00 -> 11:00 Review'),
		$read('20260113', 'FREQ=MONTHLY;BYDAY=2TU'), 'the second Tuesday');
	pg_assert_same(array('2026-10-13 10:00 -> 11:00 Review', '2026-11-10 10:00 -> 11:00 Review', '2026-12-08 10:00 -> 11:00 Review'),
		$read('20260113', 'FREQ=MONTHLY;BYDAY=TU;BYSETPOS=2'), 'the second Tuesday as BYSETPOS');
	pg_assert_same(array('2026-10-30 10:00 -> 11:00 Review', '2026-11-27 10:00 -> 11:00 Review', '2026-12-25 10:00 -> 11:00 Review'),
		$read('20260130', 'FREQ=MONTHLY;BYDAY=-1FR'), 'the last Friday');
	pg_assert_same(array('2026-10-29 10:00 -> 11:00 Review', '2026-12-31 10:00 -> 11:00 Review'),
		$read('20260129', 'FREQ=MONTHLY;BYDAY=5TH'), 'a month without a fifth Thursday has none');
	pg_assert_same(array('2026-10-13 10:00 -> 11:00 Review', '2026-12-08 10:00 -> 11:00 Review'),
		$read('20260210', 'FREQ=MONTHLY;INTERVAL=2;BYDAY=2TU;COUNT=6'), 'every second month, counted from the first');
	pg_assert_same(array('2026-10-15 10:00 -> 11:00 Review'),
		$read('20261015', 'FREQ=MONTHLY;BYMONTHDAY=1,15'), 'a rule on other days than the start\'s still gives the first only');
}

// The month's last day (BYMONTHDAY=-1), and the 29th to 31st kept in a shorter
// month (BYMONTHDAY=31,-1;BYSETPOS=1), as Pinegrap's own calendars and others
// write them: each occurrence is read.
function test_workspace_personal_ical_month_end_rules()
{
	$read = function ($start, $rule) {
		$previous = date_default_timezone_get();
		date_default_timezone_set('Europe/Istanbul');
		$text = implode("\r\n", array(
			'BEGIN:VCALENDAR', 'VERSION:2.0', 'BEGIN:VEVENT', 'UID:e', 'SUMMARY:Rent',
			'DTSTART;TZID=Europe/Istanbul:' . $start . 'T100000',
			'DTEND;TZID=Europe/Istanbul:' . $start . 'T110000',
			'RRULE:' . $rule, 'END:VEVENT', 'END:VCALENDAR',
		));
		$starts = array();

		foreach (ws_personal_ical_events($text, strtotime('2027-01-01 00:00:00'), strtotime('2027-06-01 00:00:00')) as $event) {
			$starts[] = date('Y-m-d H:i', $event['starts_at']);
		}

		date_default_timezone_set($previous);

		return $starts;
	};

	$ends = array('2027-01-31 10:00', '2027-02-28 10:00', '2027-03-31 10:00', '2027-04-30 10:00', '2027-05-31 10:00');

	pg_assert_same($ends, $read('20260131', 'FREQ=MONTHLY;BYMONTHDAY=-1'), 'the last day of the month');
	pg_assert_same($ends, $read('20260131', 'FREQ=MONTHLY;BYMONTHDAY=31,-1;BYSETPOS=1'), 'the 31st or the last day');
	pg_assert_same($ends, $read('20260131', 'FREQ=MONTHLY;BYMONTHDAY=28,29,30,31;BYSETPOS=-1'), 'the last of the days the month has');
	pg_assert_same(array('2027-01-30 10:00', '2027-02-28 10:00', '2027-03-30 10:00', '2027-04-30 10:00', '2027-05-30 10:00'),
		$read('20260130', 'FREQ=MONTHLY;BYMONTHDAY=30,-1;BYSETPOS=1'), 'the 30th or the last day');
	pg_assert_same(array('2027-01-31 10:00', '2027-02-28 10:00'),
		$read('20261031', 'FREQ=MONTHLY;BYMONTHDAY=31,-1;BYSETPOS=1;COUNT=5'), 'COUNT counts the short months too');
	pg_assert_same(array('2027-02-28 10:00', '2027-04-30 10:00'),
		$read('20261231', 'FREQ=MONTHLY;INTERVAL=2;BYMONTHDAY=-1'), 'every second month');
	pg_assert_same(array('2027-02-28 10:00'), $read('20240229', 'FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=-1'), 'the last day of February');
	pg_assert_same(array('2027-02-28 10:00'), $read('20240229', 'FREQ=YEARLY;BYMONTH=2;BYMONTHDAY=29,-1;BYSETPOS=1'), '29 February or the last day');
	pg_assert_same(array('2027-01-31 10:00', '2027-03-31 10:00', '2027-05-31 10:00'),
		$read('20260131', 'FREQ=MONTHLY;BYMONTHDAY=31'), 'the 31st alone skips the shorter months');
	pg_assert_same(array('2027-01-31 10:00'), $read('20270131', 'FREQ=MONTHLY;BYMONTHDAY=15,-1'), 'two days a month still give the first only');
}

// A rule with a long COUNT that began more than 500 periods ago still gives
// its occurrences inside the window.
function test_workspace_personal_ical_long_count_rule()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$text = implode("\r\n", array(
		'BEGIN:VCALENDAR', 'VERSION:2.0',
		'BEGIN:VEVENT', 'UID:c', 'SUMMARY:Pill',
		'DTSTART;TZID=Europe/Istanbul:20250101T080000',
		'DTEND;TZID=Europe/Istanbul:20250101T081000',
		'RRULE:FREQ=DAILY;COUNT=1000',
		'END:VEVENT', 'END:VCALENDAR',
	));
	$events = ws_personal_ical_events($text, strtotime('2026-09-14 00:00:00'), strtotime('2027-11-15 00:00:00'));

	pg_assert_same('2026-09-14 08:00', isset($events[0]) ? date('Y-m-d H:i', $events[0]['starts_at']) : '', 'the window\'s first day');
	pg_assert_same('2027-09-27 08:00', $events ? date('Y-m-d H:i', end($events)['starts_at']) : '', 'the thousandth occurrence is the last');
	pg_assert_same(379, count($events), 'every occurrence in the window');

	date_default_timezone_set($previous);
}

// A rule every other week on Sunday and Monday with WKST=SU, as Google and
// Outlook write it for a week that starts on Sunday: a Sunday and the Monday
// after it are one week, so both come in the same fortnight.
function test_workspace_personal_ical_week_start()
{
	$previous = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$read = function ($rule) {
		$text = implode("\r\n", array(
			'BEGIN:VCALENDAR', 'VERSION:2.0',
			'BEGIN:VEVENT', 'UID:w', 'SUMMARY:Rota',
			'DTSTART;TZID=Europe/Istanbul:20260104T100000',
			'DTEND;TZID=Europe/Istanbul:20260104T110000',
			'RRULE:' . $rule,
			'END:VEVENT', 'END:VCALENDAR',
		));

		return array_map(function ($event) {
			return date('Y-m-d', $event['starts_at']);
		}, ws_personal_ical_events($text, strtotime('2026-01-01 00:00:00'), strtotime('2026-01-31 00:00:00')));
	};

	pg_assert_same(array('2026-01-04', '2026-01-05', '2026-01-18', '2026-01-19'),
		$read('FREQ=WEEKLY;WKST=SU;INTERVAL=2;BYDAY=SU,MO'), 'the Monday after each Sunday, in the same fortnight');
	pg_assert_same(array('2026-01-04', '2026-01-12', '2026-01-18', '2026-01-26'),
		$read('FREQ=WEEKLY;INTERVAL=2;BYDAY=SU,MO'), 'without WKST the week starts on Monday');
	pg_assert_same(array('2026-01-04', '2026-01-05'),
		$read('FREQ=WEEKLY;WKST=SU;INTERVAL=2;BYDAY=SU,MO;COUNT=2'), 'COUNT counts in the week\'s order');

	date_default_timezone_set($previous);
}

// Reading an address takes as long as its server does: a calendar hidden or
// removed meanwhile stays so, since the read writes only over the sealed part
// it began with.
function test_workspace_personal_ical_read_does_not_undo_a_hide()
{
	pg_assert_same("id = '7' AND user_id > 0", ws_personal_ical_store_where(7), 'a switch writes whatever stands there');
	pg_assert_same("id = '7' AND user_id > 0 AND url = 'sealed-1'", ws_personal_ical_store_where(7, 'sealed-1'), 'a read writes only over what it began with');
	pg_assert_contains("sync_error = ''\", (string) \$row['url']);", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/personal_ical.php'), 'the read names it');
}
