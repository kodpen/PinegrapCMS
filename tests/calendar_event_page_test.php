<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a single calendar event's page on the site: the classic
 * calendar event view page (get_calendar_event_view_screen_content.php)
 * and the calendar event system widget. Which occurrence the page shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function calendar_event_page_test_event($fields = array())
{
	return array_merge(array(
		'recurrence' => '1',
		'total_recurrence_number' => '4',
		'separate_reservations' => '0',
	), $fields);
}

// A repeating event shows its first date and each repeat up to its stored
// count; a number past the last repeat is a date that does not take place.
function test_calendar_event_page_occurrence_inside_the_series()
{
	$event = calendar_event_page_test_event();

	pg_assert_true(pg_calendar_event_occurrence_shown($event, '', array()), 'no number: the first date');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, '0', array()), 'the first date');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, '4', array()), 'the last repeat');
	pg_assert_false(pg_calendar_event_occurrence_shown($event, '5', array()), 'past the last repeat');
	pg_assert_false(pg_calendar_event_occurrence_shown($event, '900', array()), 'far past the last repeat');
}

// A date removed from the calendar is not shown on the event page either.
function test_calendar_event_page_removed_occurrence_is_not_shown()
{
	$event = calendar_event_page_test_event();

	pg_assert_false(pg_calendar_event_occurrence_shown($event, '2', array('2')), 'removed repeat');
	pg_assert_false(pg_calendar_event_occurrence_shown($event, '', array('0')), 'removed first date');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, '3', array('2')), 'another repeat');
}

// A single event has one date whatever number the address carries.
function test_calendar_event_page_single_event_ignores_the_number()
{
	$event = calendar_event_page_test_event(array('recurrence' => '0', 'total_recurrence_number' => '0'));

	pg_assert_true(pg_calendar_event_occurrence_shown($event, '7', array()), 'single event');
	pg_assert_true(pg_calendar_event_occurrence_shown($event, 3, array('3')), 'single event, number as int');
}

// Both event pages ask whether the occurrence takes place before they
// draw it.
function test_calendar_event_page_checks_the_occurrence()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');
	pg_assert_contains('pg_calendar_event_occurrence_takes_place($calendar_event, $recurrence_number)', $page);

	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$render = strpos($widgets, 'function _render_system_widget_calendar_event_view(');
	pg_assert_true($render !== false, 'calendar event widget not found');
	pg_assert_true(strpos($widgets, 'pg_calendar_event_occurrence_takes_place($event, $recurrence)', $render) !== false, 'widget does not check the occurrence');
}
