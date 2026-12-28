<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an Office file read in the external API and MCP
 * (includes/workspace/api_office_files.php): the route's declaration, the
 * A1 range, the sheet chosen, the cells of a range, a document's
 * paragraphs from the preview reader's HTML and a presentation's slides
 * without their pictures' bytes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

function test_ws_office_file_api_route()
{
	$found = null;

	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.messages.file.office') {
			$found = $route;
		}
	}

	pg_assert_true(is_array($found), 'the route is among the Workspace routes');
	pg_assert_same('GET', $found['method'], 'a read');
	pg_assert_same('workspace:read', $found['scope'], 'with the read scope');
	pg_assert_same('WorkspaceOfficeFile', $found['returns'], 'answering with its object');
	pg_assert_false(isset($found['mcp']) && ($found['mcp'] === false), 'offered to MCP clients as a tool');
	pg_assert_same(array('id', 'sheet', 'range', 'offset', 'limit', 'encoding', 'request'), array_column($found['params'], 'name'), 'its parameters');
	pg_assert_same('spreadsheet', ws_api_office_kind('csv'), 'a .csv is read as a sheet');
	pg_assert_same('document', ws_api_office_kind('docx'), 'a document');
	pg_assert_same('presentation', ws_api_office_kind('pptx'), 'a presentation');
	pg_assert_same('', ws_api_office_kind(''), 'nothing else');
}

function test_ws_office_file_api_range()
{
	pg_assert_same(array(-1, -1, -1, -1), ws_api_office_range(''), 'nothing: the whole sheet');
	pg_assert_same(array(1, 2, 3, 40), ws_api_office_range('B2:D40'), 'a block');
	pg_assert_same(array(1, 2, 3, 40), ws_api_office_range('$d$40:b2'), 'corners either way, dollars and case left out');
	pg_assert_same(array(2, -1, 2, -1), ws_api_office_range('C:C'), 'a column');
	pg_assert_same(array(-1, 3, -1, 5), ws_api_office_range('3:5'), 'rows');
	pg_assert_same(array(26, 7, 26, 7), ws_api_office_range('AA7'), 'one cell');
	pg_assert_same(null, ws_api_office_range('A1:C'), 'a side open at one end only');
	pg_assert_same(null, ws_api_office_range('A0'), 'row 0');
	pg_assert_same(null, ws_api_office_range('A1:B2:C3'), 'three ends');
	pg_assert_same(null, ws_api_office_range('Sheet1!A1'), 'a sheet name inside: given as sheet instead');
	pg_assert_same('A', ws_api_office_column(0), 'column A');
	pg_assert_same('AA', ws_api_office_column(26), 'column AA');
	pg_assert_same('XFD', ws_api_office_column(16383), 'the last column');
}

function test_ws_office_file_api_sheet_and_cells()
{
	$sheets = array(array('name' => 'Gizli', 'hidden' => true), array('name' => 'Liste', 'hidden' => false));

	pg_assert_same(1, ws_api_office_sheet_index($sheets, ''), 'the first shown sheet');
	pg_assert_same(0, ws_api_office_sheet_index($sheets, 'Gizli'), 'a hidden one by its name');
	pg_assert_same(null, ws_api_office_sheet_index($sheets, 'Yok'), 'a name of no sheet');
	pg_assert_same(0, ws_api_office_sheet_index(array(array('name' => 'A', 'hidden' => true)), ''), 'all hidden: the first');

	$rows = array(
		array('n' => 1, 'cells' => array('Ad', '', 'Fiyat')),
		array('n' => 2, 'cells' => array('Kalem', '1250.5', ''), 'show' => array(1 => '1.250,50 TL'), 'calc' => array(2)),
		array('n' => 5, 'cells' => array('', 'son')),
	);

	$cells = ws_api_office_cells($rows, ws_api_office_range(''), 100, $cut);

	pg_assert_same(array('A1', 'C1', 'A2', 'B2', 'C2', 'B5'), array_column($cells, 'ref'), 'cells holding something, gaps and row numbers kept');
	pg_assert_same(array('ref' => 'B2', 'value' => '1250.5', 'shown' => '1.250,50 TL', 'waiting' => false), $cells[3], 'stored and shown');
	pg_assert_same(array('ref' => 'C2', 'value' => '', 'shown' => '', 'waiting' => true), $cells[4], 'a formula waiting for its result is listed');
	pg_assert_false($cut, 'nothing cut');

	$cells = ws_api_office_cells($rows, ws_api_office_range('B1:C2'), 100, $cut);
	pg_assert_same(array('C1', 'B2', 'C2'), array_column($cells, 'ref'), 'a range');

	$cells = ws_api_office_cells($rows, ws_api_office_range('A:A'), 100, $cut);
	pg_assert_same(array('A1', 'A2'), array_column($cells, 'ref'), 'a column');

	$cells = ws_api_office_cells($rows, ws_api_office_range(''), 2, $cut);
	pg_assert_same(array('A1', 'C1'), array_column($cells, 'ref'), 'cut at the most');
	pg_assert_true($cut, 'and says so');
}

