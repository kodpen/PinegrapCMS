<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for typing into an empty workbook sheet or a document with no
 * paragraph in the file window: the empty sheet's grid, a cell written into
 * <sheetData/>, the first paragraph put before the body's w:sectPr.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function office_empty_test_zip($parts)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_office_empty_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();

	return $path;
}

function office_empty_test_part($path, $name)
{
	$zip = new ZipArchive();
	$zip->open($path);
	$xml = $zip->getFromName($name);
	$zip->close();

	return $xml;
}

function office_empty_test_done($path)
{
	@unlink(sys_get_temp_dir() . '/office_edit_' . sha1($path) . '.lock');
	@unlink($path);
}

// A workbook of one sheet as Excel writes a new one: <sheetData/>.
function office_empty_test_workbook($sheet_data = '<sheetData/>', $protection = '')
{
	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	return office_empty_test_zip(array(
		'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/>'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
		'_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rns . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
		'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="' . $ns . '" xmlns:r="' . $rns . '"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>',
		'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rns . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
		'xl/styles.xml' => '<?xml version="1.0"?><styleSheet xmlns="' . $ns . '"><cellXfs count="1"><xf numFmtId="0"/></cellXfs></styleSheet>',
		'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '" xmlns:r="' . $rns . '"><dimension ref="A1"/>'
			. '<sheetViews><sheetView tabSelected="1" workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="15"/>' . $sheet_data . $protection
			. '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>',
	));
}

// A document whose body holds only its section properties, as python-docx's
// empty template or a Word file emptied of its text.
function office_empty_test_document($body = '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/></w:sectPr>')
{
	$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	$rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';

	return office_empty_test_zip(array(
		'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
		'_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . $rel . 'officeDocument" Target="word/document.xml"/></Relationships>',
		'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<w:document xmlns:w="' . $w . '"><w:body>' . $body . '</w:body></w:document>',
	));
}

function test_office_empty_grid_rows()
{
	$rows = pg_office_new_grid_rows();

	pg_assert_same(PG_OFFICE_NEW_ROWS, count($rows), 'the rows of a new spreadsheet');
	pg_assert_same(array('n' => 1, 'cells' => array_fill(0, PG_OFFICE_NEW_COLUMNS, '')), $rows[0], 'A1:J1, empty');
	pg_assert_same(PG_OFFICE_NEW_ROWS, $rows[PG_OFFICE_NEW_ROWS - 1]['n'], 'numbered to the last');
}

function test_office_empty_sheet_typed_into()
{
	foreach (array('<sheetData/>', '<sheetData></sheetData>') as $data) {
		$path = office_empty_test_workbook($data);
		$book = pg_office_xlsx_read($path, true);

		pg_assert_true($book['ok'], $data . ': read');
		pg_assert_true($book['sheets'][0]['edit']['ok'], $data . ': its cells may change');
		pg_assert_same(pg_office_new_grid_rows(), $book['sheets'][0]['rows'], $data . ': drawn as the grid of a new spreadsheet');

		$saved = pg_office_xlsx_save($path, array(
			array('sheet' => 0, 'name' => 'Sheet1', 'cell' => 'B3', 'value' => 'ilk'),
			array('sheet' => 0, 'name' => 'Sheet1', 'cell' => 'A1', 'value' => 'Başlık'),
		), $book['version'], sys_get_temp_dir());

		pg_assert_true($saved['ok'], $data . ': saved: ' . json_encode($saved));

		$xml = office_empty_test_part($path, 'xl/worksheets/sheet1.xml');

		pg_assert_true(strpos($xml, '<sheetData><row r="1">') !== false, $data . ': its rows open inside sheetData, in order');
		pg_assert_true(strpos($xml, '</row><row r="3">') !== false, $data . ': row 3 after row 1');
		pg_assert_true(strpos($xml, '<dimension ref="A1:B3"/>') !== false, $data . ': the dimension widened');

		$again = pg_office_xlsx_read($path);

		pg_assert_same('Başlık', $again['sheets'][0]['rows'][0]['cells'][0], $data . ': A1 read back');
		pg_assert_same('ilk', $again['sheets'][0]['rows'][1]['cells'][1], $data . ': B3 read back');
		office_empty_test_done($path);
	}
}

