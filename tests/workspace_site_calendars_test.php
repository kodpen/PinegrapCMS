<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's calendars as a read-only layer on the Work Calendar
 * and My calendar (includes/workspace/site_calendars.php): who may see which
 * calendar, the days an event stands on (repeats, removed dates, several
 * days, whole days), its clock times whatever the zone, and what the two
 * screens' scripts do with it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_calendars.php');

function workspace_site_calendars_test_viewer($role, $calendars, $member = true)
{
	return array('id' => 7, 'role' => $role, 'member' => $member, 'calendars' => $calendars);
}

function workspace_site_calendars_test_event($values = array())
{
	return $values + array(
		'id' => '12', 'name' => 'Open day', 'published' => '1', 'all_day' => '0',
		'start_time' => '2026-11-10 09:30:00', 'end_time' => '2026-11-10 11:00:00',
		'recurrence_number' => '0', 'recurrence_type' => '', 'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => '0', 'recurrence_day_mon' => '0', 'recurrence_day_tue' => '0', 'recurrence_day_wed' => '0',
		'recurrence_day_thu' => '0', 'recurrence_day_fri' => '0', 'recurrence_day_sat' => '0',
		'calendars' => array('Workshops'), 'removed' => array(), 'opens' => true,
	);
}

// The days from one to another, laid with the event: "date time-until".
function workspace_site_calendars_test_laid($event, $from = '2026-11-09', $to = '2026-11-22')
{
	$days = array();

	for ($date = $from; $date <= $to; $date = date('Y-m-d', strtotime($date . ' 12:00:00 +1 day'))) {
		$days[$date] = array('date' => $date, 'events' => array());
	}

	$out = array();

	foreach (ws_site_calendar_place($days, array(workspace_site_calendars_test_event($event)), '/pg/') as $date => $day) {
		foreach ($day['events'] as $item) {
			$out[] = $date . ' ' . (($item['time'] === '') ? 'all day' : $item['time'] . '-' . $item['until']);
		}
	}

	return $out;
}

function test_workspace_site_calendars_who_may_see_them()
{
	foreach (array(0, 1, 2) as $role) {
		pg_assert_same('all', ws_site_calendars_reach(workspace_site_calendars_test_viewer($role, true), true), 'role ' . $role . ' sees every calendar');
	}

	pg_assert_same('own', ws_site_calendars_reach(workspace_site_calendars_test_viewer(3, true), true), 'a user with Calendars sees their own');
	pg_assert_same('', ws_site_calendars_reach(workspace_site_calendars_test_viewer(3, false), true), 'a user without Calendars sees none');
	pg_assert_same('', ws_site_calendars_reach(workspace_site_calendars_test_viewer(3, true, false), true), 'a guest sees none');
	pg_assert_same('', ws_site_calendars_reach(workspace_site_calendars_test_viewer(0, true, false), true), 'nor an account outside the team');
	pg_assert_same('', ws_site_calendars_reach(workspace_site_calendars_test_viewer(0, true), false), 'Calendars switched off: nobody');
	pg_assert_same('', ws_site_calendars_reach(array(), true), 'no viewer, no calendar');
}

function test_workspace_site_calendars_own_calendars_are_read_by_the_xref()
{
	$own = ws_site_calendars_sql('own', 7);

	pg_assert_contains('users_calendars_xref', $own);
	pg_assert_contains("user_id = '7'", $own);
	pg_assert_false(strpos(ws_site_calendars_sql('all', 7), 'users_calendars_xref') !== false, 'every calendar for roles 0 to 2');
}

function test_workspace_site_calendars_single_event()
{
	pg_assert_same(array('2026-11-10 09:30-11:00'), workspace_site_calendars_test_laid(array()));
	pg_assert_same(array(), workspace_site_calendars_test_laid(array('start_time' => '2026-12-10 09:30:00', 'end_time' => '2026-12-10 11:00:00')), 'outside the days');
	pg_assert_same(array(), workspace_site_calendars_test_laid(array('start_time' => '0000-00-00 00:00:00', 'end_time' => '0000-00-00 00:00:00')), 'an event without a date');
	pg_assert_same(array('2026-11-10 09:30-09:30'), workspace_site_calendars_test_laid(array('end_time' => '2026-11-10 08:00:00')), 'an end before the start is the start');
}