function test_ws_office_file_api_paragraphs_from_reader()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the reader is not run');
		return;
	}

	$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	$path = tempnam(sys_get_temp_dir(), 'pg_ws_office_api_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);
	$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
	$zip->addFromString('word/numbering.xml', '<?xml version="1.0"?><w:numbering xmlns:w="' . $w . '"><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl><w:lvl w:ilvl="1"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>');
	$zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="' . $w . '"><w:body>'
		. '<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>Teklif</w:t></w:r></w:p>'
		. '<w:p><w:r><w:t xml:space="preserve">Sayın </w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>&lt;Ayşe&gt;</w:t></w:r><w:r><w:tab/><w:t>a</w:t><w:br/><w:t>b</w:t></w:r></w:p>'
		. '<w:p><w:pPr><w:numPr><w:ilvl w:val="1"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Birinci</w:t></w:r></w:p>'
		. '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>A</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>B</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
		. '<w:p><w:r><w:t>Son</w:t></w:r></w:p>'
		. '</w:body></w:document>');
	$zip->close();

	$read = pg_office_read($path, 'teklif.docx', true);
	unlink($path);

	pg_assert_true($read['ok'], 'read: ' . $read['error']);

	$paragraphs = ws_api_office_paragraphs($read['html']);

	pg_assert_same(array('heading', 'paragraph', 'list_item', 'table_row', 'paragraph'), array_column($paragraphs, 'kind'), 'in the order drawn');
	pg_assert_same(2, $paragraphs[0]['level'], 'a heading\'s level');
	pg_assert_same("Sayın <Ayşe>\ta\nb", $paragraphs[1]['text'], 'plain text: a tab, a line break, markup in the file stays words');
	pg_assert_same(array('numbered', 1, 'Birinci'), array($paragraphs[2]['list'], $paragraphs[2]['level'], $paragraphs[2]['text']), 'a numbered list item and its depth');
	pg_assert_same(array('A', 'B'), $paragraphs[3]['cells'], 'a table row by its cells');
	pg_assert_same("A\tB", $paragraphs[3]['text'], 'and as one line');
	pg_assert_same(array(0, 1, 2), array($paragraphs[0]['p'], $paragraphs[1]['p'], $paragraphs[2]['p']), 'positions an edit names');
	pg_assert_same(5, $paragraphs[4]['p'], 'counted over the table\'s paragraphs too');
	pg_assert_same(array(), ws_api_office_paragraphs(''), 'an empty document');
}

