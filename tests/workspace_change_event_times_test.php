<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The start and end of an all-day calendar event a Workspace change makes or
 * moves: the whole of its days, from 00:00 to 23:59, as the event screen and
 * the Site API store them (includes/workspace/change_event_times.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/change_event_times.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_event_times.php');
}

// The change's values by name after the fill, "from > to" each.
function workspace_change_event_times_test_filled($action, $record, $values)
{
	$list = array();

	foreach ($values as $name => $to) {
		$from = ($action === 'update') ? (($name === 'all_day') ? ($record['all_day'] === '1') : $record[$name]) : null;
		$list[] = array('name' => $name, 'from' => $from, 'to' => $to);
	}

	$out = array();

	foreach (ws_change_event_times_fill($action, $record, $list) as $item) {
		$out[$item['name']] = array($item['from'], $item['to']);
	}

	return $out;
}

function test_workspace_change_event_times_new_all_day()
{
	pg_assert_same(array(
		'name' => array(null, 'Fair'),
		'start_time' => array(null, '2027-06-02 00:00:00'),
		'end_time' => array(null, '2027-06-02 23:59:00'),
		'all_day' => array(null, true),
	), workspace_change_event_times_test_filled('create', null, array('name' => 'Fair', 'start_time' => '2027-06-02 00:00:00', 'all_day' => true)), 'one day, no end sent');

	pg_assert_same(array(
		'start_time' => array(null, '2027-06-02 00:00:00'),
		'end_time' => array(null, '2027-06-04 23:59:00'),
		'all_day' => array(null, true),
	), workspace_change_event_times_test_filled('create', null, array('start_time' => '2027-06-02 09:00:00', 'end_time' => '2027-06-04 00:00:00', 'all_day' => true)), 'the last day is part of it');

	$timed = array('start_time' => '2027-06-02 09:00:00', 'end_time' => '2027-06-02 11:00:00');
	pg_assert_same(array('start_time' => array(null, $timed['start_time']), 'end_time' => array(null, $timed['end_time'])),
		workspace_change_event_times_test_filled('create', null, $timed), 'an event of hours is left as sent');
}

function test_workspace_change_event_times_changed()
{
	$timed = array('id' => '7', 'start_time' => '2027-06-02 09:00:00', 'end_time' => '2027-06-02 11:00:00', 'all_day' => '0');
	$whole = array('id' => '8', 'start_time' => '2027-06-02 00:00:00', 'end_time' => '2027-06-02 23:59:00', 'all_day' => '1');

	pg_assert_same(array(
		'all_day' => array(false, true),
		'start_time' => array('2027-06-02 09:00:00', '2027-06-02 00:00:00'),
		'end_time' => array('2027-06-02 11:00:00', '2027-06-02 23:59:00'),
	), workspace_change_event_times_test_filled('update', $timed, array('all_day' => true)), 'made all day: the hours go too, and are on the card');

	pg_assert_same(array(
		'start_time' => array('2027-06-02 00:00:00', '2027-06-09 00:00:00'),
		'end_time' => array('2027-06-02 23:59:00', '2027-06-10 23:59:00'),
	), workspace_change_event_times_test_filled('update', $whole, array('start_time' => '2027-06-09 00:00:00', 'end_time' => '2027-06-10 00:00:00')), 'moved by its days');

	pg_assert_same(array(), workspace_change_event_times_test_filled('update', $whole, array('end_time' => '2027-06-02 00:00:00')), 'the day it has is no change');
	pg_assert_same(array('end_time' => array('2027-06-02 23:59:00', '2027-06-01 23:59:00')),
		workspace_change_event_times_test_filled('update', $whole, array('end_time' => '2027-06-01 00:00:00')), 'an end before the start is left for the check to refuse');

	$old = array('end_time' => '2027-06-02 00:00:00') + $whole;
	pg_assert_same(array(), workspace_change_event_times_test_filled('update', $old, array()), 'a change of something else leaves the times');
	pg_assert_same(array('all_day' => array(true, false)), workspace_change_event_times_test_filled('update', $whole, array('all_day' => false)), 'no longer all day: the hours stay as they are');
}

// Filled before "nothing differs", the kind's check and the card read the change.
function test_workspace_change_event_times_filled_before_the_checks()
{
	$body = pg_test_function_source('ws_changes_input');
	$fill = strpos($body, 'ws_change_event_times_fill($action, $record, $list)');

	pg_assert_true($fill !== false, 'filled');
	pg_assert_true($fill < strpos($body, 'ws_change_does_something('), 'before the change is found empty');
	pg_assert_true($fill < strpos($body, 'ws_change_check('), 'before it is checked');
}

// The event screen takes no event that ends as it starts, so one sent
// without an end gets an hour, on its card.
function test_workspace_change_event_times_no_end_is_an_hour_on()
{
	pg_assert_same(array(
		'start_time' => array(null, '2027-06-02 23:30:00'),
		'end_time' => array(null, '2027-06-03 00:30:00'),
		'location' => array(null, 'Hall'),
	), workspace_change_event_times_test_filled('create', null, array('start_time' => '2027-06-02 23:30:00', 'location' => 'Hall')), 'late in the evening: the next day');
	pg_assert_same(array('name' => array(null, 'Fair')), workspace_change_event_times_test_filled('create', null, array('name' => 'Fair')), 'without a start there is no end');

	$zero = array('start_time' => '2027-06-02 09:00:00', 'end_time' => '2027-06-02 09:00:00', 'all_day' => '0', 'name' => 'Feast');
	pg_assert_same(array('name' => array('Feast', 'Fair')), workspace_change_event_times_test_filled('update', $zero, array('name' => 'Fair')), 'an old event keeps its times');
}

function test_workspace_change_event_times_end_as_it_starts_is_refused()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$check = pg_test_function_source('ws_change_check');
	$start = strpos($check, "case 'calendar_event':");
	$times = substr($check, $start, strpos($check, "foreach ((array) (\$values['calendar_ids']", $start) - $start);
	$times = substr($times, strpos($times, '$start = '));
	$refused = function ($action, $record, $values) use ($times) {
		return (string) eval($times . "\nreturn '';") !== '';
	};
	$event = array('start_time' => '2027-06-02 09:00:00', 'end_time' => '2027-06-02 11:00:00');
	$zero = array('end_time' => '2027-06-02 09:00:00') + $event;
	$on = array('calendar_ids' => array(1));

	pg_assert_true($refused('create', null, $zero + $on), 'a new one');
	pg_assert_false($refused('create', null, $event + $on), 'one with a length');
	pg_assert_false($refused('create', null, array('start_time' => '2027-06-02 09:00:00') + $on), 'one that is given its hour as it is written');
	pg_assert_true($refused('update', $event, array('end_time' => '2027-06-02 09:00:00')), 'its end moved to its start');
	pg_assert_true($refused('update', $event, array('start_time' => '2027-06-02 11:00:00')), 'its start moved to its end');
	pg_assert_false($refused('update', $zero, array('name' => 'Fair')), 'another change of an old one');
	pg_assert_false($refused('update', $zero, array('end_time' => '2027-06-02 10:00:00')), 'which can be given a length');
}
