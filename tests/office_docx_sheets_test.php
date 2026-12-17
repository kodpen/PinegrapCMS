<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Word preview's sheets (includes/fn/office.php): each
 * section's page read from w:sectPr, the document drawn one sheet a section
 * when their pages differ, and a table's width and column shares from
 * w:tblW and w:tblGrid.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// office_test_package(): a package of the given parts in a zip on disk.
require_once(__DIR__ . '/office_test.php');

// A body element of the given XML, namespaced as Word writes it.
function office_docx_sheets_test_body($xml)
{
	$dom = new DOMDocument();
	$dom->loadXML('<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $xml . '</w:body></w:document>');

	return $dom->getElementsByTagNameNS('*', 'body')->item(0);
}

// A sectPr of the given size and margins (twentieths of a point).
function office_docx_sheets_test_section($w, $h, $orient = '', $margins = '<w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/>')
{
	return '<w:sectPr><w:pgSz w:w="' . $w . '" w:h="' . $h . '"' . (($orient !== '') ? ' w:orient="' . $orient . '"' : '') . '/>' . $margins . '</w:sectPr>';
}

// A paragraph of a text, ending a section when given one.
function office_docx_sheets_test_p($text, $section = '')
{
	return '<w:p>' . (($section !== '') ? '<w:pPr>' . $section . '</w:pPr>' : '') . '<w:r><w:t>' . $text . '</w:t></w:r></w:p>';
}

// The preview's HTML of a document with the given body.
function office_docx_sheets_test_html($body)
{
	$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	$path = office_test_package(array(
		'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
		'word/document.xml'   => '<?xml version="1.0"?><w:document xmlns:w="' . $w . '"><w:body>' . $body . '</w:body></w:document>',
	));
	$doc = pg_office_read($path, 'test.docx');
	unlink($path);

	pg_assert_true($doc['ok'], 'read: ' . ($doc['error'] ?? ''));

	return (string) ($doc['html'] ?? '');
}

// A section's page: size, margins, the landscape swap and the fall backs.
function test_office_docx_sheets_section_page()
{
	$s = 'office_docx_sheets_test_section';
	$page = function ($xml) {
		$body = office_docx_sheets_test_body($xml);

		return pg_office_docx_section_page(pg_office_docx_own($body, 'sectPr'));
	};
	$default = pg_office_docx_page_default();

	pg_assert_same(array('width' => 12240, 'height' => 15840, 'top' => 1440, 'right' => 1440, 'bottom' => 1440, 'left' => 1440), $page($s(12240, 15840)), 'portrait Letter');
	pg_assert_same(array('width' => 16838, 'height' => 11906, 'top' => 1440, 'right' => 1440, 'bottom' => 1440, 'left' => 1440), $page($s(16838, 11906, 'landscape')), 'landscape A4');
	pg_assert_same(16838, $page($s(11906, 16838, 'landscape'))['width'], 'landscape with a portrait pair is swapped');
	pg_assert_same(16838, $page($s(16838, 11906))['width'], 'a wide pair without orient stays as written');
	pg_assert_same($default, $page('<w:sectPr><w:pgMar w:top="1440"/></w:sectPr>'), 'missing pgSz: the default sheet');
	pg_assert_same($default, $page(''), 'no sectPr: the default sheet');
	pg_assert_same($default, $page($s(0, 15840)), 'zero width: the default sheet');
	pg_assert_same($default, $page($s(2000, 15840)), 'under 2 in: the default sheet');
	pg_assert_same($default, $page($s(40000, 15840)), 'over 24 in: the default sheet');

	$odd = $page($s(12240, 15840, '', '<w:pgMar w:top="-200" w:right="9000" w:bottom="720" w:start="720" w:gutter="360"/>'));
	pg_assert_same(array(1080, 1440, 720, 1080), array($odd['top'], $odd['right'], $odd['bottom'], $odd['left']), 'senseless margins keep the default, start and gutter read');
	pg_assert_same(12240, $page($s(12240, 15840, '', ''))['width'], 'no pgMar: the size with the default margins');
}

// The section walk: paragraphs ending sections, the body's own last.
function test_office_docx_sheets_section_walk()
{
	$s = 'office_docx_sheets_test_section';
	$p = 'office_docx_sheets_test_p';

	$one = pg_office_docx_sections(office_docx_sheets_test_body($p('A') . $s(12240, 15840)));
	pg_assert_same(1, count($one), 'a body sectPr only: one section');
	pg_assert_false(pg_office_docx_sheets_differ($one), 'one section: one sheet');

	$three = pg_office_docx_sections(office_docx_sheets_test_body(
		$p('A', $s(12240, 15840)) . $p('B', $s(15840, 12240, 'landscape'))
		. '<w:sdt><w:sdtContent>' . $p('C') . '</w:sdtContent></w:sdt>' . $s(12240, 15840)
	));
	pg_assert_same(array(12240, 15840, 12240), array_column($three, 'width'), 'portrait, landscape, portrait');
	pg_assert_true(pg_office_docx_sheets_differ($three), 'sections that differ: sheets of their own');

	$alike = pg_office_docx_sections(office_docx_sheets_test_body($p('A', $s(12240, 15840)) . $p('B') . $s(12240, 15840)));
	pg_assert_same(2, count($alike), 'two sections');
	pg_assert_false(pg_office_docx_sheets_differ($alike), 'two alike: one sheet');

	$cell = pg_office_docx_sections(office_docx_sheets_test_body('<w:tbl><w:tr><w:tc>' . $p('A', $s(15840, 12240)) . '</w:tc></w:tr></w:tbl>' . $s(12240, 15840)));
	pg_assert_same(1, count($cell), 'a break inside a table cell is not a section');
	pg_assert_same(1, count(pg_office_docx_sections(office_docx_sheets_test_body($p('A')))), 'no sectPr at all: one section');
}

// The drawing: a one-section document as it always was, sheets otherwise,
// a list closed before the next sheet.
function test_office_docx_sheets_drawn()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the reader is not run');
		return;
	}

	$s = 'office_docx_sheets_test_section';
	$p = 'office_docx_sheets_test_p';

	pg_assert_same('<p>A</p><p>B</p>', office_docx_sheets_test_html($p('A') . $p('B') . $s(12240, 15840)), 'one section: the markup unchanged');
	pg_assert_same('<p>A</p><p>B</p>', office_docx_sheets_test_html($p('A', $s(12240, 15840)) . $p('B') . $s(12240, 15840)), 'two alike: the markup unchanged');

	pg_assert_same(
		'<div class="office-section" data-page="816 96 96 96 96"><p>A</p></div>'
		. '<div class="office-section" data-page="1056 96 96 96 96"><p>B</p></div>'
		. '<div class="office-section" data-page="816 96 96 96 96"><p>C</p></div>',
		office_docx_sheets_test_html($p('A', $s(12240, 15840)) . $p('B', $s(12240, 15840, 'landscape')) . $p('C') . $s(12240, 15840)),
		'portrait, landscape, portrait: three sheets'
	);

	$list = '<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>' . $s(15840, 12240) . '</w:pPr><w:r><w:t>L</w:t></w:r></w:p>';
	pg_assert_same(
		'<div class="office-section" data-page="1056 96 96 96 96"><ul class="office-list"><li class="office-lvl-0">L</li></ul></div>'
		. '<div class="office-section" data-page="816 96 96 96 96"><p>D</p></div>',
		office_docx_sheets_test_html($list . $p('D') . $s(12240, 15840)),
		'a list ending a section is closed on its sheet'
	);
}

