<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what is told when units of an order went back to a stock
 * location where nobody can buy them (includes/fn/stock_put_back_note.php):
 * which places count, the units added up over lines and orders, the
 * sentence, and that every way units come back tells it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');

function stock_put_back_note_test_locations()
{
	return array(
		array('id' => 7, 'name' => 'Warehouse', 'enabled' => '1', 'is_default' => '1'),
		array('id' => 3, 'name' => 'Branch <b>', 'enabled' => '0', 'is_default' => '0'),
		array('id' => 9, 'name' => 'Shop', 'enabled' => '1', 'is_default' => '0'),
	);
}

function stock_put_back_note_test_move($ref, $location_id, $product_id, $units, $name = 'MUG')
{
	return array('ref' => $ref, 'location_id' => (string) $location_id, 'product_id' => (string) $product_id, 'units' => (string) $units, 'name' => $name, 'short_description' => '');
}

function test_stock_put_back_note_places()
{
	$locations = stock_put_back_note_test_locations();
	$places = pg_stock_put_back_places(array(
		array('order_number' => '1001', 'order_date' => '500', 'stock_location_id' => '3'),
		array('order_number' => '1002', 'order_date' => '300', 'stock_location_id' => '0'),
		array('order_number' => '', 'order_date' => '1', 'stock_location_id' => '3'),
	), $locations);

	pg_assert_same(array(3), $places['locations'], 'the one turned off; none is gone');
	pg_assert_same(array(1001 => false, 1002 => false), $places['orders'], 'an order with no number wrote no move that names it');
	pg_assert_same(300, $places['since'], 'from the oldest order on');

	$places = pg_stock_put_back_places(array(array('order_number' => '1003', 'order_date' => '9', 'stock_location_id' => '44')), $locations);
	pg_assert_same(array(3, 7), $places['locations'], 'a location that is gone: its units are at the default one');
	pg_assert_same(array(1003 => true), $places['orders']);

	$on = array(array('id' => 7, 'name' => 'Warehouse', 'enabled' => '1', 'is_default' => '1'));
	$places = pg_stock_put_back_places(array(array('order_number' => '1', 'order_date' => '9', 'stock_location_id' => '7')), $on);
	pg_assert_same(array(), $places['locations'], 'every location on: nothing to ask the history');
	pg_assert_same(array(), pg_stock_put_back_places(array(), $locations)['locations'], 'no order');
}

function test_stock_put_back_note_adds_up()
{
	$locations = stock_put_back_note_test_locations();
	$notes = pg_stock_put_back_notes_of(array(
		stock_put_back_note_test_move('1001', 3, 20, 2),
		stock_put_back_note_test_move('1002', 3, 20, 1),
		stock_put_back_note_test_move('1002', 3, 21, 4, 'CUP'),
		stock_put_back_note_test_move('1001', 7, 20, 5),
		stock_put_back_note_test_move('1001', 3, 22, 0, 'GONE'),
		stock_put_back_note_test_move('1001', 88, 22, 1, 'NOWHERE'),
	), array(1001 => false, 1002 => false), $locations);

	pg_assert_same(1, count($notes), 'many orders, one note a location; the default one is on and is not told');
	pg_assert_same('location_off', $notes[0]['reason']);
	pg_assert_same(7, $notes[0]['units']);
	pg_assert_same(array(
		array('product_id' => 20, 'name' => 'MUG', 'quantity' => 3),
		array('product_id' => 21, 'name' => 'CUP', 'quantity' => 4),
	), $notes[0]['products'], 'a product once, taken again by a Restore none');

	$notes = pg_stock_put_back_notes_of(array(stock_put_back_note_test_move('1003', 7, 20, 2)), array(1003 => true), $locations);
	pg_assert_same('location_gone', $notes[0]['reason'], 'the own location is gone');
	pg_assert_same('Warehouse', $notes[0]['location_name'], 'names where they are now');
}

