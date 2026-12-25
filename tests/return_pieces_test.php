<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/return_pieces.php: which of several personalised
 * pieces of an order line a return sends back.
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

// Three cups with three texts, none of them in a return.
function return_pieces_test_line($change = array())
{
	return $change + array('id' => 7, 'name' => 'Cup', 'quantity' => 3, 'returnable' => 3, 'forms' => 3,
		'texts' => array(1 => 'Name: Ada', 2 => 'Name: Bo & Co', 3 => 'Name: Cem'), 'pieces_held' => array());
}

function return_pieces_test_check($quantity, $sent, $ask = true, $change = array())
{
	return pg_return_pieces_check(array('ok' => true, 'error' => '', 'lines' => array(7 => $quantity)),
		array(7 => return_pieces_test_line($change)), array(7 => $sent), $ask);
}

function test_return_pieces_the_stored_list()
{
	pg_assert_same(array(1, 3), pg_return_pieces_list('3,1,3'), 'sorted, once each');
	pg_assert_same(array(2), pg_return_pieces_list(array('2', '0', '-1', 'x', '1.5', array(4))), 'whole numbers from 1');
	pg_assert_same(array(), pg_return_pieces_list(null), 'NULL is not said');
	pg_assert_same('1,3', pg_return_pieces_text(array('3', '1')), 'as it is stored');
	pg_assert_same(null, pg_return_pieces_text(array()), 'nothing said is NULL');
	pg_assert_same(291, strlen(pg_return_pieces_text(range(1, 100))), 'the largest line of today does not fit VARCHAR(255)');
	pg_assert_same(null, pg_return_pieces_text(range(100000, 120000)), 'a list the column would cut is not stored cut');
}

function test_return_pieces_a_customer_is_asked()
{
	$none = return_pieces_test_check(1, array());
	pg_assert_same(false, $none['ok'], 'one of three, no tick: asked');
	pg_assert_same(array(), $none['lines'], 'nothing is recorded');
	pg_assert_same(array(7 => array(2)), return_pieces_test_check(1, array('2'))['pieces'], 'the ticked one');
	pg_assert_same(false, return_pieces_test_check(2, array(2))['ok'], 'one tick for two pieces');
	pg_assert_same(array(7 => array(1, 2, 3)), return_pieces_test_check(3, array())['pieces'], 'all come back: known without asking');
	pg_assert_same(array(7 => array(3)), return_pieces_test_check(1, array(), true, array('pieces_held' => array(1, 2)))['pieces'], 'the last one left');
}

function test_return_pieces_staff_may_leave_it_open()
{
	$open = return_pieces_test_check(1, array(), false);
	pg_assert_true($open['ok'], 'recorded');
	pg_assert_same(array(7 => array()), $open['pieces'], 'as not said');
}

function test_return_pieces_wrong_ones_are_refused_for_everybody()
{
	foreach (array(true, false) as $ask) {
		pg_assert_same(false, return_pieces_test_check(1, array(1, 2), $ask)['ok'], 'more ticks than pieces');
		pg_assert_same(false, return_pieces_test_check(1, array(4), $ask)['ok'], 'no such piece');
		pg_assert_same(false, return_pieces_test_check(1, array(1), $ask, array('pieces_held' => array(1)))['ok'], 'on another return');
		pg_assert_same(false, return_pieces_test_check(1, array(1), $ask, array('forms' => 1))['ok'], 'one form for the line');
	}
}

// A line without forms, with one form, or with pieces nobody was asked about.
function test_return_pieces_other_lines_are_never_asked()
{
	foreach (array(array('forms' => 0), array('forms' => 1), array('quantity' => 120, 'returnable' => 120, 'forms' => 100)) as $change) {
		$checked = return_pieces_test_check(2, array(), true, $change);
		pg_assert_true($checked['ok'], json_encode($change));
		pg_assert_same(array(7 => array()), $checked['pieces'], 'not said');
	}

	$refused = array('ok' => false, 'error' => 'No.', 'lines' => array());
	pg_assert_same('No.', pg_return_pieces_check($refused, array(), array(), true)['error'], 'a refusal of the quantities stays');
}

