<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the sheet reader's HTML table (includes/fn/sheet_read.php): a bank's
 * "export to Excel" that is an HTML table under a workbook's name is read
 * by its content, its rows in document order with every cell as text; its
 * charset from the byte order mark, then UTF-8 when 8-bit bytes are valid
 * UTF-8, then the meta tag, else Windows-1254; nothing it names is
 * fetched; the DOM and cell ceilings refuse it as large.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Write $bytes to a temporary file named $name and read it with the reader
 * its name asks for: array(rows, error), the rows as text cells (null for a
 * gap) keyed by row number.
 */
function sheet_read_html_test_read($bytes, $name = 'statement.xls')
{
	$dir = sys_get_temp_dir() . '/pg_sheet_html_' . bin2hex(random_bytes(4));
	mkdir($dir);
	$path = $dir . '/' . $name;
	file_put_contents($path, $bytes);

	$rows = array();
	$error = 'not run';

	try {
		foreach (pg_sheet_rows($path, pg_sheet_kind($name), $error) as $number => $cells) {
			$rows[$number] = array_map(function ($cell) {
				return is_array($cell) ? $cell['t'] . ':' . $cell['v'] : null;
			}, $cells);
		}
	} finally {
		unlink($path);
		rmdir($dir);
	}

	return array($rows, $error);
}

// The content decides: an HTML table under .xls, .xlsx or .ods is html; a
// file named .html, .csv or with no workbook name stays what its name says.
function test_sheet_read_html_file_kind()
{
	$dir = sys_get_temp_dir() . '/pg_sheet_html_' . bin2hex(random_bytes(4));
	mkdir($dir);
	$path = $dir . '/file';

	$heads = array(
		'<html><body><table><tr><td>1</td></tr></table></body></html>',
		"\xEF\xBB\xBF\r\n  <!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.0 Transitional//EN\">\n<html>",
		'<!-- export --><meta charset="utf-8"><table><tr><td>1</td></tr></table>',
		"<TABLE BORDER=1>\n<TR><TD>1</TD></TR></TABLE>",
	);

	foreach ($heads as $index => $head) {
		file_put_contents($path, $head);

		foreach (array('xls', 'xlsx', 'xlsm', 'ods') as $kind) {
			pg_assert_same('html', pg_sheet_file_kind($path, $kind), 'head ' . $index . ' named ' . $kind);
		}
	}

	pg_assert_same('', pg_sheet_file_kind($path, ''), 'no workbook name: not read');
	pg_assert_same('', pg_sheet_kind('statement.html'), 'a file named .html is not a workbook');

	// Excel 2003 XML is not HTML; text is not either.
	file_put_contents($path, '<?xml version="1.0"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet><Table><Row><Cell><Data ss:Type="String">1</Data></Cell></Row></Table></Worksheet></Workbook>');
	pg_assert_same('xls', pg_sheet_file_kind($path, 'xls'), 'SpreadsheetML keeps its name\'s reader');
	file_put_contents($path, "Tarih;Tutar\n01.09.2026;<b>12</b>\n");
	pg_assert_same('xls', pg_sheet_file_kind($path, 'xls'), 'text keeps its name\'s reader');

	unlink($path);
	rmdir($dir);
}

// Rows in document order, cells td and th as text with their white space
// collapsed, a colspan leaving empty cells after its own, a row without
// cells left out, script and style never read as text.
function test_sheet_read_html_rows()
{
	list($rows, $error) = sheet_read_html_test_read('<html><head><title>Ekstre</title><style>td{color:red}</style><script>var a = "<tr><td>x</td></tr>";</script></head><body>'
		. '<table><thead><tr><th colspan="3"> Hesap   Hareketleri </th></tr></thead>'
		. '<tbody><tr></tr><tr><th>Tarih</th><th>Açıklama</th><th>Tutar</th></tr>'
		. '<tr><td>01.09.2026</td><td>Kira<br>Eylül&nbsp;&amp; aidat <span style="x">2026</span></td><td align="right">-15.000,00</td></tr>'
		. '<tr><td colspan="2">Toplam</td><td>-15.000,00<style>.x{}</style></td></tr>'
		. '<tr><td></td><td colspan="0">x</td></tr>'
		. '</tbody></table></body></html>');

	pg_assert_same('', $error, 'read');
	pg_assert_same(array(
		1 => array('s:Hesap Hareketleri', 's:', 's:'),
		2 => array('s:Tarih', 's:Açıklama', 's:Tutar'),
		3 => array('s:01.09.2026', 's:Kira Eylül & aidat 2026', 's:-15.000,00'),
		4 => array('s:Toplam', 's:', 's:-15.000,00'),
		5 => array('s:', 's:x'),
	), $rows, 'rows');
}

