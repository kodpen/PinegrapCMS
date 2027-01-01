<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The packing slip for a user with the "Packing only" right alone: which
 * addresses' slips print, what the paper leaves out of a product form for
 * that right, and that the slip and both buttons ask one rule.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/recipient_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');

function pack_slip_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function pack_slip_test_address($more = array())
{
	return $more + array('ship_to_id' => 5, 'units' => 3, 'shipped' => false, 'packed' => false);
}

// An address that waits to be packed, a short pack among them.
function test_pack_slip_waiting_address()
{
	pg_assert_true(pg_pack_slip_prints(pack_slip_test_address(), 0, 7), 'no pack yet');
	pg_assert_true(pg_pack_slip_prints(pack_slip_test_address(), 9, 7), 'begun or closed short by somebody else');
	pg_assert_false(pg_pack_slip_prints(pack_slip_test_address(array('units' => 0)), 0, 7), 'everything refunded');
	pg_assert_false(pg_pack_slip_prints(pack_slip_test_address(array('shipped' => true)), 0, 7), 'sent without a pack');
	pg_assert_false(pg_pack_slip_prints(pack_slip_test_address(array('shipped' => true)), 7, 7), 'sent, its pack never closed');
}

// A packed address: its own packer's, as the label.
function test_pack_slip_packed_address()
{
	$packed = pack_slip_test_address(array('packed' => true));

	pg_assert_true(pg_pack_slip_prints($packed, 7, 7), 'the user who checked it');
	pg_assert_true(pg_pack_slip_prints(array('shipped' => true) + $packed, 7, 7), 'also once it is sent');
	pg_assert_false(pg_pack_slip_prints($packed, 9, 7), 'somebody else checked it');
	pg_assert_false(pg_pack_slip_prints($packed, 0, 0), 'a pack without a packer is nobody\'s');
}

function test_pack_slip_ids_of_who_sees_orders()
{
	$ids = array('5', 8, 0, 8);

	pg_assert_same(array(5, 8), pg_pack_slip_ids(array('id' => 1, 'role' => 2, 'manage_ecommerce' => 0, 'manage_packing' => 0), $ids), 'a manager');
	pg_assert_same(array(5, 8), pg_pack_slip_ids(array('id' => 1, 'role' => 3, 'manage_ecommerce' => 1, 'manage_packing' => 1), $ids), 'the orders right');
	pg_assert_same(array(), pg_pack_slip_ids(array('id' => 1, 'role' => 3, 'manage_ecommerce' => 0, 'manage_packing' => 0), $ids), 'neither right');
	pg_assert_same(array(), pg_pack_slip_ids(array('id' => 1, 'role' => 3, 'manage_ecommerce' => 0, 'manage_packing' => 1), array(0, '')), 'no address asked for');
}

// The rows of one piece's form on the paper: label and answer, escaped; an
// e-mail address and a link to a file are not on it.
function test_pack_slip_form_rows()
{
	$row = array('order_item_id' => 1, 'product_name' => 'MUG', 'quantity_number' => 2, 'name' => 'card', 'type' => 'standard', 'file_name' => null, 'field_type' => 'text box');
	$forms = pg_recipient_line_forms(pg_pack_rows_shown(array(
		array('form_field_id' => 1, 'label' => 'Text <on> it:', 'data' => "Love,\n<b>Sam</b>") + $row,
		array('form_field_id' => 2, 'label' => 'Mail', 'data' => 'buyer@example.test') + $row,
		array('form_field_id' => 3, 'label' => 'Photo', 'data' => '', 'file_name' => 'sam.jpg') + $row,
	), false));
	$html = pg_pack_slip_form_rows($forms[1]['forms'][2]);

	pg_assert_contains('Text &lt;on&gt; it', $html);
	pg_assert_contains("Love,<br />\n&lt;b&gt;Sam&lt;/b&gt;", $html);
	pg_assert_contains('sam.jpg', $html);
	pg_assert_false(strpos($html, '<a ') !== false, 'a file is its name');
	pg_assert_false(strpos($html, 'buyer@example.test') !== false, 'no e-mail address');
	pg_assert_same(2, substr_count($html, '<tr>'));
	pg_assert_same('', pg_pack_slip_form_rows(array()));
}

