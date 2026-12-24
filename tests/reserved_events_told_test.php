<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event, day and hour a reserved line holds, as the checkout,
 * the order's page and its receipt say them when their layout does not write
 * them on the line (includes/fn/widgets_order_told.php). No database.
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

function reserved_events_told_test_items()
{
	return array(
		array('quantity' => '2', 'short_description' => 'Adult', 'product_name' => 'ENTRY-A',
			'calendar_event' => array('name' => 'Entry 10:00', 'date_and_time_range' => 'Saturday 6 February 2027 <span>10:00 - 10:30</span>')),
		array('quantity' => '1', 'short_description' => '', 'product_name' => 'ENTRY-B',
			'calendar_event' => array('name' => 'Entry <11:00>', 'date_and_time_range' => 'Saturday 6 February 2027 11:00 - 11:30')),
		array('quantity' => '3', 'short_description' => 'Catalogue', 'product_name' => 'BOOK', 'calendar_event' => array()),
	);
}

function test_reserved_events_told_above_a_checkout_that_does_not_name_them()
{
	$html = pg_checkout_reserved_events_html(reserved_events_told_test_items(), '{"text":"^^__item_name^^"}');

	pg_assert_contains('2 × Adult: Entry 10:00, Saturday 6 February 2027 10:00 - 10:30<br>', $html);
	pg_assert_contains('1 × ENTRY-B: Entry &lt;11:00&gt;, Saturday 6 February 2027 11:00 - 11:30', $html, 'the code where the product has no name, escaped');
	pg_assert_false(strpos($html, 'Catalogue') !== false, 'a line that reserves nothing');
	pg_assert_same('', pg_checkout_reserved_events_html(array_slice(reserved_events_told_test_items(), 2), '{}'), 'no reservation, no block');
}

function test_reserved_events_told_once_where_the_lines_name_them()
{
	foreach (array('__item_calendar_event', '__item_calendar_event_dates', '__item_event_name', '__item_event_date') as $token) {
		pg_assert_true(pg_reserved_events_placed('{"text":"' . $token . '"}'), $token);
		pg_assert_same('', pg_checkout_reserved_events_html(reserved_events_told_test_items(), '{"text":"' . $token . '"}'), $token);
	}

	pg_assert_false(pg_reserved_events_placed('{"text":"__item_name"}'));
}

function test_reserved_events_told_above_the_order_and_its_receipt()
{
	$told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(),
		'contents' => array(), 'bookings' => array(), 'events' => array('2 × Adult: Entry <10:00>', '1 × Child: Entry 10:00'), 'return_url' => '');

	pg_assert_contains('2 × Adult: Entry &lt;10:00&gt;<br>1 × Child: Entry 10:00', pg_order_view_told_html($told, '{}'));
	pg_assert_same('', pg_order_view_told_html($told, '{"text":"__item_event_date"}'), 'not said twice');

	$told['events'] = array();
	pg_assert_same('', pg_order_view_told_html($told, '{}'));
}

function test_reserved_events_told_wiring()
{
	$cart = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$told = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

	pg_assert_contains('pg_checkout_reserved_events_html((array)$items, (string)$tree_json)', $cart, 'the checkout widget');
	pg_assert_contains("\$told['events'] = pg_order_reserved_event_lines(\$order_id);", $told, 'the order page and the receipt e-mail');
}
