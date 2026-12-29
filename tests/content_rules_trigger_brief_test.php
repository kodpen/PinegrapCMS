<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the start of a flow hands a job on a site with content rules
 * (includes/workspace/content_rules.php): a message's text, a channel's name,
 * a task's words and a mail count as the call that would have read them, and
 * so does the result of a marked job of the same run, only where the job's
 * brief carries them, and the canvas names such a box.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * content_rules.php's functions over a made-up Workspace: channel 1 is open,
 * 2 private, 3 a direct message, 6 a discussion of channel 1, 7 one of 2.
 * Task N stands in channel N, task 9 in none.
 */
function pg_test_trigger_brief_make()
{
	static $made = false;

	if ($made) {
		return;
	}

	$own = '
		class S { public static $marked = array(); public static $over = 0; public static $assistant = "ai"; }
		function lang($text) { return is_array($text) ? strtr($text["string"], array("{var:1}" => $text["vars"][0])) : $text; }
		function ws_content_rules() { return "Write short."; }
		function ws_assist_site_settings() { return array("ceiling" => "apply"); }
		function function_exists($name) { return true; }
		function ws_message($id) { return $id ? array("id" => $id, "channel_id" => $id) : null; }
		function e($text) { return $text; }
		function ws_channel($id) {
			$kinds = array(1 => "public", 2 => "private", 3 => "direct", 6 => "thread", 7 => "thread");
			return isset($kinds[$id]) ? array("id" => $id, "kind" => $kinds[$id]) : null;
		}
		function ws_channel_is_thread($channel) { return is_array($channel) && ($channel["kind"] === "thread"); }
		function ws_thread_parent_channel($channel) { return ws_channel($channel["id"] - 5); }
		function ws_channel_is_assistant_talk($channel) { return false; }
		function db_items($sql) {
			$rows = array();
			if (strpos($sql, "FROM ws_flow_run_steps WHERE run_id = \'70\'") !== false) {
				return array(array("result" => S::$over ? "{\"data\":{\"over_private\":[1]}}" : "{\"text\":\"\"}"));
			}
			if (strpos($sql, "FROM ws_assist_jobs WHERE run_id = \'70\'") !== false) {
				foreach (S::$marked as $node => $mark) {
					if (strpos($sql, "\'" . $node . "\'") !== false) {
						$rows[] = array("assistant" => S::$assistant, "config" => $mark ? "{\"read_private\":1}" : "{}");
					}
				}
				return $rows;
			}
			preg_match("/FROM ws_tasks WHERE id IN \\\\(([0-9, ]+)\\\\)/", $sql, $match);
			foreach (array_map("intval", explode(",", $match[1])) as $id) {
				$rows[] = array("id" => $id, "channel_id" => ($id === 9) ? 0 : $id);
			}
			return $rows;
		}
	';
	$names = array('ws_content_rules_brief_private', 'ws_content_rules_flow_warnings');
	eval('namespace PgTestTriggerBrief;' . $own . implode("\n", pg_test_functions_followed($names, $own)));
	$made = true;
}

/**
 * Whether what started a run marks the job of a box.
 *
 * @param string  $instruction as the box holds it
 * @param array   $context     ws_flow_run_context()
 * @param array[] $nodes       other boxes of the graph
 * @param array   $values      what the start gives, when not a word a field
 * @param array[] $given       what the boxes before gave, by their id
 * @return bool
 */
function pg_test_trigger_brief_counts($instruction, $context, $nodes = array(), $values = null, $given = array())
{
	pg_test_trigger_brief_make();
	$start = $values ?? array_fill_keys(array('text', 'channel_name', 'author_name', 'author_id', 'channel_id', 'title', 'status',
		'stage_name', 'task_field_4', 'subject', 'customer', 'record_id', 'record_title', 'cell_1', 'guest', 'name'), 'word');

	return \PgTestTriggerBrief\ws_content_rules_brief_private($context, array('nodes' => $nodes), $instruction, array(WS_STEP_TRIGGER => $start) + $given, 70);
}

function pg_test_trigger_brief_mention($channel)
{
	return array('trigger' => 'mention', 'event' => 'workspace.flow.mentioned', 'event_payload' => array('channel_id' => $channel, 'message_id' => 8));
}

