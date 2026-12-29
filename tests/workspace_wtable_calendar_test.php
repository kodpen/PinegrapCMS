<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar view of workflow tables
 * (includes/workspace/wtable_calendar.php): which date column it reads, the
 * whole weeks of a month, rows placed on the day of their date in their
 * order, the rows without a date counted, the grid's chips and "+", and the
 * calendar's address kept when a save goes back to it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_grid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_calendar.php');

// A table's columns by id, each with its options checked.
function ws_wtable_calendar_test_columns()
{
	$columns = array(
		'1' => array('Due', 'date', array()),
		'2' => array('Title', 'text', array()),
		'3' => array('Meeting', 'date', array('time' => true)),
		'4' => array('Price', 'money', array('decimals' => 2, 'currency' => 'EUR')),
	);
	$out = array();

	foreach ($columns as $id => $column) {
		$out[$id] = array('id' => (int) $id, 'name' => $column[0], 'type' => $column[1], 'options' => ws_wtable_column_options_check($column[1], $column[2])['value']);
	}

	return $out;
}

function ws_wtable_calendar_test_row($id, $position, $cells)
{
	return array('id' => $id, 'position' => $position, 'revision' => 2, 'cells' => $cells, 'formula_errors' => array());
}

function test_workspace_wtable_calendar_column_chosen()
{
	$columns = ws_wtable_calendar_test_columns();

	pg_assert_same(array(1 => 'Due', 3 => 'Meeting'), ws_wtable_calendar_date_columns($columns));
	pg_assert_same(3, ws_wtable_calendar_column_id($columns, '3'), 'the asked date column');
	pg_assert_same(1, ws_wtable_calendar_column_id($columns, '2'), 'a text column is no calendar: the first date column');
	pg_assert_same(1, ws_wtable_calendar_column_id($columns, array('x')), 'nonsense: the first');
	pg_assert_same(0, ws_wtable_calendar_column_id(array('2' => $columns['2']), 1), 'no date column');
}

function test_workspace_wtable_calendar_month()
{
	pg_assert_same('2026-02', ws_wtable_calendar_month('2026-02', '2026-12-16'));
	pg_assert_same('2026-12', ws_wtable_calendar_month('2026-13', '2026-12-16'), 'no such month: today\'s');
	pg_assert_same('2026-12', ws_wtable_calendar_month(array('2026-02'), '2026-12-16'));
	pg_assert_same(array('2026-01', '2026-03'), ws_wtable_calendar_month_steps('2026-02'));
	pg_assert_same(array('2025-12', '2027-01'), array(ws_wtable_calendar_month_steps('2026-01')[0], ws_wtable_calendar_month_steps('2026-12')[1]));
}

function test_workspace_wtable_calendar_days()
{
	// February 2026 starts on a Sunday and ends on a Saturday.
	$days = ws_wtable_calendar_days('2026-02', '2026-02-10', 1);

	pg_assert_same(35, count($days), 'whole weeks, Monday first');
	pg_assert_same('2026-01-26', $days[0]['date']);
	pg_assert_same('2026-03-01', $days[34]['date']);
	pg_assert_same(42, count(ws_wtable_calendar_days('2026-03', '2026-02-10', 1)), 'March 2026 takes six weeks');
	pg_assert_false($days[0]['in_range']);
	pg_assert_true($days[6]['in_range'], 'the 1st is a Sunday');
	pg_assert_true($days[6]['weekend']);
	pg_assert_same(1, $days[6]['day']);
	pg_assert_true($days[15]['today']);
	pg_assert_false($days[14]['today']);
}

