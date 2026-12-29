<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A figure of a Data table's cell in a flow is written out in full, with
 * the point and never as 4.0E-5 or 1.0E+15 (ws_flow_figure_text()), in a
 * cell, in the rows of a list and in an item of a list of numbers, and a
 * condition answers as it did for the exponent form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_flow_row_figure_is_written_in_full()
{
	foreach (array(
		'0.00004' => 0.00004, '-0.00004' => -0.00004, '0.000001' => 0.000001, '0.000012' => 0.000012, '0.00003' => 3 * 0.00001,
		'1000000000000000' => 1.0e15, '-2500000000000000' => -2.5e15, '1000000000000000000000' => 1.0e21, '123456789012345680' => 123456789012345680.0,
		'999999999999999' => 999999999999999.0, '123456789012345' => 123456789012345.0,
	) as $text => $value) {
		pg_assert_same((string) $text, ws_flow_row_cell_text($value));
	}

	// What had no exponent is written as before.
	foreach (array('0' => 0.0, '0.0001' => 0.0001, '99.5' => 99.5, '0.3' => 0.1 + 0.2, '1250' => 1250.0) as $text => $value) {
		pg_assert_same((string) $text, ws_flow_row_cell_text($value));
	}

	pg_assert_same('4.0E-5', ws_flow_row_cell_text('4.0E-5'), 'a text cell is left as it was typed');
}

function test_workspace_flow_row_figure_in_the_boxes()
{
	$columns = array('7' => array('id' => 7, 'name' => 'Limit', 'type' => 'number', 'options' => array('decimals' => 6)));

	pg_assert_same('0.00004', ws_step_row_get_data($columns, array('7' => 0.00004), 3)['cell_7']);
	pg_assert_same('0.00004', ws_step_rows_get_items($columns, array(array('id' => 3, 'position' => 1, 'cells' => array('7' => 0.00004))))[0]['cell_7']);

	$items = ws_flow_loop_items(ws_flow_row_cell_text(array(0.00004, 2.5, 3)))['json'];

	foreach (array('0.00004', '2.5', '3') as $at => $text) {
		pg_assert_same($text, ws_flow_loop_item_values(array('fields' => array()), $items, $at + 1)['item'], 'an item of a list of numbers');
	}
}

function test_workspace_flow_row_figure_in_a_condition()
{
	foreach (array(array('4.0E-5', '0.00004'), array('1.0E+15', '1000000000000000')) as list($before, $now)) {
		foreach (array('0.00004', '0.00005', '0', '1', '1000000000000000', '2000000000000000', '') as $value) {
			foreach (array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty') as $op) {
				$rule = array('kind' => 'value', 'ref' => '{{node.get.cell_7}}', 'op' => $op, 'value' => $value);
				pg_assert_same(ws_flow_condition_value_holds($rule, array('get' => array('cell_7' => $before)))['holds'], ws_flow_condition_value_holds($rule, array('get' => array('cell_7' => $now)))['holds'], $now . ' ' . $op . ' ' . $value);
			}
		}
	}
}
