<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for writing a person's Workspace tasks to their own Google Calendar
 * (includes/workspace/calendar_sync.php): the event id Google accepts and
 * that stays the same for the same task, the event body for a whole-day and a
 * timed task, and the plan of writes and deletions against what was written
 * last time, within the per-run limit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_sync.php');

function ws_calsync_test_item($overrides = array())
{
	return array_merge(array(
		'uid'         => 'ws-task-42',
		'summary'     => 'Send the offer',
		'description' => "#42 · To do\n\nhttps://example.com/pinegrap/workspace_tasks.php?task=42",
		'url'         => 'https://example.com/pinegrap/workspace_tasks.php?task=42',
		'all_day'     => true,
		'start'       => '2026-11-05',
		'end'         => '2026-11-05',
		'rrule'       => '',
		'categories'  => array('Task'),
		'status'      => 'CONFIRMED',
		'transparent' => true,
		'stamp'       => 1700000000,
	), $overrides);
}

function test_workspace_calendar_sync_event_id()
{
	$id = ws_calsync_event_id('example.com', 'ws-task-42');

	pg_assert_true((bool) preg_match('/^[a-v0-9]{5,1024}$/', $id), 'only the base32hex letters Google accepts');
	pg_assert_same($id, ws_calsync_event_id('example.com', 'ws-task-42'), 'the same task gives the same id');
	pg_assert_false($id === ws_calsync_event_id('example.com', 'ws-task-43'), 'another task, another id');
	pg_assert_false($id === ws_calsync_event_id('other.example', 'ws-task-42'), 'another site, another id');
}

function test_workspace_calendar_sync_all_day_body()
{
	$body = ws_calsync_google_body(ws_calsync_test_item(), 'Europe/Istanbul');

	pg_assert_same(array('date' => '2026-11-05'), $body['start'], 'starts on the due day');
	pg_assert_same(array('date' => '2026-11-06'), $body['end'], 'Google ends a whole day on the next day');
	pg_assert_same('Send the offer', $body['summary'], 'the title');
	pg_assert_same('transparent', $body['transparency'], 'a task does not make the person busy');
	pg_assert_same('confirmed', $body['status'], 'a deleted event written again comes back');
	pg_assert_same('https://example.com/pinegrap/workspace_tasks.php?task=42', $body['source']['url'], 'a link back to the task');
	pg_assert_same(array('useDefault' => false), $body['reminders'], 'no extra reminders from the calendar');
	pg_assert_same('ws-task-42', $body['extendedProperties']['private']['pinegrap_uid'], 'the task is named for reading changes back');
}

function test_workspace_calendar_sync_timed_body()
{
	$moment = mktime(14, 30, 0, 11, 5, 2026);
	$body = ws_calsync_google_body(ws_calsync_test_item(array('all_day' => false, 'start' => $moment, 'end' => null)), 'Europe/Istanbul');

	pg_assert_same(date('c', $moment), $body['start']['dateTime'], 'the due time');
	pg_assert_same('Europe/Istanbul', $body['start']['timeZone'], 'in the site zone');
	pg_assert_same($body['start'], $body['end'], 'a deadline is a moment');

	$body = ws_calsync_google_body(ws_calsync_test_item(array('all_day' => false, 'start' => $moment, 'end' => $moment + 3600)), 'UTC');
	pg_assert_same(date('c', $moment + 3600), $body['end']['dateTime'], 'an end is kept');

	$body = ws_calsync_google_body(ws_calsync_test_item(array('end' => '2026-11-03')), 'UTC');
	pg_assert_same(array('date' => '2026-11-06'), $body['end'], 'an end before the start is the start day');

	$body = ws_calsync_google_body(ws_calsync_test_item(array('status' => 'TENTATIVE')), 'UTC');
	pg_assert_same('tentative', $body['status'], 'a coming copy of a repeating task is tentative');
}

