<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Fewer pieces" (includes/fn/event_ticket_fewer.php): each reason
 * it is refused for, that the smaller order equals one placed with that
 * number, what two people at once or a payment meanwhile do to it, the
 * places and tickets, the buyer's mail, and a payment recorded from a page
 * that showed the old total. The write runs over an in-memory database
 * (tests/helpers/event_ticket_fewer_run.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_fewer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

function event_ticket_fewer_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/event_ticket_fewer_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;
		pg_assert_true(is_array($run), 'the stories run: ' . substr($output, 0, 800));
	}

	return $run;
}

// Three tickets of 15.00 at 20% with 5.00 of delivery, by bank transfer.
function event_ticket_fewer_test_refusal(array $order = array(), array $facts = array(), array $line = array())
{
	$rows = array(5 => $line + array('id' => 5, 'price' => '1500', 'quantity' => '3', 'tax_rate' => '20.000', 'tax_total' => '900', 'offer_id' => '0', 'added_by_offer' => '0', 'discounted_by_offer' => '0'));

	return pg_event_ticket_fewer_refusal($facts + array(
		'line'  => array('order_item_id' => 5, 'quantity' => $rows[5]['quantity'], 'used' => 0),
		'order' => $order + array('id' => 2, 'status' => 'complete', 'type' => 'online', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0', 'order_date' => '2000000000',
			'subtotal' => '4500', 'tax' => '900', 'shipping' => '500', 'total' => '5900', 'prices_include_tax' => '0'),
		'lines' => $rows, 'step' => 1, 'document' => false, 'marketplace' => false, 'returned' => false, 'received' => 0, 'commission' => false, 'records' => false, 'plain' => true, 'settles' => false));
}

function test_event_ticket_fewer_an_order_that_awaits_its_transfer()
{
	pg_assert_same('', event_ticket_fewer_test_refusal());
	pg_assert_same('', event_ticket_fewer_test_refusal(array('status' => 'exported')));
	pg_assert_same('missing', pg_event_ticket_fewer_refusal(null));
}

function test_event_ticket_fewer_refused_for_the_order_and_its_papers()
{
	pg_assert_same('order', event_ticket_fewer_test_refusal(array('status' => 'cancelled')));
	pg_assert_same('order', event_ticket_fewer_test_refusal(array('status' => 'incomplete')));
	pg_assert_same('marketplace', event_ticket_fewer_test_refusal(array(), array('marketplace' => true)));
	pg_assert_same('marketplace', event_ticket_fewer_test_refusal(array('type' => 'marketplace')));
	pg_assert_same('document', event_ticket_fewer_test_refusal(array(), array('document' => true)));
	pg_assert_same('document', event_ticket_fewer_test_refusal(array('paid_at' => '5'), array('document' => true)), 'the invoice is named first');
}

