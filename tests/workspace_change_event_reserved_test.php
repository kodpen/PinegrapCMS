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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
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

function test_workspace_change_event_reserved_card_says_it_in_the_screens_words()
{
	$said = 'This deletes the record for good.';

	pg_assert_same($said . ' ' . pg_calendar_event_reserved_text(3), ws_change_event_reserved_said($said, 3), 'after what the card says already');
	pg_assert_same(pg_calendar_event_reserved_text(3), ws_change_event_reserved_said('', 3), 'alone');
	pg_assert_same($said, ws_change_event_reserved_said($said, 0), 'nobody reserved');
}

function test_workspace_change_event_reserved_card_reads_it_while_it_waits()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ws_changes_map(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("if (\$sees && \$pending && (\$type === 'calendar_event') && (\$action !== 'create')) {", $body, 'a waiting card, to who may read the event');
	pg_assert_contains('ws_change_event_reserved_said($warning, ws_change_event_reserved_places($action, (int) $row[\'record_id\'], $values))', $body, 'on the warning every card draws');
}
