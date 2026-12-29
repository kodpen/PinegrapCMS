<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for telling the person that a figure was rounded to the decimals its
 * Number or Money column keeps: a cell and the row drawer
 * (includes/workspace/wtable_screen.php), an import
 * (includes/workspace/wtable_import.php) and /create row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');

// What is told of one figure typed into one column, the site writing
// decimals with a comma or a dot.
function workspace_wtable_decimals_told($type, $options, $raw, $comma = true)
{
	$own = ws_calc_decimal_comma();
	ws_calc_decimal_comma($comma);

	try {
		return ws_wtable_screen_rounded_text(array(7 => array('id' => 7, 'name' => 'Weight', 'type' => $type, 'required' => 0, 'options' => $options)), array(7 => $raw));
	} finally {
		ws_calc_decimal_comma($own);
	}
}

// A function's text in a source file, to its closing line.
function workspace_wtable_decimals_told_part($file, $from, $to)
{
	$text = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = strpos($text, $from);
	pg_assert_true($start !== false, $from);

	return substr($text, $start, strpos($text, $to, $start) - $start);
}

// A figure with more decimals than its column keeps is told with what was kept.
function test_workspace_wtable_decimals_told_kept_figure()
{
	$raise = ' To keep more, raise Decimals under Columns.';

	pg_assert_same("Weight: Rounded to 7 (Decimals: 0)." . $raise, workspace_wtable_decimals_told('number', array(), '6,5'), 'a Number column keeps none unless told');
	pg_assert_same("Weight: Rounded to 6,6 (Decimals: 1)." . $raise, workspace_wtable_decimals_told('number', array('decimals' => 1), '6,55'));
	pg_assert_same("Weight: Rounded to 6.6 (Decimals: 1)." . $raise, workspace_wtable_decimals_told('number', array('decimals' => 1), '6.55', false), 'the site writes a dot');
	pg_assert_same("Weight: Rounded to 7 (Decimals: 0)." . $raise, workspace_wtable_decimals_told('number', array(), '6.5'), 'the other decimal sign');

	$columns = array(7 => array('id' => 7, 'name' => 'Weight', 'type' => 'number', 'options' => array()));
	pg_assert_same('Rounded to 7 (Decimals: 0).' . $raise, ws_wtable_screen_rounded_text($columns, array(7 => '6.55'), false), 'under the cell itself its column needs no name');

	$money = workspace_wtable_decimals_told('money', array('decimals' => 2, 'currency' => 'TRY'), '12,345');
	pg_assert_contains('Weight: Rounded to 12,3', $money);
	pg_assert_contains("(Decimals: 2)." . $raise, $money);
}

// A column at its most decimals is not told to be raised.
function test_workspace_wtable_decimals_told_at_the_most()
{
	pg_assert_same("Weight: Rounded to 0,123457 (Decimals: 6).", workspace_wtable_decimals_told('number', array('decimals' => 6), '0,1234567'));
}

// A figure that loses nothing says nothing.
function test_workspace_wtable_decimals_told_nothing_lost()
{
	foreach (array('6,50', '6,5', '6', '', '1,1', '2,3', '1234567,8', '-0,7', 'abc') as $raw) {
		pg_assert_same('', workspace_wtable_decimals_told('number', array('decimals' => 1), $raw), 'one decimal: "' . $raw . '"');
	}

	foreach (array('1,15', '19,99', '8,20', '1.005,10', '999999,99') as $raw) {
		pg_assert_same('', workspace_wtable_decimals_told('money', array('decimals' => 2, 'currency' => 'TRY'), $raw), 'money: "' . $raw . '"');
	}

	pg_assert_same('', workspace_wtable_decimals_told('text', array(), '6,55'), 'a text');

	// Every figure of a column's own decimals, whatever its float comes to.
	for ($i = 1; $i < 20000; $i += 7) {
		pg_assert_true(!ws_wtable_screen_figure_rounds((float) ($i / 100), 2), 'kept whole: ' . ($i / 100));
	}
}

// An import counts the figures its columns rounded.
function test_workspace_wtable_decimals_told_import()
{
	$own = ws_calc_decimal_comma();
	ws_calc_decimal_comma(true);

	$columns = array(
		1 => array('id' => 1, 'name' => 'Item', 'type' => 'text', 'options' => array()),
		2 => array('id' => 2, 'name' => 'Weight', 'type' => 'number', 'options' => array('decimals' => 1)),
		3 => array('id' => 3, 'name' => 'Price', 'type' => 'money', 'options' => array('decimals' => 2, 'currency' => 'TRY')),
	);
	$map = array(0 => 1, 1 => 2, 2 => 3);

	try {
		pg_assert_same(array('Weight', 'Price'), ws_wtable_import_rounded(array('6,55', '6,55', '₺12,345'), $map, $columns));
		pg_assert_same(array(), ws_wtable_import_rounded(array('6,55', '6,50', '12,30 TL'), $map, $columns));
		pg_assert_same(array(), ws_wtable_import_rounded(array('Bolt', '', 'abc'), $map, $columns));
	} finally {
		ws_calc_decimal_comma($own);
	}

	pg_assert_contains('Weight (3), Price (1)', ws_wtable_import_rounded_text(array('Weight' => 3, 'Price' => 1)));
	pg_assert_contains('Weight (3)', ws_wtable_import_report_text(array('added' => 4, 'updated' => 0, 'refused' => array(), 'refused_count' => 0, 'rounded' => array('Weight' => 3))), 'the notice after an import');
}

// A cell, the row drawer and /create row tell it.
function test_workspace_wtable_decimals_told_places()
{
	$screen = '/workspace_wtables.php';
	pg_assert_contains('ws_wtable_screen_rounded_text(', workspace_wtable_decimals_told_part($screen, "case 'row_cell':", 'exit;'), 'a cell of the grid');
	pg_assert_contains('$liveform->add_warning(h($rounded));', workspace_wtable_decimals_told_part($screen, "if ((\$action === 'row_save') && \$result['ok']) {", 'go($back);'), 'the row drawer, a new row and a kept one: a warning, as the head swallows a save\'s notice');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_wtable_grid.js');
	pg_assert_contains('if ((!answer.ok || answer.rounded) && cell) {', $js, 'the note under the cell is seen, not only read out');

	pg_assert_contains("'rounded' => ws_wtable_screen_rounded_text(", workspace_wtable_decimals_told_part('/includes/workspace/commands.php', 'function ws_command_row(', "\n}\n"));
	pg_assert_contains("toast(result.command.rounded, 'warning'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}
