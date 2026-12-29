<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Negative amounts a file writes in brackets, with the minus behind or with
 * the typographic minus, in each reader of a file's numbers: the Data
 * tables' import, a column made another type, a form answer and an agent's
 * cell written to a table, Import Submitted Forms, and the ones that do not
 * read them (a list's ?min=, a number typed on a screen).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_record_get.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_ws_kinds.php');

function test_import_refund_amounts_a_number_is_read_negative()
{
	foreach (array('(200,00)', '200,00-', '200,00 -', "\u{2212}200,00", ' ( 200,00 ) ', "200,00\u{2212}", "200,00\u{00A0}-") as $text) {
		pg_assert_same('-200.00', ws_wtable_import_number($text), $text);
	}

	pg_assert_same('-1200.50', ws_wtable_import_number('(1.200,50)'));
	pg_assert_same('-1200.50', ws_wtable_import_number('(1,200.50)'));
	pg_assert_same('-1200.5', ws_wtable_import_number("(1\u{00A0}200,5)"));
	pg_assert_same('0.00', ws_wtable_import_number('(0,00)'), 'nothing is not below zero');

	// A second sign, an open bracket, and what is no single number.
	foreach (array('(-5)', '-(5)', '(5-)', '-5-', '(5)-', '(5', '5)', '()', '-', '(212) 555 11 22', '(1) (2)', '(1, 2)', '12-A', '(192.168.1.10)', '3-5', '(a)', '50.-', '50,-', '(50.)') as $text) {
		pg_assert_same(null, ws_wtable_import_number($text), $text);
	}
}

function test_import_refund_amounts_money_is_read_negative()
{
	$cases = array(
		'(1.200,50 TL)' => array('-1200.50', 'TRY'),
		'(1.200,50) TL' => array('-1200.50', 'TRY'),
		'TL (5)'        => array('-5', 'TRY'),
		'($12.50)'      => array('-12.50', 'USD'),
		'$(12.50)'      => array('-12.50', 'USD'),
		'50,00 TL-'     => array('-50.00', 'TRY'),
		'50,00- TL'     => array('-50.00', 'TRY'),
		'1,234.56 - USD' => array('-1234.56', 'USD'),
		'(EUR 7,25)'    => array('-7.25', 'EUR'),
		'(200,00)'      => array('-200.00', ''),
		"\u{2212}\u{20BA}12,50" => array('-12.50', 'TRY'),
	);

	foreach ($cases as $text => $expected) {
		pg_assert_same(array('amount' => $expected[0], 'currency' => $expected[1]), ws_wtable_import_money($text), $text);
	}

	foreach (array('(-5 TL)', '-5- TL', '(5 TL) (6 TL)', '(TL)') as $text) {
		pg_assert_same(null, ws_wtable_import_money($text), $text);
	}
}

function test_import_refund_amounts_a_new_column_is_a_number_beside_plain_ones()
{
	pg_assert_same(array('type' => 'number', 'options' => array('decimals' => 2)),
		ws_wtable_import_guess(array('1.200,50', '(200,00)', '75,00', '50,00-', '10,00')));
	pg_assert_same('number', ws_wtable_import_guess(array("\u{2212}200,00", "\u{2212}5"))['type'], 'the typographic minus alone is a minus');
	pg_assert_same('number', ws_wtable_import_guess(array('4E-05', '5E-05'))['type'], 'the minus of a power of ten is none behind');
	pg_assert_same(array('type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY')),
		ws_wtable_import_guess(array('1.200,50 TL', '(200,00 TL)', '50,00 TL-'), array('TRY')));

	$columns = ws_wtable_import_suggest(array('No', 'Commission (TRY)'), array(array('A1', '1.200,50'), array('A2', '(200,00)')), array('TRY'));
	pg_assert_same('money', $columns[1]['type'], 'the currency of the heading');
}

function test_import_refund_amounts_notes_in_brackets_stay_text()
{
	foreach (array(
		'notes'         => array('(12)', '(13)', '(14)'),
		'among words'   => array('see (12)', '(12)', '13'),
		'a word'        => array('12', '(13)', 'none'),
		'codes'         => array('12', '(0212)', '13'),
		'minus behind'  => array('5-', '6-'),
		'phone'         => array('12', '(212) 555 11 22'),
		'with currency' => array('(12 TL)', '(13 TL)'),
	) as $name => $values) {
		pg_assert_same('text', ws_wtable_import_guess($values, array('TRY'))['type'], $name);
	}

	pg_assert_same('status', ws_wtable_import_guess(array('(1)', '(2)', '(1)', '(2)'))['type'], 'labels repeated');
	pg_assert_same(array('of' => 'text'), ws_wtable_import_options('list', array('(1), (2)')));
	pg_assert_same(array('of' => 'number'), ws_wtable_import_options('list', array('1, (2)', '3')));

	pg_assert_true(ws_wtable_import_code_like('(0212)'));
	pg_assert_true(!ws_wtable_import_code_like('(0,50)'));
	pg_assert_true(!ws_wtable_import_code_like('(1 200,00)'));
	pg_assert_true(!ws_wtable_import_code_like('1 200,00 -'));
	pg_assert_true(!ws_wtable_import_code_like("\u{2212}1 200,00"));
	pg_assert_true(ws_wtable_import_code_like('(532 123 45 67)'));
}