function test_office_empty_sheet_only_when_editing()
{
	$path = office_empty_test_workbook();

	pg_assert_same(array(), pg_office_xlsx_read($path)['sheets'][0]['rows'], 'a preview with no editing still says the sheet is empty');
	office_empty_test_done($path);

	// A protected empty sheet is drawn too; what may be typed is the
	// protection's (the edit info), as on any sheet.
	$path = office_empty_test_workbook('<sheetData/>', '<sheetProtection sheet="1"/>');
	$book = pg_office_xlsx_read($path, true);

	pg_assert_true($book['sheets'][0]['edit']['protected'], 'protected');
	pg_assert_same(PG_OFFICE_NEW_ROWS, count($book['sheets'][0]['rows']), 'a protected empty sheet has the grid');
	office_empty_test_done($path);
}

function test_office_empty_first_paragraph()
{
	$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	$document = new DOMDocument();
	$document->loadXML('<w:document xmlns:w="' . $w . '"><w:body><w:sectPr><w:pgSz w:w="11906"/></w:sectPr></w:body></w:document>');

	pg_assert_true(pg_office_docx_first_paragraph($document), 'a paragraph put in');
	pg_assert_same('<w:body><w:p/><w:sectPr><w:pgSz w:w="11906"/></w:sectPr></w:body>', $document->saveXML($document->getElementsByTagNameNS($w, 'body')->item(0)), 'before the section properties');
	pg_assert_true(!pg_office_docx_first_paragraph($document), 'never a second');

	$document->loadXML('<w:document xmlns:w="' . $w . '"><w:body/></w:document>');
	pg_assert_true(pg_office_docx_first_paragraph($document), 'a body with nothing');
	pg_assert_same('<w:body><w:p/></w:body>', $document->saveXML($document->getElementsByTagNameNS($w, 'body')->item(0)), 'takes one at its end');

	$document->loadXML('<w:document xmlns:w="' . $w . '"><w:body><w:tbl><w:tr><w:tc><w:p/></w:tc></w:tr></w:tbl><w:sectPr/></w:body></w:document>');
	pg_assert_true(!pg_office_docx_first_paragraph($document), 'a body with a paragraph anywhere is left alone');

	$strict = 'http://purl.oclc.org/ooxml/wordprocessingml/main';
	$document->loadXML('<x:document xmlns:x="' . $strict . '"><x:body><x:sectPr/></x:body></x:document>');
	pg_assert_true(pg_office_docx_first_paragraph($document), 'a strict document');
	pg_assert_same('<x:body><x:p/><x:sectPr/></x:body>', $document->saveXML($document->getElementsByTagNameNS($strict, 'body')->item(0)), 'in its namespace and prefix');
}

function test_office_empty_document_typed_into()
{
	$path = office_empty_test_document();

	pg_assert_same('', pg_office_docx_read($path)['html'], 'a preview with no editing still says it is empty');

	$read = pg_office_docx_read($path, true);

	pg_assert_true($read['edit']['ok'], 'its paragraphs may change');
	pg_assert_same(array('0' => ''), (array) $read['edit']['paragraphs'], 'one empty paragraph offered');
	pg_assert_true(strpos($read['html'], 'data-p="0"') !== false, 'drawn to be typed in');
	pg_assert_true(!preg_match('/<w:p[\s\/>]/', office_empty_test_part($path, 'word/document.xml')), 'the file not changed by reading');

	$saved = pg_office_docx_save($path, array(
		array('p' => 0, 'text' => 'İlk satır'),
		array('after' => 0, 'text' => 'İkinci'),
	), $read['version'], sys_get_temp_dir());

	pg_assert_true($saved['ok'], 'saved: ' . json_encode($saved));

	$xml = office_empty_test_part($path, 'word/document.xml');

	pg_assert_true(strpos($xml, 'İlk satır') < strpos($xml, 'İkinci'), 'in order');
	pg_assert_true(strpos($xml, 'İkinci') < strpos($xml, '<w:sectPr'), 'both before the section properties');

	$again = pg_office_docx_read($path, true);

	pg_assert_same(array('0' => 'İlk satır', '1' => 'İkinci'), (array) $again['edit']['paragraphs'], 'read back');
	office_empty_test_done($path);
}