function test_return_pieces_ticks_fill_an_empty_quantity()
{
	pg_assert_same(array(7 => 2, 8 => '1'), pg_return_pieces_quantities(array(7 => '0', 8 => '1'), array(7 => array('1', '3'))), 'two ticks, box at 0');
	pg_assert_same(array(7 => 1), pg_return_pieces_quantities(array(7 => ''), array(7 => array('2'))), 'an emptied box');
	pg_assert_same(array(7 => '3'), pg_return_pieces_quantities(array(7 => '3'), array(7 => array('2'))), 'a typed quantity stays');
	pg_assert_same('x', pg_return_pieces_quantities('x', array(7 => array('2'))), 'no list is left to its check');
}

// The same form sent twice is one return; another piece is another return.
function test_return_pieces_another_piece_is_no_repeat()
{
	$recent = array(array('id' => 5, 'reason' => 'damaged', 'customer_note' => '', 'requested_at' => 100,
		'items' => array(array('order_item_id' => 7, 'quantity' => 1, 'pieces' => array(1)))));

	pg_assert_same(5, pg_return_repeat_of($recent, 'damaged', '', array(7 => '1'), 110, array(7 => array('1'))), 'the same cup');
	pg_assert_same(0, pg_return_repeat_of($recent, 'damaged', '', array(7 => '1'), 110, array(7 => array('2'))), 'the next cup');
	pg_assert_same(5, pg_return_repeat_of($recent, 'damaged', '', array(7 => '1'), 110), 'nothing said');
}

function test_return_pieces_what_a_line_tells()
{
	pg_assert_same(array('Piece 2 – Name: Bo & Co'), pg_return_pieces_told(return_pieces_test_line(array('pieces' => array(2)))), 'the piece and its text');
	pg_assert_same(array('Name: Ada'), pg_return_pieces_told(array('forms' => 1, 'texts' => array(1 => 'Name: Ada'))), 'one form: its text alone');
	pg_assert_same(array(), pg_return_pieces_told(return_pieces_test_line()), 'not said');
	pg_assert_same(1, count(pg_return_pieces_told(array('forms' => 0, 'texts' => array(), 'pieces' => array(2)))), 'erased texts leave the number');
	pg_assert_same('<li>Pen × 2</li>', pg_return_line_html(array('name' => 'Pen', 'quantity' => 2)), 'a line without a form reads as before');
	pg_assert_contains('Bo &amp; Co', pg_return_line_html(return_pieces_test_line(array('pieces' => array(2)))), 'escaped');
	pg_assert_true(pg_return_pieces_unsaid(array('forms' => 3, 'quantity' => 1)), 'staff are told it is open');
	pg_assert_same(false, pg_return_pieces_unsaid(array('forms' => 1, 'quantity' => 1)), 'nothing to say with one form');
}

function test_return_pieces_answers_in_one_line()
{
	$row = function ($piece, $field, $label, $data, $more = array()) {
		return $more + array('quantity_number' => $piece, 'form_field_id' => $field, 'label' => $label, 'name' => 'stored', 'field_type' => 'text box',
			'data' => $data, 'data_type' => 'standard', 'editor' => 0, 'file_name' => null);
	};

	$answers = pg_return_pieces_answers(array($row(1, 1, 'Name:', "Ada\nLovelace"), $row(1, 2, '', 'Red'), $row(1, 2, '', 'Blue'),
		$row(2, 1, 'Name:', ' '), $row(3, 3, 'Photo', '', array('file_name' => 'cat.jpg'))));

	pg_assert_same(array(1 => 'Name: Ada Lovelace · stored: Red, Blue', 3 => 'Photo: cat.jpg'), $answers, 'fields, several values, a file; an empty answer says nothing');
}

