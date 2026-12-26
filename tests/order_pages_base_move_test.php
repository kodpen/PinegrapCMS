<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages and mails of one order while the shop moves to another
 * base currency: the classic View Order and receipts, a return's mail and
 * refund, the order's text message and the receipt's purchase event name the
 * old currency on an order the move has not reached yet, and any other order reads as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_order_pages_read(array $case)
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true) || !function_exists('exec')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_kept_currency_run.php') . ' ' . escapeshellarg(json_encode(array('pages' => 1) + $case)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), implode("\n", $lines));

	return (array) $answer;
}

// The visitor of the helper has picked dollars at 0.02 on a lira shop, so an
// order in the base prints converted on the pages, as it did before.
function test_order_pages_while_the_base_currency_moves()
{
	$move = array('old' => 'USD', 'new' => 'TRY', 'rate' => '50.00000000', 'at' => 1000, 'finished' => 0,
		'places' => array('orders' => array('stage' => 'placed', 'before' => 5, 'top' => 10)));
	$orders = array(
		1 => array(),
		2 => array('charged' => 'EUR'),
		9 => array('charged' => 'USD'),
		11 => array('date' => 2000),
	);
	$read = pg_test_order_pages_read(array('move' => $move, 'orders' => $orders));

	if ($read === null) {
		return;
	}

	$base = '$' . pg_format_number(11.13, 2) . ' USD';

	pg_assert_same('$' . pg_format_number(556.48, 2) . ' USD', $read[1]['page'], 'a page of an order not reached');
	pg_assert_same('$556.48', $read[1]['mail'], 'its return\'s mail');
	pg_assert_same('$556.48', $read[1]['plan'], 'its return\'s refund');
	pg_assert_same('€' . pg_format_number(556.48, 2) . ' EUR', $read[2]['page'], 'a third currency');
	pg_assert_same(array('€556.48', '€556.48'), array($read[2]['mail'], $read[2]['plan']), 'and its return');
	pg_assert_same($read[1], $read[9], 'an order the move has reached');
	pg_assert_same($base, $read[11]['page'], 'an order placed after the move');
	pg_assert_same(array('₺556.48', '₺556.48'), array($read[11]['mail'], $read[11]['plan']), 'and its return');
	pg_assert_same(array(1, 1, 1, 1), array_column($read, 'reads'), 'the order is read once for a page');

	$read = pg_test_order_pages_read(array('orders' => $orders));
	pg_assert_same(array($base, '₺556.48', '₺556.48'), array($read[1]['page'], $read[1]['mail'], $read[1]['plan']), 'no move is open');
}

// The order's text and WhatsApp messages share one row (pg_sms_message_order()).
function test_order_text_message_while_the_base_currency_moves()
{
	$move = array('old' => 'USD', 'new' => 'TRY', 'rate' => '50.00000000', 'at' => 1000, 'finished' => 0,
		'places' => array('orders' => array('stage' => 'placed', 'before' => 5, 'top' => 10)));
	$orders = array(1 => array(), 2 => array('charged' => 'EUR'), 9 => array('charged' => 'USD'), 11 => array('date' => 2000));
	$read = pg_test_order_pages_read(array('move' => $move, 'orders' => $orders));

	if ($read === null) {
		return;
	}

	$plain = function ($text) { return html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8'); };

	pg_assert_same('$556.48', $plain($read[1]['text']), 'an order the move has not reached');
	pg_assert_same('€556.48', $plain($read[2]['text']), 'a third currency');
	pg_assert_same('$556.48', $plain($read[9]['text']), 'an order the move has reached');
	pg_assert_same('₺556.48', $plain($read[11]['text']), 'an order placed after the move');
	pg_assert_same(array(1, 1, 1, 1), array_column($read, 'text_reads'), 'the order is read once');

	$read = pg_test_order_pages_read(array('orders' => $orders));
	pg_assert_same('₺556.48', $plain($read[1]['text']), 'no move is open');
}

// The purchase event of the receipt page: its row says which order it is.
function test_order_receipt_purchase_event_row_names_the_order_for_the_move()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$end = strpos($source, "WHERE id = '\" . \$completed_order_id . \"'");
	$row = substr($source, (int) strrpos(substr($source, 0, (int) $end), '"SELECT'), 400);

	foreach (array('id', 'status', 'order_date') as $column) {
		pg_assert_same(1, preg_match('/\b' . $column . ',/', $row), $column);
	}
}
