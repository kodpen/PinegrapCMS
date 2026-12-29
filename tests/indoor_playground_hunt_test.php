<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests from the weekend of an indoor playground: the day's bookings carry
 * what the customer wrote, and "Close this day" names the bookings it leaves
 * standing. No database.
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

function test_indoor_playground_day_card_shows_the_notes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda_notes.php');

	$html = pg_booking_agenda_notes_html("Children: 12\r\nCake: ✓\r\n\r\n<b>Dinosaurs</b> ");

	pg_assert_contains('Children: 12<br>Cake: ✓<br>&lt;b&gt;Dinosaurs&lt;/b&gt;</span>', $html);
	pg_assert_same('', pg_booking_agenda_notes_html(" \n "), 'no empty line on a card');

	$long = pg_booking_agenda_notes_html(str_repeat('ş', 2000));
	pg_assert_true(mb_substr_count($long, 'ş', 'UTF-8') === PG_BOOKING_AGENDA_NOTES_SHOWN, 'a long text is cut by letters');
	pg_assert_contains('…</span>', $long);
}

function test_indoor_playground_notes_are_on_the_day_view_alone()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_bookings.php');

	pg_assert_contains("(\$bookings_view === 'day') ? pg_booking_agenda_notes(array_column(", $screen);
	pg_assert_contains('pg_booking_agenda_notes_html($bookings_notes[(int) $bookings_row[\'id\']] ?? \'\')', $screen);
}

function test_indoor_playground_closing_a_day_names_its_bookings()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close_html.php');

	pg_assert_same('', pg_calendar_day_close_bookings_html('2030-03-09', 0), 'a day without bookings says nothing');

	$html = pg_calendar_day_close_bookings_html('2030-03-09', 2);
	pg_assert_contains('Bookings on this day: 2', $html);
	pg_assert_contains('href="view_bookings.php?view=day&amp;date=2030-03-09"', $html);

	// Standing in the window to tick and in the result, whoever opens it.
	$window = pg_test_function_source('pg_calendar_day_close_window');
	pg_assert_same(2, substr_count($window, '. $bookings'), 'before and after the closing');
	$count = pg_test_function_source('pg_calendar_day_close_bookings');
	pg_assert_contains('pg_booking_agenda_user_scope($user)', $count);
	pg_assert_contains("array('requested', 'confirmed')", $count);
}
