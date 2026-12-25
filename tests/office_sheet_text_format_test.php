<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Text-formatted cell (@, built-in 49) of a workbook: the look
 * the reader gives it (includes/fn/office.php), and what the grid makes of
 * a value typed there (assets/js/pg_office_view.js) against the save
 * (pg_office_xlsx_typed_formula(), pg_office_xlsx_typed()): a formula or a
 * number typed into it stays text, as in Excel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a Node script after the formula engine's and the view's sources (F
// the engine with the Turkish names, N the view's sheetNumber); its JSON
// output, or null when Node cannot run.
function office_sheet_text_format_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgtf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_formula.js')
		. "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar F = window.pgOfficeFormula;\nF.define(" . json_encode(pg_office_formula_view_functions('tr')) . ", 'tr');\n"
		. "var N = window.pgOfficeView.sheetNumber || {};\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_office_sheet_text_format_look()
{
	pg_assert_same(array('n' => 'text'), pg_office_xlsx_number_look(49, null), 'the built-in Text format');
	pg_assert_same(array('n' => 'text'), pg_office_xlsx_number_look(164, '@'), 'a Text format of the workbook\'s own');
	pg_assert_same(array('n' => 'text'), pg_office_xlsx_number_look(165, '"No. "@'), 'text with words around it');
	pg_assert_same(array('n' => 'date'), pg_office_xlsx_number_look(166, 'd/m/yy;@'), 'Excel\'s locale date stays a date');
	pg_assert_same(array('n' => 'number', 'd' => 0, 'g' => 1), pg_office_xlsx_number_look(167, '_-* #,##0_-;-* #,##0_-;_-* "-"_-;_-@_-'), 'an accounting format\'s text section is not the first');
	pg_assert_same(array('n' => 'other'), pg_office_xlsx_number_look(48, null), 'another built-in format the controls do not offer');
	pg_assert_same(array('n' => 'other', 't' => 'time'), pg_office_xlsx_number_look(20, null), 'a built-in time says which time it shows');
	pg_assert_same(array('n' => 'other', 't' => 'hours_s'), pg_office_xlsx_number_look(164, '[h]:mm:ss'), 'and so does one of the workbook');

	// The look and the save's kinds agree on which styles are Text.
	foreach (array(array(49, null), array(164, '@'), array(166, 'd/m/yy;@'), array(167, '0.00')) as $format) {
		$look = pg_office_xlsx_number_look($format[0], $format[1]);
		$text = ($format[0] === 49) || (($format[1] !== null) && pg_office_xlsx_text_format($format[1]));

		pg_assert_same($text, isset($look['n']) && ($look['n'] === 'text'), 'look and save agree on ' . $format[0]);
	}
}

function test_office_sheet_text_format_typed_twin()
{
	$texts = array('=A1*2', '=SUM(A1:A3)', '=TOPLA(A1;A2)', '=B2*1,5', '=foo(', '12', 'abc', '');
	$formats = array('', 'text');
	$php = array();

	pg_office_typed_decimal_mark(',');

	foreach ($formats as $format) {
		foreach ($texts as $text) {
			$php[] = pg_office_xlsx_typed_formula($text, $format, 'tr');
		}
	}

	$stored = array(
		pg_office_xlsx_typed('12', 'empty', 'text', false),
		pg_office_xlsx_typed('12', 'number', 'text', false),
		pg_office_xlsx_typed('TRUE', 'bool', 'text', false),
	);
	pg_office_typed_decimal_mark('');

	pg_assert_same('A1*2', $php[0], 'the save keeps a formula typed into a General cell');
	pg_assert_same(null, $php[count($texts)], 'and text typed into a Text cell');
	pg_assert_same('string', $stored[0]['kind'], 'a number typed into a Text cell is text');

	$result = office_sheet_text_format_test_node('var texts = ' . json_encode($texts) . ";\n" . <<<'JS'
var looks = [{}, { n: 'text' }];
var out = { formulas: null, stored: null, aligned: null };

if (typeof N.typedFormula === 'function') {
    out.formulas = [];
    looks.forEach(function (look) {
        texts.forEach(function (text) {
            var tree = N.typedFormula(F, text, look, true, 'tr');

            out.formulas.push(tree ? F.text(tree) : null);
        });
    });
}

out.stored = [
    N.stored('12', true, { kind: 'empty' }, { n: 'text' }, false, ','),
    N.stored('12', true, { kind: 'number', number: '5' }, { n: 'text' }, false, ','),
    N.stored('12', true, { kind: 'empty' }, {}, false, ',')
];

if (typeof N.drawnNumber === 'function') {
    out.aligned = [
        N.drawnNumber('12', null),
        N.drawnNumber('12', { text: '12', num: false, kept: true }),
        N.drawnNumber('abc', { text: '1,5', num: true })
    ];
}

console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same($php, $result['formulas'], 'the grid reads a typed formula as the save does, a Text cell keeping it as text');
	pg_assert_same(array(null, null, '12'), $result['stored'], 'a number typed into a Text cell stores no number, as the save');
	pg_assert_same(array(true, false, true), $result['aligned'], 'text a Text cell keeps is not drawn as a number');
}
