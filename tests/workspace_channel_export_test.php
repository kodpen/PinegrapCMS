<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's conversation leaving as a Markdown file
 * (includes/workspace/channel_export.php): the range read from the drawer's
 * dates, the messages kept (a deleted one and one outside the range left
 * out), tags written out as names and links, a discussion under its message,
 * a poll's, an approval's and a task's one line, the head, decisions and
 * file list.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_export.php');

// A message payload as ws_message_payloads() gives it, with the stored text.
function workspace_channel_export_test_message($id, $name, $time, $body, $extra = array())
{
	return array_merge(array(
		'id'          => $id,
		'kind'        => 'message',
		'sender_kind' => 'user',
		'sender'      => array('name' => $name),
		'deleted'     => false,
		'timestamp'   => $time,
		'body'        => $body,
		'html'        => '',
		'poll'        => null,
		'approval'    => null,
		'file'        => null,
		'thread'      => null,
	), $extra);
}

function test_workspace_channel_export_range_reads_dates()
{
	$all = ws_channel_export_range('', '');
	pg_assert_true($all['ok'], 'no dates is everything');
	pg_assert_same(0, $all['from'], 'open start');
	pg_assert_same(0, $all['to'], 'open end');

	$range = ws_channel_export_range('2026-11-01', '2026-11-09');
	pg_assert_true($range['ok'], 'two dates');
	pg_assert_same(mktime(0, 0, 0, 11, 1, 2026), $range['from'], 'the first day from its start');
	pg_assert_same(mktime(23, 59, 59, 11, 9, 2026), $range['to'], 'the last day to its end');

	pg_assert_false(ws_channel_export_range('2026-11-09', '2026-11-01')['ok'], 'the first date after the last is refused');
	pg_assert_false(ws_channel_export_range('2026-02-30', '')['ok'], 'a day that does not exist is refused');
	pg_assert_false(ws_channel_export_range('1.11.2026', '')['ok'], 'another format is refused');
	pg_assert_same('', ws_channel_export_range('2026-11-01', '')['to_date'], 'an open end stays open');
}

function test_workspace_channel_export_keep_leaves_out_deleted_and_out_of_range()
{
	$from = mktime(0, 0, 0, 11, 2, 2026);
	$to = mktime(23, 59, 59, 11, 3, 2026);
	$messages = array(
		workspace_channel_export_test_message(1, 'Ayşe', mktime(10, 0, 0, 11, 1, 2026), 'before'),
		workspace_channel_export_test_message(2, 'Ayşe', mktime(10, 0, 0, 11, 2, 2026), 'first day'),
		workspace_channel_export_test_message(3, 'Ali', mktime(11, 0, 0, 11, 2, 2026), '', array('deleted' => true)),
		workspace_channel_export_test_message(4, 'Ali', mktime(23, 59, 0, 11, 3, 2026), 'last day'),
		workspace_channel_export_test_message(5, 'Ali', mktime(0, 0, 0, 11, 4, 2026), 'after'),
	);

	$kept = array_map(function ($message) { return $message['id']; }, ws_channel_export_keep($messages, $from, $to));
	pg_assert_same(array(2, 4), $kept, 'only the range, and no deleted message');

	$all = array_map(function ($message) { return $message['id']; }, ws_channel_export_keep($messages, 0, 0));
	pg_assert_same(array(1, 2, 4, 5), $all, 'an open range keeps every message but the deleted one');
}

