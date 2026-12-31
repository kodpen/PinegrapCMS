<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for staff's return of a line without a delivery
 * (includes/fn/return_tickets.php): which lines are returnable, their place
 * on the staff form, how a ticket is named, what an unpaid order offers and
 * how the API chooses them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/function_text.php';
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

// An order line, as pg_return_order_lines() gives it.
function returns_without_delivery_test_line($extra = array())
{
	return $extra + array('id' => 7, 'ship_to_id' => 0, 'name' => 'Concert', 'code' => 'concert', 'quantity' => 3, 'held' => 0,
		'returnable' => 3, 'forms' => 0, 'texts' => array(), 'pieces_held' => array());
}

// Three tickets, the second checked in, the third void.
function returns_without_delivery_test_tickets()
{
	return array(1 => 'valid', 2 => 'used', 3 => 'void');
}

function test_returns_without_delivery_which_lines()
{
	$service = array('shippable' => '0', 'selection_type' => 'quantity');

	pg_assert_true(pg_return_undelivered_line(array('gives_tickets' => '1') + $service, true), 'a ticket');
	pg_assert_true(pg_return_undelivered_line(array('gives_tickets' => '1') + $service, false), 'a ticket of a shop without shipping');
	pg_assert_true(pg_return_undelivered_line(array('calendar_event_id' => '4', 'reservations' => '1') + $service, true), 'a reservation of an event');
	pg_assert_false(pg_return_undelivered_line($service, true), 'a service or a download');
	pg_assert_true(pg_return_undelivered_line($service, false), 'goods of a shop without shipping');
	pg_assert_false(pg_return_undelivered_line(array('selection_type' => 'donation') + $service, false), 'a donation');
	pg_assert_true(pg_return_undelivered_line(array('shippable' => '1'), true), 'goods');
}

// The lines without a delivery stand after the deliveries, which keep their
// numbers, under a name of their own and without a timing rule.
function test_returns_without_delivery_on_the_staff_form()
{
	$state = pg_return_undelivered_state();
	$parcel = array('ship_to' => array('id' => 5, 'name' => '', 'ship_to_name' => ''), 'parcels' => array(), 'goods_left' => true, 'window' => null);
	$lines = array(returns_without_delivery_test_line(), returns_without_delivery_test_line(array('id' => 8, 'ship_to_id' => 5)));

	$deliveries = pg_return_staff_deliveries($lines, array(0 => $state, 5 => $parcel), '2026-12-24');

	pg_assert_same(array(5, 0), array_keys($deliveries));
	pg_assert_same(lang(array('string' => 'Delivery {var:1}', 'vars' => array(1))), $deliveries[5]['label']);
	pg_assert_same(lang('Not sent to an address'), $deliveries[0]['label']);
	pg_assert_same('', $deliveries[0]['breach']);
	pg_assert_same(null, $deliveries[0]['timing']);
	pg_assert_true(empty($state['counter']), 'no counter sale');
}

function test_returns_without_delivery_received_at_once()
{
	pg_assert_true(pg_return_received_at_once(pg_return_undelivered_state()));
	pg_assert_true(pg_return_received_at_once(pg_return_counter_state('2026-12-24')));
	pg_assert_false(pg_return_received_at_once(array('goods_left' => true, 'window' => null)));
	pg_assert_false(pg_return_received_at_once(null));
}

function test_returns_without_delivery_tickets_are_pieces()
{
	$line = pg_return_tickets_line(returns_without_delivery_test_line(), returns_without_delivery_test_tickets(), array());

	pg_assert_same(3, $line['forms']);
	pg_assert_same(array(1, 2), pg_return_pieces_open($line), 'a void ticket cannot be named');
	pg_assert_same(array(2), pg_return_pieces_open(pg_return_tickets_line(returns_without_delivery_test_line(), returns_without_delivery_test_tickets(), array(1))), 'nor one another return holds');

	pg_assert_contains(lang('Checked in'), pg_return_piece_label($line, 2));
	pg_assert_contains(lang('Voided'), pg_return_piece_label($line, 3));
	pg_assert_same(lang(array('string' => 'Ticket {var:1}', 'vars' => array(1))), pg_return_piece_label($line, 1));

	$html = pg_return_pieces_form_html($line, array(2), true);

	pg_assert_contains('name="piece_7_1"', $html);
	pg_assert_contains('name="piece_7_2"', $html);
	pg_assert_false(strpos($html, 'name="piece_7_3"') !== false, 'no box for a void ticket');

	// A line without tickets stays as it was.
	pg_assert_same(returns_without_delivery_test_line(), pg_return_tickets_line(returns_without_delivery_test_line(), array(), array()));
}