// A row holding another table is not a row: the inner table's rows are
// given where they stand, and the outer rows around them too.
function test_sheet_read_html_nested_table()
{
	list($rows, $error) = sheet_read_html_test_read('<table>'
		. '<tr><td>Banka</td></tr>'
		. '<tr><td><table><tr><td>Tarih</td><td>Tutar</td></tr><tr><td>01.09.2026</td><td>12,00</td></tr></table></td></tr>'
		. '<tr><td>Son</td></tr>'
		. '</table>', 'statement.xlsx');

	pg_assert_same('', $error, 'read');
	pg_assert_same(array(
		1 => array('s:Banka'),
		2 => array('s:Tarih', 's:Tutar'),
		3 => array('s:01.09.2026', 's:12,00'),
		4 => array('s:Son'),
	), $rows, 'inner rows in document order');
}

// The charset: a byte order mark first, then valid UTF-8, then the meta
// tag, else Windows-1254.
function test_sheet_read_html_charset()
{
	$turkish = 'ŞAHİN GÜNEŞ ığüşöç';
	$cp1254 = "\xDE\x41\x48\xDD\x4E\x20\x47\xDC\x4E\x45\xDE\x20\xFD\xF0\xFC\xFE\xF6\xE7";
	$expected = array(1 => array('s:' . $turkish));

	$cases = array(
		'unlabelled Windows-1254' => '<table><tr><td>' . $cp1254 . '</td></tr></table>',
		'unlabelled UTF-8' => '<table><tr><td>' . $turkish . '</td></tr></table>',
		'meta windows-1254' => '<html><head><meta http-equiv="Content-Type" content="text/html; charset=windows-1254"></head><body><table><tr><td>' . $cp1254 . '</td></tr></table></body></html>',
		'meta iso-8859-9' => '<meta charset="ISO-8859-9"><table><tr><td>' . $cp1254 . '</td></tr></table>',
		'meta utf-8' => '<meta charset=utf-8><table><tr><td>' . $turkish . '</td></tr></table>',
		'UTF-8 byte order mark over a wrong meta' => "\xEF\xBB\xBF" . '<meta charset="windows-1254"><table><tr><td>' . $turkish . '</td></tr></table>',
		'entities' => '<table><tr><td>&#350;AH&#304;N G&Uuml;NE&#x15E; &#305;&#287;&uuml;&#351;&ouml;&ccedil;</td></tr></table>',
	);

	if (function_exists('mb_convert_encoding') || function_exists('iconv')) {
		$utf16 = function_exists('mb_convert_encoding') ? mb_convert_encoding('<table><tr><td>' . $turkish . '</td></tr></table>', 'UTF-16LE', 'UTF-8') : iconv('UTF-8', 'UTF-16LE', '<table><tr><td>' . $turkish . '</td></tr></table>');
		$cases['UTF-16LE byte order mark'] = "\xFF\xFE" . $utf16;
	}

	foreach ($cases as $label => $bytes) {
		list($rows, $error) = sheet_read_html_test_read($bytes);
		pg_assert_same('', $error, $label . ' read');
		pg_assert_same($expected, $rows, $label);
	}
}

// The incoming mail's order: a file holding an 8-bit byte that is wholly
// valid UTF-8 is UTF-8 whatever its meta says (a file converted to UTF-8
// keeps its template's old meta, while Windows-1254 Turkish is never valid
// UTF-8); a meta naming UTF-16/UTF-32 without a byte order mark is UTF-8;
// only a 7-bit file follows its meta.
function test_sheet_read_html_charset_valid_utf8_first()
{
	$cases = array(
		'meta windows-1254 over UTF-8 bytes' => array(
			'<html><head><meta http-equiv="Content-Type" content="text/html; charset=windows-1254"></head><body><table><tr><td>Açıklama</td></tr></table></body></html>',
			'Açıklama',
		),
		'meta iso-8859-9 over UTF-8 bytes' => array('<meta charset="iso-8859-9"><table><tr><td>Açıklama</td></tr></table>', 'Açıklama'),
		'Windows-1254 bytes under their meta' => array(
			'<meta charset="windows-1254"><table><tr><td>A' . "\xE7\xFD" . 'klama</td></tr></table>',
			'Açıklama',
		),
		'Windows-1254 bytes under a utf-8 meta keep their valid characters' => array(
			'<meta charset="utf-8"><table><tr><td>A' . "\xE7\xFD" . 'klama</td></tr></table>',
			"A\u{FFFD}\u{FFFD}klama",
		),
		'meta utf-16 without a byte order mark' => array('<meta charset="utf-16"><table><tr><td>Açıklama</td></tr></table>', 'Açıklama'),
		'meta utf-32 without a byte order mark, 7-bit' => array('<meta charset="UTF-32"><table><tr><td>Tutar</td></tr></table>', 'Tutar'),
		'7-bit file follows its meta' => array('<meta charset="utf-7"><table><tr><td>A+AOcBMQ-klama</td></tr></table>', 'Açıklama'),
	);

	if (function_exists('mb_convert_encoding') || function_exists('iconv')) {
		$table = '<meta charset="windows-1254"><table><tr><td>Açıklama</td></tr></table>';
		$utf16 = function_exists('mb_convert_encoding') ? mb_convert_encoding($table, 'UTF-16BE', 'UTF-8') : iconv('UTF-8', 'UTF-16BE', $table);
		$cases['UTF-16BE byte order mark over a wrong meta'] = array("\xFE\xFF" . $utf16, 'Açıklama');
	}

	foreach ($cases as $label => $case) {
		list($rows, $error) = sheet_read_html_test_read($case[0]);
		pg_assert_same('', $error, $label . ' read');
		pg_assert_same(array(1 => array('s:' . $case[1])), $rows, $label);
	}
}