function test_workspace_channel_export_markdown_writes_tags_poll_and_discussion()
{
	$refs = array(
		'order:1045' => array('type' => 'order', 'id' => 1045, 'label' => 'Order #1045', 'url' => '/pinegrap/view_order.php?id=1045', 'known' => true),
		'user:12'    => array('type' => 'user', 'id' => 12, 'label' => '@Ayşe Yılmaz', 'url' => '', 'known' => true),
	);
	$day = mktime(9, 30, 0, 11, 5, 2026);

	$poll = array('closed' => true, 'options' => array(
		array('label' => 'Pizza', 'count' => 3),
		array('label' => 'Kebab', 'count' => 1),
	));
	$approval = array('title' => 'Discount 10%', 'outcome' => 'approved', 'open' => false);

	$messages = array(
		workspace_channel_export_test_message(1, 'Ali Veli', $day, 'See <#order:1045>, <@user:12>.', array(
			'discussion' => array('title' => 'Shipping', 'messages' => array(
				workspace_channel_export_test_message(7, 'Ayşe Yılmaz', $day + 60, "Sent today.\nTracking follows."),
			)),
		)),
		workspace_channel_export_test_message(2, 'Ali Veli', $day + 120, 'Lunch?', array('poll' => $poll)),
		workspace_channel_export_test_message(3, 'Ali Veli', $day + 180, 'Discount 10%', array('approval' => $approval)),
		workspace_channel_export_test_message(4, 'Ali Veli', $day + 86400, 'Here it is', array(
			'file' => array('name' => 'quote [v2].pdf', 'url' => '/files/quote v2.pdf'),
		)),
	);

	$decisions = array(workspace_channel_export_test_message(9, 'Ali Veli', $day, "Ship from\nIzmir"));
	$files = array(workspace_channel_export_test_message(4, 'Ali Veli', $day + 86400, '', array(
		'file' => array('name' => 'quote [v2].pdf', 'url' => '/files/quote v2.pdf'),
	)));
	$head = array('channel' => 'customer-acme', 'range' => 'All messages', 'by' => 'Erdal', 'at' => $day);

	$out = ws_channel_export_markdown($head, $messages, $decisions, $files, $refs, 'https://shop.test');

	pg_assert_contains("# customer-acme\n", $out, 'the channel name heads it');
	pg_assert_contains('Range: All messages', $out, 'the range');
	pg_assert_contains('Exported by Erdal on 05.11.2026 09:30', $out, 'who exported and when');
	pg_assert_contains('- 05.11.2026 · Ali Veli: Ship from Izmir', $out, 'a decision on one line');
	pg_assert_contains("### 05.11.2026\n\n**Ali Veli** · 09:30\nSee [Order #1045](https://shop.test/pinegrap/view_order.php?id=1045), @Ayşe Yılmaz.", $out, 'tags written out, the link made absolute');
	pg_assert_contains("> **Discussion: Shipping**\n>\n> **Ayşe Yılmaz** · 05.11.2026 09:31\n> Sent today.\n> Tracking follows.", $out, 'the discussion quoted under its message');
	pg_assert_contains('Poll (closed): Lunch? — Pizza 3 · Kebab 1', $out, 'a poll as one line with its outcome');
	pg_assert_contains('Approved: Discount 10%', $out, 'an approval as its outcome');
	pg_assert_contains("### 06.11.2026", $out, 'a new day gets its heading');
	pg_assert_contains("Here it is\n\n[quote (v2).pdf](https://shop.test/files/quote%20v2.pdf)", $out, 'a file as its name and link');
	pg_assert_contains("## Files\n\n- [quote (v2).pdf](https://shop.test/files/quote%20v2.pdf) — Ali Veli, 06.11.2026", $out, 'the file list at the end');
	pg_assert_true(strpos($out, '## Decisions') < strpos($out, '## Messages'), 'decisions before the messages');
	pg_assert_true(strpos($out, '## Messages') < strpos($out, '## Files'), 'files after the messages');
}

function test_workspace_channel_export_markdown_empty_range()
{
	$head = array('channel' => 'general', 'range' => 'x', 'by' => 'Erdal', 'at' => 0);
	$out = ws_channel_export_markdown($head, array(), array(), array(), array());

	pg_assert_contains("## Messages\n\nNo messages in this range.", $out, 'an empty range says so');
	pg_assert_false(strpos($out, '## Decisions') !== false, 'no empty decisions section');
	pg_assert_false(strpos($out, '## Files') !== false, 'no empty file list');
}

