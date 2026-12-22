<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar check of reserve_calendar_event.php. An event linked
 * to no calendar built "WHERE () AND (page_id = ?)", the query failed and the
 * visitor saw "Query failed." instead of the not-allowed message. The calendar
 * condition is now built by pg_calendar_event_view_calendar_condition(), which
 * answers null for no calendar, and the endpoint then denies without a query.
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

function test_reserve_calendar_event_condition_without_calendar_is_null()
{
	pg_assert_same(null, pg_calendar_event_view_calendar_condition(array()), 'no calendar gives no condition');
	pg_assert_same(null, pg_calendar_event_view_calendar_condition(array('', '0')), 'empty ids give no condition');
}

function test_reserve_calendar_event_condition_lists_calendars()
{
	pg_assert_same(
		array('calendar_id IN (?)', array('7')),
		pg_calendar_event_view_calendar_condition(array(7)),
		'one calendar'
	);
	pg_assert_same(
		array('calendar_id IN (?, ?)', array('3', '9')),
		pg_calendar_event_view_calendar_condition(array('3', 9, '3')),
		'two calendars, duplicates dropped'
	);
}

function test_reserve_calendar_event_endpoint_uses_condition()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');

	pg_assert_true(strpos($source, 'pg_calendar_event_view_calendar_condition(') !== false, 'endpoint does not build the condition with the helper');
	pg_assert_false(strpos($source, '" . $where_calendars . "') !== false, 'endpoint still joins an empty calendar list into WHERE ()');
}

// The calendar event view screen asks the same question as the reserve
// handler: an event in no calendar built "WHERE  AND (page_id = …)" there,
// and the visitor got "Query failed." instead of "not allowed in this view".
function test_calendar_event_view_screen_uses_calendar_condition()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_calendar_event_view_screen_content.php');
	pg_assert_contains('pg_calendar_event_view_calendar_condition(', $source, 'the view screen builds the condition with the shared helper');
	pg_assert_false(strpos($source, '$where_calendar_id') !== false, 'the hand-built OR list is gone');
}

// A recurring event that keeps separate spots per occurrence took any posted
// recurrence_number: one past the last occurrence, or one removed from the
// calendar, had no remaining spots row, so it offered the initial spots and
// the visitor paid for a date that does not take place.
function test_reserve_calendar_event_occurrence_must_exist()
{
	pg_assert_true(pg_calendar_reserve_occurrence_ok('0', 1, 5, 1, array()), 'the first occurrence');
	pg_assert_true(pg_calendar_reserve_occurrence_ok('5', 1, 5, 1, array()), 'the last occurrence');
	pg_assert_true(pg_calendar_reserve_occurrence_ok('', 1, 5, 1, array()), 'no number is the first occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('6', 1, 5, 1, array()), 'past the last occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('999', 1, 5, 1, array()), 'far past the last occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('3', 1, 5, 1, array('3')), 'a removed occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('0', 1, 5, 1, array(0)), 'a removed first occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('-1', 1, 5, 1, array()), 'a negative number');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('2x', 1, 5, 1, array()), 'text');
	pg_assert_false(pg_calendar_reserve_occurrence_ok(array('1'), 1, 5, 1, array()), 'an array');
}

// Shared spots book the event itself (number 0), but the posted occurrence
// still sets the date the "event has ended" check reads: a hand-typed number
// past the last occurrence, or a removed one, dated a series that was over in
// the future and took a paid reservation for it. A single event ignores the
// number.
function test_reserve_calendar_event_occurrence_shared_spots()
{
	pg_assert_true(pg_calendar_reserve_occurrence_ok('3', 1, 5, 0, array()), 'an occurrence of the series');
	pg_assert_true(pg_calendar_reserve_occurrence_ok('5', 1, 5, 0, array()), 'the last occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('9', 1, 5, 0, array()), 'past the last occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('4', 1, 5, 0, array('4')), 'a removed occurrence');
	pg_assert_true(pg_calendar_reserve_occurrence_ok('3', 0, 0, 1, array()), 'a single event');
	pg_assert_true(pg_calendar_reserve_occurrence_ok('3', 0, 4, 0, array()), 'a single event with an old repeat count');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('x', 0, 0, 0, array()), 'text is refused anyway');
}

