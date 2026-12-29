<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the times on My calendar: a coming copy of a repeating task
 * carries its due time, and a day's lines (month cell, List, the phone's day)
 * stand in the order of the day, tasks among the visits and the plans.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');

/** The titles of a day's lines in the order drawn; null without node. */
function workspace_my_calendar_day_order($day, $spans = array())
{
	$file = tempnam(sys_get_temp_dir(), 'pgday');
	file_put_contents($file, 'global.window = {};' . "\n"
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js') . ');' . "\n"
		. 'var lines = window.PGWsMyCalendar.dayLines(' . json_encode($day) . ', ' . json_encode($spans) . ');' . "\n"
		. 'console.log(JSON.stringify(lines.map(function (line) { return (line.event ? "event " : "task ") + (line.event || line.task).title; })));');

	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code === 127) {
		return null;
	}

	return ($code === 0) ? json_decode(implode("\n", $out), true) : implode("\n", $out);
}

function test_workspace_my_calendar_coming_copy_keeps_its_due_time()
{
	$row = array('id' => 5, 'title' => 'Morning care', 'status' => 'done', 'priority' => 'high', 'due_date' => '2027-01-04', 'due_time' => '08:00:00');
	$item = ws_my_calendar_copy_item($row, array(77), '2027-01-05', 'Every weekday');

	pg_assert_same('08:00', $item['time'], 'the hour every copy is due');
	pg_assert_same('2027-01-05', $item['due_date'], 'its own day');
	pg_assert_same('todo', $item['status'], 'a coming copy is not done');
	pg_assert_same(array(true, false, true), array($item['open'], $item['overdue'], $item['upcoming']));
	pg_assert_same('Every weekday', $item['repeat']);

	$row['due_time'] = null;
	pg_assert_same('', ws_my_calendar_copy_item($row, array(77), '2027-01-05', '')['time'], 'a task without an hour has none');
}

function test_workspace_my_calendar_day_lines_stand_by_time()
{
	$day = array(
		'date'   => '2027-01-04',
		'events' => array(
			array('title' => 'Leave', 'time' => ''),
			array('title' => 'Night', 'time' => '00:00', 'continues' => true),
			array('title' => 'Visit Otto', 'time' => '08:30'),
			array('title' => 'Visit Hilde', 'time' => '09:00'),
		),
		'tasks'  => array(
			array('title' => 'Report', 'time' => '', 'due_date' => '2027-01-04'),
			array('title' => 'Evening care', 'time' => '18:00', 'due_date' => '2027-01-04'),
			array('title' => 'Morning care', 'time' => '08:00', 'due_date' => '2027-01-04', 'upcoming' => true),
			array('title' => 'Handover', 'time' => '09:00', 'due_date' => '2027-01-04'),
			array('title' => 'Late', 'time' => '07:00', 'due_date' => '2027-01-02'),
		),
	);
	$lines = workspace_my_calendar_day_order($day, array(array('title' => 'Course', 'time' => '10:00', 'due_date' => '2027-01-06', 'span_start' => '2027-01-03')));

	if ($lines === null) {
		return;
	}

	pg_assert_same(array(
		'event Leave', 'event Night', 'task Morning care', 'event Visit Otto', 'event Visit Hilde', 'task Handover', 'task Evening care',
		'task Course', 'task Report', 'task Late',
	), $lines, 'whole-day first, then by time, then the tasks without an hour on that day');
}