function test_workspace_channel_export_approval_waiting_and_name()
{
	pg_assert_same('Approval request: Price (waiting)', ws_channel_export_approval_line(array('title' => 'Price', 'outcome' => '', 'open' => true)), 'an open request waits');
	pg_assert_same('Rejected: Price', ws_channel_export_approval_line(array('title' => 'Price', 'outcome' => 'rejected', 'open' => false)), 'a refused one');
	pg_assert_same('a-b-' . date('Y-m-d'), ws_channel_export_name('a/b'), 'a slash made safe in the file name');
	pg_assert_same('channel-' . date('Y-m-d'), ws_channel_export_name('::'), 'nothing left: a plain name');
}

// A task posted to the channel is one line: its number, title, status, due
// date and people; one the reader may not see is its number only, as its
// card on the screen. The due date is a fixed day, never "Today".
function test_workspace_channel_export_task_line()
{
	pg_assert_same('Task: T-44 · Write the brief · To do · Due: 15.11.2026 · Ayşe Yılmaz, Ali Veli', ws_channel_export_task_line(array(
		'number' => 'T-44', 'title' => 'Write the brief ', 'status' => 'To do', 'due' => '15.11.2026', 'people' => array('Ayşe Yılmaz', 'Ali Veli'),
	)), 'every part');
	pg_assert_same('Task: T-45 · Call back · Done', ws_channel_export_task_line(array(
		'number' => 'T-45', 'title' => 'Call back', 'status' => 'Done', 'due' => '', 'people' => array(),
	)), 'no due date and nobody on it');
	pg_assert_same('Task: T-46', ws_channel_export_task_line(array('number' => 'T-46', 'hidden' => true)), 'a task the reader may not see');
	pg_assert_same('Task: T-47 · Proofs · Copy (In progress)', ws_channel_export_task_line(array(
		'number' => 'T-47', 'title' => 'Proofs', 'status' => 'In progress', 'column' => 'Copy', 'due' => '', 'people' => array(),
	)), 'a board column of its own named before the status');
	pg_assert_same('Task: T-48 · Proofs · In progress', ws_channel_export_task_line(array(
		'number' => 'T-48', 'title' => 'Proofs', 'status' => 'In progress', 'column' => ' ', 'due' => '', 'people' => array(),
	)), 'a column that says no more than the status adds nothing');

	pg_assert_same('15.11.2026', ws_channel_export_task_due(array('due_date' => '2026-11-15', 'due_time' => '')), 'a day');
	pg_assert_same('15.11.2026 09:30', ws_channel_export_task_due(array('due_date' => '2026-11-15', 'due_time' => '09:30:00')), 'a day and its time');
	pg_assert_same('', ws_channel_export_task_due(array('due_date' => '0000-00-00')), 'the empty date');
	pg_assert_same('', ws_channel_export_task_due(array('due_date' => null, 'due_time' => null)), 'no date');
}

// A task message has no text of its own: the Markdown carries the task's
// line under the head, in a discussion as well; the print page draws its
// card (task_html). The export reads the tasks for the messages it holds.
function test_workspace_channel_export_markdown_writes_a_task_message()
{
	$day = mktime(1, 44, 0, 11, 12, 2026);
	$messages = array(
		workspace_channel_export_test_message(1, 'Erdal Güral', $day, '', array('kind' => 'task', 'task_id' => 44, 'task' => array(
			'number' => 'T-44', 'title' => 'Write the brief', 'status' => 'To do', 'due' => '', 'people' => array('Ayşe Yılmaz'),
		))),
		workspace_channel_export_test_message(2, 'Erdal Güral', $day + 60, 'Who takes it?', array('discussion' => array('title' => 'Brief', 'messages' => array(
			workspace_channel_export_test_message(3, 'Ayşe Yılmaz', $day + 120, '', array('kind' => 'task', 'task_id' => 45, 'task' => array('number' => 'T-45', 'hidden' => true))),
		)))),
		workspace_channel_export_test_message(4, 'Ali Veli', $day + 180, 'From the call', array('kind' => 'task', 'task_id' => 46, 'task' => array(
			'number' => 'T-46', 'title' => 'Send the quote', 'status' => 'In progress', 'due' => '13.11.2026', 'people' => array(),
		))),
	);
	$head = array('channel' => 'general', 'range' => 'All messages', 'by' => 'Erdal', 'at' => $day);
	$out = ws_channel_export_markdown($head, $messages, array(), array(), array());

	pg_assert_contains("**Erdal Güral** · 01:44\nTask: T-44 · Write the brief · To do · Ayşe Yılmaz\n", $out, 'the task under its head');
	pg_assert_contains("> **Ayşe Yılmaz** · 12.11.2026 01:46\n> Task: T-45\n", $out, 'in a discussion, a hidden task by its number');
	pg_assert_contains("**Ali Veli** · 01:47\nFrom the call\n\nTask: T-46 · Send the quote · In progress · Due: 13.11.2026\n", $out, 'a text and its task');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_export.php');
	pg_assert_contains('$messages = ws_channel_export_tasks($viewer, $messages);', $source, 'the export reads the tasks');
	pg_assert_contains("if (!ws_can_see_task(\$viewer, \$task, \$on)) {\n            \$lines[\$task_id] = array('number' => ws_task_number(\$task_id), 'hidden' => true);", $source, 'a hidden task keeps its number only');
	pg_assert_contains("\$html .= '<div class=\"body ws-body\">' . (string) \$message['task_html'] . '</div>';", $source, 'the print page draws the card');
}