function test_event_ticket_fewer_refused_for_money_received()
{
	pg_assert_same('paid', event_ticket_fewer_test_refusal(array('paid_at' => '5')));
	pg_assert_same('paid', event_ticket_fewer_test_refusal(array(), array('received' => 1)), 'a deposit');
	pg_assert_same('paid', event_ticket_fewer_test_refusal(array('return_paid' => '100')), 'a return paid a part of it');
	pg_assert_same('paid', event_ticket_fewer_test_refusal(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1')), 'a charged card');
	pg_assert_same('returned', event_ticket_fewer_test_refusal(array(), array('returned' => true)));
	pg_assert_same('returned', event_ticket_fewer_test_refusal(array('refunded_amount' => '100')));
}

function test_event_ticket_fewer_refused_for_a_payment_under_way()
{
	pg_assert_same('pending', event_ticket_fewer_test_refusal(array('payment_method' => 'PayPal Checkout', 'transaction_id' => 'X1')));
	pg_assert_same('pending', event_ticket_fewer_test_refusal(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_1')));
}

function test_event_ticket_fewer_refused_for_a_reduction()
{
	foreach (array('discount', 'discount_offer_id', 'gift_card_discount', 'gift_card_short') as $column) {
		pg_assert_same('reduced', event_ticket_fewer_test_refusal(array($column => '100')), $column);
	}

	foreach (array('offer_id', 'added_by_offer', 'discounted_by_offer') as $column) {
		pg_assert_same('reduced', event_ticket_fewer_test_refusal(array(), array(), array($column => '1')), $column);
	}
}

function test_event_ticket_fewer_refused_for_a_charge()
{
	pg_assert_same('charge', event_ticket_fewer_test_refusal(array('surcharge' => '100')));
	pg_assert_same('charge', event_ticket_fewer_test_refusal(array('installment_charges' => '100')));
}

function test_event_ticket_fewer_refused_for_the_line()
{
	pg_assert_same('one', event_ticket_fewer_test_refusal(array(), array(), array('quantity' => '1')));
	pg_assert_same('used', event_ticket_fewer_test_refusal(array(), array('line' => array('order_item_id' => 5, 'quantity' => 3, 'used' => 1))));
	pg_assert_same('product', event_ticket_fewer_test_refusal(array(), array('plain' => false)));
	pg_assert_same('product', event_ticket_fewer_test_refusal(array(), array('records' => true)));
	pg_assert_same('commission', event_ticket_fewer_test_refusal(array('commission' => '10')));
	pg_assert_same('commission', event_ticket_fewer_test_refusal(array(), array('commission' => true)));
}

function test_event_ticket_fewer_refused_where_the_amounts_do_not_add_up()
{
	pg_assert_same('amounts', event_ticket_fewer_test_refusal(array('total' => '5901')));
	pg_assert_same('amounts', event_ticket_fewer_test_refusal(array('tax' => '901', 'total' => '5901')));
	pg_assert_same('amounts', event_ticket_fewer_test_refusal(array('subtotal' => '4501')));
	pg_assert_same('amounts', event_ticket_fewer_test_refusal(array(), array(), array('tax_total' => '899')));
	pg_assert_same('amounts', event_ticket_fewer_test_refusal(array(), array(), array('tax_rate' => null)), 'an order from before the rate was kept');
	pg_assert_same('delivery', event_ticket_fewer_test_refusal(array(), array('settles' => true)));
}

// The checkout writes no rate on a line while the Commerce tax is off.
function test_event_ticket_fewer_a_shop_that_charges_no_tax()
{
	$order = array('tax' => '0', 'total' => '5000');
	$line = array('tax_rate' => null, 'tax_total' => '0');

	pg_assert_same('', event_ticket_fewer_test_refusal($order, array(), $line));
	pg_assert_same('amounts', event_ticket_fewer_test_refusal(array('tax' => '0', 'total' => '5001'), array(), $line), 'the amounts still have to add up');
	pg_assert_same(array('taxes' => array(5 => 0), 'subtotal' => 3000, 'tax' => 0, 'total' => 3500),
		pg_event_ticket_fewer_amounts(array('prices_include_tax' => '0', 'shipping' => '500'), array(5 => array('price' => '1500', 'quantity' => '3') + $line), array(5 => 2), 1));
	pg_assert_same(null, pg_event_ticket_fewer_amounts(array(), array(5 => array('price' => '1500', 'quantity' => '3', 'tax_rate' => null, 'tax_total' => '900')), array(), 1), 'a tax with no rate behind it');
}

function test_event_ticket_fewer_every_refusal_has_its_words()
{
	$words = array();

	foreach (array('missing', 'order', 'marketplace', 'document', 'returned', 'pending', 'paid', 'reduced', 'charge', 'one', 'used', 'commission', 'product', 'delivery', 'amounts', 'count', 'changed', 'busy', 'failed') as $refusal) {
		$words[] = pg_event_ticket_fewer_refusal_text($refusal);
	}

	pg_assert_same(19, count(array_unique($words)));
	$document = pg_event_ticket_fewer_refusal_text('document');
	pg_assert_contains('cancel it', $document, 'without the invoice the reservation can be made smaller');
	pg_assert_contains('return recorded on the order', $document, 'the return that voids the tickets and frees the places');
	pg_assert_contains('alone leaves the tickets valid', $document, 'the ERP\'s return touches neither');
}

function test_event_ticket_fewer_equals_an_order_placed_small()
{
	$run = event_ticket_fewer_test_run();

	pg_assert_same(28, count($run['same']));

	foreach ($run['same'] as $case) {
		list($name, $refusal, $got, $placed) = $case;
		pg_assert_same('', $refusal, $name);
		pg_assert_same($placed, $got, $name . ': subtotal, tax, total and the tax of each line');
	}

	pg_assert_same(array(3000, 600, 4100, 600), $run['same'][2][2], 'two at 15.00 with 20% and 5.00 of delivery');
	$others = array();

	foreach ($run['same'] as $case) {
		if (strpos($case[0], 'spread') === 0) {
			$others[] = $case[2][4];
		}
	}

	pg_assert_true(count(array_unique($others)) > 1, 'the tax of the other line moves with the sum');
}

function test_event_ticket_fewer_places_tickets_and_names_of_the_tax()
{
	$run = event_ticket_fewer_test_run();

	pg_assert_same(array(array('', array(array(1, 3))), array(4000, 800, 5300, 600, 200), array(2, 2), 8), array_slice($run['smaller'], 0, 4), 'three of ten places are free again');
	pg_assert_same(array('1 valid', '2 valid', '3 void', '4 void', '5 void'), $run['smaller'][4]);
	pg_assert_same(array('+cancel', '+order', '+payment', '-payment', '-order', '-cancel'), $run['smaller'][5], 'the locks, the last had is let go first');
	pg_assert_same(0, $run['smaller'][6], 'no lock of a date is left');
	pg_assert_same(array(450, 150, 150, 50), $run['smaller'][7], 'the names share the line\'s new tax, the other line keeps its parts');
	pg_assert_same(array(array('', array(array(1, 3))), 9, 9), $run['again'], 'made smaller once more, and the count from the orders agrees');
	pg_assert_same(array(2, array('', array(array(1, 3))), 6, 4), $run['family'], 'a family ticket gives four places back');
}

function test_event_ticket_fewer_a_dropped_ticket_never_comes_back()
{
	$run = event_ticket_fewer_test_run();

	pg_assert_same(array('1 valid', '2 void', '3 void', '4 void', '5 void'), $run['restored'], 'cancelled and restored');
	pg_assert_same(1, $run['line read'], 'a return finds only what the line still has');
}

function test_event_ticket_fewer_only_tried_keeps_nothing()
{
	pg_assert_same(array('', 3500, 5300, 8, array('1 valid', '2 valid', '3 void', '4 void', '5 void'), 'count'), event_ticket_fewer_test_run()['tried']);
}

function test_event_ticket_fewer_twice_and_wrong_numbers()
{
	$run = event_ticket_fewer_test_run();

	pg_assert_same(array(array('changed', array()), 8, 5300), $run['twice'], 'the places come back once');
	pg_assert_same(array('count', 'count', 'count', 'count', 'changed', 'missing', array(9500, 5, 5, array('valid'))), $run['count']);
}

function test_event_ticket_fewer_waits_for_the_others()
{
	$run = event_ticket_fewer_test_run();
	$stands = array(9500, 5, 5, array('valid'));

	pg_assert_same(array('busy', array(), $stands), $run['busy cancel']);
	pg_assert_same(array('busy', array('+cancel', '-cancel'), $stands), $run['busy order']);
	pg_assert_same(array('busy', array('+cancel', '+order', '-order', '-cancel'), $stands), $run['busy payment']);
	pg_assert_same(array('busy', $stands), $run['busy date']);
}

function test_event_ticket_fewer_reads_the_order_again_under_its_locks()
{
	$run = event_ticket_fewer_test_run();
	$expected = array('paid' => 'paid', 'started' => 'pending', 'cancelled' => 'order', 'smaller' => 'amounts', 'moved' => 'changed', 'let in' => 'used', 'received' => 'paid', 'invoiced' => 'document');

	pg_assert_same(array_keys($expected), array_keys($run['meanwhile']));

	foreach ($expected as $story => $refusal) {
		pg_assert_same(array($refusal, 9500, 5), $run['meanwhile'][$story], $story);
	}
}

function test_event_ticket_fewer_a_payment_of_the_old_total_is_not_recorded()
{
	$record = pg_test_function_source('pg_order_record_payment');
	$locked = strpos($record, 'pg_order_cancel_lock(');
	$compared = strpos($record, '(int) $total !==');
	$written = strpos($record, 'pg_order_mark_paid(');

	pg_assert_true(($locked !== false) && ($locked < $compared) && ($compared < $written), 'the total is compared under the lock, before the payment is written');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains('name="payment_total"', $screen);
	pg_assert_contains("(\$paid_total === '') ? null : (int) \$paid_total", $screen);
}

function test_event_ticket_fewer_mail_names_the_new_amount()
{
	$body = pg_event_ticket_fewer_mail_body(array('customer' => 'A <b>', 'order_number' => 1005, 'title' => 'Adult', 'event' => 'Tour', 'dates' => array('1 May'), 'was' => 5, 'keep' => 2, 'before' => '$95.00', 'amount' => '$41.00', 'order_url' => ''));

	pg_assert_contains(h(lang('Amount to pay now')) . ': $41.00', $body);
	pg_assert_contains('$95.00', $body, 'the amount it takes the place of');
	pg_assert_contains('A &lt;b&gt;', $body);
	pg_assert_true(strpos($body, 'href') === false, 'no link without an account');
}

function test_event_ticket_fewer_button_and_page()
{
	pg_assert_same('', pg_event_ticket_fewer_button(5, 7, 1, true, 'Adult'), 'one ticket is a cancel');
	pg_assert_same('', pg_event_ticket_fewer_button(5, 0, 3, true, 'Adult'));
	pg_assert_same('', pg_event_ticket_fewer_button(5, 7, 3, false, 'Adult'), 'paid');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/fewer_event_tickets.php');
	$at = -1;

	foreach (array('$user = validate_user();', 'validate_ecommerce_access($user);', 'pg_event_ticket_fewer_read(', 'validate_token_field();', 'pg_event_ticket_fewer($item') as $step) {
		$next = strpos($page, $step);
		pg_assert_true(($next !== false) && ($next > $at), $step);
		$at = $next;
	}

	pg_assert_contains('name="tell" value="1" checked', $page, 'the buyer is told unless it is switched off');
}

// "ticket 1 of 3", as the door's list, its file and a scan write it.
function event_ticket_fewer_test_of($unit, $count)
{
	return lang(array('string' => 'ticket {var:1} of {var:2}', 'vars' => array($unit, $count)));
}

function test_event_ticket_fewer_the_door_counts_the_tickets_the_line_holds()
{
	$run = event_ticket_fewer_test_run();
	$read = $run['tickets'];

	pg_assert_same(array('1 1', '2 1', '2 3'), array_map(function ($row) { return $row['order_item_id'] . ' ' . $row['unit']; }, $read['list']), 'the guests of the date');

	$expected = array(event_ticket_fewer_test_of(1, 1), event_ticket_fewer_test_of(1, 3), event_ticket_fewer_test_of(3, 3));
	$cells = array(array('1', '1'), array('1', '3'), array('3', '3'));

	foreach ($read['list'] as $i => $row) {
		pg_assert_contains($expected[$i], pg_check_in_row_out($row)['of'], 'on the list');
		pg_assert_same($cells[$i], array_slice(pg_check_in_export_row($row), 3, 2), 'in the file');
		pg_assert_contains($expected[$i], pg_check_in_answer_text('valid', $row)['detail'], 'on a scan');
	}

	// The search finds the void ones too, each with its own reason.
	$dropped = pg_check_in_row_out($read['search 1'][2]);
	pg_assert_same(lang('Its reservation was made smaller.'), $dropped['note'], 'a dropped ticket');
	pg_assert_contains(lang(array('string' => 'Ticket {var:1}', 'vars' => array(3))), $dropped['of']);
	pg_assert_true(strpos($dropped['of'], event_ticket_fewer_test_of(3, 3)) === false, 'is one of no number');
	pg_assert_same(array('3', '1'), array_slice(pg_check_in_export_row($read['search 1'][2]), 3, 2));

	$returned = pg_check_in_row_out($read['search 2'][1]);
	pg_assert_same(lang('It was returned.'), $returned['note'], 'a returned ticket');
	pg_assert_contains(event_ticket_fewer_test_of(2, 3), $returned['of'], 'is still one of the three');
}

function test_event_ticket_fewer_a_dropped_ticket_is_refused_with_its_reason()
{
	$run = event_ticket_fewer_test_run();
	$pick = pg_check_in_pick_parse('e-1-3');

	foreach (array('tickets' => 'Its reservation was made smaller.', 'tickets cancelled' => 'Its order was cancelled.', 'tickets restored' => 'Its reservation was made smaller.') as $story => $reason) {
		$ticket = $run[$story]['scan'];
		pg_assert_same('void', pg_check_in_answer($ticket, $pick, true), $story);
		pg_assert_contains(lang($reason), implode(' ', array_map('strval', pg_check_in_answer_text('void', $ticket))), $story);
	}
}

function test_event_ticket_fewer_the_buyers_page_lists_the_tickets_the_line_holds()
{
	$run = event_ticket_fewer_test_run();
	$units = function ($rows) {
		return array_map(function ($row) { return $row['unit'] . ' ' . $row['state']; }, $rows);
	};

	pg_assert_same(array('1 valid'), $units($run['tickets']['page 1']), 'the dropped ones are not listed');
	pg_assert_same(array('1 valid', '2 void', '3 valid'), $units($run['tickets']['page 2']), 'the returned one is');
	pg_assert_same(array('1 void'), $units($run['tickets cancelled']['page 1']), 'a cancelled order');
	pg_assert_same(array('1 valid'), $units($run['tickets restored']['page 1']), 'and restored');
	pg_assert_contains(event_ticket_fewer_test_of(1, 1), pg_check_in_row_out($run['tickets restored']['list'][0])['of'], 'at the door too');
}

// A line made smaller from three tickets to one is returned as one ticket:
// the void ones it lost were never returned, and there is nothing to choose.
function test_event_ticket_fewer_a_return_lists_the_tickets_still_on_the_line()
{
	$run = pg_test_php_run(<<<'PHP'
$GLOBALS['quantity'] = 1;
function pg_event_tickets_ready() { return true; }
function pg_return_event_lines(array $lines) { return $lines; }
function pg_event_ticket_checkins(array $ids) { return array(); }
function pg_return_pieces_held(array $ids, $except) { return array(); }
function pg_return_pieces_list($pieces) { return array_values(array_unique(array_map('intval', (array) $pieces))); }
function db_items($sql) {
	$rows = array();
	foreach (array(1 => 'valid', 2 => 'void', 3 => 'void') as $unit => $state) {
		if ((strpos($sql, 'event_tickets.unit <= COALESCE((SELECT order_items.quantity') === false) || ($unit <= $GLOBALS['quantity'])) {
			$rows[] = array('id' => $unit, 'order_item_id' => 5, 'unit' => $unit, 'state' => $state);
		}
	}
	return $rows;
}
PHP
		. "\n" . pg_test_function_source('pg_event_ticket_unit_stands_sql') . pg_test_function_source('pg_return_tickets_line') . pg_test_function_source('pg_return_tickets_lines') . <<<'PHP'
$one = pg_return_tickets_lines(array(array('order_item_id' => 5)));
$GLOBALS['quantity'] = 2;
$two = pg_return_tickets_lines(array(array('order_item_id' => 5)));
echo json_encode(array($one[0]['tickets'], $one[0]['forms'], $two[0]['tickets']));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('1' => 'valid'), 1, array('1' => 'valid', '2' => 'void')), $run, 'one that a refunded return took stays');
}
