<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a customer may ask back of a product without the right of
 * withdrawal (includes/fn/return_exempt.php): a change of mind is closed, a
 * fault never is. What the server refuses: tests/returns_only_sent_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exempt.php');

function return_exempt_test_lines()
{
	return array(
		11 => array('id' => 11, 'name' => 'Veil', 'quantity' => 1, 'returnable' => 1, 'exempt' => ''),
		12 => array('id' => 12, 'name' => 'Gown <XL>', 'quantity' => 1, 'returnable' => 1, 'exempt' => 'made_to_order'),
	);
}

function test_return_exempt_only_a_fault_brings_it_back()
{
	list(, $gown) = array_values(return_exempt_test_lines());

	foreach (array_keys(pg_return_reasons()) as $reason) {
		pg_assert_same(pg_return_reason_is_fault($reason), pg_return_exempt_allows($gown, $reason), $reason);
		pg_assert_true(pg_return_exempt_allows(array('name' => 'Mug'), $reason), 'a line that says nothing');
	}

	$fault = ' It can be returned if it arrived damaged, is faulty, is the wrong item or is not as described.';
	$lines = return_exempt_test_lines();

	pg_assert_same('No right of withdrawal for Gown <XL>: Made to order or personalised.' . $fault, pg_return_exempt_refusal(array(11 => 1, 12 => 1), $lines, 'size'));
	pg_assert_same('', pg_return_exempt_refusal(array(11 => 1), $lines, 'size'), 'the marked line is not named');
	pg_assert_same('', pg_return_exempt_refusal(array(11 => 1, 12 => 1), $lines, 'damaged'));
	pg_assert_same('No right of withdrawal: Made to order or personalised.' . $fault, pg_return_exempt_text($gown));
	pg_assert_same('', pg_return_exempt_text(array('returnable' => 0) + $gown), 'nothing left: its own words stand there');
}

function test_return_exempt_form()
{
	$note = pg_return_exempt_html(array('exempt' => 'perishable', 'returnable' => 1), 'small');
	pg_assert_contains('white-space:normal', $note, 'wraps where a theme keeps a cell on one line');

	$lines = return_exempt_test_lines();
	$faults = array('damaged', 'faulty', 'wrong_item', 'not_as_described');

	pg_assert_same(array_keys(pg_return_reasons()), array_keys(pg_return_exempt_reasons($lines)), 'one line has the right');
	pg_assert_same($faults, array_keys(pg_return_exempt_reasons(array($lines[12]))));
	pg_assert_same($faults, array_keys(pg_return_exempt_reasons(array(array('returnable' => 0) + $lines[11], $lines[12]))), 'nothing is left of the one that has it');

	$delivery = array('ship_to_id' => 31, 'label' => '', 'deadline' => '2 January 2027', 'lines' => array($lines[12]));
	$html = pg_return_form_html(array($delivery), array('action' => '/x', 'send_to' => '', 'token' => '', 'order_id' => 7));

	pg_assert_contains('name="qty[12]"', $html, 'stays offered');
	pg_assert_contains('No right of withdrawal: Made to order or personalised.', $html);
	pg_assert_contains('value="faulty"', $html);
	pg_assert_false(strpos($html, 'note-help') !== false, 'the note is never needed there');
	pg_assert_false(strpos($html, 'value="changed_mind"') !== false);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_order.php');
	$rows = pg_sw_list_order_return_form_rows(array($delivery));

	pg_assert_false(strpos($rows['order.return_deliveries'][0][0]['__return_reason_options_html'], 'value="changed_mind"') !== false, 'the designed order page');
	pg_assert_contains('No right of withdrawal: Made to order or personalised.', $rows['order.return_delivery_lines'][31][0]['__return_item_pieces_html']);
}