function test_workspace_channel_export_print_poll_question_escaped_once()
{
	$message = workspace_channel_export_test_message(1, 'Erdal', mktime(10, 0, 0, 11, 12, 2026), 'R&D budget?', array(
		'html' => '<p>R&amp;D budget &lt;2027&gt;?</p>',
		'poll' => array('options' => array(array('label' => 'Yes', 'count' => 2))),
	));
	$html = ws_channel_export_print_message($message, 'H:i');

	pg_assert_contains('Poll: R&amp;D budget &lt;2027&gt;? — Yes 2', $html, 'the question is escaped once');
	pg_assert_false(strpos($html, '&amp;amp;') !== false, 'no entity is escaped twice');
}

function test_workspace_channel_export_range_last_day_on_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	// 25 October 2026 has 25 hours there, 29 March 2026 has 23.
	$long = ws_channel_export_range('2026-10-25', '2026-10-25');
	$short = ws_channel_export_range('', '2026-03-29');

	date_default_timezone_set($zone);

	pg_assert_same(90000 - 1, $long['to'] - $long['from'], 'the 25-hour day counts to its end');
	pg_assert_same('2026-03-29 23:59:59', (new DateTime('@' . $short['to']))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i:s'), 'the 23-hour day ends that day');
}

function test_workspace_channel_export_file_rows_read_past_one_page()
{
	// 700 files, one an hour, newest first as ws_channel_file_rows() reads them.
	$start = mktime(0, 0, 0, 1, 1, 2026);
	$all = array();

	for ($id = 700; $id >= 1; $id--) {
		$all[] = array('id' => $id, 'created_at' => $start + $id * 3600);
	}

	$read = function ($before, $limit) use ($all) {
		$rows = array_values(array_filter($all, function ($row) use ($before) {
			return ($before === 0) || ($row['id'] < $before);
		}));

		return array_slice($rows, 0, $limit);
	};

	$rows = ws_channel_export_file_rows($read, 0, 0);
	pg_assert_same(700, count($rows), 'every file of the channel, not the newest page alone');
	pg_assert_same(700, $rows[0]['id'], 'newest first');

	$rows = ws_channel_export_file_rows($read, $start + 10 * 3600, $start + 20 * 3600);
	pg_assert_same(range(20, 10), array_column($rows, 'id'), 'an old range keeps its files');
}

// A range that ended long ago starts reading at its end: the newer files are
// not read page by page first.
function test_workspace_channel_export_file_rows_start_at_the_range_end()
{
	$start = mktime(0, 0, 0, 1, 1, 2026);
	$asked = array();
	$read = function ($before, $limit) use ($start, &$asked) {
		$asked[] = $before;
		$rows = array();

		for ($id = (($before > 0) ? $before - 1 : 700); ($id >= 1) && (count($rows) < $limit); $id--) {
			$rows[] = array('id' => $id, 'created_at' => $start + $id * 3600);
		}

		return $rows;
	};

	$rows = ws_channel_export_file_rows($read, $start + 10 * 3600, $start + 20 * 3600, 21);
	pg_assert_same(range(20, 10), array_column($rows, 'id'), 'the range kept');
	pg_assert_same(array(21), $asked, 'one read, from the end of the range');
}

