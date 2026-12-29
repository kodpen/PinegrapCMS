<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Close this day" of the Calendars screen
 * (includes/fn/calendar_day_close.php and its parts): which date of an event
 * begins on a day, one message for several events, the order people are told
 * in, what is written down before it is done, and who sees the menu. No
 * database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close_html.php');

function calendar_day_close_test_row($overrides = array())
{
	return $overrides + array(
		'start_time' => '2030-03-04 10:00:00', 'end_time' => '2030-03-04 10:30:00', 'recurrence' => '1', 'recurrence_number' => '5', 'recurrence_type' => 'week', 'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => '0', 'recurrence_day_mon' => '0', 'recurrence_day_tue' => '0', 'recurrence_day_wed' => '0', 'recurrence_day_thu' => '0', 'recurrence_day_fri' => '0', 'recurrence_day_sat' => '0',
	);
}

// What one event's removed date is to the people who hold it.
function calendar_day_close_test_part($name, $clock, $place = '', $overrides = array())
{
	$window = array(strtotime('2030-03-04 ' . $clock), strtotime('2030-03-04 ' . $clock) + 1800);
	$side = $overrides + array('name' => $name, 'place' => $place, 'all_day' => false, 'show_start' => true, 'show_end' => true, 'shared' => false, 'windows' => array(0 => $window));

	return array('changes' => array(0 => array('kind' => 'gone', 'was' => array($window), 'now' => array(), 'whole' => true)), 'before' => $side, 'after' => array('windows' => array()) + $side);
}

function test_calendar_day_close_reads_a_day_and_the_ticked_dates()
{
	pg_assert_same('2028-02-29', pg_calendar_day_close_day('2028-02-29'));

	foreach (array('2027-02-29', '2027-2-9', "2027-02-09' OR 1", '', null, array('2027-02-09')) as $wrong) {
		pg_assert_same('', pg_calendar_day_close_day($wrong));
	}

	pg_assert_same(array('5:0', '7:12'), pg_calendar_day_close_keys(array('5:0', '7:12', '5:0', '0:1', '5', '5:x', '5:-1', array('5:0'), 5)));
	pg_assert_same(array(), pg_calendar_day_close_keys('5:0'));
	pg_assert_true(pg_config_text_name_valid(pg_calendar_day_close_name('2030-03-04')));
}

function test_calendar_day_close_date_belongs_to_the_day_it_begins_on()
{
	pg_assert_same(2, pg_calendar_day_close_date_of(calendar_day_close_test_row(), '2030-03-18')['number']);
	pg_assert_same(null, pg_calendar_day_close_date_of(calendar_day_close_test_row(), '2030-03-19'));
	pg_assert_same(null, pg_calendar_day_close_date_of(calendar_day_close_test_row(), '2030-02-25'), 'before the first date');
	pg_assert_same(null, pg_calendar_day_close_date_of(calendar_day_close_test_row(), '2030-04-15'), 'after the last');

	$night = calendar_day_close_test_row(array('start_time' => '2030-03-04 22:00:00', 'end_time' => '2030-03-05 02:00:00'));
	pg_assert_same('2030-03-12 02:00', date('Y-m-d H:i', pg_calendar_day_close_date_of($night, '2030-03-11')['window'][1]), 'over midnight: the day it begins on');
	pg_assert_same(null, pg_calendar_day_close_date_of($night, '2030-03-12'), 'and not the day after');

	$once = pg_calendar_day_close_date_of(calendar_day_close_test_row(array('recurrence' => '0', 'recurrence_number' => '0', 'recurrence_type' => '')), '2030-03-04');
	pg_assert_same(array(0, false), array($once['number'], $once['repeats']), 'an event with one date has none to remove');
}

function test_calendar_day_close_finds_what_began_earlier_and_still_runs()
{
	$once = array('recurrence' => '0', 'recurrence_number' => '0', 'recurrence_type' => '', 'all_day' => '0');
	$course = calendar_day_close_test_row($once + array('start_time' => '2030-03-04 09:00:00', 'end_time' => '2030-03-07 16:00:00'));

	pg_assert_same(array(), pg_calendar_day_close_running_of($course, '2030-03-04'), 'the day it begins on');
	pg_assert_same('2030-03-04 09:00', date('Y-m-d H:i', pg_calendar_day_close_running_of($course, '2030-03-05')[0]['window'][0]));
	pg_assert_same(1, count(pg_calendar_day_close_running_of($course, '2030-03-07')), 'its last day');
	pg_assert_same(array(), pg_calendar_day_close_running_of($course, '2030-03-08'));

	$whole = calendar_day_close_test_row(array('all_day' => '1', 'start_time' => '2030-03-04 00:00:00', 'end_time' => '2030-03-06 00:00:00') + $once);
	pg_assert_same(1, count(pg_calendar_day_close_running_of($whole, '2030-03-06')), 'the last whole day');
	pg_assert_same(array(), pg_calendar_day_close_running_of(array('all_day' => '0') + $whole, '2030-03-06'), 'over at midnight');

	$weekly = calendar_day_close_test_row(array('all_day' => '0', 'end_time' => '2030-03-06 10:30:00'));
	pg_assert_same(array(2), array_column(pg_calendar_day_close_running_of($weekly, '2030-03-19'), 'number'), 'the date of the series that runs then');
	pg_assert_same(array(), pg_calendar_day_close_running_of(calendar_day_close_test_row(array('all_day' => '0')), '2030-03-05'), 'an event of one day');

	$source = pg_test_function_source('pg_calendar_day_close_pick_html');
	pg_assert_same(3, substr_count($source, '$running'), 'named with dates to close and without any');
	pg_assert_same('', pg_calendar_day_close_running_html(array()));
}