function test_workspace_calendar_sync_plan()
{
	$a = ws_calsync_google_body(ws_calsync_test_item(), 'UTC');
	$b = ws_calsync_google_body(ws_calsync_test_item(array('uid' => 'ws-task-43', 'summary' => 'Call back')), 'UTC');
	$bodies = array('ida' => $a, 'idb' => $b);

	$plan = ws_calsync_plan($bodies, array(), 50);
	pg_assert_same(array('ida', 'idb'), array_keys($plan['put']), 'everything is written the first time');
	pg_assert_same(array(), $plan['delete'], 'nothing to delete');
	pg_assert_same(0, $plan['left'], 'nothing left');

	$written = array('ida' => ws_calsync_body_hash($a), 'idb' => ws_calsync_body_hash($b));
	$plan = ws_calsync_plan($bodies, $written, 50);
	pg_assert_same(array(), $plan['put'], 'nothing changed, nothing written');
	pg_assert_same(array(), $plan['delete'], 'nothing deleted');

	$b['summary'] = 'Call back today';
	$plan = ws_calsync_plan(array('idb' => $b), $written, 50);
	pg_assert_same(array('idb'), array_keys($plan['put']), 'a changed task is written again');
	pg_assert_same(array('ida'), $plan['delete'], 'a task no longer carried is deleted');

	$plan = ws_calsync_plan(array('idb' => $b), $written, 1);
	pg_assert_same(1, count($plan['put']) + count($plan['delete']), 'no more calls than the limit');
	pg_assert_same(1, $plan['left'], 'the rest waits for the next run');
	pg_assert_same(array('ida'), $plan['delete'], 'deletions go first');

	$plan = ws_calsync_plan(array('id' . str_repeat('x', 3) => $a), array('bad' => 'x', 7 => 'y'), 50);
	pg_assert_same(array('bad', '7'), array_map('strval', $plan['delete']), 'every id written before and not carried now is deleted');
}

function test_workspace_calendar_sync_graph_body()
{
	$body = ws_calsync_graph_body(ws_calsync_test_item(array('end' => '2026-11-06')));

	pg_assert_same(true, $body['isAllDay'], 'a whole-day task');
	pg_assert_same(array('dateTime' => '2026-11-05T00:00:00', 'timeZone' => 'UTC'), $body['start'], 'from midnight of the first day');
	pg_assert_same(array('dateTime' => '2026-11-07T00:00:00', 'timeZone' => 'UTC'), $body['end'], 'to midnight after the last day');
	pg_assert_same('Send the offer', $body['subject'], 'the title');
	pg_assert_same('text', $body['body']['contentType'], 'plain text, never HTML');
	pg_assert_contains('workspace_tasks.php?task=42', $body['body']['content'], 'the link is in the text');
	pg_assert_same('free', $body['showAs'], 'a task does not make the person busy');
	pg_assert_same(false, $body['isReminderOn'], 'no extra reminders from the calendar');

	$moment = 1793968200;
	$body = ws_calsync_graph_body(ws_calsync_test_item(array('all_day' => false, 'start' => $moment, 'end' => null)));
	pg_assert_same(false, $body['isAllDay'], 'a timed task');
	pg_assert_same(array('dateTime' => gmdate('Y-m-d\TH:i:s', $moment), 'timeZone' => 'UTC'), $body['start'], 'the due time in UTC');
	pg_assert_same($body['start'], $body['end'], 'a deadline is a moment');

	$body = ws_calsync_graph_body(ws_calsync_test_item(array('status' => 'TENTATIVE')));
	pg_assert_same('tentative', $body['showAs'], 'a coming copy of a repeating task is tentative');
}

function test_workspace_calendar_sync_state_shape()
{
	pg_assert_same(array(), ws_calsync_state_clean(array()), 'no calendar, writing is off');
	pg_assert_same(array(), ws_calsync_state_clean(array('calendar_id' => 'c', 'provider' => 'dropbox')), 'an unknown provider is off');

	$state = ws_calsync_state_clean(array('calendar_id' => 'c1'));
	pg_assert_same('google', $state['provider'], 'a state from before the provider field is Google');
	pg_assert_same(array(), $state['remote'], 'no remote ids');

	$state = ws_calsync_state_clean(array('calendar_id' => 'c2', 'provider' => 'microsoft', 'remote' => array('a' => 'AAMk1', 'b' => 7), 'written' => 'x'));
	pg_assert_same('microsoft', $state['provider'], 'Outlook kept');
	pg_assert_same(array('a' => 'AAMk1'), $state['remote'], 'only text ids kept');
	pg_assert_same(array(), $state['written'], 'a broken written list is empty');
}

