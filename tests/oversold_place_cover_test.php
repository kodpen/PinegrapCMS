<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an event place that comes back while orders of its date were
 * sold without one: those orders get it first, the oldest first, and only
 * the rest goes on sale. The write path runs on an in-memory date.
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

function oversold_place_cover_test_line($id, $asked, $taken, $refunded = 0, $piece = 1, $order_id = null)
{
	$order_id = ($order_id === null) ? $id : $order_id;

	return array('order_item_id' => $id, 'order_id' => $order_id, 'order_number' => 1000 + $order_id, 'quantity' => $asked,
		'places_taken' => $taken, 'refunded' => $refunded, 'piece_places' => $piece);
}

// The covers of a plan as "line: places given, places_taken after".
function oversold_place_cover_test_covers(array $plan)
{
	$covers = array();

	foreach ($plan['covers'] as $cover) {
		$covers[$cover['order_item_id']] = array($cover['places'], $cover['taken']);
	}

	return $covers;
}

function test_oversold_place_cover_plan()
{
	$line = 'oversold_place_cover_test_line';
	$cases = array(
		array(array($line(2, '1', '0')), 1, array(2 => array(1, 1)), 0, 'the second buyer of the last place'),
		array(array($line(2, 1, 0)), 3, array(2 => array(1, 1)), 2, 'the rest goes on sale'),
		array(array($line(2, 1, 1), $line(3, 2, 2)), 1, array(), 1, 'every line has its places'),
		array(array($line(2, 1, 0), $line(3, 1, 0)), 1, array(2 => array(1, 1)), 0, 'the oldest order first'),
		array(array($line(2, 3, 1), $line(3, 1, 0)), 3, array(2 => array(2, 3), 3 => array(1, 1)), 0, 'the first is filled, then the next'),
		array(array($line(2, 1, null), $line(3, 1, '')), 1, array(), 1, 'not recorded: nothing is guessed'),
		array(array($line(2, 3, 1, 1)), 1, array(2 => array(1, 2)), 0, 'the refund opened the place got: one unit of two standing'),
		array(array($line(2, 3, 0, 1)), 5, array(2 => array(2, 3)), 3, 'a refund that opened none: two units stand without a place'),
		array(array($line(2, 2, 0, 2)), 1, array(), 1, 'all refunded'),
		array(array($line(2, 1, 0, 0, 4)), 6, array(2 => array(4, 4)), 2, 'a family ticket takes the places of its kind'),
		array(array($line(2, 1, 0, 0, 0)), 1, array(), 1, 'a kind that takes no place'),
		array(array($line(2, 1, 0)), 0, array(), 0, 'nothing came back'),
		array(array(), 2, array(), 2, 'no line'),
	);

	foreach ($cases as $case) {
		$plan = pg_reservation_cover_plan($case[0], $case[1]);
		pg_assert_same($case[2], oversold_place_cover_test_covers($plan), $case[4]);
		pg_assert_same($case[3], $plan['rest'], $case[4] . ': on sale');
	}
}

function test_oversold_place_cover_line_opens_what_it_was_given()
{
	// A covered line gives the place back as one that had it from the start.
	for ($asked = 1; $asked <= 4; $asked++) {
		for ($taken = 0; $taken <= $asked; $taken++) {
			for ($refunded = 0; $refunded <= $asked; $refunded++) {
				for ($back = 0; $back <= 5; $back++) {
					$held = pg_reservation_places_to_open($taken, $asked, $refunded, $asked - $refunded);
					$plan = pg_reservation_cover_plan(array(oversold_place_cover_test_line(2, $asked, $taken, $refunded)), $back);
					$given = $plan['covers'] ? $plan['covers'][0]['places'] : 0;
					$after = $plan['covers'] ? $plan['covers'][0]['taken'] : $taken;
					$at = "asked $asked, taken $taken, refunded $refunded, back $back";

					pg_assert_same($back, $given + $plan['rest'], $at . ': every place is somewhere');
					pg_assert_same($held + $given, pg_reservation_places_to_open($after, $asked, $refunded, $asked - $refunded), $at . ': the cancel opens what it holds');
					pg_assert_true($held + $given <= $asked - $refunded, $at . ': no more than its standing units');
				}
			}
		}
	}
}

