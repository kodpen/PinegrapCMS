<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event date an order's invoice line names
 * (includes/erp/order_line_event.php): the words, the language they are read
 * in, what gives way in a long line, and the e-documents that carry the line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php');

// An order_items row that reserved a date of event 5.
function erp_order_line_event_test_item($number, $extra = array())
{
	return $extra + array(
		'id' => 10 + $number, 'product_id' => 7, 'product_name' => 'NIGHT-1', 'short_description' => 'Night for a dog', 'quantity' => 1, 'price' => 1000,
		'tax_total' => 0, 'tax_rate' => '0.000', 'product_tax_rate' => null, 'calendar_event_id' => 5, 'recurrence_number' => $number,
	);
}

function erp_order_line_event_test_read($event_id, $number)
{
	return ($event_id === 5)
		? array('name' => 'Dog hotel', 'date_and_time_range' => 'Monday, January ' . (4 + $number) . ', 2027 2:00 PM', 'location' => 'Room 1')
		: false;
}

function test_erp_order_line_event_four_nights_are_four_different_lines()
{
	$items = erp_order_items_with_events(array(), array_map('erp_order_line_event_test_item', array(0, 1, 2, 3)), 'erp_order_line_event_test_read');
	$built = erp_order_lines(array('discount' => 0, 'tax' => 0), $items);
	$names = array_column($built['lines'], 'description');

	pg_assert_same('Night for a dog - Dog hotel: Monday, January 4, 2027 2:00 PM, Room 1', $names[0]);

	// The order page's own words.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');
	pg_assert_same('Night for a dog - ' . pg_order_view_told_event_words(erp_order_line_event_test_read(5, 0)), $names[0]);
	pg_assert_same(4, count(array_unique($names)));
}

function test_erp_order_line_event_other_lines_read_as_before()
{
	$items = erp_order_items_with_events(array(), array(
		erp_order_line_event_test_item(0, array('calendar_event_id' => 0)),
		// The event was deleted: there is no date to name.
		erp_order_line_event_test_item(0, array('calendar_event_id' => 6)),
	), 'erp_order_line_event_test_read');

	pg_assert_same(array('Night for a dog', 'Night for a dog'), array_column(erp_order_lines(array('discount' => 0, 'tax' => 0), $items)['lines'], 'description'));

	// A line without a title is named by its code.
	pg_assert_same('NIGHT-1', erp_order_line_description(array('short_description' => null, 'product_name' => 'NIGHT-1')));
}

function test_erp_order_line_event_is_read_once_for_each_date()
{
	$read = 0;
	erp_order_items_with_events(array(), array(erp_order_line_event_test_item(1), erp_order_line_event_test_item(1), erp_order_line_event_test_item(2)),
		function ($event_id, $number) use (&$read) {
			$read++;

			return erp_order_line_event_test_read($event_id, $number);
		});

	pg_assert_same(2, $read);
}

function test_erp_order_line_event_words_are_plain_text()
{
	$items = erp_order_items_with_events(array(), array(erp_order_line_event_test_item(0)), function () {
		return array('name' => 'Cats & dogs', 'date_and_time_range' => 'Monday &ndash; <b>all day</b>');
	});

	pg_assert_same('Night for a dog - Cats & dogs: Monday – all day', erp_order_line_description($items[0]));
}

// The language is the order's, whoever presses the button.
function test_erp_order_line_event_is_read_in_the_order_language()
{
	$held = array();
	$served = pg_tr_served_languages();
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_line_event.php');
	pg_assert_same(1, substr_count($source, 'pg_order_mail_lang($order,'));

	pg_tr_hold_language('de', function () use (&$held) {
		erp_order_items_with_events(array(), array(erp_order_line_event_test_item(0)), function () use (&$held) {
			$held[] = pg_tr_held_language();

			return false;
		});
		$held[] = pg_tr_held_language();
	});

	pg_assert_true($held[0] !== 'de', 'not the language of who asks');
	pg_assert_same('de', $held[1], 'given back after');
	pg_assert_true(is_array($served));
}

// The title gives way in a long line, then the event's name; never the date.
function test_erp_order_line_event_long_title_gives_way()
{
	$date = 'Montag, 4. Januar 2027 14:00 - Dienstag, 5. Januar 2027 11:00';
	$item = array('short_description' => str_repeat('ğ', 255), 'product_name' => 'NIGHT-1', 'event_name' => 'Dog hotel', 'event_date' => $date);
	$text = erp_order_line_description($item);

	pg_assert_true(mb_strlen($text) + mb_strlen(' (NIGHT-1)') <= 255, 'leaves room for the code');
	pg_assert_true(mb_substr($text, -mb_strlen('… - Dog hotel: ' . $date)) === '… - Dog hotel: ' . $date, $text);

	// Nothing is cut that fits.
	$item['short_description'] = 'Night';
	pg_assert_same('Night - Dog hotel: ' . $date, erp_order_line_description($item));

	// A place that does not fit is left out before anything is cut.
	pg_assert_same('Night - Dog hotel: ' . $date . ', Room 1', erp_order_line_description($item + array('event_place' => 'Room 1')));
	pg_assert_same('Night - Dog hotel: ' . $date, erp_order_line_description($item + array('event_place' => str_repeat('r', 200))));

	// The longest name, title and code the columns hold.
	$item = array('short_description' => str_repeat('a', 255), 'product_name' => str_repeat('K', 100), 'event_name' => str_repeat('b', 100), 'event_date' => $date);
	$text = erp_order_line_description($item);
	pg_assert_true(mb_strlen($text) <= 255 - 103);
	pg_assert_true(mb_substr($text, -mb_strlen($date)) === $date);
	pg_assert_true(mb_strpos($text, str_repeat('a', 20)) === 0, 'the product is still named');
	pg_assert_true(mb_strpos($text, str_repeat('b', 10)) !== false, 'and the event');
	pg_assert_same($text . ' (' . $item['product_name'] . ')', erp_edoc_parasut_line_text($text, $item['product_name']), 'Paraşüt puts the code behind the whole of it');
}

// The product card İşbaşı opens is the product's, not the one night's.
function test_erp_order_line_event_isbasi_card_keeps_the_product_name()
{
	$line = array('product_id' => 7, 'description' => 'Night for a dog - Dog hotel: Monday, January 4, 2027 2:00 PM', 'quantity' => 1, 'unit_code' => 'C62', 'unit_price' => 1000,
		'discount_amount' => 0, 'tax_rate' => 0, 'tax_total' => 0, 'line_total' => 1000, 'withholding_code' => '', 'withholding_rate' => 0, 'vat_exemption_code' => '');
	$detail = erp_edoc_isbasi_line_detail($line, '', 'Night for a dog');

	pg_assert_same($line['description'], $detail['name']);
	pg_assert_same('Night for a dog', $detail['productDetail']['name']);
	pg_assert_same($line['description'], erp_edoc_isbasi_line_detail($line)['productDetail']['name'], 'a line of no event as before');
}

// Every writer of an order's sale reads the dates before it builds the lines.
function test_erp_order_line_event_every_writer_reads_the_dates()
{
	foreach (array('includes/erp/order_bridge.php', 'includes/fn/parasut.php', 'includes/fn/accounting_sync_xero.php') as $file) {
		pg_assert_true(substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'erp_order_items_with_events($order, ') >= 1, $file);
	}
}
