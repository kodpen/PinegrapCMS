<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for number formats on workbook cells that hold text: a value typed
 * under Number, Money, Percent or Date (pg_office_xlsx_typed()), a format
 * entry turning the text of its range into numbers and dates
 * (pg_office_xlsx_format_parts()) read back with pg_office_read(), and the
 * grid's twins in assets/js/pg_office_view.js: the number and date a text
 * reads as, the text a number shows in its format, what a cell stores, the
 * count of text cells a format does not show and the recalculation
 * sentence.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a Node script after the view's source (N is its sheetNumber, L its
// sheetList); its JSON output, or null when Node cannot run.
function office_sheet_number_format_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar N = window.pgOfficeView.sheetNumber || {};\nvar L = window.pgOfficeView.sheetList;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A text cell that reads like a logical value or an error code is marked
// as text too: the grid read "TRUE" as TRUE and "#N/A" as an error, so
// =IF(A1;1;0) drew 1 where the save, reading text, writes #VALUE!.
function test_office_sheet_number_format_read_marks_logical_text()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '" xmlns:r="' . $rns . '"><sheetData>'
		. '<row r="1"><c r="A1" t="inlineStr"><is><t>TRUE</t></is></c><c r="B1" t="inlineStr"><is><t>FALSE</t></is></c><c r="C1" t="inlineStr"><is><t>#N/A</t></is></c>'
		. '<c r="D1" t="b"><v>1</v></c><c r="E1" t="e"><v>#DIV/0!</v></c><c r="F1" t="inlineStr"><is><t>True</t></is></c><c r="G1" t="s"><v>0</v></c></row>'
		. '</sheetData></worksheet>';
	$parts = office_sheet_number_format_test_parts($sheet);
	unset($parts['xl/worksheets/_rels/sheet1.xml.rels'], $parts['xl/tables/table1.xml']);
	$parts['xl/sharedStrings.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="' . $ns . '" count="1" uniqueCount="1"><si><t>#DIV/0!</t></si></sst>';

	list($path) = office_sheet_number_format_test_save($parts, array());
	$book = pg_office_read($path, 'liste.xlsx', true);
	@unlink($path);

	pg_assert_same(array('TRUE', 'FALSE', '#N/A', 'TRUE', '#DIV/0!', 'True', '#DIV/0!'), $book['sheets'][0]['rows'][0]['cells'], 'the cells as the grid gets them');
	pg_assert_same(array(0, 1, 2, 6), $book['sheets'][0]['rows'][0]['tx'], 'the texts "TRUE", "FALSE", "#N/A" and "#DIV/0!" are text; a logical value, an error and "True" are not marked');
}

function office_sheet_number_format_test_styles()
{
	return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		. '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
		. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
		. '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
		. '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
		. '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>';
}

// One sheet: row 1 a shared "1234,5", inline "abc", "19.10.2026", nothing,
// "007", the number 5, a text-formatted "42" and a SUM over them; row 2 a
// number-formatted cell that holds the text "12" and a table header "2024"
// in row 3 (a table A3:B4).
function office_sheet_number_format_test_parts($sheet = null)
{
	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$rns = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$pns = 'http://schemas.openxmlformats.org/package/2006/relationships';

	if ($sheet === null) {
		$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '" xmlns:r="' . $rns . '"><sheetData>'
			. '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="inlineStr"><is><t>abc</t></is></c><c r="C1" t="inlineStr"><is><t>19.10.2026</t></is></c>'
			. '<c r="E1" t="inlineStr"><is><t>007</t></is></c><c r="F1"><v>5</v></c><c r="G1" s="1" t="inlineStr"><is><t>42</t></is></c><c r="H1"><f>SUM(A1:G1)</f><v>5</v></c></row>'
			. '<row r="2"><c r="A2" s="2" t="inlineStr"><is><t>12</t></is></c></row>'
			. '<row r="3"><c r="A3" t="inlineStr"><is><t>2024</t></is></c><c r="B3" t="inlineStr"><is><t>Ad</t></is></c></row>'
			. '<row r="4"><c r="A4"><v>1</v></c><c r="B4" t="inlineStr"><is><t>x</t></is></c></row>'
			. '</sheetData><tableParts count="1"><tablePart r:id="rId1"/></tableParts></worksheet>';
	}

	return array(
		'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
		'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="' . $ns . '" xmlns:r="' . $rns . '"><sheets><sheet name="Liste" sheetId="1" r:id="rId1"/></sheets></workbook>',
		'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="' . $pns . '"><Relationship Id="rId1" Type="' . $rns . '/worksheet" Target="worksheets/sheet1.xml"/>'
			. '<Relationship Id="rId2" Type="' . $rns . '/styles" Target="styles.xml"/><Relationship Id="rId3" Type="' . $rns . '/sharedStrings" Target="sharedStrings.xml"/></Relationships>',
		'xl/styles.xml' => office_sheet_number_format_test_styles(),
		'xl/sharedStrings.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="' . $ns . '" count="1" uniqueCount="1"><si><t>1234,5</t></si></sst>',
		'xl/worksheets/sheet1.xml' => $sheet,
		'xl/worksheets/_rels/sheet1.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="' . $pns . '"><Relationship Id="rId1" Type="' . $rns . '/table" Target="../tables/table1.xml"/></Relationships>',
		'xl/tables/table1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><table xmlns="' . $ns . '" id="1" name="T" displayName="T" ref="A3:B4"><tableColumns count="2"><tableColumn id="1" name="2024"/><tableColumn id="2" name="Ad"/></tableColumns></table>',
	);
}

function office_sheet_number_format_test_save($parts, $changes)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_office_number_test_');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);

	foreach ($parts as $name => $xml) {
		$zip->addFromString($name, $xml);
	}

	$zip->close();
	$saved = pg_office_xlsx_save($path, $changes, pg_office_version($path), sys_get_temp_dir());
	@unlink(sys_get_temp_dir() . '/office_edit_' . sha1($path) . '.lock');

	return array($path, $saved);
}