// A table cell's paragraphs read as lines of their own, and a table inside
// a cell is read in that cell, its rows listed once: they ran together as
// one word, and the inner rows came again as rows of the outer table.
function test_ws_office_file_api_table_cells_from_reader()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here: the reader is not run');
		return;
	}

	$w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
	$cell = function ($inner) {
		return '<w:tc>' . $inner . '</w:tc>';
	};
	$p = function ($text) {
		return '<w:p><w:r><w:t>' . $text . '</w:t></w:r></w:p>';
	};
	$inner = '<w:tbl><w:tr>' . $cell($p('i1')) . $cell($p('i2')) . '</w:tr><w:tr>' . $cell($p('i3')) . $cell($p('i4')) . '</w:tr></w:tbl>';
	$path = tempnam(sys_get_temp_dir(), 'pg_ws_office_api_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);
	$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
	$zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="' . $w . '"><w:body>'
		. '<w:tbl><w:tr>' . $cell($p('Ad') . $p('Soyad')) . $cell($p('A') . $inner . $p('Z')) . '</w:tr><w:tr>' . $cell($p('C')) . $cell($p('D')) . '</w:tr></w:tbl>'
		. $p('Son')
		. '</w:body></w:document>');
	$zip->close();

	$read = pg_office_read($path, 'tablo.docx', true);
	unlink($path);

	pg_assert_true($read['ok'], 'read: ' . $read['error']);

	$paragraphs = ws_api_office_paragraphs($read['html']);

	pg_assert_same(array('table_row', 'table_row', 'paragraph'), array_column($paragraphs, 'kind'), 'the outer table\'s two rows, then the paragraph');
	pg_assert_same(array("Ad\nSoyad", "A\ni1\ti2\ni3\ti4\nZ"), $paragraphs[0]['cells'], 'a cell\'s paragraphs and its table\'s rows as lines');
	pg_assert_same(array('C', 'D'), $paragraphs[1]['cells'], 'the second row');
}

// A picture in a heading or a list item is listed by its description before
// it, as one in a paragraph is: it was left out of the answer.
function test_ws_office_file_api_pictures_in_headings_and_lists()
{
	$picture = function ($alt) {
		return '<img class="office-img" src="data:image/png;base64,AAAA" alt="' . $alt . '">';
	};
	$paragraphs = ws_api_office_paragraphs('<h2 data-p="0">Logo' . $picture('Kurum logosu') . '</h2>'
		. '<ul class="office-list"><li class="office-lvl-0" data-p="1">' . $picture('Ok') . ' Madde</li></ul>'
		. '<p data-p="2">' . $picture('Grafik') . 'Metin</p>');

	pg_assert_same(array('picture', 'heading', 'picture', 'list_item', 'picture', 'paragraph'), array_column($paragraphs, 'kind'), 'each picture before its block');
	pg_assert_same(array('Kurum logosu', 'Logo', 'Ok', 'Madde', 'Grafik', 'Metin'), array_column($paragraphs, 'text'), 'by its description, the block\'s text without it');
	pg_assert_same(array('bullet', 0), array($paragraphs[3]['list'], $paragraphs[3]['level']), 'the list item keeps its list');
}

function test_ws_office_file_api_slides()
{
	$slides = ws_api_office_slides(array(
		array('n' => 1, 'title' => 'Plan', 'hidden' => true, 'items' => array(
			array('type' => 'text', 'text' => 'Bir', 'level' => 1),
			array('type' => 'picture', 'src' => 'data:image/png;base64,AAAA', 'alt' => 'logo'),
			array('type' => 'lost'),
			array('type' => 'row', 'text' => "a\tb", 'level' => 0),
		), 'notes' => array('not')),
	));

	pg_assert_same(array(
		'n'      => 1,
		'title'  => 'Plan',
		'hidden' => true,
		'items'  => array(
			array('type' => 'text', 'text' => 'Bir', 'level' => 1),
			array('type' => 'picture', 'text' => 'logo', 'level' => 0),
			array('type' => 'picture', 'text' => '', 'level' => 0),
			array('type' => 'row', 'text' => "a\tb", 'level' => 0),
		),
		'notes'  => array('not'),
	), $slides[0], 'a slide, its pictures by their description and never their bytes');
}
