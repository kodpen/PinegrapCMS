<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses that open a paper without a sign-in once the
 * person is erased (includes/fn/privacy_public_addresses.php): each stops
 * working, and one made later by the staff works.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

function test_privacy_order_erased()
{
	$token = pg_privacy_person_token('defne@example.test', 'k');

	pg_assert_true(pg_privacy_order_erased(array('billing_email_address' => $token, 'billing_first_name' => 'x')), 'by the address');
	pg_assert_true(pg_privacy_order_erased(array('billing_email_address' => '', 'billing_first_name' => lang('Deleted customer'))), 'an order that never had one, by the name');
	pg_assert_false(pg_privacy_order_erased(array('billing_email_address' => 'defne@example.test', 'billing_first_name' => 'Deleted customer')), 'an address in use');
	pg_assert_false(pg_privacy_order_erased(array('billing_email_address' => '', 'billing_first_name' => 'Defne')), 'a buyer without an address');
	pg_assert_false(pg_privacy_order_erased(array()), 'nothing read');
}

// The link of a line's proof and of an order's tickets: the one sent before
// closes with the erasure, one made after it opens.
function test_privacy_public_addresses_of_an_order()
{
	$line = array('id' => 4, 'order_id' => 9, 'order_status' => 'complete', 'reference_code' => 'AB', 'billing_email_address' => 'defne@example.test', 'billing_first_name' => 'Defne');
	$erased = array('billing_email_address' => pg_privacy_person_token('defne@example.test', 'k'), 'billing_first_name' => 'Deleted customer') + $line;
	$before = pg_order_proof_link_token($line, 'key');
	$after = pg_order_proof_link_token($erased, 'key');

	pg_assert_same(hash_hmac('sha256', "order-line-proof\n9\n4\nAB", 'key'), $before, 'links already sent keep working');
	pg_assert_true(pg_order_proof_link_opens($line, $before, 'key'), 'open while the person is not erased');
	pg_assert_false(pg_order_proof_link_opens($erased, $before, 'key'), 'closed by the erasure');
	pg_assert_true(pg_order_proof_link_opens($erased, $after, 'key'), 'a link the staff makes later');

	$before = pg_event_tickets_link_token(9, 'key');
	pg_assert_same(hash_hmac('sha256', 'event-tickets:9', 'key'), $before, 'links already sent keep working');
	pg_assert_false(pg_event_tickets_link_token_valid(9, $before, 'key', true), 'closed by the erasure');
	pg_assert_true(pg_event_tickets_link_token_valid(9, pg_event_tickets_link_token(9, 'key', true), 'key', true), 'a link made later');

	// Both readers of a line's link know the order's bill, and so does the
	// page of the tickets.
	foreach (array('order_proofs.php', 'order_proofs_buyer.php', 'event_tickets_page.php') as $file) {
		pg_assert_contains('billing_email_address', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}

// Counted in the dry run by what is found, and taken back by the functions
// the panel's own buttons use.
function test_privacy_public_addresses_closed()
{
	$open = array('invoices' => array(3, 4), 'quotes' => array(7 => 2), 'cart_quotes' => array(), 'approvals' => array(1), 'tickets' => array(9), 'proofs' => array(4, 5));

	pg_assert_same(7, pg_privacy_public_addresses_close($open, false), 'every address once');
	pg_assert_same(0, pg_privacy_public_addresses_close(array(), true), 'nobody, as a retention rule runs it');

	$close = pg_test_function_source('pg_privacy_public_addresses_close');
	pg_assert_contains('erp_invoice_public_link_revoke($id)', $close, 'an invoice as "Take the address back"');
	pg_assert_contains('erp_quote_link_drop($quote_id, $id)', $close, 'every link of a quote, a used one too');

	$page = pg_test_function_source('pg_event_tickets_page_find');
	pg_assert_contains('pg_privacy_order_erased($order)', $page, 'the page of the tickets asks');
}

// What was paid for stays: the ticket's code still opens the door, once,
// and the door shows the ticket without the person's name.
function test_privacy_erased_ticket_still_admits()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

	$tables = pg_privacy_erase_tables();

	foreach ($tables as $key => $spec) {
		pg_assert_false(in_array($spec['table'] ?? $key, array('event_tickets', 'event_ticket_checkins'), true), $key . ': a ticket is not touched');

		if (($spec['table'] ?? $key) === 'order_items') {
			pg_assert_same(array('add_watcher' => ''), $spec['fields'], $key . ': a line loses its watcher alone');
		}
	}

	pg_assert_same(array(), array_intersect(array('status', 'order_number', 'currency_code'), array_keys($tables['orders']['fields'])), 'nor is the order\'s state');

	// The code comes from the line, the unit and the ticket's own salt.
	$code = pg_event_ticket_code(41, 1, 'salt', 'key');
	$ticket = array('id' => 5, 'order_id' => 9, 'order_item_id' => 41, 'unit' => 1, 'product_id' => 3, 'calendar_event_id' => 0, 'recurrence_number' => 0, 'state' => 'valid', 'used_at' => 0, 'used_by' => 0,
		'code_hash' => pg_event_ticket_code_hash($code), 'order_status' => 'complete', 'order_number' => 1009, 'billing_first_name' => 'Defne', 'billing_last_name' => 'Örnek', 'billing_country' => 'TR');

	foreach ($tables['orders']['fields'] as $column => $value) {
		$ticket[$column] = ($value === '{name}') ? 'Deleted customer' : $value;
	}

	$find = function () use (&$ticket, $code) {
		return ($ticket['code_hash'] === pg_event_ticket_code_hash(strtolower($code))) ? $ticket : null;
	};
	$write = function () use (&$ticket) {
		$changed = ($ticket['state'] === 'valid') ? 1 : 0;
		$ticket['state'] = 'used';

		return $changed;
	};
	$scan = function () use ($find, $write) {
		return pg_check_in_run($find, array('kind' => 'product', 'product_id' => 3, 'event_id' => 0, 'recurrence_number' => 0), array('id' => 7, 'role' => 1), function () {
			return true;
		}, $write);
	};

	$first = $scan();
	pg_assert_same('valid', $first['answer'], 'admitted');
	pg_assert_same('Deleted customer', pg_check_in_guest_name(array(), $first['ticket']), 'without the person\'s name');
	pg_assert_same('used', $scan()['answer'], 'once');

	// A new link does not open the door for the old one.
	$old = pg_event_tickets_link_token(9, 'key');
	$new = pg_event_tickets_link_token(9, 'key', true);
	pg_assert_true(pg_event_tickets_link_token_valid(9, $new, 'key', true), 'the new link opens');
	pg_assert_false(pg_event_tickets_link_token_valid(9, $old, 'key', true), 'the old one stays closed');
}

// Before "Erase" the screen names what stops opening and is still to come.
function test_privacy_coming_card()
{
	$rows = array(
		array('text' => 'Spring concert, 4 May', 'count' => 2, 'url' => 'edit_calendar_event.php?id=3', 'kind' => 'tickets'),
		array('text' => '#12', 'count' => 1, 'url' => '', 'kind' => 'cart_quotes'),
	);
	$html = pg_privacy_coming_card($rows, false);

	pg_assert_contains('Spring concert, 4 May', $html);
	pg_assert_contains('edit_calendar_event.php?id=3', $html);
	pg_assert_contains(h(pg_privacy_coming_words()), $html, 'the right to enter stays, nothing is mailed');
	pg_assert_same('', pg_privacy_coming_card(array(), false), 'nothing to come, no card');

	// Each says what happens to it: tickets admit, subscriptions end; the
	// bookings that are cancelled have a card of their own.
	$html = pg_privacy_coming_card(array(array('text' => 'Coffee club', 'count' => 1, 'url' => 'view_subscriptions.php?id=4', 'kind' => 'subscriptions'), $rows[0]), false);
	pg_assert_contains(h(lang('Subscription: it ends')), $html);
	pg_assert_contains(h(lang('Tickets: they still admit, their link closes')), $html);
	pg_assert_contains("status <> 'ended'", pg_test_function_source('pg_privacy_coming'), 'one that ended already is not to come');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');
	pg_assert_contains('Coming bookings that will be cancelled', pg_test_function_source('pg_privacy_erase_bookings_card'));
	pg_assert_contains("\$result['coming'] = pg_privacy_coming(", pg_test_function_source('pg_privacy_erase'), 'read with the dry run');
	pg_assert_contains('pg_privacy_coming_card(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/privacy_erase.php'), 'the erasure screen');
	pg_assert_contains("\$gathered['coming']", pg_test_function_source('_pg_privacy_request_gather_notes'), 'and before "Erase and send"');
}

