<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The functions a sheet's simple formula takes
 * (pg_office_formula_functions() in includes/fn/office_formula.php) against
 * the functions of the workspace's calculator (ws_calc_functions() in
 * includes/workspace/calc.php): every function of the sheet is one the
 * calculator has, and every function of the calculator is either on the
 * sheet or named here with the reason it is not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');

/**
 * The calculator's functions a sheet does not take, canonical name =>
 * reason. A function the calculator gains later fails the test below until
 * it is put on the sheet or named here.
 */
function office_formula_calculator_test_not_on_the_sheet()
{
	return array(
		'PMT' => 'a loan payment: kept to the calculator, not one of the sheet\'s functions',
		'INSTALLMENT' => 'an instalment: kept to the calculator, not one of the sheet\'s functions',
	);
}

function test_office_formula_sheet_functions_are_the_calculators()
{
	$calculator = array_values(array_unique(array_values(ws_calc_functions())));
	$sheet = array_keys(pg_office_formula_functions());
	$apart = office_formula_calculator_test_not_on_the_sheet();

	foreach ($sheet as $name) {
		pg_assert_true(in_array($name, $calculator, true), $name . ' on the sheet is a function of the calculator');
	}

	foreach ($calculator as $name) {
		pg_assert_true(in_array($name, $sheet, true) || isset($apart[$name]), $name . ' of the calculator is on the sheet or named with its reason');
	}

	foreach ($apart as $name => $reason) {
		pg_assert_true(in_array($name, $calculator, true), $name . ' is still a function of the calculator');
		pg_assert_false(in_array($name, $sheet, true), $name . ' is not on the sheet: ' . $reason);
	}

	pg_assert_same(count($calculator), count($sheet) + count($apart), 'the two lists sorted');
}

function test_office_formula_sheet_reads_the_calculators_canonical_names()
{
	// A canonical name of the calculator that the sheet takes is read by
	// the sheet in English, so a formula moves between them unchanged.
	$apart = office_formula_calculator_test_not_on_the_sheet();

	foreach (array_unique(array_values(ws_calc_functions())) as $name) {
		if (!isset($apart[$name])) {
			pg_assert_same($name, pg_office_formula_function($name, 'en'), $name . ' is read by the sheet');
		}
	}
}
