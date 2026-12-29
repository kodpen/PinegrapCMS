<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads that count as private material on a site with content
 * rules (includes/workspace/content_rules.php): a message's file, a file of
 * the person's own talk, a file by the message or the card it stands on, a
 * task by the channel it stands in, by every call that gives one, by a flow's
 * job, by what the request itself carries and by the place it was asked in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * content_rules.php's functions over a made-up Workspace, in a namespace of
 * their own: channel 1 is open, 2 private, 3 a direct message, 4 the talk
 * asked in, 5 another talk, 6 a discussion of channel 1, 7 one of channel 2.
 * Message N stands in channel N and carries file N; so does task N, and task
 * 9 stands in none. File 20 + N is on the card of task N, file 40 on a note,
 * file 50 in the file manager alone, file 60 in message 4 and message 2.
 */
function pg_test_rules_reads_make()
{
	static $made = false;

	if ($made) {
		return;
	}

	$own = '
		class S { public static $jobs = array(); }
		function ws_memory_outside_seen($id, $name, $args, $result) {}
		function ws_content_rules_job_mark($id) { S::$jobs[] = $id; }
		function ws_channel($id) {
			$kinds = array(1 => "public", 2 => "private", 3 => "direct", 4 => "assistant", 5 => "assistant", 6 => "thread", 7 => "thread");
			return isset($kinds[$id]) ? array("id" => $id, "kind" => $kinds[$id]) : null;
		}
		function ws_channel_is_thread($channel) { return is_array($channel) && ($channel["kind"] === "thread"); }
		function ws_thread_parent_channel($channel) { return ws_channel($channel["id"] - 5); }
		function ws_message($id) { return ws_channel($id) ? array("id" => $id, "channel_id" => $id) : null; }
		function db_items($sql) {
			$rows = array();
			if (preg_match("/FROM ws_messages WHERE file_id = ([0-9]+)/", $sql, $match)) {
				foreach (($match[1] === "60") ? array(4, 2) : array((int) $match[1]) as $id) {
					if (ws_channel($id)) {
						$rows[] = array("channel_id" => $id);
					}
				}
				return $rows;
			}
			if (preg_match("/FROM ws_refs .*ref_id = ([0-9]+)/", $sql, $match)) {
				$id = (int) $match[1];
				if ($id === 40) {
					return array(array("source_type" => "note", "source_id" => 1));
				}
				return (($id > 20) && ($id < 40)) ? array(array("source_type" => "task", "source_id" => $id - 20)) : array();
			}
			preg_match("/FROM ws_tasks WHERE id IN \\\\(([0-9, ]+)\\\\)/", $sql, $match);
			foreach (array_map("intval", explode(",", $match[1])) as $id) {
				$rows[] = array("id" => $id, "channel_id" => ($id === 9) ? 0 : $id);
			}
			return $rows;
		}
		function ws_tokens($body) { return \\ws_tokens($body); }
	';
	eval('namespace PgTestRulesReads;' . $own . implode("\n", pg_test_functions_followed(array('ws_content_rules_answer_read', 'ws_content_rules_told', 'ws_content_rules_private_place'), $own)));
	$made = true;
}

/**
 * Whether an answer marks its request.
 *
 * @param string $name
 * @param array  $args
 * @param mixed  $result
 * @param array  $row    on top of a request asked in the talk 4
 * @return bool
 */
function pg_test_rules_read_counts($name, $args, $result, $row = array())
{
	static $request = 0;

	pg_test_rules_reads_make();
	$row += array('id' => ++$request, 'channel_id' => 4);
	$state = array();
	\PgTestRulesReads\ws_content_rules_answer_read($row, $state, $name, $args, $result);

	$noted = \PgTestRulesReads\ws_content_rules_private_read($row['id']);
	pg_assert_same($noted, !empty($state['read_private']), 'the run and the conversation say the same');

	return $noted;
}

/**
 * Whether what a request carries marks it before any tool is called.
 *
 * @param string  $text  its words, tags as they are written
 * @param array[] $files the pictures its turns show
 * @param array   $row   on top of a request asked in the talk 4
 * @param int[]   $from  the channels of the forwarded copies told with it
 * @return bool
 */