function office_sheet_number_format_test_sheet($path)
{
	$zip = new ZipArchive();
	$zip->open($path);
	$xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
	$workbook = (string) $zip->getFromName('xl/workbook.xml');
	$zip->close();

	return array($xml, $workbook);
}

function office_sheet_number_format_test_format($range, $number)
{
	return array('op' => 'format', 'sheet' => 0, 'name' => 'Liste', 'range' => $range, 'set' => array('number' => $number));
}

function test_office_sheet_number_format_typed_over_text()
{
	pg_office_typed_decimal_mark(',');
	pg_assert_same(array('kind' => 'number', 'value' => '1234.5'), pg_office_xlsx_typed('1234,5', 'string', 'number', false), 'a number typed in a text cell formatted as a number');
	pg_assert_same(array('kind' => 'string', 'value' => 'abc'), pg_office_xlsx_typed('abc', 'string', 'number', false), 'words stay text there');
	pg_assert_same(array('kind' => 'string', 'value' => '007'), pg_office_xlsx_typed('007', 'string', 'number', false), 'a leading zero stays text');
	pg_assert_same(array('kind' => 'string', 'value' => '1234567890123456'), pg_office_xlsx_typed('1234567890123456', 'string', 'number', false), 'more than 15 digits stay text');
	pg_assert_same(array('kind' => 'number', 'value' => '46314'), pg_office_xlsx_typed('19.10.2026', 'string', 'date', false), 'a date typed in a text cell formatted as a date');
	pg_assert_same(array('kind' => 'string', 'value' => '45000'), pg_office_xlsx_typed('45000', 'string', 'date', false), 'a number in a text cell under a date stays text');
	pg_assert_same(array('kind' => 'number', 'value' => '45000'), pg_office_xlsx_typed('45000', 'number', 'date', false), 'and in a number cell stays a number');
	pg_assert_same(array('kind' => 'string', 'value' => '12'), pg_office_xlsx_typed('12', 'string', '', false), 'a text cell of no number format keeps text');
	pg_assert_same(array('kind' => 'string', 'value' => '12'), pg_office_xlsx_typed('12', 'empty', 'text', false), 'a cell formatted as text takes text');
	pg_assert_same(array('kind' => 'bool', 'value' => '1'), pg_office_xlsx_typed('TRUE', 'bool', 'number', false), 'a yes/no cell stays one');
	pg_office_typed_decimal_mark('');
}

function test_office_sheet_number_format_style_kinds()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	list($path) = office_sheet_number_format_test_save(office_sheet_number_format_test_parts(), array());
	$zip = new ZipArchive();
	$zip->open($path);
	$kinds = pg_office_xlsx_style_kinds($zip);
	$zip->close();
	@unlink($path);

	pg_assert_same(array(2 => true), $kinds['number'], 'the #,##0.00 style shows numbers');
	pg_assert_same('number', pg_office_xlsx_style_format($kinds, 2), 'its kind');
	pg_assert_same('text', pg_office_xlsx_style_format($kinds, 1), 'the @ style');
	pg_assert_same('', pg_office_xlsx_style_format($kinds, 0), 'the default style');
}

function test_office_sheet_number_format_entry_turns_text()
{
	pg_office_typed_decimal_mark(',');
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		pg_office_typed_decimal_mark('');
		return;
	}

	list($path, $saved) = office_sheet_number_format_test_save(office_sheet_number_format_test_parts(), array(office_sheet_number_format_test_format('A1:H4', 'number')));
	pg_assert_true($saved['ok'], 'saved: ' . (isset($saved['error']) ? $saved['error'] : ''));
	list($xml, $workbook) = office_sheet_number_format_test_sheet($path);

	pg_assert_true((bool) preg_match('/<c r="A1" s="\d+"><v>1234\.5<\/v><\/c>/', $xml), 'a shared text that reads as a number is a number: ' . $xml);
	pg_assert_contains('<t>abc</t>', $xml, 'other text stays');
	pg_assert_contains('<t>19.10.2026</t>', $xml, 'a date is no number');
	pg_assert_contains('<t>007</t>', $xml, 'a leading zero stays text');
	pg_assert_true((bool) preg_match('/<c r="G1" s="\d+"><v>42<\/v><\/c>/', $xml), 'a text-formatted cell follows the new format');
	pg_assert_true((bool) preg_match('/<c r="A2" s="\d+"><v>12<\/v><\/c>/', $xml), 'text under a number format already there turns too');
	pg_assert_contains('<t>2024</t>', $xml, 'a table header keeps its text');
	pg_assert_true((bool) preg_match('/<c r="H1" s="\d+"><f>SUM\(A1:G1\)<\/f><v>1281\.5<\/v><\/c>/', $xml), 'the simple formula is worked out again with the numbers: ' . $xml);
	pg_assert_contains('fullCalcOnLoad="1"', $workbook, 'the workbook is marked to calculate');
	pg_assert_false((bool) preg_match('/<c r="D1"/', $xml) && (bool) preg_match('/<c r="D1"[^>]*>\s*<v>/', $xml), 'an empty cell gets no value');

	$book = pg_office_read($path, 'liste.xlsx', true);
	pg_assert_true($book['ok'], 'read back');
	$row = $book['sheets'][0]['rows'][0];
	pg_assert_same('1234.5', $row['cells'][0], 'read back as a number');
	pg_assert_true(isset($row['show'][0]) && ($row['show'][0] !== '1234.5'), 'and shown in its format');
	pg_assert_same('abc', $row['cells'][1], 'the text read back');
	@unlink($path);

	// Date turns text that reads as a date; a number-like text stays.
	list($path, $saved) = office_sheet_number_format_test_save(office_sheet_number_format_test_parts(), array(office_sheet_number_format_test_format('A1:C1', 'date')));
	pg_assert_true($saved['ok'], 'saved as dates');
	list($xml) = office_sheet_number_format_test_sheet($path);
	pg_assert_true((bool) preg_match('/<c r="C1" s="\d+"><v>46314<\/v><\/c>/', $xml), 'a date text is a date');
	pg_assert_true((bool) preg_match('/<c r="A1" t="s" s="\d+"><v>0<\/v><\/c>/', $xml), 'a number text under a date stays text');
	$book = pg_office_read($path, 'liste.xlsx', true);
	pg_assert_same('2026-10-19', $book['sheets'][0]['rows'][0]['cells'][2], 'shown as a date');
	@unlink($path);

	// General changes no kind, and no formula result goes.
	list($path, $saved) = office_sheet_number_format_test_save(office_sheet_number_format_test_parts(), array(office_sheet_number_format_test_format('A1:H1', 'general')));
	pg_assert_true($saved['ok'], 'saved as general');
	list($xml, $workbook) = office_sheet_number_format_test_sheet($path);
	pg_assert_contains('<c r="A1" t="s"><v>0</v></c>', $xml, 'the text stays');
	pg_assert_contains('<f>SUM(A1:G1)</f><v>5</v>', $xml, 'the formula result stays');
	pg_assert_false(strpos($workbook, 'fullCalcOnLoad') !== false, 'no recalculation mark');
	@unlink($path);
	@array_map('unlink', (array) glob(sys_get_temp_dir() . '/office_edit_*.part'));
	pg_office_typed_decimal_mark('');
}

