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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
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

// A line whose proof the buyer has not approved is not made yet: the note of
// the goods that can go leaves it off, and says so.
function test_erp_waybill_units_a_line_that_waits_for_its_proof()
{
	$items = _erp_waybill_units_items(array(1 => array(5, 'Printed shirt', 2), 2 => array(6, 'Mug', 3), 3 => array(5, 'Printed shirt', 1)));
	$units = function (array $waits, array $sent = array()) {
		$read = array();

		foreach (array(1 => 2, 2 => 3, 3 => 1) as $id => $ordered) {
			$read[] = array('id' => $id, 'quantity' => $ordered, 'shipped_quantity' => $sent[$id] ?? 0, 'show_shipped_quantity' => isset($sent[$id]) ? 1 : 0, 'refunded' => 0, 'returned' => 0);
		}

		$units = pg_units_to_send(array('type' => '', 'order_date' => 99900000), $read, 100000000, 90);

		foreach ($waits as $id) {
			$units[$id]['proof_waits'] = true;
		}

		return $units;
	};

	$state = erp_waybill_units_state($items, $units(array(1, 3)), array());
	pg_assert_same(array('Mug 3'), _erp_waybill_units_next($state));
	pg_assert_same(array(6.0, 3.0), array($state['left'], $state['offered']), 'the shirts stay to be noted');
	pg_assert_contains('Printed shirt', erp_waybill_units_waits_text($state));

	// The same shirt twice, one of them approved.
	$state = erp_waybill_units_state($items, $units(array(1)), array());
	pg_assert_same(array('Mug 3', 'Printed shirt 1'), _erp_waybill_units_next($state));

	// Approved, or sent all the same: the figures of before.
	$state = erp_waybill_units_state($items, $units(array()), array());
	pg_assert_same(array('Printed shirt 2', 'Mug 3', 'Printed shirt 1'), _erp_waybill_units_next($state));
	pg_assert_same('', erp_waybill_units_waits_text($state));
	$state = erp_waybill_units_state($items, $units(array(1, 3), array(1 => 1, 2 => 0, 3 => 0)), array());
	pg_assert_same(array('Printed shirt 1'), _erp_waybill_units_next($state), 'what left is what the note says');

	// Nothing else is left to go: the address is held until the approval.
	$state = erp_waybill_units_state($items, $units(array(1, 3)), array(_erp_waybill_units_note(1, array(array(6, 'Mug', 3)))));
	pg_assert_same(array(), _erp_waybill_units_next($state));
	pg_assert_same(array(true, 3.0, 0.0), array($state['held'], $state['left'], $state['offered']));
	pg_assert_contains('Printed shirt', erp_waybill_units_waits_text($state));
	pg_assert_same(false, erp_waybill_units_state($items, $units(array(1)), array())['held']);

	// One unit of the waiting line left with a reason and is noted: its other
	// unit waits, and the note of it takes nothing from the line beside it.
	$state = erp_waybill_units_state($items, $units(array(1), array(1 => 1, 2 => 0, 3 => 0)), array(_erp_waybill_units_note(1, array(array(5, 'Printed shirt', 1)))));
	pg_assert_same(array('Mug 3', 'Printed shirt 1'), _erp_waybill_units_next($state));

	pg_assert_contains('pg_order_proof_line_waits_sql(', pg_test_function_source('erp_waybill_units_of_orders'));
	pg_assert_contains('erp_waybill_units_waits_text(', pg_test_function_source('erp_waybill_form_source'));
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
	pg_assert_contains('Line 3: at most 3 of Box, not 4. Ordered 10, refunded unsent 1, on delivery notes 6.', $refusal['error']);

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

// The screens' reading of an order: its lines (line id => product id, name,
// ordered, address), its notes, and what the reader says of each line.
function _erp_waybill_units_addresses(array $lines, array $waybills, array $sent = array(), array $waits = array(), $age = 0)
{
	$recipients = array();
	$items = array();
	$read = array();

	foreach (array(11 => 'Anna', 12 => 'Bram') as $id => $name) {
		$recipients[] = array('id' => (string) $id, 'ship_to_name' => $name, 'first_name' => $name, 'last_name' => 'Visser', 'company' => '',
			'address_1' => 'Kade ' . $id, 'address_2' => '', 'district' => '', 'city' => 'Rotterdam', 'state' => '', 'zip_code' => '3011 AA', 'country' => 'NL');
	}

	foreach ($lines as $id => $line) {
		$items[] = array('ship_to_id' => (string) $line[3]) + _erp_waybill_units_items(array($id => $line))[0];
		$read[] = array('id' => $id, 'quantity' => $line[2], 'shipped_quantity' => $sent[$id] ?? 0, 'show_shipped_quantity' => isset($sent[$id]) ? 1 : 0);
	}

	$units = pg_units_to_send(array('type' => '', 'order_date' => 100000000 - $age * 86400), $read, 100000000, 90);

	foreach ($waits as $id) {
		$units[$id]['proof_waits'] = true;
	}

	return erp_waybill_addresses($items, $recipients, $waybills, $units);
}

function _erp_waybill_units_step()
{
	return array('label' => 'Delivery Note', 'state' => 'ready', 'title' => '', 'facts' => array(), 'action' => 'waybill', 'reason' => 'One note.',
		'links' => array(array('label' => 'Write it on the form', 'url' => 'add_erp_waybill.php?order_id=5')));
}

// One address in two parts: the card shows its note and offers the rest, and
// a second click on the first note's button finds another action.
function test_erp_waybill_units_card_of_one_address()
{
	$boxes = array(1 => array(5, 'Box', 10, 11));
	$first = _erp_waybill_units_note(31, array(array(5, 'Box', 8)));

	pg_assert_same(false, _erp_waybill_units_addresses($boxes, array(), array(1 => 8))['several'], 'no note yet: the step as it was');

	$read = _erp_waybill_units_addresses($boxes, array($first), array(1 => 8));
	$step = erp_waybill_addresses_step(_erp_waybill_units_step(), $read, true);
	pg_assert_same('ready', $step['state']);
	pg_assert_same('waybill:11-31', $step['action']);
	pg_assert_same(11, (int) substr($step['action'], strlen('waybill:')), 'the endpoint reads the address');
	pg_assert_same('8 of 10 on a note', $step['rows'][0]['missing']);
	pg_assert_same('DN31', $step['rows'][0]['links'][0]['label']);
	pg_assert_contains('Units on no note yet: 2.', $step['reason']);
	pg_assert_same('', $step['title'], 'one address is not counted');

	pg_assert_same(array('fill', 11), array_values(array_slice(erp_waybill_address_pick($read, 0), 0, 2)), 'New Delivery Note fills the rest');
	pg_assert_same('#7 · 8 of 10 on a note', str_replace(erp_order_picker_label(array('order_number' => '7')), '#7',
		erp_waybill_open_order_label(erp_waybill_open_orders_take(array(array('id' => '5', 'order_number' => '7', 'noted' => '1')), array(5 => $read))[0])));

	$both = _erp_waybill_units_addresses($boxes, array($first, _erp_waybill_units_note(32, array(array(5, 'Box', 2)))), array(1 => 10));
	$step = erp_waybill_addresses_step(_erp_waybill_units_step(), $both, true);
	pg_assert_same('done', $step['state']);
	pg_assert_same(array('DN31', 'PDF', 'DN32', 'PDF'), array_column($step['rows'][0]['links'], 'label'));
	pg_assert_same('', $step['rows'][0]['missing']);
	pg_assert_same('note', erp_waybill_address_pick($both, 0)['do']);

	$whole = _erp_waybill_units_addresses($boxes, array(_erp_waybill_units_note(33, array(array(5, 'Box', 10)))));
	pg_assert_same(false, $whole['several'], 'all on one note: as before');
	pg_assert_same('DN33', $whole['waybill']['full_number']);
}

// Two addresses, one of them in part: it counts as not done.
function test_erp_waybill_units_card_of_two_addresses()
{
	$lines = array(1 => array(5, 'Box', 10, 11), 2 => array(5, 'Box', 4, 12));
	$notes = array(_erp_waybill_units_note(31, array(array(5, 'Box', 8))), array('ship_to_id' => '12') + _erp_waybill_units_note(32, array(array(5, 'Box', 4))));

	$read = _erp_waybill_units_addresses($lines, $notes);
	$step = erp_waybill_addresses_step(_erp_waybill_units_step(), $read, true);
	pg_assert_same('1 / 2', $step['title']);
	pg_assert_same('waybill:11-31', $step['action']);
	pg_assert_same(array('8 of 10 on a note', ''), array_column($step['rows'], 'missing'));
	pg_assert_contains('8 of 10 on a note', erp_waybill_address_choices($read, 'add_erp_waybill.php?order_id=5'));

	$later = array('label' => 'e-Delivery Note', 'state' => 'later', 'title' => '', 'facts' => array(), 'action' => '', 'reason' => '', 'links' => array());
	$notes[] = _erp_waybill_units_note(33, array(array(5, 'Box', 2)));
	$notes[0]['edoc_external_id'] = 'E-1';
	$send = erp_waybill_addresses_send_step($later, _erp_waybill_units_addresses($lines, $notes), true, 'Acme');
	pg_assert_same('1 / 3', $send['title'], 'each note is sent by itself, two of them for one address');
	pg_assert_same('ewaybill:33', $send['action']);
}

// The print says which part it is only once there is another.
function test_erp_waybill_units_part_of_the_order()
{
	$notes = array(array('id' => '31', 'ship_to_id' => '11'), array('id' => '32', 'ship_to_id' => '12'), array('id' => '33', 'ship_to_id' => '11'));

	pg_assert_same(array(31 => 1, 33 => 2), erp_waybill_parts($notes, 11));
	pg_assert_same(array(32 => 0), erp_waybill_parts($notes, 12), 'the only one of its address');
	pg_assert_same(array(), erp_waybill_parts($notes, 0), 'a note of the whole order has no parts');
	pg_assert_contains('{{waybill.part}}', erp_waybill_default_template());
}

// The writer and the API ask the same rule, before a number is taken and
// before a rehearsal ends.
function test_erp_waybill_units_writer_and_api_ask()
{
	$body = pg_test_function_source('erp_waybill_create_locked');
	$ask = strpos($body, 'erp_waybill_units_refusal(');
	pg_assert_true(($ask !== false) && ($ask < strpos($body, 'erp_next_number(')));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
	$ask = strpos($source, 'erp_waybill_units_refusal(');
	pg_assert_true(($ask !== false) && ($ask < strpos($source, "api_dry_run_stop('created', 'erp_waybill'")));
	pg_assert_contains("=== 'nothing_left'", $source);
	pg_assert_same(3, substr_count($source, "'proof_not_approved'"), 'the address, the lines in a rehearsal, and the writer');
}

// A note never lists goods whose proof is not approved, whoever types them.
function test_erp_waybill_units_refusal_of_goods_that_wait()
{
	$items = _erp_waybill_units_items(array(1 => array(5, 'Printed shirt', 2), 2 => array(6, 'Mug', 3)));
	$units = pg_units_to_send(array('type' => '', 'order_date' => 99900000), array(
		array('id' => 1, 'quantity' => 2, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0),
		array('id' => 2, 'quantity' => 3, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0),
	), 100000000, 90);
	$units[1]['proof_waits'] = true;
	$line = function ($quantity, $product_id, $description, $unit = 'C62') {
		return array('product_id' => $product_id, 'description' => $description, 'quantity' => (float) $quantity, 'unit_code' => $unit);
	};

	$state = erp_waybill_units_state($items, $units, array());
	pg_assert_same('', erp_waybill_units_refusal($state, array($line(3, 6, 'Mug')))['code']);
	pg_assert_same('too_many', erp_waybill_units_refusal($state, array($line(4, 6, 'Mug')))['code'], 'beyond the order is said as before');

	$refusal = erp_waybill_units_refusal($state, array($line(3, 6, 'Mug'), $line(1, 5, 'Printed shirt')), array(0, 3));
	pg_assert_same(array('proof_waits', 'lines[3][quantity]'), array($refusal['code'], $refusal['field']));
	pg_assert_contains('Printed shirt', $refusal['error']);
	pg_assert_same('proof_waits', erp_waybill_units_refusal($state, array($line(1, 0, 'printed shirt')))['code'], 'known by its words');
	pg_assert_same('proof_waits', erp_waybill_units_refusal($state, array($line(0.5, 5, 'Printed shirt', 'KGM')))['code'], 'weighed');
	pg_assert_same('proof_waits', erp_waybill_units_refusal($state, array($line(1, 0, 'Goods as ordered')))['code'], 'it would stand for all of them');

	$held = erp_waybill_units_state($items, $units, array(_erp_waybill_units_note(1, array(array(6, 'Mug', 3)))));
	pg_assert_same('proof_waits', erp_waybill_units_refusal($held, array($line(1, 0, 'Pallet')))['code']);

	// One of the two was sent with a reason: that one goes on a note.
	$units[1] = array('sent' => 1, 'to_send' => 1) + $units[1];
	$state = erp_waybill_units_state($items, $units, array());
	pg_assert_same('', erp_waybill_units_refusal($state, array($line(1, 5, 'Printed shirt')))['code']);
	pg_assert_same('proof_waits', erp_waybill_units_refusal($state, array($line(2, 5, 'Printed shirt')))['code']);
}

// Units that are not known, or a counter sale's: one note lists every line,
// so one waiting line holds it.
function test_erp_waybill_units_held()
{
	$items = _erp_waybill_units_items(array(1 => array(5, 'Printed shirt', 2), 2 => array(6, 'Mug', 3)));

	pg_assert_same(null, erp_waybill_units_held($items, array(), null));
	pg_assert_same(null, erp_waybill_units_held($items, array(1 => array('known' => false), 2 => array('known' => false)), null));

	$held = erp_waybill_units_held($items, array(1 => array('known' => false, 'proof_waits' => true)), null);
	pg_assert_same(array('names' => array('Printed shirt'), 'ships' => true, 'absent' => array()), $held);
	pg_assert_contains('Ship it all the same', erp_waybill_units_held_text($held));

	pg_assert_same(null, erp_waybill_units_held($items, array(1 => array('known' => true, 'sent' => 1, 'to_send' => 1, 'proof_waits' => true), 2 => array('known' => false)), null), 'sent all the same, with a reason');

	$held = erp_waybill_units_held($items, array(1 => array('known' => false, 'proof_waits' => true, 'counter' => true)), null);
	pg_assert_same(false, $held['ships'], 'a counter sale has no shipment to release');
	pg_assert_true(strpos(erp_waybill_units_held_text($held), 'Ship it all the same') === false);

	pg_assert_contains('erp_waybill_units_held(', pg_test_function_source('erp_waybill_order_address'));
}

// The step of an order in parts whose rest waits: no button, and why.
function test_erp_waybill_units_card_of_a_held_address()
{
	$first = _erp_waybill_units_note(31, array(array(6, 'Mug', 3)));
	$read = _erp_waybill_units_addresses(array(1 => array(5, 'Printed shirt', 2, 11), 2 => array(6, 'Mug', 3, 11)), array($first), array(), array(1));
	pg_assert_same(array('Printed shirt'), $read['rows'][0]['held']['names']);

	$step = erp_waybill_addresses_step(_erp_waybill_units_step(), $read, true);
	pg_assert_same(array('blocked', '', 'waybill', array()), array($step['state'], $step['action'], $step['disabled_action'], $step['links']));
	pg_assert_contains('Printed shirt', $step['reason']);
	pg_assert_contains('3 of 5 on a note', $step['rows'][0]['missing']);

	// Of two addresses the one that can go is next, whatever its place.
	$lines = array(1 => array(5, 'Printed shirt', 2, 11), 2 => array(6, 'Mug', 3, 12));
	$read = _erp_waybill_units_addresses($lines, array(), array(), array(1));
	pg_assert_same(array(12, 11), $read['missing']);
	$step = erp_waybill_addresses_step(_erp_waybill_units_step(), $read, true);
	pg_assert_same(array('ready', 'waybill:12', '0 / 2'), array($step['state'], $step['action'], $step['title']));
	pg_assert_same(array('Waiting for proof approval', 'No delivery note yet'), array_column($step['rows'], 'missing'));

	$choices = erp_waybill_address_choices($read, 'add_erp_waybill.php?order_id=5');
	pg_assert_contains('&amp;ship_to_id=12', $choices);
	pg_assert_true(strpos($choices, 'ship_to_id=11') === false, 'a held address is no link');
	pg_assert_contains('Waiting for proof approval', $choices);
	pg_assert_same(1, substr_count($choices, 'Lines: '), 'nothing can go on the held one');

	// Both wait: both are named.
	$read = _erp_waybill_units_addresses($lines, array(), array(), array(1, 2));
	$step = erp_waybill_addresses_step(_erp_waybill_units_step(), $read, true);
	pg_assert_same('blocked', $step['state']);
	pg_assert_contains('Printed shirt, Mug', $step['reason']);
	$card = erp_waybill_addresses_invoice_card($read, 7, true, true);
	pg_assert_contains('Printed shirt, Mug', $card);
	pg_assert_true(strpos($card, 'add_erp_waybill.php') === false, 'no button that refuses');

	// An order whose units are not known: the waiting line holds its address.
	$read = _erp_waybill_units_addresses($lines, array(), array(), array(1), 200);
	pg_assert_same(array(12, 11), $read['missing']);
}

// Goods that are not in the shop, on pre-order or on back order: three of
// five came, the note lists those; the rest goes on the next one once it has
// come.
function test_erp_waybill_units_goods_not_in_the_shop()
{
	$items = _erp_waybill_units_items(array(1 => array(5, 'Novel', 5)));
	$units = pg_units_to_send(array('type' => '', 'order_date' => 99900000), array(
		array('id' => 1, 'quantity' => 5, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0),
	), 100000000, 90);
	$line = function ($quantity, $product_id, $description) {
		return array('product_id' => $product_id, 'description' => $description, 'quantity' => (float) $quantity, 'unit_code' => 'C62');
	};

	$units[1]['stock_waits'] = 2;
	$state = erp_waybill_units_state($items, $units, array());
	pg_assert_same(array(3), array_column($state['lines'], 'quantity'));
	pg_assert_same(array(false, array(), array('p5' => 'Novel')), array($state['held'], $state['waits'], $state['absent']));
	pg_assert_contains('not in the shop yet: Novel', erp_waybill_units_waits_text($state));
	pg_assert_same('', erp_waybill_units_refusal($state, array($line(3, 5, 'Novel')))['code']);
	$refusal = erp_waybill_units_refusal($state, array($line(4, 5, 'Novel')));
	pg_assert_same(array('goods_wait', 'lines[0][quantity]'), array($refusal['code'], $refusal['field']));
	pg_assert_contains('At most 3', $refusal['error']);
	pg_assert_same('goods_wait', erp_waybill_units_refusal($state, array($line(1, 0, 'Goods as ordered')))['code'], 'it would stand for all of them');

	// The three left on a note and are out; the two still wait.
	$first = _erp_waybill_units_note(1, array(array(5, 'Novel', 3)));
	$units[1] = array('sent' => 3, 'to_send' => 2) + $units[1];
	$state = erp_waybill_units_state($items, $units, array($first));
	pg_assert_same(array(true, array()), array($state['held'], $state['lines']));
	$held = erp_waybill_units_held($items, $units, $state);
	pg_assert_same('goods_wait', erp_waybill_units_held_code($held));
	pg_assert_contains('Not in the shop yet: Novel', erp_waybill_units_held_text($held));
	pg_assert_same('goods_wait', erp_waybill_units_refusal($state, array($line(2, 5, 'Novel')))['code']);

	// They came.
	unset($units[1]['stock_waits']);
	$state = erp_waybill_units_state($items, $units, array($first));
	pg_assert_same(array(2), array_column($state['lines'], 'quantity'));

	// A proof that waits is told before the stock.
	$units[1] = array('stock_waits' => 2, 'proof_waits' => true) + $units[1];
	$state = erp_waybill_units_state($items, $units, array($first));
	pg_assert_same('proof_waits', erp_waybill_units_refusal($state, array($line(2, 5, 'Novel')))['code']);

	// A counter sale takes one note, so it waits with the whole of it.
	$held = erp_waybill_units_held($items, array(1 => array('known' => false, 'counter' => true, 'stock_waits' => 1)), null);
	pg_assert_same(array('Novel'), $held['absent']);
	pg_assert_same('goods_wait', erp_waybill_units_held_code($held));
}

// The API answers goods that are not in the shop with a code of their own.
function test_erp_waybill_units_api_code_of_goods_not_in_the_shop()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
	pg_assert_same(3, substr_count($source, "'goods_not_in_shop'"), 'the address, the lines in a rehearsal, and the writer');
	pg_assert_contains('goods_not_in_shop', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api.php'));
}

// The one note of a counter sale leaves off what was given back before it was
// handed over.
function test_erp_waybill_units_counter_sale_refunded_before_the_hand_over()
{
	$items = _erp_waybill_units_items(array(1 => array(5, 'Sofa', 4), 2 => array(6, 'Lamp', 2), 3 => array(7, 'Rug', 1)));
	$whole = function (array $items) {
		return array('units' => null) + erp_waybill_order_deliveries($items, array());
	};
	$counter = function ($refunded) {
		return array('known' => false, 'counter' => true, 'refunded' => $refunded);
	};

	$note = erp_waybill_units_counter_delivery($whole($items), array(1 => $counter(1), 2 => $counter(2)));
	pg_assert_same(array('Sofa' => 3, 'Rug' => 1), array_column($note['lines'], 'quantity', 'description'));
	pg_assert_same(array('1', '3'), array_column($note['items'], 'id'), 'the items stay beside their lines');
	pg_assert_same('', $note['code']);

	pg_assert_same($whole($items), erp_waybill_units_counter_delivery($whole($items), array()), 'nothing was given back');

	$none = erp_waybill_units_counter_delivery($whole(array($items[1])), array(2 => $counter(2)));
	pg_assert_same(array('no_goods', array()), array($none['code'], $none['lines']));
	pg_assert_contains('refunded before it was sent', $none['error']);

	pg_assert_contains('erp_waybill_units_counter_delivery(', pg_test_function_source('erp_waybill_order_address'));
	pg_assert_contains('erp_waybill_units_counter_delivery(', pg_test_function_source('erp_invoice_waybill_orders_left'));
	pg_assert_contains("'refunded' => ", pg_test_function_source('erp_waybill_units_of_orders'));
}