function pg_test_rules_told_counts($text, $files = array(), $row = array(), $from = array())
{
	static $request = 1000;

	pg_test_rules_reads_make();
	$row += array('id' => ++$request, 'channel_id' => 4);
	$state = array('request' => $text) + ($files ? array('images' => array(array('at' => 1, 'files' => $files))) : array()) + ($from ? array('forwarded_from' => $from) : array());
	\PgTestRulesReads\ws_content_rules_told($row, $state);

	$noted = \PgTestRulesReads\ws_content_rules_private_read($row['id']);
	pg_assert_same($noted, !empty($state['read_private']), 'the run and the conversation say the same');

	return $noted;
}

function test_content_rules_reads_a_messages_file_counts()
{
	foreach (array(1 => 'an open channel', 2 => 'a private one', 3 => 'a direct message', 5 => 'another talk', 6 => 'a discussion') as $id => $where) {
		pg_assert_true(pg_test_rules_read_counts('read_file', array('message' => $id), array('message' => $id, 'text' => 'x')), 'a file of ' . $where);
		pg_assert_true(pg_test_rules_read_counts('view_image', array('message_id' => $id), array('ok' => true)), 'a picture of ' . $where);
	}

	pg_assert_true(pg_test_rules_read_counts('read_file', array('message' => 1), array('text' => 'x'), array('channel_id' => 1)), 'asked in the same open channel');
}

function test_content_rules_reads_a_file_of_the_same_talk_does_not()
{
	pg_assert_false(pg_test_rules_read_counts('read_file', array('message' => 4), array('message' => 4, 'text' => 'x')));
	pg_assert_false(pg_test_rules_read_counts('view_image', array('message_id' => 4), array('ok' => true)));
	pg_assert_false(pg_test_rules_read_counts('view_image', array('message_id' => 4, 'file' => ' '), array('ok' => true)), 'an empty file name');
	pg_assert_false(ws_content_rules_private_place(array('channel_id' => 4), array('kind' => 'assistant')), 'nor the talk by its place');
}

function test_content_rules_reads_a_site_picture_or_a_refusal_does_not()
{
	pg_assert_false(pg_test_rules_read_counts('view_image', array('file' => 'mug.png', 'message_id' => 2), array('ok' => true)), 'the file name is what is shown');
	pg_assert_false(pg_test_rules_read_counts('read_file', array('message' => 2), array('error' => 'No file.')));
	pg_assert_false(pg_test_rules_read_counts('view_image', array('message_id' => 2), array('error' => 'No picture.')));
	pg_assert_false(pg_test_rules_read_counts('read_task', array('id' => 2), array('error' => 'No task.')));
}

/**
 * Each call that gives a task, with its answer for a number.
 *
 * @param int $id
 * @return array[] name, args, result
 */
function pg_test_rules_task_reads($id)
{
	$tag = '<#task:' . $id . '>';

	return array(
		'read_task'        => array('read_task', array('id' => $id), array('tag' => $tag, 'title' => 'x')),
		'read_record'      => array('read_record', array('type' => 'Task', 'id' => (string) $id), array('name' => 'x')),
		'search_records'   => array('search_records', array('type' => 'all', 'query' => 'x'), array('results' => array(array('tag' => '<#product:3>'), array('tag' => $tag)))),
		'outside_filters'  => array('search_records', array('type' => 'task'), array('results' => array(), 'outside_filters' => array(array('tag' => $tag)))),
		'list_waiting'     => array('list_waiting', array(), array('inbox' => array(array('task' => $tag)))),
		'task_parts'       => array('read_module', array('kind' => 'task_parts', 'id' => $id), array('kind' => 'task_parts', 'read' => array('task' => $tag, 'data' => array()))),
		'task_bin'         => array('read_module', array('kind' => 'task_bin'), array('kind' => 'task_bin', 'read' => array('data' => array(array('id' => $id, 'title' => 'x'))))),
		'time_entries'     => array('read_module', array('kind' => 'time_entries'), array('kind' => 'time_entries', 'read' => array('data' => array(array('id' => 2, 'task' => array('id' => $id, 'title' => 'x', 'visible' => true)))))),
	);
}