function pg_test_trigger_brief_task($id)
{
	return array('trigger' => 'event', 'event' => 'workspace.task.completed', 'event_payload' => array('id' => $id, 'channel_id' => $id));
}

function test_content_rules_trigger_brief_a_message_counts_by_its_channel()
{
	foreach (array(1 => false, 6 => false, 2 => true, 3 => true, 7 => true, 99 => true) as $channel => $counts) {
		$context = pg_test_trigger_brief_mention($channel);
		pg_assert_same($counts, pg_test_trigger_brief_counts('Write what {{trigger.text}} asks.', $context), 'the text, channel ' . $channel);
		pg_assert_same($counts, pg_test_trigger_brief_counts('For {{trigger.channel_name}}.', $context), 'the name, channel ' . $channel);
		pg_assert_false(pg_test_trigger_brief_counts('By {{trigger.author_name}}, {{trigger.author_id}}.', $context), 'the author alone, channel ' . $channel);
	}

	$join = array('trigger' => 'join', 'join_channel_id' => 2, 'newcomer' => 4);
	pg_assert_true(pg_test_trigger_brief_counts('Joined {{trigger.channel_name}}', $join));
	pg_assert_false(pg_test_trigger_brief_counts('Joined {{trigger.channel_name}}', array('join_channel_id' => 1) + $join));
}

function test_content_rules_trigger_brief_a_task_counts_by_its_own_rule()
{
	foreach (array(1 => false, 6 => false, 2 => true, 3 => true, 9 => true) as $task => $counts) {
		foreach (array('title', 'stage_name', 'task_field_4') as $field) {
			pg_assert_same($counts, pg_test_trigger_brief_counts('About {{trigger.' . $field . '}}', pg_test_trigger_brief_task($task)), $field . ' of task ' . $task);
		}

		pg_assert_false(pg_test_trigger_brief_counts('Task {{trigger.record_id}}, {{trigger.status}}', pg_test_trigger_brief_task($task)), 'its number and state');
	}
}

function test_content_rules_trigger_brief_a_mail_counts_and_a_record_does_not()
{
	pg_assert_true(pg_test_trigger_brief_counts('{{trigger.subject}}', array('trigger' => 'event', 'event' => 'workspace.mail.received', 'event_payload' => array('channel_id' => 1))));
	$guest = array('trigger' => 'event', 'event' => 'workspace.guest.message', 'event_payload' => array('channel_id' => 2));
	pg_assert_true(pg_test_trigger_brief_counts('{{trigger.text}}', $guest));
	pg_assert_false(pg_test_trigger_brief_counts('{{trigger.guest}}', $guest), 'who wrote it alone');
	pg_assert_false(pg_test_trigger_brief_counts('{{trigger.name}}', array('trigger' => 'event', 'event' => 'page.created', 'event_payload' => array('id' => 2))));
	pg_assert_false(pg_test_trigger_brief_counts('{{trigger.cell_1}}', array('trigger' => 'row', 'event_payload' => array('table_id' => 2))));
}

function test_content_rules_trigger_brief_only_what_the_brief_carries()
{
	$context = pg_test_trigger_brief_mention(2);
	pg_assert_false(pg_test_trigger_brief_counts('Write a page.', $context), 'the instruction reads no value');
	pg_assert_false(pg_test_trigger_brief_counts('{{trigger.text}}', $context, array(), array('text' => ' ')), 'the value came empty');
	pg_assert_true(pg_test_trigger_brief_counts('{{trigger.text|none}}', $context), 'with a stand-in');

	$box = function ($id, $rule, $a) {
		return array('id' => $id, 'kind' => 'value', 'config' => array('rule' => $rule, 'a' => $a, 'b' => '', 'c' => ''));
	};
	pg_assert_true(pg_test_trigger_brief_counts('{{node.b.value}}', $context, array($box('a', 'upper', '{{trigger.text}}'), $box('b', 'trim', '{{node.a.value}}'))), 'worked out by two value boxes');
	pg_assert_false(pg_test_trigger_brief_counts('{{node.a.value}}', $context, array($box('a', 'extract_number', '{{trigger.text}}'))), 'a number holds no words');
	pg_assert_false(pg_test_trigger_brief_counts('Go.', $context, array($box('a', 'upper', '{{trigger.text}}'))), 'a value box nothing reads');
	pg_assert_false(pg_test_trigger_brief_counts('{{node.a.value}}', $context, array($box('a', 'upper', '{{node.a.value}}'))), 'one that reads itself');

	$set = array('id' => 's', 'kind' => 'set_variable', 'config' => array('name' => 'last', 'op' => 'set', 'value' => '{{trigger.text}}'));
	pg_assert_false(pg_test_trigger_brief_counts('{{var.last}}', $context, array($set)), 'a variable goes by its own mark');
}