function test_workspace_site_calendars_repeats_stand_on_each_date()
{
	pg_assert_same(array('2026-11-10 09:30-11:00', '2026-11-17 09:30-11:00'),
		workspace_site_calendars_test_laid(array('recurrence_number' => '5', 'recurrence_type' => 'week')));
	pg_assert_same(array('2026-11-10 09:30-11:00', '2026-11-12 09:30-11:00', '2026-11-17 09:30-11:00'),
		workspace_site_calendars_test_laid(array('recurrence_number' => '2', 'recurrence_type' => 'day', 'recurrence_day_tue' => '1', 'recurrence_day_thu' => '1')), 'on the chosen weekdays, as often as set');
	pg_assert_same(array('2026-11-10 09:30-11:00'),
		workspace_site_calendars_test_laid(array('start_time' => '2026-09-08 09:30:00', 'end_time' => '2026-09-08 11:00:00', 'recurrence_number' => '9', 'recurrence_type' => 'month', 'recurrence_month_type' => 'day_of_the_week')), 'second Tuesday, begun months ago');
	pg_assert_same(array('2026-11-10 09:30-11:00'),
		workspace_site_calendars_test_laid(array('recurrence_number' => '4', 'recurrence_type' => '')), 'a type nobody can expand stands once');
}

function test_workspace_site_calendars_removed_dates_are_left_out()
{
	$weekly = array('recurrence_number' => '5', 'recurrence_type' => 'week');

	pg_assert_same(array('2026-11-10 09:30-11:00'), workspace_site_calendars_test_laid($weekly + array('removed' => array('1'))));
	pg_assert_same(array('2026-11-17 09:30-11:00'), workspace_site_calendars_test_laid($weekly + array('removed' => array(0))), 'the first date too');
}

function test_workspace_site_calendars_stand_in_the_order_of_the_day()
{
	$days = array('2026-11-10' => array('date' => '2026-11-10', 'events' => array(array('id' => 1, 'title' => 'Plan item', 'time' => '15:00'))));
	$days = ws_site_calendar_place($days, array(
		workspace_site_calendars_test_event(array('name' => 'Evening', 'start_time' => '2026-11-01 19:00:00', 'end_time' => '2026-11-01 20:00:00', 'recurrence_number' => '9', 'recurrence_type' => 'day', 'recurrence_day_tue' => '1')),
		workspace_site_calendars_test_event(array('name' => 'Morning')),
		workspace_site_calendars_test_event(array('name' => 'Whole day', 'all_day' => '1')),
	), '/pg/');

	pg_assert_same(array('Plan item', 'Whole day', 'Morning', 'Evening'), array_column($days['2026-11-10']['events'], 'title'));
}

function test_workspace_site_calendars_several_days()
{
	pg_assert_same(array('2026-11-10 09:30-24:00', '2026-11-11 00:00-24:00', '2026-11-12 00:00-16:00'),
		workspace_site_calendars_test_laid(array('end_time' => '2026-11-12 16:00:00')));
	pg_assert_same(array('2026-11-10 09:30-24:00'),
		workspace_site_calendars_test_laid(array('end_time' => '2026-11-11 00:00:00')), 'an event until midnight stays on its day');
	pg_assert_same(array('2026-11-09 00:00-08:00'),
		workspace_site_calendars_test_laid(array('start_time' => '2026-11-06 20:00:00', 'end_time' => '2026-11-09 08:00:00')), 'begun before the first day drawn');
	pg_assert_same(array('2026-11-10 22:00-24:00', '2026-11-11 00:00-02:00', '2026-11-17 22:00-24:00', '2026-11-18 00:00-02:00'),
		workspace_site_calendars_test_laid(array('start_time' => '2026-11-10 22:00:00', 'end_time' => '2026-11-11 02:00:00', 'recurrence_number' => '1', 'recurrence_type' => 'week')), 'each time of a repeating one');
}

function test_workspace_site_calendars_all_day()
{
	pg_assert_same(array('2026-11-10 all day', '2026-11-11 all day'),
		workspace_site_calendars_test_laid(array('all_day' => '1', 'start_time' => '2026-11-10 00:00:00', 'end_time' => '2026-11-11 23:59:00')));
	pg_assert_same(array('2026-11-10 all day', '2026-11-11 all day'),
		workspace_site_calendars_test_laid(array('all_day' => '1', 'start_time' => '2026-11-10 00:00:00', 'end_time' => '2026-11-11 00:00:00')), 'its last day counts whatever its clock');
}

function test_workspace_site_calendars_keep_their_clock_in_every_zone()
{
	$zone = date_default_timezone_get();

	try {
		foreach (array('UTC', 'Europe/Istanbul', 'America/New_York', 'Pacific/Auckland') as $name) {
			date_default_timezone_set($name);
			pg_assert_same(array('2026-11-10 09:30-11:00'), workspace_site_calendars_test_laid(array()), $name);
		}

		// 02:30 does not exist on 8 March 2026 in New York.
		date_default_timezone_set('America/New_York');
		pg_assert_same(array('2026-03-01 02:30-03:15', '2026-03-08 02:30-03:15'),
			workspace_site_calendars_test_laid(array('start_time' => '2026-03-01 02:30:00', 'end_time' => '2026-03-01 03:15:00', 'recurrence_number' => '1', 'recurrence_type' => 'week'), '2026-02-23', '2026-03-10'), 'across a clock change');
	} finally {
		date_default_timezone_set($zone);
	}
}

