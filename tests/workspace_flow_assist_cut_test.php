<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant job that is cut by its token budget or its turns says so
 * (ws_assist_turn_verdict(), ws_assist_stopped_said()), one that applied its
 * change says that (ws_assist_answer_words()), and a list of a kind without a
 * tag is read with that kind's own scope (ws_step_assist_untagged()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/function_text.php');

function test_workspace_flow_assist_cut_verdict()
{
	pg_assert_same('budget', ws_assist_turn_verdict(2, 12, 10000, 10000, false));
	pg_assert_same('', ws_assist_turn_verdict(2, 12, 9999, 10000, false));
	pg_assert_same('', ws_assist_turn_verdict(2, 12, 999999, 0, false), 'a box without a budget goes on');
	pg_assert_same('', ws_assist_turn_verdict(0, 12, 10000, 10000, false), 'the first turn is taken');
	pg_assert_same('steps', ws_assist_turn_verdict(11, 12, 5, 0, false));
	pg_assert_same('', ws_assist_turn_verdict(5, 6, 5, 0, true), 'a record of a list ends alone');
	pg_assert_same('budget', ws_assist_turn_verdict(1, 6, 10, 10, true), 'the budget is the whole list\'s');
}

function test_workspace_flow_assist_cut_is_told()
{
	$job = function ($why) {
		return array('id' => 1, 'mode' => 'single', 'applied' => 1, 'summary' => 'Two pages done.', 'log' => ($why === '') ? '' : ws_assist_log_line(array('t' => 1, 'kind' => 'stopped', 'values' => array('why' => $why), 'tokens' => 0, 'item' => 0)));
	};

	pg_assert_same('Two pages done.', ws_assist_result_data($job(''), array())['summary'], 'a job that was not cut');
	pg_assert_same('Two pages done. The job reached its token budget.', ws_assist_result_data($job('budget'), array())['summary']);
	pg_assert_same('Two pages done. The job used up its turns.', ws_assist_result_data($job('steps'), array())['summary']);
	pg_assert_same('The job reached its token budget.', ws_assist_result_data(array('summary' => 'The job reached its token budget.') + $job('budget'), array())['summary'], 'said once');
}

function test_workspace_flow_assist_cut_words_of_an_applied_change()
{
	pg_assert_same('Applied 1 change. I changed the title.', ws_assist_answer_words('I changed the title.', 1, 1, true));
	pg_assert_same('Applied 1 of 3 changes; the rest is on the work card.', ws_assist_answer_words('I changed three.', 3, 1, true));
	pg_assert_same('The changes are proposed on the work card; nothing is changed until they are applied.', ws_assist_answer_words('I changed the title.', 1, 0, true));
	pg_assert_same('I propose a title.', ws_assist_answer_words('I propose a title.', 1, 0, false));
}

function test_workspace_flow_assist_cut_kinds_without_a_tag()
{
	$types = array('comment' => array('label' => 'Comment', 'tag' => '', 'scope' => 'comments:read'), 'redirect' => array('label' => 'Redirection', 'tag' => ''),
		'page' => array('label' => 'Page', 'tag' => 'page'));

	pg_assert_same(array('comment' => 'Comment'), ws_step_assist_untagged($types, array('comments:read', 'pages:read')));
	pg_assert_same(array('redirect' => 'Redirection'), ws_step_assist_untagged($types, array('workspace:read')), 'refused without the scope');
	pg_assert_same(array('comment' => 'Comment', 'redirect' => 'Redirection'), ws_step_assist_untagged($types, null));
	pg_assert_same('', ws_step_assist_source_refusal('Pinegrap AI', 'Comments', 'comment', ws_step_assist_untagged($types, array('comments:read'))));
}

// The function that reads a record without a tag, and the job's tool over it,
// with what lies outside them answered here. $may: the person may change the
// record; $gate: the level the box's permission gives.
function workspace_flow_assist_cut_test_item()
{
	if (function_exists('PgTestAssistItem\\ws_assist_item_present')) {
		return;
	}

	$own = '
		class S { public static $may = true; public static $gate = "apply"; public static $log = array(); public static $items = array(); public static $rows = 1; public static $marked = 0; public static $asked = 0; }
		function db_value() { return S::$rows; }
		function ws_ai_viewer() { return array(); }
		function ws_ai_readable_types() { return array(); }
		function ws_change_types() { return array("comment" => array("tag" => ""), "redirect" => array("tag" => ""), "page" => array("tag" => "page")); }
		function ws_change_allowed() { return S::$may; }
		function ws_ai_record_present($asker, $type, $id) {
			return ($type === "page") ? array("tag" => "<#page:" . $id . ">", "name" => "Page " . $id, "fields" => array("read" => $type . $id)) : array("error" => "There is no such record, or the person who asked may not see it.");
		}
		function ws_assist_sources() {
			S::$asked++;
			$one = function ($type, $title, $fields) {
				return array("type" => $type, "title" => function ($asker, $id) use ($title) { return $title; },
					"fields" => function ($asker, $id) use ($fields) { return ($id === 4) ? $fields : null; });
			};
			return array("page" => $one("page", "list", array("read" => "list")), "comments" => $one("comment", "\\"Hello\\"", array("comment" => "Hello", "published" => false)),
				"not_found" => $one("redirect", "/old", array("address" => "/old", "asked_for" => 7)));
		}
		function ws_assist_job($id) { return array("id" => 1, "actor_id" => 1); }
		function ws_assist_gate() { return S::$gate; }
		function ws_assist_held() { return array(); }
		function ws_assist_log($job, $kind, $values, $item = 0) { S::$log[] = array($kind, $values["record_type"], $values["record_id"], $values["title"] ?? ""); }
		function ws_outside_words_mark() { S::$marked++; }
		function ws_assist_told_keep() {}
		function ws_ai_answer_place() { return array(); }
		function ws_assist_reads_of() { return array(); }
		function ws_assist_memory_note() {}
		function ws_assist_item($job, $type, $id, $title) { S::$items[] = $title; return 1; }
		function ws_assist_tr_read($present) { return $present; }
		function ws_ai_money_record($type, $present) { return $present; }
		function ws_ai_asker() { return array("id" => 1); }
		function ws_ai_record_noted($present) { return $present; }
		function ws_ai_seen_record(&$state, $type, $id) { \\ws_ai_seen_record($state, $type, $id); }
	';
	eval('namespace PgTestAssistItem;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_item_present', 'ws_assist_tool_run', 'ws_outside_words_missing', 'ws_outside_words_missing_said'), $own)));
}

