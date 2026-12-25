<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery notes of an address whose goods go in parts
 * (includes/erp/waybill_units.php): each note takes its own units, and the
 * notes together never list more than was ordered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

// Order lines: line id => product id, name, ordered.
function _erp_waybill_units_items(array $lines)
{
	$items = array();

	foreach ($lines as $id => $line) {
		$items[] = array('id' => (string) $id, 'product_id' => (string) $line[0], 'product_name' => $line[1], 'short_description' => '', 'quantity' => (string) $line[2], 'ship_to_id' => '11');
	}

	return $items;
}

// The state of the lines, each with its typed shipped quantity (null for
// none), refunded units and returned units, through the one reader.
function _erp_waybill_units_of(array $lines, array $waybills, $age_days = 1)
{
	$read = array();

	foreach ($lines as $id => $line) {
		$read[] = array('id' => $id, 'quantity' => $line[2], 'shipped_quantity' => $line[3] ?? 0, 'show_shipped_quantity' => isset($line[3]) ? 1 : 0,
			'refunded' => $line[4] ?? 0, 'returned' => $line[5] ?? 0);
	}

	return erp_waybill_units_state(_erp_waybill_units_items($lines), pg_units_to_send(array('type' => '', 'order_date' => 100000000 - $age_days * 86400), $read, 100000000, 90), $waybills);
}

function _erp_waybill_units_note($number, array $lines)
{
	$rows = array();

	foreach ($lines as $line) {
		$rows[] = array('product_id' => (string) $line[0], 'description' => $line[1], 'quantity' => number_format($line[2], 4, '.', ''), 'unit_code' => $line[3] ?? 'C62');
	}

	return array('id' => (string) $number, 'full_number' => 'DN' . $number, 'ship_to_id' => '11', 'lines' => $rows);
}

function _erp_waybill_units_next($state)
{
	return array_map(function ($line) {
		return $line['description'] . ' ' . $line['quantity'];
	}, $state['lines']);
}

// Ten boxes, eight sent today: the first note says eight, the second two, and
// there is no third.
function test_erp_waybill_units_of_an_address_in_two_parts()
{
	$boxes = array(1 => array(5, 'Box', 10, 8));

	$state = _erp_waybill_units_of($boxes, array());
	pg_assert_same(array('Box 8'), _erp_waybill_units_next($state));
	pg_assert_same(10.0, $state['left']);

	$first = _erp_waybill_units_note(1, array(array(5, 'Box', 8)));
	$state = _erp_waybill_units_of($boxes, array($first));
	pg_assert_same(array('Box 2'), _erp_waybill_units_next($state), 'what left is noted: the rest is offered');
	pg_assert_same('8 of 10 on a note', erp_waybill_units_text($state));

	$state = _erp_waybill_units_of(array(1 => array(5, 'Box', 10, 10)), array($first, _erp_waybill_units_note(2, array(array(5, 'Box', 2)))));
	pg_assert_same(0.0, $state['left']);
	pg_assert_same(array(), $state['lines']);
	pg_assert_same(array('DN1', 'DN2'), $state['numbers']);

	$refusal = erp_waybill_units_refusal($state, array(array('product_id' => 5, 'description' => 'Box', 'quantity' => 1.0, 'unit_code' => 'C62')));
	pg_assert_same('nothing_left', $refusal['code']);
	pg_assert_contains('DN1, DN2', $refusal['error']);
}

// Nothing recorded as sent: all that is still to go, less what was refunded
// before it left.
function test_erp_waybill_units_nothing_sent()
{
	pg_assert_same(array('Box 10', 'Jar 3'), _erp_waybill_units_next(_erp_waybill_units_of(array(1 => array(5, 'Box', 10), 2 => array(6, 'Jar', 3)), array())));
	pg_assert_same(array('Box 7'), _erp_waybill_units_next(_erp_waybill_units_of(array(1 => array(5, 'Box', 10, null, 3), 2 => array(6, 'Jar', 3, null, 3)), array())));

	$state = _erp_waybill_units_of(array(1 => array(5, 'Box', 2, null, 2)), array());
	pg_assert_same(0.0, $state['left']);
	pg_assert_contains('refunded before it was sent', erp_waybill_units_none_text($state));
}

// What left is asked of the whole address: the line none of which left waits.
function test_erp_waybill_units_a_line_that_did_not_leave_waits()
{
	$lines = array(1 => array(5, 'Wardrobe', 1, 1), 2 => array(6, 'Table', 1, 0));

	pg_assert_same(array('Wardrobe 1'), _erp_waybill_units_next(_erp_waybill_units_of($lines, array())));
	pg_assert_same(array('Table 1'), _erp_waybill_units_next(_erp_waybill_units_of($lines, array(_erp_waybill_units_note(1, array(array(5, 'Wardrobe', 1)))))));
}

