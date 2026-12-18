<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the HS code cell of Import Products
 * (pg_product_hs_code_import_cell()): a code a spreadsheet rewrote as a
 * number keeps the stored code, a code that is not whole is refused, a cell
 * written as the stored code is taken as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A cell numerically equal to the stored code but written otherwise keeps
// the stored code.
function test_product_hs_code_import_spreadsheet_rewrite_keeps_stored()
{
	foreach (array(
		array('0901.21', '901.21'),
		array('6109.10', '6109.1'),
		array('2716.00', '2716'),
		array('090121', '90121'),
	) as $pair) {
		pg_assert_same(array('state' => 'kept', 'code' => $pair[0]), pg_product_hs_code_import_cell($pair[1], $pair[0]), $pair[0] . ' / ' . $pair[1]);
	}
}

// A cell that changes the code, or comes with a new product, must be whole.
function test_product_hs_code_import_short_code_refused()
{
	pg_assert_same(array('state' => 'short', 'code' => '901.21'), pg_product_hs_code_import_cell('901.21', null));
	pg_assert_same(array('state' => 'short', 'code' => '2716'), pg_product_hs_code_import_cell('2716', null));
	pg_assert_same(array('state' => 'short', 'code' => '2716'), pg_product_hs_code_import_cell('2716', ''), 'an empty stored code is changed');
	pg_assert_same(array('state' => 'short', 'code' => '6109.1'), pg_product_hs_code_import_cell('6109.1', '0901.21'), 'another code');
	pg_assert_same(array('state' => 'short', 'code' => '61091.0'), pg_product_hs_code_import_cell('61091.0', null), 'first group not 4 digits');
}

function test_product_hs_code_import_whole_code_accepted()
{
	pg_assert_same(array('state' => 'ok', 'code' => '6109.10.00.00.11'), pg_product_hs_code_import_cell('6109.10.00.00.11', null));
	pg_assert_same(array('state' => 'ok', 'code' => '610910'), pg_product_hs_code_import_cell('610910', null));
	pg_assert_same(array('state' => 'ok', 'code' => '0901.21'), pg_product_hs_code_import_cell(' 0901.21 ', null));
	pg_assert_same(array('state' => 'ok', 'code' => '6109.10'), pg_product_hs_code_import_cell('6109.10', '0901.21'));
	pg_assert_same(array('state' => 'ok', 'code' => '6109.1.0'), pg_product_hs_code_import_cell('6109.1.0', null), 'two dots stay as today');
	// Known gap: a dotless code that lost its leading zero has 7, 9 or 11
	// digits; Japan's codes have 9, so the count cannot be refused.
	pg_assert_same(array('state' => 'ok', 'code' => '9012100'), pg_product_hs_code_import_cell('9012100', null));
}

// A cell written as the stored code meets no rule.
function test_product_hs_code_import_same_as_stored()
{
	pg_assert_same(array('state' => 'ok', 'code' => '6109'), pg_product_hs_code_import_cell('6109', '6109'));
	pg_assert_same(array('state' => 'ok', 'code' => '901.21'), pg_product_hs_code_import_cell('901.21', '901.21'));
}

function test_product_hs_code_import_empty_and_bad()
{
	pg_assert_same(array('state' => 'ok', 'code' => ''), pg_product_hs_code_import_cell('', '0901.21'), 'empty leaves the stored code');
	pg_assert_same(array('state' => 'ok', 'code' => ''), pg_product_hs_code_import_cell('  ', null));
	pg_assert_same(false, pg_product_hs_code_import_cell('61 09', null));
	pg_assert_same(array('state' => 'ok', 'code' => '6109.10'), pg_product_hs_code_import_cell('6109.10', '6109.10x'), 'a stored value the parser refuses is no match');
}

// Import Products reads the stored code and applies the rule in both the
// update and the insert branch, and says so in the result.
function test_product_hs_code_import_wired()
{
	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_same(2, substr_count($import, '$hs_cell = pg_product_hs_code_import_cell('));
	pg_assert_contains('$rows_hs_code_short[] = $row_label;', $import);
	pg_assert_contains('$rows_hs_code_kept[] = $row_label;', $import);
}
