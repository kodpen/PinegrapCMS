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

function test_reserved_line_name_says_the_event_and_its_date()
{
	$items = checkout_reserved_events_test_items();

	pg_assert_same('ENTRY-A - Adult - Entry 10:00, Saturday 6 February 2027 10:00 - 10:30', pg_reserved_line_name('ENTRY-A - Adult', $items[0]['calendar_event']));
	pg_assert_same('ENTRY-A - Adult', pg_reserved_line_name('ENTRY-A - Adult', false), 'an event that was deleted');
}

// The cart's upkeep of reserved lines, run on lines of one product: each
// line that goes, or is lowered, is told with its own event and date.
function test_reserved_events_a_cart_notice_names_its_date()
{
	// The other files it loads hold what is stood in for below.
	$check = preg_replace('/^\s*require_once\((?!.*checkout_reserved_events).*$/m', '', pg_test_function_source('check_reservations'));

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('CALENDARS', true);
mysqli_report(MYSQLI_REPORT_OFF);
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function h($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function pg_tr_data_text($text) { return $text; }
function pg_cart_notice_product_name($short_description, $name) { return $short_description; }
function pg_cart_checks_wait() { return false; }
function pg_order_item_active_sql() { return ''; }
function pg_event_ticket_only_cart_check() {}
function pg_event_ticket_kinds_prime() {}
function pg_event_ticket_kinds() { return array(); }
function pg_event_ticket_kind() { return array('places' => 1); }
function pg_event_sale_closed_for_line($event) { return $event['id'] === 2; }
function pg_event_sale_closed_text() { return 'Closed.'; }
function pg_stock_notify_event_date($event, $number) { return $number; }
function pg_event_kind_left() { return null; }
function pg_event_kind_take($taken, $pieces, $key, $kind, $quantity, $spots) { return ($key === '4:0') ? 0 : min($quantity, $spots); }
function pg_event_kind_lines_alone($standing) { return array(6); }
function pg_pfu_quantity_lowered() {}
function pg_calendar_reserved_date_gone($event, $number) { return (int) $number === 3; }
function remove_order_item() {}
function get_calendar_event($id, $number)
{
	return ((int) $id === 9) ? false : array('id' => (int) $id, 'name' => 'Lunch <' . $id . '>', 'date_and_time_range' => 'Day ' . $id . '.' . $number, 'published' => 1, 'reservations' => 1,
		'total_recurrence_number' => 0, 'separate_reservations' => 0, 'end_date_and_time' => '2090-01-01 10:00', 'limit_reservations' => ($id > 2) ? 1 : 0,
		'number_of_remaining_spots' => ($id === '3') ? 0 : 2, 'no_remaining_spots_message' => '');
}
function pg_calendar_event_reserved($id, $number) { return get_calendar_event($id, $number); }
$lines = array(array(1, '1', 3, 1), array(2, '2', 0, 1), array(3, '3', 0, 1), array(4, '4', 0, 1), array(5, '5', 0, 7), array(6, '6', 0, 1), array(7, '9', 0, 1));
$rows = array_map(function ($line) {
	return array('id' => $line[0], 'calendar_event_id' => $line[1], 'recurrence_number' => $line[2], 'quantity' => $line[3], 'product_id' => '1', 'product_enabled' => 1,
		'name' => 'L1', 'short_description' => 'Veggie', 'ship_to_id' => '', 'ship_to_complete' => 0);
}, $lines);
function db_q($sql) { global $rows, $next; $next = (strpos($sql, 'LEFT JOIN products') !== false) ? $rows : array(); return true; }
function next_row($result) { global $next; return array_shift($next); }
class told { public $all = array(); function add_notice($text) { $this->all[] = $text; } }
PHP
		. "\n" . str_replace('mysqli_fetch_assoc(', 'next_row(', $check) . "\n"
		. "\$told = new told();\ncheck_reservations(\$told);\necho json_encode(\$told->all);");

	if ($run === null) {
		return;
	}

	$names = array('Veggie - Lunch &lt;1&gt;, Day 1.3 has been', 'Veggie - Lunch &lt;2&gt;, Day 2.0 has been', 'Veggie - Lunch &lt;3&gt;, Day 3.0 has been',
		'Veggie - Lunch &lt;4&gt;, Day 4.0 has been', 'Veggie - Lunch &lt;5&gt;, Day 5.0 is limited', 'Veggie has been', 'Veggie - Lunch &lt;6&gt;, Day 6.0 has been');
	pg_assert_same(count($names), is_array($run) ? count($run) : $run, 'a notice for each line');

	foreach ($names as $i => $name) {
		pg_assert_contains('sorry, ' . $name, (string) ($run[$i] ?? ''));
	}
}