function test_workspace_wtable_calendar_place()
{
	$columns = ws_wtable_calendar_test_columns();
	$days = ws_wtable_calendar_days('2026-02', '2026-02-10', 1);
	$rows = array(
		ws_wtable_calendar_test_row(10, 1, array('2' => 'Call', '1' => '2026-02-10', '3' => '2026-02-11 09:30')),
		ws_wtable_calendar_test_row(11, 2, array('1' => '2026-02-10', '4' => 1250)),
		ws_wtable_calendar_test_row(12, 3, array('2' => 'Later', '1' => '2026-05-01')),
		ws_wtable_calendar_test_row(13, 4, array('2' => 'Undated')),
		ws_wtable_calendar_test_row(14, 5, array('2' => 'Broken', '1' => 'soon')),
		ws_wtable_calendar_test_row(15, 6, array('2' => 'Edge', '1' => '2026-03-01')),
	);

	$placed = ws_wtable_calendar_place($columns, $rows, 1, $days);

	pg_assert_same(array(10, 11), array_column($placed['days']['2026-02-10'], 'id'), 'in row order');
	pg_assert_same('Call', $placed['days']['2026-02-10'][0]['title'], 'the first text cell');
	pg_assert_same('Row 2', $placed['days']['2026-02-10'][1]['title'], 'no text cell');
	pg_assert_same('', $placed['days']['2026-02-10'][0]['time'], 'a date without a time');
	pg_assert_same(2, $placed['days']['2026-02-10'][0]['revision']);
	pg_assert_same(array(15), array_column($placed['days']['2026-03-01'], 'id'), 'a day of the next month the grid shows');
	pg_assert_same(2, $placed['undated'], 'no date, or one that is no date');
	pg_assert_false(isset($placed['days']['2026-05-01']), 'outside the grid: not drawn, not undated');

	$placed = ws_wtable_calendar_place($columns, $rows, 3, $days);

	pg_assert_same(array(10), array_column($placed['days']['2026-02-11'], 'id'));
	pg_assert_same('09:30', $placed['days']['2026-02-11'][0]['time']);
	pg_assert_same(5, $placed['undated']);
}

// A day reads by the hour: 9:00 before 9:30 and 10:00 after both, whatever
// row was typed first; a chosen sort keeps its own order.
function test_workspace_wtable_calendar_day_by_the_hour()
{
	$columns = ws_wtable_calendar_test_columns();
	$days = ws_wtable_calendar_days('2026-02', '2026-02-10', 1);
	$rows = array();

	foreach (array('10:00', '09:30', '09:00', '09:30') as $n => $time) {
		$rows[] = ws_wtable_calendar_test_row(20 + $n, $n + 1, array('3' => '2026-02-11 ' . $time));
	}

	$rows[] = ws_wtable_calendar_test_row(24, 5, array('3' => '2026-02-11'));

	pg_assert_same(array(24, 22, 21, 23, 20), array_column(ws_wtable_calendar_place($columns, $rows, 3, $days)['days']['2026-02-11'], 'id'),
		'no hour first, the same hour in row order');
	pg_assert_same(array(20, 21, 22, 23, 24), array_column(ws_wtable_calendar_place($columns, $rows, 3, $days, true)['days']['2026-02-11'], 'id'), 'sorted by the person');
}

function test_workspace_wtable_calendar_grid_html()
{
	$days = ws_wtable_calendar_days('2026-02', '2026-02-10', 1);
	$chips = array();

	for ($i = 1; $i <= WS_WTABLE_CALENDAR_CHIPS + 2; $i++) {
		$chips[] = array('id' => $i, 'title' => 'Item <' . $i . '>', 'time' => ($i === 1) ? '09:30' : '', 'revision' => 1);
	}

	$placed = array('days' => array('2026-02-10' => $chips), 'undated' => 0);
	$html = ws_wtable_calendar_grid_html($days, $placed, 'workspace_wtables.php?id=5&view=calendar&row=', 'workspace_wtables.php?id=5&view=calendar&new=');

	pg_assert_same(35, substr_count($html, 'role="listitem"'), 'a cell a day');
	pg_assert_contains('href="workspace_wtables.php?id=5&amp;view=calendar&amp;row=1#ws-wt-row-form"', $html, 'a chip opens its row in the drawer');
	pg_assert_contains('Item &lt;1&gt;', $html, 'titles escaped');
	pg_assert_contains('<span class="ws-wt-cal-time">09:30</span>', $html);
	pg_assert_same(WS_WTABLE_CALENDAR_CHIPS + 2, substr_count($html, 'ws-wt-cal-chip'));
	pg_assert_same(2, substr_count($html, 'ws-wt-cal-extra'), 'the chips past the limit wait behind "more"');
	pg_assert_contains('data-ws-wt-cal-more', $html);
	pg_assert_contains('2 more', $html);
	pg_assert_contains('href="workspace_wtables.php?id=5&amp;view=calendar&amp;new=2026-02-11#ws-wt-row-form"', $html, 'a day\'s "+" opens a new row on that day');
	pg_assert_contains('data-ws-wt-date="2026-02-11"', $html);

	$html = ws_wtable_calendar_grid_html($days, $placed, '', '');

	pg_assert_false(strpos($html, 'href='), 'a reader: no links, no "+"');
	pg_assert_contains('<span class="ws-cal-task ws-wt-cal-chip', $html);
}

