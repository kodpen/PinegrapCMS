<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a workflow table import reads from a file
 * (includes/workspace/wtable_import.php): a CSV saved as UTF-16, figures
 * too large for a number column, the tick words Turkish Excel writes, and
 * amounts too large for a money column.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/blocks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

function test_workspace_wtable_import_values_utf16()
{
	$text = "Ad\tŞehir\r\nAyşe\t\"İzmir, Konak\"\r\n";
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');
	$expected = array(array('Ad', 'Şehir'), array('Ayşe', 'İzmir, Konak'));

	// Excel's "Unicode Text" and other exporters write UTF-16 with a BOM.
	file_put_contents($path, "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'));
	pg_assert_same($expected, ws_wtable_import_file_table($path, 'list.csv', 10)['table'], 'UTF-16 little-endian is read as text');

	file_put_contents($path, "\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'));
	pg_assert_same($expected, ws_wtable_import_file_table($path, 'list.tsv', 10)['table'], 'UTF-16 big-endian is read as text');

	unlink($path);

	pg_assert_same("Ad\n", ws_wtable_import_utf16("\xFF\xFE" . mb_convert_encoding("Ad\n", 'UTF-16LE', 'UTF-8')));
	pg_assert_same(null, ws_wtable_import_utf16("\xEF\xBB\xBFAd\n"), 'UTF-8 is left to the reader');
	pg_assert_same(null, ws_wtable_import_utf16("Ad;Soyad\n"));
}

function test_workspace_wtable_import_values_large_figures()
{
	// Order, card and package numbers of 16 digits: a number column refuses
	// them (out_of_range) and a float would change their last digits.
	$guess = ws_wtable_import_guess(array('1234567890123456', '2234567890123456', '3'));
	pg_assert_same('text', $guess['type'], 'a figure past the number column\'s range keeps the column text');
	pg_assert_same('number', ws_wtable_import_guess(array('999999999999999', '3'))['type'], 'fifteen digits are still a number');
	pg_assert_same('number', ws_wtable_import_guess(array('1.234.567,89', '12'))['type']);
}

function test_workspace_wtable_import_values_turkish_ticks()
{
	// Turkish Excel writes TRUE and FALSE as DOĞRU and YANLIŞ in a CSV.
	pg_assert_same(true, ws_wtable_import_checkbox('DOĞRU'));
	pg_assert_same(false, ws_wtable_import_checkbox('YANLIŞ'));
	pg_assert_same(false, ws_wtable_import_checkbox('yanlış'));
	pg_assert_same('checkbox', ws_wtable_import_guess(array('DOĞRU', 'YANLIŞ', 'DOĞRU', 'YANLIŞ'))['type']);
	pg_assert_same(false, ws_wtable_import_cell(array('type' => 'checkbox', 'options' => array()), 'YANLIŞ'));
}

function test_workspace_wtable_import_values_money_range()
{
	$column = array('type' => 'money', 'options' => array('decimals' => 2));

	pg_assert_same(1234567, ws_wtable_import_cell($column, '12.345,67 TL'));

	// Past the store's range the amount goes as a float, which the cell
	// check refuses (out_of_range), never as an integer cut to garbage.
	$cell = ws_wtable_import_cell($column, '99999999999999999999 TL');
	pg_assert_true(is_float($cell), 'an amount past the range is no integer');
	pg_assert_same('out_of_range', ws_wtable_cell_check($column, $cell)['error'] ?? '', 'the store refuses it by its range');
}