function test_stock_put_back_note_sentence()
{
	$note = array('reason' => 'location_off', 'location_id' => 3, 'location_name' => 'Branch <b>', 'units' => 1, 'products' => array(array('product_id' => 20, 'name' => 'MUG', 'quantity' => 1)));

	pg_assert_same('1 unit went back to Branch <b>, a stock location that is turned off, so it is not for sale there: MUG × 1.', pg_stock_put_back_note_text($note), 'one unit');

	$html = pg_stock_put_back_note_html($note);
	pg_assert_contains('Branch &lt;b&gt;', $html, 'escaped');
	pg_assert_contains('MUG ×&nbsp;1.', $html, 'the quantity does not leave its sign');
	pg_assert_contains('href="view_stock_moves.php?location_id=3&amp;transfer=1"', $html, 'the transfer from it');

	$note['units'] = 7;
	$note['products'] = array();

	for ($i = 1; $i <= 7; $i++) {
		$note['products'][] = array('product_id' => $i, 'name' => 'P' . $i, 'quantity' => 1);
	}

	pg_assert_same('7 units went back to Branch <b>, a stock location that is turned off, so they are not for sale there: P1 × 1, P2 × 1, P3 × 1, P4 × 1, P5 × 1 and 2 more product(s).', pg_stock_put_back_note_text($note), 'a long list is cut');

	$note['reason'] = 'location_gone';
	pg_assert_contains('no longer exists, so 7 unit(s) went back to Branch', pg_stock_put_back_note_text($note));

	$given = pg_stock_put_back_notes_present(array($note));
	pg_assert_same(pg_stock_put_back_note_text($note), $given[0]['text'], 'the API gives the same sentence');
}

function test_stock_put_back_note_without_orders()
{
	pg_assert_same(array(), pg_stock_put_back_notes(array()), 'no order, no query');
	pg_assert_same(array(), pg_stock_put_back_notes(0));
	pg_assert_same(array(), pg_stock_put_back_notices(array()));
}

function stock_put_back_note_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_stock_put_back_note_every_way_back_tells()
{
	$sales = stock_put_back_note_test_source('includes/fn/stock_sales.php');
	$put_back = substr($sales, (int) strpos($sales, 'function pg_order_stock_put_back('));
	$put_back = substr($put_back, 0, (int) strpos($put_back, "\n}\n"));
	$mark = strpos($put_back, 'pg_stock_put_back_mark()');
	$log = strpos($put_back, 'pg_stock_put_back_log(');
	pg_assert_true(($mark !== false) && ($log !== false) && ($mark < strpos($put_back, 'foreach ($items')) && ($log > strpos($put_back, 'pg_stock_put_back_units(')), 'every cancel writes the log, from what it put back itself');

	$drop = stock_put_back_note_test_source('includes/api/outbound/orders.php');
	$drop = substr($drop, (int) strpos($drop, 'function mp_order_line_drop('));
	pg_assert_contains('pg_stock_put_back_log($order_id, $order_number, $mark);', substr($drop, 0, (int) strpos($drop, "\n}\n")), 'a line cancelled on a marketplace');

	foreach (array(
		'edit_orders.php' => 'pg_stock_put_back_notices($bulk_put_back)',
		'cancel_order.php' => 'pg_stock_put_back_notices(array($order_id))',
		'view_order.php' => 'pg_stock_put_back_notes($id)',
		'includes/workspace/quick_edit.php' => 'pg_stock_put_back_notes((int) $id)',
		'includes/workspace/changes.php' => 'pg_stock_put_back_notes((int) $record[\'id\'])',
		'includes/api/resources/orders.php' => 'pg_stock_put_back_notes((int)$id)',
	) as $file => $call) {
		pg_assert_contains($call, stock_put_back_note_test_source($file), $file);
	}

	$view = stock_put_back_note_test_source('view_order.php');
	pg_assert_contains('pg_stock_put_back_notices(array($order_id))', $view, 'a refund in full that opens the return invoice');

	// The answer of a change through the API, and the order read again.
	pg_assert_same(3, substr_count(stock_put_back_note_test_source('includes/api/resources/orders.php'), 'api_order_stock_put_back_notes($id)'), 'the function, GET and POST');
}

function test_stock_put_back_note_api_schema()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

	$note = pg_stock_put_back_notes_present(array(array('reason' => 'location_off', 'location_id' => 3, 'location_name' => 'Branch', 'units' => 1,
		'products' => array(array('product_id' => 20, 'name' => 'MUG', 'quantity' => 1)))));
	$schema = api_order_schema()['stock_put_back_notes'][0];

	pg_assert_same(array_keys($note[0]), array_keys($schema), 'the declared keys are the answered ones');
	pg_assert_same(array_keys($note[0]['products'][0]), array_keys($schema['products'][0]));
}