function test_office_sheet_number_format_typed_after_format()
{
	pg_office_typed_decimal_mark(',');
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		pg_office_typed_decimal_mark('');
		return;
	}

	// The format first, then a number typed into the text cell; and a
	// number typed into a text cell the file formats as a number.
	list($path, $saved) = office_sheet_number_format_test_save(office_sheet_number_format_test_parts(), array(
		office_sheet_number_format_test_format('B1', 'money'),
		array('sheet' => 0, 'name' => 'Liste', 'cell' => 'B1', 'value' => '99,9'),
		array('sheet' => 0, 'name' => 'Liste', 'cell' => 'A2', 'value' => '7'),
	));
	pg_assert_true($saved['ok'], 'saved');
	list($xml) = office_sheet_number_format_test_sheet($path);
	pg_assert_true((bool) preg_match('/<c r="B1" s="\d+"><v>99\.9<\/v><\/c>/', $xml), 'a number in the waiting money format');
	pg_assert_true((bool) preg_match('/<c r="A2" s="2"><v>7<\/v><\/c>/', $xml), 'a number in a text cell of a number format');
	@unlink($path);
	@array_map('unlink', (array) glob(sys_get_temp_dir() . '/office_edit_*.part'));
	pg_office_typed_decimal_mark('');
}

function test_office_sheet_number_format_read_marks_text()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	list($path) = office_sheet_number_format_test_save(office_sheet_number_format_test_parts(), array());
	$book = pg_office_read($path, 'liste.xlsx', true);
	@unlink($path);

	pg_assert_same(array(4, 6), $book['sheets'][0]['rows'][0]['tx'], 'the texts "007" and "42" read like a number, "1234,5" does not');
	pg_assert_same(array(0), $book['sheets'][0]['rows'][1]['tx'], 'the text "12"');
	pg_assert_false(isset($book['sheets'][0]['rows'][3]['tx']), 'a number is no text');
}

// "FALSE" typed into a cell holding a logical value is saved as one
// (pg_office_xlsx_typed()); the grid's formulas read it as text, so
// =IF(A1;1;0) drew #VALUE! where the save writes 0. The twin of
// pg_office_xlsx_parse_bool() reads it as the save does.
function test_office_sheet_number_format_typed_bool_twin()
{
	$texts = array('TRUE', 'false', ' True ', 'DOĞRU', 'doğru', 'YANLIŞ', 'yanlış', '1', '0', 'yes', '', 'TRUE!', "\tFALSE\n");
	$result = office_sheet_number_format_test_node('var texts = ' . json_encode($texts) . ";\n" . <<<'JS'
console.log(JSON.stringify({ read: typeof N.parseBool === 'function' ? texts.map(function (text) { return N.parseBool(text); }) : null }));
JS
	);

	if ($result === null) {
		return;
	}

	$php = array_map(function ($text) {
		$bool = pg_office_xlsx_parse_bool($text);

		return ($bool === null) ? null : ($bool === '1');
	}, $texts);

	pg_assert_same(array(true, false, true, true, true, false, false, true, false, null, null, null, false), $php, 'the save reads them so');
	pg_assert_same($php, $result['read'], 'the grid reads a typed yes/no as the save does');
}