function test_import_refund_amounts_a_cell_of_an_existing_column()
{
	$number = array('name' => 'N', 'type' => 'number', 'options' => array('decimals' => 1));
	$money = array('name' => 'M', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY'));

	pg_assert_same('-200.00', ws_wtable_import_cell($number, '(200,00)'));
	pg_assert_same('-12', ws_wtable_import_cell($number, '(12)'), 'the column is a number already');
	pg_assert_same('(-5)', ws_wtable_import_cell($number, '(-5)'), 'refused as it is written');
	pg_assert_same(-20000, ws_wtable_import_cell($money, '(200,00)'));
	pg_assert_same(-5000, ws_wtable_import_cell($money, '50,00 TL-'));
	pg_assert_same(array('currency' => 'USD'), ws_wtable_import_cell($money, '($5)'));
	pg_assert_same('(12)', ws_wtable_import_cell(array('type' => 'text', 'options' => array()), '(12)'), 'a text column keeps its text');
	pg_assert_same(array('-1', '2'), ws_wtable_import_cell(array('type' => 'list', 'options' => array('of' => 'number')), '(1), 2'));

	pg_assert_same(array('N', 'M'), ws_wtable_import_rounded(array('(1,25)', '1,2555-'), array(1, 2), array(1 => $number, 2 => $money)));
}

function test_import_refund_amounts_a_text_column_made_a_number()
{
	$text = array('id' => 1, 'type' => 'text', 'options' => array());
	$money = array('id' => 1, 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY'));

	pg_assert_same(-200.0, (float) ws_wtable_retype_candidate($text, array('type' => 'number', 'options' => array('decimals' => 2)), '(200,00)')['value']);
	pg_assert_same('digits_lost', ws_wtable_retype_candidate($text, array('type' => 'number', 'options' => array()), '(0212)')['error']);
	pg_assert_same(-20000, ws_wtable_retype_candidate($text, $money, '(200,00 TL)')['value']);
	pg_assert_same('TRY', ws_wtable_retype_currency($text, array(array('cells' => array('1' => '(5 TL)')), array('cells' => array('1' => '7 TL')))));
}

function test_import_refund_amounts_import_submitted_forms()
{
	$field = array('type' => 'text box', 'kind' => 'number');

	pg_assert_same(array('values' => array('-200'), 'problem' => ''), pg_submitted_form_import_values('(200)', $field));
	pg_assert_same(array('values' => array('-200'), 'problem' => ''), pg_submitted_form_import_values('200-', $field));
	pg_assert_same('number', pg_submitted_form_import_values('(-5)', $field)['problem']);
	pg_assert_true(pg_submitted_form_import_values('50.-', $field)['values'] !== array('-50'), 'a price without cents is not negative');
	pg_assert_same(array('(12)'), pg_submitted_form_import_values('(12)', array('type' => 'text box', 'kind' => ''))['values'], 'a text field keeps its text');
}

function test_import_refund_amounts_typed_numbers_and_filters_read_none()
{
	foreach (array('(200)', '200-', "\u{2212}200") as $text) {
		pg_assert_same(null, pg_import_cell_number($text, '.'), 'a list\'s ?min=: ' . $text);
		pg_assert_same(null, pg_submitted_form_import_number($text, true), 'typed, as the browser reads it: ' . $text);
	}
}

function test_import_refund_amounts_a_form_answer_and_an_agents_cell()
{
	$number = array('name' => 'N', 'type' => 'number', 'options' => array('decimals' => 2));

	$money = array('name' => 'M', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY'));
	$list = array('name' => 'L', 'type' => 'list', 'options' => array('of' => 'number'));
	$field = array('type' => 'text box', 'kind' => '');

	pg_assert_same('-200.00', ws_ai_wk_cell_sent($number, '(200,00)'));
	pg_assert_same('(12)', ws_ai_wk_cell_sent($number, '(12)'), 'without a comma the store judges it as it was sent');
	pg_assert_same('-200.00', ws_flow_form_answer_cell($number, $field, '200,00-'));
	pg_assert_same(-20000, ws_flow_form_answer_cell($money, $field, '(200,00 TL)'));
	pg_assert_same('($5)', ws_flow_form_answer_cell($money, $field, '($5)'), 'another currency is refused');
	pg_assert_same(array('-5'), ws_flow_form_answer_cell($list, $field, '(5)'));
}