function test_content_rules_reads_a_task_counts_by_its_channel()
{
	foreach (array(2 => 'a private channel', 3 => 'a direct message', 7 => 'a discussion of a private channel', 9 => 'no channel', 12 => 'a channel that is gone') as $id => $where) {
		foreach (pg_test_rules_task_reads($id) as $call => $read) {
			pg_assert_true(pg_test_rules_read_counts($read[0], $read[1], $read[2]), $call . ': a task of ' . $where);
		}
	}
}

function test_content_rules_reads_a_task_of_an_open_channel_does_not()
{
	foreach (array(1 => 'an open channel', 6 => 'a discussion of one') as $id => $where) {
		foreach (pg_test_rules_task_reads($id) as $call => $read) {
			pg_assert_false(pg_test_rules_read_counts($read[0], $read[1], $read[2]), $call . ': a task of ' . $where);
		}
	}

	$both = array('results' => array(array('tag' => '<#task:1>'), array('tag' => '<#task:2>')));
	pg_assert_true(pg_test_rules_read_counts('search_records', array('type' => 'task'), $both), 'one private task among open ones');
}

function test_content_rules_reads_a_task_only_mentioned_or_proposed_does_not()
{
	pg_assert_false(pg_test_rules_read_counts('read_record', array('type' => 'product', 'id' => 2), array('fields' => array('notes' => 'see "<#task:2>" first'))), 'a mention in a text');
	pg_assert_false(pg_test_rules_read_counts('propose_change', array('type' => 'task', 'id' => 2), array('ok' => true, 'about' => '<#task:2>')), 'a proposal reads nothing');
	pg_assert_false(pg_test_rules_read_counts('read_record', array('type' => 'product', 'id' => 2), array('name' => 'Mug')), 'a product');
}

/**
 * Each call that gives a file by its number.
 *
 * @param int $id
 * @return array[] name, args, result
 */
function pg_test_rules_file_reads($id)
{
	return array(
		'read_record' => array('read_record', array('type' => 'file', 'id' => $id), array('tag' => '<#file:' . $id . '>', 'fields' => array('content' => 'x'))),
		'board_file'  => array('read_module', array('kind' => 'board_file', 'of_id' => (string) $id), array('kind' => 'board_file', 'read' => array('board' => 'x'))),
		'files'       => array('read_site', array('kind' => 'files', 'id' => $id), array('kind' => 'files', 'read' => array('id' => $id))),
		'artifacts'   => array('read_site', array('kind' => 'artifacts', 'id' => $id), array('kind' => 'artifacts', 'read' => array('id' => $id))),
	);
}

function test_content_rules_reads_a_file_counts_by_where_it_stands()
{
	$counts = array(1 => 'a message of an open channel', 2 => 'one of a private channel', 5 => 'one of another talk', 22 => 'a card of a private channel', 23 => 'a card of a direct message',
		29 => 'a card of no channel', 40 => 'a note');

	foreach (array(array(), array('assist_job_id' => 8, 'channel_id' => 0)) as $row) {
		foreach ($counts as $id => $where) {
			foreach (pg_test_rules_file_reads($id) as $call => $read) {
				pg_assert_true(pg_test_rules_read_counts($read[0], $read[1], $read[2], $row), $call . ': a file of ' . $where);
			}
		}

		foreach (array(21 => 'a card of an open channel', 26 => 'a card of a discussion of one', 50 => 'the file manager') as $id => $where) {
			foreach (pg_test_rules_file_reads($id) as $call => $read) {
				pg_assert_false(pg_test_rules_read_counts($read[0], $read[1], $read[2], $row), $call . ': a file of ' . $where);
			}
		}
	}

	foreach (array(4, 60) as $id) {
		foreach (pg_test_rules_file_reads($id) as $call => $read) {
			pg_assert_false(pg_test_rules_read_counts($read[0], $read[1], $read[2]), $call . ': a file of the talk asked in');
		}
	}

	pg_assert_false(pg_test_rules_read_counts('read_site', array('kind' => 'products', 'id' => 2), array('kind' => 'products')), 'a product of the same number');
	pg_assert_false(pg_test_rules_read_counts('read_record', array('type' => 'file', 'id' => 2), array('error' => 'No file.')), 'a refusal');
}

