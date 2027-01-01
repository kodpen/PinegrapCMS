<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the numbers of the Workspace that say something waits, each from
 * the shortest list of steps that left one standing with nothing to open, or
 * rang somebody twice. The product's own functions run on an SQLite world.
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
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs a scenario with the named functions of the product beside a small
 * world: person 1 writes, 2 and 3 are in the team, channel 7 holds 1 and 2,
 * channel 8 holds 1 alone.
 *
 * @param array  $files    file under includes/ => the functions taken from it
 * @param string $scenario PHP that prints JSON
 * @return array|null null where SQLite or a second PHP is missing
 */
function workspace_unread_steps_run($files, $scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach ($files as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	$sources = preg_replace('/^\s*(require|include)_once\(.*$/m', '', $sources);
	$sources = str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS["affected"]', $sources);

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WORKSPACE_ENABLED', 1);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;
$told = array();
class db { public static $con = null; }
function db($sql) { $sql = str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql); $r = $GLOBALS['pdo']->query($sql); $GLOBALS['affected'] = $r->rowCount(); return $r; }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text, $name = '') {}
function ws_ready() { return true; }
function ws_team_ids() { return array(1, 2, 3); }
function ws_is_team_member($id) { return in_array((int) $id, ws_team_ids(), true); }
function ws_person_name($id) { return 'person ' . $id; }
function ws_rights_for_id($id) { return array('id' => (int) $id, 'role' => 3, 'member' => true); }
function ws_channel($id) { return db_item('SELECT * FROM ws_channels WHERE id = ' . (int) $id); }
function ws_channel_membership($channel_id, $user_id) { return db_item('SELECT * FROM ws_channel_members WHERE channel_id = ' . (int) $channel_id . ' AND user_id = ' . (int) $user_id); }
function ws_can_read_channel($rights, $channel) { return is_array($channel) && (bool) ws_channel_membership($channel['id'], $rights['id']); }
function ws_notice_thread_joinable($rights, $channel) { return false; }
function ws_channel_membership_forget() {}
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, name TEXT DEFAULT '', kind TEXT DEFAULT 'private', last_message_id INT DEFAULT 0);
INSERT INTO ws_channels (id, last_message_id) VALUES (7, 40), (8, 50);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT, role TEXT, last_read_id INT DEFAULT 0, joined_at INT DEFAULT 0, notify TEXT DEFAULT 'all', PRIMARY KEY (channel_id, user_id));
INSERT INTO ws_channel_members (channel_id, user_id) VALUES (7, 1), (7, 2), (8, 1);
CREATE TABLE ws_inbox (id INTEGER PRIMARY KEY, user_id INT, kind TEXT, channel_id INT DEFAULT 0, message_id INT DEFAULT 0, task_id INT DEFAULT 0, read_at INT DEFAULT 0);
CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, target_user_id INT, reference_id INT);
CREATE TABLE notification_reads (notification_id INT, user_id INT, timestamp INT, PRIMARY KEY (notification_id, user_id));");
function unread() { return array_map('intval', db_values('SELECT id FROM ws_inbox WHERE read_at = 0 ORDER BY id')); }
PHP;

	return pg_test_php_run($world . "\neval(" . var_export($sources, true) . ");\n" . $scenario);
}

