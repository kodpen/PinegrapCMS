<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The reserved events of an order in the Order View widget
 * (includes/fn/widgets_order_told.php): the name, the day and hour and the
 * place stand above the order when the layout does not name them itself.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

function order_told_events_test_told(array $events)
{
	return array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'contents' => array(), 'bookings' => array(), 'events' => $events, 'return_url' => '');
}

function test_order_told_event_words_name_the_day_and_the_place()
{
	pg_assert_same('Yoga <A>: Wednesday, January 6, 2027 6:00 PM - 7:15 PM, Room B',
		pg_order_view_told_event_words(array('name' => 'Yoga <A>', 'date_and_time_range' => ' Wednesday, January 6, 2027 6:00 PM - 7:15 PM', 'location' => 'Room B')));
	pg_assert_same('Yoga: May 1', pg_order_view_told_event_words(array('name' => 'Yoga', 'date_and_time_range' => 'May 1', 'location' => '')), 'no place given');
	pg_assert_same('', pg_order_view_told_event_words(false), 'no event');
}

// A date taken off the calendar, or an event deleted, after it was reserved:
// a designed order page and its receipt printed the date as if it stood, the
// deleted event as nothing, while the standard pages said so.
function test_order_told_events_say_that_a_date_is_gone()
{
	$gone = lang('This event date is no longer on the calendar.');
	$event = array('name' => 'Craft market', 'date_and_time_range' => 'Saturday, June 5, 2027 9:00 AM', 'location' => 'Town square');

	pg_assert_same('Craft market: Saturday, June 5, 2027 9:00 AM - ' . $gone . ', Town square',
		pg_order_view_told_event_words(pg_calendar_event_order_line_event($event, true)));
	pg_assert_same($gone, pg_order_view_told_event_words(pg_calendar_event_order_line_event(false, true)), 'an event deleted since');
	pg_assert_same("Marché: 5 juin - Cette date n'a plus lieu.",
		pg_order_view_told_event_words(array('name' => 'Marché', 'date_and_time_range' => '5 juin - ' . h("Cette date n'a plus lieu."))), 'escaped once, by the block');

	foreach (array('widgets_order_told.php', 'widgets_entity_fields.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_contains('pg_calendar_event_order_line((int)', $source, $file . ' asks whether the date still stands');
		pg_assert_same(false, strpos($source, 'pg_calendar_event_reserved('), $file . ' reads no event by itself');
	}
}

function test_order_told_events_stand_above_an_order_whose_layout_does_not_name_them()
{
	$told = order_told_events_test_told(array(4 => 'Yoga & more: 6 January', 5 => 'Yoga & more: 13 January'));

	pg_assert_contains('Yoga &amp; more: 6 January<br>Yoga &amp; more: 13 January', pg_order_view_told_html($told, '{"text":"^^__item_name^^"}'), 'both dates, escaped');
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^__item_event_date^^"}'), 'not said twice');
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^__item_event_name^^"}'), 'nor beside its name');
	pg_assert_same('', pg_order_view_told_html(order_told_events_test_told(array()), '{}'), 'an order that reserved nothing');
}

function test_order_told_preorder_stands_above_an_order_whose_layout_does_not_name_it()
{
	$told = array('preorders' => array(7 => 'Harvest <2026>: Pre-order, ships from 1/3/2027')) + order_told_events_test_told(array());

	pg_assert_contains('Harvest &lt;2026&gt;: Pre-order, ships from 1/3/2027', pg_order_view_told_html($told, '{"text":"^^__item_name^^"}'), 'the receipt says what is sent later');
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^__item_preorder_label^^"}'), 'not said twice');
}