function test_office_sheet_number_format_twins()
{
	$numbers = array('1234,5', '1234.50', '-0,5', '.5', '007', '0', '-0', '1e3', '2E-2', '1234567890123456', '123456789012345', 'abc', '', ' 12 ', '1.234,5', '+3', '1e999', '1,234', '-1,234,567.25', '1,23', '12,345,6', '0,123', '1,234e2', ',5');
	$dates = array('2026-10-19', '19.10.2026', '2026-10-19 08:30', '19.10.2026 08:30:15', '08:45', '25:30', '1899-12-30', '1899-12-31', '1900-01-01', '15.01.1900', '1900-02-01 06:00', '1900-02-28', '1900-02-28 23:59:59', '1900-02-29', '1900-03-01', '1904-01-01', '1904-02-28', '2026-02-29', '2024-02-29', '31.04.2026', 'abc', '45000');
	$values = array('1234.5', '-1234.567', '0.125', '-0.001', '1000000', '0', '1.005', '2.675', '99.995', '12');
	$looks = array(
		array('n' => 'number', 'd' => 2, 'g' => 1),
		array('n' => 'percent', 'd' => 2, 'g' => 0),
		array('n' => 'money', 'd' => 2, 'g' => 1, 'y' => '₺', 'p' => 'after'),
		array('n' => 'money', 'd' => 0, 'g' => 1, 'y' => '$', 'p' => 'before'),
		array('n' => 'number', 'd' => 0, 'g' => 0),
		array('n' => 'date'),
	);
	$separators = array('decimal' => ',', 'thousands' => '.');
	$serials = array('46314', '46314.354166667', '0', '0.5', '0.9993055556', '1', '1.0625', '15', '32.25', '59', '59.75', '60', '60.5', '61');

	$want = array('numbers' => array(), 'dates' => array(), 'dates1904' => array(), 'shown' => array(), 'text' => array(), 'text1904' => array());

	foreach ($numbers as $text) {
		$want['numbers'][] = pg_office_xlsx_parse_number($text, ',');
		$want['numbers'][] = pg_office_xlsx_parse_number($text, '.');
	}

	foreach ($dates as $text) {
		$want['dates'][] = pg_office_xlsx_parse_date($text, false);
		$want['dates1904'][] = pg_office_xlsx_parse_date($text, true);
	}

	foreach ($looks as $look) {
		foreach ($values as $value) {
			$want['shown'][] = pg_office_xlsx_shown_number($value, $look, $separators);
		}
	}

	foreach ($serials as $serial) {
		// Excel's days before 1 March 1900 are moved where the file is read.
		$want['text'][] = pg_office_xlsx_date(pg_sheet_excel_serial($serial), false);
		$want['text1904'][] = pg_office_xlsx_date($serial, true);
	}

	$result = office_sheet_number_format_test_node('var input = ' . json_encode(compact('numbers', 'dates', 'values', 'looks', 'separators', 'serials')) . ";\n" . <<<'JS'
var out = { numbers: [], dates: [], dates1904: [], shown: [], text: [], text1904: [] };
input.numbers.forEach(function (text) {
    out.numbers.push(N.parseNumber ? N.parseNumber(text, ',') : 'missing');
    out.numbers.push(N.parseNumber ? N.parseNumber(text, '.') : 'missing');
});
input.dates.forEach(function (text) {
    out.dates.push(N.parseDate ? N.parseDate(text, false) : 'missing');
    out.dates1904.push(N.parseDate ? N.parseDate(text, true) : 'missing');
});
input.looks.forEach(function (look) {
    input.values.forEach(function (value) { out.shown.push(N.shown ? N.shown(value, look, input.separators) : 'missing'); });
});
input.serials.forEach(function (serial) {
    out.text.push(N.dateText ? N.dateText(serial, false) : 'missing');
    out.text1904.push(N.dateText ? N.dateText(serial, true) : 'missing');
});
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same($want['numbers'], $result['numbers'], 'a typed number read as the save reads it');
	pg_assert_same($want['dates'], $result['dates'], 'a typed date read as the save reads it');
	pg_assert_same($want['dates1904'], $result['dates1904'], 'and in a 1904 workbook');
	pg_assert_same($want['shown'], $result['shown'], 'a number written as its format writes it after the save');
	pg_assert_same($want['text'], $result['text'], 'a day count as the preview shows a date');
	pg_assert_same($want['text1904'], $result['text1904'], 'and in a 1904 workbook');
}

// The first days of 1900 as Excel counts them: a number given the date
// format is drawn as Excel's day, and a date typed or read from the file is
// that number again, so the cell shows one day before and after the save.
function test_office_sheet_number_format_early_1900()
{
	$days = array('1' => '1900-01-01', '15' => '1900-01-15', '31' => '1900-01-31', '32' => '1900-02-01', '59' => '1900-02-28', '61' => '1900-03-01');
	$result = office_sheet_number_format_test_node('var days = ' . json_encode($days) . ";\n" . <<<'JS'
var date = { n: 'date' };
var out = { drawn: {}, typed: {}, file: {}, general: {} };
Object.keys(days).forEach(function (serial) {
    var was = N.fileKind(days[serial], date, false, false);
    out.drawn[serial] = N.dateText(N.stored(serial, true, { kind: 'empty' }, date, false, ','), false);
    out.typed[serial] = N.stored(days[serial], true, { kind: 'empty' }, date, false, ',');
    out.file[serial] = N.stored(days[serial], false, was, {}, false, ',');
});
out.sixty = N.dateText('60', false);
console.log(JSON.stringify(out));
JS
	);

	$serials = array_combine(array_keys($days), array_map('strval', array_keys($days)));

	foreach ($days as $serial => $day) {
		pg_assert_same(array('kind' => 'number', 'value' => (string) $serial), pg_office_xlsx_typed($day, 'empty', 'date', false), 'the save stores ' . $day);
	}

	if ($result === null) {
		return;
	}

	pg_assert_same($days, $result['drawn'], 'a typed number under the date format');
	pg_assert_same($serials, $result['typed'], 'a typed date');
	pg_assert_same($serials, $result['file'], 'a date of the file given the General format');
	pg_assert_same('1900-02-28', $result['sixty'], 'the 29 February that never was reads as the 28th');
}

// Dates of early 1900 typed into date cells, and turned from text by the
// date format, are in the saved sheet as Excel's numbers.
function test_office_sheet_number_format_early_1900_saved()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '"><sheetData><row r="1">'
		. '<c r="A1" t="inlineStr"><is><t>28.02.1900</t></is></c><c r="B1"><v>5</v></c></row></sheetData></worksheet>';
	$parts = office_sheet_number_format_test_parts($sheet);
	unset($parts['xl/worksheets/_rels/sheet1.xml.rels'], $parts['xl/tables/table1.xml']);

	list($path, $saved) = office_sheet_number_format_test_save($parts, array(
		office_sheet_number_format_test_format('A1:C1', 'date'),
		array('sheet' => 0, 'name' => 'Liste', 'cell' => 'B1', 'value' => '1900-01-15'),
		array('sheet' => 0, 'name' => 'Liste', 'cell' => 'C1', 'value' => '1'),
	));
	pg_assert_true($saved['ok'], 'saved: ' . (isset($saved['error']) ? $saved['error'] : ''));
	list($xml) = office_sheet_number_format_test_sheet($path);
	@unlink($path);
	@array_map('unlink', (array) glob(sys_get_temp_dir() . '/office_edit_*.part'));

	pg_assert_true((bool) preg_match('/<c r="A1" s="\d+"><v>59<\/v><\/c>/', $xml), 'a text turned into a date: ' . $xml);
	pg_assert_true((bool) preg_match('/<c r="B1" s="\d+"><v>15<\/v><\/c>/', $xml), 'a typed date');
	pg_assert_true((bool) preg_match('/<c r="C1" s="\d+"><v>1<\/v><\/c>/', $xml), 'a typed number');
}

