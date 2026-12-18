<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the column width units of the workbook grid
 * (assets/js/pg_office_view.js): a <col> width in the file holds the
 * characters and the 5 pixels of cell padding (ECMA-376 Part 1, 18.3.1.13),
 * so it is drawn as a spreadsheet draws it at 100 %, and the Column width
 * field shows and takes the characters a spreadsheet's own dialog shows.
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
function office_size_units_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsu');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar U = window.pgOfficeView.sheetSizes;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The widths Excel writes for its default column (8.43 characters, 64 px)
// and for columns set to 8 and 20 characters in its Column Width dialog.
function test_office_size_units_file_width_drawn()
{
	$result = office_size_units_test_node(<<<'JS'
console.log(JSON.stringify({
	px: [U.widthPx(9.140625), U.widthPx(8.7109375), U.widthPx(20.7109375), U.widthPx(9.14), U.widthPx(20.71)],
	chars: [U.charsOf(9.140625), U.charsOf(8.7109375), U.charsOf(20.7109375), U.charsOf(9.14)],
	file: [U.widthFromChars(8.43), U.widthFromChars(8), U.widthFromChars(20), U.widthFromChars(255)],
	drag: [U.widthOf(64), U.widthOf(145)],
	round: [U.charsOf(U.widthFromChars(20)), U.charsOf(U.widthFromChars(12.5)), U.widthPx(U.widthOf(145))]
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(64, 61, 145, 64, 145), $result['px'], 'a width of the file is drawn at the pixels a spreadsheet draws it, its padding counted once');
	pg_assert_same(array(8.43, 8, 20, 8.43), $result['chars'], 'the field shows the characters a spreadsheet\'s Column Width dialog shows');
	pg_assert_same(array(9.14, 8.71, 20.71, 255), $result['file'], 'typed characters are saved as the file\'s width, padding included, inside the save\'s limit');
	pg_assert_same(array(9.14, 20.71), $result['drag'], 'a dragged width is saved in the file\'s units');
	pg_assert_same(array(20, 12.43, 145), $result['round'], 'whole characters typed and drawn come back the same; a part of one snaps to whole pixels, as in a spreadsheet');
}