function test_workspace_calendar_sync_google_when()
{
	pg_assert_same(array('date' => '2026-11-05', 'time' => ''), ws_calsync_google_when(array('date' => '2026-11-05'), 'Europe/Istanbul'), 'a whole day by its date');
	pg_assert_same(array('date' => '2026-11-05', 'time' => '14:30'), ws_calsync_google_when(array('dateTime' => '2026-11-05T11:30:00Z'), 'Europe/Istanbul'), 'a moment read in the site zone');
	pg_assert_same(array('date' => '2026-11-06', 'time' => '01:00'), ws_calsync_google_when(array('dateTime' => '2026-11-05T23:00:00+01:00', 'timeZone' => 'Europe/Berlin'), 'Europe/Istanbul'), 'another zone moves the day');
	pg_assert_same(null, ws_calsync_google_when(array('dateTime' => 'soon'), 'UTC'), 'an unreadable moment is no date');
	pg_assert_same(null, ws_calsync_google_when(null, 'UTC'), 'no start, no date');

	$moment = mktime(14, 30, 0, 11, 5, 2026);
	$body = ws_calsync_google_body(ws_calsync_test_item(array('all_day' => false, 'start' => $moment, 'end' => null)), date_default_timezone_get());
	pg_assert_same(array('date' => date('Y-m-d', $moment), 'time' => date('H:i', $moment)), ws_calsync_body_when('google', $body, date_default_timezone_get()), 'a written body reads back as written');
}

function test_workspace_calendar_sync_graph_when()
{
	pg_assert_same(array('date' => '2026-11-05', 'time' => ''), ws_calsync_graph_when(array('dateTime' => '2026-11-05T00:00:00.0000000', 'timeZone' => 'UTC'), true, 'Europe/Istanbul'), 'a whole day by its date, never shifted');
	pg_assert_same(array('date' => '2026-11-05', 'time' => '14:30'), ws_calsync_graph_when(array('dateTime' => '2026-11-05T11:30:00.0000000', 'timeZone' => 'UTC'), false, 'Europe/Istanbul'), 'UTC read in the site zone');
	pg_assert_same(null, ws_calsync_graph_when(array('dateTime' => '2026-11-05'), false, 'UTC'), 'no time part, no date');

	$body = ws_calsync_graph_body(ws_calsync_test_item());
	pg_assert_same(array('date' => '2026-11-05', 'time' => ''), ws_calsync_body_when('microsoft', $body, 'Europe/Istanbul'), 'a written whole day reads back as written');

	$moment = mktime(9, 15, 0, 11, 5, 2026);
	$body = ws_calsync_graph_body(ws_calsync_test_item(array('all_day' => false, 'start' => $moment, 'end' => null)));
	pg_assert_same(array('date' => date('Y-m-d', $moment), 'time' => '09:15'), ws_calsync_body_when('microsoft', $body, date_default_timezone_get()), 'a written moment reads back as written');
}

function test_workspace_calendar_sync_moves()
{
	$tz = 'Europe/Istanbul';
	$task = ws_calsync_event_id('example.com', 'ws-task-42');
	$copy = ws_calsync_event_id('example.com', 'ws-series-3-20261112');
	$changed = ws_calsync_event_id('example.com', 'ws-task-43');

	$bodies = array(
		$task    => ws_calsync_google_body(ws_calsync_test_item(), $tz),
		$copy    => ws_calsync_google_body(ws_calsync_test_item(array('uid' => 'ws-series-3-20261112', 'start' => '2026-11-12', 'end' => '2026-11-12')), $tz),
		$changed => ws_calsync_google_body(ws_calsync_test_item(array('uid' => 'ws-task-43')), $tz),
	);
	$written = array(
		$task    => ws_calsync_body_hash($bodies[$task]),
		$copy    => ws_calsync_body_hash($bodies[$copy]),
		$changed => 'an older body',
	);
	$tasks = array($task => 42, $changed => 43);
	$later = array('date' => '2026-11-07', 'time' => '');

	pg_assert_same(
		array($task => array('task_id' => 42, 'when' => $later)),
		ws_calsync_moves(array($task => $later, $copy => $later, $changed => $later), $bodies, $written, $tasks, 'google', $tz),
		'only a task whose event still held the last write moves; a copy and a task changed on the site do not'
	);
	pg_assert_same(array(), ws_calsync_moves(array($task => array('date' => '2026-11-05', 'time' => '')), $bodies, $written, $tasks, 'google', $tz), 'the site\'s own write read back, or a new title, is no move');
	pg_assert_same(array(), ws_calsync_moves(array($task => null), $bodies, $written, $tasks, 'google', $tz), 'a deleted event is no move');
	pg_assert_same(array(), ws_calsync_moves(array('pgunknown' => $later), $bodies, $written, $tasks, 'google', $tz), 'an event the site does not carry is no move');
}

