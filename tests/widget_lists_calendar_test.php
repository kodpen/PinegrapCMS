<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar view's grid lists (includes/fn/widgets_lists_calendar.php):
 * the column heads, the weeks, the days and the events of a day as lists a
 * designer nests into a month or week grid, drawn by the finish pass from
 * the rows the calendar renderer publishes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _widget_cal_node($type, $props, $children = array())
{
	return array('type' => $type, 'props' => $props, 'children' => $children);
}

function _widget_cal_box($tag, $class, $children = array(), $extra = array())
{
	return _widget_cal_node('semantic', array('tag' => $tag, 'cssClass' => $class) + $extra, $children);
}

function _widget_cal_text($tag, $class, $token, $extra = array())
{
	return _widget_cal_box($tag, $class, array(), array('text' => 'Sample', '_bindings' => array('text' => $token)) + $extra);
}

function _widget_cal_list($source, $children, $props = array())
{
	return _widget_cal_node('loop_area', array('source' => $source) + $props, $children);
}

require_once(__DIR__ . '/helpers/source_reader.php');

// One event as _pg_sw_calendar_event_values() gives it.
function _widget_cal_event($title, $time = '', $url = '')
{
	$vals = array();
	foreach (pg_sw_list_calendar_sources()['calendar.events']['tokens'] as $pair) $vals[$pair[0]] = '';
	return array_merge($vals, array('__event_title' => $title, '__event_time' => $time, '__event_url' => $url));
}

// A month grid as a designer builds it: a table, the heads from the
// weekdays list, a row per week, a cell per day holding its number and its
// events. $cell_extra joins the cell's children.
function _widget_cal_grid_tree($cell_extra = array())
{
	$event = _widget_cal_box('li', 'ev', array(
		_widget_cal_box('a', 'evl', array(), array('href' => '#', 'text' => 'Event', '_bindings' => array('href' => '__event_url', 'text' => '__event_title'))),
	));
	$cell = _widget_cal_box('td', 'day', array_merge(array(
		_widget_cal_text('div', 'num', '__day_number'),
		_widget_cal_box('ul', 'evs', array(_widget_cal_list('calendar.events', array($event)))),
	), $cell_extra));
	return _widget_cal_node('root', array(), array(
		_widget_cal_box('table', 'grid', array(
			_widget_cal_box('thead', '', array(_widget_cal_box('tr', '', array(
				_widget_cal_list('calendar.weekdays', array(_widget_cal_text('th', 'head', '__weekday_short'))),
			)))),
			_widget_cal_box('tbody', '', array(
				_widget_cal_list('calendar.weeks', array(_widget_cal_box('tr', 'week', array(
					_widget_cal_list('calendar.days', array($cell)),
				)))),
			)),
		)),
	));
}

// What the calendar renderer does with a tree that has no event loop: the
// tree drawn in a calendar_view scope, the grid rows published, the static
// keys filled, swept, then the finish pass.
function _widget_cal_finished($tree, $rows)
{
	$scope = pg_sw_finish_open(array('sid' => 41, 'kind' => 'calendar_view', 'email' => false));
	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_sw_list_publish('calendar', $rows);
		$html = pg_sw_sweep_tokens(_pg_sw_fill_tokens($html, pg_sw_escape_token_values(array('__week_key' => '0'))));
	} finally {
		pg_sw_finish_close();
	}
	return pg_sw_finish_widget_html($html, $scope);
}

function _widget_cal_texts($html, $class)
{
	preg_match_all('#<[a-z][a-z0-9]* class="' . preg_quote($class, '#') . '"[^>]*>(.*?)</#s', $html, $m);
	return $m[1];
}

// October 2026 from Monday: Thursday the 1st, so the grid opens on Monday
// 28 September and closes on Sunday 1 November, five weeks.
function _widget_cal_october($events = array(), $week_start = 'monday')
{
	$lead  = ($week_start === 'sunday') ? 4 : 3;
	$trail = ($week_start === 'sunday') ? 0 : 1;
	return pg_sw_list_calendar_rows(mktime(0, 0, 0, 9, 31 - $lead, 2026), mktime(0, 0, 0, 10, 31 + $trail, 2026),
		10, $events, $week_start, 'd.m.Y', '2026-10-26');
}

