<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ticket kinds of a calendar event
 * (includes/fn/event_ticket_kinds.php): the one answer to which products an
 * event sells, the places its kinds share, a kind's most per date, the time
 * a date's sale closes, the rows of the form, and that an event with one
 * product counts, sells and reads as it did.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

function event_ticket_kinds_test_kind($product_id, $places = 1, $most = 0, $sold = 1)
{
	return array('product_id' => $product_id, 'places' => $places, 'max_per_date' => $most, 'sold' => $sold);
}

// Adult, family of four, child in arms.
function event_ticket_kinds_test_museum()
{
	return pg_event_ticket_kinds_of(array(event_ticket_kinds_test_kind('5'), event_ticket_kinds_test_kind('6', '4', '3'), event_ticket_kinds_test_kind('7', '0')), 5);
}

function test_event_ticket_kinds_one_product_stays_as_it_is()
{
	$kinds = pg_event_ticket_kinds_of(array(), '5');

	pg_assert_same(array(array('product_id' => 5, 'places' => 1, 'max_per_date' => 0, 'sold' => true)), $kinds, 'its own product, one place');
	pg_assert_same(array(), pg_event_ticket_kinds_of(array(), 0), 'no product, no kind');
	pg_assert_true(pg_event_ticket_kinds_plain($kinds), 'and no row is written for it');

	// The places a cancel or a refund opens: what the rule was before kinds.
	$was = function ($taken, $asked, $before, $units) {
		$taken = ($taken === null) ? $asked : min($taken, $asked);

		return min($before + $units, $taken) - min($before, $taken);
	};

	for ($asked = 1; $asked <= 5; $asked++) {
		foreach (array_merge(array(null), range(0, $asked)) as $taken) {
			for ($before = 0; $before <= $asked; $before++) {
				for ($units = 0; $units <= $asked - $before; $units++) {
					pg_assert_same($was($taken, $asked, $before, $units), pg_reservation_places_to_open($taken, $asked, $before, $units),
						var_export($taken, true) . " of $asked, $before then $units");
				}
			}

			$short = ($taken !== null) && ($taken < $asked);
			pg_assert_same($short, pg_order_view_places_taken_fact($taken, $asked, null) !== '', 'the order screen says the same');
		}
	}

	// Full is no place left, and only where the places are limited.
	foreach (array(0, 1, 2) as $left) {
		foreach (array(0, 1) as $limited) {
			$event = array('limit_reservations' => $limited, 'number_of_remaining_spots' => $left, 'piece_places' => 1, 'kind_left' => null);
			pg_assert_same(($limited === 1) && ($left === 0), pg_event_date_full($event), "$left left, limited $limited");
		}
	}

	// No closing time: nothing closes, however near the start is.
	pg_assert_false(pg_event_sale_closed('2027-01-10 10:00:00', 0, strtotime('2027-01-10 11:00:00')));
}

function test_event_ticket_kinds_the_rows_in_their_order()
{
	$kinds = event_ticket_kinds_test_museum();

	pg_assert_same(array(5, 6, 7), array_column($kinds, 'product_id'));
	pg_assert_same(4, pg_event_ticket_kind($kinds, '6')['places']);
	pg_assert_same(null, pg_event_ticket_kind($kinds, 8), 'no kind of the event');
	pg_assert_false(pg_event_ticket_kinds_plain($kinds));
	pg_assert_false(pg_event_ticket_kinds_plain(array(event_ticket_kinds_test_kind(5, 4))), 'one kind of four places needs its row');
	pg_assert_false(pg_event_ticket_kinds_plain(array(event_ticket_kinds_test_kind(5, 1, 10))), 'one with a most per date too');
}

