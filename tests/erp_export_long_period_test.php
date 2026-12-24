<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an ERP export of a long period (includes/erp/export.php,
 * includes/fn/xlsx_write.php): two years of invoices held in memory at once
 * went past the memory limit and the screen came back blank, so the invoices
 * are read and written a few hundred at a time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/xlsx_write.php');
require_once(__DIR__ . '/helpers/full_disk.php');

/** Rows one at a time, as the export hands them to its writers. */
function erp_export_long_test_rows($count)
{
	for ($n = 1; $n <= $count; $n++) {
		yield array('Firm ' . $n, str_repeat('x', 200), $n);
	}
}

/** The rows of the invoices $ids, read by $load, with what the run counted. */
function erp_export_long_test_read($ids, $load)
{
	$tally = (object) array('rows' => 0, 'failed' => false);
	$map = function ($invoices) {
		return array_map(function ($invoice) {
			return array($invoice['id']);
		}, $invoices);
	};
	$rows = array();

	foreach (erp_export_invoice_rows($ids, $load, $map, $tally) as $row) {
		$rows[] = $row[0];
	}

	return array($rows, $tally);
}

function test_erp_export_reads_the_invoices_in_parts()
{
	$parts = array();
	$ids = range(1, (2 * ERP_EXPORT_READ_AT_ONCE) + 3);

	list($rows, $tally) = erp_export_long_test_read($ids, function ($part) use (&$parts) {
		$parts[] = count($part);

		return array_map(function ($id) {
			return array('id' => $id);
		}, $part);
	});

	pg_assert_same(array(ERP_EXPORT_READ_AT_ONCE, ERP_EXPORT_READ_AT_ONCE, 3), $parts);
	pg_assert_same($ids, $rows, 'every invoice, in order');
	pg_assert_same(count($ids), $tally->rows);
	pg_assert_same(false, $tally->failed);
}

// The run is recorded as exported: a part the database did not give must fail
// the file, never leave its invoices out of it.
function test_erp_export_fails_when_a_part_is_not_read()
{
	list($rows, $tally) = erp_export_long_test_read(range(1, ERP_EXPORT_READ_AT_ONCE + 1), function ($part) {
		return (count($part) === 1) ? null : array(array('id' => 1));
	});

	pg_assert_same(array(1), $rows);
	pg_assert_same(true, $tally->failed);

	// The writer reads the store's country for its separator, so it runs apart.
	$code = 'define("PG_ERP_ENTRY", true); require PG_FUNCTIONS_DIR . "/includes/erp/export.php"; function erp_csv_delimiter() { return ";"; }'
		. ' $rows = (function () { yield array("one", "1"); yield array("two", "2"); })();'
		. ' $tally = (object) array("rows" => 2, "failed" => ($argv[2] === "1"));'
		. ' $built = array("columns" => array("Name", "No"), "rows" => $rows, "tally" => $tally);'
		. ' $written = erp_export_write(array("format" => "csv"), $built, $argv[1]);'
		. ' echo json_encode(array($written, count(file($argv[1]))));';
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');
	$failed = pg_test_full_disk_run($code, array($path, '1'), 100);
	$whole = pg_test_full_disk_run($code, array($path, '0'), 100);
	unlink($path);

	pg_assert_true(($failed === null) || ($failed === array(false, 3)), 'the file does not pass for a whole one: ' . json_encode($failed));
	pg_assert_true(($whole === null) || ($whole === array(true, 3)), 'one read whole does, its rows given one at a time: ' . json_encode($whole));
}

function test_erp_export_sheet_is_not_held_in_memory()
{
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');

	// 20,000 rows are about 12 MB of sheet: it is kept in a file, not in memory.
	$before = memory_get_usage();
	$peak = 0;
	$rows = function () use (&$peak, $before) {
		foreach (erp_export_long_test_rows(20000) as $row) {
			$peak = max($peak, memory_get_usage() - $before);
			yield $row;
		}
	};
	$layout = array('first_row' => 2, 'columns' => 3, 'head' => array(1 => array('cells' => array('Name', 'Text', 'No'), 'style' => 'heading')));
	pg_assert_true(pg_xlsx_write_layout($layout, $rows(), $path), 'the workbook');
	pg_assert_true($peak < 4 * 1048576, 'the sheet is not held in memory: ' . $peak);

	$zip = new ZipArchive();
	pg_assert_true($zip->open($path) === true, 'the workbook opens');
	$sheet = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
	$zip->close();
	unlink($path);

	pg_assert_same('A1:C20001', (string) $sheet->dimension['ref']);
	pg_assert_same(20001, count($sheet->sheetData->row));
	pg_assert_same('Firm 20000', (string) $sheet->sheetData->row[20000]->c[0]->is->t);
}