function test_widget_lists_calendar_sources()
{
	$sources = pg_sw_list_calendar_sources();
	pg_assert_same(array('calendar.weekdays', 'calendar.weeks', 'calendar.days', 'calendar.events'), array_keys($sources));
	foreach ($sources as $source => $d) {
		pg_assert_same(array('family', 'key', 'label', 'arg', 'arg_required', 'tokens'), array_keys($d), $source . ' shape');
		pg_assert_same('calendar', $d['family']);
		pg_assert_true(isset(pg_sw_list_sources()[$source]), $source . ' is a list source');
	}
	pg_assert_same(array_keys($sources), array_keys(pg_sw_kind_lists('calendar_view')));
	pg_assert_same(array(), pg_sw_kind_lists('calendar_event_view'));
	pg_assert_true(!isset(pg_sw_kind_lists('form_item_view')['calendar.days']), 'no grid in a form view');

	// Every row carries exactly its source's tokens.
	$rows = _widget_cal_october(array('2026-10-05' => array(_widget_cal_event('A', '', '/e?id=1'))));
	foreach (array('calendar.weekdays' => 0, 'calendar.weeks' => 0, 'calendar.days' => 0, 'calendar.events' => 20261005) as $source => $key) {
		$tokens = array();
		foreach ($sources[$source]['tokens'] as $pair) $tokens[] = $pair[0];
		pg_assert_true(!empty($rows[$source][$key]), $source . ' gives rows');
		foreach ($rows[$source][$key] as $row) pg_assert_same($tokens, array_keys($row), $source . ' row keys');
	}
	// The event values come from the calendar's own function.
	$vals = _pg_sw_calendar_event_values(array('id' => 1, 'name' => 'A', 'short_description' => '', 'event_start_date' => '2026-10-05',
		'event_start_time' => '10:00:00', 'all_day' => 0, 'recurrence_number' => 0, 'calendars' => array()), null, '', 'd.m.Y', array());
	$tokens = array();
	foreach ($sources['calendar.events']['tokens'] as $pair) $tokens[] = $pair[0];
	pg_assert_same($tokens, array_keys($vals), 'the events list carries the event loop tokens');
}

