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
require_once(__DIR__ . '/helpers/php_run.php');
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
		'includes/fn/widgets_calendar_day.php',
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

// "Day with times": an entry says what its event page says.
function test_event_ticket_kinds_an_entry_of_the_day_says_the_same()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_calendar_day.php');

	$says = function (array $more) {
		return array_values(pg_sw_calendar_place_values($more + array(
			'reservations' => '1', 'product_id' => '6', 'product_enabled' => '1', 'start_date_and_time' => '2027-02-10 10:00:00', 'end_date_and_time' => '2027-02-10 11:00:00',
			'limit_reservations' => '1', 'number_of_remaining_spots' => '6', 'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0',
			'piece_places' => 4, 'kind_left' => null, 'reservations_close_minutes' => '60',
		), strtotime('2027-02-10 08:59:59'), true));
	};
	$left = lang(array('string' => '{var:1} left', 'vars' => '6'));
	$full = array(lang(array('string' => 'Full (no places left)', 'if_known' => true)) ?? lang('Full'), '1', '');

	pg_assert_same(array($left, '', '1'), $says(array()));
	pg_assert_same($full, $says(array('number_of_remaining_spots' => '3')), 'fewer places than one piece takes');
	pg_assert_same($full, $says(array('kind_left' => 0)), 'the most per date is sold');
	pg_assert_same($full, $says(array('kind_left' => 0, 'limit_reservations' => '0')), 'also where the places are not limited');
	pg_assert_same(array(lang('Closed'), '', ''), $says(array('reservations_close_minutes' => '120')), 'the sale has closed');
	pg_assert_same(array(lang('Closed'), '', ''), $says(array('reservations_close_minutes' => '120', 'number_of_remaining_spots' => '0')), 'closed, never full');

	// The ready layout prints the word for each entry that cannot be booked.
	$layout = (string) json_encode(_pg_st_calendar_view());
	pg_assert_contains('"show_if":"__event_places_text","show_if_2":"__event_is_bookable"', $layout);
}

function test_event_ticket_kinds_the_door_reads_how_many_a_ticket_admits()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

	$ticket = array('calendar_event_id' => 9, 'product_id' => 6);
	pg_assert_same(lang('Admits 1 person'), pg_check_in_admits_text($ticket, 1));
	pg_assert_same(lang(array('string' => 'Admits {var:1} people', 'vars' => array('4'))), pg_check_in_admits_text($ticket, 4), 'a family ticket');
	pg_assert_same(lang('Admits 1 person'), pg_check_in_admits_text($ticket, 0), 'a child in arms takes no place and is one person');
	pg_assert_same(lang('Admits 1 person'), pg_check_in_admits_text(array('calendar_event_id' => 0, 'product_id' => 6)), 'a ticket of no event');
}

// The module alone on a database of two tables: sixty events with an adult,
// a family (one a date) and a first kind that takes no place.
function event_ticket_kinds_test_run($work)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$GLOBALS['asked'] = array();
$GLOBALS['sold'] = array();
function pg_schema_has($table, $column = '') { return true; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_order_item_active_sql() { return ''; }
function pg_calendar_event_returned_sql($of = '') { return '0'; }
function pg_stock_notify_event_date($event, $number) { return $number; }
function db_value($sql) { $GLOBALS['asked'][] = $sql; return 1; }
function db_items($sql) {
	$GLOBALS['asked'][] = $sql;
	$rows = array();
	preg_match('/calendar_event_id IN \(([\d,]+)\)/', $sql, $in);
	if (strpos($sql, 'FROM calendar_event_products') !== false) {
		foreach (explode(',', $in[1]) as $id) {
			foreach (array(array(7, 0, 0), array(6, 4, 1), array(5, 1, 0)) as $kind) {
				$rows[] = array('calendar_event_id' => $id, 'product_id' => $kind[0], 'places' => $kind[1], 'max_per_date' => $kind[2], 'sold' => 1);
			}
		}
	} elseif (strpos($sql, 'FROM order_items') !== false) {
		foreach ($GLOBALS['sold'] as $row) {
			$rows[] = array_combine(array('calendar_event_id', 'recurrence_number', 'product_id', 'pieces'), $row);
		}
	} elseif (strpos($sql, 'FROM products') !== false) {
		$rows[] = array('product_id' => 6, 'product_enabled' => 1, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0, 'out_of_stock_message' => '');
	}
	return $rows;
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
require $pg_dir . '/includes/fn/event_ticket_kinds.php';
PHP
		. "\n" . $work);
}

function test_event_ticket_kinds_a_page_of_events_asks_once()
{
	$run = event_ticket_kinds_test_run(<<<'PHP'
$count = array();
foreach (array(1, 60) as $events) {
	pg_event_ticket_kinds_cache(true);
	$GLOBALS['asked'] = array();
	$GLOBALS['sold'] = array(array(1, 3, 6, 1));
	pg_event_ticket_kinds_prime(range(1, $events));
	$left = array();
	for ($id = 1; $id <= $events; $id++) {
		$row = pg_event_ticket_offer_row(array('id' => $id, 'product_id' => 7));
		$left[] = $row['product_id'] . ':' . pg_event_kind_left($row['kind'], $id, 3);
	}
	$count[] = array(count($GLOBALS['asked']), $left[0], end($left));
}
echo json_encode($count);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(4, '6:0', '6:0'), array(4, '6:0', '6:1')), $run, 'the same questions for one event and for sixty');
}