function test_office_sheet_number_format_grid()
{
	$result = office_sheet_number_format_test_node(<<<'JS'
var out = {};
var number = L.look({}, [{ number: 'number' }]);
var money = L.look({ n: 'money', d: 0, g: 1, y: '€', p: 'before' }, [{ number: 'money', symbol: '₺' }]);
var date = L.look({ n: 'number', d: 2, g: 1 }, [{ number: 'date' }]);
out.looks = [number, money, date, L.look(number, [{ number: 'general' }])];
var text = N.fileKind('abc', null, false, false);
var numberText = N.fileKind('12', null, true, false);
var stored = N.fileKind('2026-10-19', { n: 'date' }, false, false);
out.kinds = [text.kind, numberText.kind, N.fileKind('12', null, false, false), stored, N.fileKind('', null, false, false).kind, N.fileKind('TRUE', null, false, false).kind];
out.stored = [
    N.stored('1234,5', false, N.fileKind('1234,5', null, false, false), number, false, ','),
    N.stored('12', false, numberText, number, false, ','),
    N.stored('12', false, numberText, {}, false, ','),
    N.stored('abc', false, text, number, false, ','),
    N.stored('19.10.2026', false, N.fileKind('19.10.2026', null, false, false), date, false, ','),
    N.stored('45000', false, numberText, date, false, ','),
    N.stored('2026-10-19', false, stored, number, false, ','),
    N.stored('99,9', true, text, money, false, ','),
    N.stored('12', true, text, {}, false, ','),
    N.stored('12', true, { kind: 'empty' }, {}, false, ','),
    N.stored('45000', true, text, date, false, ','),
    N.stored('45000', true, { kind: 'number', number: '1' }, date, false, ','),
    N.stored('=A1', true, { kind: 'empty' }, number, false, ',')
];
var cells = [
    { value: '1234,5', typed: false, was: N.fileKind('1234,5', null, false, false) },
    { value: 'abc', typed: false, was: text },
    { value: 'x', typed: true, was: { kind: 'empty' } },
    { value: '', typed: false, was: { kind: 'empty' } },
    { value: '5', typed: false, was: N.fileKind('5', null, false, false) },
    { value: '19.10.2026', typed: false, was: N.fileKind('19.10.2026', null, false, false) }
];
out.count = [N.textCount(cells, number, false, ','), N.textCount(cells, date, false, ','), N.textCount(cells, {}, false, ',')];
var simple = { ok: true, locked: {}, formulas: { C1: 'A1+B1' } };
var other = { ok: true, locked: { D1: 'formula' }, formulas: { D1: 'VLOOKUP(A1,B:C,2,0)' } };
var cell = [{ sheet: 0, cell: 'A1', value: '1' }];
out.recalc = [
    N.recalc(cell, { ok: true, locked: {}, formulas: {} }),
    N.recalc(cell, simple),
    N.recalc(cell, other),
    N.recalc([{ sheet: 0, range: [1, 0, 1, 0], set: { bold: true } }], other),
    N.recalc([{ sheet: 0, range: [1, 0, 1, 0], set: { number: 'number' } }], other),
    N.recalc([{ op: 'width', sheet: 0, column: 0, width: 10 }], other)
];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	foreach ($result['looks'] as &$look) {
		ksort($look);
	}

	unset($look);
	pg_assert_same(array('d' => 2, 'g' => 1, 'n' => 'number'), $result['looks'][0], 'Number as the save writes it: #,##0.00');
	pg_assert_same(array('d' => 2, 'g' => 1, 'n' => 'money', 'p' => 'after', 'y' => '₺'), $result['looks'][1], 'Money with its symbol after');
	pg_assert_same(array('n' => 'date'), $result['looks'][2], 'Date drops the decimals');
	pg_assert_same(array(), $result['looks'][3], 'General takes the number format off');
	pg_assert_same(array('string', 'string', array('kind' => 'number', 'number' => '12'), array('kind' => 'number', 'number' => '46314'), 'empty', 'bool'), $result['kinds'], 'what a cell of the file holds');
	pg_assert_same(array('1234.5', '12', null, null, '46314', null, '46314', '99.9', null, '12', null, '45000', null), $result['stored'], 'what a cell stores after the save');
	pg_assert_same(array(3, 3, 0), $result['count'], 'the text cells a format does not show: words, a typed word, a date under Number or a number text under Date');
	pg_assert_same(array(false, false, true, false, true, false), $result['recalc'], 'the recalculation sentence only for a formula the save does not work out');
}

// A Turkish panel (#12593): "20,5" typed into an empty cell is the number
// 20.5 at once, and a number written with a point (the file's, a formula's
// result) is drawn with the panel's decimal mark; dates, times and words
// stay as they are, and a point panel draws as before.
function test_office_sheet_number_format_decimal_mark()
{
	$result = office_sheet_number_format_test_node(<<<'JS'
var out = {};
out.typed = [N.stored('20,5', true, { kind: 'empty' }, {}, false, ','), N.stored('20,5', true, N.fileKind('1', null, false, false), {}, false, ','), N.stored('20,5', true, { kind: 'string' }, {}, false, ',')];
out.english = [N.stored('20,5', true, { kind: 'empty' }, {}, false, '.'), N.stored('1,234', true, { kind: 'empty' }, {}, false, '.'), N.stored('1,234.50', true, N.fileKind('1', null, false, false), {}, false, '.'), N.stored('20.5', true, { kind: 'empty' }, {}, false, '.')];
out.comma = ['27.5', '-0.25', '.5', '1.5E-05', '12', '2026-10-19', '12:30', 'abc', '1.2.3', ''].map(function (text) { return N.decimalText(text, ','); });
out.point = N.decimalText('27.5', '.');
out.none = N.decimalText('27.5', '');
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('20.5', '20.5', null), $result['typed'], 'a comma decimal typed into an empty or number cell is a number; a text cell keeps text');
	pg_assert_same(array(null, '1234', '1234.5', '20.5'), $result['english'], 'a point panel takes a comma as thousands grouping: "1,234" is 1234, "20,5" stays text (#12629)');
	pg_assert_same(array('27,5', '-0,25', ',5', '1,5E-05', '12', '2026-10-19', '12:30', 'abc', '1.2.3', ''), $result['comma'], 'numbers take the comma, the rest stays');
	pg_assert_same('27.5', $result['point'], 'a point panel draws a point');
	pg_assert_same('27.5', $result['none'], 'no separator given: as the file writes it');
}

// A formula worked out in the grid draws its result in the cell's number
// format, as the file shows it after the save: before, a Money cell's
// "1.234,50 ₺" turned into "1234,5" once a cell it reads was changed.
function test_office_sheet_number_format_formula_result()
{
	$result = office_sheet_number_format_test_node(<<<'JS'
var F = { numberText: function (value) { return String(value); } };
var turkish = { decimal: ',', thousands: '.' };
var english = { decimal: '.', thousands: ',' };
var drawn = typeof N.result === 'function' ? [
    N.result(1234.5, F, { n: 'money', d: 2, g: 1, y: '₺', p: 'after' }, turkish),
    N.result(0.125, F, { n: 'percent', d: 1 }, turkish),
    N.result(10 / 4, F, { n: 'number', d: 0, g: 1 }, english),
    N.result(1234.5, F, {}, turkish),
    N.result(1234.5, F, null, english),
    N.result({ error: '#DIV/0!' }, F, { n: 'money', d: 2, y: '₺' }, turkish),
    N.result('abc', F, { n: 'number', d: 2 }, turkish),
    N.result(true, F, { n: 'number', d: 2 }, turkish)
] : null;
console.log(JSON.stringify({ drawn: drawn }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('1.234,50 ₺', '12,5%', '3', '1234,5', '1234.5', '#DIV/0!', 'abc', 'TRUE'), $result['drawn'], 'a number in its format, the rest as the twin writes it');
}

// Under the Date format or a time format a result is a day or a time, as
// the preview reads the saved file: the numbers 1 to 60, a workbook counting
// from 1904, a fraction, a day past the years a script's Date holds and one
// before the year 0.
function test_office_sheet_number_format_formula_result_dates()
{
	$values = array(46315, 1, 2, 59, 60, 61, 0, 0.4375, 46314.354166666664, -5, -800000, 200000000);
	$times = array(0, 0.4375, 0.9999, 1.5104282407407408, -0.0210069, 46314.354166666664);
	$kinds = array('time', 'time_s', 'hours', 'hours_s', 'minutes', 'minutes_e');
	$want = array('days' => array(), 'days1904' => array(), 'times' => array());

	foreach ($values as $value) {
		$want['days'][] = pg_office_xlsx_date(pg_sheet_excel_serial($value), false);
		$want['days1904'][] = pg_office_xlsx_date($value, true);
	}

	foreach ($kinds as $kind) {
		foreach ($times as $value) {
			$want['times'][] = pg_office_xlsx_time($value, $kind);
		}
	}

	$result = office_sheet_number_format_test_node('var input = ' . json_encode(compact('values', 'times', 'kinds')) . ";\n" . <<<'JS'
var F = { numberText: function (value) { return String(value); } };
var turkish = { decimal: ',', thousands: '.' };
var date = { n: 'date' };
var out = { times: [] };
out.days = input.values.map(function (value) { return N.result(value, F, date, turkish, false); });
out.days1904 = input.values.map(function (value) { return N.result(value, F, date, turkish, true); });
input.kinds.forEach(function (kind) {
    input.times.forEach(function (value) { out.times.push(N.result(value, F, { n: 'other', t: kind }, turkish, false)); });
});
out.rest = [
    N.result({ error: '#VALUE!' }, F, date, turkish, false),
    N.result('abc', F, date, turkish, false),
    N.result(true, F, date, turkish, false),
    N.result(2.5, F, L.look(date, [{ number: 'general' }]), turkish, false),
    N.result(2.5, F, L.look({ n: 'other', t: 'time' }, [{ number: 'number' }]), turkish, false),
    N.result(2.5, F, L.look({ n: 'other', t: 'time' }, [{ number: 'general' }]), turkish, false),
    N.result(2, F, L.look({}, [{ number: 'date' }]), turkish, false)
];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same($want['days'], $result['days'], 'a day as the saved file shows it');
	pg_assert_same($want['days1904'], $result['days1904'], 'and in a 1904 workbook');
	pg_assert_same($want['times'], $result['times'], 'a time as the saved file shows it');
	pg_assert_same(array('#VALUE!', 'abc', 'TRUE', '2,5', '2,50', '2,5', '1900-01-02'), $result['rest'], 'the rest as before; the format taken off, changed and given');
}

// A formula reads a typed value as the save stores it: in a date or a time
// cell the day count, in every kind of cell the save tells apart.
function test_office_sheet_number_format_typed_reads()
{
	$texts = array('19.10.2026', '2026-10-19', '19.10.2026 08:30', '12:30', '9:05', '36:15:20', '1900-01-01', '28.02.1900', '1900-02-29', '1899-12-31', '1904-01-02', '5', '20,5', '20%', 'abc', '=x', 'TRUE');
	$looks = array('date' => array('n' => 'date'), 'time' => array('n' => 'other', 't' => 'time'), 'other' => array('n' => 'other'), 'general' => new stdClass(), 'text' => array('n' => 'text'), 'number' => array('n' => 'number', 'd' => 2));
	$formats = array('date' => 'date', 'time' => 'date', 'other' => '', 'general' => '', 'text' => 'text', 'number' => 'number');
	$kinds = array('empty', 'number', 'string', 'bool');
	$want = array();

	foreach (array(false, true) as $date1904) {
		foreach ($formats as $name => $format) {
			foreach ($kinds as $kind) {
				foreach ($texts as $text) {
					$typed = pg_office_xlsx_typed($text, $kind, $format, $date1904);
					$value = ($typed['kind'] === 'number') ? (float) $typed['value'] : (($typed['kind'] === 'bool') ? ($typed['value'] === '1') : $typed['value']);
					$want[] = json_encode(array($date1904, $name, $kind, $text, is_float($value) ? sprintf('%.8F', $value) : $value), JSON_UNESCAPED_UNICODE);
				}
			}
		}
	}

	$decimal = pg_office_typed_decimal_mark();
	$result = office_sheet_number_format_test_node('var input = ' . json_encode(compact('texts', 'looks', 'kinds', 'decimal')) . ";\n" . <<<'JS'
var out = [];
[false, true].forEach(function (date1904) {
    Object.keys(input.looks).forEach(function (name) {
        input.kinds.forEach(function (kind) {
            input.texts.forEach(function (text) {
                var look = input.looks[name];
                var value = N.holds ? N.held(N.holds('', { kind: kind }, look, [{ typed: text }], false, date1904, input.decimal), look) : 'missing';
                out.push(JSON.stringify([date1904, name, kind, text, typeof value === 'number' ? value.toFixed(8) : value]));
            });
        });
    });
});
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same($want, $result, 'a typed value as the save stores it');
}

// A formula over a cell of the file under a waiting format: a text turned
// into a date is its day count, a date or a time given another format is
// not known here rather than read as the text the preview wrote.
function test_office_sheet_number_format_file_reads()
{
	$result = office_sheet_number_format_test_node(<<<'JS'
function reads(value, before, set, text) {
    var was = N.fileKind(value, before, !!text, false);
    var found = N.holds ? N.held(N.holds(value, was, before, set ? [{ number: set }] : [], false, false, ','), before) : 'missing';

    return found === undefined ? 'unknown' : found;
}
var date = { n: 'date' };
var time = { n: 'other', t: 'time' };
console.log(JSON.stringify([
    reads('19.10.2026', null, 'date'), reads('28.02.1900', null, 'date'), reads('abc', null, 'date'), reads('19.10.2026', null, ''), reads('5', null, 'date'),
    reads('2026-10-19', date, ''), reads('2026-10-19', date, 'general'), reads('2026-10-19', date, 'number'),
    reads('12:30', time, ''), reads('12:30', time, 'number'), reads('12:30', null, ''),
    N.stored('5', true, N.fileKind('12:30', time, false, false), time, false, ','),
    N.stored('12:30', false, N.fileKind('12:30', time, false, false), { n: 'number' }, false, ',')
]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(46314, 59, 'abc', '19.10.2026', 5), array_slice($result, 0, 5), 'a text turned into a date, and what stays');
	pg_assert_same(array('unknown', 'unknown', 'unknown'), array_slice($result, 5, 3), 'a date of the file, its format kept, taken off or changed');
	pg_assert_same(array('unknown', 'unknown', '12:30'), array_slice($result, 8, 3), 'a time of the file; the same text with no format is text');
	pg_assert_same(array('5', null), array_slice($result, 11), 'a cell showing a time holds a number, not known from its text');
}

// A date or a time of the file reaches the grid with its day count
// (row.at), so a formula over it reads the seconds and the day its text
// leaves out, as the save does; a text reading like a date has none.
function test_office_sheet_number_format_file_day_counts()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$parts = office_sheet_number_format_test_parts('<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '"><sheetData>'
		. '<row r="1"><c r="A1" s="3"><v>46314.60417824</v></c><c r="B1" s="4"><v>1.25</v></c><c r="C1" s="3"><v>60</v></c><c r="D1"><v>7</v></c><c r="E1" s="3" t="inlineStr"><is><t>2026-10-19</t></is></c></row>'
		. '<row r="2"><c r="A2"><f>A1*1</f><v>0</v></c><c r="B2"><f>B1*1</f><v>0</v></c><c r="C2"><f>C1*1</f><v>0</v></c><c r="D2"><v>1</v></c></row></sheetData></worksheet>');
	unset($parts['xl/worksheets/_rels/sheet1.xml.rels'], $parts['xl/tables/table1.xml']);
	$parts['xl/styles.xml'] = str_replace(array('<cellXfs count="3">', '</cellXfs>'), array('<cellXfs count="5">', '<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="20" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'), $parts['xl/styles.xml']);
	list($path, $saved) = office_sheet_number_format_test_save($parts, array(array('sheet' => 0, 'name' => 'Liste', 'cell' => 'D2', 'value' => '2')));
	pg_assert_true($saved['ok'], 'saved');
	$book = pg_office_read($path, 'a.xlsx', true);
	@unlink($path);
	@array_map('unlink', (array) glob(sys_get_temp_dir() . '/office_edit_*.part'));

	$rows = $book['sheets'][0]['rows'];
	pg_assert_same(array('46314.60417824', '1.25', '60'), isset($rows[0]['at']) ? $rows[0]['at'] : null, 'the day counts of the dates and the time, not of a number or a text');
	pg_assert_false(isset($rows[1]['at']), 'a row without a date has none');

	$result = office_sheet_number_format_test_node('var row = ' . json_encode($rows[0]) . ', looks = ' . json_encode($book['looks']) . ";\n" . <<<'JS'
function reads(column, sets) {
    var look = looks[row.s[column]];
    var was = N.fileKind(row.cells[column], look, false, false, row.at ? row.at[column] : undefined);
    var found = N.held(N.holds(row.cells[column], was, look, sets, false, false, ','), look);
    return found === undefined ? 'unknown' : found;
}
var moved = L.book([{ name: 'S', rows: [row], edit: { ok: true } }], [{ op: 'insert', sheet: 0, axis: 'column', at: 1 }]).sheets[0].rows[0];
console.log(JSON.stringify({ read: [0, 1, 2].map(function (column) { return reads(column, []); }),
    formatted: reads(1, [{ number: 'number' }]), typed: reads(1, [{ typed: '0:30' }]), text: reads(4, []), at: moved.at || null }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array_map('floatval', array_slice($rows[1]['cells'], 0, 3)), array_map('floatval', $result['read']), 'read as the save read them');
	pg_assert_same(1.25, $result['formatted'], 'under another format too');
	pg_assert_same(0.0208333333, $result['typed'], 'a typed time takes its place');
	pg_assert_same('unknown', $result['text'], 'a text reading like a date is not taken for one');
	pg_assert_same(array(0 => '46314.60417824', 2 => '1.25', 3 => '60'), $result['at'], 'they move with their columns');
}

// The changes of one cell are taken in their order, as the save takes them:
// a date typed under Date stays its day count when the format is taken off,
// and a text a format turned stays the number it became.
function test_office_sheet_number_format_order()
{
	if (!pg_office_ready()) {
		pg_assert_true(true, 'no zip extension here');
		return;
	}

	$cases = array(
		'B1' => array(array('number' => 'date'), array('typed' => '19.10.2026'), array('number' => 'general')),
		'C1' => array(array('number' => 'date'), array('typed' => '19.10.2026'), array('number' => 'percent')),
		'D1' => array(array('typed' => '19.10.2026'), array('number' => 'date')),
		'E1' => array(array('typed' => '19.10.2026'), array('number' => 'number'), array('number' => 'general')),
		'F1' => array(array('typed' => '19.10.2026'), array('number' => 'date'), array('bold' => true), array('number' => 'general')),
		'G1' => array(array('number' => 'percent'), array('typed' => '20%'), array('number' => 'date')),
		'A2' => array(array('number' => 'date'), array('bold' => true), array('number' => 'general')),
		'B2' => array(array('number' => 'date'), array('typed' => 'abc'), array('number' => 'general')),
		'C2' => array(array('number' => 'date'), array('typed' => '5')),
		'D2' => array(array('typed' => '12')),
	);
	$ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . $ns . '"><sheetData>'
		. '<row r="2"><c r="A2" t="inlineStr"><is><t>28.02.1900</t></is></c><c r="B2"><v>7</v></c><c r="C2" t="inlineStr"><is><t>x</t></is></c><c r="D2" t="inlineStr"><is><t>x</t></is></c></row></sheetData></worksheet>';
	$file = array('A2' => array('28.02.1900', 'string'), 'B2' => array('7', 'number'), 'C2' => array('x', 'string'), 'D2' => array('x', 'string'));
	$changes = array();
	$input = array();

	foreach ($cases as $cell => $steps) {
		foreach ($steps as $step) {
			$changes[] = isset($step['typed'])
				? array('sheet' => 0, 'name' => 'Liste', 'cell' => $cell, 'value' => $step['typed'])
				: array('op' => 'format', 'sheet' => 0, 'name' => 'Liste', 'range' => $cell, 'set' => $step);
		}

		$input[$cell] = array(isset($file[$cell]) ? $file[$cell] : array('', 'empty'), $steps);
	}

	$parts = office_sheet_number_format_test_parts($sheet);
	unset($parts['xl/worksheets/_rels/sheet1.xml.rels'], $parts['xl/tables/table1.xml']);
	list($path, $saved) = office_sheet_number_format_test_save($parts, $changes);
	pg_assert_true($saved['ok'], 'saved: ' . (isset($saved['error']) ? $saved['error'] : ''));
	list($xml) = office_sheet_number_format_test_sheet($path);
	@unlink($path);
	@array_map('unlink', (array) glob(sys_get_temp_dir() . '/office_edit_*.part'));

	$want = array();

	foreach (array_keys($cases) as $cell) {
		pg_assert_true((bool) preg_match('/<c r="' . $cell . '"([^>]*)>(.*?)<\/c>/', $xml, $match), $cell . ' is in the saved sheet');
		$want[$cell] = (strpos($match[1], ' t="') === false) ? 'number ' . (float) strip_tags($match[2]) : 'text';
	}

	pg_assert_same('number 46314', $want['B1'], 'the save keeps the day count');

	$result = office_sheet_number_format_test_node('var input = ' . json_encode($input) . ', decimal = ' . json_encode(pg_office_typed_decimal_mark()) . ";\n" . <<<'JS'
var out = {};
Object.keys(input).forEach(function (cell) {
    var was = { kind: input[cell][0][1] };
    if (was.kind === 'number') { was.number = input[cell][0][0]; }
    var value = N.holds ? N.held(N.holds(input[cell][0][0], was, null, input[cell][1], false, false, decimal), null) : 'missing';
    out[cell] = typeof value === 'number' ? 'number ' + value : 'text';
});
out.fixed = N.holds ? N.held(N.holds('19.10.2026', { kind: 'string' }, null, [{ number: 'date' }], true, false, decimal), null) : 'missing';
out.place = L.book([{ name: 'S', rows: [], edit: { ok: true } }], [
    { sheet: 0, range: [1, 0, 1, 0], set: { number: 'date' } }, { sheet: 0, cell: 'A1', value: '5' },
    { sheet: 0, range: [1, 0, 1, 0], set: { number: 'general' } }, { op: 'insert', sheet: 0, axis: 'row', at: 1 }
]).sets[0].A2;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('number' => 'date'), array('typed' => '5'), array('number' => 'general')), $result['place'], 'a typed value keeps its place among the formats, moved with its row');
	pg_assert_same('19.10.2026', $result['fixed'], 'a text no format turns stays');
	unset($result['place'], $result['fixed']);
	pg_assert_same($want, $result, 'what a cell holds in the grid is what the save writes');
}

function test_office_sheet_number_format_strings()
{
	$strings = pg_office_view_strings() + pg_office_format_view_strings();

	pg_assert_same('This sheet\'s other formulas are worked out again when the file is opened in a spreadsheet program.', lang($strings['recalc']), 'the recalculation sentence says which formulas');
	pg_assert_contains('{1}', $strings['format_text_number'], 'the count of text cells');
	pg_assert_contains('{1}', $strings['format_text_date'], 'and under Date');
	pg_assert_true(isset($strings['number_decimal'], $strings['number_thousands'], $strings['money_symbol']), 'the grid writes numbers as the save');
}