function test_workspace_calendar_sync_move_fields()
{
	$task = array('due_date' => '2026-11-05', 'start_date' => null, 'due_time' => null);

	pg_assert_same(array('due_date' => '2026-11-07'), ws_calsync_move_fields($task, array('date' => '2026-11-07', 'time' => '')), 'another day');
	pg_assert_same(array('due_time' => '10:00'), ws_calsync_move_fields($task, array('date' => '2026-11-05', 'time' => '10:00')), 'a whole day given a time');
	pg_assert_same(array(), ws_calsync_move_fields($task, array('date' => '2026-11-05', 'time' => '')), 'nothing changed');

	$timed = array('due_date' => '2026-11-05', 'start_date' => '2026-11-01', 'due_time' => '14:30:00');
	pg_assert_same(
		array('due_date' => '2026-11-08', 'start_date' => '2026-11-04', 'due_time' => ''),
		ws_calsync_move_fields($timed, array('date' => '2026-11-08', 'time' => '')),
		'the start moves by as many days and a whole day clears the time'
	);
	pg_assert_same(array(), ws_calsync_move_fields($timed, array('date' => '2026-11-05', 'time' => '14:30')), 'the same moment');

	pg_assert_same(
		array('due_date' => '2026-11-03', 'start_date' => null),
		ws_calsync_move_fields(array('due_date' => null, 'start_date' => '2026-11-01'), array('date' => '2026-11-03', 'time' => '')),
		'a task with only a start date gets the day as its due date, as on the board; no due time field, no time'
	);
}

function test_workspace_calendar_sync_pick()
{
	$now = 1800000000;
	$recent = array('calendar_id' => 'c', 'synced_at' => $now - 600, 'left' => 0);
	$hour_ago = array('calendar_id' => 'c', 'synced_at' => $now - 2 * WS_CALSYNC_JOB_EVERY, 'left' => 0);
	$calls_left = array('calendar_id' => 'c', 'synced_at' => $now - 60, 'left' => 12);
	$plans_off = array('calendar_id' => '', 'plans' => false, 'plans_calendar_id' => 'p', 'synced_at' => $now - 60, 'left' => 1);

	pg_assert_same(null, ws_calsync_pick(array(), $now), 'no entry, nobody');
	pg_assert_same(null, ws_calsync_pick(array(3 => $recent, 4 => $recent), $now), 'everyone written within the hour waits');
	pg_assert_same(7, ws_calsync_pick(array(3 => $recent, 7 => $hour_ago), $now), 'the first one due in the order given');
	pg_assert_same(9, ws_calsync_pick(array(3 => $recent, 4 => $recent, 9 => $calls_left), $now), 'calls left for later are picked though older entries are not due');
	pg_assert_same(5, ws_calsync_pick(array(3 => $recent, 5 => $plans_off), $now), 'a plans switch just turned off is picked at the next run');
	pg_assert_same(6, ws_calsync_pick(array(3 => $recent, 6 => array('calendar_id' => ''), 7 => $hour_ago), $now), 'an entry no state is read from is picked, to be deleted');
}

