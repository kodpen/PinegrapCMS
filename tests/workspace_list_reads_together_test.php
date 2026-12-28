<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace list and its live look read a person's discussions
 * (ws_threads_for()) and direct messages (ws_directs_for()) together: the
 * query count is the same with one row and with forty-five, and each reader
 * gets the rows, the order, the unread numbers and the read-only marks that
 * asking the access rules one row at a time gives. The functions themselves
 * run, on an SQLite database.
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
 * Runs the two lists in a process of its own for one reader.
 *
 * Readers: 1 is an administrator, 2 a basic user of the team, 3 a basic user
 * outside it, 4 an administrator whose profile takes them out, 5 an
 * administrator inspecting the private channels they are not in. For each i
 * up to $size there is a discussion of a channel whose kind and membership
 * go round $parents, and a talk with a person whose account goes round
 * $people; the lines in them go round what an unread count leaves out.
 *
 * @param int $size
 * @param int $reader
 * @return array|null null without SQLite
 */
function ws_list_together_run($size, $reader)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		'includes/workspace/access.php'  => array('ws_person_key', 'ws_rights', 'ws_rights_is_member', 'ws_members_among', 'ws_rights_team_replies', 'ws_rights_for_id', 'ws_channel', 'ws_rows_ahead_store', 'ws_row_ahead', 'ws_channel_rows_held', 'ws_channels_by_ids', 'ws_channel_membership_rows', 'ws_channel_membership', 'ws_channel_membership_forget', 'ws_request_carried', 'ws_audit_open', 'ws_channel_has_staff', 'ws_can_read_channel', 'ws_channels_can_read_ahead', 'ws_unread_hidden_sql', 'ws_unread_hidden_condition'),
		'includes/workspace/people.php'  => array('ws_disabled_ids'),
		'includes/workspace/frame.php'   => array('ws_thread', 'ws_channel_is_thread', 'ws_thread_parent_channel'),
		'includes/workspace/threads.php' => array('ws_threads_for', 'ws_threads_unread'),
		'includes/workspace/direct.php'  => array('ws_directs_for'),
		'includes/fn/ws_file_groups.php' => array('ws_file_group_counted_sql'),
	) as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/site_keeper_number.php';
