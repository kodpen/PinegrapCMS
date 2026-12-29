<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the Undo of a new task, note or calendar event an assistant's job
 * or the Site keeper made at once (change_made_undo.php), and of what the
 * area "Workspace" means for the Site keeper (site_keeper_room.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made_undo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_room.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_card.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * A change that made a record.
 *
 * @param string $type
 * @param array  $values field => value
 * @param array  $more
 * @return array
 */
function workspace_made_undo_test_row($type, $values, $more = array())
{
	$fields = array();

	foreach ($values as $name => $value) {
		$fields[] = array('name' => $name, 'from' => null, 'to' => $value);
	}

	return $more + array('id' => 1, 'record_type' => $type, 'action' => 'create', 'record_id' => 7, 'fields' => json_encode($fields), 'status' => 'applied', 'applied_by_kind' => 'assist',
		'decided_at' => 1000, 'requested_by' => PG_SITE_KEEPER_ID, 'assist_job_id' => 0);
}

// The channel of a task and the calendars of an event stand in a new record
// alone, which kept these from having an Undo.
function test_workspace_made_undo_way_back()
{
	// Without a database the site has no notes.
	$types = ws_change_types() + array('note' => array('actions' => array('create', 'update'), 'fields' => array('title' => array('text', 200, 'Title', 'title'), 'body' => array('long', 60000, 'Text', 'body'))));
	$gone = array('action' => 'delete', 'fields' => array());

	foreach (array(
		array('task', array('title' => 'Count', 'channel_id' => array(2))),
		array('task', array('title' => 'Count')),
		array('note', array('title' => 'Count', 'body' => 'Three')),
		array('calendar_event', array('name' => 'Count', 'calendar_ids' => array(1), 'start_time' => '2026-12-30 10:00:00')),
	) as $case) {
		$row = workspace_made_undo_test_row($case[0], $case[1]);
		pg_assert_same($gone, ws_agent_undo_reverse($row, $types), $case[0]);
		pg_assert_same(null, ws_agent_undo_reverse(array('record_id' => 0) + $row, $types), $case[0] . ' was not made');
	}

	$kept = array('after' => array('title' => 'Count'), 'channel' => 2);
	$row = workspace_made_undo_test_row('task', array('title' => 'Count'), array('snapshot' => json_encode(array('task_undo' => $kept))));
	pg_assert_same($gone + array('task' => $kept), ws_agent_undo_reverse($row, $types), 'what it was as made goes with it');

	// The tier an application's agent is held to stays as it was.
	pg_assert_same(3, ws_change_row_tier(workspace_made_undo_test_row('task', array('title' => 'Count', 'channel_id' => array(2))), $types));
	pg_assert_same(null, ws_agent_undo_reverse(workspace_made_undo_test_row('redirect', array('from' => '/a')), $types), 'another kind keeps its own rule');
}

function test_workspace_made_undo_asks()
{
	pg_assert_same('', ws_made_undo_asks(workspace_made_undo_test_row('task', array())), 'a task goes to the Recycle Bin');
	pg_assert_contains('for good', ws_made_undo_asks(workspace_made_undo_test_row('note', array())));
	pg_assert_contains('for good', ws_made_undo_asks(workspace_made_undo_test_row('calendar_event', array())));
	pg_assert_same('', ws_made_undo_asks(array('action' => 'update') + workspace_made_undo_test_row('note', array())), 'a change is written back');
}

function test_workspace_made_undo_others()
{
	$sign = function ($kind, $id, $at) {
		return array('kind' => $kind, 'id' => $id, 'at' => $at);
	};
	$late = 1000 + WS_AGENT_UNDO_WRITE_SECONDS + 1;

	pg_assert_same(array(), ws_made_undo_others(array($sign('user', 0, 5000), $sign('user', PG_SITE_KEEPER_ID, 5000)), PG_SITE_KEEPER_ID, 1000), 'the keeper is nobody else');
	pg_assert_same(array('user:5'), ws_made_undo_others(array($sign('user', 5, 1001), $sign('user', 5, 1300)), PG_SITE_KEEPER_ID, 1000), 'another person at once, and once');
	pg_assert_same(array(), ws_made_undo_others(array($sign('user', 5, 1001)), 5, 1000), 'the write itself, in the name of the flow\'s person');
	pg_assert_same(array('user:5'), ws_made_undo_others(array($sign('user', 5, $late)), 5, 1000), 'the same person later');
	pg_assert_same(array('app:3', 'guest:9'), ws_made_undo_others(array($sign('app', 3, $late), $sign('guest', 9, $late)), 5, 1000));
}

/**
 * Runs $scenario on a task 7 of channel 2, a note 7 of the same channel and
 * an event 7, all made by the Site keeper at the second 1000.
 *
 * @param string $scenario
 * @return array
 */
function workspace_made_undo_test_run($scenario)
{
	return pg_test_php_run(<<<'PHP'
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_ai_changes (assist_job_id INT, record_id INT, record_type TEXT, status TEXT, applied_by_kind TEXT, decided_at INT);
CREATE TABLE ws_tasks (id INT, title TEXT, channel_id INT, parent_task_id INT DEFAULT 0, recurrence_id INT DEFAULT 0, delegate TEXT DEFAULT '', delegated_by INT DEFAULT 0, delegated_at INT DEFAULT 0, creator_id INT, created_at INT, completed_by INT DEFAULT 0, completed_at INT DEFAULT 0, deleted_at INT DEFAULT 0);
CREATE TABLE ws_notes (id INT, user_id INT, owner_channel_id INT, updated_by INT, updated_app_id INT DEFAULT 0, updated_at INT);
CREATE TABLE ws_note_shares (note_id INT, shared_by INT, created_at INT);
CREATE TABLE calendar_events (id INT, last_modified_user_id INT, last_modified_timestamp INT);
CREATE TABLE ws_task_notes (task_id INT, sender_kind TEXT, sender_id INT, created_at INT, deleted_at INT DEFAULT 0);
CREATE TABLE ws_task_time (task_id INT, user_id INT, created_at INT);
CREATE TABLE ws_task_checks (task_id INT, user_id INT, updated_at INT);
CREATE TABLE ws_task_assignees (task_id INT, assigned_by INT, assigned_at INT);
CREATE TABLE ws_task_links (task_id INT, blocked_by_task_id INT, created_by INT, created_at INT);
CREATE TABLE ws_task_recurrences (id INT, created_by INT, created_at INT);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, task_id INT DEFAULT 0, parent_id INT DEFAULT 0, kind TEXT, sender_kind TEXT DEFAULT 'user', sender_id INT, created_at INT, deleted_at INT DEFAULT 0);");
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_AGENT_UNDO_WRITE_SECONDS', 10);
require $pg_dir . '/includes/fn/site_keeper_number.php';
$keeper = PG_SITE_KEEPER_ID;
$pdo->exec("INSERT INTO ws_tasks (id, title, channel_id, creator_id, created_at) VALUES (7, 'Count', 2, $keeper, 1000);
INSERT INTO ws_notes (id, user_id, owner_channel_id, updated_by, updated_at) VALUES (7, $keeper, 2, $keeper, 1000);
INSERT INTO calendar_events VALUES (7, $keeper, 1000);
INSERT INTO ws_messages (id, task_id, kind, sender_id, created_at) VALUES (1, 7, 'task', $keeper, 1000);");
$steps = array();
$orders = array();
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function e($text) { return $text; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'], $text['string']) : $text; }
function pg_schema_has() { return true; }
function ws_person_name($id) { return array(5 => 'Ayse', 6 => 'Deniz')[$id] ?? ''; }
function ws_app_sender($id) { return array('name' => 'Till'); }
function ws_change_record($type, $id) { return db_item('SELECT * FROM ' . array('task' => 'ws_tasks', 'note' => 'ws_notes', 'calendar_event' => 'calendar_events')[$type] . ' WHERE id = ' . $id); }
function ws_task($id) { return ws_change_record('task', $id); }
function ws_note($id) { return ws_change_record('note', $id); }
function ws_note_channel_of($note) { return (int) $note['owner_channel_id']; }
function ws_note_delete_check($viewer, $note) { return array('ok' => (int) $note['user_id'] === $viewer['id'], 'error' => 'own'); }
function ws_note_delete_rows($note, $by) { $GLOBALS['steps'][] = 'note gone, by ' . $by; }
function ws_change_log($text) { }
function ws_task_live_sql() { return 'deleted_at = 0'; }
function ws_task_whole_moved_on($id, $after) { return ws_task($id)['title'] !== $after['title']; }
function ws_task_delete($viewer, $task, $undo) { $GLOBALS['steps'][] = $undo ? 'task binned' : 'asks who made it'; return array('ok' => true, 'error' => ''); }
function ws_change_write($viewer, $type, $action) { $GLOBALS['steps'][] = $type . ' ' . $action; return array('ok' => true, 'error' => ''); }
function ws_agent_undo_touched($type, $record, $at) { return $record['last_modified_timestamp'] > $at + 10; }
function pg_calendar_event_orders_reserved($id) { return $GLOBALS['orders']; }
eval(substr(preg_replace('~require_once\(PG_FUNCTIONS_DIR[^;]*;~', '', file_get_contents($pg_dir . '/includes/workspace/change_made_undo.php')), 5));
$undo = function ($type, $row = array()) {
	$GLOBALS['steps'] = array();
	$change = $row + array('record_type' => $type, 'record_id' => 7, 'decided_at' => 1000, 'requested_by' => PG_SITE_KEEPER_ID, 'assist_job_id' => 9);
	$got = ws_made_undo_check($change, ($type === 'task') ? array('task' => array('after' => array('title' => 'Count'), 'channel' => 2)) : array());
	if ($got['ok']) { $got = ws_made_undo_write(array('id' => 4), $change, $got['record']); }
	return $got['ok'] ? implode(', ', $GLOBALS['steps']) : $got['error'];
};
$out = array();
PHP
	. "\n" . $scenario . "\necho json_encode(\$out);");
}

function test_workspace_made_undo_untouched()
{
	pg_assert_same(array('task binned', 'note gone, by 4', 'calendar_event delete'), workspace_made_undo_test_run('$out = array($undo("task"), $undo("note"), $undo("calendar_event"));'));
}

function test_workspace_made_undo_says_who()
{
	$by = 'Not undone: Ayse worked on this since.';

	pg_assert_same(array_fill(0, 9, $by), workspace_made_undo_test_run(<<<'PHP'
foreach (array(
	"INSERT INTO ws_task_notes (task_id, sender_kind, sender_id, created_at) VALUES (7, 'user', 5, 1100)" => 'ws_task_notes',
	"INSERT INTO ws_task_time VALUES (7, 5, 1100)" => 'ws_task_time',
	"INSERT INTO ws_task_checks VALUES (7, 5, 1100)" => 'ws_task_checks',
	"INSERT INTO ws_task_assignees VALUES (7, 5, 1100)" => 'ws_task_assignees',
	"INSERT INTO ws_task_links VALUES (8, 7, 5, 1100)" => 'ws_task_links',
) as $sql => $table) {
	$pdo->exec($sql);
	$out[] = $undo('task');
	$pdo->exec('DELETE FROM ' . $table);
}
$pdo->exec("INSERT INTO ws_messages (id, parent_id, kind, sender_id, created_at) VALUES (2, 1, 'message', 5, 1100)");
$out[] = $undo('task');
$pdo->exec("DELETE FROM ws_messages WHERE id = 2");
$pdo->exec("UPDATE ws_tasks SET completed_by = 5, completed_at = 1100");
$out[] = $undo('task');
$pdo->exec("UPDATE ws_notes SET updated_by = 5, updated_at = 1100");
$out[] = $undo('note');
$pdo->exec("UPDATE calendar_events SET last_modified_user_id = 5, last_modified_timestamp = 1003");
$out[] = $undo('calendar_event');
PHP
	));
}

// Handed to an assistant or made a repeating task: the task's own fields say
// nothing of either, and the assistant lost the task it worked on.
function test_workspace_made_undo_handed_over_or_repeating()
{
	$by = 'Not undone: Ayse worked on this since.';

	pg_assert_same(array($by, 'task binned', $by, 'task binned'), workspace_made_undo_test_run(<<<'PHP'
$pdo->exec("UPDATE ws_tasks SET delegate = 'app:3', delegated_by = 5, delegated_at = 1100");
$out[] = $undo('task');
$pdo->exec("UPDATE ws_tasks SET delegate = '', delegated_by = 0, delegated_at = 0");
$out[] = $undo('task');
$pdo->exec("INSERT INTO ws_task_recurrences VALUES (4, 5, 1100); UPDATE ws_tasks SET recurrence_id = 4");
$out[] = $undo('task');
$pdo->exec("UPDATE ws_task_recurrences SET created_by = " . PG_SITE_KEEPER_ID);
$out[] = $undo('task');
PHP
	));
}

// Work whose person is not known, or has no account any more, stands too.
function test_workspace_made_undo_no_name()
{
	$changed = 'The record changed after this change, so it cannot be undone.';

	pg_assert_same(array($changed, $changed, 'Not undone: somebody worked on this since.', 'Not undone: somebody has reserved a place at this event since.', 'The record is gone.'), workspace_made_undo_test_run(<<<'PHP'
$pdo->exec("UPDATE ws_tasks SET title = 'Counted'");
$out[] = $undo('task');
$pdo->exec("UPDATE ws_tasks SET title = 'Count', channel_id = 3");
$out[] = $undo('task');
$pdo->exec("UPDATE ws_tasks SET channel_id = 2, completed_by = 88, completed_at = 1100");
$out[] = $undo('task');
$orders = array(12);
$out[] = $undo('calendar_event');
$pdo->exec("UPDATE ws_tasks SET deleted_at = 1200");
$out[] = $undo('task');
PHP
	));
}

function test_workspace_made_undo_own_run_and_notes()
{
	pg_assert_same(array('task binned', 'own', 'note gone, by 4'), workspace_made_undo_test_run(<<<'PHP'
// The run of person 5 made the task and wrote a note on it a minute later.
$pdo->exec("INSERT INTO ws_task_notes (task_id, sender_kind, sender_id, created_at) VALUES (7, 'user', 5, 1060);
INSERT INTO ws_ai_changes VALUES (9, 7, 'task_note', 'applied', 'assist', 1060)");
$out[] = $undo('task', array('requested_by' => 5));
$pdo->exec("UPDATE ws_notes SET owner_channel_id = 0, user_id = 5, updated_by = 5");
$out[] = $undo('note', array('requested_by' => 5));
$pdo->exec("UPDATE ws_notes SET user_id = 4, updated_by = 4");
$out[] = $undo('note', array('requested_by' => 4));
PHP
	));
}

// The maker's rule of a task stands for everybody but an Undo.
function test_workspace_made_undo_task_bin()
{
	$text = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php');

	pg_assert_same(1, substr_count($text, 'if (!$undo && !ws_task_delete_allowed('));
	pg_assert_same(1, substr_count($text, 'if (!ws_task_delete_allowed('), 'a restore asks the maker or the manager');
	pg_assert_contains('ws_task_delete_check($viewer, $task, $undo)', $text);
}

function test_workspace_made_undo_keeper_room()
{
	pg_assert_same(2, ws_keeper_room(array('id' => PG_SITE_KEEPER_ID, 'report_channel' => 2)));
	pg_assert_same(0, ws_keeper_room(array('id' => PG_SITE_KEEPER_ID)));
	pg_assert_same(0, ws_keeper_room(array('id' => 5, 'report_channel' => 2)), 'a person\'s note is their own');
	pg_assert_same(array(), ws_keeper_room_said(array('areas' => array('workspace' => 'read', 'records' => 'apply'))));
	pg_assert_same(2, count(ws_keeper_room_said(array('areas' => array('workspace' => 'apply')))));
	pg_assert_same(2, count(ws_keeper_room_said(array('areas' => array('workspace' => 'propose')))));
	pg_assert_contains('ws_keeper_room_said($duty)', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php'));
}

function test_workspace_made_undo_keeper_calendars()
{
	$new = workspace_made_undo_test_row('calendar_event', array('name' => 'Count', 'calendar_ids' => array(3, '4')));
	pg_assert_same(array(3, 4), ws_keeper_event_calendars($new));
	pg_assert_same(array(), ws_keeper_event_calendars(workspace_made_undo_test_row('task', array('calendar_ids' => array(3)))));

	$update = array('action' => 'update') + workspace_made_undo_test_row('calendar_event', array('name' => 'Count'));
	pg_assert_same(array(), ws_keeper_event_calendars($update), 'its name alone');
	pg_assert_same(array(), ws_keeper_event_calendars(array('fields' => '[{"name":"published","from":true,"to":false}]') + $update), 'taken off the site');

	$views = array(array('page_folder' => 1, 'calendars' => array(3)), array('page_folder' => 2, 'calendars' => array(5)));
	$access = array(1 => 'public', 2 => 'private', 6 => 'membership');
	pg_assert_true(ws_keeper_calendars_seen($views, array(3, 4), $access));
	pg_assert_true(!ws_keeper_calendars_seen($views, array(4), $access), 'no page shows it');
	pg_assert_true(!ws_keeper_calendars_seen($views, array(5), $access), 'a page only its own people open');
	pg_assert_true(ws_keeper_calendars_seen(array(array('page_folder' => 6, 'calendars' => null)), array(4), $access), 'a widget that shows every calendar, to members');
	pg_assert_true(!ws_keeper_calendars_seen(array(), array(3), $access));

	pg_assert_true(ws_keeper_why_said('calendar') !== '');
}

// A note just written has no title on its item: its row says the change's.
function test_workspace_made_undo_card_row()
{
	$change = workspace_made_undo_test_row('note', array('title' => 'Count'));
	$entry = array('record_label' => 'Count', 'action' => 'create', 'by_agent' => true, 'can_undo' => true, 'undo_asks' => 'For good?', 'fields' => array());
	$row = ws_assist_card_row('done', '', 'note', 7, $change, $entry, array(), true, '');

	pg_assert_same(array('Count', array('undo'), 'For good?'), array($row['title'], $row['buttons'], $row['undo_asks']));
	pg_assert_same('Named', ws_assist_card_row('done', 'Named', 'note', 7, $change, $entry, array(), true, '')['title']);
}