function test_pack_slip_one_rule_for_the_paper_and_the_buttons()
{
	foreach (array('print_packing_slip.php', 'pack.php', 'pick_wave.php') as $file) {
		pg_assert_contains('pg_pack_slip_ids($user, ', pack_slip_test_source($file), $file);
	}

	pg_assert_contains('pg_pick_waiting_addresses($ids)', pack_slip_test_source('includes/fn/pack.php'));
}

function test_pack_slip_paper_draws_through_the_pack_rules()
{
	$source = pack_slip_test_source('print_packing_slip.php');

	pg_assert_contains("pg_pack_rows_shown(pg_recipient_answers_rows(\$ship_to['id']), \$sees_orders)", $source);
	pg_assert_contains("pg_pack_order_note(\$order['notes'], \$sees_orders)", $source);
	pg_assert_contains("pg_pack_rows_shown(pg_recipient_line_rows(\$ship_to['id']), false)", $source);
}

// Who sees orders gets today's paper: nothing is taken out on the way.
function test_pack_slip_whole_for_who_sees_orders()
{
	$rows = array(
		array('data' => 'buyer@example.test', 'type' => 'standard', 'field_type' => 'email address', 'file_name' => null),
		array('data' => '', 'type' => 'standard', 'field_type' => 'file upload', 'file_name' => 'sam.jpg'),
	);

	pg_assert_same($rows, pg_pack_rows_shown($rows, true));

	foreach (array('buyer@example.test', " Two\nlines \n", '', null) as $note) {
		pg_assert_same(pg_order_note_print_html($note, 'Note', 'slip_note'), pg_order_note_print_html(pg_pack_order_note($note, true), 'Note', 'slip_note'));
	}

	$source = pack_slip_test_source('print_packing_slip.php');

	pg_assert_contains("(!\$sees_orders ? \$output_packer_rows : (\$order_item['form'] == 1", $source);
	pg_assert_contains("if (!\$sees_orders && \$output_packer_rows === '') {", $source);
}

function test_pack_slip_button()
{
	$html = pg_pack_slip_button(12);

	pg_assert_contains('print_packing_slip.php?ship_to_id=12', $html);
	pg_assert_contains('pg-button-quiet', $html);
	pg_assert_contains('Print Packing Slip', $html);
	pg_assert_contains('aria-label=', pg_pack_slip_button(12, 'Order 3 · Sam <b>'));
	pg_assert_false(strpos(pg_pack_slip_button(12, 'Sam <b>'), '<b>') !== false, 'the name is escaped');
}

// Two sizes of one shirt have one name: "Missing: Work shirt × 1" did not say
// which of them the customer is still to get.
function test_pack_slip_missing_units_name_their_size()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');

	$lines = array(
		array('product_id' => 77, 'name' => 'Work shirt', 'code' => 'SHIRT-M'),
		array('product_id' => 78, 'name' => 'Work shirt', 'code' => 'SHIRT-L'),
		array('product_id' => 81, 'name' => 'Tie', 'code' => 'TIE'),
	);
	$names = array(77 => 'Work shirt', 81 => 'Tie');

	pg_assert_same(array(77 => 'Work shirt (SHIRT-M)', 81 => 'Tie'), pg_pack_names_apart($names, $lines), 'also when the other size is in the box');
	pg_assert_same($names, pg_pack_names_apart($names, array($lines[0], $lines[2])), 'one of a name stays as it is');
	pg_assert_same($names, pg_pack_names_apart($names, array()), 'no lines');
	pg_assert_contains('pg_pack_names_apart($out, $lines)', pg_test_function_source('pg_pack_product_names'));
	pg_assert_contains('pg_pack_names_apart($titles, $rows)', pg_test_function_source('pg_pick_wave_lines'), 'the pick list names what is not picked any more');
}