// Given a task, then taken off it before they looked: "gave you a task" stood
// on My Tasks and in the menu for good, as no list shows the task to them.
function test_workspace_unread_a_task_out_of_reach_leaves_no_number()
{
	$run = workspace_unread_steps_run(array('workspace/notify.php' => array('ws_inbox_task_reach_lost')), <<<'PHP'
function ws_task($id) { return ($id === 5) ? array('id' => 5, 'creator_id' => 1) : null; }
function ws_task_assignee_ids($id) { return array(3); }
function ws_can_see_task($rights, $task, $assignees) { return ($rights['id'] === 1) || in_array($rights['id'], $assignees, true); }
function ws_bell_sync_read($id) { $GLOBALS['told'][] = (int) $id; }
db("INSERT INTO ws_inbox (id, user_id, kind, task_id) VALUES (1, 2, 'assigned', 5), (2, 2, 'note', 5), (3, 3, 'assigned', 5), (4, 1, 'task_note', 5), (5, 2, 'assigned', 6)");
ws_inbox_task_reach_lost(5);
echo json_encode(array('unread' => unread(), 'bell' => $told));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(3, 4, 5), $run['unread'] ?? $run, 'whoever still sees the task, and another task, keep theirs');
	pg_assert_same(array(2), $run['bell'], 'the bell follows');

	// Where somebody can lose sight of a task.
	$tasks = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
	pg_assert_contains("    if (!empty(\$removed)) {\n        ws_inbox_task_reach_lost(\$task_id);", $tasks, 'taken off it');
	$update = substr($tasks, (int) strpos($tasks, "\nfunction ws_task_update("));
	$written = strpos($update, 'db("UPDATE ws_tasks SET " . implode');
	pg_assert_true($written < strpos($update, 'ws_inbox_task_reach_lost($task[\'id\'])'), 'its channel or department changed, once written');
}

// "Mark as unread" on a bell row: the Workspace's line stayed read, so no row
// of the list counted it, and the next line read there read the bell's again.
function test_workspace_unread_marked_in_the_bell_stays_unread()
{
	$run = workspace_unread_steps_run(array('notifications.php' => array('pg_notification_mark_unread')), <<<'PHP'
function pg_notification_reads_available() { return true; }
function pg_notification_targets_available() { return true; }
db("INSERT INTO ws_inbox (id, user_id, kind, read_at) VALUES (1, 2, 'mention', 9), (2, 2, 'mention', 9), (3, 3, 'mention', 9)");
db("INSERT INTO notifications (id, action, target_user_id, reference_id) VALUES (11, 'workspace', 2, 1), (12, 'workspace', 3, 3), (13, 'order', 0, 2)");
db("INSERT INTO notification_reads VALUES (11, 2, 9), (12, 3, 9), (13, 2, 9)");
pg_notification_mark_unread(11, 2);
$one = unread();
pg_notification_mark_unread(12, 2);
pg_notification_mark_unread(13, 2);
echo json_encode(array('one' => $one, 'unread' => unread(), 'reads' => db_values('SELECT notification_id FROM notification_reads')));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1), $run['one'] ?? $run);
	pg_assert_same(array(1), $run['unread'], 'not another person\'s line, nor one that only shares a number');
	pg_assert_same(array('12'), array_map('strval', $run['reads']));
}

// "Mark all as read" in the bell: lines about what is out of reach went on
// counting, and the answer named no Workspace count, so the menu kept its
// number until a reload.
function test_workspace_unread_mark_all_leaves_nothing_behind()
{
	$run = workspace_unread_steps_run(array('notifications.php' => array('pg_notification_mark_rest_read')), <<<'PHP'
function pg_notification_targets_available() { return true; }
function ws_viewer($user) { return array('id' => (int) $user['id'], 'member' => true); }
function ws_inbox_visible_rows($viewer, $rows) { $GLOBALS['told'][] = array($viewer['id'], array_map('intval', array_column($rows, 'id'))); return array(); }
pg_notification_mark_rest_read(array('id' => 2));
db("INSERT INTO ws_inbox (id, user_id, kind, read_at) VALUES (1, 2, 'mention', 9), (2, 2, 'assigned', 0), (3, 3, 'mention', 0)");
pg_notification_mark_rest_read(array('id' => 2));
echo json_encode($told);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array(2, array(2))), $run, 'the person\'s own lines left, and nothing asked when none is');
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');
	$all = substr($source, (int) strpos($source, "if (\$do_action === 'mark_all_read')"));
	$all = substr($all, 0, (int) strpos($all, "\n    }\n"));
	pg_assert_true(strpos($all, 'pg_notification_mark_read(') < strpos($all, 'pg_notification_mark_rest_read($user)'), 'after the rows the bell shows');
	pg_assert_contains("'notices' => pg_notification_notice_count(", $all);
	pg_assert_contains("'menu_notices' => pg_notification_menu_count(", $all);
}