// The one form a line's tickets share is still told, beside the tickets.
function test_returns_without_delivery_a_shared_form_is_kept()
{
	$line = pg_return_tickets_line(returns_without_delivery_test_line(array('forms' => 1, 'texts' => array(1 => 'Table: 4'))), returns_without_delivery_test_tickets(), array());

	pg_assert_same(array('Table: 4', pg_return_piece_label($line, 2)), pg_return_pieces_told($line + array('pieces' => array(2))));
	pg_assert_false(strpos(pg_return_piece_label($line, 1), 'Table') !== false);
	pg_assert_contains('Table: 4', pg_return_pieces_form_html($line, array(), true));

	// Forms of their own stay with their tickets.
	$own = pg_return_tickets_line(returns_without_delivery_test_line(array('forms' => 3, 'texts' => array(1 => 'Name: Ada'))), returns_without_delivery_test_tickets(), array());
	pg_assert_contains('Name: Ada', pg_return_piece_label($own, 1));
}

// One ticket is named without being asked for.
function test_returns_without_delivery_a_single_ticket()
{
	$line = pg_return_tickets_line(returns_without_delivery_test_line(array('quantity' => 1, 'returnable' => 1)), array(1 => 'used'), array());
	$checked = pg_return_pieces_check(array('ok' => true, 'error' => '', 'lines' => array(7 => 1)), array(7 => $line), array(7 => array(1)), false);

	pg_assert_same('', $checked['error']);
	pg_assert_same(array(1), $checked['pieces'][7]);
	pg_assert_contains(lang('Checked in'), pg_return_pieces_form_html($line, array(), true), 'staff see it was used');
	pg_assert_false(strpos(pg_return_pieces_form_html($line, array(), true), '<input') !== false, 'nothing to choose');
}

function test_returns_without_delivery_checks()
{
	$check = pg_test_function_source('pg_return_create_check');

	pg_assert_contains('pg_return_customer_rules($result[\'source\'], $options)', $check);
	pg_assert_contains('pg_return_received_at_once($state)', $check);
	pg_assert_contains("'order_unpaid'", $check, 'an order that is not paid');
	pg_assert_contains('pg_return_staff_lines($order_id, $ship_to_id, $result[\'withdrawal_id\'])', $check);
	pg_assert_contains('pg_return_staff_lines($order_id, $ship_to_id, $checked[\'withdrawal_id\'])', pg_test_function_source('pg_return_create'));
	pg_assert_contains('pg_return_order_lines($order_id)', pg_test_function_source('pg_return_customer_view'), 'the customer sees the lines they saw');
	pg_assert_same('order', pg_return_staff_refusal('order_unpaid', 'x')['to']);
}

function test_returns_without_delivery_notice()
{
	pg_assert_same(lang('The return was recorded and marked as received. Give the money back next.'),
		pg_return_staff_notice(array('repeat' => false, 'counter' => true, 'undelivered' => true, 'mailed' => null)));
}

// Tickets that were sent to no address are with the customer: closing their
// return asks nobody where its goods are.
function test_returns_without_delivery_tickets_alone()
{
	$ticket = returns_without_delivery_test_line(array('tickets' => array(1 => 'valid')));
	$goods = returns_without_delivery_test_line(array('id' => 8));
	$state = pg_return_undelivered_state();

	pg_assert_true(pg_return_tickets_alone($state, array($ticket, $ticket)));
	pg_assert_true(pg_return_tickets_alone(pg_return_counter_state(''), array($ticket)), 'sold at the counter');
	pg_assert_false(pg_return_tickets_alone($state, array($ticket, $goods)), 'goods handed over beside the ticket');
	pg_assert_false(pg_return_tickets_alone(array('window' => null), array($ticket)), 'a ticket sent in a parcel');
	pg_assert_false(pg_return_tickets_alone($state, array()));
	pg_assert_false(pg_return_tickets_alone(null, array($ticket)));
}

