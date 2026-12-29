<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a figure typed with more decimals than its Number column keeps
 * (includes/workspace/wtable_screen.php): refused with its own sentence,
 * never rounded away (0,05 in a column of whole numbers became 0).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_query.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_fields.php');

function ws_wtable_typed_decimals_test_check($typed, $decimals)
{
	$column = array('type' => 'number', 'options' => array('decimals' => $decimals));
	$own = ws_calc_decimal_comma();
	ws_calc_decimal_comma(true);

	try {
		return ws_wtable_cell_check($column, ws_wtable_screen_cell_from_form($column, $typed));
	} finally {
		ws_calc_decimal_comma($own);
	}
}

function test_workspace_wtable_typed_decimals_refused()
{
	foreach (array(array('0,05', 0), array('0,4', 0), array('62,5', 0), array('0.0004', 3), array('-0,05', 1), array('0,0000004', 6)) as $case) {
		pg_assert_same('decimals_over', ws_wtable_typed_decimals_test_check($case[0], $case[1])['error'], $case[0] . ' with ' . $case[1]);
	}
}

function test_workspace_wtable_typed_decimals_kept()
{
	$cases = array(array('62', 0, 62), array('62,0', 0, 62), array('1.250', 0, 1250), array('0,05', 2, 0.05), array('0.0004', 4, 0.0004),
		array('4,20', 1, 4.2), array('123456789,123456', 6, 123456789.123456));

	foreach ($cases as $case) {
		$check = ws_wtable_typed_decimals_test_check($case[0], $case[1]);
		pg_assert_same(array(true, $case[2]), array($check['ok'], $check['value']), $case[0] . ' with ' . $case[1]);
	}

	pg_assert_same('not_number', ws_wtable_typed_decimals_test_check('<10', 0)['error'], 'no figure');
	pg_assert_same(3, ws_wtable_cell_check(array('type' => 'number', 'options' => array('decimals' => 0)), 2.6)['value'], 'the API and flows round as before');
}

function test_workspace_wtable_typed_decimals_money()
{
	$money = array('type' => 'money', 'options' => array('decimals' => 2));
	$own = ws_calc_decimal_comma();
	ws_calc_decimal_comma(true);

	try {
		foreach (array('12,345' => 'decimals_over', '0,005' => 'decimals_over', '12,34' => 1234, '1.250,50' => 125050, '1,255' => 'decimals_over') as $typed => $expected) {
			$check = ws_wtable_cell_check($money, ws_wtable_screen_cell_from_form($money, $typed));
			pg_assert_same($expected, $check['ok'] ? $check['value'] : $check['error'], $typed);
		}

		pg_assert_same('1235', ws_wtable_query_screen_value($money, '12,346'), 'a filter still compares');
	} finally {
		ws_calc_decimal_comma($own);
	}
}

function test_workspace_wtable_typed_decimals_worded()
{
	$other = ws_wtable_screen_error_text('no_such_code');

	pg_assert_true(ws_wtable_screen_error_text('decimals_over') !== $other, 'on the table');
	pg_assert_true(ws_task_field_error_text('decimals_over', 'Hours') !== $other, 'on a task field');
}