// The mark follows the words through the boxes of one run.
function test_content_rules_trigger_brief_a_result_counts_by_what_its_box_read()
{
	pg_test_trigger_brief_make();
	$quiet = array('trigger' => 'manual');
	$box = function ($id, $kind, $config = array()) {
		return array('id' => $id, 'kind' => $kind, 'config' => $config);
	};
	$job = $box('j', 'assist', array('instruction' => 'Read the notes.'));
	$gave = array('j' => array('text' => 'Looked at 2 records.', 'summary' => 'word', 'answer' => 'word', 'questions' => '', 'count' => '2', 'outcome' => 'done'));

	foreach (array(1 => true, 0 => false) as $mark => $counts) {
		\PgTestTriggerBrief\S::$marked = array('j' => $mark, 'other' => 1);

		foreach (array('summary', 'answer', 'text') as $field) {
			pg_assert_same($counts, pg_test_trigger_brief_counts('About {{node.j.' . $field . '}}', $quiet, array($job), null, $gave), $field . ', mark ' . $mark);
		}

		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.a.answer}}', $quiet, array($job, $box('a', 'ai', array('prompt' => 'Shorten', 'text' => '{{node.j.summary}}'))), null, $gave + array('a' => array('answer' => 'word'))), 'through Pinegrap AI, mark ' . $mark);
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.l.item}}', $quiet, array($job, $box('l', 'for_each', array('list' => '{{node.j.answer}}'))), null, $gave + array('l' => array('item' => 'word'))), 'an item of a loop over it, mark ' . $mark);
	}

	// A job whose assistant's reads are not seen here counts without a mark.
	\PgTestTriggerBrief\S::$marked = array('j' => 0);
	foreach (array('claude' => true, 'agent:4' => true, 'model:2' => false, 'mcp:3' => false, 'ai' => false) as $assistant => $counts) {
		\PgTestTriggerBrief\S::$assistant = $assistant;
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.j.summary}}', $quiet, array($job), null, $gave), 'the result of a job of ' . $assistant);
		pg_assert_false(pg_test_trigger_brief_counts('{{node.j.outcome}}', $quiet, array($job), null, $gave), 'its outcome, ' . $assistant);
	}
	\PgTestTriggerBrief\S::$assistant = 'ai';

	\PgTestTriggerBrief\S::$marked = array('j' => 1);
	pg_assert_false(pg_test_trigger_brief_counts('Go.', $quiet, array($job), null, $gave), 'the instruction carries nothing of it');
	pg_assert_false(pg_test_trigger_brief_counts('{{node.j.count}} {{node.j.outcome}}', $quiet, array($job), null, $gave), 'a number and an outcome');
	pg_assert_false(pg_test_trigger_brief_counts('{{node.j.questions}}', $quiet, array($job), null, $gave), 'it came empty');
	pg_assert_false(pg_test_trigger_brief_counts('{{node.m.text}}', $quiet, array($job, $box('m', 'email', array('body' => '{{node.j.answer}}'))), null, $gave + array('m' => array('text' => 'Sent.'))), 'a sentence that says what a box did');
	pg_assert_false(pg_test_trigger_brief_counts('{{node.r.field_a}}', $quiet, array($job, $box('r', 'record_get', array('id' => '{{node.j.answer}}'))), null, $gave + array('r' => array('field_a' => 'word'))), 'a record read from the site');

	pg_assert_false(pg_test_trigger_brief_counts('{{node.a.answer}}', $quiet, array($job, $box('a', 'ai', array('mode' => 'classify', 'text' => '{{node.j.answer}}'))), null, $gave + array('a' => array('answer' => 'word'))), 'a class the box lists');

	$ai = $box('a', 'ai', array('prompt' => 'Shorten', 'text' => '{{trigger.text}}'));
	foreach (array(1 => false, 2 => true) as $channel => $counts) {
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.a.answer}}', pg_test_trigger_brief_mention($channel), array($ai), null, array('a' => array('answer' => 'word'))), 'the start through Pinegrap AI, channel ' . $channel);
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.g.answer}}', $quiet, array($box('g', 'agent', array('prompt' => 'What now?'))), null, array('g' => array('answer' => 'word', 'message_id' => $channel))), 'an agent\'s answer, channel ' . $channel);
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.g.answer}}', $quiet, array($box('g', 'approval', array('title' => 'Go?', 'answer' => 'text'))), null, array('g' => array('answer' => 'word', 'message_id' => $channel))), 'an approval\'s answer, channel ' . $channel);
	}
}

