<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kind calendar_day (includes/workspace/change_calendar_day.php):
 * "Close this day" proposed on a card, that it asks a person every time, when
 * it is refused, what the card and its answer say, and the flows that start
 * on a changed reservation and a closed day.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php');

function test_change_calendar_day_asks_a_person_every_time()
{
	$kinds = ws_change_calendar_day_kinds();
	$kind = $kinds['calendar_day'];

	pg_assert_same(array('calendars', array('create'), array('day'), true), array($kind['right'], $kind['actions'], $kind['required'], $kind['ask_always']));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('calendar_day', 'create', array('day'), $kinds));
	pg_assert_same('asks', ws_talk_leave_kinds()['calendar_day']);
	pg_assert_same(array('read' => 'calendars:read', 'write' => 'calendars:write'), ws_ai_agenda_scopes()['calendar_day']);
}

function test_change_calendar_day_refusals()
{
	$half = array('done' => 0);
	$read = array('done' => 5);

	pg_assert_same('', ws_change_calendar_day_refusal('2026-12-27', '2026-12-27', 2, null), 'today');
	pg_assert_true(ws_change_calendar_day_refusal('', '2026-12-27', 2, null) !== '');
	pg_assert_true(ws_change_calendar_day_refusal('2026-12-26', '2026-12-27', 2, null) !== '', 'a day that is over');
	pg_assert_true(ws_change_calendar_day_refusal('2026-12-28', '2026-12-27', 0, null) !== '', 'nothing this person may take off');
	pg_assert_same('', ws_change_calendar_day_refusal('2026-12-28', '2026-12-27', 0, $half), 'one left half done is gone on with');
	pg_assert_true(ws_change_calendar_day_refusal('2026-12-28', '2026-12-27', 0, $read) !== '', 'closed already');
}

function test_change_calendar_day_words()
{
	// Neither "New record" nor "was added": nothing is made.
	pg_assert_same(lang('Close'), ws_change_calendar_day_kinds()['calendar_day']['action_label']);
	pg_assert_same(lang(array('string' => 'The day was closed on Claude\'s proposal. {var:1}', 'vars' => 'x')), ws_change_decision_answer('calendar_day', array(), 'x'));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');

	foreach (array('Yarın günü kapat', 'Please close the day tomorrow') as $request) {
		pg_assert_same(array('calendar_day'), ws_ai_change_kinds_named($request, ws_change_calendar_day_kinds()), $request);
	}

	$text = ws_change_calendar_day_told_text(array(array('name' => 'Tour'), array('name' => 'Tour'), array('name' => 'Talk')), array('mails' => 4, 'texts' => 1, 'calls' => 2));

	foreach (array('Tour, Talk', '3', '4', '2') as $part) {
		pg_assert_contains($part, $text);
	}

	pg_assert_contains('…', ws_change_calendar_day_told_text(array_map(function ($n) { return array('name' => 'E' . $n); }, range(1, 6)), array('mails' => 0, 'texts' => 0, 'calls' => 0)));
	pg_assert_contains('7', ws_change_calendar_day_done_text(array('off' => array('1:1'), 'told' => 5, 'waiting' => 2, 'texted' => 0, 'failed' => 0)), 'a message on its way counts as told');
}

// The card is judged again before the first write.
function test_change_calendar_day_checks_before_it_writes()
{
	$write = pg_test_function_source('ws_change_write_calendar_day');
	pg_assert_true(strpos($write, 'ws_change_calendar_day_check(') < strpos($write, 'pg_calendar_day_close_start('));
}

function test_change_calendar_day_events_start_flows()
{
	pg_assert_same(array('calendar_event', 3), ws_events_record_of('calendar_event.reservation_moved', array('id' => 3)));
	pg_assert_same(array('calendar_event', 3), ws_events_record_of('calendar_event.reservation_reduced', array('id' => 3)));

	foreach (array('calendar_event.reservation_moved', 'calendar_event.reservation_reduced', 'calendar_day.closed') as $event) {
		pg_assert_true(in_array($event, pg_event_workspace_events(), true), $event);
	}
}