function test_content_rules_reads_a_file_named_by_its_message_counts_by_every_call()
{
	$reads = array(
		'board_file'     => array('read_module', array('kind' => 'board_file'), 'id'),
		'read_canvas'    => array('read_canvas', array(), 'message_id'),
		'read_live_page' => array('read_live_page', array(), 'message_id'),
	);

	foreach ($reads as $call => $read) {
		foreach (array(1, 2, 3, 5) as $id) {
			pg_assert_true(pg_test_rules_read_counts($read[0], $read[1] + array($read[2] => $id), array('ok' => true)), $call . ' of message ' . $id);
			pg_assert_true(pg_test_rules_read_counts($read[0], $read[1] + array($read[2] => $id), array('ok' => true), array('assist_job_id' => 8, 'channel_id' => 0)), $call . ' by a job');
		}

		pg_assert_false(pg_test_rules_read_counts($read[0], $read[1] + array($read[2] => 4), array('ok' => true)), $call . ' of the same talk');
	}
}

function test_content_rules_reads_a_picture_the_request_shows_counts_as_its_call()
{
	foreach (array(1 => 'an open channel', 2 => 'a private one', 5 => 'another talk') as $id => $where) {
		pg_assert_true(pg_test_rules_told_counts('Look', array(array('message_id' => $id, 'file_id' => $id, 'name' => 'a.png'))), $where);
	}

	pg_assert_false(pg_test_rules_told_counts('Look', array(array('message_id' => 4, 'file_id' => 4, 'name' => 'a.png'))), 'the talk asked in');
	pg_assert_false(pg_test_rules_told_counts('Look', array(array('message_id' => 4, 'file_id' => 0, 'name' => 'screen'))), 'the screen it was sent with');
	pg_assert_false(pg_test_rules_told_counts('Look', array(array('message_id' => 0, 'file_id' => 50, 'name' => 'mug.png', 'site' => 1))), 'a picture visitors see');
	pg_assert_false(pg_test_rules_told_counts('Look', array(array('message_id' => 0, 'file_id' => 0, 'name' => 'look', 'look' => 'x'))), 'a look at a page');
}

function test_content_rules_reads_a_tagged_record_counts_as_its_call()
{
	foreach (array('plan:3', 'message:1', 'channel:1', 'task:2', 'task:3', 'task:7', 'task:9', 'file:2', 'file:22', 'file:40') as $tag) {
		pg_assert_true(pg_test_rules_told_counts('Write a post from <#' . $tag . '>'), $tag);
	}

	foreach (array('product:2', 'page:2', 'task:1', 'task:6', 'file:4', 'file:21', 'file:50') as $tag) {
		pg_assert_false(pg_test_rules_told_counts('Write a post from <#' . $tag . '>'), $tag);
	}

	pg_assert_false(pg_test_rules_told_counts('Ask <@user:2> about task 2'), 'a person, and words');
	pg_assert_true(pg_test_rules_told_counts('<#product:2> and <#task:1>, then <#task:2>'), 'one private record among open ones');
}

function test_content_rules_reads_a_forwarded_copy_counts_by_where_it_came_from()
{
	foreach (array(4 => 'the talk', 1 => 'an open channel') as $asked_in => $where) {
		$row = array('channel_id' => $asked_in);

		foreach (array(2 => 'a private channel', 3 => 'a direct message', 5 => 'another talk', 7 => 'a discussion of a private channel', 12 => 'a channel that is gone', 0 => 'no channel') as $id => $from) {
			pg_assert_true(pg_test_rules_told_counts('Look', array(), $row, array($id)), 'in ' . $where . ', from ' . $from);
			pg_assert_true(pg_test_rules_told_counts('Look', array(), $row, array(1, $id)), 'in ' . $where . ', from an open channel and ' . $from);
		}

		foreach (array(1 => 'an open channel', 6 => 'a discussion of one') as $id => $from) {
			pg_assert_false(pg_test_rules_told_counts('Look', array(), $row, array($id)), 'in ' . $where . ', from ' . $from);
		}
	}

	pg_assert_false(pg_test_rules_told_counts('Look', array(), array(), array(4)), 'from the talk asked in');
	pg_assert_true(pg_test_rules_told_counts('Look', array(), array('channel_id' => 1), array(4)), 'from a talk, asked in a channel');
	pg_assert_false(pg_test_rules_told_counts('Look', array(), array('assist_job_id' => 8), array(2)), 'a job is not judged by its brief');
}