// Places nobody came to are written as received at once: their refund mail
// names no goods that arrived.
function test_returns_without_delivery_refund_mail_of_tickets_says_no_goods_came()
{
	$mail = pg_test_function_text('includes/fn/returns.php', 'pg_return_send_refund_mail');

	pg_assert_contains("|| pg_return_tickets_alone(pg_return_delivery_state(\$context['return']['order_id'], \$context['return']['ship_to_id']), \$context['lines']);", $mail);
	pg_assert_contains("'without_goods' => \$without_goods,", $mail);

	$data = array('customer' => 'Emma', 'order_number' => '1001', 'lines' => array(), 'amount' => '$240.00', 'from_name' => 'Shop');
	pg_assert_contains('We received the items', pg_return_refund_mail_body($data + array('without_goods' => false)));
	pg_assert_false(strpos(pg_return_refund_mail_body($data + array('without_goods' => true)), 'We received the items'));
}

// functions.php does not load the file, so a visitor's page does not carry
// it: whoever calls one of its functions loads it first.
function test_returns_without_delivery_the_erp_return_names_the_tickets()
{
	pg_assert_same('', pg_return_erp_tickets_html(0, 12, true), 'an order without a valid ticket reads nothing');

	$note = pg_return_erp_tickets_html(80, 12, true);
	pg_assert_contains(': 80.', $note);
	pg_assert_contains('the tickets stay valid', $note);
	pg_assert_contains('href="add_return.php?order_id=12"', $note);
	pg_assert_false(strpos(pg_return_erp_tickets_html(80, 12, false), 'add_return.php'), 'no way to a screen this person may not open');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php');
	pg_assert_contains("(\$refund_key === '') && (\$back_order_id < 1)) ? pg_return_erp_tickets_note(", $screen, 'after a refund on the order nothing is asked again');
	pg_assert_contains('output_notices() . $output_tickets', $screen);
}

function test_returns_without_delivery_file_is_loaded_where_it_is_called()
{
	$file = '/includes/fn/return_tickets.php';

	pg_assert_false(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), $file), 'functions.php does not load it');

	preg_match_all('/^function (\w+)\(/m', file_get_contents(PG_FUNCTIONS_DIR . $file), $names);
	$call = '/\b(' . implode('|', $names[1]) . ')\(/';
	$callers = array();

	$paths = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($paths as $path) {
		$path = str_replace('\\', '/', (string) $path);

		if ((substr($path, -4) !== '.php') || (substr($path, -strlen($file)) === $file)) {
			continue;
		}

		$source = file_get_contents($path);

		if (strpos($source, 'pg_return_') === false) {
			continue;
		}

		// The functions of a file one by one; a screen's own lines come first.
		foreach (preg_split('/^(?=function )/m', $source) as $part) {
			$code = preg_replace('~^\s*(\*|//|/\*).*$~m', '', $part);

			if (preg_match($call, $code, $found, PREG_OFFSET_CAPTURE)) {
				$loaded = strpos($code, $file);
				$callers[] = basename($path);
				pg_assert_true(($loaded !== false) && ($loaded < $found[0][1]), basename($path) . ' calls ' . $found[1][0] . '() before it loads the file');
			}
		}
	}

	$callers = array_values(array_unique($callers));
	sort($callers);

	pg_assert_same(array('add_erp_return.php', 'add_return.php', 'change_return_open.php', 'order_refund_lines.php', 'orders.php', 'return_pieces.php', 'return_unsent.php', 'returns.php', 'returns_stock.php', 'view_return.php', 'withdrawal_panel.php', 'withdrawal_receipt.php', 'withdrawal_staff.php'), $callers);
}