// Left a discussion and joined it again: every line of it was unread.
function test_workspace_unread_joining_a_discussion_brings_no_old_number()
{
	$run = workspace_unread_steps_run(array('workspace/threads.php' => array('ws_thread_join')), <<<'PHP'
function ws_thread_can_join($viewer, $channel) { return true; }
function ws_inbox_reach_regained($channel, $ids) {}
function ws_message_system($id, $text) {}
function ws_thread($id) { return null; }
ws_thread_join(array('id' => 2), ws_channel(8));
$first = ws_channel_membership(8, 2)['last_read_id'];
db('UPDATE ws_channels SET last_message_id = 60 WHERE id = 8');
ws_thread_join(array('id' => 2), ws_channel(8));
echo json_encode(array((int) $first, (int) ws_channel_membership(8, 2)['last_read_id']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(50, 50), $run, 'read up to the newest line then; joining twice moves nothing');
	}
}

// Asked for an approval, out of the channel when it was decided: the line was
// written for them, shown nowhere and counted by the inbox for good.
function test_workspace_unread_nobody_is_told_of_a_channel_out_of_reach()
{
	$run = workspace_unread_steps_run(array('workspace/notify.php' => array('ws_notify_reader')), <<<'PHP'
function ws_notify($user_id, $kind, $data) { $GLOBALS['told'][] = array($user_id, $kind, $data['channel_id']); return 5; }
$out = array();
foreach (array(array(2, 7), array(2, 8), array(2, 99), array(2, 0)) as $of) { $out[] = ws_notify_reader($of[0], 'approval_decided', array('channel_id' => $of[1])); }
echo json_encode(array('ids' => $out, 'told' => $told));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(5, 0, 0, 0), $run['ids'] ?? $run, 'their channel, one they left, one that is gone, none');
		pg_assert_same(array(array(2, 'approval_decided', 7)), $run['told']);
	}

	// The writers whose person may have left since.
	foreach (array(
		'workspace/approvals.php'         => 'approval_decided',
		'workspace/approval_guests.php'   => 'approval_answered',
		'workspace/gone_work.php'         => 'approval_answered',
		'workspace/canvas_ai.php'         => 'canvas_edited',
		'workspace/api_canvas.php'        => 'canvas_edited',
		'workspace/api_canvas_starts.php' => 'canvas_edited',
		'workspace/mcp_agent.php'         => 'agent_answer',
		'workspace/mail_send.php'         => 'mail_unsent',
		'workspace/mail_missed.php'       => 'mail_unsent',
		'workspace/mail_later.php'        => 'mail_held',
		'fn/whatsapp_reply.php'           => 'mail_unsent',
	) as $file => $kind) {
		pg_assert_same(0, preg_match("/ws_notify\([^\n]*'" . $kind . "'/", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file)), $file);
	}
}

// A scheduled message not posted because its writer left the channel: the
// line named that channel, so the bell hid it and they never heard.
function test_workspace_unread_a_message_not_posted_is_told_to_who_left()
{
	$run = workspace_unread_steps_run(array('workspace/scheduled_messages.php' => array('ws_scheduled_message_failed')), <<<'PHP'
function ws_scheduled_message_channel($row) { return ws_channel($row['channel_id']); }
function ws_notify($user_id, $kind, $data) { $GLOBALS['told'][] = array($user_id, $data['channel_id']); return 5; }
db('CREATE TABLE ws_scheduled_actions (id INT, status TEXT, running_at INT, last_run_at INT, run_count INT)');
db("INSERT INTO ws_scheduled_actions VALUES (1, 'active', 3, 0, 0), (2, 'active', 3, 0, 0)");
ws_scheduled_message_failed(array('id' => 1, 'running_at' => 3, 'created_by' => 2, 'channel_id' => 7), 'no');
ws_scheduled_message_failed(array('id' => 2, 'running_at' => 3, 'created_by' => 2, 'channel_id' => 8), 'no');
echo json_encode($told);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array(2, 7), array(2, 0)), $run, 'a channel they read is named, another is not');
	}
}