// A variable's text carries its mark, from this run or one before it.
function test_content_rules_trigger_brief_a_variable_counts_by_its_mark()
{
	pg_test_trigger_brief_make();
	$quiet = array('trigger' => 'manual');
	$held = function ($marked, $text = 'word') {
		return array(WS_FLOW_VARIABLES_KEY => array('last' => $text, 'other' => 'word'), WS_FLOW_VARIABLES_PRIVATE => $marked ? array('last' => 1) : array());
	};
	$ai = array('id' => 'a', 'kind' => 'ai', 'config' => array('prompt' => 'Shorten', 'text' => '{{var.last}}'));
	$value = array('id' => 'v', 'kind' => 'value', 'config' => array('rule' => 'upper', 'a' => '{{var.last}}', 'b' => '', 'c' => ''));
	$set = array('id' => 's', 'kind' => 'set_variable', 'config' => array('name' => 'last', 'op' => 'set', 'value' => 'Clean.'));
	$answer = array('a' => array('answer' => 'word'));

	foreach (array(1 => true, 0 => false) as $mark => $counts) {
		\PgTestTriggerBrief\S::$over = 0;
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{var.last}}', $quiet, array(), null, $held($mark)), 'itself, mark ' . $mark);
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.v.value}}', $quiet, array($value), null, $held($mark)), 'through a value box, mark ' . $mark);
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.a.answer}}', $quiet, array($ai), null, $held($mark) + $answer), 'through Pinegrap AI, mark ' . $mark);
		// This run wrote over a text that was marked, or was not.
		\PgTestTriggerBrief\S::$over = $mark;
		pg_assert_same($counts, pg_test_trigger_brief_counts('{{node.a.answer}}', $quiet, array($ai, $set), null, $held(0) + $answer), 'read by a box before it was written over, mark ' . $mark);
		pg_assert_false(pg_test_trigger_brief_counts('{{var.last}} {{node.v.value}}', $quiet, array($value, $set), null, $held(0)), 'what it holds now, mark ' . $mark);
	}

	pg_assert_false(pg_test_trigger_brief_counts('{{var.other}}', $quiet, array(), null, $held(1)), 'another variable');
	pg_assert_false(pg_test_trigger_brief_counts('{{var.last}}', $quiet, array(), null, $held(1, '')), 'an empty one');
	\PgTestTriggerBrief\S::$over = 0;
}

// The mark is stored with a text alone, and in the same write as the text.
function test_content_rules_trigger_brief_the_mark_is_stored_with_the_text()
{
	pg_assert_true(ws_flow_variable_private(array('kind' => 'text', 'num_value' => '1.000000')));
	pg_assert_false(ws_flow_variable_private(array('kind' => 'text', 'num_value' => '0.000000')), 'one written without it');
	pg_assert_false(ws_flow_variable_private(array('kind' => 'number', 'num_value' => '1.000000')), 'a number');
	pg_assert_false(ws_flow_variable_private(null));

	$box = pg_test_function_source('ws_flow_set_variable_run');
	pg_assert_true(strpos($box, 'ws_content_rules_brief_private(') < strpos($box, 'ws_flow_variable_set('));
	pg_assert_contains('num_value = \' . ($private ? 1 : 0) . \', text_value', pg_test_function_source('ws_flow_variable_set'));
}

// The mark goes into the job's settings as it is written.
function test_content_rules_trigger_brief_the_job_is_written_with_it()
{
	$start = pg_test_function_source('ws_assist_job_start');
	pg_assert_contains("array('read_private' => 1)", $start);
	pg_assert_true(strpos($start, 'ws_content_rules_brief_private(') < strpos($start, 'INSERT INTO ws_assist_jobs'));
}