function test_event_ticket_kinds_the_page_offers_the_first_on_sale()
{
	$offered = function (array $rows) {
		$kind = pg_event_ticket_kind_offered(pg_event_ticket_kinds_of($rows, 0));

		return $kind ? $kind['product_id'] : null;
	};

	pg_assert_same(5, $offered(array(event_ticket_kinds_test_kind(5), event_ticket_kinds_test_kind(6))));
	pg_assert_same(6, $offered(array(event_ticket_kinds_test_kind(5, 1, 0, 0), event_ticket_kinds_test_kind(6))), 'a product switched off leaves the form');
	pg_assert_same(6, $offered(array(event_ticket_kinds_test_kind(5, 0), event_ticket_kinds_test_kind(6))), 'a piece without a place is not sold alone');
	pg_assert_same(5, $offered(array(event_ticket_kinds_test_kind(5, 1, 0, 0), event_ticket_kinds_test_kind(7, 0))), 'nothing on sale reads as switched off');
	pg_assert_same(null, $offered(array()));
}

function test_event_ticket_kinds_share_the_places_of_a_date()
{
	list($adult, $family, $baby) = event_ticket_kinds_test_museum();
	$taken = array();
	$pieces = array();

	// Ten places: two adults and two families take them all.
	pg_assert_same(2, pg_event_kind_take($taken, $pieces, '9:0', $adult, 2, 10, null));
	pg_assert_same(2, pg_event_kind_take($taken, $pieces, '9:0', $family, 5, 10, 3), 'a third family of four has no room');
	pg_assert_same(0, pg_event_kind_take($taken, $pieces, '9:0', $adult, 1, 10, null));
	pg_assert_same(3, pg_event_kind_take($taken, $pieces, '9:0', $baby, 3, 10, null), 'a child in arms takes no place');
	pg_assert_same(10, $taken['9:0']);

	$taken = $pieces = array();
	pg_assert_same(0, pg_event_kind_take($taken, $pieces, '9:0', $family, 1, 3, 3), 'three places are none for a family');
	pg_assert_same(3, pg_event_kind_take($taken, $pieces, '9:0', $adult, 3, 3, null), 'but three for adults');

	$taken = $pieces = array();
	pg_assert_same(1, pg_event_kind_take($taken, $pieces, '9:0', $family, 1, null, 2), 'an event without a limit');
	pg_assert_same(1, pg_event_kind_take($taken, $pieces, '9:0', $family, 4, null, 2), 'still keeps the most per date, over two lines');
	pg_assert_same(4, pg_event_kind_take($taken, $pieces, '9:0', $adult, 4, null, null));
}

function test_event_ticket_kinds_full_for_a_kind()
{
	$event = array('limit_reservations' => 1, 'number_of_remaining_spots' => 3, 'piece_places' => 4, 'kind_left' => null);

	pg_assert_true(pg_event_date_full($event), 'fewer places than one piece takes');
	pg_assert_false(pg_event_date_full(array('number_of_remaining_spots' => 4) + $event));
	pg_assert_true(pg_event_date_full(array('limit_reservations' => 0, 'kind_left' => 0) + $event), 'the most per date is sold');
	pg_assert_same('full', pg_stock_notify_event_state(array('reservations' => 1, 'product_id' => 6, 'product_enabled' => 1, 'end_date_and_time' => '2099-01-01 10:00:00') + $event, time()), 'so its waiting list opens');
}

function test_event_ticket_kinds_a_piece_without_a_place_needs_another()
{
	pg_assert_same(array(3), pg_event_kind_lines_alone(array(1 => array('9:0', 1, 2), 2 => array('9:0', 0, 1), 3 => array('9:1', 0, 1))), 'another date does not count');
	pg_assert_same(array(2), pg_event_kind_lines_alone(array(2 => array('9:0', 0, 1))));
	pg_assert_same(array(), pg_event_kind_lines_alone(array()));
}