function test_workspace_calendar_sync_forget_plans_calendar()
{
	$state = ws_calsync_state_clean(array(
		'provider'          => 'microsoft',
		'calendar_id'       => 'tasks',
		'written'           => array('pgtask' => 'h1'),
		'remote'            => array('pgtask' => 'AAMk1', 'pgplan' => 'AAMk2'),
		'plans'             => true,
		'plans_calendar_id' => 'plans',
		'plans_written'     => array('pgplan' => 'h2'),
	));
	$forgot = ws_calsync_forget_plans_calendar($state);

	pg_assert_same('', $forgot['plans_calendar_id'], 'the deleted plans calendar is forgotten, so the next write makes a new one');
	pg_assert_same(array(), $forgot['plans_written'], 'nothing is written in the new one yet');
	pg_assert_same(array('pgtask' => 'AAMk1'), $forgot['remote'], 'the plans\' Outlook ids go, the tasks\' stay');
	pg_assert_same(array('pgtask' => 'h1'), $forgot['written'], 'the tasks part is untouched');
	pg_assert_same(true, $forgot['plans'], 'the switch is untouched');
}

function test_workspace_calendar_sync_plans_on_asks_for_an_old_plans_calendar()
{
	$account = array('id' => 12, 'provider' => 'google', 'status' => 'active');
	$off = ws_calsync_state_clean(array('provider' => 'google', 'calendar_id' => '', 'plans' => false, 'plans_calendar_id' => 'old', 'plans_written' => array('pgplan' => 'h')));
	$on = ws_calsync_plans_on($off, $account);

	pg_assert_true($on['recheck'], 'switched off and on again before the job removed the old plans calendar: the account is asked whether it is still there');
	pg_assert_same(true, $on['state']['plans'], 'the switch is on');
	pg_assert_same('old', $on['state']['plans_calendar_id'], 'the old calendar is kept until the account says it is gone');
	pg_assert_same(12, $on['state']['connection_id'], 'written with the account found');

	$again = ws_calsync_plans_on(ws_calsync_state_clean(array('provider' => 'google', 'plans' => true, 'plans_calendar_id' => 'live')), $account);
	pg_assert_false($again['recheck'], 'already on: its calendar is the one being written, nothing to ask');

	$first = ws_calsync_plans_on(array(), $account);
	pg_assert_false($first['recheck'], 'the first switch on has no old calendar');
	pg_assert_same('', $first['state']['plans_calendar_id'], 'its calendar is made at the first write');
}

function test_workspace_calendar_sync_plans_calendar_name()
{
	$state = ws_calsync_state_clean(array('provider' => 'microsoft', 'plans' => false, 'plans_calendar_id' => 'old'));

	pg_assert_same('Google Calendar', ws_calsync_plans_calendar_name(array('id' => 4, 'provider' => 'google'), array()), 'the account found names the calendar');
	pg_assert_same('Outlook', ws_calsync_plans_calendar_name(null, $state), 'with the account disconnected, the calendar still waiting for removal is named by its provider, never left blank');
	pg_assert_same('', ws_calsync_plans_calendar_name(null, array()), 'no account and nothing written: no name');
}

// A run takes as long as the calendar service does; what the person switched
// meanwhile stands over the state the run began with.
function test_workspace_calendar_sync_run_keeps_what_was_switched_meanwhile()
{
	$began = ws_calsync_state_clean(array(
		'calendar_id'       => 'tasks',
		'written'           => array('t1' => 'h1'),
		'remote'            => array('t1' => 'AAMk-t', 'p1' => 'AAMk-p'),
		'plans'             => true,
		'plans_calendar_id' => 'plans',
		'plans_written'     => array('p1' => 'h2'),
	));
	$ended = array('written' => array('t1' => 'h1', 't2' => 'h3'), 'read_token' => 'sync-2', 'synced_at' => 1800000000) + $began;

	pg_assert_same($ended, ws_calsync_run_state($began, $ended, $began), 'nothing switched meanwhile: the run\'s state');
	pg_assert_same(array(), ws_calsync_run_state($began, $ended, array()), 'Stop writing pressed meanwhile: the entry does not come back');

	$off = ws_calsync_run_state($began, $ended, array('plans' => false, 'left' => 1) + $began);
	pg_assert_same(false, $off['plans'], 'the plans switch turned off meanwhile stays off');
	pg_assert_same('plans', $off['plans_calendar_id'], 'its calendar is still known, to be removed');
	pg_assert_same(1, $off['left'], 'at the next run of the job');

	$stopped = ws_calsync_run_state($began, $ended, ws_calsync_stop_tasks($began));
	pg_assert_false(ws_calsync_tasks_on($stopped), 'writing tasks stopped meanwhile stays stopped');
	pg_assert_same(array(), $stopped['written'], 'with nothing written');
	pg_assert_same('', $stopped['read_token'], 'and nothing read back');
	pg_assert_same(array('p1' => 'AAMk-p'), $stopped['remote'], 'the plans\' Outlook ids stay');
	pg_assert_true($stopped['plans'], 'plans go on');

	$plans_off = array('plans' => false) + $began;
	$removed = array('plans_calendar_id' => '', 'plans_written' => array()) + $plans_off;
	$on = ws_calsync_run_state($plans_off, $removed, $began);
	pg_assert_true($on['plans'], 'switched on again while the run removed the old plans calendar');
	pg_assert_same('', $on['plans_calendar_id'], 'the removed calendar is not written to again');
	pg_assert_same(1, $on['left'], 'and the next run makes a new one');
}