// A table's width and its columns' shares.
function test_office_docx_sheets_table_shares()
{
	$table = function ($xml) {
		$body = office_docx_sheets_test_body('<w:tbl>' . $xml . '<w:tr><w:tc><w:p/></w:tc></w:tr></w:tbl>');

		return pg_office_docx_own($body, 'tbl');
	};

	pg_assert_same(array('width' => 0, 'columns' => array()), pg_office_docx_table_shares($table('<w:tblPr/>'), 9360), 'no grid: nothing');
	pg_assert_same(array('width' => 0, 'columns' => array()), pg_office_docx_table_shares($table('<w:tblGrid><w:gridCol/><w:gridCol w:w="100"/></w:tblGrid>'), 9360), 'a column without width: nothing');
	pg_assert_same(array('width' => 50.0, 'columns' => array(25.0, 75.0)), pg_office_docx_table_shares($table('<w:tblGrid><w:gridCol w:w="1170"/><w:gridCol w:w="3510"/></w:tblGrid>'), 9360), 'auto: the grid against the text');
	pg_assert_same(100, pg_office_docx_table_shares($table('<w:tblGrid><w:gridCol w:w="9000"/><w:gridCol w:w="9000"/></w:tblGrid>'), 9360)['width'], 'never wider than the text');
	pg_assert_same(30.0, pg_office_docx_table_shares($table('<w:tblPr><w:tblW w:w="2808" w:type="dxa"/></w:tblPr><w:tblGrid><w:gridCol w:w="5000"/></w:tblGrid>'), 9360)['width'], 'tblW in twips');
	pg_assert_same(80.0, pg_office_docx_table_shares($table('<w:tblPr><w:tblW w:w="4000" w:type="pct"/></w:tblPr><w:tblGrid><w:gridCol w:w="5000"/></w:tblGrid>'), 9360)['width'], 'tblW in fiftieths of a percent');
	pg_assert_same(60.0, pg_office_docx_table_shares($table('<w:tblPr><w:tblW w:w="60%" w:type="pct"/></w:tblPr><w:tblGrid><w:gridCol w:w="5000"/></w:tblGrid>'), 9360)['width'], 'tblW as a percentage');
	pg_assert_same(0, pg_office_docx_table_shares($table('<w:tblGrid><w:gridCol w:w="100"/></w:tblGrid>'), 0)['width'], 'inside a cell: shares only');

	if (!pg_office_ready()) {
		return;
	}

	$cell = '<w:tc><w:p><w:r><w:t>x</w:t></w:r></w:p></w:tc>';
	pg_assert_same(
		'<div class="office-table-box"><table class="office-table office-table-sized" style="width:100%"><colgroup><col style="width:50%"><col style="width:50%"></colgroup>'
		. '<tr><td><p>x</p></td><td><p>x</p></td></tr></table></div>',
		office_docx_sheets_test_html('<w:tbl><w:tblGrid><w:gridCol w:w="9000"/><w:gridCol w:w="9000"/></w:tblGrid><w:tr>' . $cell . $cell . '</w:tr></w:tbl>'),
		'a wide table drawn at its sheet text width, in its own box'
	);
}
