<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace lines a list reads together
 * (includes/workspace/rows_ahead.php, pg_notification_rows_ahead()): the bell,
 * its count and the Workspace inbox show each person the same lines whether a
 * line is asked on its own or among others, and what the asking costs does
 * not grow with the lines. The access functions themselves run, on an SQLite
 * database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $scenario in a process of its own over an SQLite database with the
 * product's access functions.
 *
 * People: 1 and 2 are in the team, 3 is an administrator, 4 is in the team
 * with the board's right, 5 leads department 6, 8 is a guest outside the
 * team. Everything is written by 2.
 *
 * @param string $scenario
 * @return array|null null without SQLite
 */
function bell_lines_ahead_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		'workspace/access.php'         => array('ws_person_key', 'ws_can_read_channel', 'ws_viewer_answers_others', 'ws_channel', 'ws_channel_rows_held', 'ws_rows_ahead_store', 'ws_row_ahead', 'ws_channels_by_ids', 'ws_channels_hold', 'ws_channel_membership', 'ws_channel_membership_rows', 'ws_can_see_task', 'ws_task_assignee_ids'),
		'workspace/frame.php'          => array('ws_thread', 'ws_thread_rows', 'ws_thread_row_key', 'ws_thread_parent_channel', 'ws_channel_is_thread'),
		'workspace/notice_places.php'  => array('ws_notice_thread_joinable', 'ws_notice_thread_join_line', 'ws_notice_parent_is_row', 'ws_notice_thread_is_place'),
		'workspace/tasks.php'          => array('ws_task', 'ws_task_assignees_map'),
		'workspace/messages.php'       => array('ws_message'),
		'workspace/notes.php'          => array('ws_note', 'ws_note_access', 'ws_note_access_of', 'ws_note_shares_map', 'ws_note_channel_of', 'ws_notes_ahead'),
		'workspace/personal_plans.php' => array('ws_personal_plan', 'ws_personal_plan_can_see', 'ws_personal_plan_people_ids', 'ws_personal_plans_ahead'),
		'workspace/notify.php'         => array('ws_inbox_row_visible', 'ws_inbox_kind_outlives_reach', 'ws_inbox_event_there', 'ws_inbox_visible_rows', 'ws_inbox_row', 'ws_bell_reader', 'ws_bell_viewer', 'ws_bell_lines_ahead'),
		'notifications.php'            => array('pg_notification_ws_line_open', 'pg_notification_ws_lines_ahead', 'pg_notification_rows_ahead'),
	) as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	// The module and the sign-in code stand in the world below.
	$sources = preg_replace('/^\s*(require|include)_once\(.*$/m', '', $sources);
	$sources = str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS["affected"]', $sources);

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/site_keeper_number.php';
define('WORKSPACE_ENABLED', 1);
define('PG_NOTIFICATION_AHEAD', 500);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;
$queries = 0;
$synced = array();
class db { public static $con = null; }
function db($sql) { $GLOBALS['queries']++; $result = $GLOBALS['pdo']->query($sql); $GLOBALS['affected'] = $result->rowCount(); return $result; }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function pg_load_user_row($id) { return db_item("SELECT * FROM user WHERE id = " . (int) $id); }
function ws_ready() { return true; }
function ws_viewer($user) { return array('id' => (int) $user['id'], 'role' => (int) $user['role'], 'member' => (bool) $user['member'], 'board' => (bool) $user['board']); }
function ws_rights_for_id($id) { return array('id' => 0, 'role' => 3, 'member' => false, 'board' => false); }
function ws_threads_ready() { return true; }
function ws_notes_ready() { return true; }
function ws_personal_plans_ready() { return true; }
function ws_calls_on() { return !empty($GLOBALS['calls']); }
function ws_team_ids() { return array(1, 2, 3, 4, 5); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_direct_can_read($rights, $channel) { return (bool) ws_channel_membership($channel['id'], $rights['id']); }
function ws_talk_can_read($rights, $channel) { return ((int) $channel['created_by'] === (int) $rights['id']) && ws_channel_membership($channel['id'], $rights['id']); }
function ws_audit_open($id) { return false; }
function ws_task_live_sql() { return 'deleted_at = 0'; }
function ws_lead_task_departments($id) { return ($id === 5) ? array(6) : array(); }
function ws_bell_sync_read($id) { $GLOBALS['synced'][] = $id; }
$pdo->exec("CREATE TABLE user (id INT, role INT, member INT, board INT DEFAULT 0);
INSERT INTO user VALUES (1, 3, 1, 0), (2, 3, 1, 0), (3, 0, 1, 1), (4, 3, 1, 1), (5, 3, 1, 0), (8, 3, 0, 0);
CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, kind TEXT, created_by INT DEFAULT 2, archived_at INT DEFAULT 0);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
CREATE TABLE ws_threads (channel_id INT, parent_channel_id INT);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, deleted_at INT DEFAULT 0);
CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, creator_id INT DEFAULT 2, channel_id INT DEFAULT 0, department_id INT DEFAULT 0, deleted_at INT DEFAULT 0);
CREATE TABLE ws_task_assignees (task_id INT, user_id INT, assigned_at INT DEFAULT 0);
CREATE TABLE ws_notes (id INTEGER PRIMARY KEY, user_id INT DEFAULT 2, owner_channel_id INT DEFAULT 0);
CREATE TABLE ws_note_shares (id INTEGER PRIMARY KEY, note_id INT, user_id INT DEFAULT 0, channel_id INT DEFAULT 0, can_edit INT DEFAULT 0);
CREATE TABLE ws_personal_plans (id INTEGER PRIMARY KEY, user_id INT DEFAULT 2, visibility TEXT DEFAULT 'me');
CREATE TABLE ws_personal_plan_people (plan_id INT, user_id INT);
CREATE TABLE ws_events (id INTEGER PRIMARY KEY, title TEXT DEFAULT '');
CREATE TABLE ws_inbox (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, kind TEXT, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, task_id INT DEFAULT 0, event_id INT DEFAULT 0, plan_id INT DEFAULT 0, note_id INT DEFAULT 0, read_at INT DEFAULT 0);");
function put($table, $values) { $GLOBALS['pdo']->exec("INSERT INTO $table (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", $values) . "')"); return (int) $GLOBALS['pdo']->lastInsertId(); }
function channel($kind, $people, $more = array()) { $id = put('ws_channels', array('kind' => $kind) + $more); foreach ($people as $person) { put('ws_channel_members', array('channel_id' => $id, 'user_id' => $person)); } return $id; }
function talk_in($parent, $people, $more = array()) { $id = channel('thread', $people, $more); put('ws_threads', array('channel_id' => $id, 'parent_channel_id' => $parent)); return $id; }
function task($more, $person = 0) { $id = put('ws_tasks', $more); if ($person) { put('ws_task_assignees', array('task_id' => $id, 'user_id' => $person)); } return $id; }
function note($more, $share = array()) { $id = put('ws_notes', $more + array('user_id' => 2)); if ($share) { put('ws_note_shares', array('note_id' => $id) + $share); } return $id; }
function plan($visibility, $people = array()) { $id = put('ws_personal_plans', array('visibility' => $visibility)); foreach ($people as $person) { put('ws_personal_plan_people', array('plan_id' => $id, 'user_id' => $person)); } return $id; }
function bell($user, $kind, $values) { $id = put('ws_inbox', array('user_id' => $user, 'kind' => $kind) + $values); return array('id' => $id, 'action' => 'workspace', 'target_user_id' => $user, 'reference_id' => $id); }
// One line of each kind and state for person $me: name => the bell's row.
function lines($me)
{
	$open = channel('public', array(2)); $mine = channel('private', array(2, $me)); $left = channel('private', array(2)); $gone = 99999;
	$in = function ($channel, $deleted = 0, $kind = 'mention') use ($me) { return bell($me, $kind, array('channel_id' => $channel, 'message_id' => put('ws_messages', array('channel_id' => $channel, 'deleted_at' => $deleted)))); };
	$on = function ($task, $kind = 'assigned') use ($me) { return bell($me, $kind, array('task_id' => $task)); };
	$of = function ($note, $kind = 'note_shared') use ($me) { return bell($me, $kind, array('note_id' => $note)); };
	$at = function ($plan) use ($me) { return bell($me, 'plan_reminder', array('plan_id' => $plan)); };
	$lost = bell($me, 'mention', array('channel_id' => $left)); $GLOBALS['pdo']->exec("DELETE FROM ws_inbox WHERE id = " . $lost['id']);
	return array(
		'public' => $in($open), 'private' => $in($mine), 'channel left' => $in($left), 'channel gone' => $in($gone),
		'deleted message' => $in($mine, 5), 'held mail' => $in($mine, 5, 'mail_held'), 'no message' => bell($me, 'mention', array('channel_id' => $mine, 'message_id' => 99999)),
		'removed' => $in($left, 0, 'removed'), 'removed, gone' => bell($me, 'removed', array('channel_id' => $gone)),
		'discussion' => $in(talk_in($mine, array($me))), 'discussion to join' => $in(talk_in($open, array(2))), 'discussion of a channel left' => $in(talk_in($left, array($me))),
		'archived discussion' => $in(talk_in($open, array(2), array('archived_at' => 5))), 'discussion of a gone channel' => $in(talk_in($gone, array($me))), 'discussion of none' => $in(channel('thread', array($me))),
		'direct' => $in(channel('direct', array(2, $me))), 'direct of others' => $in(channel('direct', array(2, 9))), 'assistant' => $in(channel('assistant', array($me), array('created_by' => $me))), 'mailbox' => $in(channel('mailbox', array($me))), 'mailbox left' => $in(channel('mailbox', array(2))), 'guest room' => $in(channel('guest', array($me))),
		'task given' => $on(task(array('channel_id' => $left), $me)), 'task handed on' => $on(task(array('channel_id' => $left), 2)), 'task of a channel' => $on(task(array('channel_id' => $mine), 2)), 'own task' => $on(task(array('creator_id' => $me)), 'completed'),
		'task of no channel' => $on(task(array('channel_id' => 0), 2)), 'task of a department' => $on(task(array('department_id' => 6), 2)), 'binned task' => $on(task(array('creator_id' => $me, 'deleted_at' => 5), $me)), 'no task' => $on(99999),
		'private note' => $of(note(array())), 'own note' => $of(note(array('user_id' => $me))), 'shared note' => $of(note(array(), array('user_id' => $me))), 'note in a channel' => $of(note(array(), array('channel_id' => $mine, 'can_edit' => 1)), 'note_updated'),
		'note in a channel left' => $of(note(array(), array('channel_id' => $left))), 'channel note' => $of(note(array('owner_channel_id' => $mine)), 'note_group_added'), 'channel note left' => $of(note(array('owner_channel_id' => $left, 'user_id' => $me)), 'note_answer'), 'no note' => $of(99999, 'note_answer_ai'),
		'own plan' => $at(put('ws_personal_plans', array('user_id' => $me))), 'plan of another' => $at(plan('me')), 'team plan' => $at(plan('team')), 'plan for me' => $at(plan('people', array($me))), 'plan for others' => $at(plan('people', array(9))), 'no plan' => $at(0),
		'meeting' => bell($me, 'meeting_soon', array('event_id' => put('ws_events', array('title' => 'Meet')))), 'meeting gone' => bell($me, 'meeting_soon', array('event_id' => 99999)),
		'call' => $in($mine, 0, 'call'), 'flow' => bell($me, 'flow_finished', array()), 'line gone' => $lost,
	);
}
// Which of these rows the bell shows, asked in a list as the bell asks them.
function shown($rows, $me)
{
	$out = array();
	foreach (pg_notification_rows_ahead(array_values($rows), $me) as $row) { $out[] = pg_notification_ws_line_open($me, $row['reference_id']); }
	return array_combine(array_keys($rows), $out);
}
PHP;

	$result = pg_test_php_run($world . "\neval(" . var_export($sources, true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');\n" . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

// Each line on its own, then the same lines in a list and in the inbox: the
// same answer for everybody.
function test_bell_lines_ahead_answer_as_each_line_alone()
{
	$run = bell_lines_ahead_run(<<<'PHP'
$out = array();
foreach (array(1, 3, 4, 5, 8) as $me) {
	$rows = lines($me);
	$viewer = ws_bell_viewer($me);
	$alone = array(); $inbox = array(); $ids = array();
	foreach ($rows as $name => $row) {
		$line = ws_inbox_row($row['reference_id'], $me);
		$alone[$name] = !$line || (bool) ws_inbox_row_visible($viewer, $line);
		$ids[$row['reference_id']] = $name;
		$inbox[$name] = !$line;
	}
	// The memberships asked above are kept a request long: forgotten here.
	$GLOBALS['ws_membership_generation'] = $me * 10;
	$bell = shown($rows, $me);
	$GLOBALS['ws_membership_generation'] = $me * 10 + 1;
	foreach (ws_inbox_visible_rows($viewer, db_items("SELECT * FROM ws_inbox WHERE user_id = $me")) as $line) { $inbox[$ids[$line['id']]] = true; }
	$read = array_map('intval', db_values("SELECT id FROM ws_inbox WHERE user_id = $me AND read_at > 0"));
	$out[$me] = array('alone' => $alone, 'bell' => $bell, 'inbox' => $inbox, 'read' => array_values(array_intersect_key($ids, array_flip($read))), 'left' => count(ws_rows_ahead_store()) + count(ws_channel_rows_held()));
}
$rows = lines(1);
$out['other'] = pg_notification_ws_line_open(3, $rows['private']['reference_id']);
$out['theirs'] = ws_inbox_row($rows['private']['reference_id'], 3);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array(1, 3, 4, 5, 8) as $me) {
		pg_assert_same(48, count($run[$me]['alone']), 'every line was asked of ' . $me);
		pg_assert_same($run[$me]['alone'], $run[$me]['bell'], 'the bell of ' . $me);
		pg_assert_same($run[$me]['alone'], $run[$me]['inbox'], 'the inbox of ' . $me);
		pg_assert_same(array_keys(array_filter($run[$me]['alone'], function ($open) { return !$open; })), $run[$me]['read'], 'what ' . $me . ' may not see is read, and nothing else');
		pg_assert_same(0, $run[$me]['left'], 'nothing read ahead is kept');
	}

	$hidden = array_keys(array_filter($run[1]['bell'], function ($open) { return !$open; }));

	pg_assert_same(array(
		'channel left', 'channel gone', 'deleted message', 'no message', 'removed, gone', 'discussion to join', 'discussion of a channel left', 'archived discussion',
		'discussion of a gone channel', 'discussion of none', 'direct of others', 'mailbox left', 'task handed on', 'task of no channel', 'task of a department', 'binned task',
		'no task', 'private note', 'note in a channel left', 'channel note left', 'no note', 'plan of another', 'plan for others', 'no plan', 'meeting gone', 'call',
	), $hidden, 'what a person of the team with no more rights is not shown');
	pg_assert_true($run[3]['bell']['discussion to join'], 'an administrator may join it');
	pg_assert_false($run[3]['bell']['channel left'], 'but reads no private channel they are not in');
	pg_assert_true($run[4]['bell']['task of no channel'], 'the board\'s right');
	pg_assert_true($run[5]['bell']['task of a department'], 'the department\'s lead');
	pg_assert_same(array('line gone'), array_keys(array_filter($run[8]['bell'])), 'outside the team nothing is shown but the kept title of a line that is gone');
	pg_assert_true($run['other'], 'somebody else\'s line is not read for this person: the row reads as one whose line is gone');
	pg_assert_same(null, $run['theirs']);
}

// What the bell asks every 20 seconds.
function test_bell_lines_ahead_cost_does_not_grow_with_the_lines()
{
	$run = bell_lines_ahead_run(<<<'PHP'
$cost = function ($me, $each) {
	$rows = array();
	for ($i = 0; $i < $each; $i++) { foreach (lines($me) as $row) { $rows[] = $row; } }
	$GLOBALS['queries'] = 0;
	$shown = count(array_filter(shown($rows, $me)));
	$bell = $GLOBALS['queries'];
	$lines = db_items("SELECT * FROM ws_inbox WHERE user_id = $me LIMIT 200");
	$GLOBALS['queries'] = 0;
	$GLOBALS['ws_membership_generation'] = $me;
	ws_inbox_visible_rows(ws_bell_viewer($me), $lines);
	return array($bell, $shown, $GLOBALS['queries']);
};
echo json_encode(array($cost(1, 1), $cost(4, 10)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same($run[0][0], $run[1][0], 'the bell: as many queries for 480 lines as for 48');
	pg_assert_true($run[1][0] <= 16, 'and few: ' . $run[1][0]);
	pg_assert_same($run[0][2], $run[1][2], 'the inbox: as many for 200 lines as for 48');
	pg_assert_true($run[1][1] > $run[0][1], 'the lines were asked');
}

// A caller that goes on to write reads each row as it is then.
function test_bell_lines_ahead_forgets_before_the_next_work()
{
	$run = bell_lines_ahead_run(<<<'PHP'
$rows = lines(1);
$task = (int) db_value("SELECT task_id FROM ws_inbox WHERE id = " . $rows['own task']['reference_id']);
$out = array();
foreach (pg_notification_rows_ahead(array_values($rows), 1) as $row) { $during = ws_row_ahead('task', $task); break; }
$out['during'] = is_array($during);
unset($row);
$out['after'] = ws_row_ahead('task', $task);
db("UPDATE ws_tasks SET channel_id = 77 WHERE id = $task");
$out['read again'] = (int) ws_task($task)['channel_id'];
// Inside a list already read ahead the inner reader forgets nothing.
$lines = db_items("SELECT * FROM ws_inbox WHERE user_id = 1");
$outer = ws_inbox_rows_ahead(ws_bell_viewer(1), $lines);
ws_inbox_visible_rows(ws_bell_viewer(1), $lines);
$out['outer'] = array($outer, is_array(ws_row_ahead('task', $task)));
ws_rows_ahead_forget();
$out['other rows'] = iterator_to_array(pg_notification_rows_ahead(array(array('id' => 1, 'action' => 'new_order'), array('id' => 2, 'action' => 'workspace', 'target_user_id' => 2, 'reference_id' => 1)), 1), false);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true($run['during'], 'read ahead while the list is walked');
	pg_assert_false($run['after'], 'forgotten when the walk is broken off');
	pg_assert_same(77, $run['read again']);
	pg_assert_same(array(true, true), $run['outer']);
	pg_assert_same(array(1, 2), array_column($run['other rows'], 'id'), 'every row is given, in its order');
}

// Every list that asks the bell's ladder of many rows walks them read ahead.
function test_bell_lines_ahead_every_list_uses_it()
{
	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

	pg_assert_contains("pg_notification_rows_ahead(pg_notification_unread_rows(\$user['id']), \$user['id'])", $panel, 'the count');
	pg_assert_contains("pg_notification_rows_ahead(\$notifications, \$user['id'], true)", $panel, 'the list');
	pg_assert_contains('pg_notification_rows_ahead(pg_notification_unread_rows((int) $user_id), (int) $user_id)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/push.php'), 'the badge of a device');
	pg_assert_contains('pg_notification_rows_ahead($rows, $user_id, true)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/account.php'), 'GET /notifications');
}
