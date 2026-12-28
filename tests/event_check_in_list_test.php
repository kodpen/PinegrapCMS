<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the check-in screen's guest list
 * (includes/fn/event_check_in_list.php): its filters and pages, what a row
 * says, its file, and the date an address asks for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

function event_check_in_list_test_ticket(array $over = array())
{
	return $over + array(
		'id' => '7', 'order_id' => '3', 'order_item_id' => '9', 'unit' => '2', 'product_id' => '4', 'calendar_event_id' => '12', 'recurrence_number' => '4',
		'state' => 'valid', 'used_at' => '0', 'used_by' => '0', 'used_by_name' => null, 'order_number' => '1001', 'order_status' => 'complete',
		'billing_first_name' => 'Dana', 'billing_last_name' => 'O\'Neill', 'guest_name' => 'Dana O\'Neill', 'line_tickets' => '4', 'places' => 4, 'came' => 1,
	);
}

// Who is asked for: a void ticket is no guest of the date and no line of
// "Not checked in", but a search among all of them finds it, so a guest
// whose order was cancelled is told so.
function test_check_in_list_filters()
{
	$pick = pg_check_in_pick_parse('e-12-4');
	$sql = function (array $ask, $series = false) use ($pick) {
		$list = pg_check_in_list_sql($pick, $ask, $series, '');
		pg_assert_same(substr_count($list['sql'], '?'), count($list['params']), 'a value for each mark: ' . json_encode($ask));

		return $list['sql'];
	};

	pg_assert_contains("(t.state <> 'void')", $sql(array()), 'all: without the void ones');
	pg_assert_contains("(t.state = 'valid')", $sql(array('show' => 'not_in')), 'not checked in');
	pg_assert_contains("(t.state = 'used')", $sql(array('show' => 'in')), 'checked in');
	pg_assert_false(strpos($sql(array('q' => 'Dana')), "(t.state <> 'void')") !== false, 'a search among all finds a cancelled guest');
	pg_assert_contains("(t.state = 'valid')", $sql(array('q' => 'Dana', 'show' => 'not_in')), 'a search inside the filter');

	pg_assert_contains("(t.state <> 'void') AND (NOT (c.id IS NOT NULL))", $sql(array('show' => 'not_in'), true), 'a series date: no entry on it');
	pg_assert_contains("(t.state <> 'void') AND (c.id IS NOT NULL)", $sql(array('show' => 'in'), true), 'a series date: entered on it');

	$series = pg_check_in_list_sql($pick, array('show' => 'in', 'q' => 'Dana', 'after' => array('last_name' => 'A', 'first_name' => 'B', 'order_item_id' => 1, 'unit' => 2)), true, '');
	pg_assert_same(array(4, 12, 0), array_slice($series['params'], 0, 3), 'the date\'s entries, the event, the series tickets on date 0');
	pg_assert_same(array('A', 'B', 1, 2), array_slice($series['params'], -4), 'the page\'s start last');

	foreach (array('not_in' => 'not_in', 'in' => 'in', 'all' => 'all', 'x' => 'all') as $value => $show) {
		pg_assert_same($show, pg_check_in_list_show($value), $value);
	}

	pg_assert_same('all', pg_check_in_list_show(array('in')), 'not a word');
}

// Guests checked in between two pages leave "Not checked in": a page
// counted in rows would step over as many who are still outside.
function test_check_in_list_page_starts_after_the_last_ticket()
{
	$ticket = event_check_in_list_test_ticket();
	$place = pg_check_in_list_place($ticket);

	pg_assert_same(array('last_name' => 'O\'Neill', 'first_name' => 'Dana', 'order_item_id' => 9, 'unit' => 2), $place, 'the place of a ticket');
	pg_assert_same('', pg_check_in_list_place(array('billing_last_name' => null, 'billing_first_name' => null) + $ticket)['last_name'], 'an order without a name');

	$list = pg_check_in_list_sql(pg_check_in_pick_parse('p-4'), array('after' => $place), false, '');
	pg_assert_contains("(COALESCE(orders.billing_last_name, ''), COALESCE(orders.billing_first_name, ''), t.order_item_id, t.unit) > (?, ?, ?, ?)", $list['sql'], 'after it');
	pg_assert_contains("ORDER BY COALESCE(orders.billing_last_name, ''), COALESCE(orders.billing_first_name, ''), t.order_item_id, t.unit", $list['sql'], 'in the same order');
	pg_assert_same(1, preg_match('/LIMIT ' . (PG_CHECK_IN_LIST_PAGE + 1) . '$/', $list['sql']), 'one row more than a page, and no OFFSET');
}