function test_widget_lists_calendar_rows()
{
	$rows = _widget_cal_october(array(
		'2026-09-28' => array(_widget_cal_event('Before')),
		'2026-10-05' => array(_widget_cal_event('A', '10:00', '/e?id=1'), _widget_cal_event('B')),
	));
	pg_assert_same(5, count($rows['calendar.weeks'][0]));
	pg_assert_same(array('1', '40'), array_values($rows['calendar.weeks'][0][0]));
	pg_assert_same('44', $rows['calendar.weeks'][0][4]['__week_number']);
	pg_assert_same(35, count($rows['calendar.days'][0]));
	pg_assert_same(7, count($rows['calendar.days'][3]));
	pg_assert_true(!isset($rows['calendar.days'][6]), 'no sixth week');

	$first = $rows['calendar.days'][1][0];
	pg_assert_same('20260928', $first['__day_key']);
	pg_assert_same('28', $first['__day_number']);
	pg_assert_same('28.09.2026', $first['__day_date']);
	pg_assert_same('1', $first['__day_is_outside']);
	pg_assert_same('0', $first['__day_event_count'], 'a padding day holds no events');
	pg_assert_true(!isset($rows['calendar.events'][20260928]));

	$fifth = $rows['calendar.days'][2][0];
	pg_assert_same(array('20261005', '5', '', '', '2'), array($fifth['__day_key'], $fifth['__day_number'], $fifth['__day_is_outside'], $fifth['__day_is_today'], $fifth['__day_event_count']));
	pg_assert_same('1', $rows['calendar.days'][5][0]['__day_is_today'], 'Monday 26 October is today');
	pg_assert_same(array('/e?id=1', ''), array($rows['calendar.events'][20261005][0]['__event_url'], $rows['calendar.events'][20261005][1]['__event_url']));
	pg_assert_true(!isset($rows['calendar.events'][20261005][0]['unlinked']), 'an event with a page is linked');
	pg_assert_same(array('__event_url', '__event_ical_url'), $rows['calendar.events'][20261005][1]['unlinked'], 'one without is text');

	pg_assert_same(lang('Mon'), $rows['calendar.weekdays'][0][0]['__weekday_short']);
	pg_assert_same(lang('Sunday'), $rows['calendar.weekdays'][0][6]['__weekday_name']);

	// From Sunday: the first column is Sunday, the first week still ISO 40.
	$rows = _widget_cal_october(array(), 'sunday');
	pg_assert_same(lang('Sunday'), $rows['calendar.weekdays'][0][0]['__weekday_name']);
	pg_assert_same('20260927', $rows['calendar.days'][1][0]['__day_key']);
	pg_assert_same('40', $rows['calendar.weeks'][0][0]['__week_number']);
	pg_assert_same(35, count($rows['calendar.days'][0]));

	// A week (no focus month): nothing is outside.
	$week = pg_sw_list_calendar_rows(mktime(0, 0, 0, 9, 28, 2026), mktime(0, 0, 0, 10, 4, 2026), null,
		array('2026-09-28' => array(_widget_cal_event('W'))), 'monday', 'd.m.Y', '2026-10-26');
	pg_assert_same(1, count($week['calendar.weeks'][0]));
	pg_assert_same('', $week['calendar.days'][1][0]['__day_is_outside']);
	pg_assert_same('W', $week['calendar.events'][20260928][0]['__event_title']);
}

function test_widget_lists_calendar_grid_end_to_end()
{
	$out = _widget_cal_finished(_widget_cal_grid_tree(), _widget_cal_october(array(
		'2026-10-05' => array(_widget_cal_event('Tom & Jerry', '', '/e?id=1&recurrence_number=2'), _widget_cal_event('B')),
		'2026-10-06' => array(_widget_cal_event('C')),
	)));
	pg_assert_same(false, strpos($out, 'pg-list'), 'no span left');
	pg_assert_same(false, strpos($out, '^^'), 'no token left');
	pg_assert_same(false, strpos($out, pg_sw_marker_nonce()), 'no marker left');
	pg_assert_same(array(lang('Mon'), lang('Tue'), lang('Wed'), lang('Thu'), lang('Fri'), lang('Sat'), lang('Sun')), _widget_cal_texts($out, 'head'));
	pg_assert_same(5, substr_count($out, 'class="week"'));
	pg_assert_same(35, substr_count($out, 'class="day"'));
	$nums = _widget_cal_texts($out, 'num');
	pg_assert_same(array('28', '29', '30', '1', '2', '3', '4', '5', '6'), array_slice($nums, 0, 9));
	pg_assert_same(array('Tom &amp; Jerry', 'B', 'C'), _widget_cal_texts($out, 'evl'), 'events in their days, escaped once');
	pg_assert_true(strpos($out, 'href="/e?id=1&amp;recurrence_number=2"') !== false, 'the event link');
	pg_assert_same(2, substr_count($out, '<span class="evl">'), 'an event without a page is text');
	pg_assert_same(false, strpos($out, 'href="#"') !== false || strpos($out, 'href=""') !== false, 'and no link leads nowhere');
	pg_assert_same(35, substr_count($out, 'class="evs"'), 'a day without events keeps its box');
	preg_match_all('/\bid="([^"]+)"/', $out, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'every id distinct');
}