// A comment's turn is given the fields its list reads, for whoever may
// change it; a kind with a tag is read as any record.
function test_workspace_flow_assist_cut_comment_is_handed_over()
{
	workspace_flow_assist_cut_test_item();
	\PgTestAssistItem\S::$may = true;
	$none = array('error' => 'There is no such record, or the person who asked may not see it.');

	pg_assert_same(array('tag' => '<#comment:4>', 'name' => '"Hello"', 'fields' => array('comment' => 'Hello', 'published' => false)), \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'comment', 4));
	pg_assert_same($none, \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'comment', 5));
	pg_assert_same('page4', \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'page', 4)['fields']['read'], 'not the list\'s');
	\PgTestAssistItem\S::$may = false;
	pg_assert_same($none, \PgTestAssistItem\ws_assist_item_present(array('id' => 1), 'comment', 4), 'refused to whoever may not change it');
	\PgTestAssistItem\S::$may = true;
}

// A record that does not exist is answered without a read and marks nothing;
// one that is there, or may be, is read under the mark.
function test_workspace_flow_assist_cut_a_missing_record_is_neither_read_nor_marked()
{
	workspace_flow_assist_cut_test_item();
	$read = function ($rows) {
		\PgTestAssistItem\S::$rows = $rows;
		\PgTestAssistItem\S::$marked = \PgTestAssistItem\S::$asked = 0;
		$state = array('seen' => array());
		$told = \PgTestAssistItem\ws_assist_tool_run(array('assist_job_id' => 1), $state, 'read_record', array('type' => 'comment', 'id' => 4));
		\PgTestAssistItem\S::$rows = 1;

		return array(isset($told['error']), \PgTestAssistItem\S::$marked, \PgTestAssistItem\S::$asked);
	};

	// The reader would find comment 4: written since the count, it is not handed over.
	pg_assert_same(array(true, 0, 0), $read(0));
	pg_assert_same(array(false, 1, 1), $read(1));
	pg_assert_same(array(false, 1, 1), $read(null), 'no answer of the database');
}

// read_record gives what the brief gave, and the log and the item a name.
function test_workspace_flow_assist_cut_read_record_opens_a_kind_without_a_tag()
{
	workspace_flow_assist_cut_test_item();
	$read = function ($type, $id, $state = array()) {
		\PgTestAssistItem\S::$log = array();
		\PgTestAssistItem\S::$items = array();
		$state += array('seen' => array());
		$told = \PgTestAssistItem\ws_assist_tool_run(array('assist_job_id' => 1), $state, 'read_record', array('type' => $type, 'id' => $id));

		return array('told' => $told, 'seen' => $state['seen'], 'log' => \PgTestAssistItem\S::$log, 'items' => \PgTestAssistItem\S::$items);
	};

	$comment = $read('comment', 4, array('record' => 'comment:4', 'item' => 9));
	pg_assert_same(array('comment' => 'Hello', 'published' => false), $comment['told']['fields'] ?? $comment['told']);
	pg_assert_same(array(array('record_read', 'comment', 4, '"Hello"')), $comment['log']);
	pg_assert_same(array(), $comment['items'], 'the turn has its item');

	$address = $read('redirect', 4);
	pg_assert_same(array('address' => '/old', 'asked_for' => 7), $address['told']['fields'] ?? $address['told']);
	pg_assert_same(array(array('record_read', 'redirect', 4, '/old')), $address['log']);
	pg_assert_same(array('/old'), $address['items']);
	pg_assert_same(array('redirect:4'), $address['seen']);

	$page = $read('page', 4);
	pg_assert_same(array('tag' => '<#page:4>', 'name' => 'Page 4', 'fields' => array('read' => 'page4')), $page['told'], 'a kind with a tag as before');

	\PgTestAssistItem\S::$may = false;
	$refused = $read('comment', 4);
	pg_assert_same('There is no such record, or the person who asked may not see it.', $refused['told']['error'] ?? null, 'refused to whoever may not change it');
	pg_assert_same(array(array(), array()), array($refused['log'], $refused['seen']));
	\PgTestAssistItem\S::$may = true;

	\PgTestAssistItem\S::$gate = 'off';
	$off = $read('comment', 4);
	pg_assert_contains('Outside the job\'s permission', $off['told']['error'] ?? '', 'the gate stands before it');
	pg_assert_same('refused', $off['log'][0][0] ?? '');
	\PgTestAssistItem\S::$gate = 'apply';
}

// A yes/no field is a word: an empty value was read as an empty date.
function test_workspace_flow_assist_cut_no_is_told_as_no()
{
	pg_assert_same("published: false\nenabled: true\nreply: \nrating: 0", ws_assist_fields_text(array('published' => false, 'enabled' => true, 'reply' => '', 'rating' => 0)));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');
	pg_assert_contains('published: false', ws_ai_record_text('comment', array('fields' => array('published' => false))));
}
