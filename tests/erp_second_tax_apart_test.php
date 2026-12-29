<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a document's second tax is written once in the CSV of invoices
 * (includes/erp/export.php), whose own columns hold it, and that the Invoices
 * list names both taxes over the column that adds them up (erp_invoices.php).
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

/** The row of an invoice of 100.00 with 5 % and 7 %, in a process of its own. */
function erp_second_tax_apart_row($enabled)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/export.php');
	$start = strpos($source, 'function erp_export_rows_csv_invoices(');
	pg_assert_true($start !== false, 'the row builder is found');

	$code = 'error_reporting(E_ALL & ~E_DEPRECATED);'
		. 'function erp_tax2_enabled() { return ' . ($enabled ? 'true' : 'false') . '; }'
		. 'function erp_export_names_taxes() { return false; }'
		. 'function erp_export_invoice_party($i) { return array("title" => "", "tax_number" => "", "tax_office" => "", "country" => ""); }'
		. 'function erp_export_date($d, $p) { return $d; } function erp_export_currency($c, $p) { return $c; }'
		. 'function erp_export_amount($k, $p) { return number_format($k / 100, 2, ".", ""); }'
		. 'function erp_export_rate($r, $p, $d = 6) { return (string) (float) $r; }'
		. 'function erp_decimal_text($v, $m, $d) { return (string) $v; } function erp_price_exact($l, $k) { return $l[$k] / 100; }'
		. 'function erp_invoice_status_label($s) { return $s; } function pg_csv_formula_guard($s) { return (string) $s; }'
		. 'function lang($s) { return is_array($s) ? $s["string"] : $s; }'
		. 'const ERP_RATE_DECIMALS = 8;'
		. substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start)
		. '$line = array("line_no" => 1, "description" => "Desk", "quantity" => 1, "unit_code" => "C62", "unit_price" => 10000, "discount_amount" => 0,'
		. ' "tax_rate" => 5, "tax_total" => 1200, "tax2_rate" => 7, "tax2_amount" => 700, "line_total" => 10000);'
		. 'echo json_encode(erp_export_rows_csv_invoices(array(array("id" => 1, "full_number" => "A1", "issue_date" => "2026-12-01", "due_date" => "2026-12-01",'
		. ' "direction" => "sales", "doc_type" => "invoice", "status" => "issued", "currency" => "CAD", "exchange_rate" => 1, "subtotal" => 10000, "tax_total" => 1200,'
		. ' "tax2_total" => 700, "grand_total" => 11200, "grand_total_base" => 11200, "paid_total" => 0, "lines" => array($line))), array("decimal" => "."))[0]);';

	$raw = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');
	$row = json_decode($raw, true);
	pg_assert_true(is_array($row), 'the run answers: ' . substr($raw, 0, 500));

	return $row;
}

function test_erp_export_csv_writes_the_second_tax_once()
{
	$row = erp_second_tax_apart_row(true);

	pg_assert_same('5.00', $row[19], 'the line\'s first tax alone');
	pg_assert_same('5.00', $row[22], 'the invoice\'s first tax alone');
	pg_assert_same('7.00', $row[32], 'the line\'s second tax in its own column');
	pg_assert_same('7.00', $row[33], 'the invoice\'s second tax in its own column');
	pg_assert_same('112.00', $row[23], 'net and the two taxes are the total');
}

function test_erp_export_csv_without_the_second_tax_columns_keeps_the_whole_tax()
{
	$row = erp_second_tax_apart_row(false);

	pg_assert_same('12.00', $row[19], 'no column holds the rest of the line\'s tax');
	pg_assert_same('12.00', $row[22], 'nor of the invoice\'s');
	pg_assert_same(31, count($row), 'no second tax columns');
}

function test_erp_invoices_list_names_both_taxes_over_their_sum()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_invoices.php');

	pg_assert_contains("'tax' => array('heading' => erp_line_tax_label('tax', (bool) array_filter(array_column(\$invoices, 'tax2_total')))", $source, 'the heading follows the invoices listed');
}
