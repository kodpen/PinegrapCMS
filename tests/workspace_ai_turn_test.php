<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how one model turn's tool calls are made by the Workspace
 * assistants' loop (includes/workspace/ai.php): the calls that end the
 * request come after the others, and a tool that makes something and fails
 * holds the turn's answer back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in this file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

function workspace_ai_turn_call($id, $name)
{
	return array('id' => $id, 'type' => 'function', 'function' => array('name' => $name, 'arguments' => '{}'), 'valid' => true, 'args' => array());
}

function workspace_ai_turn_ids($calls)
{
	return array_map(function ($call) {
		return $call['id'];
	}, $calls);
}

// An answer written before a drawing no longer ends the request first.
function test_workspace_ai_turn_order_answer_last()
{
	$turn = array(
		workspace_ai_turn_call('a1', 'answer'),
		workspace_ai_turn_call('d1', 'draw_canvas'),
		workspace_ai_turn_call('a2', 'answer'),
		workspace_ai_turn_call('d2', 'draw_canvas'),
	);

	pg_assert_same(array('d1', 'd2', 'a1', 'a2'), workspace_ai_turn_ids(ws_ai_turn_order($turn)), 'answers after the drawings, each group in order');
}

// fail and decide end the request too; among the closing calls the written
// order stands, so an answer before a fail still wins.
function test_workspace_ai_turn_order_closers_keep_their_order()
{
	$turn = array(
		workspace_ai_turn_call('a', 'answer'),
		workspace_ai_turn_call('f', 'fail'),
		workspace_ai_turn_call('r', 'read_canvas'),
		workspace_ai_turn_call('x', 'decide'),
		workspace_ai_turn_call('p', 'propose_change'),
	);

	pg_assert_same(array('r', 'p', 'a', 'f', 'x'), workspace_ai_turn_ids(ws_ai_turn_order($turn)), 'tools first, closers after in order');
}

// A turn with nothing to move, and an empty one, come back as they were.
function test_workspace_ai_turn_order_unchanged()
{
	$turn = array(workspace_ai_turn_call('d', 'draw_canvas'), workspace_ai_turn_call('a', 'answer'));

	pg_assert_same($turn, ws_ai_turn_order($turn), 'already in order');
	pg_assert_same(array(), ws_ai_turn_order(array()), 'empty');
}

// A canvas or live page tool that answered with an error holds the answer
// back, as a page tool does; a page tool's warning too.
function test_workspace_ai_turn_holds_answer()
{
	pg_assert_true(ws_ai_holds_answer('draw_canvas', array('error' => 'The SVG could not be read.')), 'draw_canvas error');
	pg_assert_true(ws_ai_holds_answer('edit_canvas', array('error' => 'The canvas changed since.')), 'edit_canvas error');
	pg_assert_true(ws_ai_holds_answer('read_canvas', array('error' => 'There is no such canvas.')), 'read_canvas error');
	pg_assert_true(ws_ai_holds_answer('make_live_page', array('error' => 'The page could not be kept.')), 'make_live_page error');
	pg_assert_true(ws_ai_holds_answer('page_set', array('error' => 'No such node.')), 'page tool error');
	pg_assert_true(ws_ai_holds_answer('page_css', array('ok' => true, 'warning' => 'Unknown class.')), 'page tool warning');

	pg_assert_false(ws_ai_holds_answer('draw_canvas', array('ok' => true, 'message_id' => 5, 'version' => 1)), 'canvas drawn');
	pg_assert_false(ws_ai_holds_answer('edit_canvas', array('ok' => true, 'warning' => 'x')), 'a canvas warning is no failure');
	pg_assert_false(ws_ai_holds_answer('search_records', array('error' => 'Records of that kind cannot be read here.')), 'a read tool outside canvas and pages');
}

// Arguments that were not valid JSON: the tool never ran.
function test_workspace_ai_turn_holds_answer_invalid_arguments()
{
	pg_assert_true(ws_ai_holds_answer('draw_canvas', null), 'drawing not made');
	pg_assert_true(ws_ai_holds_answer('page_replace', null), 'page change not made');
	pg_assert_true(ws_ai_holds_answer('change_canvas', null), 'the open canvas not changed');
	pg_assert_false(ws_ai_holds_answer('read_channel', null), 'read tool');
}

// Every tool that leaves a proposal or writes at once, found in the lists of
// all tools: refused or never run, it holds back the words that tell of it.
function test_workspace_ai_turn_every_writing_tool_holds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

	// Reads, asks the person or ends the request: nothing of theirs is told.
	$others = array('answer', 'fail', 'match_product_pictures', 'ask_person', 'ask_to_watch_screen', 'console_read');
	$holding = array();

	foreach (array_unique(array_merge(ws_ai_tool_names(), array_keys(ws_assist_trial_tool_kinds()), ...array_values(ws_assistant_abilities()))) as $name) {
		if (in_array($name, $others, true) || preg_match('/^(read|find|list|search|look|view|load)_/', $name)) {
			continue;
		}

		$holding[] = $name;
		pg_assert_true(ws_ai_holds_answer($name, array('error' => 'x')), $name . ' refused holds the answer, or stands on the list of the others');
		pg_assert_true(ws_ai_holds_answer($name, null), $name . ' with arguments that are no JSON');
		pg_assert_false(ws_ai_holds_answer($name, array('ok' => true)), $name . ' kept');
	}

	foreach (array('propose_task', 'propose_change', 'propose_bulk_change', 'propose_flow', 'propose_scheduled_action', 'propose_record', 'propose_page', 'draft_post', 'draft_feedback', 'ask_page_design', 'write_translation', 'mark_checks', 'place_component',
		'add_task_note', 'send_voice_message', 'write_document', 'draw_picture', 'make_video', 'remember', 'forget_memory', 'fill_screen', 'pin_message', 'post_message', 'keeper_note', 'name_stuck_cause') as $name) {
		pg_assert_true(in_array($name, $holding, true), $name . ' is walked');
	}

	foreach ($others as $name) {
		pg_assert_false(ws_ai_holds_answer($name, array('error' => 'x')), $name);
	}

	pg_assert_false(ws_ai_holds_answer('a_tool_of_an_mcp_server', array('error' => 'x')), 'what is not known to write');
	pg_assert_true(ws_ai_holds_answer('fill_screen', array('ok' => true, 'not_written' => array('Price' => 'x'))), 'a field left out');
	pg_assert_false(ws_ai_holds_answer('pin_message', array('done' => true, 'message_id' => 5)), 'pinned already: nothing to do is no refusal');
}

// What a proposing tool answers beside a refusal: the rules of a kind come in
// place of a card; a trial keeps nothing and goes on; a reading tool of the
// Studio leaves nothing to tell of.
function test_workspace_ai_turn_proposing_tool_other_answers()
{
	pg_assert_true(ws_ai_holds_answer('propose_change', array('rules' => 'x')), 'rules');
	pg_assert_false(ws_ai_holds_answer('propose_scheduled_action', array('ok' => true, 'note' => 'This is a trial: nothing is kept. Go on.')), 'a trial');
	pg_assert_false(ws_ai_holds_answer('propose_flow', array('ok' => true, 'problems' => array('No channel.'))), 'a draft with something left open stands');
	pg_assert_false(ws_ai_holds_answer('find_components', array('error' => 'x')), 'a reading tool');
	pg_assert_false(ws_ai_holds_answer('read_flow', array('error' => 'x')), 'a reading tool');
}