// A disabled account is written no more, and its entry waits for the account
// to be turned on again; one deleted or off the team loses its entry.
function test_workspace_calendar_sync_disabled_account_waits()
{
	$user = array('id' => 3);

	pg_assert_same('write', ws_calsync_holder_step($user, false, true), 'a member of the team is written');
	pg_assert_same('wait', ws_calsync_holder_step($user, true, true), 'a disabled one is not, the entry stays');
	pg_assert_same('drop', ws_calsync_holder_step($user, false, false), 'one off the team is forgotten');
	pg_assert_same('drop', ws_calsync_holder_step($user, true, false), 'disabled and off the team as well');
	pg_assert_same('drop', ws_calsync_holder_step(null, false, false), 'a deleted account is forgotten');
}

// An event the service refuses for itself does not hold up the others: the
// run goes on, and it is tried again behind everything else.
function test_workspace_calendar_sync_refused_event_does_not_stop_the_rest()
{
	foreach (array(400, 409, 413, 422) as $status) {
		pg_assert_true(ws_calsync_event_refused($status), $status . ' is about the one event');
	}

	foreach (array(0, 401, 403, 404, 429, 500, 503) as $status) {
		pg_assert_false(ws_calsync_event_refused($status), $status . ' is about the account, the calendar or the service: the run ends');
	}

	$bodies = array();

	foreach (array('ida', 'idb', 'idc') as $id) {
		$bodies[$id] = ws_calsync_google_body(ws_calsync_test_item(array('uid' => $id)), 'UTC');
	}

	$state = array('written' => array());
	$calls = array();
	$call = function ($id) use (&$calls) {
		$calls[] = $id;

		return ($id === 'ida')
			? array('ok' => false, 'status' => 400, 'gone' => false, 'error' => 'HTTP 400: Bad Request')
			: array('ok' => true, 'status' => 200, 'gone' => false, 'error' => '');
	};
	$done = ws_calsync_write_calls($state, ws_calsync_plan($bodies, array(), 60), 'written', $call, $call);

	pg_assert_same(array('ida', 'idb', 'idc'), $calls, 'the events after the refused one are written');
	pg_assert_same(2, $done['written'], 'and counted');
	pg_assert_false($done['stopped'], 'the run was not ended');
	pg_assert_same('HTTP 400: Bad Request', $done['error'], 'the refusal is still said');

	$plan = ws_calsync_plan($bodies + array('idd' => $bodies['idb']), $state['written'], 60);
	pg_assert_same(array('idd', 'ida'), array_keys($plan['put']), 'the refused one is tried again, after the others');

	$plan = ws_calsync_plan($bodies, $state['written'], 0);
	pg_assert_same(0, $plan['left'], 'a refused event alone does not bring the job back at every run');
	pg_assert_same(array('ida'), ws_calsync_plan(array(), array('ida' => $state['written']['ida']), 60)['delete'], 'a refused event no longer carried is deleted: an earlier write of it may stand');

	$calls = array();
	$state = array('written' => array());
	$down = function ($id) use (&$calls) {
		$calls[] = $id;

		return array('ok' => false, 'status' => 503, 'gone' => false, 'error' => 'HTTP 503');
	};
	$done = ws_calsync_write_calls($state, ws_calsync_plan($bodies, array(), 60), 'written', $down, $down);
	pg_assert_same(array('ida'), $calls, 'a service that is down is asked once');
	pg_assert_true($done['stopped'], 'and the run ends');
}

