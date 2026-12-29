<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event, day and hour a reserved line holds, as the
 * checkout says them when its layout does not write them on the line (includes/fn/checkout_reserved_events.php). No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_reserved_events.php');

function checkout_reserved_events_test_items()
{
	return array(
		array('quantity' => '2', 'short_description' => 'Adult', 'product_name' => 'ENTRY-A',
			'calendar_event' => array('name' => 'Entry 10:00', 'date_and_time_range' => 'Saturday 6 February 2027 <span>10:00 - 10:30</span>')),
		array('quantity' => '1', 'short_description' => '', 'product_name' => 'ENTRY-B',
			'calendar_event' => array('name' => 'Entry <11:00>', 'date_and_time_range' => 'Saturday 6 February 2027 11:00 - 11:30')),
		array('quantity' => '3', 'short_description' => 'Catalogue', 'product_name' => 'BOOK', 'calendar_event' => array()),
	);
}

function test_reserved_event_text()
{
	$items = checkout_reserved_events_test_items();

	pg_assert_same('Entry 10:00, Saturday 6 February 2027 10:00 - 10:30', pg_reserved_event_text($items[0]['calendar_event']));
	pg_assert_same('Entry 10:00', pg_reserved_event_text(array('name' => ' Entry 10:00 ')), 'no date');
	pg_assert_same('', pg_reserved_event_text(array()));
	pg_assert_same('', pg_reserved_event_text(false), 'an event that was deleted');
}

function test_checkout_reserved_events_above_a_checkout_that_does_not_name_them()
{
	$html = pg_checkout_reserved_events_html(checkout_reserved_events_test_items(), '{"text":"^^__item_name^^"}');

	pg_assert_contains('2 × Adult: Entry 10:00, Saturday 6 February 2027 10:00 - 10:30<br>', $html);
	pg_assert_contains('1 × ENTRY-B: Entry &lt;11:00&gt;, Saturday 6 February 2027 11:00 - 11:30', $html, 'the code where the product has no name, escaped');
	pg_assert_false(strpos($html, 'Catalogue') !== false, 'a line that reserves nothing');
	pg_assert_same('', pg_checkout_reserved_events_html(array_slice(checkout_reserved_events_test_items(), 2), '{}'), 'no reservation, no block');
}

function test_checkout_reserved_events_once_where_the_lines_name_them()
{
	foreach (array('__item_calendar_event', '__item_calendar_event_name', '__item_calendar_event_dates') as $token) {
		pg_assert_true(pg_reserved_events_placed('{"text":"' . $token . '"}'), $token);
		pg_assert_same('', pg_checkout_reserved_events_html(checkout_reserved_events_test_items(), '{"text":"' . $token . '"}'), $token);
	}

	pg_assert_false(pg_reserved_events_placed('{"text":"__item_name"}'));
}

function test_checkout_reserved_events_wiring()
{
	$cart = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');

	pg_assert_contains('pg_checkout_reserved_events_html((array)$items, (string)$tree_json)', $cart, 'the checkout widget');
}
