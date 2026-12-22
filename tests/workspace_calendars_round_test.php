<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rounder look of the Planning Board, the Work Calendar and
 * My calendar (assets/js/workspace.js, workspace_my_calendar.js,
 * workspace_calendar_cells.js, backend.src.css): .pg-round bars, one row
 * at 375 px, the board's "⋯", no floating New plan.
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

function workspace_calendars_round_body($name)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($js, 'function ' . $name . '(root) {');

	pg_assert_true($start !== false, $name . ' is there');

	$end = strpos($js, "\n    function start", $start + 10);

	return substr($js, $start, ($end === false) ? strlen($js) : ($end - $start));
}

function test_workspace_calendars_round_board_bar()
{
	$body = workspace_calendars_round_body('startBoard');

	pg_assert_contains("var frame = el('div', 'ws-bar-frame pg-round');", $body, 'the bar takes the rounder look');
	pg_assert_contains("lookButton('pg-button pg-button-fill d-none sm:d-inline-flex', t('add_plan_item'), 'bi-calendar-plus')", $body, 'the worded Add to the plan from 576 px');
	pg_assert_contains("button('pg-icon-button pg-icon-button-fill ws-bar-new sm:d-none', '', 'bi-plus-lg', t('add_plan_item'))", $body, 'the round filled one under 576 px');
	pg_assert_contains("lookButton('pg-button pg-button-quiet d-none sm:d-inline-flex', t('new_task'), 'bi-check2-square')", $body, 'New task leaves the phone row');
	pg_assert_contains("lookButton('pg-button pg-button-quiet d-none sm:d-inline-flex', t('conflicts'), 'bi-exclamation-triangle')", $body, 'Clashes leaves the phone row');
	pg_assert_contains("'pg-icon-button ws-more ws-bar-board-more sm:d-none'", $body, '"⋯" on a phone');

	// "⋯" holds New task, Clashes and "Filter", each with its icon and word.
	foreach (array("{ icon: 'bi-check2-square', label: t('new_task'), action: newTask }", "{ icon: 'bi-exclamation-triangle', label: t('conflicts'), action: showConflicts }", "{ icon: 'bi-funnel', label: t('bar_filter'), action: function () { filterOpener.click(); } }") as $item) {
		pg_assert_contains($item, $body, $item);
	}

	pg_assert_contains('moreCount.hidden = !number;', $body, 'the clash count is a badge on "⋯"');
	pg_assert_true(strpos($body, 'ws-bar-wraps') === false, 'the bar does not wrap');
}

function test_workspace_calendars_round_work_calendar_bar()
{
	$body = workspace_calendars_round_body('startCalendar');
	$cells = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calendar_cells.js');

	pg_assert_contains("var frame = el('div', 'ws-bar-frame pg-round');", $body, 'the bar takes the rounder look');
	pg_assert_contains("filter.slot.querySelector('.ws-bar-filter-button').title = t('bar_filter');", $body, '"Filter" is named by its title');
	pg_assert_contains("h.button('pg-icon-button ws-cal-figures-toggle', '', 'bi-bar-chart-line')", $cells, '"Figures" is a round icon button');
	pg_assert_contains("toggle.setAttribute('aria-label', toggle.title);", $cells, 'named by what it does');
}

function test_workspace_calendars_round_my_calendar_bar()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js');

	pg_assert_contains("var frame = el('div', 'ws-bar-frame pg-round');", $js, 'the bar takes the rounder look');
	pg_assert_contains("h.button('pg-icon-button pg-icon-button-fill ws-bar-new sm:d-none d-none', '', 'bi-plus-lg', s('new_plan'))", $js, 'New plan is the round filled icon button on a phone');
	pg_assert_contains("newPlanRound.classList.toggle('d-none', !result.plans);", $js, 'only once the plan tables are there');
	pg_assert_true(strpos($js, 'ws-mycal-fab') === false, 'no floating button');
	pg_assert_contains("title.textContent = weekDay ? weekDay.title : data.label;", $js, 'a phone names the whole month and the year');
}

function test_workspace_calendars_round_css()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains(".ws-bar-frame.pg-round .ws-bar .ws-cal-title {\n  flex: 0 1 auto;\n  min-width: 0;\n  overflow: hidden;\n  text-overflow: ellipsis;\n}", $css, 'the month\'s name is cut before a control is');
	pg_assert_contains("  min-width: var(--pg-icon-button-round);\n  height: var(--pg-icon-button-round);", $css, 'the calendar\'s "Filter" is the round size');
	pg_assert_contains("  .ws-bar-cal .ws-bar-filter-button {\n    min-width: var(--pg-icon-button-touch);\n    height: var(--pg-icon-button-touch);\n  }", $css, 'and the touch size on a phone');
	pg_assert_true(strpos($css, 'ws-mycal-fab') === false, 'no floating New plan rule');

	// A bar with no room for both gives the name a line of its own under
	// the buttons, whole in every panel language: nothing cuts or hides it.
	$narrow = "@container ws-bar (max-width: 800px) {\n  .ws-bar-frame.pg-round .ws-bar:has(> .ws-cal-title) {\n    flex-wrap: wrap;\n  }\n  .ws-bar-frame.pg-round .ws-bar .ws-cal-title {\n    order: 1;\n    flex: 1 0 100%;\n    margin-inline: 0;\n    overflow: visible;\n    white-space: normal;\n  }";
	pg_assert_contains($narrow, $css, 'the name has its own line in a narrow bar');
	pg_assert_same(0, preg_match('/\.ws-cal-title \{[^}]*display: none/', $css), 'the name never leaves the bar');

	// The step writes no corner as a number.
	$start = strpos($css, '/* The calendars\' and the Planning Board\'s bars in the rounder look');
	$end = strpos($css, "\n.ws-cal-day.ws-cal-chosen", $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the block is there');
	pg_assert_true(strpos(substr($css, $start, $end - $start), 'border-radius') === false, 'no corner in the block');
}
