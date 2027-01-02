<?php
/**
 * order.refunded (includes/fn/order_refund_event.php): what it carries, and
 * that every writer of orders.refunded_amount announces it. What is told
 * through refunds, resends and money that came back adds up to that amount:
 * tests/order_refund_attempts_test.php.
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');

function test_order_refunded_event_payload()
{
	$order = array('id' => '40', 'order_number' => 1009, 'refunded_amount' => '3500');

	pg_assert_same(
		array('id' => 40, 'order_number' => '1009', 'amount' => 1500, 'refunded_amount' => 3500, 'return_id' => 7, 'items' => array(array('order_item_id' => 11, 'quantity' => 2))),
		pg_order_refund_event_payload($order, '1500', array('11' => '2', -1 => 1, 12 => 0), '7'), 'shipping (-1) and a line of none are no lines'
	);

	$back = pg_order_refund_event_payload($order, -1500);
	pg_assert_same(array(-1500, null, array()), array($back['amount'], $back['return_id'], $back['items']));
}

function test_order_refunded_event_lines_of_a_return()
{
	$items = array(array('order_item_id' => '11', 'quantity' => '1'), array('order_item_id' => '12', 'quantity' => '3'), array('order_item_id' => '11', 'quantity' => '1'));

	pg_assert_same(array(11 => 2, 12 => 3), pg_order_refund_return_units(array('items' => $items)));
	pg_assert_same(array(), pg_order_refund_return_units(array()));
}

// A new writer of the column has to announce too, or the amounts told no
// longer add up to it.
function test_order_refunded_event_every_writer_announces()
{
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$source = str_replace("\r\n", "\n", (string) file_get_contents($file->getPathname()));

		if (strpos($source, 'refunded_amount') === false) {
			continue;
		}

		foreach (preg_split('/^(?=function )/m', $source) as $part) {
			if (preg_match('/UPDATE orders\b[^;]*?\bSET\b[^;]*?\brefunded_amount\s*=\s*["\']?\s*(?:\.\s*pg_order_refunded_add_expr|GREATEST|COALESCE|\d)/s', $part)
				&& preg_match('/^function &?(\w+)/', $part, $name)) {
				$writers[$name[1]] = substr_count($part, 'pg_order_refund_announce(');
			}
		}
	}

	ksort($writers);
	pg_assert_same(array(
		'pg_credit_refund_cancelled_order_locked' => 1,
		'pg_order_refund_book'                    => 2,
		'pg_order_void_beside_cards'              => 1,
		'pg_refund_attempt_book_again'            => 1,
		'pg_refund_attempt_came_back'             => 1,
		'pg_return_refund_book'                   => 1,
	), $writers);
}

function test_order_refunded_event_catalogue()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');
	$events = api_webhook_core_events();

	pg_assert_contains('follow the money by this event alone', $events['order.refunded']);
	pg_assert_contains('do not add the two', $events['order.return.refunded']);
	pg_assert_contains('No order event tells of a payment recorded later or taken back', $events['order.created']);
	pg_assert_same('orders:read', api_webhook_core_event_scopes()['order.refunded']);
}
