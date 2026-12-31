<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a returned or refunded line names the event date it reserved:
 * several nights of one product read the same without it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

function return_event_date_test_line($day)
{
	return array('id' => $day, 'name' => 'First dog, one night', 'quantity' => 1, 'returnable' => 1, 'pieces_held' => array(),
		'forms' => 1, 'texts' => array(1 => 'Dog: Rex'), 'tickets' => array(1 => 'valid'), 'event' => 'Kennel <A>: December ' . $day . ', 4:00 PM');
}

function test_return_event_date_on_the_form()
{
	foreach (array(true, false) as $panel) {
		$html = pg_return_pieces_form_html(return_event_date_test_line(30), array(), $panel);

		pg_assert_contains('Kennel &lt;A&gt;: December 30, 4:00 PM', $html, 'the night, escaped');
		pg_assert_contains('Dog: Rex', $html, 'the answers stay');
	}

	pg_assert_contains('December 30', pg_return_pieces_form_html(array('id' => 7, 'returnable' => 1, 'event' => 'Kennel: December 30'), array(), true), 'a line without a ticket or a form');
	pg_assert_contains('December 30', pg_return_pieces_form_html(array('forms' => 2, 'returnable' => 0) + return_event_date_test_line(30), array(), true), 'a line with nothing left');
}

function test_return_event_date_in_the_list_and_the_mail()
{
	$told = pg_return_pieces_told(return_event_date_test_line(31) + array('pieces' => array(1)));

	pg_assert_same('Kennel <A>: December 31, 4:00 PM', $told[0]);
	pg_assert_contains('Dog: Rex', $told[1]);
	pg_assert_same(array('Kennel: May 1'), pg_return_pieces_told(array('event' => 'Kennel: May 1')));
	pg_assert_contains('December 31', pg_return_line_html(return_event_date_test_line(31)));
	pg_assert_same(array(), pg_return_pieces_told(array('event' => '')), 'no event: as before');
}

// Two nights of one stay came back in one return, and the customer read two equal lines.
function test_return_event_date_on_the_customers_order()
{
	$shown = pg_return_present(array('id' => 4, 'status' => 'refunded', 'requested_at' => 0, 'reason' => '', 'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'customer_note' => '', 'decision_note' => '', 'items' => array(
		array('name' => 'One night', 'quantity' => 1, 'pieces' => array(1)) + return_event_date_test_line(30),
		array('name' => 'One night', 'quantity' => 1, 'pieces' => array(1)) + return_event_date_test_line(31),
	)), true, null);

	pg_assert_contains('December 30', implode(' ', pg_return_pieces_told($shown['lines'][0])));
	pg_assert_contains('December 31', implode(' ', pg_return_pieces_told($shown['lines'][1])));
}

// The date is read for every screen that reads the tickets, and once more in
// the language the mail is written in.
function test_return_event_date_is_read()
{
	pg_assert_contains('pg_return_event_lines($lines)', pg_test_function_source('pg_return_tickets_lines'));
	pg_assert_contains('pg_return_event_lines($lines)', pg_test_function_source('pg_return_mail_lines'));
	pg_assert_contains("'order_item_id' => 0", pg_test_function_source('pg_return_mail_context'));
}

function test_return_event_date_in_the_refund_box()
{
	$events = array(5 => 'Kennel: December 30', 7 => 'Kennel: December 31');
	$lines = array(array('id' => 5), array('id' => 7), array('id' => -1));

	pg_assert_same(array('Kennel: December 30', 'Kennel: December 31', ''), array_column(erp_order_refund_lines_events($lines, $events), 'event'), 'the order\'s own lines');

	$invoice = array(array('id' => 91), array('id' => 92), array('id' => 93));
	pg_assert_same(array('Kennel: December 30', 'Kennel: December 31', ''), array_column(erp_order_refund_lines_events($invoice, $events, array(91 => 5, 92 => 7, 93 => -1)), 'event'), 'an invoice\'s lines stand for the order\'s');
	pg_assert_same(array('', '', ''), array_column(erp_order_refund_lines_events($invoice, $events, array()), 'event'), 'an invoice that does not line up names none');

	$dialog = pg_test_function_source('erp_order_refund_table_html');
	pg_assert_contains("h((string) \$refund_line['event'])", $dialog);
}

// An invoice made from the order names the event in the line's description.
function test_return_event_date_is_named_once_in_the_refund_box()
{
	$event = 'Kennel: December 30, 2026, Room 1';
	$cases = array(
		array('Night - ' . $event, '', 'the invoice\'s own words'),
		array($event . ' (Rex)', '', 'words with more behind them'),
		array('Night - Kennel: December 29, 2026, Room 1', $event, 'the event was moved after the invoice'),
		array('Night - ' . $event . '2', $event, 'another room whose name begins alike'),
		array('Night', $event, 'a description typed by hand'),
		array('Night - Kennel: 30 Aralık 2026, Room 1', $event, 'another language'),
		array('Night - Kennel: December 30, 2026', $event, 'the place was left out of a long line'),
	);

	foreach ($cases as $case) {
		$lines = erp_order_refund_lines_events(array(array('id' => 91, 'description' => $case[0])), array(5 => $event), array(91 => 5));
		pg_assert_same($case[1], $lines[0]['event'], $case[2]);
	}

	$lines = erp_order_refund_lines_events(array(array('id' => 5, 'description' => 'Night')), array(5 => $event));
	pg_assert_same($event, $lines[0]['event'], 'an order without an invoice');
}

// The buyer's own sheet of the order names the night under each line, in both
// of its tables.
function test_return_event_date_on_the_order_summary()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/order_invoice_print.php');

	pg_assert_contains('oi.calendar_event_id, oi.recurrence_number', $source);
	pg_assert_same(2, substr_count($source, '<?= $line_event($it) ?>'), 'the charged lines and the later ones');
	pg_assert_contains('pg_calendar_event_order_line(', $source);
}

// On the withdrawal page the buyer ticks one night of several.
function test_return_event_date_on_a_withdrawal()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

	pg_assert_same('First dog, one night - Kennel: December 30', pg_withdrawal_line_name('First dog, one night', 'Kennel: December 30'));
	pg_assert_same('Mug', pg_withdrawal_line_name('Mug', ''), 'a line without a date as before');
	pg_assert_contains('pg_return_event_lines(', pg_test_function_source('pg_withdrawal_line_names'));
}

// The assistant is told which night a line is, and the card names it to the
// person who presses: a chosen line is an id there, nothing they can check.
function test_return_event_date_on_the_assistants_return()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_open.php');
	$now = substr($source, strpos($source, 'function ws_return_open_now('));
	$card = substr($source, strpos($source, 'function ws_return_open_lines_text('), strpos($source, 'function ws_return_open_now(') - strpos($source, 'function ws_return_open_lines_text('));

	pg_assert_contains("pg_withdrawal_line_name(\$line['name'], \$line['event'] ?? '')", $now);
	pg_assert_contains('pg_withdrawal_line_names(array_keys($quantities))', $card);
}
