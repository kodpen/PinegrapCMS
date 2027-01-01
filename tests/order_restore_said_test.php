<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What staff read of a cancelled order's restore (pg_order_restore_sentences(),
 * includes/fn/order_restore_said.php): the units the stock did not hold, the
 * booking that stays cancelled, the subscription that is not started again.
 * Nothing said that the units were missing or that the booking was not made
 * again, while the customer read that the order stands.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php');

function order_restore_said_test_row($label, $asked, $had, $closed = '')
{
	return array('product_id' => 1, 'label' => $label, 'asked' => $asked, 'had' => $had, 'closed' => $closed);
}

// The question: the units, and the figures of a product with too few.
function test_order_restore_said_stock_question()
{
	$lamp = order_restore_said_test_row('Lamp', 3, 1);
	$box = order_restore_said_test_row('Box', 2, 9);

	pg_assert_same('', pg_order_restore_stock_text(array()), 'nothing to take: nothing said');
	pg_assert_same('1 unit is taken from the stock again, as far as it holds.', pg_order_restore_stock_text(array(order_restore_said_test_row('Lamp', 1, 1))));
	pg_assert_same('5 units are taken from the stock again, as far as it holds.', pg_order_restore_stock_text(array(order_restore_said_test_row('Lamp', 3, 3), $box)), 'all there: no figures');
	pg_assert_same('Lamp: 3 asked, 1 in stock now.', pg_order_restore_stock_text(array($lamp)), 'the only product: its units once');
	pg_assert_same('5 units are taken from the stock again, as far as it holds. Lamp: 3 asked, 1 in stock now.', pg_order_restore_stock_text(array($lamp, $box)), 'one of two');
	pg_assert_same('Lamp: 3 asked, none taken: Depot is closed to sale.', pg_order_restore_stock_text(array(order_restore_said_test_row('Lamp', 3, 0, 'Depot'))), 'a closed location');
}

// The answer: only what was missing.
function test_order_restore_said_stock_answer()
{
	$lamp = order_restore_said_test_row('Lamp', 3, 1);
	$box = order_restore_said_test_row('Box', 2, 2);

	pg_assert_same('', pg_order_restore_stock_text(array(), true));
	pg_assert_same('', pg_order_restore_stock_text(array($box), true), 'stock enough: no sentence');
	pg_assert_same('Lamp: 3 asked, 1 in stock at the restore.', pg_order_restore_stock_text(array($lamp, $box), true), 'only the short one');
	pg_assert_same('Lamp: 3 asked, 1 in stock at the restore. Shade: 1 asked, 0 in stock at the restore.', pg_order_restore_stock_text(array($lamp, $box, order_restore_said_test_row('Shade', 1, 0)), true));
}

// One row for a product on two lines; what does not move stock is left out.
function test_order_restore_said_products_once()
{
	$row = array('product_id' => 4, 'name' => 'SKU-4', 'short_description' => '<b>Lamp</b> <5 W', 'moves' => true, 'again' => 2);
	$rows = array(
		$row,
		array('again' => 1) + $row,
		array('product_id' => 5, 'short_description' => '') + $row,
		array('product_id' => 6, 'moves' => false) + $row,
		array('product_id' => 7, 'again' => 0) + $row,
	);

	pg_assert_same(array(
		array('product_id' => 4, 'name' => 'Lamp <5 W', 'label' => 'Lamp <5 W', 'asked' => 3, 'had' => 1, 'closed' => ''),
		array('product_id' => 5, 'name' => 'SKU-4', 'label' => 'SKU-4', 'asked' => 2, 'had' => 0, 'closed' => ''),
	), pg_order_stock_restore_products($rows, array(4 => 1)));

	pg_assert_same('Lamp <5 W (Depot)', pg_order_stock_restore_products(array($row), array(), 'Depot')[0]['label'], 'the location the figure is of');
	pg_assert_same('Lamp <5 W', pg_order_stock_restore_products(array($row), array(), 'Depot', 'Depot')[0]['label'], 'closed: its sentence names it');
}

function test_order_restore_said_booking()
{
	$facts = array('state' => 'cancelled', 'service' => 'Fitting', 'when' => '3 May 2030 10:00 (Europe/Istanbul)');

	pg_assert_same('', pg_order_restore_booking_text(null), 'no booking');
	pg_assert_same('The booking stays cancelled: Fitting · 3 May 2030 10:00 (Europe/Istanbul).', pg_order_restore_booking_text($facts));
	pg_assert_contains('stays cancelled', pg_order_restore_booking_text(array('state' => 'lapsed') + $facts), 'a hold that ran out');

	foreach (array('confirmed', 'requested', 'done', 'no_show', 'lost', 'held') as $state) {
		pg_assert_same('', pg_order_restore_booking_text(array('state' => $state) + $facts), $state . ' stands');
	}
}

