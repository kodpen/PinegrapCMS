<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Word tables written into a main part in the default namespace,
 * without the w: prefix (includes/fn/office_docx_table.php): what a table,
 * a row or a column puts in keeps its attributes in the WordprocessingML
 * namespace, under w (or w2 when w is bound to another namespace), and a
 * prefixed document is written as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function office_docx_table_namespace_test_w()
{
	return 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
}

// A package holding only the main part given.
function office_docx_table_namespace_test_file($document)
{
	$parts = array(
		'[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
		'_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
		'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>',
		'word/document.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . $document,
	);

	$path = tempnam(sys_get_temp_dir(), 'pg_office_docx_table_namespace_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();

	return $path;
}

// Saves the changes; returns the main part as saved and the file read back.
function office_docx_table_namespace_test_save($document, $changes)
{
	$path = office_docx_table_namespace_test_file($document);
	$read = pg_office_read($path, 'tablo.docx', true);
	$saved = pg_office_docx_save($path, $changes, $read['version'], sys_get_temp_dir());
	pg_assert_true($saved['ok'], 'saved: ' . $saved['error']);

	$zip = new ZipArchive();
	$zip->open($path);
	$xml = $zip->getFromName('word/document.xml');
	$zip->close();

	$back = pg_office_read($path, 'tablo.docx', true);
	@unlink(sys_get_temp_dir() . '/office_edit_' . sha1($path) . '.lock');
	@unlink($path);

	return array($xml, $back);
}

// Every attribute of the elements under a node, but namespace declarations,
// as "element@attribute" => namespace.
function office_docx_table_namespace_test_attributes($node)
{
	$out = array();

	foreach ($node->getElementsByTagName('*') as $element) {
		foreach ($element->attributes as $attribute) {
			$out[] = $element->localName . '@' . $attribute->localName . ' ' . (string) $attribute->namespaceURI;
		}
	}

	return $out;
}

// The issue's package: a table put in after a paragraph of a main part
// without a prefix keeps every attribute in the main namespace, and no
// made-up "default" prefix is written.
function test_office_docx_table_namespace_new_table()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_table_namespace_test_w();
	list($xml, $back) = office_docx_table_namespace_test_save('<document xmlns="' . $w . '"><body><p><r><t>b</t></r></p><sectPr/></body></document>',
		array(array('after' => 0, 'table' => array('rows' => 1, 'columns' => 1, 'cells' => array(array(array(array('text' => 'x'))))))));

	pg_assert_same(false, strpos($xml, 'default'), 'no made-up default prefix: ' . $xml);

	$dom = new DOMDocument();
	pg_assert_true($dom->loadXML($xml), 'the saved part is well formed');
	$table = $dom->getElementsByTagNameNS($w, 'tbl')->item(0);
	pg_assert_true($table !== null, 'the table is in the main namespace');

	$attributes = office_docx_table_namespace_test_attributes($table);
	pg_assert_true(count($attributes) > 0, 'the table has attributes');

	foreach ($attributes as $attribute) {
		pg_assert_true(substr($attribute, -strlen(' ' . $w)) === ' ' . $w, 'in the main namespace: ' . $attribute);
	}

	$width = $dom->getElementsByTagNameNS($w, 'gridCol')->item(0);
	pg_assert_true(($width !== null) && ($width->getAttributeNS($w, 'w') !== ''), 'the column width read in the namespace');
	pg_assert_same('auto', $dom->getElementsByTagNameNS($w, 'tblW')->item(0)->getAttributeNS($w, 'type'), 'tblW type in the namespace');
	pg_assert_true($back['ok'], 'read back');
	pg_assert_contains('>x</p></td>', $back['html'], 'the cell text read back');
}