// An MCP agent's answer is kept with a first line telling who answered
// through which tool; the screen draws the text after it under the agent's
// name, and so does the export.
function test_workspace_channel_export_agent_answer_body()
{
	$row = array('sender_kind' => 'user', 'body' => "Answered by `search` for Ayşe\nThe stock is 12.");

	pg_assert_same('The stock is 12.', ws_channel_export_row_body($row, array('sender_kind' => 'app')), 'the answer drawn under the agent');
	pg_assert_same($row['body'], ws_channel_export_row_body($row, array('sender_kind' => 'user')), 'a person\'s message as stored');
	pg_assert_same('Hi', ws_channel_export_row_body(array('sender_kind' => 'app', 'body' => 'Hi'), array('sender_kind' => 'app')), 'an application\'s own message as stored');
}

// A cleared channel: the export holds the current conversation only, in all
// three parts, and its range line says so.
function workspace_channel_export_test_collect($floor, $from = '', $to = '')
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$floor = ' . (int) $floor . ';
function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) $text["vars"] as $i => $var) { $text["string"] = str_replace("{var:" . ($i + 1) . "}", $var, $text["string"]); } return $text["string"]; }
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function h($text) { return $text; }
function e($text) { return $text; }
function ws_channel_floor($id) { global $floor; return $floor; }
// Ten messages, one a day from 1 March 2026: 2 and 8 decisions, 3 and 9 files.
function held($after, $ids) {
	$rows = array();
	foreach (array_reverse($ids) as $id) {
		if ($id > $after) { $rows[] = array("id" => $id, "channel_id" => 1, "sender_kind" => "user", "body" => "m" . $id, "deleted_at" => 0, "created_at" => mktime(12, 0, 0, 3, $id, 2026)); }
	}
	return $rows;
}
function db_value($sql) {
	preg_match("/created_at <= \'(\d+)\'/", $sql, $match);
	foreach (held(0, range(1, 10)) as $row) { if ($row["created_at"] <= (int) $match[1]) { return $row["id"]; } }
	return 0;
}
function db_items($sql) { return array(); }
function ws_messages_page($channel_id, $before = 0, $limit = 50) {
	return array_reverse(array_filter(held(ws_channel_floor(1), range(1, 10)), function ($row) use ($before) { return ($before === 0) || ($row["id"] < $before); }));
}
function ws_message_payloads($viewer, $rows) {
	return array_map(function ($row) { return array("id" => $row["id"], "timestamp" => $row["created_at"], "sender_kind" => "user", "deleted" => false); }, $rows);
}
function ws_channel_decisions($viewer, $channel_id, $channel_ids = null, $limit = 5000, $after = 0) { return ws_message_payloads($viewer, held($after, array(2, 8))); }
function ws_channel_file_rows($channel_id, $before = 0, $limit = 300, $after = 0) {
	return array_values(array_filter(held($after, array(3, 9)), function ($row) use ($before) { return ($before === 0) || ($row["id"] < $before); }));
}
function ws_tokens($text) { return array(); }
function ws_refs_resolve($viewer, $tokens) { return array(); }
function ws_rows_as_read($viewer, $rows) { return $rows; }
require $pg_dir . "/includes/workspace/channel_export.php";
$range = ws_channel_export_range("' . $from . '", "' . $to . '");
$export = ws_channel_export_collect(array("id" => 7), array("id" => 1), $range);
echo json_encode(array(array_column($export["messages"], "id"), array_column($export["decisions"], "id"), array_column($export["files"], "id"), ws_channel_export_range_label($range)));');
}