// A product is an event's ticket as its own product and as any of its kinds.
function test_event_ticket_kinds_product_of_an_event()
{
	$run = event_ticket_kinds_test_run('echo json_encode(pg_event_ticket_product_sql());');

	if ($run === null) {
		return;
	}

	pg_assert_contains('calendar_events.product_id = products.id', $run);
	pg_assert_contains(' OR EXISTS (SELECT 1 FROM calendar_event_products WHERE calendar_event_products.product_id = products.id)', $run, 'a second kind counts');
	pg_assert_contains('pg_event_ticket_product_sql()', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php'), 'its page tells no figure without a date');
}

// One request may sell and cancel many orders: each reads the count anew.
function test_event_ticket_kinds_places_given_back_are_counted_anew()
{
	$run = event_ticket_kinds_test_run(<<<'PHP'
$kind = array('product_id' => 6, 'places' => 4, 'max_per_date' => 1, 'sold' => true);
$GLOBALS['sold'] = array(array(9, 0, 6, 1));
$left = array(pg_event_kind_left($kind, 9, 0), pg_event_kind_left($kind, 9, 1));
$GLOBALS['sold'][] = array(9, 1, 6, 1);
$left[] = pg_event_kind_left($kind, 9, 1);
pg_event_ticket_kinds_prime(array(9));
$GLOBALS['sold'] = array(array(9, 0, 6, 1));
$dates = pg_event_kind_dates_freed(array(array('calendar_event_id' => 9, 'recurrence_number' => 1, 'product_id' => 6)));
echo json_encode(array($left, $dates, pg_event_kind_left($kind, 9, 1)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(0, 1, 0), array(array(9, 1)), 1), $run, 'sold and full, then open after its cancel');
}

// Two buyers may pay for the last pieces of a kind together: the bell names
// the order, also where the event does not limit its places.
function test_event_ticket_kinds_past_the_most_rings_without_a_limit_of_places()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$run = event_ticket_kinds_test_run(pg_test_function_source('pg_order_complete_places_short') . "\n" . <<<'PHP'
function pg_reservation_spots_short(array $takes) { return array('asked' => $takes ? 3 : 0, 'had' => $takes ? 1 : 0); }
$line = array('calendar_event_id' => 9, 'reservations' => 1, 'limit_reservations' => 0);
$GLOBALS['sold'] = array(array(9, 1, 6, 2));
$short = array(pg_order_complete_places_short(5, array($line), array()));
$short[] = pg_order_complete_places_short(5, array($line), array(array(9, 1, 3, 1)));
$GLOBALS['asked'] = array();
$short[] = pg_order_complete_places_short(5, array(array('calendar_event_id' => 0, 'reservations' => null)), array());
$short[] = count($GLOBALS['asked']);
echo json_encode($short);
PHP
	);

	if ($run === null) {
		return;
	}

	$pieces = array('asked' => 2, 'had' => 0);
	pg_assert_same(array($pieces, array('asked' => 3, 'had' => 1), array('asked' => 0, 'had' => 0), 0), $run, 'the kind, the places first, nothing asked without a reservation');
	pg_assert_contains('pg_order_complete_places_short($order_id, $lines, $place_takes)', $source, 'the completion asks it');
}

// The table and the column stand in the installer and the baseline; this
// feature adds no step of its own.
function test_event_ticket_kinds_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, preg_match('/^\tupgrade_2026_11_0_event_ticket_kinds\(\);\s+\/\/ 11\.0\.\d+$/m', $source), 'the one step stands');
	pg_assert_contains("'calendar_event_products',", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), 'a reinstall takes the table with it');
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	pg_assert_contains('CREATE TABLE `calendar_event_products`', $baseline);
	pg_assert_contains('`reservations_close_minutes` int(10) unsigned NOT NULL DEFAULT 0', $baseline);
}

// The cart of a site with calendars and no reservation line: the file of the
// kinds has not been loaded, and nothing of it is asked.
function test_event_ticket_kinds_a_cart_without_a_reservation_is_checked()
{
	$check = pg_test_function_source('check_reservations');

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('CALENDARS', true);
mysqli_report(MYSQLI_REPORT_OFF);
function pg_cart_checks_wait() { return false; }
function pg_order_item_active_sql() { return ''; }
function mysqli_no_row($result) { return null; }
function db_q($sql, $values = array()) { return true; }
PHP
		. "\n" . str_replace('mysqli_fetch_assoc(', 'mysqli_no_row(', $check) . "\n"
		. "check_reservations(null);\necho json_encode('checked');");

	if ($run === null) {
		return;
	}

	pg_assert_same('checked', $run);
}

