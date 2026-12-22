<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A list drawn as cards on a phone (.pg-list-table-grid): a label of two
 * lines, such as the German "Kampagnen-Manager", makes its row taller
 * instead of running over the label of the row below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_list_table_phone_label_grows_its_row()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains("  .pg-list-table-grid > tbody > tr > td {\n    display: flow-root;\n    position: relative;", $css, 'a cell holds its floated label');
	pg_assert_contains("  .pg-list-table-grid > tbody > tr > td::before {\n    content: attr(data-pg-label);\n    float: left;\n    width: var(--pg-list-table-label);\n    margin: 2px 0 0 calc(-1 * (var(--pg-list-table-label) + 0.75rem));", $css, 'the label floats in the cell\'s label column, so a second line grows the row');
	pg_assert_false(strpos($css, "  .pg-list-table-grid > tbody > tr > td::before {\n    content: attr(data-pg-label);\n    position: absolute;") !== false, 'the label is no longer out of the flow');
}

// A value the wide list keeps on one line (.text-nowrap on the cell, an
// unlayered utility) wraps on the phone card instead of being cut at its
// right edge: long style and page names were.
function test_list_table_phone_card_value_wraps()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');
	$phone = strpos($css, '@media (max-width: 767.98px) {', strpos($css, '.pg-list-table-grid > tbody > tr > td.pg-list-table-card-more {'));
	$rule = strpos($css, "  .pg-list-table-grid > tbody > tr > td.text-nowrap {\n    white-space: normal !important;\n  }");

	pg_assert_true(($phone !== false) && ($rule !== false) && ($rule > $phone), 'a nowrap cell wraps inside the phone card block');

	$rule = strpos($css, "  .pg-list-table-grid > tbody > tr > td > .pg-cell-truncate {\n    max-width: 100%;\n    white-space: normal !important;\n  }");
	pg_assert_true(($rule !== false) && ($rule > $phone), 'a name cut with an ellipsis on the wide list wraps there too');
}

// The Planning board's bar has no search to give way: on a phone it keeps
// one row, New task, Clashes and "Filter" going into "⋯" (board T6).
function test_list_table_phone_board_bar_one_row()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');
	$js = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/workspace.js');

	pg_assert_contains("var bar = el('nav', 'pg-toolbar ws-bar ws-bar-board');", $js, 'the board marks its bar');
	pg_assert_true(strpos($css, 'ws-bar-wraps') === false, 'no bar wraps to a second line');
	pg_assert_contains("  .ws-bar-board > .ws-bar-filter {\n    display: none;\n  }", $css, '"Filter" leaves the line on a phone');
}