// The event loop's rows on a site without an event page: every link to the
// event, or to its .ics file, is text before the rows are filled, a design's
// own HTML too.
function test_widget_calendar_event_loop_without_a_page()
{
	$rows = pg_test_function_source('_render_system_widget_calendar_view');
	pg_assert_contains("if (\$link_base === '') {", $rows, 'the whole template at once');
	pg_assert_contains("pg_sw_lists_unlink(\$loop_template, '^^' . \$name . '^^')", $rows, 'both addresses');
	pg_assert_same(false, strpos($rows, "= '#'"), 'no address is made up');

	$html = '<h3><a href="^^__event_url^^" class="link-body-emphasis" data-pg-bind="href:event_url">^^__event_title^^</a></h3>'
		. '<p><a class="own" target="_blank" href="^^__event_url^^&amp;from=own"><b>^^__event_title^^</b></a> <a href="^^__event_ical_url^^">.ics</a> <a href="/rules">Rules</a></p>';
	foreach (pg_sw_calendar_event_addresses() as $name) $html = pg_sw_lists_unlink($html, '^^' . $name . '^^');
	pg_assert_same('<h3><span class="link-body-emphasis">Talk</span></h3><p><span class="own"><b>Talk</b></span> <span>.ics</span> <a href="/rules">Rules</a></p>',
		_pg_sw_fill_tokens($html, array('__event_title' => 'Talk', '__event_url' => '', '__event_ical_url' => '')));
}

// A day's own design: the number only inside the month, a word on an
// empty day, a mark on today, each a condition on the day row.
function test_widget_lists_calendar_day_conditions()
{
	$cond = function ($node, $token, $op, $value = null) {
		$node['props']['_bindings']['show_if'] = $token;
		$node['props']['_bindParams'] = array('show_if' => ($value === null) ? array('op' => $op) : array('op' => $op, 'value' => $value));
		return $node;
	};
	$tree = _widget_cal_grid_tree(array(
		$cond(_widget_cal_box('span', 'free', array(), array('text' => 'Free')), '__day_event_count', 'eq', '0'),
		$cond(_widget_cal_box('span', 'today', array(), array('text' => 'Today')), '__day_is_today', 'not_empty'),
		$cond(_widget_cal_text('span', 'inside', '__day_number'), '__day_is_outside', 'empty'),
	));
	$out = _widget_cal_finished($tree, _widget_cal_october(array('2026-10-05' => array(_widget_cal_event('A')))));
	pg_assert_same(34, count(_widget_cal_texts($out, 'free')), 'every day but the 5th is free');
	pg_assert_same(array('Today'), _widget_cal_texts($out, 'today'));
	$inside = _widget_cal_texts($out, 'inside');
	pg_assert_same(31, count($inside), 'the days of October');
	pg_assert_same(array('1', '31'), array($inside[0], $inside[30]));
}

// A days list outside a weeks list lists every day of the grid (a CSS grid
// of seven columns); an events list outside a day draws nothing.
function test_widget_lists_calendar_flat_days()
{
	$tree = _widget_cal_node('root', array(), array(
		_widget_cal_box('div', 'g', array(_widget_cal_list('calendar.days', array(_widget_cal_text('div', 'cell', '__day_number'))))),
		_widget_cal_box('div', 'stray', array(_widget_cal_list('calendar.events', array(_widget_cal_text('i', 'e', '__event_title'))))),
	));
	$out = _widget_cal_finished($tree, _widget_cal_october(array('2026-10-05' => array(_widget_cal_event('A')))));
	pg_assert_same(35, count(_widget_cal_texts($out, 'cell')));
	pg_assert_same(array(), _widget_cal_texts($out, 'e'));
}

// Nothing published (the upcoming view): every grid list draws nothing.
function test_widget_lists_calendar_nothing_published()
{
	$out = _widget_cal_finished(_widget_cal_grid_tree(), array());
	pg_assert_same(0, substr_count($out, 'class="week"'));
	pg_assert_same(array(), _widget_cal_texts($out, 'head'));
	pg_assert_same(false, strpos($out, 'pg-l'));
}