// An order whose goods have not left loses the address they go to: it is
// named before the erasure, with the units still to send.
function test_privacy_coming_orders()
{
	$units = array(
		9 => array(1 => array('to_send' => 2), 2 => array('to_send' => 1)),
		10 => array(3 => array('to_send' => 0)),
		11 => array(4 => array('to_send' => 1), 5 => array('to_send' => 3)),
	);
	$rows = pg_privacy_coming_orders_of(array(9 => 1002, 10 => 1003, 11 => 1004), array(9 => array(1), 10 => array(3), 11 => array(4, 5)), $units);

	pg_assert_same(array(
		array('kind' => 'orders', 'text' => '#1002', 'count' => 2, 'url' => 'view_order.php?id=9'),
		array('kind' => 'orders', 'text' => '#1004', 'count' => 4, 'url' => 'view_order.php?id=11'),
	), $rows, 'a line without a delivery does not count, nor an order that was sent');
	pg_assert_contains(h(lang('Order not sent yet: its name and delivery address go, so send it or refund it first')), pg_privacy_coming_card($rows, false), 'and what to do first');
	pg_assert_contains('pg_privacy_coming_orders($scope, $now)', pg_test_function_source('pg_privacy_coming'), 'asked with the rest');
}

// Goods sold at the counter go to no address, so they are counted by the
// lines that wait for their hand-over.
function test_privacy_goods_to_hand_over_are_still_to_come()
{
	$rows = pg_privacy_coming_orders_of(array(12 => 1005, 13 => 1006), array(12 => array(6), 13 => array(8)), array(12 => array(6 => array('to_send' => 2), 7 => array('to_send' => 1)), 13 => array(8 => array('to_send' => 0))), 'counter_goods');

	pg_assert_same(array(array('kind' => 'counter_goods', 'text' => '#1005', 'count' => 2, 'url' => 'view_order.php?id=12')), $rows, 'not a sale handed over');
	pg_assert_contains(h(lang('Goods sold at the counter and not handed over yet: afterwards nobody can tell whose they are, so hand them over or refund them first')), pg_privacy_coming_card($rows, false), 'and what to do first');

	$source = pg_test_function_source('pg_privacy_coming_orders');
	pg_assert_contains('pg_counter_line_waits_sql()', $source, 'the lines View Order offers to hand over');
	pg_assert_contains("\$units, 'counter_goods')", $source);
}
