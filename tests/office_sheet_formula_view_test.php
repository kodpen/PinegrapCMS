<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the workbook grid's list of changes around the file's simple
 * formulas (assets/js/pg_office_view.js): a cell holding a formula counts as
 * holding the formula, not its result, and a row or column moved locks the
 * file's formulas, whose texts the save moves, and takes their results away;
 * a text a number format turned reaches the formulas as a typed cell does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a Node script after the view's source; its JSON output, or null when
// Node cannot run.
function office_sheet_formula_view_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsfv');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar L = window.pgOfficeView.sheetList;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the Node script answers JSON: ' . implode("\n", array_slice($out, 0, 8)));

	return $result;
}

function test_office_sheet_formula_cell_holds_its_formula()
{
	$result = office_sheet_formula_view_test_node(<<<'JS'
var sheets = [{ name: 'S', rows: [{ n: 1, cells: ['2', '4', ''] }], edit: { ok: true, locked: { D1: 'formula' }, formulas: { B1: 'A1*2', C1: 'A1/0', D1: 'IF(A1,1,2)' } } }];
var out = {};
out.same = L.values(sheets, [], 0, [{ row: 1, column: 1, value: '4' }]);
out.emptied = L.values(sheets, [], 0, [{ row: 1, column: 2, value: '' }]);
out.formula = L.values(sheets, [], 0, [{ row: 1, column: 1, value: '=A1*2' }]);
out.plain = L.values(sheets, [], 0, [{ row: 1, column: 0, value: '2' }]);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('sheet' => 0, 'cell' => 'B1', 'value' => '4')), $result['same'], "a value equal to the formula's result replaces the formula");
	pg_assert_same(array(array('sheet' => 0, 'cell' => 'C1', 'value' => '')), $result['emptied'], 'a formula with no result stored is emptied');
	pg_assert_same(array(), $result['formula'], 'the same formula written again is no change');
	pg_assert_same(array(), $result['plain'], 'a value cell holding the value is no change');
}