function test_calendar_day_close_one_message_for_several_events()
{
	$holder = function ($order, $event, $number, $email) {
		return array('order_id' => $order, 'event_id' => $event, 'recurrence_number' => $number, 'email' => $email, 'language' => '');
	};
	$found = pg_calendar_event_notice_people(array(
		$holder(1, 5, 3, 'a@example.com'), $holder(1, 6, 3, 'a@example.com'), $holder(2, 7, 0, 'A@example.com'), $holder(3, 5, 3, 'b@example.com'), $holder(4, 8, 3, 'c@example.com'),
	), function ($key) {
		return ($key === '8:3') ? null : array('kind' => 'gone');
	}, true);

	pg_assert_same(array('a@example.com', 'b@example.com'), array_column($found['people'], 'email'));
	pg_assert_same(array('5:3', '6:3', '7:0'), array_keys($found['people'][0]['changes']), 'the same number of two events is two dates');
	pg_assert_same(array(1, 2), $found['people'][0]['orders']);
}

function test_calendar_day_close_mail_names_each_event()
{
	$parts = array(calendar_day_close_test_part("Tour <b>\nA", '10:00', 'Hall & 1'), calendar_day_close_test_part('Tour B', '14:00', '', array('show_start' => false, 'show_end' => false)));
	$mail = pg_calendar_event_notice_mail_day($parts, array('https://example.com/t?o=1&t=x'), 'https://example.com/', 'j/n/Y', 'H:i');

	pg_assert_contains('4/3/2030', $mail['subject']);
	pg_assert_contains('<strong>Tour &lt;b&gt; A</strong>', $mail['body']);
	pg_assert_contains('10:00', $mail['body']);
	pg_assert_contains('Hall &amp; 1', $mail['body']);
	pg_assert_contains('Tour B', $mail['body']);
	pg_assert_false(strpos($mail['body'], '14:00'), 'an hour the event hides stays hidden');
	pg_assert_contains('t?o=1&amp;t=x', $mail['body']);
	pg_assert_false(stripos($mail['body'], 'refund'), 'no refund is promised');
}

function test_calendar_day_close_text_says_the_day_first()
{
	$parts = array();

	for ($i = 0; $i < 40; $i++) {
		$parts[] = calendar_day_close_test_part('A tour with quite a long name ' . $i, '10:00');
	}

	$text = pg_calendar_event_text_day('My Shop', $parts, 'j/n/Y', 'H:i');

	pg_assert_true(mb_strlen($text, 'UTF-8') <= pg_sms_message_max_length());
	pg_assert_true(strpos($text, '4/3/2030') < strpos($text, 'A tour'), 'the day stands before the list that may be cut');
	pg_assert_same('…', mb_substr($text, -1, 1, 'UTF-8'));
}

// The order must stay the same between two requests, whatever becomes of a
// person's orders meanwhile, or somebody is written to twice.
function test_calendar_day_close_people_keep_their_order()
{
	$people = array();

	foreach (array('a', 'b', 'c', 'd', 'e', 'f') as $i => $name) {
		$people[] = array('email' => $name . '@example.com', 'number' => '', 'orders' => array($i));
	}

	$all = pg_calendar_day_close_waiting($people, 's1', '');
	$third = array_keys($all)[2];
	$changed = array_reverse($people);
	$changed[0]['orders'] = array(99);
	$changed[0]['email'] = strtoupper($changed[0]['email']);

	pg_assert_same(6, count($all));
	pg_assert_same(array_slice(array_keys($all), 3), array_keys(pg_calendar_day_close_waiting($changed, 's1', $third)));
	pg_assert_true(array_keys($all) !== array_keys(pg_calendar_day_close_waiting($people, 's2', '')), 'each closing has its own');
	pg_assert_false(strpos(implode('', array_keys($all)), '@'), 'no address is kept');
}

function test_calendar_day_close_state_and_progress()
{
	$state = pg_calendar_day_close_new(array('5:3', '6:3'), 7);
	pg_assert_same(array('5:3', '6:3'), $state['plan']);
	pg_assert_same($state, pg_calendar_day_close_parse((string) json_encode($state)));
	pg_assert_same(null, pg_calendar_day_close_parse(''));
	pg_assert_same(null, pg_calendar_day_close_parse('{"plan":[]}'));

	pg_assert_same(0, pg_calendar_day_close_progress($state)['percent']);
	pg_assert_same(25, pg_calendar_day_close_progress(array('plan' => array('6:3'), 'off' => array('5:3')) + $state)['percent']);
	pg_assert_same(75, pg_calendar_day_close_progress(array('plan' => array(), 'told' => 4, 'failed' => 1) + $state, 5)['percent']);
}