// A phone draws only the days of the month that hold a row, and today: a
// month with neither says so instead of being blank.
function test_workspace_wtable_calendar_empty_month_says_so_on_a_phone()
{
	$chip = array('id' => 1, 'title' => 'Item', 'time' => '', 'revision' => 1);
	$draw = function ($placed, $today) {
		return ws_wtable_calendar_grid_html(ws_wtable_calendar_days('2026-04', $today), array('days' => $placed, 'undated' => 0), '', '');
	};
	$line = 'class="ws-wt-cal-none pg-text-meta">' . h(lang('No row in this month.'));

	pg_assert_contains($line, $draw(array(), '2026-02-10'));
	pg_assert_contains($line, $draw(array('2026-05-01' => array($chip)), '2026-02-10'), 'a day of the next month is not drawn on a phone');
	pg_assert_contains($line, $draw(array(), '2026-05-01'), 'nor is today outside the month');
	pg_assert_false(strpos($draw(array('2026-04-30' => array($chip)), '2026-02-10'), 'ws-wt-cal-none'), 'a day with a row');
	pg_assert_false(strpos($draw(array(), '2026-04-10'), 'ws-wt-cal-none'), 'today is drawn');

	$style = ws_wtable_calendar_style();
	pg_assert_true(strpos($style, '.ws-wt-cal-none {') < strpos($style, '@media (max-width: 767.98px)'), 'hidden beside the drawn grid of a wide window');
}

function test_workspace_wtable_calendar_new_value()
{
	$columns = ws_wtable_calendar_test_columns();

	pg_assert_same('2026-02-10', ws_wtable_calendar_new_value($columns[1], '2026-02-10'));
	pg_assert_same('2026-02-10T09:00', ws_wtable_calendar_new_value($columns[3], '2026-02-10'), 'a date with a time starts at nine');
	pg_assert_same('', ws_wtable_calendar_new_value($columns[1], '2026-02-30'));
	pg_assert_same('', ws_wtable_calendar_new_value($columns[1], array('2026-02-10')));
	pg_assert_same('', ws_wtable_calendar_new_value($columns[2], '2026-02-10'), 'not a date column');
}

function test_workspace_wtable_calendar_back_qs()
{
	pg_assert_same('&view=calendar&by=3&month=2026-02', ws_wtable_calendar_qs(3, '2026-02'));
	pg_assert_same('&view=calendar&by=3&month=2026-02', ws_wtable_grid_back_qs('view=calendar&by=3&month=2026-02&evil=1'), 'a save goes back to the calendar');
	pg_assert_same('&sort=2&view=calendar&by=3&month=2026-02', ws_wtable_grid_back_qs('sort=2&view=calendar&by=3&month=2026-02&from=100'), 'the query kept, no page');
	pg_assert_same('&view=calendar', ws_wtable_grid_back_qs('view=calendar&by=x&month=2026-2'), 'nonsense dropped');
	pg_assert_same('&after=100', ws_wtable_grid_back_qs('view=board&after=100'), 'the board is not kept');
}

// "Clear" under the bar takes the filter off and keeps the view shown (the
// calendar's or the gallery's address), as a tag's own remove does.
function test_workspace_wtable_calendar_clear_keeps_view()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_contains("ws_wtable_screen_tags_html(\$filter_tags, \$table_url . \$view_qs . (\$totals_all ? '&totals=all' : '')", $screen, 'Clear keeps the view');
}