// A move refused in a run is written back; until that write is made the event
// is still known, so a task gone meanwhile takes its event with it.
function test_workspace_calendar_sync_pending_write_back_is_still_known()
{
	$tz = 'Europe/Istanbul';
	$body = ws_calsync_google_body(ws_calsync_test_item(), $tz);
	$written = ws_calsync_write_back(array('ida' => ws_calsync_body_hash($body), 'idb' => 'h'), 'ida');

	pg_assert_same(array('ida'), array_keys(ws_calsync_plan(array('ida' => $body), array('ida' => $written['ida']), 60)['put']), 'written again though its body did not change');
	pg_assert_same(array('ida'), ws_calsync_plan(array(), array('ida' => $written['ida']), 60)['delete'], 'the task gone before that write: its event is deleted');
	pg_assert_same(array(), ws_calsync_moves(array('ida' => array('date' => '2026-11-07', 'time' => '')), array('ida' => $body), $written, array('ida' => 42), 'google', $tz), 'and its move is not taken a second time');
	pg_assert_same(array(), ws_calsync_deleted(array('ida' => null), $written, array('ida' => 7)), 'nor is a delete of it told twice');
	pg_assert_same('h', $written['idb'], 'the others are untouched');
}

// Outlook gives a few events a page unless asked for more: a calendar longer
// than one run reads goes on from its next page in the run after.
function test_workspace_calendar_sync_graph_reads_on_from_the_next_page()
{
	$next = 'https://graph.microsoft.com/v1.0/me/calendars/c/calendarView/delta?$skiptoken=p2';
	$delta = 'https://graph.microsoft.com/v1.0/me/calendars/c/calendarView/delta?$deltatoken=d1';

	pg_assert_same(array('next' => $next, 'token' => $next), ws_calsync_graph_links(array('@odata.nextLink' => $next)), 'more pages: read on, and kept in case the run ends here');
	pg_assert_same(array('next' => '', 'token' => $delta), ws_calsync_graph_links(array('@odata.deltaLink' => $delta)), 'the last page: what changes from now on');
	pg_assert_same(array('next' => '', 'token' => ''), ws_calsync_graph_links(array('@odata.nextLink' => 'https://elsewhere.example/x', '@odata.deltaLink' => 'https://elsewhere.example/y')), 'a link from elsewhere is never followed');
	pg_assert_same(array('next' => '', 'token' => ''), ws_calsync_graph_links(array()), 'no link');

	pg_assert_true(in_array('Prefer: odata.maxpagesize=' . WS_CALSYNC_GRAPH_PAGE, ws_calsync_call_headers('microsoft', 'GET', false), true), 'a read asks for longer pages');
	pg_assert_false(in_array('Prefer: odata.maxpagesize=' . WS_CALSYNC_GRAPH_PAGE, ws_calsync_call_headers('microsoft', 'PATCH', true), true), 'a write does not');
	pg_assert_same(array('Accept: application/json', 'Content-Type: application/json'), ws_calsync_call_headers('google', 'PUT', true), 'Google\'s calls as before');
}

// A copy of the site at another address holds the same accounts: a run there
// saw the live site's events as its own old ones and deleted them, and
// "Stop writing" deleted the live site's calendar. Run in a PHP process of
// its own with a fake account.
function ws_calsync_copy_test_run($owner, $step)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcalcopy');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_INIT_LOADED', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
define('HOSTNAME_SETTING', 'test.shop.example');
define('WS_CALENDAR_FEED_PAST_DAYS', 30);
define('WS_CALENDAR_FEED_AHEAD_DAYS', 365);
date_default_timezone_set('UTC');