// Where clocks jump forward at midnight (America/Santiago, Sunday
// 6 September 2026), that day starts at 01:00: stepping a day at a time
// from it kept the hour, so the grid's last midnight was passed and its
// last day lost (a 34-day September, a six-day last week).
function test_widget_lists_calendar_dst_midnight()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('America/Santiago');
	try {
		$days = pg_sw_calendar_grid_days(mktime(0, 0, 0, 8, 31, 2026), mktime(0, 0, 0, 10, 4, 2026), 42);
		pg_assert_same(35, count($days), 'every day of the grid');
		pg_assert_same('2026-09-06', date('Y-m-d', $days[6]));
		pg_assert_same('2026-10-04', date('Y-m-d', $days[34]));
		pg_assert_same(42, count(pg_sw_calendar_grid_days(mktime(0, 0, 0, 8, 1, 2026), mktime(0, 0, 0, 12, 31, 2026), 42)), 'cut at the cap');
		pg_assert_same(array('2026-09-05', '2026-09-06', '2026-09-07'), array_map(function ($t) { return date('Y-m-d', $t); },
			pg_sw_calendar_grid_days(strtotime('2026-09-05'), strtotime('2026-09-07'), 62)), 'an event over the jump keeps its last day');

		$rows = pg_sw_list_calendar_rows(mktime(0, 0, 0, 8, 31, 2026), mktime(0, 0, 0, 10, 4, 2026), 9,
			array('2026-09-30' => array(_widget_cal_event('Last'))), 'monday', 'd.m.Y', '2026-09-06');
		pg_assert_same(35, count($rows['calendar.days'][0]));
		pg_assert_same(7, count($rows['calendar.days'][5]), 'the last week is whole');
		pg_assert_same('20261004', $rows['calendar.days'][5][6]['__day_key']);
		pg_assert_same('1', $rows['calendar.days'][1][6]['__day_is_today']);
		pg_assert_same('Last', $rows['calendar.events'][20260930][0]['__event_title']);

		$html = _pg_sw_calendar_grid_html(mktime(0, 0, 0, 8, 31, 2026), mktime(0, 0, 0, 10, 4, 2026), 9, array(), 'monday', '');
		pg_assert_same(35, substr_count($html, '<td '), 'the classic grid draws every day');
		pg_assert_same(6, substr_count($html, '<tr>'), 'the heads and five weeks');
		pg_assert_same(substr_count($html, '<tr>'), substr_count($html, '</tr>'), 'every row closed');
	} finally {
		date_default_timezone_set($zone);
	}
}

// Leap years and months on every weekday: a month padded to whole weeks
// gives four to six of them, each of seven days.
function test_widget_lists_calendar_month_shapes()
{
	foreach (array(array(2, 2027, 'monday', 4), array(2, 2028, 'monday', 5), array(2, 2026, 'sunday', 4), array(3, 2026, 'monday', 6), array(8, 2026, 'sunday', 6)) as $case) {
		list($m, $y, $ws, $weeks) = $case;
		$first = mktime(0, 0, 0, $m, 1, $y);
		$last  = mktime(0, 0, 0, $m, (int)date('t', $first), $y);
		$lead  = ($ws === 'sunday') ? (int)date('w', $first) : ((int)date('N', $first) - 1);
		$trail = ($ws === 'sunday') ? (6 - (int)date('w', $last)) : (7 - (int)date('N', $last));
		$rows  = pg_sw_list_calendar_rows(strtotime('-' . $lead . ' days', $first), strtotime('+' . $trail . ' days', $last), $m, array(), $ws, 'Y-m-d', '');
		pg_assert_same($weeks, count($rows['calendar.weeks'][0]), $y . '-' . $m . ' ' . $ws);
		foreach ($rows['calendar.weeks'][0] as $w) pg_assert_same(7, count($rows['calendar.days'][(int)$w['__week_key']]));
		$inside = 0;
		foreach ($rows['calendar.days'][0] as $d) if ($d['__day_is_outside'] === '') $inside++;
		pg_assert_same((int)date('t', $first), $inside, 'the month\'s own days');
	}
	// A week over the new year: ISO week 53 of 2026.
	$rows = pg_sw_list_calendar_rows(mktime(0, 0, 0, 12, 27, 2026), mktime(0, 0, 0, 1, 2, 2027), null, array(), 'sunday', 'Y-m-d', '2027-01-01');
	pg_assert_same('53', $rows['calendar.weeks'][0][0]['__week_number']);
	pg_assert_same(array('20261227', '20270102'), array($rows['calendar.days'][1][0]['__day_key'], $rows['calendar.days'][1][6]['__day_key']));
	pg_assert_same('1', $rows['calendar.days'][1][5]['__day_is_today']);
}