// A unit refunded after its note stays on it and is not missing; one that
// came back had been delivered, so its note keeps holding it.
function test_erp_waybill_units_refunded_after_the_note()
{
	$all = _erp_waybill_units_note(1, array(array(5, 'Box', 10)));

	$state = _erp_waybill_units_of(array(1 => array(5, 'Box', 10, null, 2)), array($all));
	pg_assert_same(0.0, $state['left']);
	pg_assert_same('10 of 10 on a note', erp_waybill_units_text($state));

	$state = _erp_waybill_units_of(array(1 => array(5, 'Box', 10, 10, 2, 2)), array($all));
	pg_assert_same(0.0, $state['left'], 'the return of a noted unit frees none');

	$state = _erp_waybill_units_of(array(1 => array(5, 'Box', 10, null, 1)), array(_erp_waybill_units_note(1, array(array(5, 'Box', 6)))));
	pg_assert_same(array('Box 3'), _erp_waybill_units_next($state));
	pg_assert_same('6 of 9 on a note', erp_waybill_units_text($state));
}

// The sum is judged over the note's lines together and refused with figures.
function test_erp_waybill_units_refusal_names_the_figures()
{
	$state = _erp_waybill_units_of(array(1 => array(5, 'Box', 10, null, 1)), array(_erp_waybill_units_note(1, array(array(5, 'Box', 6)))));
	$line = function ($quantity, $product_id = 5, $description = 'Box', $unit = 'C62') {
		return array('product_id' => $product_id, 'description' => $description, 'quantity' => (float) $quantity, 'unit_code' => $unit);
	};

	pg_assert_same('', erp_waybill_units_refusal($state, array($line(3)))['code']);
	pg_assert_same('', erp_waybill_units_refusal($state, array($line(1), $line(2)))['code']);

	$refusal = erp_waybill_units_refusal($state, array($line(1), $line(3)), array(0, 2));
	pg_assert_same('too_many', $refusal['code']);
	pg_assert_same('lines[2][quantity]', $refusal['field'], 'the box it was typed in');
	pg_assert_contains('Line 3: 3 of Box can still go on a delivery note, not 4. Ordered: 10, refunded before it was sent: 1, on delivery notes already: 6.', $refusal['error']);

	pg_assert_same('too_many', erp_waybill_units_refusal($state, array($line(4, 0, ' box ')))['code'], 'a line without its product is known by its words');
	pg_assert_same('not_ordered', erp_waybill_units_refusal($state, array($line(1, 9, 'Lid')))['code']);
	pg_assert_same('', erp_waybill_units_refusal($state, array($line(3), $line(1, 0, 'Pallet')))['code'], 'a pallet is no goods of the order');
}

// Weighed goods cannot be counted against pieces: such a line takes all that
// is left, as does a note in words of its own.
function test_erp_waybill_units_that_cannot_be_counted()
{
	$cheese = array(1 => array(5, 'Cheese', 3));
	$weighed = array('product_id' => 5, 'description' => 'Cheese', 'quantity' => 7.2, 'unit_code' => 'KGM');

	pg_assert_same('', erp_waybill_units_refusal(_erp_waybill_units_of($cheese, array()), array($weighed))['code']);
	pg_assert_same(0.0, _erp_waybill_units_of($cheese, array(_erp_waybill_units_note(1, array(array(5, 'Cheese', 7.2, 'KGM')))))['left']);
	pg_assert_same(1.0, _erp_waybill_units_of($cheese, array(_erp_waybill_units_note(1, array(array(5, 'Cheese', 2, 'BX')))))['left'], 'a box is counted');
	pg_assert_same(0.0, _erp_waybill_units_of($cheese, array(_erp_waybill_units_note(1, array(array(0, 'Goods as ordered', 1)))))['left']);

	$half = _erp_waybill_units_of($cheese, array(_erp_waybill_units_note(1, array(array(5, 'Cheese', 0.5)))));
	pg_assert_same(array('Cheese 2.5'), _erp_waybill_units_next($half));
}

// An order older than the reader answers for has no figures: one note, as
// before. The same product on two lines is one stock of units.
function test_erp_waybill_units_not_known_and_one_product_twice()
{
	pg_assert_same(null, _erp_waybill_units_of(array(1 => array(5, 'Box', 10)), array(), 200));

	$twice = array(1 => array(5, 'Shirt', 2), 2 => array(5, 'Shirt', 3));
	pg_assert_same(array('Shirt 2', 'Shirt 3'), _erp_waybill_units_next(_erp_waybill_units_of($twice, array())));
	pg_assert_same(array('Shirt 2'), _erp_waybill_units_next(_erp_waybill_units_of($twice, array(_erp_waybill_units_note(1, array(array(5, 'Shirt', 3)))))));

	$colours = array(1 => array(5, 'Shirt', 1), 2 => array(6, 'Shirt', 1));
	$state = _erp_waybill_units_of($colours, array(_erp_waybill_units_note(1, array(array(0, 'Shirt', 1), array(0, 'Shirt', 1)))));
	pg_assert_same(0.0, $state['left'], 'two products with one description');
}
