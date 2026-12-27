<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_table_empty_row() (includes/fn/output.php): the sentence of an
 * empty table stands in a box as wide as the visible part of the table, not
 * in a cell centred over columns a phone scrolls sideways.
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

function test_table_empty_row_spans_the_columns_and_stays_put()
{
	pg_assert_same('<tr data-pg-sort-fixed><td colspan="7" class="pg-table-empty"><div>No expense in this period.</div></td></tr>',
		pg_table_empty_row(7, 'No expense in this period.'));
	pg_assert_same('<tr data-pg-sort-fixed><td colspan="1" class="pg-table-empty"><div></div></td></tr>', pg_table_empty_row(0, ''), 'at least one column');
}

function test_table_empty_row_box_is_as_wide_as_what_is_seen()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains(":has(> table > tbody > tr > .pg-table-empty) {\n  container-type: inline-size;", $css, 'the scrolling parent is measured');
	pg_assert_contains(".pg-table-empty > div {\n  position: sticky;\n  inset-inline-start: 0;\n  box-sizing: border-box;\n  width: 100cqi;", $css, 'the box');
}

function test_table_empty_row_is_what_the_erp_lists_use()
{
	$files = array('edit_erp_account.php' => 1, 'edit_erp_invoice.php' => 1, 'edit_erp_till.php' => 1, 'erp_audit.php' => 1, 'erp_bank_statement.php' => 1, 'erp_bank_statements.php' => 1, 'erp_cheques.php' => 1, 'erp_expenses.php' => 1, 'erp_profit.php' => 2,
		'erp_profitability.php' => 2, 'erp_purchase_orders.php' => 1, 'erp_receipt.php' => 1, 'erp_stock.php' => 1, 'erp_stock_count.php' => 1, 'erp_vat_report.php' => 2);

	foreach ($files as $file => $count) {
		$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $file);

		pg_assert_same($count, substr_count($source, 'pg_table_empty_row('), $file);
		pg_assert_same(0, preg_match('/<td colspan="[^>]*text-center/', $source), $file . ': no row of its own');
	}
}

function test_table_empty_row_on_an_application_programme()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/edit_application_program.php');

	pg_assert_same(2, substr_count($source, 'pg_table_empty_row('), 'Applications and Decisions');
	pg_assert_same(0, preg_match('/<td colspan="[^>]*py-7/', $source), 'no row of its own');
}