function test_workspace_site_calendars_item_is_read_only_and_opens_its_screen()
{
	$place = function ($event) {
		$days = ws_site_calendar_place(array('2026-11-17' => array('date' => '2026-11-17', 'events' => array())),
			array(workspace_site_calendars_test_event($event + array('recurrence_number' => '3', 'recurrence_type' => 'week'))), '/pg/');

		return $days['2026-11-17']['events'][0];
	};
	$item = $place(array('calendars' => array('Workshops', 'Members')));

	pg_assert_same('site', $item['kind']);
	pg_assert_true($item['readonly'], 'read-only');
	pg_assert_same('/pg/edit_calendar_event.php?id=12&recurrence_number=1', $item['url'], 'the date opened, as the panel\'s calendar links it');
	pg_assert_same('Workshops, Members', $item['layer']);
	pg_assert_false(isset($item['mine']) || isset($item['plan_id']) || isset($item['can_move']), 'nothing a drag lifts');
	pg_assert_same('Workshops · ' . lang('Unpublished'), $place(array('published' => '0'))['layer'], 'an unpublished one says so');
	pg_assert_same('', $place(array('opens' => false))['url'], 'one whose screen refuses the reader is not linked');
}

function test_workspace_site_calendars_whose_screen_opens()
{
	pg_assert_true(ws_site_calendar_event_opens(2, false, true), 'roles 0 to 2');
	pg_assert_true(ws_site_calendar_event_opens(3, true, true), 'a user who may publish events');
	pg_assert_true(ws_site_calendar_event_opens(3, false, false), 'an unpublished event');
	pg_assert_false(ws_site_calendar_event_opens(3, false, true), 'the event screen refuses a published one');
}

function test_workspace_site_calendars_stand_on_the_week_hours()
{
	$days = ws_site_calendar_place(array('2026-11-10' => array('date' => '2026-11-10', 'events' => array(), 'tasks' => array())), array(workspace_site_calendars_test_event()), '/pg/');
	$hours = ws_my_calendar_day_hours($days['2026-11-10']);

	pg_assert_same(array(570, 660), array($hours[0]['start'], $hours[0]['end']));
}

function test_workspace_site_calendars_are_off_until_asked()
{
	$work = new ReflectionFunction('ws_calendar');
	$mine = new ReflectionFunction('ws_my_calendar');

	foreach (array($work, $mine) as $function) {
		$parameters = $function->getParameters();
		$last = end($parameters);

		pg_assert_same('site_calendars', $last->getName());
		pg_assert_same(false, $last->getDefaultValue(), 'the API and other readers get no site event');
	}

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_contains("case 'ws_site_calendars':", $actions);
	pg_assert_contains("'ws_site_calendars'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'));
}

function test_workspace_site_calendars_never_leave_the_two_screens()
{
	foreach (array('calendar_feed.php', 'calendar_sync.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 'ws_site_calendar') !== false, $file . ' writes no site event');
	}
}

function test_workspace_site_calendars_switch_is_drawn_only_when_offered()
{
	$work = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$mine = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js');

	pg_assert_contains('CFG.site_calendars', $work);
	pg_assert_contains('h.cfg.site_calendars', $mine);

	foreach (array('workspace_calendar.php', 'workspace_my_calendar.php') as $file) {
		pg_assert_contains("'site_calendars' => ws_site_calendars_switch(\$viewer)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
	}
}

// The days of a site event as the screens read them: first, last, and
// whether the day drawn is a later one.
function test_workspace_site_calendars_later_days_continue()
{
	$read = function ($event) {
		$days = array();

		foreach (array('2026-11-10', '2026-11-11', '2026-11-12') as $date) {
			$days[$date] = array('date' => $date, 'events' => array());
		}

		$out = array();

		foreach (ws_site_calendar_place($days, array(workspace_site_calendars_test_event($event)), '/pg/') as $day) {
			foreach ($day['events'] as $item) {
				$out[] = $item['first'] . ' ' . $item['last'] . ($item['continues'] ? ' later' : '');
			}
		}

		return $out;
	};

	pg_assert_same(array('2026-11-10 2026-11-12', '2026-11-10 2026-11-12 later', '2026-11-10 2026-11-12 later'), $read(array('end_time' => '2026-11-12 16:00:00')));
	pg_assert_same(array('2026-11-10 2026-11-11', '2026-11-10 2026-11-11 later'), $read(array('end_time' => '2026-11-12 00:00:00')), 'midnight is still the day before');
	pg_assert_same(array('2026-11-10 2026-11-10'), $read(array()), 'one day');
	pg_assert_same(array('2026-11-10 2026-11-10', '2026-11-11 2026-11-11', '2026-11-12 2026-11-12'),
		$read(array('recurrence_number' => '2', 'recurrence_type' => 'day', 'recurrence_day_tue' => '1', 'recurrence_day_wed' => '1', 'recurrence_day_thu' => '1')), 'each time of a repeating one begins anew');
}