// A row and a column put into a table of an unprefixed part: the new cells
// and the widths changed keep one attribute each, as the file wrote them.
function test_office_docx_table_namespace_rows_columns()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_table_namespace_test_w();
	$cell = function ($text) {
		return '<tc><tcPr><tcW w="4000" type="dxa"/></tcPr><p><r><t>' . $text . '</t></r></p></tc>';
	};
	$document = '<document xmlns="' . $w . '"><body><p><r><t>a</t></r></p>'
		. '<tbl><tblPr><tblW w="0" type="auto"/></tblPr><tblGrid><gridCol w="4000"/><gridCol w="4000"/></tblGrid>'
		. '<tr><trPr><tblHeader/></trPr>' . $cell('A1') . $cell('B1') . '</tr><tr>' . $cell('A2') . $cell('B2') . '</tr></tbl>'
		. '<p><r><t>z</t></r></p><sectPr/></body></document>';

	list($xml, $back) = office_docx_table_namespace_test_save($document, array(
		array('cell' => 1, 'table' => 'row_before', 'cells' => array('Üst')),
		array('cell' => 1, 'table' => 'column_after', 'cells' => array('y0', 'y1', 'y2')),
	));

	pg_assert_same(false, strpos($xml, 'default'), 'no made-up default prefix: ' . $xml);
	pg_assert_true($back['ok'], 'read back');

	$dom = new DOMDocument();
	pg_assert_true($dom->loadXML($xml), 'the saved part is well formed');
	$widths = array();

	foreach ($dom->getElementsByTagNameNS($w, 'gridCol') as $column) {
		pg_assert_same(1, $column->attributes->length, 'one width on a column');
		$widths[] = pg_office_attr($column, 'w');
	}

	pg_assert_same(array('2000', '2000', '4000'), $widths, 'the new column halves its source');

	foreach ($dom->getElementsByTagNameNS($w, 'tcW') as $setting) {
		pg_assert_same(2, $setting->attributes->length, 'a cell width keeps one w and one type');
	}

	pg_assert_true(($dom->getElementsByTagNameNS($w, 'tblHeader')->length === 2), 'the row put in above the header row is a header row');
}

// A prefixed document writes a new table as before: w: throughout, no
// declaration of its own.
function test_office_docx_table_namespace_prefixed()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_table_namespace_test_w();
	list($xml) = office_docx_table_namespace_test_save('<w:document xmlns:w="' . $w . '"><w:body><w:p><w:r><w:t>b</w:t></w:r></w:p><w:sectPr/></w:body></w:document>',
		array(array('after' => 0, 'table' => array('rows' => 1, 'columns' => 1))));

	pg_assert_contains('<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/>', $xml, 'the table written with the part\'s prefix');
	pg_assert_same(1, substr_count($xml, 'xmlns:w='), 'declared once, on the root');
}

// A part whose w prefix is bound to another namespace: the table takes w2,
// and the attributes stay in the main namespace.
function test_office_docx_table_namespace_w_bound_elsewhere()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the save is not run');
		return;
	}

	$w = office_docx_table_namespace_test_w();
	list($xml, $back) = office_docx_table_namespace_test_save('<document xmlns="' . $w . '" xmlns:w="urn:example:other"><body><p><r><t>b</t></r></p><sectPr/></body></document>',
		array(array('after' => 0, 'table' => array('rows' => 2, 'columns' => 2))));

	pg_assert_contains('<w2:tbl xmlns:w2="' . $w . '">', $xml, 'the table under w2, declared on it');
	pg_assert_same(false, strpos($xml, 'default'), 'no made-up default prefix');

	$dom = new DOMDocument();
	pg_assert_true($dom->loadXML($xml), 'the saved part is well formed');

	foreach (office_docx_table_namespace_test_attributes($dom->getElementsByTagNameNS($w, 'tbl')->item(0)) as $attribute) {
		pg_assert_true(substr($attribute, -strlen(' ' . $w)) === ' ' . $w, 'in the main namespace: ' . $attribute);
	}

	pg_assert_true($back['ok'], 'read back');
}
