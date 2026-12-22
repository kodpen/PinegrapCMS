<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a flow's variables reach the boxes that read them: a
 * variable that names a row, a record or a cell's value, a variable with
 * decimals in a derived value, numbers typed the site's way, a webhook's
 * address and Try on a Set a variable box without a run.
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

// Runs $check with the site's decimal mark a comma or a dot.
function flow_variables_hunt_test_marks($comma, $check)
{
	$own = ws_calc_decimal_comma();
	ws_calc_decimal_comma($comma);

	try {
		$check();
	} finally {
		ws_calc_decimal_comma($own);
	}
}

// "Add value" offers the variables in the fields that name a row, a record
// or a contact, in a table's cells and in its conditions: one alone is taken
// there as a value of the run is, and one beside other text is not.
function test_workspace_flow_variables_hunt_name_a_row_and_a_cell()
{
	pg_assert_true(ws_step_row_names_row('{{var.row}}'), 'a variable names a row');
	pg_assert_true(ws_step_row_names_row(' {{var.row|3}} '), 'also with a fallback, as a value of the run');
	pg_assert_false(ws_step_row_names_row('{{var.row}}1'), 'beside a digit it names none');
	pg_assert_false(ws_step_row_names_row('{{var.a}}{{var.b}}'), 'two name none');
	pg_assert_false(ws_step_row_names_row('{{var.Bad}}'), 'no variable name');

	$columns = array('3' => array('id' => 3, 'name' => 'Count', 'type' => 'number', 'options' => array()));

	pg_assert_same('', ws_step_row_cells_refusal($columns, array('3' => '{{var.sent}}')), 'a number cell takes a variable');
	pg_assert_true(ws_step_row_cells_refusal($columns, array('3' => 'many')) !== '', 'a typed word is still refused');

	pg_assert_same('', ws_step_where_column_refusal($columns, array('column' => 3, 'op' => 'gt', 'value' => '{{var.sent}}')), 'a condition compares with a variable');
	pg_assert_same('mixed', ws_step_where_fault(array('column' => 3, 'op' => 'gt', 'value' => '1{{var.sent}}')), 'one beside other text is mixed');
	pg_assert_same('mixed', ws_step_where_fault(array('column' => 3, 'op' => 'gt', 'value' => '{{var.sent}} {{node.a.b}}')));
	pg_assert_same('', ws_step_where_fault(array('column' => 3, 'op' => 'gt', 'value' => '{{node.a.b}}')));
}
