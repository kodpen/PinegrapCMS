<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the live pages a "Complete with an assistant" flow box makes and
 * reads (includes/workspace/assist_live.php): the tools in a job's words, what
 * they count and what stands before them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_live.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The windows' tools, said for a page that stands under a card.
function test_workspace_assist_live_words()
{
	$said = array();

	foreach (ws_page_ai_tools(function ($name, $description) {
		return array($name, $description);
	}) as $tool) {
		$said[$tool[0]] = array($tool[1], ws_assist_live_words($tool[1]));
	}

	foreach (ws_assist_live_names() as $name) {
		pg_assert_true($said[$name][0] !== $said[$name][1], $name . ' is said for a job');

		foreach (array('under the request', 'this channel') as $words) {
			pg_assert_same(false, strpos($said[$name][1], $words), $name . ': ' . $words);
		}
	}

	pg_assert_contains('under this job\'s card', $said['make_live_page'][1]);
}

// Kept in a list of its own: no picture's id (m1) ever stands for a page.
function test_workspace_assist_live_list()
{
	$config = array(
		'made' => array(array('id' => 'm1', 'token' => '', 'file_id' => 4, 'kind' => 'picture', 'name' => 'a.png')),
		'live_pages' => array(array('id' => 'm1', 'token' => '', 'file_id' => 9, 'message_id' => 31, 'kind' => 'page', 'name' => 'b.html'), array('id' => 'm2', 'token' => 'x', 'file_id' => 0)),
	);

	pg_assert_true(array_key_exists('live', ws_step_assist_normalize(array())) && !array_key_exists('live_pages', ws_step_assist_normalize(array())), 'live is the box\'s own setting');
	pg_assert_same(array(4), array_column(ws_assist_made_done($config), 'file_id'));
	pg_assert_same(array(9), array_column(ws_assist_made_done($config, 'live_pages'), 'file_id'), 'one still being made is none yet');
	$brief = ws_assist_made_brief($config);
	pg_assert_contains('m1: a picture, a.png', $brief);
	pg_assert_contains('a live page in message 31, b.html', $brief);

	$job = array('id' => 990, 'config' => json_encode(array('made_max' => 3) + $config));
	pg_assert_same(array(2, 2), array(ws_assist_made_room($job, $config, 'made'), ws_assist_made_room($job, $config, 'live_pages')), 'one number for both');
}

// "Edited by" tells the job apart from an assistant somebody asked.
function test_workspace_assist_live_edited_by()
{
	$job = array('config' => json_encode(array('flow_name' => 'Daily sales')));
	$by = ws_assist_live_by($job);
	$version = function ($no, $by) {
		return array('version_no' => $no, 'source' => 'agent', 'doc_json' => ws_page_version_doc($by));
	};

	pg_assert_same(array('id' => 0, 'kind' => 'ai', 'handle' => 'ai', 'flow' => 'Daily sales'), ws_page_version_by(ws_page_version_doc($by)));
	pg_assert_same('ai · Daily sales', ws_page_card_state(array($version(1, $by), $version(2, ws_canvas_ai_by(null, $by))), true)['edited_by']);
	pg_assert_same('ai', ws_page_card_state(array($version(1, $by), $version(2, ws_canvas_ai_by(null))), true)['edited_by'], 'asked by a person: no flow');
	pg_assert_same(true, ws_page_card_state(array($version(1, $by), $version(2, $by)), true)['can_undo']);
}

// A changed page counts as a change of the job, whatever was done to it.
function test_workspace_assist_live_counted()
{
	pg_assert_same(array('live_page:update:31'), array_keys(ws_assist_design_counted(array('live_edits' => array(31 => 31)))));
	$edit = pg_test_function_source('ws_assist_live_edit');
	pg_assert_true(strpos($edit, "\$level !== 'apply'") < strpos($edit, 'ws_page_ai_tool_run('));
	pg_assert_true(strpos($edit, 'ws_can_post_channel($actor, $channel)') < strpos($edit, 'ws_page_ai_tool_run('));
}

// The gate, the trial and the limits stand before the page is posted.
function test_workspace_assist_live_order()
{
	$run = pg_test_function_source('ws_assist_live_run');
	$at = array_map(function ($part) use ($run) {
		pg_assert_contains($part, $run);

		return strpos($run, $part);
	}, array("'page_design')", 'ws_memory_guests_read($channel)', 'ws_assist_trial_held(', 'return ws_assist_live_edit(', 'ws_assist_made_begin(', "\$token, null, 'live_pages')", "'thing' => 'page'"));
	$sorted = $at;
	sort($sorted);
	pg_assert_same($sorted, $at);
	// What stands in the channel is not told where others read the answer.
	pg_assert_contains('ws_answer_draws_on(ws_ai_answer_place((array) $row), $channel)', $run, 'every place of its answer is asked, by the job\'s own request');
	pg_assert_true(strpos($run, 'if (!$make && !$open)') < strpos($run, 'ws_page_ai_tool_run($asked'), 'before a page is read');
	pg_assert_contains("\$open ? \$level : 'propose'", $run, 'and another\'s page is not changed there');
	pg_assert_true(strpos($run, 'ai_tool_files.php') < $at[0], 'loaded for a step that offered nothing itself');
	pg_assert_true(ws_assist_reading_label('read_live_page', '') !== ws_assist_reading_label('none', ''), 'the job record names what was read');
	pg_assert_true(in_array('live_page', ws_ai_tool_groups_called('Haftanın satışlarıyla canlı sayfa yap', false, array(), ws_assist_reading_groups()), true));
	pg_assert_same(8000, ws_ai_step_room(array(), array(array('function' => array('name' => 'make_live_page')))));
}