// A channel read by a call notes its copies at once: a change of the same turn
// is stored after it.
function test_content_rules_reads_a_copy_in_a_channel_that_was_read_counts()
{
	pg_test_rules_reads_make();

	foreach (array(2 => true, 1 => false) as $from => $counts) {
		$state = array('forwarded_from' => array($from));
		\PgTestRulesReads\ws_content_rules_answer_read(array('id' => 2000 + $from, 'channel_id' => 1), $state, 'read_channel', array(), array('channel' => 'x'));
		pg_assert_same($counts, !empty($state['read_private']));
		pg_assert_same($counts, \PgTestRulesReads\ws_content_rules_private_read(2000 + $from));
	}
}

function test_content_rules_reads_what_a_job_is_handed_is_not_judged_here()
{
	pg_assert_false(pg_test_rules_told_counts('<#task:2>', array(array('message_id' => 2, 'file_id' => 2, 'name' => 'a.png')), array('assist_job_id' => 8)));
}

function test_content_rules_reads_a_request_on_a_task_counts_by_the_tasks_place()
{
	pg_test_rules_reads_make();

	foreach (array(2 => 'a private channel', 3 => 'a direct message', 7 => 'a discussion of a private channel', 9 => 'no channel') as $id => $where) {
		pg_assert_true(\PgTestRulesReads\ws_content_rules_private_place(array('task_id' => $id), null), 'a task of ' . $where);
	}

	foreach (array(1 => 'an open channel', 6 => 'a discussion of one') as $id => $where) {
		pg_assert_false(\PgTestRulesReads\ws_content_rules_private_place(array('task_id' => $id), null), 'a task of ' . $where);
	}

	pg_assert_false(\PgTestRulesReads\ws_content_rules_private_place(array('task_id' => 2, 'assist_job_id' => 8), null), 'a job');
}

function test_content_rules_reads_a_task_a_job_read_marks_the_job()
{
	$job = array('assist_job_id' => 8);
	pg_test_rules_reads_make();

	foreach (array(2, 3, 7, 9, 12) as $id) {
		foreach (pg_test_rules_task_reads($id) as $call => $read) {
			\PgTestRulesReads\S::$jobs = array();
			pg_assert_true(pg_test_rules_read_counts($read[0], $read[1], $read[2], $job), $call . ', task ' . $id);
			pg_assert_same(array(8), \PgTestRulesReads\S::$jobs, $call . ', task ' . $id);
		}
	}

	\PgTestRulesReads\S::$jobs = array();

	foreach (array(1, 6) as $id) {
		foreach (pg_test_rules_task_reads($id) as $call => $read) {
			pg_assert_false(pg_test_rules_read_counts($read[0], $read[1], $read[2], $job), $call . ', open task ' . $id);
		}
	}

	pg_assert_same(array(), \PgTestRulesReads\S::$jobs);
}

function test_content_rules_reads_every_file_counts_for_a_job()
{
	$job = array('assist_job_id' => 8);
	pg_test_rules_reads_make();
	\PgTestRulesReads\S::$jobs = array();
	pg_assert_true(pg_test_rules_read_counts('read_file', array('message' => 4), array('text' => 'x'), $job));
	pg_assert_true(pg_test_rules_read_counts('view_image', array('file' => 'mug.png'), array('ok' => true), $job));
	pg_assert_same(array(8, 8), \PgTestRulesReads\S::$jobs);
}
