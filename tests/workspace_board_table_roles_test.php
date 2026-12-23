<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the Planning Board's grid as a screen reader reads it
 * (startBoard() in assets/js/workspace.js): a named table with a header row,
 * a row per person and a cell per day, and an "Add here" button that names
 * its person and day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_board_grid_is_a_table()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, "grid.setAttribute('role', 'table');") !== false, 'the grid');
	pg_assert_true(strpos($source, "grid.setAttribute('aria-label', t('planning_board'));") !== false, 'its name');
	pg_assert_true(strpos($source, "asCell(el('div', 'ws-board-head', t('person')), 'columnheader')") !== false, 'the head');
	pg_assert_true(strpos($source, "asCell(el('div', 'ws-board-person'), 'rowheader')") !== false, 'a person');
	pg_assert_same(1, preg_match("/var box = asCell\(el\('div', 'ws-board-cell'.*, 'cell'\);/", $source), 'a day');
	pg_assert_same(0, preg_match("/grid\.appendChild\((who|box|empty)\)/", $source), 'nothing stands outside a row');
}

// The rows must not become boxes of the CSS grid.
function test_workspace_board_rows_draw_no_box()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/\.ws-board-row \{\s*display: contents;\s*\}/', $css), 'display: contents');
	pg_assert_same(0, preg_match('/\.ws-board > \.ws-board-(head|person|cell)/', $css), 'no rule asks for a direct child');
}

function test_workspace_board_add_button_names_its_day()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, "plus.setAttribute('aria-label', t('add_here') + ': ' + row.person.name + ', ' + day.label);") !== false);
}
