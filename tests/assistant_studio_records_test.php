<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's records asked for in the Page Design Studio
 * (includes/workspace/assistant_studio_records.php): what load_tools brings,
 * where an answer's cards are kept, who is shown them in the tab
 * (includes/fn/designer_ai_talk.php) and that no press does two things.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Tools as a request is given them, by their names alone.
function assistant_studio_records_tools($names)
{
	return array_map(function ($name) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => ''));
	}, $names);
}

function assistant_studio_records_names($tools)
{
	return array_map(function ($tool) {
		return $tool['function']['name'];
	}, $tools);
}

// A step is sent the page's tools and one line that names the rest; what is
// loaded comes after them, in the order given.
function test_assistant_studio_records_pick()
{
	$tools = assistant_studio_records_tools(array('answer', 'page_set', 'search_records', 'propose_change', 'draw_picture', 'propose_task', 'draft_feedback', 'view_image'));
	$first = ws_ai_studio_tools_pick($tools, array());

	pg_assert_same(array('answer', 'page_set', 'draw_picture', 'load_tools'), assistant_studio_records_names($first));

	foreach (array('search_records', 'propose_change', 'propose_task', 'draft_feedback', 'view_image') as $name) {
		pg_assert_contains($name, $first[3]['function']['description'], $name . ' is named');
	}

	pg_assert_same(array('answer', 'page_set', 'draw_picture', 'search_records', 'load_tools'), assistant_studio_records_names(ws_ai_studio_tools_pick($tools, array('records'))));
	pg_assert_same(array('answer', 'page_set', 'draw_picture', 'search_records', 'propose_change', 'load_tools'), assistant_studio_records_names(ws_ai_studio_tools_pick($tools, array('change'))),
		'what changes a record comes with what finds it');
	pg_assert_same(array('answer', 'page_set'), assistant_studio_records_names(ws_ai_studio_tools_pick(array_slice($tools, 0, 2), array())), 'nothing left, nothing to load');
	pg_assert_same(array('answer', 'a_new_tool'), assistant_studio_records_names(ws_ai_studio_tools_pick(assistant_studio_records_tools(array('answer', 'a_new_tool')), array())), 'a tool of no group is not lost');
}

// The Studio's own 3D tools wait behind load_tools too, and the talk's never
// take their place.
function test_assistant_studio_records_3d()
{
	$tools = assistant_studio_records_tools(array('answer', 'page_set', 'draw_picture', 'read_3d_guide', 'draw_3d'));
	$first = ws_ai_studio_tools_pick($tools, array());

	pg_assert_same(array('answer', 'page_set', 'draw_picture', 'load_tools'), assistant_studio_records_names($first));
	pg_assert_contains('read_3d_guide, draw_3d (draw things', $first[3]['function']['description']);
	pg_assert_contains('for a picture of the page', $first[3]['function']['description']);

	$loaded = ws_ai_load_tools_groups(array('draw_3d'), array('read_3d_guide', 'draw_3d'), array(), ws_ai_studio_groups())['loaded'];
	pg_assert_same(array('drawing3d'), $loaded);
	pg_assert_same(array('answer', 'page_set', 'draw_picture', 'read_3d_guide', 'draw_3d'), assistant_studio_records_names(ws_ai_studio_tools_pick($tools, $loaded)));
	pg_assert_same(array(), ws_ai_studio_brought(assistant_studio_records_tools(array('read_3d_guide', 'draw_3d'))));
}

// load_tools finds the groups a talk is always given too.
function test_assistant_studio_records_load()
{
	$offered = array('search_records', 'read_record', 'propose_change');

	pg_assert_same(array('loaded' => array('records'), 'names' => array('search_records', 'read_record')), ws_ai_load_tools_groups(array('search_records'), $offered, array(), ws_ai_studio_groups()));
	pg_assert_same(array(), ws_ai_load_tools_groups(array('search_records'), $offered, array())['names'], 'a talk has it already');
}

// The talk's tools the Studio takes: none of its own, none the window lacks.
function test_assistant_studio_records_brought()
{
	$talk = assistant_studio_records_tools(array('answer', 'search_records', 'ask_page_design', 'read_page', 'draw_picture', 'draw_canvas', 'make_video', 'propose_flow', 'look_at_screen'));

	pg_assert_same(array('search_records', 'draw_canvas', 'make_video', 'propose_flow', 'look_at_screen'), assistant_studio_records_names(ws_ai_studio_brought($talk)));
	pg_assert_same(array('page_id' => 0, 'node_id' => '', 'from_studio' => 1, 'id' => 5, 'channel_id' => 6), ws_ai_studio_as_talk(array('id' => 5, 'channel_id' => 6, 'page_id' => 4, 'node_id' => 'sd_2')));
}