function test_return_pieces_the_form()
{
	$html = pg_return_pieces_form_html(return_pieces_test_line(array('pieces_held' => array(1), 'returnable' => 2)), array(3));

	pg_assert_same(2, substr_count($html, 'type="checkbox"'), 'a tick a piece that is free');
	pg_assert_contains('value="3" name="pieces[7][]" checked', $html, 'the tick comes back');
	pg_assert_contains('Name: Ada', $html, 'the one in a return is named');
	pg_assert_contains('Bo &amp; Co', $html, 'escaped');
	pg_assert_contains('name="piece_7_2"', pg_return_pieces_form_html(return_pieces_test_line(), array(), true), 'flat names on the panel');
	pg_assert_same('', pg_return_pieces_form_html(array('id' => 7, 'returnable' => 2), array()), 'no form: as before');
	$one = pg_return_pieces_form_html(array('id' => 7, 'returnable' => 2, 'forms' => 1, 'texts' => array(1 => 'Name: Ada')), array());
	pg_assert_contains('Name: Ada', $one, 'one form: its text');
	pg_assert_same(false, strpos($one, 'checkbox'), 'and nothing to tick');
	pg_assert_same(array(7 => array(1, 3)), pg_return_pieces_posted(array(return_pieces_test_line()), array('piece_7_1' => '1', 'piece_7_3' => '1', 'piece_7_9' => '1')), 'the panel form is read back');
}

// The designed order page: under the name in a saved design, or at the row's
// end where a design prints no name.
function test_return_pieces_the_designed_form()
{
	$row = function ($cells) {
		return array('type' => 'loop_area', 'props' => array('source' => 'order.return_delivery_lines'), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'tr'), 'children' => $cells)));
	};
	$ctx = array('action' => '/x', 'token' => '', 'order_id' => 1, 'send_to' => '/');
	$name = array('type' => 'semantic', 'props' => array('tag' => 'td', '_bindings' => array('text' => '__return_item_name')), 'children' => array());

	foreach (array(array($name), array(array('type' => 'semantic', 'props' => array('tag' => 'td'), 'children' => array()))) as $cells) {
		$tree = $row($cells);
		pg_sw_order_return_form_wire($tree, $ctx);
		pg_assert_same(1, substr_count(json_encode($tree), '"text":"__return_item_pieces_html"'), 'once');
	}

	$rows = pg_sw_list_order_return_form_rows(array(array('ship_to_id' => 3, 'lines' => array(return_pieces_test_line()))),
		array('ship_to_id' => 3, 'reason' => '', 'note' => '', 'qty' => array(), 'pieces' => array(7 => array(2))));
	pg_assert_contains('value="2" name="pieces[7][]" checked', $rows['order.return_delivery_lines'][3][0]['__return_item_pieces_html'], 'with the ticks of a refused request');
}

// Drawn as the order page draws it: the ticks are markup, not words.
function test_return_pieces_the_designed_form_is_drawn()
{
	$form = array('action' => '/order_return.php', 'send_to' => '/order', 'token' => '', 'order_id' => 1);
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => pg_sw_part_order_return_form());
	pg_sw_order_return_form_wire($tree, $form);
	$plain = array('id' => 8, 'name' => 'Box', 'quantity' => 1, 'returnable' => 1);
	$rows = pg_sw_list_order_return_form_rows(array(array('ship_to_id' => 3, 'label' => '', 'deadline' => '', 'lines' => array(return_pieces_test_line(), $plain))));
	$scope = pg_sw_finish_open(array('sid' => 47, 'kind' => 'order_view'));

	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_sw_list_publish('order', pg_sw_list_order_rows(array(), array(), array(), array()) + $rows);
		$html = pg_sw_sweep_tokens(pg_sw_fill_longest($html, array('__ship_to_key' => '0', '__return_form' => '')));
	} finally {
		pg_sw_finish_close();
	}

	$html = pg_sw_finish_widget_html($html, $scope);

	pg_assert_same(3, substr_count($html, 'name="pieces[7][]"'), 'three ticks');
	pg_assert_same(0, substr_count($html, 'pieces[8]'), 'none on the line without a form');
	pg_assert_contains('Name: Bo &amp; Co', $html, 'the texts, escaped once');
}

// A counter sale's stock is asked with the quantity the ticks stand for, as
// the return is recorded with it.
function test_return_pieces_the_ticks_count_for_the_stock_too()
{
	$body = pg_test_function_source('pg_return_staff_record');
	$filled = strpos($body, 'pg_return_pieces_quantities(');

	pg_assert_true($filled !== false, 'the ticks fill the quantity');
	pg_assert_true($filled < strpos($body, 'pg_return_stock_short('), 'before the stock is asked');
}
