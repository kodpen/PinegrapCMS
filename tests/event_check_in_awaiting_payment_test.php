<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the door's mark of a ticket whose order still awaits its payment
 * (pg_check_in_awaiting_payment()): the list, the answer to a code, the
 * list's file and the API's ticket.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

// A ticket of an order placed with a bank transfer that has not arrived.
function check_in_awaiting_test_ticket(array $over = array())
{
	return $over + array(
		'id' => '7', 'order_id' => '3', 'order_item_id' => '9', 'unit' => '1', 'product_id' => '4', 'calendar_event_id' => '12', 'recurrence_number' => '4',
		'state' => 'valid', 'used_at' => '0', 'used_by' => '0', 'used_by_name' => null, 'order_number' => '1001', 'order_status' => 'complete',
		'billing_first_name' => 'Dana', 'billing_last_name' => 'O\'Neill', 'guest_name' => 'Dana O\'Neill', 'line_tickets' => '1', 'places' => 1, 'came' => 0,
		'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0', 'order_date' => (string) time(), 'type' => 'online', 'total' => '4500',
		'gift_card_short' => '0',
	);
}

function test_check_in_awaiting_payment_reads_the_order()
{
	$cases = array(
		'a transfer on its way'            => array(true, array()),
		'checked in all the same'          => array(true, array('state' => 'used')),
		'an exported order'                => array(true, array('order_status' => 'exported')),
		'a ticket passed on'               => array(true, array('guest_name' => 'Kim Lee')),
		'a service that holds the payment' => array(true, array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_123')),
		'the gift cards left a part open'  => array(true, array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => '1763650000', 'gift_card_short' => '300')),
		'the payment was recorded'         => array(false, array('paid_at' => '1763650000')),
		'nothing to pay'                   => array(false, array('total' => '0')),
		'a cancelled order'                => array(null, array('state' => 'void', 'order_status' => 'cancelled')),
		'a returned ticket'                => array(null, array('state' => 'void')),
		'an order that is gone'            => array(null, array('paid_at' => null, 'order_status' => null, 'total' => null)),
	);

	foreach ($cases as $label => $case) {
		pg_assert_same($case[0], pg_check_in_awaiting_payment(check_in_awaiting_test_ticket($case[1])), $label);
	}

	$unread = check_in_awaiting_test_ticket();
	unset($unread['paid_at']);
	pg_assert_same(null, pg_check_in_awaiting_payment($unread), 'a payment nobody read is not told');
}

// The mark stands beside the guest and changes nothing else of the row.
function test_check_in_awaiting_payment_marks_the_row_and_the_file()
{
	$awaits = check_in_awaiting_test_ticket();
	$paid = check_in_awaiting_test_ticket(array('paid_at' => '1763650000'));
	$row = pg_check_in_row_out($awaits);
	$paid_row = pg_check_in_row_out($paid);

	pg_assert_same(lang('Awaiting Payment'), $row['awaiting'], 'marked');
	pg_assert_same('', $paid_row['awaiting'], 'a paid order has no mark');
	unset($row['awaiting'], $paid_row['awaiting']);
	pg_assert_same($paid_row, $row, 'nothing else differs');

	$void = pg_check_in_row_out(check_in_awaiting_test_ticket(array('state' => 'void', 'order_status' => 'cancelled')));
	pg_assert_same(array(lang('Voided'), ''), array($void['pill'], $void['awaiting']), 'a cancelled order says Voided alone');

	$column = array_search(lang('Payment'), pg_check_in_export_headings(), true);
	pg_assert_true($column !== false, 'a column of the file');
	pg_assert_same(lang('Awaiting Payment'), pg_check_in_export_row($awaits)[$column], 'its cell');
	pg_assert_same('', pg_check_in_export_row($paid)[$column], 'a paid order\'s is empty');
}

function test_check_in_awaiting_payment_in_the_answer()
{
	$awaits = check_in_awaiting_test_ticket();
	$paid = check_in_awaiting_test_ticket(array('paid_at' => '1763650000'));

	foreach (array('valid', 'used', 'other') as $answer) {
		$text = pg_check_in_answer_text($answer, $awaits);
		$paid_text = pg_check_in_answer_text($answer, $paid);
		pg_assert_same(lang('Awaiting Payment'), $text['awaiting'], $answer);
		pg_assert_same('', $paid_text['awaiting'], $answer . ', paid');
		unset($text['awaiting'], $paid_text['awaiting']);
		pg_assert_same($paid_text, $text, $answer . ': the same words and tone');
	}

	pg_assert_same('valid', pg_check_in_answer($awaits, pg_check_in_pick_parse('e-12-4'), true), 'the ticket is let in as before');
}

// Read with the page of tickets, never by a query of its own.
function test_check_in_awaiting_payment_columns()
{
	$list = pg_check_in_list_sql(pg_check_in_pick_parse('e-12-4'), array(), false, '')['sql'];

	foreach (array('payment_method', 'transaction_id', 'paid_at', 'order_date', 'type', 'total') as $column) {
		pg_assert_contains('orders.' . $column, $list, $column);
	}

	pg_assert_contains('orders.gift_card_short', pg_check_in_payment_columns_sql(true), 'the gift cards\' open part');
	pg_assert_contains('0 AS gift_card_short', pg_check_in_payment_columns_sql(false), 'on a site without the column');
}

// null is never "paid": it says that the payment is not told.
function test_check_in_awaiting_payment_in_the_api()
{
	$row = check_in_awaiting_test_ticket(array('status' => 'complete', 'voided_at' => '0', 'created_at' => '1763600000'));
	unset($row['order_status']);

	pg_assert_same(true, api_event_ticket_present($row)['order_awaiting_payment'], 'awaited');
	pg_assert_same(false, api_event_ticket_present(array('paid_at' => '1763650000') + $row)['order_awaiting_payment'], 'recorded');
	pg_assert_same(null, api_event_ticket_present(array('state' => 'void') + $row)['order_awaiting_payment'], 'a void ticket');
	pg_assert_same(null, api_event_ticket_present(array('paid_at' => null, 'status' => null) + $row)['order_awaiting_payment'], 'no order');
	pg_assert_same('boolean?', api_event_ticket_schema()['order_awaiting_payment'], 'declared');
}