// An event that sells several kinds of ticket: the row, the file and the
// answer to a scan say which one it is, as the guest's own ticket does.
function test_check_in_names_the_kind_of_the_ticket()
{
	$tickets = array(
		event_check_in_list_test_ticket(),
		event_check_in_list_test_ticket(array('id' => '8', 'order_item_id' => '10', 'unit' => '1', 'line_tickets' => '1')),
		event_check_in_list_test_ticket(array('id' => '9', 'order_item_id' => '11', 'calendar_event_id' => '13')),
		event_check_in_list_test_ticket(array('id' => '5', 'order_item_id' => '12', 'calendar_event_id' => '0')),
	);
	$named = pg_check_in_kinds_named($tickets, array(12 => true, 13 => false), array(9 => 'Pitch', 10 => ' Town levy ', 11 => 'Tour', 12 => 'Poster'));

	pg_assert_same(array('Pitch', 'Town levy', '', ''), array_column($named, 'kind'), 'only of an event with several');

	pg_assert_contains('Pitch · ', pg_check_in_row_out($named[0])['of'], 'on the list');
	pg_assert_contains('Town levy · ', pg_check_in_row_out($named[1])['of']);
	pg_assert_same(pg_check_in_row_out($tickets[2])['of'], pg_check_in_row_out($named[2])['of'], 'one kind: the row as before');

	$column = array_search(lang('Kind of ticket'), pg_check_in_export_headings(), true);
	pg_assert_true(is_int($column), 'a column of the file');
	pg_assert_same('Town levy', pg_check_in_export_row($named[1])[$column]);
	pg_assert_same('', pg_check_in_export_row($named[2])[$column]);
	pg_assert_same('Town levy', pg_check_in_export_row($named[1], true)[$column + 1], 'a day\'s file begins with the hour');

	pg_assert_contains('Town levy · ', pg_check_in_answer_text('valid', $named[1])['detail'], 'on a scan');
	pg_assert_contains('Town levy · ', pg_check_in_answer_text('used', array('state' => 'used', 'used_at' => '1798115400') + $named[1])['detail']);
	pg_assert_same(pg_check_in_answer_text('valid', $tickets[2]), pg_check_in_answer_text('valid', $named[2]), 'one kind: the answer as before');
}

// What a row says of a guest who came, one whose ticket was passed on, one
// whose order was cancelled and one whose ticket was returned.
function test_check_in_list_row()
{
	$row = pg_check_in_row_out(event_check_in_list_test_ticket());

	pg_assert_same(array(7, 9, 'Dana O\'Neill', 'valid', ''), array($row['id'], $row['line'], $row['name'], $row['state'], $row['pill']), 'a guest to come');
	pg_assert_same(lang(array('string' => '{var:1} of {var:2} checked in', 'vars' => array(1, 4))), $row['came'], 'how many of the reservation came');
	pg_assert_false(strpos($row['of'], 'Booked by') !== false, 'the buyer is the guest');
	pg_assert_same('', pg_check_in_row_out(event_check_in_list_test_ticket(array('places' => 1)))['came'], 'one place: nothing to count');

	$friend = pg_check_in_row_out(event_check_in_list_test_ticket(array('guest_name' => 'Kim Lee')));
	pg_assert_same('Kim Lee', $friend['name'], 'the guest on the ticket');
	pg_assert_contains(lang(array('string' => 'Booked by {var:1}', 'vars' => array('Dana O\'Neill'))), $friend['of'], 'and who booked');

	$used = pg_check_in_row_out(event_check_in_list_test_ticket(array('state' => 'used', 'used_at' => '1798115400', 'used_by_name' => 'door2')));
	pg_assert_same(lang('Checked in'), $used['pill'], 'came');
	pg_assert_contains('door2', $used['note'], 'by whom');
	pg_assert_same('used', $used['state'], 'can be undone');

	$cancelled = pg_check_in_row_out(event_check_in_list_test_ticket(array('state' => 'void', 'order_status' => 'cancelled')));
	pg_assert_same(array(lang('Voided'), lang('Its order was cancelled.')), array($cancelled['pill'], $cancelled['note']), 'a cancelled order');
	$returned = pg_check_in_row_out(event_check_in_list_test_ticket(array('state' => 'void')));
	pg_assert_same(lang('It was returned.'), $returned['note'], 'a refunded ticket');

	pg_assert_same(lang('No name'), pg_check_in_row_out(event_check_in_list_test_ticket(array('guest_name' => '')))['name'], 'nobody named');
}

