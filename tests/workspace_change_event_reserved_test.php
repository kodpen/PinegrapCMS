<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Workspace change that deletes or moves a calendar event others have
 * reserved: its waiting card names the reserved places in the event
 * screen's own words (includes/workspace/change_event_reserved.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_event_reserved.php');

function workspace_change_event_reserved_test_record()
{
	return array('id' => '7', 'name' => 'Class', 'start_time' => '2027-02-01 10:00:00', 'end_time' => '2027-02-01 11:00:00', 'all_day' => '0', 'location' => 'Hall');
}

function test_workspace_change_event_reserved_a_deletion_and_a_move_touch_the_people()
{
	$record = workspace_change_event_reserved_test_record();

	pg_assert_true(ws_change_event_reserved_touched('delete', $record, array()), 'a deletion');
	pg_assert_true(ws_change_event_reserved_touched('update', $record, array('start_time' => '2027-02-09 10:00:00')), 'another day');
	pg_assert_true(ws_change_event_reserved_touched('update', $record, array('end_time' => '2027-02-01 12:00:00')), 'another end');
	pg_assert_true(ws_change_event_reserved_touched('update', $record, array('all_day' => true)), 'all day');
	pg_assert_true(ws_change_event_reserved_touched('update', $record, array('location' => 'Garden')), 'another place');
}

function test_workspace_change_event_reserved_any_other_change_touches_nobody()
{
	$record = workspace_change_event_reserved_test_record();

	pg_assert_false(ws_change_event_reserved_touched('update', $record, array('name' => 'Other', 'published' => false)), 'a new name');
	pg_assert_false(ws_change_event_reserved_touched('update', $record, array('start_time' => '2027-02-01 10:00', 'all_day' => false, 'location' => 'Hall')), 'the values it holds');
	pg_assert_false(ws_change_event_reserved_touched('create', $record, array('start_time' => '2027-02-09 10:00:00')), 'a new event');
	pg_assert_false(ws_change_event_reserved_touched('delete', null, array()), 'an event that is gone');
}

// The kind's declaration, as changes.php writes it.
function test_workspace_change_event_reserved_is_a_switch_of_the_kind()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, "'notify_reserved' => array(");
	pg_assert_true($start !== false, 'declared');
	$choice = substr($source, $start, strpos($source, "\n                ),", $start) - $start);

	pg_assert_contains("'form'    => 'switch'", $choice, 'starts off, and the change runs without it');
	pg_assert_contains("array('update', 'delete')", $choice);
	pg_assert_contains("lang('Notify the people who reserved')", $choice, 'the event screen\'s own words');

	foreach (array('shows', 'starts', 'said') as $part) {
		pg_assert_true(function_exists('ws_change_event_reserved_' . $part), $part);
		pg_assert_contains("'ws_change_event_reserved_" . $part . "'", $choice);
	}
}

function test_workspace_change_event_reserved_decision_counts_and_names_nobody()
{
	pg_assert_same(lang('The people who reserved were not told.'), ws_change_event_reserved_said(false, array()));

	$facts = array('people' => 5, 'told' => 3, 'texted' => 0, 'waiting' => 0, 'failed' => 2);
	$words = pg_calendar_event_notice_words(0, true, true, $facts);
	pg_assert_same(implode(' ', array_merge($words['notices'], $words['warnings'])), ws_change_event_reserved_said(true, $facts), 'in the event screen\'s words');
	pg_assert_contains('3', ws_change_event_reserved_said(true, $facts));
	pg_assert_same(lang('None of the people who reserved had to be told.'), ws_change_event_reserved_said(true, array()), 'nobody had to be told');
}