function test_workspace_channel_export_cleared_channel_holds_the_current_conversation()
{
	$never = workspace_channel_export_test_collect(0);

	if ($never === null) {
		return;
	}

	pg_assert_same(array(range(1, 10), array(2, 8), array(3, 9), 'All messages'), $never, 'never cleared: everything, and nothing about versions');
	pg_assert_same(
		array(range(6, 10), array(8), array(9), 'The current conversation; earlier versions are left out'),
		workspace_channel_export_test_collect(5),
		'cleared: the three parts start after the clear, and the head says so'
	);
	pg_assert_same(
		array(array(6, 7, 8), array(8), array(), '02.03.2026 – 08.03.2026 (the current conversation; earlier versions are left out)'),
		workspace_channel_export_test_collect(5, '2026-03-02', '2026-03-08'),
		'with dates over the clear'
	);
	pg_assert_same(
		array(array(), array(), array(), 'Messages up to 04.03.2026 (the current conversation; earlier versions are left out)'),
		workspace_channel_export_test_collect(5, '', '2026-03-04'),
		'dates before the clear hold nothing'
	);
	pg_assert_same('02.03.2026 – 08.03.2026', workspace_channel_export_test_collect(0, '2026-03-02', '2026-03-08')[3], 'dates of a channel never cleared');
}

// Only the export starts the two lists after the clear; the Decisions and
// Files tabs ask for every version's.
function test_workspace_channel_export_lists_start_after_a_message()
{
	$asked = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
$asked = array();
function db_items($sql) { global $asked; $asked[] = (strpos($sql, "id > \'5\'") !== false); return array(); }
function ws_interact_ready() { return true; }
function pg_schema_has($table, $column = "") { return true; }
function ws_poll_again_ready() { return true; }
require $pg_dir . "/includes/workspace/agent_question.php";
require $pg_dir . "/includes/workspace/messages.php";
ws_channel_decision_rows(array(1), 0, 10);
ws_channel_file_rows(1);
ws_channel_decision_rows(array(1), 0, 10, 5);
ws_channel_file_rows(1, 0, 10, 5);
echo json_encode($asked);');

	if ($asked === null) {
		return;
	}

	pg_assert_same(array(false, false, false, true, true, true), $asked, 'decisions, answered agent questions and files');
}

// The collect marks the range, so every way out names it only afterwards.
function test_workspace_channel_export_every_way_out_names_the_range_after_the_read()
{
	foreach (array('workspace_channel_export.php', 'includes/workspace/api_channel_reads.php') as $path) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
		$read = strpos($source, 'ws_channel_export_collect($viewer, $channel, $range)');
		$named = strpos($source, 'ws_channel_export_range_label($range)');

		pg_assert_true(($read !== false) && ($named !== false) && ($read < $named), $path);
	}
}

// A document lives on the answer's card alone: the export holds it, and the
// pictures beside it.
function test_workspace_channel_export_holds_what_an_answer_made()
{
	$picture = array('name' => 'sun [1].png', 'url' => '/sun.png', 'size' => '200 × 200', 'failed' => false);
	$message = array('id' => 1, 'timestamp' => 1767225600, 'sender' => array('name' => 'Pinegrap AI'), 'html' => 'Here.', 'body' => 'Here.', 'made' => array(
		'pictures'  => array($picture, array('name' => 'moon.png', 'size' => 'Not drawn: no panel tab was open.', 'failed' => true) + $picture),
		'videos'    => array(array('name' => 'clip.mp4', 'url' => '/clip.mp4')),
		'documents' => array(array('title' => 'Plan', 'text' => "# Autumn\n\nWarum nicht?", 'html' => '<h2>Autumn</h2>')),
	));

	pg_assert_same("Here.\n\n[sun (1).png](https://example.com/sun.png)\n\nmoon.png · Not drawn: no panel tab was open.\n\n[clip.mp4](https://example.com/clip.mp4)\n\n> **Plan**\n>\n> # Autumn\n>\n> Warum nicht?",
		ws_channel_export_text($message, array(), 'https://example.com'));

	$html = ws_channel_export_print_message($message, 'H:i');
	pg_assert_contains('<a href="/sun.png">sun [1].png</a>', $html);
	pg_assert_contains('Not drawn: no panel tab was open.', $html);
	pg_assert_contains('Plan</div><div class="body ws-body"><h2>Autumn</h2>', $html);
}
