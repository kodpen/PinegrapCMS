<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for starting an event from a day of the panel's calendar: the day
 * link (get_calendar() in includes/fn/calendar.php), the day and times the
 * Create Event form opens with (includes/forms/calendar_event_form.php),
 * the unpublished mark and its legend.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

function test_calendar_day_add_only_in_the_panel_for_a_calendar_manager()
{
	pg_assert_true(pg_calendar_day_add_allowed(array('role' => 0), false), 'administrator');
	pg_assert_true(pg_calendar_day_add_allowed(array('role' => '2', 'manage_calendars' => ''), false), 'manager');
	pg_assert_true(pg_calendar_day_add_allowed(array('role' => '3', 'manage_calendars' => '1'), false), 'user with calendars');
	pg_assert_same(false, pg_calendar_day_add_allowed(array('role' => '3', 'manage_calendars' => ''), false), 'user without calendars');
	pg_assert_same(false, pg_calendar_day_add_allowed('', false), 'site page');
	pg_assert_same(false, pg_calendar_day_add_allowed(array('role' => 0), true), 'dashboard card');
}

function test_calendar_day_add_link_carries_the_day_and_the_viewed_calendar()
{
	$all = pg_calendar_day_add_link('2026-12-15', '', 'December 15, 2026', '15');
	pg_assert_contains('href="add_calendar_event.php?date=2026-12-15"', $all);
	pg_assert_contains('aria-label="' . h(lang(array('string' => 'Create an event on {var:1}', 'vars' => 'December 15, 2026'))) . '"', $all);
	pg_assert_contains('>15</a>', $all);

	$one = pg_calendar_day_add_link('2026-12-15', '7', '15/12/2026', '15');
	pg_assert_contains('href="add_calendar_event.php?date=2026-12-15&amp;calendar_id=7"', $one);
}

function test_calendar_grid_links_its_days_in_both_views()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	// Month view: the day number; week view: a button in the day's card head.
	pg_assert_contains('return pg_calendar_day_add_link($day[\'date\'], $parts[\'calendar_id\'],', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php'));
	pg_assert_contains('$output_day_add = pg_calendar_day_add_link($event[\'event_start_date\'], $calendar_id,', $source);
	pg_assert_contains('$day_add = pg_calendar_day_add_allowed($user, $output_minimal_calendar);', $source);
}

function test_calendar_event_form_requested_day()
{
	pg_assert_same('2026-12-15', pg_calendar_event_form_requested_day('2026-12-15'));
	pg_assert_same('2028-02-29', pg_calendar_event_form_requested_day('2028-02-29'));
	pg_assert_same('', pg_calendar_event_form_requested_day('2026-02-30'));
	pg_assert_same('', pg_calendar_event_form_requested_day('12-15-2026'));
	pg_assert_same('', pg_calendar_event_form_requested_day('2026-12-15x'));
	pg_assert_same('', pg_calendar_event_form_requested_day(array('2026-12-15')));
	pg_assert_same('', pg_calendar_event_form_requested_day(null));
}

function test_calendar_event_form_default_times_on_a_picked_day()
{
	$now = mktime(14, 10, 0, 12, 1, 2026);

	pg_assert_same(array(mktime(9, 0, 0, 12, 15, 2026), mktime(10, 0, 0, 12, 15, 2026)), pg_calendar_event_form_default_times('2026-12-15', $now));
	// A past day too: the grid shows past days.
	pg_assert_same(array(mktime(9, 0, 0, 11, 3, 2026), mktime(10, 0, 0, 11, 3, 2026)), pg_calendar_event_form_default_times('2026-11-03', $now));
}

function test_calendar_event_form_default_times_today_or_no_day_keep_the_next_half_hour()
{
	$now = mktime(14, 10, 0, 12, 1, 2026);
	$expected = array(mktime(14, 30, 0, 12, 1, 2026), mktime(15, 30, 0, 12, 1, 2026));

	pg_assert_same($expected, pg_calendar_event_form_default_times('2026-12-01', $now));
	pg_assert_same($expected, pg_calendar_event_form_default_times(null, $now));
	pg_assert_same($expected, pg_calendar_event_form_default_times('2026-13-01', $now));
	pg_assert_same(array(mktime(15, 0, 0, 12, 1, 2026), mktime(16, 0, 0, 12, 1, 2026)), pg_calendar_event_form_default_times(null, mktime(14, 40, 0, 12, 1, 2026)));
}

// The event's own tooltip says the state: a title here opened a second one.
function test_calendar_unpublished_mark_is_named_without_a_tooltip()
{
	$mark = pg_calendar_unpublished_mark();

	pg_assert_same(false, strpos($mark, 'title='));
	pg_assert_contains('<span aria-hidden="true">*</span><span class="visually-hidden">' . h(lang('Not published')) . ': </span>', $mark);
}

function test_calendar_unpublished_legend_only_when_shown()
{
	pg_assert_same('', pg_calendar_unpublished_legend(false));
	pg_assert_contains('<span aria-hidden="true">*</span> ' . h(lang('Not published')), pg_calendar_unpublished_legend(true));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	// The Status filter's option says it in the star's and the line's words.
	pg_assert_contains("'>' . lang('Not published') . '</option>", $source);
	pg_assert_same(false, strpos($source, "lang('Not Published')"), 'one word for the state');
}

function test_calendar_event_form_marks_the_calendar_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

	pg_assert_contains("\$liveform->mark_error('calendars', pg_calendar_event_form_calendar_error(\$calendar_offered, USER_ROLE < 3));", $source);
	pg_assert_contains("lang('Post to any of my Calendars') . '<span class=\"pg-required-marker fg-danger ms-1\" aria-hidden=\"true\">*</span></h3>", $source);
	pg_assert_contains("\$liveform->field_feedback('calendars', 'calendars-feedback')", $source);
}