define('WS_DIRECTS_MAX', 200);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sql_log = array();
function db_items($sql) { $GLOBALS['sql_log'][] = trim(preg_replace('/\s+/', ' ', $sql)); return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_schema_has($table, $column = '') { return true; }
function pg_user_has_disabled_at() { return true; }
function ws_ready() { return true; }
function ws_team_replies_column() { return true; }
function ws_threads_ready() { return true; }
function ws_file_group_ready() { return true; }
function ws_direct_on() { return true; }
function ws_people_select() { return 'SELECT u.user_id AS id, u.user_username AS username FROM user u'; }
function ws_person_brief($row) { return array('id' => (int) $row['id'], 'name' => $row['username']); }

foreach (array(
	'user (user_id INTEGER PRIMARY KEY, user_username TEXT, user_role INTEGER, manage_workspace INTEGER, manage_workspace_assign INTEGER DEFAULT 0, manage_workspace_board INTEGER DEFAULT 0, manage_workspace_settings INTEGER DEFAULT 0, manage_workspace_replies INTEGER DEFAULT 0, user_disabled_at INTEGER DEFAULT 0)',
	'ws_profiles (user_id INTEGER PRIMARY KEY, excluded INTEGER)',
	'ws_channels (id INTEGER PRIMARY KEY, name TEXT, kind TEXT, archived_at INTEGER DEFAULT 0, last_message_id INTEGER DEFAULT 0, last_message_at INTEGER DEFAULT 0)',
	'ws_channel_members (channel_id INTEGER, user_id INTEGER, last_read_id INTEGER DEFAULT 0, notify TEXT DEFAULT \'all\')',
	'ws_threads (channel_id INTEGER PRIMARY KEY, parent_channel_id INTEGER, message_id INTEGER, closed_at INTEGER DEFAULT 0)',
	'ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER, sender_kind TEXT, sender_id INTEGER, deleted_at INTEGER DEFAULT 0, file_group INTEGER DEFAULT 0)',
	'ws_message_hides (message_id INTEGER, user_id INTEGER)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

function add($table, $row)
{
	$GLOBALS['pdo']->exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_map(array($GLOBALS['pdo'], 'quote'), array_map('strval', $row))) . ')');
}

foreach (array(1 => array(0, 0), 2 => array(3, 1), 3 => array(3, 0), 4 => array(1, 0), 5 => array(1, 0)) as $id => $person) {
	add('user', array('user_id' => $id, 'user_username' => 'reader' . $id, 'user_role' => $person[0], 'manage_workspace' => $person[1]));
}

add('ws_profiles', array('user_id' => 4, 'excluded' => 1));

// kind, the reader is in it, archived, a member of staff is in it
$parents = array(array('public', 0, 0, 0), array('private', 1, 0, 0), array('private', 0, 0, 0), array('guest', 1, 0, 0), array('guest', 0, 0, 0),
	array('mailbox', 1, 0, 0), array('public', 0, 9, 0), array('private', 0, 0, 1), array('mailbox', 0, 0, 0));
// role, manage_workspace, excluded, disabled, the account is there
$people = array(array(1, 0, 0, 0, 1), array(3, 1, 0, 0, 1), array(3, 0, 0, 0, 1), array(1, 0, 1, 0, 1), array(3, 1, 1, 0, 1), array(2, 0, 0, 7, 1), array(1, 0, 0, 0, 0));
$message = 0;
$_SESSION = array('sessionuserid' => $reader);

function lines($channel, $reader, $i)
{
	global $message;

	$first = $message + 1;

	foreach (array(array('user', 900), array('user', $reader), array('app', $reader), array('guest', 5), array('mail', 0), array('system', 0), array('user', 900, 1), array('user', 900, 0, 1)) as $n => $line) {
		if ($n > ($i % 9)) {
			break;
		}

		$message++;
		add('ws_messages', array('id' => $message, 'channel_id' => $channel, 'sender_kind' => $line[0], 'sender_id' => $line[1], 'deleted_at' => $line[2] ?? 0));

		if (!empty($line[3])) {
			add('ws_message_hides', array('message_id' => $message, 'user_id' => $reader));
		}
	}

	// Three files sent at once.
	$head = $message + 1;

	for ($n = 0; $n < (($i % 2) ? 3 : 0); $n++) {
		add('ws_messages', array('id' => ++$message, 'channel_id' => $channel, 'sender_kind' => 'user', 'sender_id' => 900, 'file_group' => $head));
	}

	// Read to nowhere, to the first line, or to the end.
	return array(0, $first, $message)[$i % 3];
}

for ($i = 1; $i <= $size; $i++) {
	list($kind, $in, $archived, $staff) = $parents[($i - 1) % count($parents)];
	add('ws_channels', array('id' => 1000 + $i, 'name' => 'channel ' . $i, 'kind' => $kind, 'archived_at' => $archived));

	if ($in) {
		add('ws_channel_members', array('channel_id' => 1000 + $i, 'user_id' => $reader));
	}

	if ($staff) {
		add('ws_channel_members', array('channel_id' => 1000 + $i, 'user_id' => 4));
	}

	if ($reader === 5) {
		$_SESSION['software']['ws_audit'][1000 + $i] = 1;
	}

	// Two discussions share a time, so that the id decides their order; one
	// in eleven is concluded, one in ten was left.
	add('ws_channels', array('id' => 2000 + $i, 'name' => 'discussion ' . $i, 'kind' => 'thread', 'last_message_at' => 500 + (int) (($i * 7 % 50) / 2)));
	add('ws_threads', array('channel_id' => 2000 + $i, 'parent_channel_id' => (($i % 8) || ($i === 8)) ? 1000 + $i : 1002, 'message_id' => $i, 'closed_at' => ($i % 11) ? 0 : 3));
	$read = lines(2000 + $i, $reader, $i);

	if ($i % 10) {
		add('ws_channel_members', array('channel_id' => 2000 + $i, 'user_id' => $reader, 'last_read_id' => $read, 'notify' => ($i % 4) ? 'all' : 'none'));
	}

	list($role, $column, $excluded, $disabled, $there) = $people[($i - 1) % count($people)];

	if ($there) {
		add('user', array('user_id' => 100 + $i, 'user_username' => 'person ' . $i, 'user_role' => $role, 'manage_workspace' => $column, 'user_disabled_at' => $disabled));
	}

	if ($excluded) {
		add('ws_profiles', array('user_id' => 100 + $i, 'excluded' => 1));
	}

	$read = lines(3000 + $i, $reader, $i + 1);
	add('ws_channels', array('id' => 3000 + $i, 'name' => '', 'kind' => 'direct', 'archived_at' => ($i % 13) ? 0 : 4, 'last_message_id' => $message, 'last_message_at' => 700 - $i));
	add('ws_channel_members', array('channel_id' => 3000 + $i, 'user_id' => $reader, 'last_read_id' => $read));
	add('ws_channel_members', array('channel_id' => 3000 + $i, 'user_id' => 100 + $i));
}

// The same two lists with each rule asked for one row at a time.
function threads_one_by_one($viewer)
{
	$out = array();
	$me = (int) $viewer['id'];

	foreach (empty($viewer['member']) ? array() : db_items("SELECT c.id, c.name, c.last_message_at, m.last_read_id, t.parent_channel_id, t.message_id, p.name AS parent_name
		FROM ws_channel_members m
		INNER JOIN ws_channels c ON c.id = m.channel_id AND c.kind = 'thread' AND c.archived_at = 0
		INNER JOIN ws_threads t ON t.channel_id = c.id AND t.closed_at = 0
		INNER JOIN ws_channels p ON p.id = t.parent_channel_id AND p.archived_at = 0
		WHERE m.user_id = $me ORDER BY c.last_message_at DESC, c.id DESC LIMIT 50") as $row) {
		if (!ws_can_read_channel($viewer, ws_channel((int) $row['parent_channel_id']))) {
			continue;
		}

		$out[] = array('id' => (int) $row['id'], 'title' => $row['name'], 'channel_id' => (int) $row['parent_channel_id'], 'channel' => $row['parent_name'], 'message_id' => (int) $row['message_id'],
			'unread' => (int) db_value("SELECT COUNT(*) FROM ws_messages WHERE channel_id = " . (int) $row['id'] . " AND id > " . (int) $row['last_read_id'] . " AND deleted_at = 0
				AND sender_kind <> 'system' AND NOT (sender_kind = 'user' AND sender_id = $me)" . ws_file_group_counted_sql() . ws_unread_hidden_sql($me)),
			'last_message_at' => (int) $row['last_message_at']);
	}

	return $out;
}

function read_only_one_by_one($directs)
{
	$out = array();

	foreach ($directs as $direct) {
		$row = db_item('SELECT archived_at FROM ws_channels WHERE id = ' . $direct['channel_id']);
		$id = $direct['person']['id'];
		$out[] = ($row['archived_at'] > 0) || !ws_rights_for_id($id)['member'] || (db_value('SELECT user_disabled_at FROM user WHERE user_id = ' . $id) > 0);
	}

	return $out;
}
PHP;

	$answer = pg_test_php_run("set_error_handler(function (\$no, \$text, \$at, \$line) { throw new ErrorException(\$text, 0, \$no, \$at, \$line); });\n"
		. '$size = ' . (int) $size . ";\n\$reader = " . (int) $reader . ";\n" . $world . "\n" . $sources . <<<'PHP'

$viewer = ws_rights_for_id($reader);
$sql_log = array();
$threads = ws_threads_for($viewer);
$thread_queries = count($sql_log);
$sql_log = array();
$directs = ws_directs_for($viewer);
$direct_queries = count($sql_log);
ws_channel_membership_forget();
echo json_encode(array('threads' => $threads, 'thread_queries' => $thread_queries, 'directs' => $directs, 'direct_queries' => $direct_queries,
	'threads_one' => threads_one_by_one($viewer), 'read_only_one' => read_only_one_by_one($directs)));
PHP
	);

	if ($answer === null) {
		return null;
	}

	pg_assert_false(isset($answer['error']), 'the lists ran: ' . substr((string) ($answer['error'] ?? ''), 0, 600));

	return isset($answer['error']) ? null : $answer;
}

function test_workspace_list_together_the_query_count_does_not_grow()
{
	$one = ws_list_together_run(1, 1);
	$many = ws_list_together_run(45, 1);

	if (!$one || !$many) {
		return;
	}

	pg_assert_same(1, count($one['threads']));
	pg_assert_true(count($many['threads']) > 15, 'many discussions are listed');
	pg_assert_true(count($many['directs']) > 30, 'many talks are listed');
	// The rows, the channels they are about, the memberships, the counts.
	pg_assert_true($many['thread_queries'] <= 4, 'discussions: ' . $many['thread_queries'] . ' queries');
	pg_assert_same($one['direct_queries'], $many['direct_queries'], 'direct messages');
	pg_assert_true($many['direct_queries'] <= 4, 'direct messages: ' . $many['direct_queries'] . ' queries');
}

function test_workspace_list_together_each_reader_gets_the_same_rows()
{
	foreach (array(1 => 'an administrator', 2 => 'a basic user of the team', 3 => 'a basic user outside it', 4 => 'an administrator out of the team', 5 => 'an administrator inspecting') as $reader => $who) {
		$run = ws_list_together_run(45, $reader);

		if (!$run) {
			return;
		}

		pg_assert_same($run['threads_one'], $run['threads'], $who . ': the discussions');
		pg_assert_same($run['read_only_one'], array_column($run['directs'], 'read_only'), $who . ': who can be written to');

		if (($reader === 3) || ($reader === 4)) {
			pg_assert_same(array(array(), array()), array($run['threads'], $run['directs']), $who . ' sees none');
			continue;
		}

		$listed = array_column($run['threads'], 'id');
		$unread = array_column($run['threads'], 'unread');
		pg_assert_true(in_array(2001, $listed, true) && in_array(2002, $listed, true) && in_array(2004, $listed, true), $who . ': public, private and guest channels they read');
		pg_assert_same($reader === 5, in_array(2003, $listed, true), $who . ': a private channel they left');
		pg_assert_false(in_array(2007, $listed, true), $who . ': an archived channel');
		pg_assert_false(in_array(2008, $listed, true), $who . ': a private channel a member of staff is in');
		pg_assert_false(in_array(2009, $listed, true), $who . ': a mailbox they are not on');
		pg_assert_false(in_array(2010, $listed, true), $who . ': a discussion they left');
		pg_assert_true((min($unread) === 0) && (max($unread) > 2), $who . ': read and unread ones');
		$marks = array_count_values(array_map('intval', array_column($run['directs'], 'read_only')));
		pg_assert_true(!empty($marks[0]) && !empty($marks[1]), $who . ': open and read-only talks');
		pg_assert_false(in_array(107, array_column(array_column($run['directs'], 'person'), 'id'), true), $who . ': a deleted account');
	}
}

// Team membership has one rule: asked of one account and of a list.
function test_workspace_list_together_one_rule_of_membership()
{
	pg_assert_contains('ws_rights_is_member(', pg_test_function_source('ws_rights'));
	pg_assert_contains('ws_rights_is_member(', pg_test_function_source('ws_members_among'));
	pg_assert_contains('ws_members_among($ids)', pg_test_function_source('ws_directs_for'));
	pg_assert_contains('ws_can_read_channel($viewer, ', pg_test_function_source('ws_threads_for'));
}
