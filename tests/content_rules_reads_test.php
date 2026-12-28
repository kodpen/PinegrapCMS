<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads that count as private material on a site with content
 * rules (includes/workspace/content_rules.php): a message's file, a file of
 * the person's own talk, a task by the channel it stands in, by every call
 * that gives one, and that a flow's job counts as before.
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
 * Whether an answer marks its request, over a made-up Workspace: channel 1 is
 * open, 2 private, 3 a direct message, 4 the talk asked in, 5 another talk, 6
 * a discussion of channel 1, 7 one of channel 2. Message N stands in channel
 * N; so does task N, and task 9 stands in none.
 *
 * @param string $name
 * @param array  $args
 * @param mixed  $result
 * @param array  $row    on top of a request asked in the talk 4
 * @return bool
 */
function pg_test_rules_read_counts($name, $args, $result, $row = array())
{
	static $made = false;
	static $request = 0;

	if (!$made) {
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
				preg_match("/id IN \\\\(([0-9, ]+)\\\\)/", $sql, $match);
				foreach (array_map("intval", explode(",", $match[1])) as $id) {
					$rows[] = array("id" => $id, "channel_id" => ($id === 9) ? 0 : $id);
				}
				return $rows;
			}
		';
		eval('namespace PgTestRulesReads;' . $own . implode("\n", pg_test_functions_followed(array('ws_content_rules_answer_read'), $own)));
		$made = true;
	}

	$row += array('id' => ++$request, 'channel_id' => 4);
	$state = array();
	\PgTestRulesReads\ws_content_rules_answer_read($row, $state, $name, $args, $result);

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

function test_content_rules_reads_a_job_counts_as_before()
{
	$job = array('assist_job_id' => 8);

	foreach (pg_test_rules_task_reads(2) as $call => $read) {
		pg_assert_false(pg_test_rules_read_counts($read[0], $read[1], $read[2], $job), $call);
	}

	\PgTestRulesReads\S::$jobs = array();
	pg_assert_true(pg_test_rules_read_counts('read_file', array('message' => 4), array('text' => 'x'), $job), 'every file');
	pg_assert_true(pg_test_rules_read_counts('view_image', array('file' => 'mug.png'), array('ok' => true), $job));
	pg_assert_same(array(8, 8), \PgTestRulesReads\S::$jobs);
}