function test_office_sheet_formula_locked_after_a_move()
{
	$result = office_sheet_formula_view_test_node(<<<'JS'
var sheets = [{ name: 'S', rows: [{ n: 1, cells: ['2', '4'] }, { n: 2, cells: ['3', '6'] }], edit: { ok: true, locked: {}, formulas: { B1: 'A1*2', B2: 'A2*2' } } }];
var before = L.book(sheets, []).sheets[0].edit;
var after = L.book(sheets, [{ op: 'insert', sheet: 0, axis: 'row', at: 2 }]).sheets[0].edit;
console.log(JSON.stringify({ before: [before.locked, !!before.shifted], after: [after.locked, !!after.shifted, after.formulas] }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array(), false), $result['before'], 'open before any move');
	pg_assert_same(array(array('B1' => 'formula', 'B3' => 'formula'), true, array('B1' => 'A1*2', 'B3' => 'A2*2')), $result['after'], 'locked where they moved, marked moved');
}

// A cell of the file as a formula worked out here reads it: a date or a time
// is shown as text (2024-01-31, 12:30) while the file holds a day count, so
// it is not known here and the save works the formula out.
function test_office_sheet_formula_reads_file_cells()
{
	$result = office_sheet_formula_view_test_node(<<<'JS'
var V = L.fileValue;
console.log(JSON.stringify([
	V('12', null), V('abc', null), V('TRUE', null), V('', null),
	V('2024-01-31', { n: 'date' }), V('45322', { n: 'date' }),
	V('12:30', { n: 'other' }), V('36:15:20', { n: 'other' }), V('-00:30', { n: 'other' }),
	V('1.5E+03', { n: 'other' }), V('note', { n: 'other' }), V('12:30', null)
].map(function (value) { return value === undefined ? 'unknown' : value; })));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(12, 'abc', true, null), array_slice($result, 0, 4), 'numbers, texts, truth values and empty cells as before');
	pg_assert_same(array('unknown', 45322), array_slice($result, 4, 2), 'a date shown as a date is not known; a day count stays a number');
	pg_assert_same(array('unknown', 'unknown', 'unknown'), array_slice($result, 6, 3), 'a time shown as a time is not known, not read as the text 12:30');
	pg_assert_same(array(1500, 'note', '12:30'), array_slice($result, 9, 3), 'a number or a text of another format, and a text 12:30 of no format, as before');
}

// A formula whose result is a text reading like a number ("2.5" from a text
// cell, a version number) draws it as it is, as a text cell draws it; only a
// number result takes the panel's decimal mark (#16988).
function test_office_sheet_formula_text_result_keeps_its_point()
{
	$result = office_sheet_formula_view_test_node(<<<'JS'
var R = window.pgOfficeView.sheetNumber.result;
var F = { numberText: function (value) { return String(value); } };
var turkish = { decimal: ',', thousands: '.' };
console.log(JSON.stringify({
    text: R('2.5', F, null, turkish),
    textFormatted: R('2.5', F, { n: 'number', d: 2 }, turkish),
    number: R(2.5, F, null, turkish),
    numberFormatted: R(2.5, F, { n: 'number', d: 2 }, turkish)
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('2.5', $result['text'], 'a text result keeps its point');
	pg_assert_same('2.5', $result['textFormatted'], 'a text result under a Number format keeps its point too');
	pg_assert_same('2,5', $result['number'], 'a number result takes the panel decimal mark');
	pg_assert_same('2,50', $result['numberFormatted'], 'a number result under a Number format is drawn in it');
}

// The save of a moved row or column takes the results out of the sheet's
// formulas (pg_office_xlsx_strip_formula_values()): the grid shows them
// empty with the mark of a result not worked out, simple ones and others.
function test_office_sheet_formula_results_leave_after_a_move()
{
	$result = office_sheet_formula_view_test_node(<<<'JS'
var sheets = [{ name: 'S', rows: [
    { n: 1, cells: ['2', '4', 'x'], show: { 0: '2,00', 1: '4,00' } }, { n: 2, cells: ['3', '6', '7'], calc: [3] }, { n: 3, cells: ['5'] }
], edit: { ok: true, locked: { C2: 'formula', A2: 'value' }, formulas: { B1: 'A1*2', B2: 'A2*2', B9: 'A1' } } }];
var sent = JSON.stringify(sheets);
function rows(list) {
    return L.book(sheets, list).sheets[0].rows.map(function (row) {
        return [row.n, row.cells, (row.calc || []).slice().sort(), Object.keys(row.show || {})];
    });
}
console.log(JSON.stringify({
    row: rows([{ op: 'insert', sheet: 0, axis: 'row', at: 2 }]),
    gone: rows([{ op: 'delete', sheet: 0, axis: 'row', at: 1 }]),
    column: rows([{ op: 'insert', sheet: 0, axis: 'column', at: 0 }]),
    twice: rows([{ op: 'insert', sheet: 0, axis: 'row', at: 2 }, { op: 'delete', sheet: 0, axis: 'row', at: 2 }]),
    size: rows([{ op: 'height', sheet: 0, at: 1, value: 20 }])[0][1],
    sent: JSON.stringify(sheets) === sent
}));
JS
	);

	if ($result === null) {
		return;
	}

	$first = array(1, array('2', '', 'x'), array(1), array('0'));
	pg_assert_same(array($first, array(2, array(), array(), array()), array(3, array('3', '', ''), array(1, 2, 3), array()), array(4, array('5'), array(), array())), $result['row'], 'a row inserted');
	pg_assert_same(array(array(1, array('3', '', ''), array(1, 2, 3), array()), array(2, array('5'), array(), array())), $result['gone'], 'a row deleted');
	pg_assert_same(array(1, array('', '2', '', 'x'), array(2), array('1')), $result['column'][0], 'a column inserted');
	pg_assert_same($first, $result['twice'][0], 'an insert deleted again: the save took the results at the first');
	pg_assert_same(array('2', '4', 'x'), $result['size'], 'a row height leaves the results');
	pg_assert_true($result['sent'], 'the rows the server sent are not changed, so Undo gives the results back');
}

// The cells whose value a number format changed with nothing typed: the
// formulas over them are worked out again.
function test_office_sheet_formula_follows_a_turned_text()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js');
	pg_assert_contains('turned = turnedCells(workbook.sets[index]', $source, 'the live results start from them too');

	$result = office_sheet_formula_view_test_node(<<<'JS'
var N = window.pgOfficeView.sheetNumber;
var file = { A1: '19.10.2026', A2: 'abc', A3: '12', A4: '', A5: '19.10.2026', A6: '19.10.2026', A7: '19.10.2026' };
var texts = { A1: true, A2: true, A3: true, A5: true, A6: true, A7: true };
var sets = {
    A1: [{ number: 'date' }], A2: [{ number: 'date' }], A3: [{ number: 'number' }, { number: 'general' }], A4: [{ number: 'date' }],
    A5: [{ bold: true }], A6: [{ number: 'date' }, { typed: '5' }], A7: [{ number: 'percent' }]
};
var turned = L.turned || function () { return 'missing'; };
console.log(JSON.stringify([turned(sets, function (address) {
    return N.holds(file[address], N.fileKind(file[address], null, !!texts[address], false), null, sets[address], false, false, ',');
}), turned(undefined, null)]));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('A1', 'A3'), array()), $result, 'a text that became a date or a number, also when the format is taken off; not one the format left, an empty, a bold or a typed cell');
}