// Named in a message and told, then the writer adds @everyone or their
// department: the same message rang them a second time.
function test_workspace_unread_an_edit_rings_nobody_twice()
{
	$run = workspace_unread_steps_run(array('workspace/messages.php' => array('ws_message_mentions_told', 'ws_message_notify_mentions', 'ws_mention_line_due')), <<<'PHP'
function ws_department_member_ids($id) { return array(2, 3); }
function ws_notify($user_id, $kind, $data) { $GLOBALS['told'][] = (int) $user_id; return 5; }
db("INSERT INTO ws_channel_members (channel_id, user_id) VALUES (7, 3)");
db("INSERT INTO ws_inbox (id, user_id, kind, message_id, read_at) VALUES (1, 2, 'mention', 40, 9), (2, 3, 'mention', 39, 9)");
$writer = array('id' => 1);
$known = ws_message_mentions_told(40, array(2, 3));
ws_message_notify_mentions($writer, ws_channel(7), 40, array(), 0, true, $known);
$everyone = $told; $told = array();
ws_message_notify_mentions($writer, ws_channel(7), 40, array(array('type' => 'dept', 'id' => 1)), 0, false, $known);
$dept = $told; $told = array();
ws_message_notify_mentions($writer, ws_channel(7), 41, array(array('type' => 'user', 'id' => 2)));
echo json_encode(array('known' => $known, 'everyone' => $everyone, 'dept' => $dept, 'new' => $told, 'none' => ws_message_mentions_told(40, array())));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(2), $run['known'] ?? $run, 'named before and told of this message; the other was named and got no line');
		pg_assert_same(array(3), $run['everyone']);
		pg_assert_same(array(3), $run['dept']);
		pg_assert_same(array(2), $run['new'], 'a new message rings as before');
		pg_assert_same(array(), $run['none']);
	}

	pg_assert_contains('ws_message_mentions_told($message[\'id\'], $mentioned_before)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php'), 'the edit asks');
}

// A conversation given to one person, then to another or closed: "given to
// you" went on counting for the first.
function test_workspace_unread_a_mail_given_on_leaves_its_last_holder()
{
	$run = workspace_unread_steps_run(array('workspace/mail_notice.php' => array('ws_mail_notice_settle', 'ws_mail_notice_let_go'), 'workspace/notify.php' => array('ws_inbox_settled')), <<<'PHP'
function ws_bell_sync_read($id) {}
db('CREATE TABLE ws_mail_items (id INT, conversation_id INT, message_id INT)');
db('INSERT INTO ws_mail_items VALUES (1, 9, 40), (2, 9, 41), (3, 10, 42)');
$lines = "INSERT INTO ws_inbox (id, user_id, kind, message_id) VALUES (1, 2, 'mail_assigned', 40), (2, 2, 'mail_customer', 41), (3, 3, 'mail_assigned', 40), (4, 2, 'mail_customer', 42), (5, 2, 'mail_remind', 40), (6, 1, 'mail_unheld', 40)";
$out = array();
foreach (array('given' => array('assignee_id' => 3), 'nobody' => array('assignee_id' => 0), 'closed' => array('status' => 'closed'), 'waiting' => array('status' => 'waiting')) as $key => $fields) {
	db('DELETE FROM ws_inbox'); db($lines);
	ws_mail_notice_settle(array('id' => 9, 'message_id' => 40), $fields);
	$out[$key] = unread();
}
echo json_encode($out);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(3, 4, 5), $run['given'] ?? $run, 'the new holder keeps theirs; another conversation and a reminder stay');
		pg_assert_same(array(4, 5, 6), $run['nobody'], 'nobody holds it: the box still waits for somebody');
		pg_assert_same(array(4, 5), $run['closed']);
		pg_assert_same(array(1, 2, 3, 4, 5, 6), $run['waiting']);
	}
}
