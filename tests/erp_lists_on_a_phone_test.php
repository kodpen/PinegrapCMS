<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP's plain list tables on a phone: the Name column of Expense
 * categories keeps its width against the rule every cell has there, and an
 * empty list says so outside the table, which scrolls sideways.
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

function test_erp_expense_category_name_keeps_its_width_on_a_phone()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	// The rule for every cell on a phone is stronger than a class alone, so
	// the column's width has to be written with the same selector.
	pg_assert_contains("  .erp-list-table > tbody > tr > td.erp-category-cell-name {\n    min-width: 16rem;", $css);
}

function test_erp_empty_lists_stand_outside_the_table()
{
	foreach (array('erp_invoice_recurrences.php' => 'arrow-repeat', 'erp_stock_counts.php' => 'upc-scan') as $file => $icon) {
		$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);

		pg_assert_false(strpos($source, 'colspan=') !== false, $file . ': the empty sentence is not a cell of the table');
		pg_assert_contains('<div class="ws-empty py-7"><i class="bi bi-' . $icon . '" aria-hidden="true"></i>', $source, $file . ': the look\'s empty state');
	}
}