// Runs the write path on one date held in memory: lines (id => asked, taken,
// refunded, order, standing) and rows of remaining places. Each step is the
// arguments of a write; the answer has every write's return, the rows, the
// lines' places_taken and the audit lines.
function oversold_place_cover_test_run(array $lines, array $rows, array $steps, $initial = 1)
{
	$functions = '';

	foreach (array('pg_reservation_spots_lock_name', 'pg_reservation_spots_merged', 'pg_reservation_spots_given', 'pg_reservation_spots_plan', 'pg_reservation_spots_had', 'pg_reservation_spots_taken',
		'pg_reservation_piece_places', 'pg_reservation_places_to_open', 'pg_reservation_spots_held', 'pg_reservation_spots_recount_sides', 'pg_order_places_taken_record',
		'pg_reservation_cover_plan', 'pg_reservation_cover_write', 'pg_reservation_spots_rows', 'pg_reservation_spots_write') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	$stubs = '
		define("PG_RESERVATION_SPOTS_LOCK_WAIT", 10);
		define("PG_FUNCTIONS_DIR", ' . var_export(__DIR__ . '/helpers/none', true) . ');
		class S { public static $lines, $rows, $initial, $audit = array(), $locked = 0; }
		S::$lines = ' . var_export($lines, true) . '; S::$rows = ' . var_export($rows, true) . '; S::$initial = ' . (int) $initial . ';
		class R { public $rows; function __construct($rows) { $this->rows = $rows; } }
		function mysqli_fetch_assoc_stub($result) { return array_shift($result->rows); }
		function pg_schema_has($table, $column) { return true; }
		function log_activity($text) {}
		function pg_log_lang($text) { return ""; }
		function pg_page_cache_places_written($event, $date, $had) {}
		function db_value($sql) { if (strpos($sql, "GET_LOCK") !== false) { S::$locked++; return 1; } if (strpos($sql, "RELEASE_LOCK") !== false) { S::$locked--; } return null; }
		function db_item($sql) { return array("number_of_initial_spots" => S::$initial); }
		function pg_order_places_taken_recorded($id) { return isset(S::$lines[$id]) && (S::$lines[$id]["places_taken"] !== null); }
		function pg_audit($action, $type, $id, $before, $after, $label) { S::$audit[] = array($action, $id, $after["places"], $after["order"]); return true; }
		function pg_reservation_line_order($id) { return isset(S::$lines[$id]) ? S::$lines[$id] : null; }
		function pg_reservation_cover_lines($event, $date, $except = 0) { return array_values(array_filter(S::$lines, function ($line) { return $line["standing"] && ($line["places_taken"] !== null); })); }
		function pg_reservation_spots_recount($event, $date, $initial, $taking = 0) {
			$standing = array_filter(S::$lines, function ($line) use ($taking) { return $line["standing"] && ($line["order_item_id"] !== $taking); });
			return max(0, $initial - pg_reservation_spots_held($standing));
		}
		function db_q($sql, $values = array()) {
			if (S::$locked !== 1) { echo "not under the lock: " . $sql; exit; }
			if (strpos($sql, "SELECT number_of_remaining_spots") === 0) { return new R(array_map(function ($n) { return array("number_of_remaining_spots" => $n); }, S::$rows)); }
			if (strpos($sql, "UPDATE order_items") === 0) { S::$lines[(int) $values[1]]["places_taken"] = (int) $values[0]; return true; }
			if (strpos($sql, "DELETE") === 0) { S::$rows = array(); return true; }
			if (preg_match("/VALUES \(.*, \'(\d+)\'\)$/", $sql, $m)) { S::$rows[] = (int) $m[1]; return true; }
			if (preg_match("/number_of_remaining_spots \+ (\d+)/", $sql, $m)) { S::$rows[0] += (int) $m[1]; return true; }
			if (preg_match("/number_of_remaining_spots - (\d+)/", $sql, $m)) { S::$rows[0] = max(0, S::$rows[0] - (int) $m[1]); return true; }
			if (preg_match("/number_of_remaining_spots = \'(\d+)\'/", $sql, $m)) { S::$rows[0] = (int) $m[1]; return true; }
			echo "unknown: " . $sql; exit;
		}
	';

	// The page cache file the write loads is the stub above.
	$functions = str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_sale.php');", 'mysqli_fetch_assoc('), array('', 'mysqli_fetch_assoc_stub('), $functions);
	$file = tempnam(sys_get_temp_dir(), 'pgcover');
	file_put_contents($file, '<?php ' . $stubs . $functions . '
		$returned = array();
		foreach (' . var_export($steps, true) . ' as $step) {
			if ($step[0] === "stand") { S::$lines[$step[1]]["standing"] = $step[2]; continue; }
			if ($step[0] === "refund") { S::$lines[$step[1]]["refunded"] += $step[2]; continue; }
			$returned[] = pg_reservation_spots_write(7, 0, $step[0], $step[1], S::$initial, $had, $step[2]);
		}
		echo json_encode(array("returned" => $returned, "rows" => S::$rows, "taken" => array_map(function ($line) { return $line["places_taken"]; }, S::$lines), "audit" => S::$audit, "locked" => S::$locked));');
	$out = shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$answer = json_decode((string) $out, true);
	pg_assert_true(is_array($answer), 'the run answers: ' . $out);
	pg_assert_same(0, $answer['locked'], 'the lock is let go');

	return $answer;
}

function oversold_place_cover_test_lines(array $lines)
{
	$out = array();

	foreach ($lines as $id => $line) {
		$out[$id] = oversold_place_cover_test_line($id, $line[0], $line[1], $line[2] ?? 0) + array('standing' => $line[3] ?? true);
	}

	return $out;
}

function test_oversold_place_cover_race_cancel_and_restore()
{
	// Two orders took the last place at once; the first is cancelled, then
	// restored, then the second is cancelled.
	$lines = oversold_place_cover_test_lines(array(1 => array(1, null), 2 => array(1, null)));
	$out = oversold_place_cover_test_run($lines, array(), array(
		array('take', 1, 1), array('take', 1, 2),
		array('stand', 1, false), array('give', 1, 1),
		array('stand', 1, true), array('retake', 1, 1),
		array('stand', 2, false), array('give', 1, 2),
	));

	pg_assert_same(array(true, true, false, true, false), $out['returned'], 'neither cancel puts a place on sale, so nobody is mailed');
	pg_assert_same(array(0), $out['rows'], 'the date stays full');
	pg_assert_same(array(1 => 1, 2 => 1), $out['taken'], 'the restored order waited and got the place of the second');
	pg_assert_same(array(array('place_covered', 2, 1, 1), array('place_passed', 1, 1, 2), array('place_covered', 1, 1, 2), array('place_passed', 2, 1, 1)), $out['audit'], 'both orders say where it went');
}

function test_oversold_place_cover_restore_takes_what_is_left()
{
	$lines = oversold_place_cover_test_lines(array(1 => array(1, 1, 0, false), 2 => array(1, 0)));
	$out = oversold_place_cover_test_run($lines, array(0), array(array('give', 1, 1), array('stand', 1, true), array('retake', 1, 1)));

	pg_assert_same(array(1 => 0, 2 => 1), $out['taken'], 'the restored order got none');
	pg_assert_same(array(0), $out['rows']);
}

function test_oversold_place_cover_partial_refund()
{
	// 3 asked and got; one is refunded: the place goes to the other order.
	$lines = oversold_place_cover_test_lines(array(1 => array(3, 3, 1), 2 => array(2, 0)));
	$out = oversold_place_cover_test_run($lines, array(0), array(array('give', 1, 1)), 3);
	pg_assert_same(array(false), $out['returned']);
	pg_assert_same(array(1 => 3, 2 => 1), $out['taken'], 'the refunded line keeps its figure, the other holds one of two');

	// The rest goes on sale: 3 refunded, 2 needed.
	$lines[1]['refunded'] = 3;
	$out = oversold_place_cover_test_run($lines, array(0), array(array('give', 3, 1)), 3);
	pg_assert_same(array(true), $out['returned'], 'one place is on sale');
	pg_assert_same(array(1), $out['rows']);

	// The order's own standing unit keeps the place its refund opened, and
	// its screens say nothing of it.
	$lines = oversold_place_cover_test_lines(array(1 => array(2, 1, 1)));
	$out = oversold_place_cover_test_run($lines, array(0), array(array('give', 1, 1)), 1);
	pg_assert_same(array(false), $out['returned']);
	pg_assert_same(array(1 => 2), $out['taken']);
	pg_assert_same(array(), $out['audit']);
}

function test_oversold_place_cover_several_rows_and_a_bigger_event()
{
	$lines = oversold_place_cover_test_lines(array(1 => array(1, 1, 0, false), 2 => array(1, 0)));
	$out = oversold_place_cover_test_run($lines, array(0, 0), array(array('give', 1, 1)));
	pg_assert_same(array(false), $out['returned'], 'rows merged, nothing on sale');
	pg_assert_same(array(0), $out['rows']);

	// 1 place becomes 4: one goes to the order without one, by no order.
	$lines[1]['standing'] = true;
	$out = oversold_place_cover_test_run($lines, array(0), array(array('give', 3, 0)), 4);
	pg_assert_same(array(true), $out['returned']);
	pg_assert_same(array(2), $out['rows']);
	pg_assert_same(array(array('place_covered', 2, 1, 0)), $out['audit']);

	// Remaining Spots typed by hand covers nobody.
	$out = oversold_place_cover_test_run($lines, array(0), array(array('set', 2, 0)), 4);
	pg_assert_same(array(2), $out['rows']);
	pg_assert_same(array(1 => 1, 2 => 0), $out['taken']);
}

// Each road that gives places back names the line they come from; only an
// event that grew has none.
function test_oversold_place_cover_every_road_names_its_line()
{
	$calls = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = $file->getPathname();

		if (substr($path, -4) !== '.php') {
			continue;
		}

		foreach (explode("\n", (string) file_get_contents($path)) as $source) {
			if ((strpos($source, 'pg_reservation_spots_write(') !== false) && (strpos($source, "'give'") !== false)) {
				$name = basename($path);
				$calls[$name] = (strpos($source, '$had, ') !== false);
			}
		}
	}

	ksort($calls);
	pg_assert_same(array('calendar_event_changed.php' => false, 'ecommerce.php' => true, 'event_ticket_fewer.php' => true, 'event_ticket_move.php' => true, 'event_tickets.php' => true, 'order_delete_places.php' => true), $calls);
}

function test_oversold_place_cover_giving_line()
{
	$line = array('calendar_event_id' => 7, 'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 1, 'separate_reservations' => 1);
	$lines = array(
		array('order_item_id' => 1, 'recurrence_number' => 3, 'quantity' => 0) + $line,
		array('order_item_id' => 2, 'recurrence_number' => 4, 'quantity' => 1) + $line,
		array('order_item_id' => 3, 'recurrence_number' => 3, 'quantity' => 2) + $line,
	);
	pg_assert_same(3, pg_reservation_giving_line($lines, array(7, 3, 2)), 'the first line that opens a place on the date');
	pg_assert_same(2, pg_reservation_giving_line($lines, array(7, 4, 1)));
	pg_assert_same(0, pg_reservation_giving_line($lines, array(8, 3, 1)));
}

function test_oversold_place_cover_order_screen()
{
	$note = function ($action, $places, $order, $number, $item = 5) {
		return array('action' => $action, 'after_json' => json_encode(array('order_item' => $item, 'places' => $places, 'order' => $order, 'order_number' => $number)));
	};
	$rows = array($note('place_passed', 1, 2, '1002'), $note('place_passed', 2, 2, '1002'), $note('place_covered', 1, 9, '1009'), $note('place_covered', 3, 0, ''), $note('place_covered', 1, 3, '1003', 6));
	$texts = pg_order_view_place_notes($rows, array(2));

	pg_assert_same(array('3 went to order <a href="view_order.php?id=2">#1002</a>', '1 came from order #1009', '3 added when the event got more places'), $texts[5], 'summed per order, a link to an order that is there');
	pg_assert_same(array('1 came from order #1003'), $texts[6]);
	pg_assert_same(array(), pg_order_view_place_notes(array(array('action' => 'place_passed', 'after_json' => null)), array()));

	pg_assert_same('Event places: 3 asked, 1 free; tickets issued: 3; 1 came from order #1009', pg_order_view_places_taken_fact('1', 3, '3', 1, array('1 came from order #1009')));
	pg_assert_same('Event places: 1 went to order #1002', pg_order_view_places_taken_fact(null, 1, 1, 1, array('1 went to order #1002')), 'a line whose places are not recorded');
}

function test_oversold_place_cover_cancel_box()
{
	$texts = function (array $facts) {
		$texts = array();
		foreach (pg_order_cancel_effects($facts) as $effect) {
			if (strpos($effect['key'], 'event_') === 0) {
				$texts[] = lang($effect['text']);
			}
		}
		return $texts;
	};
	$covers = array(array('order_number' => '1002', 'places' => 1), array('order_number' => '1003', 'places' => 2));

	pg_assert_same(array('The event places of this order are freed for others.'), $texts(array('event_places' => 1)));
	pg_assert_same(array('Event places of this order go to orders sold without one: #1002 (1), #1003 (2).'), $texts(array('event_places' => 1, 'event_covers' => array('orders' => $covers, 'rest' => 0))));
	pg_assert_same(array('Event places of this order go to orders sold without one: #1002 (1), #1003 (2).', 'Its other event places are freed for others.'),
		$texts(array('event_places' => 1, 'event_covers' => array('orders' => $covers, 'rest' => 2))));
}

function test_oversold_place_cover_size_kept_at_the_sale()
{
	// One ticket of four places that got one.
	pg_assert_same(4, pg_reservation_piece_places(1, 1, 4, 4));
	// Its kind changed after the sale: the size of the sale stays.
	pg_assert_same(4, pg_reservation_piece_places(1, 1, 2, 4));
	// Two tickets of four that got four: the first one returned opens them.
	pg_assert_same(4, pg_reservation_places_to_open(4, 2, 0, 1, 4, 4));
	pg_assert_same(0, pg_reservation_places_to_open(4, 2, 1, 1, 4, 4));
	// Nothing kept: read from the places taken, as before.
	pg_assert_same(1, pg_reservation_piece_places(1, 1, 4, null));
	pg_assert_same(2, pg_reservation_places_to_open(4, 2, 0, 1, 4));
}