// Written down first, done after: a request cut off in between never makes
// the next one remove a date or write to a person again.
function test_calendar_day_close_writes_down_before_it_acts()
{
	$dates = pg_test_function_source('pg_calendar_day_close_step_dates');
	pg_assert_true(strpos($dates, 'pg_calendar_day_close_save(') < strpos($dates, 'pg_calendar_event_date_remove('));

	$people = pg_test_function_source('pg_calendar_day_close_step_people');
	$sending = strpos($people, "\$state['sending'] = \$key;");
	$save = strpos($people, 'pg_calendar_day_close_save(', (int) $sending);
	pg_assert_true(($sending !== false) && ($sending < $save) && ($save < strpos($people, 'pg_calendar_event_notice_deliver_parts(')));

	pg_assert_contains('throw new', pg_test_function_source('pg_calendar_day_close_save'), 'what cannot be written down is not done');
	pg_assert_contains('pg_error_throws(true)', pg_test_function_source('pg_calendar_day_close_alone'), 'a failed read ends no closing');

	foreach (array('start', 'step', 'finish') as $action) {
		pg_assert_contains('pg_calendar_day_close_alone(', pg_test_function_source('pg_calendar_day_close_' . $action), $action . ' runs alone');
		pg_assert_contains('pg_calendar_day_close_mine(', pg_test_function_source('pg_calendar_day_close_' . $action), $action . ' asks for the right to every event');
	}
}

// Read through pg_tr_data_text(), each untranslated name loaded a language's
// whole wording: 182 MB for one slice in four languages, 93 without.
function test_calendar_day_close_a_name_loads_no_whole_language()
{
	$read = pg_test_function_source('pg_calendar_event_notice_text');

	pg_assert_same(0, substr_count($read, 'pg_tr_data_text('));
	pg_assert_contains('pg_tr_lookup(', $read);
	pg_assert_same('Tea & cake', pg_calendar_event_notice_text(' <b>Tea</b> &amp; cake '));
	// The mail about a moved event named "Wreath <3 & tea" as "Wreath".
	pg_assert_same('Wreath <3 & tea', pg_calendar_event_notice_text('Wreath <3 & <b>tea</b>'), 'a "<" that opens no tag stays');
}

function test_calendar_day_close_endpoint_refuses_in_json()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/close_calendar_day.php');
	$work = strpos($source, 'pg_error_json_action(');

	foreach (array('USER_LOGGED_IN', 'validate_calendars_access($user, true)', 'hash_equals(') as $gate) {
		$at = strpos($source, $gate);
		pg_assert_true(($at !== false) && ($at < $work), $gate);
	}
}

function test_calendar_day_close_menu_is_offered()
{
	$row = function ($overrides = array()) {
		return $overrides + array('event_start_date_and_time' => '2030-03-04 22:00:00', 'recurring_event' => 5, 'hidden_exception' => '0', 'published' => '1');
	};
	$staff = array('role' => 1);
	$no = function () {
		return false;
	};
	$offered = function ($rows, $date = '2030-03-04', $user = null, $today = '2030-03-01', $over = null) use ($staff, $no) {
		return pg_calendar_day_close_offered($rows, $date, $user ? $user : $staff, $today, $over ? $over : $no);
	};

	pg_assert_true($offered(array($row())));
	pg_assert_false($offered(array($row()), '2030-03-05'), 'a date that began the day before');
	pg_assert_false($offered(array($row()), '2030-03-04', null, '2030-03-05'), 'a day already past');
	pg_assert_false($offered(array($row(array('recurring_event' => 0)))), 'an event with one date');
	pg_assert_false($offered(array($row(array('hidden_exception' => '1')))), 'a removed date');
	pg_assert_false($offered(array()), 'an empty day');
	pg_assert_false($offered(array($row()), '2030-03-04', array('role' => 3, 'publish_calendar_events' => false)), 'published, without the right to publish');
	pg_assert_true($offered(array($row(array('published' => '0'))), '2030-03-04', array('role' => 3, 'publish_calendar_events' => false)));
	pg_assert_false($offered(array($row()), '2030-03-04', null, '2030-03-04', function () {
		return true;
	}), 'today, all of it over');
}

function test_calendar_day_close_preview_and_order_right()
{
	$html = pg_calendar_day_close_samples_html(array('en' => array('mail' => array('subject' => 'A <b>', 'body' => '<p><a href="https://example.com/">x</a></p>'), 'text' => null)));
	pg_assert_contains('A &lt;b&gt;', $html);
	pg_assert_false(strpos($html, '<a '), 'a link of the preview leads nowhere');

	$source = pg_test_function_source('pg_calendar_day_close_result_html');
	pg_assert_true(strpos($source, 'if (!$sees) {') < strpos($source, 'view_order.php'), 'who may not open orders reads the count');
	pg_assert_contains('&& $sees) ? pg_calendar_event_text_left_html(', $source, 'and nobody\'s number');
}
