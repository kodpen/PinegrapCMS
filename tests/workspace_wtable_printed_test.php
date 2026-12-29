<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: a Data table on paper
 * (includes/workspace/wtable_screen_grid.php, workspace_wtables.php): the
 * grid let out of its scroll box, the line on the paper while rows are
 * missing and the page that lists every row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');

// Reads the declarations of the first rule whose selector ends with the text.
function wtable_printed_rule($css, $selector)
{
	return preg_match('/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $found) ? $found[1] : '';
}

// The scroll box of the grid opens on paper and nothing is held at an edge.
function test_ws_wtable_grid_paper_style_opens_the_box()
{
	$css = ws_wtable_grid_paper_style();
	$print = (string) strstr($css, '@media print');

	pg_assert_contains('@layer custom', $css);
	pg_assert_contains('overflow: visible !important', wtable_printed_rule($print, '.ws-wt-grid'));
	pg_assert_contains('max-height: none !important', wtable_printed_rule($print, '.ws-wt-grid'));
	pg_assert_contains('position: static !important', wtable_printed_rule($print, '.ws-wt-total-name > span'));
	pg_assert_contains('white-space: normal', wtable_printed_rule($print, '.ws-wt-grid .ws-wt-cell'));

	// A button in the heading is left out of a repeated heading row.
	pg_assert_contains('display: contents !important', wtable_printed_rule($print, '.ws-wt-col-button'));

	// The two columns of a writer go from the head, the rows and the totals.
	pg_assert_contains('.ws-wt-grid:has(.ws-wt-add-head) > .table > * > tr > :nth-last-child(-n+2)', $print);
}

// The paper says how many rows are missing, and nothing when none is.
function test_ws_wtable_grid_paper_note()
{
	pg_assert_same('', ws_wtable_grid_paper_note(58, 58));
	pg_assert_same('', ws_wtable_grid_paper_note(0, 0));

	$note = ws_wtable_grid_paper_note(100, 340);

	pg_assert_contains('class="ws-wt-paper', $note);
	pg_assert_contains('100', $note);
	pg_assert_contains('340', $note);

	// It is seen on paper only.
	$css = ws_wtable_grid_paper_style();
	pg_assert_contains('display: none', wtable_printed_rule($css, '.ws-wt-paper'));
	pg_assert_contains('display: block !important', wtable_printed_rule((string) strstr($css, '@media print'), '.ws-wt-paper'));
}

// The page with every row is one to read: a saved cell names at most 100
// shown rows, so none of its rows takes a change.
function test_every_row_page_is_read_only()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_contains("\$every_row = \$on_table && ((\$_GET['rows'] ?? '') === 'all');", $screen);
	pg_assert_contains('$grid_write = $can_write && !$every_row;', $screen);
	pg_assert_contains('ws_wtable_grid_row_cells($columns, $shapes, $row, $people, $grid_write)', $screen);
	pg_assert_contains("\$query_qs . '&rows=all'", $screen);
	pg_assert_contains('ws_wtable_grid_style() . ws_wtable_grid_paper_style() . $paper_note', $screen);
}

// The pinned totals carry no collapsed border: it stays behind when the foot
// is held at the edge, and the rows show through its place.
function test_pinned_totals_hide_the_rows_under_them()
{
	$cells = wtable_printed_rule(ws_wtable_grid_style(), '.ws-wt-totals > tr > *');

	pg_assert_contains('border-block: 0;', $cells);
	pg_assert_contains('box-shadow: inset 0 -1px 0 var(--pg-border-color), 0 -1px 0 var(--pg-border-color);', $cells);

	// Paper has no shadows: the lines are borders there.
	$print = (string) strstr(ws_wtable_grid_paper_style(), '@media print');
	pg_assert_contains('border-bottom: 1px solid var(--pg-border-color) !important;', wtable_printed_rule($print, '.ws-wt-totals > tr > *'));
}
