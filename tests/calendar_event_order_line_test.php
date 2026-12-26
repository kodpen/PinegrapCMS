<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a placed order's line says of a calendar event that was
 * deleted or whose date was taken off the calendar
 * (pg_calendar_event_order_line() in includes/fn/calendar_event_changed.php):
 * the printed order, the receipts and the customer's order page.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

function test_calendar_event_order_line_says_the_date_is_gone()
{
	$gone = lang('This event date is no longer on the calendar.');
	$event = array('name' => 'Lisbon, 4 days', 'date_and_time_range' => 'Saturday, January 2, 2027 9:00 AM', 'location' => 'Square 1');

	pg_assert_same($event, pg_calendar_event_order_line_event($event, false), 'a date that takes place reads as before');

	$removed = pg_calendar_event_order_line_event($event, true);
	pg_assert_same('Lisbon, 4 days', $removed['name']);
	pg_assert_same('Saturday, January 2, 2027 9:00 AM - ' . h($gone), $removed['date_and_time_range']);

	$deleted = pg_calendar_event_order_line_event(false, true);
	pg_assert_same($gone, $deleted['name'], 'the event\'s own name went with it');
	pg_assert_same('', $deleted['date_and_time_range']);
}

// The printed order and the receipts read the name of an event that was not
// there: a blank line, "Tour - -," in the plain text receipt, and a PHP
// warning each time.
function test_calendar_event_order_line_on_every_order_document()
{
	$documents = array(
		'print_order.php'                       => 2,
		'get_order_receipt.php'                 => 2,
		'get_order_receipt_in_plain_text.php'   => 1,
		'get_view_order_screen_content.php'     => 2,
	);

	foreach ($documents as $file => $lines) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($lines, substr_count($source, 'pg_calendar_event_order_line('), $file);
		pg_assert_same(0, substr_count($source, '= get_calendar_event('), $file . ' reads no event by itself');
	}
}