/**
 * The calls of a source to some functions that no load of their file stands
 * before: one in a block still open at the call, or at the top of the file.
 *
 * @param string   $source
 * @param string[] $functions
 * @param string   $loads     pattern of a path that loads the file
 * @return string[] "function:line"
 */
function event_ticket_kinds_test_unloaded($source, array $functions, $loads)
{
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$open = array(false);
	$missing = array();
	$line = 0;

	foreach ($tokens as $i => $token) {
		$line = is_array($token) ? $token[2] : $line;
		$text = is_array($token) ? $token[1] : $token;

		if (($text === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			$open[] = false;
		} elseif ($text === '}') {
			array_pop($open);
		} elseif (is_array($token) && in_array($token[0], array(T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE_ONCE, T_INCLUDE), true)) {
			for ($path = '', $j = $i + 1; isset($tokens[$j]) && ($tokens[$j] !== ';'); $j++) {
				$path .= is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
			}

			if (preg_match($loads, $path)) {
				$open[count($open) - 1] = true;
			}
		} elseif (is_array($token) && in_array(trim($text, '\'"'), $functions, true) && !in_array(true, $open, true)
			&& (($token[0] === T_CONSTANT_ENCAPSED_STRING) || (($token[0] === T_STRING) && (($tokens[$i + 1] ?? '') === '(')))) {
			$missing[] = trim($text, '\'"') . ':' . $line;
		}
	}

	return $missing;
}

// functions.php does not load the file: a load inside an if serves that if
// alone. check_reservations() loads it for a cart with a reservation line and
// is run without one above.
function test_event_ticket_kinds_every_caller_loads_the_file()
{
	$home = 'includes/fn/event_ticket_kinds.php';
	preg_match_all('/^function &?(\w+)\(/m', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $home), $found);
	$functions = $found[1];
	$loads = '~/(fn/event_ticket_kinds|fn/event_ticket_form|forms/calendar_event_kinds_form|forms/calendar_event_form)\.php~';
	$load = "require_once(PG_FUNCTIONS_DIR . '/" . $home . "');";

	pg_assert_same(array('pg_event_date_full:1'), event_ticket_kinds_test_unloaded('<?php function a($b) { if ($b) { ' . $load . ' } pg_event_date_full($b); }', $functions, $loads));
	pg_assert_same(array(), event_ticket_kinds_test_unloaded('<?php function a($b) { ' . $load . ' if ($b) { pg_event_date_full($b); } }', $functions, $loads));

	$missing = array();
	$calls = 0;
	$check = pg_test_function_source('check_reservations');

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || ($path === $home)) {
			continue;
		}

		$source = str_replace($check, str_repeat("\n", substr_count($check, "\n")), (string) pg_test_read_source($file->getPathname()));

		if (!preg_match('/\b(' . implode('|', $functions) . ')\b/', $source)) {
			continue;
		}

		$calls++;

		foreach (event_ticket_kinds_test_unloaded($source, $functions, $loads) as $call) {
			$missing[] = $path . ' ' . $call;
		}
	}

	pg_assert_true($calls > 10, 'the callers are found');
	pg_assert_same(array(), $missing, 'load includes/fn/event_ticket_kinds.php on every path to the call');
}

// The save of an event without rows locks the gap its neighbours insert into:
// two at once ended in a deadlock, and one event was left without its kinds
// and its calendars. The saves take turns, whatever their event.
function test_event_ticket_kinds_saves_take_turns()
{
	$answers = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require ' . var_export(__DIR__ . '/helpers/list_half_world.php', true)
		. '; require ' . var_export(__DIR__ . '/helpers/two_at_once.php', true) . ";\n" . <<<'PHP'
function pg_event_ticket_kinds_ready() { return true; }
function &pg_event_ticket_kinds_cache($forget = false) { static $cache = array(); return $cache; }
eval(implode("\n", array_map(function ($name) { return test_function('includes/fn/event_ticket_kinds.php', $name); }, array('pg_event_ticket_kinds_plain', 'pg_event_ticket_kinds_save'))));
$start = test_tables(array('calendar_event_products' => 'calendar_event_id INT, product_id INT, places INT, sort_order INT, max_per_date INT', 'calendar_events' => 'id INT, product_id INT'),
	array('calendar_events' => array(array(7, 0), array(8, 0))));
$save = function ($event_id) { return function () use ($event_id) { pg_event_ticket_kinds_save($event_id, array(array('product_id' => 1, 'places' => 1, 'max_per_date' => 0), array('product_id' => 2, 'places' => 4, 'max_per_date' => 0))); }; };
$rows = test_lines('calendar_event_products', 'calendar_event_id, product_id');
$start();
echo json_encode(array(test_at_once('/^INSERT/', $save(7), $save(8)), $rows()));
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array('waited', array('7 1', '7 2', '8 1', '8 2')), $answers, 'two events made at the same moment');
}
