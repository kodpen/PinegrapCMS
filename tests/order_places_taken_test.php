<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the event places an order line really got
 * (order_items.places_taken): how many places a cancel and each refund open,
 * where the figure is written and the column's step.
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

function order_places_taken_test_line($id, $quantity, $taken, $event_id = 12)
{
	return array('order_item_id' => $id, 'calendar_event_id' => $event_id, 'quantity' => $quantity, 'places_taken' => $taken,
		'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0);
}

function test_order_places_taken_of_a_line()
{
	pg_assert_same(3, pg_reservation_spots_taken(10, 3), 'enough places');
	pg_assert_same(1, pg_reservation_spots_taken(1, 3), 'one was left');
	pg_assert_same(0, pg_reservation_spots_taken(0, 3), 'none was left');
	pg_assert_same(0, pg_reservation_spots_taken(-2, 3), 'never below 0');
}

function test_order_places_taken_places_to_open()
{
	// taken, asked, refunded before, this refund => places to open
	$cases = array(
		array(3, 3, 0, 3, 3, 'every place was got'),
		array(1, 3, 0, 3, 1, 'one of three was got'),
		array(0, 3, 0, 3, 0, 'none was got'),
		array(1, 3, 0, 1, 1, 'the unit that got a place comes back first'),
		array(1, 3, 1, 1, 0, 'the next one got none'),
		array(1, 3, 1, 2, 0, 'the cancel after a refund that opened it'),
		array(2, 5, 1, 3, 1, 'a refund across the last place got'),
		array(2, 5, 1, 4, 1, 'the cancel opens what the refund left'),
		array('2', '3', '0', '2', 2, 'the row\'s strings'),
		array(null, 3, 0, 3, 3, 'not recorded: every place asked'),
		array(null, 3, 1, 2, 2, 'not recorded: the rest after a refund'),
		array(null, 3, 0, 5, 3, 'never more than the line'),
		array(null, 3, 3, 1, 0, 'all refunded'),
		array(5, 3, 0, 3, 5, 'a line of a kind that took more places a piece opens what it took'),
		array(3, 3, 0, 0, 0, 'nothing refunded'),
		array(3, 3, -1, -2, 0, 'no negative units'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[4], pg_reservation_places_to_open($case[0], $case[1], $case[2], $case[3]), $case[5]);
	}
}

function test_order_places_taken_refunds_and_cancel_open_what_was_taken()
{
	// However a line is given back, unit by unit or at once, the places
	// opened add up to the places taken.
	for ($asked = 1; $asked <= 4; $asked++) {
		for ($taken = 0; $taken <= $asked; $taken++) {
			for ($first = 0; $first <= $asked; $first++) {
				for ($second = 0; $second <= $asked - $first; $second++) {
					$opened = pg_reservation_places_to_open($taken, $asked, 0, $first)
						+ pg_reservation_places_to_open($taken, $asked, $first, $second)
						+ pg_reservation_places_to_open($taken, $asked, $first + $second, $asked - $first - $second);
					pg_assert_same($taken, $opened, "asked $asked, taken $taken, refunds $first and $second, then a cancel");
				}
			}
		}
	}
}

function test_order_places_taken_after_a_restore()
{
	// A restore after $refunded units were refunded got $got places: the
	// line keeps got + refunded.
	foreach (array(array(5, 1, 2), array(5, 2, 3), array(4, 1, 0), array(3, 2, 1)) as $case) {
		list($asked, $refunded, $got) = $case;
		$taken = $got + $refunded;
		$rest = $asked - $refunded;

		pg_assert_same($got, pg_reservation_places_to_open($taken, $asked, $refunded, $rest), "$asked asked, $refunded refunded, restored with $got: the next cancel opens them");

		for ($units = 0; $units <= $rest; $units++) {
			pg_assert_same(min($units, $got), pg_reservation_places_to_open($taken, $asked, $refunded, $units), "a later refund of $units");
		}
	}

	pg_assert_same(1, pg_reservation_places_to_open(1, 3, 0, 2), '3 asked, 1 got: a refund of 2 opens 1');
	pg_assert_same(1, pg_reservation_places_to_open(1 + 2, 3, 2, 1), 'restored with 1: the cancel opens it');

	$move = pg_test_function_source('pg_order_event_places_move');
	pg_assert_contains("'retake', \$place[2], 0, \$had, \$order_item_id, \$refunded[\$order_item_id] ?? 0)", $move, 'the restore names the line and its refunded units');
}

function test_order_places_taken_order_screen_line()
{
	pg_assert_same('Event places: 3 asked, 1 free; tickets issued: 3', pg_order_view_places_taken_fact('1', 3, '3'));
	pg_assert_same('Event places: 3 asked, 0 free', pg_order_view_places_taken_fact('0', 3), 'tickets off');
	pg_assert_same('', pg_order_view_places_taken_fact('3', 3, 3), 'every place was got');
	pg_assert_same('', pg_order_view_places_taken_fact(null, 3, 3), 'not recorded');

	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_same(2, substr_count($view, 'pg_order_view_line_places($id, $order_item_id)'), 'both line lists');
}

function test_order_places_taken_lines_of_a_cancel()
{
	// Two lines of one order on one date with 3 left: 2 and 1 got.
	$lines = array(order_places_taken_test_line(501, 2, '2'), order_places_taken_test_line(502, 2, '1'), order_places_taken_test_line(503, 2, '0', 13), order_places_taken_test_line(504, 4, null, 14));

	$open = pg_order_event_places(pg_reservation_lines_to_open($lines, array()), true, true);
	pg_assert_same(array(array(12, 0, 3), array(14, 0, 4)), $open, 'summed per date; a date that gave none is not freed');

	$open = pg_order_event_places(pg_reservation_lines_to_open($lines, array(502 => 1, 504 => 1)), true, true);
	pg_assert_same(array(array(12, 0, 2), array(14, 0, 3)), $open, 'less what the refunds opened');
}

function test_order_places_taken_lines_of_a_refund()
{
	$lines = array(order_places_taken_test_line(501, 3, '1'), order_places_taken_test_line(502, 3, null, 13));

	$first = pg_event_tickets_return_place_lines($lines, array(501 => 1, 502 => 1), array());
	pg_assert_same(array(1, 1), array($first[0]['quantity'], $first[1]['quantity']), 'the first refund');

	$second = pg_event_tickets_return_place_lines($lines, array(501 => 1, 502 => 1), array(501 => 1, 502 => 1));
	pg_assert_same(array(0, 1), array($second[0]['quantity'], $second[1]['quantity']), 'the second opens none for the line that got one place');

	$source = pg_test_function_source('pg_event_tickets_return_refunded');
	pg_assert_contains('pg_event_tickets_refund_units(', $source, 'the units refunded before this refund');
	$lines = array(array('order_item_id' => 501, 'quantity' => 3), array('order_item_id' => 502, 'quantity' => 1));
	$counts = array(501 => array('screen' => 3), 502 => array('screen' => 1));
	pg_assert_same(array(array(501 => 2, 502 => 1), array(501 => 1)), pg_event_tickets_refund_units($lines, $counts, array(501 => 2, 502 => 1), null), 'this refund\'s own units are counted already');
}

function test_order_places_taken_written_once_under_the_lock()
{
	$write = pg_test_function_source('pg_reservation_spots_write');
	$record = strpos($write, 'pg_order_places_taken_record(');

	pg_assert_true($record !== false, 'the write path keeps the figure');
	pg_assert_true($record < strrpos($write, 'RELEASE_LOCK'), 'before the lock is let go');
	pg_assert_true(strpos($write, 'pg_order_places_taken_recorded(') > strpos($write, 'GET_LOCK'), 'asked under the lock');
	pg_assert_true(strpos($write, 'pg_order_places_taken_recorded(') < strpos($write, 'pg_reservation_spots_plan('), 'a line that has its places takes none again');
	pg_assert_contains("\$had, (int) (\$line['order_item_id'] ?? 0), 0, \$line['piece_places'])", pg_test_function_source('pg_order_complete_line_reservation'), 'the completion names the line and the places a piece takes');

	$writers = array();
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = $file->getPathname();
		if ((substr($path, -4) === '.php') && preg_match('/SET\s+places_taken/', (string) file_get_contents($path))) {
			$writers[] = substr($path, strlen(PG_FUNCTIONS_DIR) + 1);
		}
	}
	pg_assert_same(array('includes/fn/reservation_spots.php'), $writers, 'one writer');
}

function test_order_places_taken_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, preg_match('/^\tupgrade_2026_11_0_places_taken\(\);\s+\/\/ 11\.0\.\d+$/m', $source), 'called from the open version with its label');
	pg_assert_same(1, preg_match('/function upgrade_2026_11_0_places_taken\(\) \{(.*?)\n\}/s', $source, $step));
	pg_assert_contains("install_add_column('order_items', 'places_taken', \"INT UNSIGNED NULL DEFAULT NULL\");", $step[1]);
	pg_assert_contains('install_note(', $step[1]);
	pg_assert_false(strpos($step[1], 'db(') !== false, 'no row is filled');
	pg_assert_contains('`places_taken` int(10) unsigned DEFAULT NULL', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'), 'a new site has it');
}