// A repeating event stored with no repeat count has its first occurrence
// only; any other number dated an occurrence that is not on the calendar.
function test_reserve_calendar_event_occurrence_no_repeat_count()
{
	pg_assert_true(pg_calendar_reserve_occurrence_ok('0', 1, 0, 1, array()), 'the first occurrence');
	pg_assert_true(pg_calendar_reserve_occurrence_ok('', 1, 0, 0, array()), 'no number is the first occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('7', 1, 0, 1, array()), 'separate spots: no seventh occurrence');
	pg_assert_false(pg_calendar_reserve_occurrence_ok('7', 1, 0, 0, array()), 'shared spots: no seventh occurrence');
}

function test_reserve_calendar_event_endpoint_checks_occurrence()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');
	pg_assert_contains('pg_calendar_reserve_occurrence_ok(', $source, 'the endpoint checks the occurrence');
}

// The cart line takes the occurrence the places are counted on. An event
// that no longer repeats but keeps an old repeat count (or an unknown repeat
// type) read its places on number 0, while the line kept the posted number:
// the completed order took the places off another row and the event never
// filled up.
function test_reserve_calendar_event_line_uses_places_occurrence()
{
	pg_assert_same(0, pg_stock_notify_event_date(array('recurrence' => 0, 'separate_reservations' => 1, 'total_recurrence_number' => 4), '3'), 'a single event with an old repeat count books number 0');
	pg_assert_same(0, pg_stock_notify_event_date(array('recurrence' => 1, 'separate_reservations' => 0), '3'), 'shared places book number 0');
	pg_assert_same(3, pg_stock_notify_event_date(array('recurrence' => 1, 'separate_reservations' => 1), '3'), 'separate places book the occurrence');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');
	pg_assert_contains('$recurrence_number = pg_stock_notify_event_date($calendar_event, $recurrence_number);', $source, 'the line takes the occurrence the places are read on');
	pg_assert_false(strpos($source, "(\$calendar_event['total_recurrence_number'] == 0)") !== false, 'the old repeat count no longer decides the line');
}

// A switched-off product hides the Reserve button, but a page opened before
// was still posted: add_order_item() refused the line and the visitor was
// sent on to the next page as if the place were in the cart.
function test_reserve_calendar_event_refuses_disabled_product()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');
	pg_assert_contains("\$calendar_event['product_enabled'] != 1", $source, 'a disabled product is refused');
	pg_assert_contains('$order_item_id === false', $source, 'a refused line does not send the visitor on');
}

// With the calendars switched off the cart no longer checks a reservation
// and a completed order takes no place, so a posted Reserve form is refused.
function test_reserve_calendar_event_refuses_calendars_off()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');
	pg_assert_contains("(!defined('CALENDARS') || (CALENDARS != true))", $source, 'calendars off refuses the reservation');
}

// A date removed from the calendar (or cut off by a shorter series) after a
// visitor put it in the cart: the cart's check let it through to checkout,
// so the visitor paid for a date that does not take place.
function test_reserve_calendar_event_cart_date_gone()
{
	$separate = array('recurrence' => '1', 'separate_reservations' => '1', 'total_recurrence_number' => '5');
	$shared = array('recurrence' => '1', 'separate_reservations' => '0', 'total_recurrence_number' => '5');
	$single = array('recurrence' => '0', 'separate_reservations' => '0', 'total_recurrence_number' => '0');

	pg_assert_false(pg_calendar_reserved_date_gone($separate, '3', array()), 'a date that takes place');
	pg_assert_true(pg_calendar_reserved_date_gone($separate, '3', array('3')), 'a removed date');
	pg_assert_true(pg_calendar_reserved_date_gone($separate, 7, array()), 'past the last date of a shortened series');
	pg_assert_false(pg_calendar_reserved_date_gone($shared, 0, array('0')), 'shared places book the series, not its first date');
	pg_assert_false(pg_calendar_reserved_date_gone($single, 0, array()), 'a single event');
}

function test_reserve_calendar_event_cart_check_reads_removed_dates()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function check_reservations(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains('pg_calendar_reserved_date_gone(', $body, 'the cart drops a line whose date was removed');
	pg_assert_contains('FROM calendar_event_exceptions', $body, 'it reads the removed dates');
}