$GLOBALS['calls'] = array();
$GLOBALS['owner'] = $owner;
$live = 'pg' . str_repeat('a', 40);
$GLOBALS['entry'] = array('provider' => 'google', 'connection_id' => 3, 'calendar_id' => 'live-cal', 'written' => array($live => 'x'), 'remote' => array(), 'synced_at' => 0, 'error' => '', 'left' => 0);

function lang($text) { return is_array($text) ? strtr((string) $text['string'], array('{var:1}' => implode('', (array) $text['vars']))) : (string) $text; }
function e($value) { return addslashes((string) $value); }
function pg_config_text($name) { return ($name === 'outside_site') ? $GLOBALS['owner'] : ''; }
function pg_config_text_save($name, $value) { $GLOBALS['owner'] = $value; }
function db_value($sql) { return (strpos($sql, 'GET_LOCK') !== false) ? '1' : '/'; }
function pg_connect_service_get($key) { return $GLOBALS['entry']; }
function pg_connect_service_put($key, $label, $data) { $GLOBALS['entry'] = $data; return true; }
function pg_connect_service_delete($key) { $GLOBALS['entry'] = array(); }
function pg_load_user_row($id) { return array('id' => $id); }
function pg_user_id_is_disabled($id) { return false; }
function ws_viewer($user) { return array('id' => 1, 'member' => true); }
function ws_enabled() { return true; }
function pg_connect_curl() { return null; }

if (is_file($pg_dir . '/includes/fn/site_outside.php')) {
	require $pg_dir . '/includes/fn/site_outside.php';
}

// The account's side, the tasks of the site and the calls are stand-ins.
$source = file_get_contents($pg_dir . '/includes/workspace/calendar_sync.php');
foreach (array('ws_calsync_call', 'ws_calsync_connection', 'ws_calsync_offered', 'ws_calsync_bodies', 'ws_calsync_read', 'ws_calsync_alone') as $name) {
	$source = str_replace('function ' . $name . '(', 'function ' . $name . '_unused(', $source);
}
eval('?>' . $source);

function ws_calsync_alone($user_id, $wait, $work) { return $work(); }
function ws_calsync_connection($user_id, $provider) { return array('id' => 3, 'status' => 'active', 'label' => 'x'); }
function ws_calsync_offered() { return array('google'); }
function ws_calsync_bodies() { return array('bodies' => array(), 'tasks' => array(), 'bookings' => array()); }
function ws_calsync_read() { return array('ok' => true, 'error' => '', 'changes' => array()); }
function ws_calsync_call($provider, $connection_id, $method, $path, $body = null) { $GLOBALS['calls'][] = $method . ' ' . $path; return array('ok' => true, 'status' => 204, 'data' => array()); }

if ($step === 'stop') {
	ws_calsync_stop(1);
	$answer = array('error' => '');
} else {
	$answer = ws_calsync_sync(1);
}

echo json_encode(array('calls' => $GLOBALS['calls'], 'entry' => $GLOBALS['entry'], 'error' => $answer['error']));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$owner = ' . var_export((string) $owner, true) . ";\n"
		. '$step = ' . var_export((string) $step, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	return (($code === 0) && is_array($result)) ? $result : array('calls' => array('error: ' . implode("\n", $lines)), 'entry' => null, 'error' => '');
}

function test_workspace_calendar_sync_copy_leaves_the_live_calendar()
{
	$run = ws_calsync_copy_test_run('shop.example', 'sync');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(), $run['calls'], 'no event of the live site deleted');
	pg_assert_true(strpos($run['error'], 'shop.example') !== false, 'the card says whose calendar it is');
	pg_assert_same(1, count($run['entry']['written']), 'what was written stays on record for a site that moved');

	$run = ws_calsync_copy_test_run('shop.example', 'stop');
	pg_assert_same(array(), $run['calls'], 'Stop writing leaves the live site\'s calendar in the account');
	pg_assert_same(array(), $run['entry'], 'and ends the writing here');
}

function test_workspace_calendar_sync_own_calendar_as_before()
{
	$run = ws_calsync_copy_test_run('test.shop.example', 'sync');

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(1, count($run['calls']), 'the event no task carries any more is deleted');
	pg_assert_same(array('DELETE /calendars/live-cal'), ws_calsync_copy_test_run('test.shop.example', 'stop')['calls'], 'Stop writing removes the calendar');
}
