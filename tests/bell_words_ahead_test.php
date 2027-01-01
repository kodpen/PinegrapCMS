<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the sentences of a list of inbox lines read together
 * (includes/workspace/bell_words_ahead.php): each reader answers the same
 * whether it reads for its own line or the list was read ahead, nobody's line
 * is told what is another's, and the cost does not grow with the lines. The
 * readers themselves run, on an SQLite database.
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
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * Runs $scenario over the readers, in a process of its own.
 *
 * @param string $scenario
 * @return array|null null without SQLite
 */
function bell_words_ahead_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_TASK_TIME_KEPT', 2);
define('WS_FLOW_APPROVAL_WAIT', 'workspace.approval.decided');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = 0;
// SQLite takes no brackets round the parts of a union.
function db($sql) { $GLOBALS['queries']++; if ($sql[0] === '(') { $sql = preg_replace('/\)\s+UNION ALL\s+\(/', ') UNION ALL SELECT * FROM (', 'SELECT * FROM ' . $sql); } return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $value = db($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function lang($text) { return is_array($text) ? $text['string'] . ' ' . implode('|', (array) $text['vars']) : $text; }
function ws_mail_ready() { return true; } function ws_mail_phone_ready() { return true; } function ws_mail_away_ready() { return true; } function ws_guests_ready() { return true; }
function ws_eras_ready() { return true; } function ws_calls_on() { return true; } function ws_calls_ready() { return true; } function ws_note_lock_ready() { return true; }
function ws_note_lock_has() { return true; } function ws_task_links_ready() { return true; } function ws_task_time_ready() { return true; } function ws_task_work_ready() { return true; }
function ws_voice_schema_ready() { return true; } function ws_enabled() { return true; } function ws_approvals_ready() { return true; } function ws_approval_guests_ready() { return true; }
function ws_approval_agents_ready() { return true; } function ws_scheduled_chains_ready() { return true; } function ws_flows_ready() { return true; }
function ws_people($ids) { $people = array(); foreach ($ids as $id) { $people[(int) $id] = array('name' => 'Person ' . (int) $id); } return $people; }
function e($text) { return str_replace("'", "''", (string) $text); }
function ws_person_name($id) { return 'Person ' . (int) $id; }
// The titles have a test of their own (workspace_change_title_person_test.php).
function ws_titles_as_read($viewer, $rows, $field = 'title') { return $rows; }
function ws_approval_agent_label($agent) { return '@' . $agent; }
function pg_short_time_text($time) { return (string) $time; }
function ws_channel($id) { return array('id' => (int) $id); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_flow($id) { return db_item("SELECT * FROM ws_flows WHERE id = " . (int) $id); }
function ws_flow_run($id) { return db_item("SELECT * FROM ws_flow_runs WHERE id = " . (int) $id); }
function ws_flow_run_steps($id) { return db_items("SELECT * FROM ws_flow_run_steps WHERE run_id = " . (int) $id . " ORDER BY id"); }
function ws_flow_access($viewer, $flow) { return ((int) $flow['owner_id'] === (int) $viewer['id']) ? 'edit' : 'run'; }
function ws_flow_channel_readable($viewer, $id) { return true; }
function ws_flow_loop_skipped_behind() { return array(); }
// A version's number stands for its graph: 1 asks for an answer, 2 does not, 3 is a change box.
function ws_flow_run_graph($run) { return (int) $run['version_id']; }
function ws_flow_graph_node($graph, $node_id) { return ($graph > 0) ? array('kind' => ($graph === 3) ? 'change' : 'approval', 'config' => array('answer' => ($graph === 1) ? 'text' : 'none', 'answer_label' => 'How many?')) : null; }
function ws_step_config_normalize($kind, $config) { return $config; }
function ws_step_change_asked_whole($viewer, $approval) { if (!$approval) { return ''; } $waits = ws_approval_waits(array($approval['id']))[$approval['id']][0] ?? null; return ($waits && ((int) $waits['version_id'] === 3) && ((int) $approval['created_by'] === (int) $viewer['id'])) ? 'Change ' . $approval['id'] . ' of run ' . $waits['run_id'] : ''; }
function ws_tokens($text) { return array(); }
function ws_task_live_sql($alias = '') { return (($alias !== '') ? $alias . '.' : '') . 'deleted_at = 0'; }
function ws_task_number($id) { return 'T-' . (int) $id; }
function ws_task_time_ran_label($minutes) { return (int) $minutes . ' min'; }
function ws_guest_room_floor($id) { return (int) db_value("SELECT era_floor FROM ws_channels WHERE id = " . (int) $id); }
function ws_message($id) { $row = ws_row_ahead('message', $id); return ($row !== false) ? $row : db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_inbox_guest_body($text, $waiting) { return $text; }
function ws_plain_text($viewer, $body) { return $body; }
function ws_mail_notice_url($base, $channel, $message) { return $channel . '/' . ws_mail_room_conversation_id($channel, $message); }
function ws_mail_remind_line($row) { return array('subject' => $row['subject'] ?? '', 'body' => $row['customer_name'] ?? ''); }
function ws_mail_away_decode($text) { return (array) json_decode((string) $text, true); }
function ws_call_members_live($id) { return array(); }
function ws_call_live_users($members) { return array(); }
function ws_call_channel_people($id) { return (int) db_value("SELECT COUNT(*) FROM ws_channel_members WHERE channel_id = " . (int) $id); }
function ws_call_notice_state($call, $me, $joined, $live, $people, $now) { return array((bool) $joined, (int) $people); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, era_floor INT DEFAULT 0);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT, last_read_id INT DEFAULT 0);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 0, body TEXT DEFAULT '', file_id INT DEFAULT 0, deleted_at INT DEFAULT 0);
CREATE TABLE ws_approvals (id INTEGER PRIMARY KEY, message_id INT, channel_id INT, title TEXT, rule TEXT DEFAULT 'any', outcome TEXT DEFAULT '', closes_at INT DEFAULT 0, closed_at INT DEFAULT 0, closed_by INT DEFAULT 0, created_by INT DEFAULT 1);
CREATE TABLE ws_approval_people (approval_id INT, user_id INT, note TEXT DEFAULT '', decision TEXT DEFAULT 'pending', decided_at INT DEFAULT 0);
CREATE TABLE ws_approval_guests (id INTEGER PRIMARY KEY, approval_id INT, name TEXT, email TEXT DEFAULT '', sent_at INT DEFAULT 1, expires_at INT DEFAULT 1, decision TEXT DEFAULT 'pending', decided_at INT DEFAULT 0);
CREATE TABLE ws_approval_agents (approval_id INT, agent TEXT, decision TEXT DEFAULT 'pending', decided_at INT DEFAULT 0);
CREATE TABLE ws_scheduled_notices (inbox_id INT, action_id INT);
CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, owner_id INT, channel_id INT DEFAULT 0, status TEXT DEFAULT 'live');
CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, flow_id INT, version_id INT DEFAULT 0, status TEXT, started_by INT DEFAULT 0, actor_id INT DEFAULT 0, context TEXT DEFAULT '');
CREATE TABLE ws_flow_run_steps (id INTEGER PRIMARY KEY, run_id INT, node_id TEXT, pass INT DEFAULT 0, status TEXT, wait_event TEXT DEFAULT '', wait_key TEXT DEFAULT '');
CREATE TABLE ws_guests (id INTEGER PRIMARY KEY, name TEXT);
CREATE TABLE ws_calls (id INTEGER PRIMARY KEY, channel_id INT, state TEXT DEFAULT 'ended', started_at INT);
CREATE TABLE ws_call_members (call_id INT, user_id INT, guest_id INT DEFAULT 0);
CREATE TABLE ws_mail_boxes (id INTEGER PRIMARY KEY, name TEXT, address TEXT DEFAULT '', settings TEXT DEFAULT '');
CREATE TABLE ws_mail_conversations (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, subject TEXT DEFAULT '', customer_name TEXT DEFAULT '', customer_email TEXT DEFAULT '', customer_phone TEXT DEFAULT '');
CREATE TABLE ws_mail_items (id INTEGER PRIMARY KEY, conversation_id INT, box_id INT DEFAULT 1, message_id INT, direction TEXT DEFAULT 'in', subject TEXT DEFAULT '', send_state TEXT DEFAULT 'sent', send_error TEXT DEFAULT '');
CREATE TABLE ws_profiles (user_id INT, mail_away TEXT);
CREATE TABLE ws_note_places (user_id INT, note_id INT, group_id INT);
CREATE TABLE ws_note_groups (id INTEGER PRIMARY KEY, user_id INT, locked INT);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, note_id INT, requested_by INT, agent TEXT, status TEXT, answered_at INT);
CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, status TEXT DEFAULT 'todo', completed_at INT DEFAULT 0, deleted_at INT DEFAULT 0);
CREATE TABLE ws_task_links (task_id INT, blocked_by_task_id INT);
CREATE TABLE ws_task_notes (id INTEGER PRIMARY KEY, task_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT, body TEXT DEFAULT '', created_at INT DEFAULT 0, deleted_at INT DEFAULT 0);
CREATE TABLE ws_task_time (id INTEGER PRIMARY KEY, task_id INT, user_id INT, minutes INT, billable INT);
CREATE TABLE ws_voice (file_id INT, transcript TEXT, status TEXT);
INSERT INTO ws_guests VALUES (1, 'Ada'), (2, 'Bo');
INSERT INTO ws_mail_boxes (id, name) VALUES (1, 'Sales'), (2, 'Help');
INSERT INTO ws_note_groups VALUES (1, 1, 1), (2, 2, 1), (3, 1, 0);
INSERT INTO ws_profiles VALUES (1, '{\"text\":\"one\"}'), (2, '{\"text\":\"two\"}');");
function put($table, $values) { $GLOBALS['pdo']->exec("INSERT INTO $table (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", $values) . "')"); return (int) $GLOBALS['pdo']->lastInsertId(); }
$lines = array();
function line($kind, $values) { $id = count($GLOBALS['lines']) + 1; $GLOBALS['lines'][$id] = $values + array('id' => $id, 'user_id' => 1, 'kind' => $kind, 'channel_id' => 0, 'message_id' => 0, 'task_id' => 0, 'note_id' => 0, 'plan_id' => 0, 'actor_id' => 1, 'created_at' => 100, 'read_at' => 0); return $id; }
// A mail as it is stored: its message names its item, the item its message.
function post_mail($room, $conversation, $values = array()) { $item = put('ws_mail_items', $values + array('conversation_id' => $conversation, 'message_id' => 0)); $message = put('ws_messages', array('channel_id' => $room, 'sender_kind' => 'mail', 'sender_id' => $item, 'body' => 'mail ' . $item)); db("UPDATE ws_mail_items SET message_id = $message WHERE id = $item"); return $message; }
// Lines of each kind in rooms, tasks and notes of their own, for persons 1 and 2.
function world()
{
	$room = put('ws_channels', array('era_floor' => 0));
	foreach (array(1, 2) as $me) { put('ws_channel_members', array('channel_id' => $room, 'user_id' => $me)); }
	$first = put('ws_messages', array('channel_id' => $room, 'sender_kind' => 'guest', 'sender_id' => 1, 'body' => 'one'));
	put('ws_messages', array('channel_id' => $room, 'sender_kind' => 'guest', 'sender_id' => 2, 'body' => 'two'));
	put('ws_messages', array('channel_id' => $room, 'sender_kind' => 'guest', 'sender_id' => 1, 'body' => 'binned', 'deleted_at' => 5));
	db("UPDATE ws_channel_members SET last_read_id = $first WHERE channel_id = $room AND user_id = 2");
	$floored = put('ws_channels', array('era_floor' => 0));
	$old = put('ws_messages', array('channel_id' => $floored, 'sender_kind' => 'guest', 'sender_id' => 1, 'body' => 'before the clearing'));
	db("UPDATE ws_channels SET era_floor = $old WHERE id = $floored");
	foreach (array(1, 2) as $me) { line('guest_message', array('user_id' => $me, 'channel_id' => $room)); }
	line('guest_message', array('channel_id' => $room, 'read_at' => 5));
	line('guest_message', array('channel_id' => $floored));
	line('guest_message', array('channel_id' => 99999));

	$early = put('ws_calls', array('channel_id' => $room, 'started_at' => 50));
	$late = put('ws_calls', array('channel_id' => $room, 'started_at' => 150));
	put('ws_call_members', array('call_id' => $early, 'user_id' => 1));
	put('ws_call_members', array('call_id' => $late, 'user_id' => 2));
	put('ws_call_members', array('call_id' => $late, 'user_id' => 1, 'guest_id' => 1));
	foreach (array(1, 2) as $me) { foreach (array(10, 100, 200) as $at) { line('call', array('user_id' => $me, 'channel_id' => $room, 'created_at' => $at)); } }

	$named = put('ws_mail_conversations', array('channel_id' => $room, 'message_id' => 0, 'subject' => 'Offer', 'customer_name' => 'Cem'));
	$card = post_mail($room, $named);
	db("UPDATE ws_mail_conversations SET message_id = $card WHERE id = $named");
	$twin = put('ws_mail_conversations', array('channel_id' => $room, 'message_id' => $card, 'subject' => 'Later one'));
	$sent = post_mail($room, $named, array('direction' => 'out', 'subject' => 'Re: Offer', 'box_id' => 2));
	// One that missed some of its recipients.
	$partly = post_mail($room, $named, array('direction' => 'out', 'subject' => 'Re: Offer', 'send_error' => '{"missed":[["c0",""]]}'));
	$phone = put('ws_mail_conversations', array('channel_id' => $room, 'message_id' => 0, 'customer_phone' => '90'));
	$call = post_mail($room, $phone);
	post_mail($room, $phone);
	post_mail($room, $phone, array('direction' => 'out'));
	// A draft taken back: the item left the message.
	$back = post_mail($room, $named, array('direction' => 'out', 'subject' => 'Taken back'));
	db("UPDATE ws_mail_items SET message_id = 0 WHERE message_id = $back");
	// Somebody's own words whose writer has the number of an item.
	$words = put('ws_messages', array('channel_id' => $room, 'sender_kind' => 'user', 'sender_id' => (int) db_value("SELECT sender_id FROM ws_messages WHERE id = $card")));
	foreach (array($card, $sent, $partly, $call, $back, $words, 99999) as $message) { foreach (array('mail_customer', 'mail_unsent', 'mail_held', 'mail_remind') as $kind) { line($kind, array('channel_id' => $room, 'message_id' => $message)); } }

	foreach (array(1, 2, 3) as $actor) { line('stand_in_named', array('actor_id' => $actor)); }

	$notes = array($room * 10, $room * 10 + 1, $room * 10 + 2);
	put('ws_note_places', array('user_id' => 1, 'note_id' => $notes[0], 'group_id' => 1));
	put('ws_note_places', array('user_id' => 2, 'note_id' => $notes[1], 'group_id' => 2));
	// In an open group, and in a locked one that is another's.
	put('ws_note_places', array('user_id' => 1, 'note_id' => $notes[2], 'group_id' => 3));
	put('ws_note_places', array('user_id' => 2, 'note_id' => $notes[2], 'group_id' => 1));
	put('ws_ai_requests', array('note_id' => $notes[0], 'requested_by' => 1, 'agent' => 'late', 'status' => 'answered', 'answered_at' => 9));
	put('ws_ai_requests', array('note_id' => $notes[0], 'requested_by' => 1, 'agent' => 'early', 'status' => 'answered', 'answered_at' => 8));
	put('ws_ai_requests', array('note_id' => $notes[0], 'requested_by' => 2, 'agent' => 'of two', 'status' => 'answered', 'answered_at' => 10));
	foreach ($notes as $note) { foreach (array(1, 2) as $me) { line('note_answer_ai', array('user_id' => $me, 'note_id' => $note)); } }

	$task = put('ws_tasks', array('status' => 'todo'));
	foreach (array(array('done', 5, 0), array('done', 7, 0), array('done', 9, 5), array('todo', 0, 0)) as $by) { put('ws_task_links', array('task_id' => $task, 'blocked_by_task_id' => put('ws_tasks', array('status' => $by[0], 'completed_at' => $by[1], 'deleted_at' => $by[2])))); }
	foreach (array(array(2, 0), array(1, 0), array(2, 5)) as $at => $by) { put('ws_task_notes', array('task_id' => $task, 'sender_id' => $by[0], 'body' => "note $at", 'deleted_at' => $by[1])); }
	foreach (array(array(1, 30, 2), array(2, 40, 2), array(1, 50, 0), array(1, 0, 2)) as $by) { put('ws_task_time', array('task_id' => $task, 'user_id' => $by[0], 'minutes' => $by[1], 'billable' => $by[2])); }
	foreach (array('unblocked', 'task_note', 'timer_kept') as $kind) { foreach (array(1, 2, 3) as $me) { line($kind, array('user_id' => $me, 'task_id' => $task)); } }

	foreach (array(array('spoken', 'done', 0), array('not yet', 'waiting', 0), array('binned', 'done', 5)) as $by) { $file = $room * 100 + $by[2] + strlen($by[0]); put('ws_voice', array('file_id' => $file, 'transcript' => $by[0], 'status' => $by[1])); line('mention', array('message_id' => put('ws_messages', array('channel_id' => $room, 'file_id' => $file, 'deleted_at' => $by[2])))); }

	// Requests: open, answered by the first person, closed, before the
	// clearing, of a binned message; what waits on the open ones.
	foreach (array('open' => 1, 'mine' => 2, 'change' => 3, 'free' => 0, 'closed' => 1, 'past' => 0, 'binned' => 0) as $name => $version) {
		$message = ($name === 'past') ? $old : put('ws_messages', array('channel_id' => $room, 'deleted_at' => ($name === 'binned') ? 5 : 0));
		$approval = put('ws_approvals', array('message_id' => $message, 'channel_id' => ($name === 'past') ? $floored : $room, 'title' => $name) + (($name === 'closed') ? array('outcome' => 'approved', 'closed_at' => 90, 'closed_by' => 2) : array()));
		foreach (array(1, 2) as $me) { put('ws_approval_people', array('approval_id' => $approval, 'user_id' => $me) + ((($name === 'closed') || (($name === 'mine') && ($me === 1))) ? array('decision' => 'approved', 'decided_at' => 80 + $me) : array())); }
		foreach (array(array('Ada', 'approved', 50), array('Bo', 'rejected', 150), array('Can', 'pending', 0)) as $by) { put('ws_approval_guests', array('approval_id' => $approval, 'name' => $by[0], 'decision' => $by[1], 'decided_at' => $by[2])); }
		put('ws_approval_agents', array('approval_id' => $approval, 'agent' => 'robot'));
		if ($version) { $run = put('ws_flow_runs', array('flow_id' => 0, 'version_id' => $version, 'status' => 'waiting')); put('ws_flow_run_steps', array('run_id' => $run, 'node_id' => 'n', 'status' => 'waiting', 'wait_event' => WS_FLOW_APPROVAL_WAIT, 'wait_key' => 'approval:' . $approval)); }
		foreach (array('approval_requested', 'approval_reminder', 'approval_decided') as $kind) { foreach (array(1, 2, 3) as $me) { line($kind, array('user_id' => $me, 'channel_id' => $room, 'message_id' => $message)); } }
		foreach (in_array($name, array('open', 'past'), true) ? array(10, 100, 200) : array() as $at) { line('approval_answered', array('channel_id' => $room, 'message_id' => $message, 'created_at' => $at)); }
	}
	line('approval_requested', array('message_id' => 99999));

	// Runs: that failed, twice, that ended well, of an erased person, of an
	// earlier owner, with no failed box, of a binned flow.
	foreach (array('failed' => array(), 'twice' => array(), 'done' => array('status' => 'done'), 'erased' => array('context' => '{"channel_id":3,"erased":true,"event_payload":"long"}'), 'before' => array('actor_id' => 2), 'boxless' => array(), 'binned' => array()) as $name => $values) {
		$run = put('ws_flow_runs', $values + array('flow_id' => put('ws_flows', array('owner_id' => 1, 'status' => ($name === 'binned') ? 'binned' : 'live')), 'status' => 'failed', 'started_by' => 2, 'actor_id' => 1, 'context' => '{"channel_id":3}'));
		foreach (($name === 'boxless') ? array('done') : (($name === 'twice') ? array('failed', 'failed', 'done') : array('failed')) as $at => $status) { put('ws_flow_run_steps', array('run_id' => $run, 'node_id' => 'n' . $at, 'status' => $status)); }
		foreach (array(1, 2) as $me) { put('ws_scheduled_notices', array('inbox_id' => line('flow_finished', array('user_id' => $me)), 'action_id' => $run)); }
	}
}
// What each line's readers answer.
function told($row)
{
	switch ($row['kind']) {
		case 'guest_message': $last = ws_row_ahead('guest_last', $row['channel_id']); $last = ($last !== false) ? $last : db_value("SELECT id FROM ws_messages WHERE channel_id = " . $row['channel_id'] . " AND sender_kind = 'guest' AND deleted_at = 0 ORDER BY id DESC LIMIT 1"); $message = $last ? ws_message($last) : null; return array((int) $last, $message ? ws_guest($message['sender_id']) : null, ws_inbox_guest_waiting($row));
		case 'call': $now = ws_call_notice_now($row); return array($now['state'], $now['call'] ? (int) $now['call']['id'] : 0);
		case 'mail_customer': $known = ws_row_ahead('mail_conversation', $row['message_id']); $known = ($known !== false) ? $known : (ws_mail_message_conversations(array($row['message_id']))[$row['message_id']] ?? null); return array($known, ws_mail_room_conversation_id($row['channel_id'], $row['message_id']), ($known && ($known["subject"] === "")) ? ws_mail_notice_phone_body($known["id"]) : '');
		case 'mail_unsent': return ws_mail_unsent_describe($row, 'Room', '');
		case 'mail_held': return ws_mail_held_describe($row, 'Room', '');
		case 'mail_remind': return ws_mail_remind_describe($row, 'Room', '');
		case 'stand_in_named': return ws_mail_away($row['actor_id']);
		case 'note_answer_ai': $agent = ws_row_ahead('note_agent', $row['id']); return array(ws_note_behind_lock($row['user_id'], array('id' => $row['note_id'], 'user_id' => 9)), ws_note_behind_lock(9, array('id' => $row['note_id'], 'user_id' => 8)), (string) (($agent !== false) ? $agent : db_value("SELECT agent FROM ws_ai_requests WHERE note_id = " . $row['note_id'] . " AND requested_by = " . $row['user_id'] . " ORDER BY answered_at DESC, id DESC LIMIT 1")));
		case 'unblocked': return ws_task_links_last_done($row['task_id']);
		case 'task_note': $note = ws_row_ahead('task_last_note', $row['id']); return (string) (($note !== false) ? ($note['body'] ?? '') : db_value("SELECT body FROM ws_task_notes WHERE task_id = " . $row['task_id'] . " AND deleted_at = 0 AND NOT (sender_kind = 'user' AND sender_id = " . $row['user_id'] . ") ORDER BY id DESC LIMIT 1"));
		case 'timer_kept': return ws_task_time_inbox_describe($row, null, '');
		case 'approval_requested': case 'approval_reminder': case 'approval_decided': case 'approval_answered': $viewer = array('id' => $row['user_id'], 'member' => true); return array(ws_approval_inbox_describe($viewer, $row, 'Somebody', ''), ws_bell_act($viewer, $row));
		case 'flow_finished': return ws_bell_act(array('id' => $row['user_id'], 'member' => true), $row);
	}
	return ws_voice_transcript_of(ws_message($row['message_id']));
}
function ahead($lines)
{
	$of = function ($kinds) use ($lines) { return array_filter($lines, function ($row) use ($kinds) { return in_array($row['kind'], $kinds, true); }); };
	ws_rows_ahead_read('message', "SELECT * FROM ws_messages", 'id', array_column($lines, 'message_id'));
	ws_rows_ahead_read('approval', "SELECT * FROM ws_approvals", 'message_id', array_column($of(array('approval_requested', 'approval_reminder', 'approval_decided', 'approval_answered')), 'message_id'), '', 'message_id');
	ws_rows_ahead_read('flow_run', "SELECT n.inbox_id, r.id, r.flow_id, r.status FROM ws_scheduled_notices n JOIN ws_flow_runs r ON r.id = n.action_id", 'n.inbox_id', array_column($of(array('flow_finished')), 'id'), '', 'inbox_id');
	return ws_bell_words_ahead($of);
}
PHP;

	$sources = pg_test_functions_followed(array(
		'includes/workspace/access.php'      => array('ws_rows_ahead_store', 'ws_row_ahead'),
		'includes/workspace/approvals.php'   => array('ws_approval_answer_rows', 'ws_approval_answers_keyed', 'ws_approval_answers', 'ws_approval_answer_problem', 'ws_approval_answers_asked', 'ws_approval_decide_check', 'ws_approval_decisions', 'ws_approval_due', 'ws_approval_ended_said', 'ws_approval_inbox_describe', 'ws_approval_of_message', 'ws_approval_scheduled', 'ws_approval_outcome', 'ws_approval_people', 'ws_approval_waits'),
		'includes/workspace/eras.php'        => array('ws_channel_floor', 'ws_message_in_past'),
		'includes/workspace/flow_runs.php'   => array('ws_flow_run_access', 'ws_flow_run_access_from', 'ws_flow_run_before_owner', 'ws_flow_run_channel_id', 'ws_flow_run_channel_readable', 'ws_flow_run_context', 'ws_flow_run_mend_refusal', 'ws_flow_run_own_reach', 'ws_flow_step_mend_check', 'ws_flow_step_mend_refusal'),
		'includes/workspace/flow_shares.php' => array('ws_flow_share_manager', 'ws_flow_share_manages'),
		'includes/workspace/flows.php'       => array('ws_flow_refusal'),
		'includes/workspace/notify.php'      => array('ws_inbox_guest_waiting', 'ws_inbox_flow_run', 'ws_bell_act', 'ws_bell_act_kind'),
		'includes/workspace/guests.php'      => array('ws_guest'),
		'includes/workspace/call_notice.php' => array('ws_call_notice_call', 'ws_call_notice_now'),
		'includes/workspace/mail.php'        => array('ws_mail_box'),
		'includes/workspace/mail_away.php'   => array('ws_mail_away'),
		'includes/workspace/mail_later.php'  => array('ws_mail_held_describe'),
		'includes/workspace/mail_notice.php' => array('ws_mail_notice_phone_body'),
		'includes/workspace/mail_remind.php' => array('ws_mail_remind_describe'),
		'includes/workspace/mail_room.php'   => array('ws_mail_room_conversation_id', 'ws_mail_message_rooms'),
		'includes/workspace/mail_send.php'   => array('ws_mail_unsent_describe', 'ws_mail_unsent_mails'),
		'includes/workspace/mail_status.php' => array('ws_mail_message_conversations'),
		'includes/workspace/note_lock.php'   => array('ws_note_behind_lock'),
		'includes/workspace/task_links.php'  => array('ws_task_links_last_done'),
		'includes/workspace/task_time.php'   => array('ws_task_time_inbox_describe'),
		'includes/workspace/voice.php'       => array('ws_voice_transcripts', 'ws_voice_transcript_of'),
	), $world . $scenario);

	$result = pg_test_php_run($world . "\neval(" . var_export(implode("\n", $sources), true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bell_words_ahead.php');\n" . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

function test_bell_words_ahead_say_what_each_line_says_alone()
{
	$run = bell_words_ahead_run(<<<'PHP'
world(); world();
$alone = array_map('told', $lines);
ahead($lines);
$together = array_map('told', $lines);
$left = ws_row_ahead('call', 6) !== false;
ws_rows_ahead_forget();
echo json_encode(array('kinds' => array_column($lines, 'kind', 'id'), 'alone' => $alone, 'together' => $together, 'ahead' => $left, 'kept' => count(ws_rows_ahead_store())));
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run['kinds'] as $id => $kind) {
		// As text: SQLite gives numbers as text before PHP 8.1.
		pg_assert_same(json_encode($run['alone'][$id]), json_encode($run['together'][$id]), $kind . ', line ' . $id);
	}

	pg_assert_true($run['ahead'], 'the second answers came from what was read ahead');
	pg_assert_same(0, $run['kept'], 'and nothing of it is kept');

	$of = array();

	foreach ($run['kinds'] as $id => $kind) {
		$of[$kind][] = $run['together'][$id];
	}

	pg_assert_same(array(2, 1, 0, 0, 0), array_slice(array_column($of['guest_message'], 2), 0, 5), 'what waits is counted for each person from their own mark');
	pg_assert_same(array(array(false, 0), array(true, 1), array(false, 2), array(false, 0), array(false, 1), array(true, 2)), array_map(function ($call) {
		return array(is_array($call[0]) ? $call[0][0] : false, $call[1]);
	}, array_slice($of['call'], 0, 6)), 'the call that rang then, and who joined it; a guest\'s number is no person\'s');
	pg_assert_same(array('Offer', 'Offer', 'Offer', '', null, null, null), array_map(function ($mail) {
		return $mail[0]['subject'] ?? null;
	}, array_slice($of['mail_customer'], 0, 7)), 'a mail\'s conversation; none of a draft taken back, of somebody\'s own words or of no message');
	pg_assert_contains('could not be sent', $of['mail_unsent'][1]['title']);
	pg_assert_contains('did not reach everyone', $of['mail_unsent'][2]['title'], 'a mail that missed some of its recipients');
	pg_assert_same(array(true, false, false, true, false, false), array_slice(array_column($of['note_answer_ai'], 0), 0, 6), 'behind the lock of each person\'s own group alone');
	pg_assert_same(array('late', 'of two', '', '', '', ''), array_slice(array_column($of['note_answer_ai'], 2), 0, 6), 'the assistant each person asked');
	pg_assert_same(array('note 0', 'note 1', 'note 1'), array_slice($of['task_note'], 0, 3), 'the newest note that is not the reader\'s own nor binned');
	pg_assert_same(array('spoken', '', ''), array_slice($of['mention'], 0, 3), 'no words of a deleted recording');
	pg_assert_contains('30 min', $of['timer_kept'][0]['title']);
	pg_assert_contains('40 min', $of['timer_kept'][1]['title']);
	pg_assert_contains('nothing is left', $of['timer_kept'][2]['title'], 'a timer of others is not told');

	// Per request the three readers: open, mine, change, free, closed, past, binned.
	$approve = array_map(function ($line) {
		return $line[1]['kind'] ?? '';
	}, array_slice($of['approval_requested'], 0, 21));
	pg_assert_same(array('', '', '', '', 'approve', '', 'approve', 'approve', '', 'approve', 'approve', ''), array_slice($approve, 0, 12), 'approved from the bell by who was asked and has not answered, where no answer is asked for');
	pg_assert_same(array_fill(0, 9, ''), array_slice($approve, 12), 'not closed, in an earlier version or on a deleted message');
	pg_assert_contains('You approved', $of['approval_requested'][3][0]['title'], 'what the reader answered');
	pg_assert_contains('Person 2', $of['approval_requested'][3][0]['body'], 'and who is waited for');
	pg_assert_contains('Change ', $of['approval_requested'][6][0]['body'], 'the change, to the flow\'s owner');
	pg_assert_same('change', $of['approval_requested'][7][0]['body'], 'its title to anybody else');
	pg_assert_same(array(' (customer) approved ', 'Ada', 'Bo'), array(str_replace('{var:1}', '', $of['approval_answered'][0][0]['title']), substr($of['approval_answered'][1][0]['title'], -3), substr($of['approval_answered'][2][0]['title'], -2)), 'who had answered when each line was written');

	// Per run the owner and somebody else.
	pg_assert_same(array('n0', null, 'n1', null, null, null, null, null, null, null, null, null, null, null), array_map(function ($act) {
		return $act['node_id'] ?? null;
	}, array_slice($of['flow_finished'], 0, 14)), 'the box that failed last, to the owner, of a run that is theirs and names somebody');
}

function test_bell_words_ahead_cost_does_not_grow_with_the_lines()
{
	$run = bell_words_ahead_run(<<<'PHP'
$cost = function ($worlds) {
	$GLOBALS['lines'] = array();
	for ($i = 0; $i < $worlds; $i++) { world(); }
	$GLOBALS['queries'] = 0;
	ahead($GLOBALS['lines']);
	$read = $GLOBALS['queries'];
	array_map('told', $GLOBALS['lines']);
	$told = $GLOBALS['queries'] - $read;
	ws_rows_ahead_forget();
	return array($read, $told, count($GLOBALS['lines']));
};
$none = $cost(0);
echo json_encode(array($cost(1), $cost(4), $none));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(4 * $run[0][2], $run[1][2]);
	pg_assert_same($run[0][0], $run[1][0], 'as many queries for four times the lines');
	pg_assert_same(array(0, 0), array($run[0][1], $run[1][1]), 'and the lines themselves ask nothing');
	pg_assert_same(array(0, 0, 0), $run[2], 'a kind that does not occur is not read');
}

// Counting the lines asks for none of the words.
function test_bell_words_ahead_are_read_only_where_lines_are_drawn()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');

	pg_assert_same(1, substr_count($source, "/includes/workspace/bell_words_ahead.php')"));
	pg_assert_same(1, preg_match('/^function ws_inbox_words_ahead\(.*?^\}/ms', $source, $match));
	pg_assert_contains('bell_words_ahead.php', $match[0]);
	pg_assert_false(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'), 'bell_words_ahead.php') !== false, 'not loaded with the module');
}

// The two values of a run's context a decision asks for, no more of it.
function test_bell_words_ahead_keep_little_of_a_run()
{
	$run = bell_words_ahead_run(<<<'PHP'
world();
ahead($lines);
$kept = array();
foreach (ws_rows_ahead_store() as $kind => $rows) { if ($kind === 'flow_run_brief') { $kept = array_values(array_column($rows, 'context')); } }
echo json_encode(array('contexts' => $kept));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(6, count($run['contexts']), 'the runs that failed alone');
	pg_assert_contains('erased', implode('', $run['contexts']));
	pg_assert_false(strpos(implode('', $run['contexts']), 'event_payload') !== false);
}