// An occurrence as get_calendar() lists it, and its event's stored times.
function _widget_cal_occurrence($id, $date, $time = '09:00:00', $recurrence = 0)
{
	return array('id' => $id, 'recurrence_number' => $recurrence, 'event_start_date' => $date, 'event_start_time' => $time);
}

// The month and week views show an occurrence on every day of the range it
// lasts: one that started before the range joins it when it ends inside it
// or covers it, once, before the events starting in the range (#14587).
function test_widget_lists_calendar_spilling_occurrences()
{
	pg_assert_same('2026-07-31', pg_sw_calendar_lookback_day('2026-10-01'), 'two months back');
	pg_assert_same('2026-09-30', pg_sw_calendar_occurrence_last_day('2026-09-30', strtotime('2026-10-01 00:00:00')), 'midnight closes the day before');
	pg_assert_same('2026-10-03', pg_sw_calendar_occurrence_last_day('2026-09-29', strtotime('2026-10-03 18:00:00')));
	pg_assert_same('2026-09-29', pg_sw_calendar_occurrence_last_day('2026-09-29', false), 'no end: its start day');

	$occurrences = array(
		_widget_cal_occurrence(6, '2026-07-20'),               // before the look-back
		_widget_cal_occurrence(2, '2026-09-20'),               // covers the whole month
		_widget_cal_occurrence(4, '2026-09-25'),               // ends before the month
		_widget_cal_occurrence(1, '2026-09-29'),               // ends inside the month
		_widget_cal_occurrence(7, '2026-09-30', '08:00:00', 2), // a repeat running into the month
		_widget_cal_occurrence(3, '2026-09-30', '10:00:00'),   // ends at midnight on the first day
		_widget_cal_occurrence(5, '2026-10-02'),               // starts in the month
		_widget_cal_occurrence(5, '2026-10-02'),               // the same occurrence read twice
	);
	$times = array(
		1 => array('start_time' => '2026-09-29 09:00:00', 'end_time' => '2026-10-03 18:00:00'),
		2 => array('start_time' => '2026-09-20 09:00:00', 'end_time' => '2026-11-05 17:00:00'),
		3 => array('start_time' => '2026-09-30 10:00:00', 'end_time' => '2026-10-01 00:00:00'),
		4 => array('start_time' => '2026-09-25 09:00:00', 'end_time' => '2026-09-28 17:00:00'),
		6 => array('start_time' => '2026-07-20 09:00:00', 'end_time' => '2026-10-10 17:00:00'),
		7 => array('start_time' => '2026-09-02 08:00:00', 'end_time' => '2026-09-03 20:00:00'),
	);
	pg_assert_same(array(2, 4, 1, 7, 3), pg_sw_calendar_view_earlier_ids($occurrences, '2026-10-01'), 'only the look-back is read');

	$ids = function ($list) { return array_map(function ($ev) { return (int)$ev['id']; }, $list); };
	pg_assert_same(array(2, 1, 7, 5), $ids(pg_sw_calendar_view_occurrences($occurrences, '2026-10-01', '2026-10-31', $times)), 'the month');
	pg_assert_same(array(2, 5), $ids(pg_sw_calendar_view_occurrences($occurrences, '2026-10-01', '2026-10-31', array(2 => $times[2]))), 'an earlier occurrence without its times stays out');
	pg_assert_same(array(2), $ids(pg_sw_calendar_view_occurrences($occurrences, '2026-10-04', '2026-10-10', $times)), 'a week after the end of the shorter ones');
}