// Nothing the page names is fetched, and no entity of a DTD is expanded.
function test_sheet_read_html_fetches_nothing()
{
	list($rows, $error) = sheet_read_html_test_read('<!DOCTYPE html SYSTEM "http://127.0.0.1:9/x.dtd"><html><head><link rel="stylesheet" href="http://127.0.0.1:9/a.css"></head><body><table><tr><td><img src="http://127.0.0.1:9/a.png">A</td><td><iframe src="file:///etc/passwd"></iframe>B</td></tr></table></body></html>');

	pg_assert_same('', $error, 'read');
	pg_assert_same(array(1 => array('s:A', 's:B')), $rows, 'only the text');
}

// The ceilings: a file over the DOM ceiling, or a table over the .ods cell
// ceilings (a colspan counted for every cell it makes), is large; HTML with
// no table row is a file that cannot be read.
function test_sheet_read_html_ceilings()
{
	$row = '<tr><td>01.09.2026</td><td>12,00</td></tr>';
	list($rows, $error) = sheet_read_html_test_read('<table>' . str_repeat($row, (int) (PG_OFFICE_MAX_DOM / strlen($row)) + 1) . '</table>');
	pg_assert_same('large', $error, 'over the DOM ceiling');

	$wide = '<tr>' . str_repeat('<td colspan="1000"></td>', 100) . '</tr>';
	list($rows, $error) = sheet_read_html_test_read('<table>' . str_repeat($wide, (int) (PG_SHEET_ODS_MAX_CELLS / 100000) + 1) . '</table>');
	pg_assert_same('large', $error, 'colspans over the cell ceiling');

	list($rows, $error) = sheet_read_html_test_read('<table><tr><td>1</td></tr></table>' . str_repeat('<table><tr><td colspan="1000"></td></tr></table>', 2));
	pg_assert_same('', $error, 'a colspan of 1000 is read');
	pg_assert_same(1000, count($rows[2]), 'and makes its cells');

	list($rows, $error) = sheet_read_html_test_read('<table><tr><td colspan="100000">x</td></tr></table>');
	pg_assert_same(1000, count($rows[1]), 'a colspan is held to 1000 as browsers hold it');

	list($rows, $error) = sheet_read_html_test_read('<html><body><p>Kayıt bulunamadı</p></body></html>');
	pg_assert_same('read', $error, 'no table row');
	pg_assert_same(array(), $rows, 'no rows');
}

// The product importer's sheet names: an HTML table is one sheet.
function test_sheet_read_html_names()
{
	$dir = sys_get_temp_dir() . '/pg_sheet_html_' . bin2hex(random_bytes(4));
	mkdir($dir);
	$path = $dir . '/products.xls';
	file_put_contents($path, '<table><tr><td>Name</td></tr></table>');

	pg_assert_same(1, count(pg_sheet_names($path, 'xls', $error)), 'one sheet');
	pg_assert_same('', $error, 'no error');

	unlink($path);
	rmdir($dir);
}

// A cell's blanks fold into one; byte 0x85, the second half of "х", "Å" and
// "ą", is no blank.
function test_sheet_read_html_cell_keeps_whole_letters()
{
	list($rows, $error) = sheet_read_html_test_read("<html><head><meta charset=\"utf-8\"></head><body><table><tr><td>хлеб \t и  мех</td><td>Ångström mają</td></tr></table></body></html>");

	pg_assert_same('', $error);
	pg_assert_same(array(1 => array('s:хлеб и мех', 's:Ångström mają')), $rows);
}