// Each story in a process of its own: the readers of the order are stand-ins.
function test_order_restore_said_list()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_restore_said_run.php') . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	$stock = 'Lamp: 3 asked, 1 in stock at the restore.';
	$places = 'Event places: 4 asked, 2 free at the restore.';
	$booking = 'The booking stays cancelled: Fitting · 3 May.';
	$subscription = 'The subscription this order started is not started again.';

	pg_assert_same(array(), $seen['none'], 'nothing missing: nothing said');
	pg_assert_same(array(), $seen['stock enough']);
	pg_assert_same(array('stock' => $stock), array_column($seen['stock short'], 'text', 'kind'));
	pg_assert_same(array('booking' => $booking), array_column($seen['booking'], 'text', 'kind'));
	pg_assert_same(array('subscription' => $subscription), array_column($seen['subscription'], 'text', 'kind'));
	pg_assert_same(array('stock' => $stock, 'places' => $places, 'booking' => $booking, 'subscription' => $subscription), array_slice(array_column($seen['all'], 'text', 'kind'), 0, 4), 'all of them, in their order');
	pg_assert_same(array('stock', 'places', 'booking', 'subscription', 'preorder', 'key_code', 'withdrawal', 'mail'), array_column($seen['all'], 'kind'), 'each once');
	pg_assert_same(array('subscription'), array_column(array_filter($seen['all'], function ($one) { return !$one['warning']; }), 'kind'), 'the others are warnings');
	pg_assert_same(array('stock', 'places', 'booking', 'subscription', 'preorder'), array_column($seen['question'], 'kind'), 'the question');
	pg_assert_same(array('stock' => array('product' => 0), 'places' => array('calendar_event' => 3), 'booking' => array('booking' => 9), 'subscription' => array('subscription' => 0), 'preorder' => array('product' => 0), 'key_code' => array(), 'withdrawal' => array(), 'mail' => array()), array_column($seen['all'], 'names', 'kind'), 'the records each names');
	pg_assert_same(array('calendar_event' => 0), $seen['two events'][0]['names'], 'two events: none in particular');
	pg_assert_same(array('access' => false), array_column($seen['before'], 'warning', 'kind'), 'cancelled before the update: the access it kept is said, not warned of');
	pg_assert_same(array('gift_cards' => true), array_column($seen['before, cards'], 'warning', 'kind'), 'its cards wait for a person');
	pg_assert_same(array(), $seen['before, none']);
	pg_assert_same('Lamp: 3 asked, 1 in stock now.', $seen['question'][0]['text']);
	pg_assert_same(array('erp_money' => array('receipt' => 0), 'erp_invoice' => array('invoice' => 0)), array_column($seen['erp'], 'names', 'kind'), 'what the ERP already took back, read by who reads its receipts and invoices');
	pg_assert_same($booking . ' <a href="edit_booking.php?id=9">Open the booking</a>', $seen['opens'][0]['html'], 'who may open it gets the link');
	pg_assert_same($booking, $seen['opens not'][0]['html'], 'nobody else');
}

// What the restore of an order finds, on the real modules that count stock.
function test_order_restore_said_stock_found()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	// Three lamps sold and put back by the cancel; units another order took.
	$line = array(1, 3, 0, 3);
	$stories = array(
		'enough'             => array(array('lines' => array($line), 'sold' => 0), 3, 3),
		'two sold'           => array(array('lines' => array($line), 'sold' => 2), 3, 1),
		'all sold'           => array(array('lines' => array($line), 'sold' => 3), 3, 0),
		'two lines, one row' => array(array('lines' => array($line, $line), 'sold' => 4), 6, 2),
	);
	$cases = array_map(function ($story) { return $story[0] + array('stock' => array(0, 0)); }, $stories);
	$file = tempnam(sys_get_temp_dir(), 'pgrs');
	file_put_contents($file, json_encode($cases));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	foreach ($stories as $name => $story) {
		$row = array(array('product_id' => 1, 'name' => 'Lamp', 'label' => 'Lamp', 'asked' => $story[1], 'had' => $story[2], 'closed' => ''));
		pg_assert_same($row, $seen[$name]['preview'], $name . ': the question');
		pg_assert_same($row, $seen[$name]['restored']['products'], $name . ': the restore');
	}
}
