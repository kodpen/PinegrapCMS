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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

function order_told_events_test_told(array $events)
{
	return array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'contents' => array(), 'bookings' => array(), 'events' => $events, 'return_url' => '');
}

function test_order_told_event_words_name_the_day_and_the_place()
{
	pg_assert_same('Yoga <A>: Wednesday, January 6, 2027 6:00 PM - 7:15 PM, Room B',
		pg_order_view_told_event_words(array('name' => 'Yoga <A>', 'date_and_time_range' => ' Wednesday, January 6, 2027 6:00 PM - 7:15 PM', 'location' => 'Room B')));
	pg_assert_same('Yoga: May 1', pg_order_view_told_event_words(array('name' => 'Yoga', 'date_and_time_range' => 'May 1', 'location' => '')), 'no place given');
	pg_assert_same('', pg_order_view_told_event_words(false), 'an event deleted since');
}

function test_order_told_events_stand_above_an_order_whose_layout_does_not_name_them()
{
	$told = order_told_events_test_told(array(4 => 'Yoga & more: 6 January', 5 => 'Yoga & more: 13 January'));

	pg_assert_contains('Yoga &amp; more: 6 January<br>Yoga &amp; more: 13 January', pg_order_view_told_html($told, '{"text":"^^__item_name^^"}'), 'both dates, escaped');
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^__item_event_date^^"}'), 'not said twice');
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"^^__item_event_name^^"}'), 'nor beside its name');
	pg_assert_same('', pg_order_view_told_html(order_told_events_test_told(array()), '{}'), 'an order that reserved nothing');
}