function test_content_rules_trigger_brief_the_canvas_names_the_box()
{
	pg_test_trigger_brief_make();
	$said = function ($start, $instruction, $areas = array(), $assistant = 'ai') {
		$box = array('id' => 'b', 'kind' => 'assist', 'config' => array('assistant' => $assistant, 'instruction' => $instruction, 'areas' => $areas + array('records' => 'apply', 'workspace' => 'off')));
		$told = \PgTestTriggerBrief\ws_content_rules_flow_warnings(array('nodes' => array(array('id' => 'a') + $start, $box), 'edges' => array()));

		return implode(' ', array_column($told, 'text'));
	};
	$mention = function ($channel) {
		return array('kind' => 'mention', 'config' => array('channel_id' => $channel));
	};
	$task = function ($channel) {
		return array('kind' => 'event', 'config' => array('event' => 'workspace.task.completed', 'channel_id' => $channel));
	};
	$handed = 'what starts the flow or a box before it hands it';

	pg_assert_contains($handed, $said($mention(2), '{{trigger.text}}'));
	pg_assert_same('', $said($mention(1), '{{trigger.text}}'), 'an open channel');
	pg_assert_same('', $said($mention(2), '{{trigger.author_name}}'), 'the author alone');
	pg_assert_same('', $said($mention(2), '{{trigger.text}}', array('records' => 'propose')), 'it applies nothing by itself');
	pg_assert_contains($handed, $said($task(2), '{{trigger.title}}'));
	pg_assert_contains($handed, $said($task(0), '{{trigger.title}}'), 'a task of any channel may be a private one');
	pg_assert_same('', $said($task(1), '{{trigger.title}}'));
	pg_assert_contains($handed, $said(array('kind' => 'event', 'config' => array('event' => 'workspace.mail.received')), '{{trigger.subject}}'));
	pg_assert_same('', $said(array('kind' => 'manual', 'config' => array()), '{{trigger.text}}'));

	// The second of two boxes, by what the first may read.
	$second = function ($assistant, $level, $instruction) {
		$box = function ($id, $instruction, $assistant, $areas) {
			return array('id' => $id, 'kind' => 'assist', 'config' => array('assistant' => $assistant, 'instruction' => $instruction, 'areas' => $areas));
		};
		$told = \PgTestTriggerBrief\ws_content_rules_flow_warnings(array('nodes' => array(array('id' => 'a', 'kind' => 'manual', 'config' => array()),
			$box('b', 'Read.', $assistant, array('records' => 'read', 'workspace' => $level)), $box('c', $instruction, 'ai', array('records' => 'apply', 'workspace' => 'off'))), 'edges' => array()));

		return implode(' ', array_column($told, 'text'));
	};
	pg_assert_contains($handed, $second('ai', 'read', '{{node.b.summary}}'));
	pg_assert_same('', $second('ai', 'off', '{{node.b.summary}}'), 'the first reads no Workspace');
	pg_assert_contains($handed, $second('claude', 'off', '{{node.b.summary}}'), 'what Claude reads is not seen here');
	pg_assert_contains($handed, $second('agent:4', 'off', '{{node.b.summary}}'));
	pg_assert_same('', $second('claude', 'off', '{{node.b.outcome}}'));
	pg_assert_same('', $second('mcp:3', 'read', '{{node.b.summary}}'), 'an MCP agent reads nothing here');
	pg_assert_same('', $second('ai', 'read', 'Write a page.'), 'its result is not carried');

	// A box that sets the variable it carries.
	$kept = function ($kind) {
		$told = \PgTestTriggerBrief\ws_content_rules_flow_warnings(array('variables' => array(array('name' => 'last', 'kind' => $kind, 'start' => '')), 'edges' => array(), 'nodes' => array(
			array('id' => 'a', 'kind' => 'mention', 'config' => array('channel_id' => 2)),
			array('id' => 's', 'kind' => 'set_variable', 'config' => array('name' => 'last', 'op' => 'set', 'value' => '{{trigger.text}}')),
			array('id' => 'c', 'kind' => 'assist', 'config' => array('assistant' => 'ai', 'instruction' => '{{var.last}}', 'areas' => array('records' => 'apply', 'workspace' => 'off'))))));

		return implode(' ', array_column($told, 'text'));
	};
	pg_assert_contains($handed, $kept('text'));
	pg_assert_same('', $kept('number'), 'a number holds no words');
}
