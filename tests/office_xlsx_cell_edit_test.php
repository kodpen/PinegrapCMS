<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for workbook cells saved back by the file window
 * (includes/fn/office_edit.php): what other spreadsheet programs and readers
 * need from the saved package beside the cells themselves, the calculation
 * chain without the formulas a save took away and the sheet's dimension
 * over every cell it holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function office_xlsx_cell_edit_test_ns()
{
	return 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
}

// A workbook of two sheets as Excel writes it, with a calculation chain:
// Satış (two simple formulas, B3 and C3) and Özet (one formula, A1).
function office_xlsx_cell_edit_test_parts($chain)
{
	$ns = office_xlsx_cell_edit_test_ns();
	$rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$pns = 'http://schemas.openxmlformats.org/package/2006/relationships';
	$sheet = function ($dimension, $rows) use ($ns) {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="' . $ns . '"><dimension ref="' . $dimension . '"/><sheetData>' . $rows . '</sheetData></worksheet>';
	};

	return array(
		'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/calcChain.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.calcChain+xml"/></Types>',
		'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="' . $ns . '" xmlns:r="' . $rns . '"><sheets><sheet name="Satış" sheetId="1" r:id="rId1"/><sheet name="Özet" sheetId="3" r:id="rId2"/></sheets><calcPr calcId="191029"/></workbook>',
		'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="' . $pns . '"><Relationship Id="rId1" Type="' . $rns . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $rns . '/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId9" Type="' . $rns . '/calcChain" Target="calcChain.xml"/></Relationships>',
		'xl/styles.xml' => '<?xml version="1.0"?><styleSheet xmlns="' . $ns . '"><cellXfs count="1"><xf numFmtId="0"/></cellXfs></styleSheet>',
		'xl/calcChain.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><calcChain xmlns="' . $ns . '">' . $chain . '</calcChain>',
		'xl/worksheets/sheet1.xml' => $sheet('A1:C3',
			'<row r="1"><c r="A1"><v>1</v></c><c r="B1"><v>2</v></c></row>'
			. '<row r="2"><c r="A2"><v>3</v></c><c r="B2"><v>4</v></c></row>'
			. '<row r="3"><c r="B3"><f>SUM(B1:B2)</f><v>6</v></c><c r="C3"><f>A1+A2</f><v>4</v></c></row>'),
		'xl/worksheets/sheet2.xml' => $sheet('A1', '<row r="1"><c r="A1"><f>1+1</f><v>2</v></c></row>'),
	);
}

function office_xlsx_cell_edit_test_package($parts)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_office_xlsx_cell_edit_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();

	return $path;
}

// A save of the changes into a folder of the test's own; the package's
// parts afterwards (false for a part that is gone).
function office_xlsx_cell_edit_test_save($parts, $changes, &$result = null)
{
	$path = office_xlsx_cell_edit_test_package($parts);
	$directory = sys_get_temp_dir() . '/pg_office_xlsx_cell_edit_test_' . getmypid() . '_' . bin2hex(random_bytes(4));
	mkdir($directory, 0700);

	$result = pg_office_xlsx_save($path, $changes, pg_office_version($path), $directory);
	$out = array();
	$zip = new ZipArchive();
	$zip->open($path);

	foreach (array_merge(array_keys($parts), array('xl/calcChain.xml')) as $name) {
		$out[$name] = $zip->getFromName($name);
	}

	$zip->close();

	foreach ((array) glob($directory . '/*') as $file) {
		@unlink($file);
	}

	@rmdir($directory);
	unlink($path);

	return $out;
}

function test_office_xlsx_cell_edit_dimension_covers_new_cells()
{
	$sheet = function ($dimension) {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . office_xlsx_cell_edit_test_ns() . '">'
			. (($dimension === null) ? '' : '<dimension ref="' . $dimension . '"/>')
			. '<sheetData><row r="1"><c r="A1"><v>1</v></c><c r="B1"><v>2</v></c></row><row r="2"><c r="B2"><v>3</v></c></row></sheetData></worksheet>';
	};
	$context = array('styles' => array('date' => array(), 'text' => array(), 'open' => array()), 'date1904' => false, 'protected' => false);

	// Readers that trust the dimension (openpyxl read-only, so pandas) leave
	// out a cell past it.
	$patched = pg_office_xlsx_patch_sheet($sheet('A1:B2'), array(5 => array(3 => '7')), $context);
	pg_assert_true($patched['ok'], 'a cell past the corner');
	pg_assert_contains('<dimension ref="A1:D5"/>', $patched['xml'], 'the dimension reaches it');

	$patched = pg_office_xlsx_patch_sheet($sheet('B2:C3'), array(1 => array(0 => 'yeni')), $context);
	pg_assert_contains('<dimension ref="A1:C3"/>', $patched['xml'], 'a cell before the first corner too');

	$patched = pg_office_xlsx_patch_sheet($sheet('A1'), array(2 => array(1 => '4')), $context);
	pg_assert_contains('<dimension ref="A1:B2"/>', $patched['xml'], 'a dimension of one cell grows to a range');

	$patched = pg_office_xlsx_patch_sheet($sheet('A1:B2'), array(2 => array(1 => '4'), 9 => array(5 => '')), $context);
	pg_assert_contains('<dimension ref="A1:B2"/>', $patched['xml'], 'a cell inside it, and an emptied cell outside it, change nothing');

	$patched = pg_office_xlsx_patch_sheet($sheet(null), array(5 => array(3 => '7')), $context);
	pg_assert_false(strpos($patched['xml'], '<dimension') !== false, 'a sheet without one gets none');
}
