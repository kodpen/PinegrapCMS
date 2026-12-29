<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the side cards of the work calendar (workspace_calendar.php,
 * workspace.js): a duration never breaks between its number and unit, and
 * the "who carries the work" rows read the whole name, the task count under
 * it (#5189).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_calendar_side_cards()
{
	$people = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/people.php');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('~function ws_minutes_label\(\$minutes\)\s*\{.*?str_replace\(\' \', "\\\\xC2\\\\xA0".*?\n\}~s', $people), 'ws_minutes_label() keeps number and unit together');
	pg_assert_contains("text.appendChild(el('small', 'ws-extreme-count', t('task_count', item[0].total)));", $js, 'the count sits under the name');
	pg_assert_false(strpos($js, "row.appendChild(el('span', 'ws-extreme-count'") !== false, 'no count beside the name');
	pg_assert_false((bool) preg_match('~\.ws-extreme b\s*\{[^}]*text-overflow:\s*ellipsis~', $css), 'the name is not cut');
}

// The open Assistant column takes its share of the window: the side column
// and its figures go by the room they have, not by the window alone.
function test_workspace_calendar_side_column_goes_by_its_row()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$cells = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calendar_cells.js');

	pg_assert_same(1, preg_match('~\.row > :has\(> \.ws-cal-work, > \.ws-cal-side\)\s*\{\s*min-width:\s*min\(100%, \(60rem - 100%\) \* 999\)~', $css), 'under 60rem of the row the side column stands under the grid');
	pg_assert_same(1, preg_match('~\.ws-figures\s*\{[^}]*repeat\(auto-fit, minmax\(max\(5rem, \(100% - 1rem\) / 3\), 1fr\)\)~', $css), 'three figures a row at most, fewer where a number would break');
	pg_assert_contains('if (shown && under()) {', $cells, 'the figures shown under the grid are scrolled to');
}