// ws_ai_studio_answer() copied as asr_, with the site answered from $GLOBALS.
function assistant_studio_records_answer($line)
{
	if (!function_exists('asr_ws_ai_studio_answer')) {
		$code = 'function asr_ws_talk_job_settle() { $GLOBALS["asr"]["did"][] = "settle"; }
			function asr_ws_talk_job_settled() { $GLOBALS["asr"]["did"][] = "settled"; }
			function asr_pg_design_ai_request_answer() { $GLOBALS["asr"]["did"][] = "answer"; return $GLOBALS["asr"]["line"]; }
			function asr_ws_changes_store($row, $line, $rows) { $GLOBALS["asr"]["did"][] = "store " . $line . " " . count($rows); }
			function asr_e($text) { return $text; }
			function asr_db($sql) { $GLOBALS["asr"]["did"][] = $sql; }' . pg_test_function_source('ws_ai_studio_answer');
		eval(preg_replace('/(?<![A-Za-z0-9_])(ws_talk_job_settle|ws_talk_job_settled|pg_design_ai_request_answer|ws_changes_store|ws_ai_studio_answer|db|e)\(/', 'asr_$1(', $code));
	}

	$GLOBALS['asr'] = array('line' => $line, 'did' => array());

	return asr_ws_ai_studio_answer(array('id' => 9), 'I propose it.', array(array('type' => 'product')));
}

// The cards stand under the answer's line; a request closed meanwhile keeps
// none, and an answer that got no line says that none stands there.
function test_assistant_studio_records_kept()
{
	pg_assert_true(assistant_studio_records_answer(40));
	pg_assert_same(array('settle', 'answer', 'store 40 1', 'settled'), $GLOBALS['asr']['did']);

	pg_assert_false(assistant_studio_records_answer(null), 'stopped or answered before');
	pg_assert_same(array('settle', 'answer', 'settled'), $GLOBALS['asr']['did']);

	pg_assert_true(assistant_studio_records_answer(0));
	pg_assert_contains(lang('No proposal stands under this answer.'), $GLOBALS['asr']['did'][2]);
}

// The tab shows a request's cards to the person who asked alone, without the
// page's own proposals, which its card draws.
function test_assistant_studio_records_tab()
{
	$row = array('id' => 9, 'requested_by' => 3, 'reply_message_id' => 40, 'channel_id' => 6);
	$line = array('cards' => array(array('id' => 7), array('id' => pg_design_ai_talk_card_id(12))), 'bulk' => null, 'feedback' => null);

	pg_assert_same(array('id' => 40, 'cards' => array(array('id' => 7)), 'bulk' => null, 'feedback' => null), pg_design_ai_tab_records($row, 3, $line));
	pg_assert_same(null, pg_design_ai_tab_records($row, 4, $line), 'another designer');
	pg_assert_same(null, pg_design_ai_tab_records($row, 0, $line), 'nobody named');
	pg_assert_same(null, pg_design_ai_tab_records(array('reply_message_id' => 0) + $row, 3, $line), 'no line');
	pg_assert_same(null, pg_design_ai_tab_records($row, 3, array('cards' => array(array('id' => pg_design_ai_talk_card_id(12))))), 'a page change alone');
	pg_assert_same(array('id' => 2), pg_design_ai_tab_records($row, 3, array('cards' => array(), 'feedback' => array('id' => 2)))['feedback']);
}

// A card of a line asked elsewhere, read only: a page's as well as a record's.
function test_assistant_studio_records_read_only()
{
	pg_assert_same(array('title' => 'Product: Red Mug', 'state' => lang('Waiting'), 'waiting' => true, 'rows' => array('Price: $5', 'Tags: A & B')), pg_design_ai_tab_card(array(
		'kind' => 'Product', 'action' => '', 'record_html' => '<a href="#">Red Mug</a>', 'status' => 'pending',
		'rows' => array(array('label' => 'Price', 'from' => '$4', 'to' => '$5'), array('label' => 'Tags', 'to' => '', 'html' => '<b>A &amp; B</b>'), array('to' => '')),
	)));

	$design = pg_design_ai_tab_card(array('kind' => 'Design proposal', 'name' => 'Home', 'status' => 'applied', 'line' => 'Applied · 11:33', 'rows' => array()));
	pg_assert_same(array('Design proposal: Home', 'Applied · 11:33', false), array($design['title'], $design['state'], $design['waiting']));
}

// A record's tag is kept in the talk's line and read as its name in the tab.
function test_assistant_studio_records_tags()
{
	pg_assert_same('A price for <#product:36>, told to <@user:4>.', pg_design_ai_answer_words('A <b>price</b> for <#product:36>, told to <@user:4>.'));
	pg_assert_same('A price for, told.', pg_design_ai_tab_words(null, 'A price for <#product:36>, told.'), 'nobody to read it for: no tag, no name');
}

// The cards are drawn after the request's card has closed, with the talk's
// own card and its own call.
function test_assistant_studio_records_script()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');

	pg_assert_true((bool) preg_match("/<\\/article>' \\+\\s+\\(req\\.records \\? '<div class=\"sd-ai-records\"/", $js), 'outside the request\'s card');
	pg_assert_contains('window.pgAssistantCards.under(item', $js);
	pg_assert_contains("press.action = 'assistant_talk_decide'", $js);
	pg_assert_true(in_array('assets/js/pg_assistant_cards.js', pg_designer_part_files()['ai']['sources'], true), 'the card comes with the part');
}