function test_event_ticket_kinds_a_cancel_gives_the_places_of_the_kind_back()
{
	pg_assert_same(4, pg_reservation_places_to_open('4', 1, 0, 1, 4), 'a family ticket');
	pg_assert_same(array(4, 8), array(pg_reservation_places_to_open(12, 3, 0, 1, 4), pg_reservation_places_to_open(12, 3, 1, 2, 4)), 'one refunded, then the rest');
	pg_assert_same(0, pg_reservation_places_to_open('0', 2, 0, 2, 0), 'children in arms');
	pg_assert_same(4, pg_reservation_places_to_open(4, 1, 0, 1, 1), 'the kind was taken off the event since: what was taken comes back');
	pg_assert_same(2, pg_reservation_places_to_open(4, 2, 0, 1, 4), 'the kind takes more since: a sold piece keeps its two');
	pg_assert_same(8, pg_reservation_places_to_open(null, 2, 0, 2, 4), 'not recorded: every place asked');

	// However a line is given back, the places opened add up to those taken.
	for ($taken = 0; $taken <= 12; $taken++) {
		for ($first = 0; $first <= 3; $first++) {
			pg_assert_same($taken, pg_reservation_places_to_open($taken, 3, 0, $first, 4) + pg_reservation_places_to_open($taken, 3, $first, 3 - $first, 4), "$taken taken, $first first");
		}
	}

	$line = array('order_item_id' => 501, 'calendar_event_id' => 9, 'quantity' => 2, 'places_taken' => '8', 'piece_places' => 4,
		'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0);
	pg_assert_same(array(array(9, 0, 8)), pg_order_event_places(pg_reservation_lines_to_open(array($line), array()), true));
	pg_assert_same(4, pg_event_tickets_return_place_lines(array($line), array(501 => 1))[0]['quantity'], 'a returned piece');
	pg_assert_same(4, pg_reservation_spots_held(array(array('refunded' => 1) + $line)), 'and the recount holds the other');
}

function test_event_ticket_kinds_the_sale_closes_before_the_start()
{
	$at = function ($time) {
		return strtotime('2027-01-10 ' . $time);
	};

	pg_assert_false(pg_event_sale_closed('2027-01-10 10:00:00', 60, $at('08:59:59')));
	pg_assert_true(pg_event_sale_closed('2027-01-10 10:00:00', 60, $at('09:00:00')));
	pg_assert_false(pg_event_sale_closed('', 60, time()), 'no start');

	$event = array('reservations' => 1, 'product_id' => 5, 'product_enabled' => 1, 'limit_reservations' => 1, 'number_of_remaining_spots' => 0,
		'start_date_and_time' => '2027-01-10 10:00:00', 'end_date_and_time' => '2027-01-10 11:00:00', 'reservations_close_minutes' => 60);
	pg_assert_same('full', pg_stock_notify_event_state($event, $at('08:00:00')));
	pg_assert_same('closed', pg_stock_notify_event_state($event, $at('09:30:00')), 'closed, never full');
	pg_assert_same('closed', pg_stock_notify_event_request_status(true, 'jane@example.com', 'closed', false, 0), 'no waiting list');
	pg_assert_same(pg_event_sale_closed_text(), pg_stock_notify_event_status_message('closed'));

	// A weekly series that shares its places sells until its last date closes.
	$series = array('recurrence' => 1, 'separate_reservations' => 0, 'total_recurrence_number' => 2, 'recurrence_type' => 'week', 'recurrence_month_type' => '', 'recurrence_days' => array()) + $event;
	pg_assert_false(pg_event_sale_closed_for_line($series, array(), $at('09:30:00')));
	pg_assert_false(pg_event_sale_closed_for_line($series, array(), strtotime('2027-01-24 08:59:00')));
	pg_assert_true(pg_event_sale_closed_for_line($series, array(), strtotime('2027-01-24 09:00:00')));
	pg_assert_true(pg_event_sale_closed_for_line($series, array(1, 2), $at('09:30:00')), 'the dates left were removed');
	pg_assert_true(pg_event_sale_closed_for_line(array('separate_reservations' => 1) + $series, array(), $at('09:30:00')), 'a date of its own');
}

function test_event_ticket_kinds_the_closing_time_as_written()
{
	foreach (array(0 => array('', 'minutes'), 45 => array('45', 'minutes'), 120 => array('2', 'hours'), 90 => array('90', 'minutes'), 2880 => array('2', 'days')) as $minutes => $parts) {
		pg_assert_same($parts, pg_event_sale_close_parts($minutes));
		pg_assert_same($minutes, pg_event_sale_close_minutes($parts[0], $parts[1]));
	}

	foreach (array(array('-1', 'hours'), array('1.5', 'hours'), array('366', 'days'), array('2', 'weeks'), array(array(), 'days')) as $wrong) {
		pg_assert_same(null, pg_event_sale_close_minutes($wrong[0], $wrong[1]));
	}
}

function test_event_ticket_kinds_the_rows_of_the_form()
{
	$row = function ($product, $places = '1', $most = '') {
		return array('product_id' => $product, 'places' => $places, 'max_per_date' => $most);
	};

	pg_assert_same(array($row('5')), pg_calendar_event_form_kind_rows('5', null, null, null), 'a form without the boxes');
	pg_assert_same(array($row('5'), $row('6', '4', '3')), pg_calendar_event_form_kind_rows('5', array('6', ''), array('1', '4', '1'), array('', '3', '')), 'a row added and left empty is none');

	$problem = function (array $rows) {
		return pg_calendar_event_form_kinds_problem($rows) !== '';
	};
	pg_assert_false($problem(array($row('5'), $row('6', '4', '3'), $row('7', '0'))));
	pg_assert_false($problem(array($row(''))), 'the missing product is the required check\'s');
	pg_assert_true($problem(array($row('5'), $row('', '4'))), 'a row without a product');
	pg_assert_true($problem(array($row('5'), $row('5'))), 'a product twice');
	pg_assert_true($problem(array($row('5', '-1'))));
	pg_assert_true($problem(array($row('5', '65536'))));
	pg_assert_true($problem(array($row('5', '1', 'x'))));
	pg_assert_true($problem(array($row('5', '0'), $row('6', '0'))), 'nothing takes a place');
}

// The event's product is written with its kinds, and read through them.
function test_event_ticket_kinds_every_reader_asks_the_one_function()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) === '.php') && (strpos($path, 'data/') !== 0) && (strpos($path, 'includes/migrations/') !== 0)
			&& preg_match('/calendar_events\.product_id\b|SELECT product_id FROM calendar_events|UPDATE calendar_events SET product_id/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $path;
		}
	}

	sort($found);
	pg_assert_same(array(
		'includes/api/resources/calendars.php',
		'includes/fn/calendar.php',
		'includes/fn/event_ticket_kinds.php',
		'includes/fn/widgets_entity_fields.php',
		'includes/forms/calendar_event_form.php',
	), $found, 'a new reader asks pg_event_ticket_kinds()');

	pg_assert_contains('pg_event_ticket_offer_row(', pg_test_function_source('get_calendar_event'));
	pg_assert_contains('pg_event_ticket_piece_places(', pg_test_function_source('pg_order_complete_line_reservation'), 'a completed order takes the places of the kind');
	pg_assert_contains('pg_reservation_lines_with_places(', pg_test_function_source('pg_reservation_spots_recount'));

	foreach (array('edit_calendar_event.php', 'includes/api/resources/calendars.php', 'includes/workspace/changes.php', 'includes/fn/calendar.php') as $path) {
		pg_assert_contains('pg_event_ticket_kinds_forget_event(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path), $path . ': a deleted event leaves no row');
	}

	pg_assert_contains('pg_event_ticket_kinds_copy(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/duplicate_calendar_event.php'));
}

function test_event_ticket_kinds_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, preg_match('/^\tupgrade_2026_11_0_event_ticket_kinds\(\);\s+\/\/ 11\.0\.\d+$/m', $source), 'called with its label');
	pg_assert_contains("'calendar_event_products',", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), 'a reinstall takes the table with it');
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	pg_assert_contains('CREATE TABLE `calendar_event_products`', $baseline);
	pg_assert_contains('`reservations_close_minutes` int(10) unsigned NOT NULL DEFAULT 0', $baseline);
}