// The number of a reservation that came is asked of the date for a series.
function test_check_in_list_came_sql()
{
	$one = pg_check_in_came_sql(array(9, 11), pg_check_in_pick_parse('e-12-3'), false);
	pg_assert_same(array(9, 11), $one['params'], 'the lines');
	pg_assert_contains("SUM((t.state = 'used'))", $one['sql'], 'by the tickets\' state');

	$series = pg_check_in_came_sql(array(9, 11), pg_check_in_pick_parse('e-12-3'), true);
	pg_assert_same(array(3, 9, 11), $series['params'], 'the date, the lines');
	pg_assert_contains('event_ticket_checkins', $series['sql'], 'by the date\'s entries');
}

// An empty list does not call a guest who is under another filter unknown.
function test_check_in_list_empty_text()
{
	pg_assert_same(lang('No guest found.'), pg_check_in_list_empty_text('all', 'Dana'), 'nobody at all');
	pg_assert_contains('All', pg_check_in_list_empty_text('not_in', 'Dana'), 'look among all');
	pg_assert_same(4, count(array_unique(array(pg_check_in_list_empty_text('all', ''), pg_check_in_list_empty_text('in', ''), pg_check_in_list_empty_text('not_in', ''), pg_check_in_list_empty_text('not_in', 'x')))), 'each its own words');
}

// The file holds every page, reads the next one after the last ticket, and
// neither a phone nor an e-mail.
function test_check_in_list_file()
{
	$asked = array();
	$read = function ($pick, $ask) use (&$asked) {
		$asked[] = $ask;

		return (count($asked) === 1)
			? array('tickets' => array(event_check_in_list_test_ticket(array('guest_name' => '=1+1'))), 'more' => true)
			: array('tickets' => array(event_check_in_list_test_ticket(array('id' => '8', 'unit' => '3', 'state' => 'used', 'used_at' => '1798115400', 'used_by_name' => 'door2'))), 'more' => false);
	};

	ob_start();
	$printed = pg_check_in_export_print(pg_check_in_pick_parse('e-12-4'), array('show' => 'not_in', 'q' => ''), $read);
	$lines = explode("\r\n", trim(ob_get_clean()));

	pg_assert_same(2, $printed, 'both pages');
	pg_assert_same(3, count($lines), 'under one heading');
	pg_assert_same(count(pg_check_in_export_headings()), count(pg_check_in_export_row(event_check_in_list_test_ticket())), 'a cell for each heading');
	pg_assert_same(array(null, 9, 2), array($asked[0]['after'], $asked[1]['after']['order_item_id'], $asked[1]['after']['unit']), 'the second after the first\'s last');
	pg_assert_same('not_in', $asked[1]['show'], 'the filter kept');
	pg_assert_false(strpos($lines[1], '"=1+1"') !== false, 'a name is no formula');
	pg_assert_contains(pg_csv_export_time(1798115400), $lines[2], 'when');
	pg_assert_contains('door2', $lines[2], 'by whom');
}

// Edit Event of a series links to the date that comes next.
function test_check_in_list_address()
{
	$picks = array(array('value' => 'p-4'), array('value' => 'e-9-0'), array('value' => 'e-12-3'), array('value' => 'e-12-4'));

	pg_assert_same(4, pg_check_in_pick_asked('e-12-4', null, $picks)['recurrence_number'], 'the date asked for');
	pg_assert_same(3, pg_check_in_pick_asked(null, '12', $picks)['recurrence_number'], 'the event\'s first open date');
	pg_assert_same(array(77, 0), array(pg_check_in_pick_asked(null, '77', $picks)['event_id'], pg_check_in_pick_asked(null, '77', $picks)['recurrence_number']), 'its first date when none is open');
	pg_assert_same(null, pg_check_in_pick_asked(null, 'x', $picks), 'no event');
	pg_assert_same(null, pg_check_in_pick_asked(array('e-1-1'), array('1'), $picks), 'no text');
}

// The screen reads the list and its file with the search's rights, and
// checks nobody in on a date that was taken off the calendar.
function test_check_in_list_rights_and_closed_date()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/event_check_in.php');
	$allowed = strpos($screen, "!pg_check_in_pick_allowed(\$pick, \$user, \$event_access)");
	$file = strpos($screen, "if (isset(\$_GET['csv']))");

	pg_assert_true(($allowed !== false) && ($allowed < strpos($screen, "\$request === 'list'")), 'the pick\'s right before the list');
	pg_assert_contains("!pg_check_in_pick_allowed(\$selected, \$user, \$event_access)", substr($screen, $file, 250), 'and before the file');
	pg_assert_true(strpos($screen, 'if ($closed) {', strpos($screen, "\$request === 'scan') ||")) < strpos($screen, 'pg_check_in_run('), 'a closed date is refused before the write');
}
