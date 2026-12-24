<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one reader of what has left the shop and what is still to
 * send (includes/fn/units_to_send.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

// The answers of an order placed $days ago, as array(refunded, sent,
// to_send, known) a line.
function units_to_send_test_read(array $lines, $type = 'online', $days = 1)
{
	$now = 1800000000;

	foreach ($lines as $index => $line) {
		$lines[$index] = $line + array('id' => $index + 1, 'quantity' => 3, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0, 'tracked' => false);
	}

	$out = array();

	foreach (pg_units_to_send(array('type' => $type, 'order_date' => $now - $days * 86400), $lines, $now, 90) as $line) {
		pg_assert_true(!$line['known'] || ($line['ordered'] === $line['refunded'] + $line['sent'] + $line['to_send']), 'the parts make the ordered quantity');
		$out[] = array($line['refunded'], $line['sent'], $line['to_send'], $line['known']);
	}

	return $out;
}

function test_units_to_send_nothing_recorded()
{
	pg_assert_same(array(array(0, 0, 3, true)), units_to_send_test_read(array(array())), 'a new order waits');
	pg_assert_same(array(array(0, 0, 3, true)), units_to_send_test_read(array(array()), 'online', 90), 'up to the last waiting day');
	pg_assert_same(array(array(0, 0, 0, false)), units_to_send_test_read(array(array()), 'online', 91), 'an old one: nobody knows');
	pg_assert_same(array(), units_to_send_test_read(array()), 'no line');
}

function test_units_to_send_sent()
{
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array()), 'local', 400), 'a counter sale was handed over');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true))), 'a tracking number alone: the address left');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => '3', 'show_shipped_quantity' => '1'))), 'marked shipped without a number');
	pg_assert_same(array(array(0, 1, 2, true)), units_to_send_test_read(array(array('shipped_quantity' => '1', 'show_shipped_quantity' => '1')), 'online', 400), 'in part, also on an old order');
	pg_assert_same(array(array(0, 1, 2, true)), units_to_send_test_read(array(array('shipped_quantity' => '1', 'show_shipped_quantity' => '1', 'tracked' => true))), 'the count goes before the number');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => '9', 'show_shipped_quantity' => '1'))), 'never more than ordered');
}

function test_units_to_send_lines_of_one_address()
{
	pg_assert_same(array(array(0, 3, 0, true), array(0, 0, 3, true), array(0, 3, 0, true)), units_to_send_test_read(array(
		array('shipped_quantity' => 3, 'show_shipped_quantity' => 1, 'tracked' => true),
		array('show_shipped_quantity' => 1, 'tracked' => true),
		array('tracked' => true),
	), 'online', 400), 'a typed 0 stays, a line with none typed went with the parcel');

	pg_assert_same(array(array(0, 1, 2, true), array(0, 0, 3, true)), units_to_send_test_read(array(
		array('shipped_quantity' => 1, 'show_shipped_quantity' => 1),
		array(),
	)), 'no parcel: the line with none typed is still here');

	pg_assert_same(array(array(0, 3, 0, true), array(0, 0, 3, true)), units_to_send_test_read(array(
		array('tracked' => true),
		array(),
	)), 'a line of an address without one waits');
}

function test_units_to_send_refunded()
{
	pg_assert_same(array(array(1, 0, 2, true)), units_to_send_test_read(array(array('refunded' => 1, 'returned' => 0))), 'given back before it was sent');
	pg_assert_same(array(array(1, 2, 0, true)), units_to_send_test_read(array(array('shipped_quantity' => 2, 'show_shipped_quantity' => 1, 'refunded' => 1))), 'the unsent one');
	pg_assert_same(array(array(0, 3, 0, true)), units_to_send_test_read(array(array('tracked' => true, 'refunded' => 1))), 'all sent: none was before');
	pg_assert_same(array(array(0, 2, 1, true)), units_to_send_test_read(array(array('shipped_quantity' => 2, 'show_shipped_quantity' => 1, 'refunded' => 1, 'returned' => 1))), 'one that came back in a return had been sent');
}
