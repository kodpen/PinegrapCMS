<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rounds of look and mend of a request (includes/workspace/ai_look_rounds.php):
 * how they are counted, what the request gets for them, and what its work
 * list says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_look.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');

function workspace_look_rounds_fault($name, $kind = 'wide')
{
	return array('kind' => $kind, 'layer' => $name, 'name' => $name, 'words' => '', 'scene' => null, 'other' => '', 'other_name' => '', 'by' => 12);
}

function test_workspace_look_rounds_a_clean_drawing_costs_none()
{
	$looks = array();

	for ($i = 0; $i < 5; $i++) {
		$looks = ws_look_taken($looks, 'canvas:' . $i, 'canvas', 1, array(), false);
		$looks = ws_look_taken($looks, 'canvas:' . $i, 'canvas', 2, array(), false);
	}

	pg_assert_same(0, $looks['rounds']);
	pg_assert_same(0, ws_look_turns($looks), 'no turn is added for looks that find nothing');
	pg_assert_same(false, $looks['last']['mend']);
}

function test_workspace_look_rounds_mended_in_the_first_round()
{
	$looks = ws_look_taken(array(), 'canvas:7', 'canvas', 1, array(workspace_look_rounds_fault('a'), workspace_look_rounds_fault('b')), false);

	pg_assert_same(true, $looks['last']['mend']);
	pg_assert_same(0, $looks['rounds'], 'found, not mended yet');
	pg_assert_same(2, ws_look_turns($looks), 'the turns to read again and to mend');

	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 2, array(), false);
	pg_assert_same(array(1, 2, false, false), array($looks['rounds'], $looks['last']['mended'], $looks['last']['mend'], $looks['last']['over']));
	pg_assert_same(array(), $looks['things']['canvas:7']['found']);

	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 3, array(), false);
	pg_assert_same(1, $looks['rounds'], 'a change after a clean look is no round');
}

function test_workspace_look_rounds_end_after_two()
{
	$looks = array();

	for ($i = 1; $i <= 3; $i++) {
		$looks = ws_look_taken($looks, 'canvas:7', 'canvas', $i, array(workspace_look_rounds_fault('a')), true);
	}

	pg_assert_same(array(2, 0, false, true, false), array($looks['rounds'], $looks['last']['mended'], $looks['last']['mend'], $looks['last']['over'], $looks['last']['shown']));
	pg_assert_same(4, ws_look_turns($looks));

	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 4, array(workspace_look_rounds_fault('a')), true);
	pg_assert_same(2, $looks['rounds'], 'a further change opens no round');
	pg_assert_same(4, ws_look_turns($looks));

	$looks = ws_look_taken($looks, 'canvas:8', 'canvas', 1, array(workspace_look_rounds_fault('c')), true);
	pg_assert_same(array(false, true), array($looks['last']['mend'], $looks['last']['over']), 'the rounds are the request\'s, not each drawing\'s');
}

function test_workspace_look_rounds_a_picture_is_a_look()
{
	$looks = ws_look_taken(array(), 'canvas:7', 'canvas', 1, array(), true);

	pg_assert_same(array(true, false), array($looks['last']['shown'], $looks['last']['mend']));
	pg_assert_same(2, ws_look_turns($looks), 'what the eye finds can be mended');

	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 2, array(), true);
	pg_assert_same(1, $looks['rounds']);
	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 3, array(), true);
	pg_assert_same(array(2, false), array($looks['rounds'], $looks['last']['shown']), 'no third picture');
}

function test_workspace_look_rounds_leave_what_stood_before()
{
	$old = workspace_look_rounds_fault('persons');
	$looks = ws_look_taken(array(), 'canvas:7', 'canvas', 5, array($old, workspace_look_rounds_fault('new')), false, array($old));

	pg_assert_same(array('new'), array_column($looks['last']['found'], 'layer'), 'a fault the person\'s canvas had is not the request\'s');
	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 6, array($old), false);
	pg_assert_same(array(array(), 1), array($looks['last']['found'], $looks['last']['mended']));
}

function test_workspace_look_rounds_lines_of_the_work_list()
{
	$looks = ws_look_taken(array(), 'canvas:7', 'canvas', 1, array(workspace_look_rounds_fault('Title'), workspace_look_rounds_fault('Date')), false);
	$rows = array_map('ws_look_row', ws_look_lines($looks['last'], 100));

	pg_assert_same(1, count($rows));
	pg_assert_same(array(lang('Looked at the result'), true, false), array($rows[0]['text'], $rows[0]['ok'], $rows[0]['warn']));
	pg_assert_contains('Title', $rows[0]['note']);

	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 2, array(), false);
	$lines = ws_look_lines($looks['last'], 100);
	pg_assert_same(array('mend', 'look'), array_column($lines, 'tool'));
	pg_assert_same(lang(array('string' => 'Mended {var:1} things', 'vars' => array(2))), ws_look_row($lines[0])['text']);
	pg_assert_same(lang('Nothing to mend'), ws_look_row($lines[1])['note']);
	pg_assert_contains('4,120', str_replace('.', ',', ws_look_row(array('tokens' => 4120) + $lines[1])['note']));

	$looks = array();

	for ($i = 1; $i <= 3; $i++) {
		$looks = ws_look_taken($looks, 'canvas:7', 'canvas', $i, array(workspace_look_rounds_fault('Title')), false);
	}

	$row = ws_look_row(ws_look_lines($looks['last'], 100)[0]);
	pg_assert_same(array(lang('Looked twice; 1 thing left'), true, true), array($row['text'], $row['ok'], $row['warn']), 'a warning, not a refusal');

	pg_assert_same(array(), ws_look_lines(ws_look_taken(array(), 'canvas:7', 'canvas', 1, array(), false)['last'], 100), 'nothing was seen and nothing found: no line');
	pg_assert_same(1, count(ws_look_lines(ws_look_taken(array(), 'canvas:7', 'canvas', 1, array(), true)['last'], 100)), 'a picture was looked at');
}

function test_workspace_look_rounds_what_is_left_of_a_card()
{
	$looks = ws_look_taken(array(), 'canvas:7', 'canvas', 3, array(workspace_look_rounds_fault('Title')), false);

	pg_assert_contains('Title', ws_look_left($looks, 'canvas:7', 3));
	pg_assert_same('', ws_look_left($looks, 'canvas:7', 4), 'changed since by a person');
	pg_assert_same('', ws_look_left($looks, 'canvas:8', 3));
	pg_assert_same('', ws_look_left(null, 'canvas:7', 3));

	pg_assert_same(array(), ws_look_summary(null));
	pg_assert_same(array(true), array_column(ws_look_summary($looks), 'warn'), 'left unmended, for a channel');
	$looks = ws_look_taken($looks, 'canvas:7', 'canvas', 4, array(), false);
	pg_assert_same(array(false), array_column(ws_look_summary($looks), 'warn'));
}

function workspace_look_rounds_told($look, $drawn, $sees)
{
	return ws_canvas_look_told($look + array('shown' => false, 'mend' => false, 'over' => false, 'found' => array()), $drawn, $sees);
}

function test_workspace_look_rounds_what_the_assistant_is_told()
{
	$found = array(workspace_look_rounds_fault('Title'));

	$told = workspace_look_rounds_told(array('shown' => true), true, true);
	pg_assert_contains('shown to you with the next turn', $told['look']);
	pg_assert_true($told['shown'] && !isset($told['faults']) && !isset($told['mend']), 'a clean one shown');

	$told = workspace_look_rounds_told(array(), true, false);
	pg_assert_contains('You cannot see this canvas', $told['look']);
	pg_assert_contains('found no fault', $told['look']);

	// Not drawn is said to every assistant, the one that sees too.
	foreach (array(true, false) as $sees) {
		$told = workspace_look_rounds_told(array('found' => $found, 'mend' => true), false, $sees);
		pg_assert_contains('The server could not draw this canvas', $told['look']);
		pg_assert_contains('Mend it now with edit_canvas', $told['look']);
		pg_assert_same(1, count($told['faults']));
		pg_assert_contains('Title', $told['faults'][0]);
		pg_assert_true($told['mend'], 'mend');
	}

	$told = workspace_look_rounds_told(array('found' => $found, 'over' => true), true, true);
	pg_assert_contains('Both rounds', $told['look']);
	pg_assert_true(!isset($told['mend']) && !isset($told['shown']), 'nothing more is asked for');
}

function test_workspace_look_rounds_an_answer_waits_for_the_look()
{
	pg_assert_true(ws_ai_holds_answer('draw_canvas', array('ok' => true, 'mend' => true)), 'to be mended');
	pg_assert_true(ws_ai_holds_answer('edit_canvas', array('ok' => true, 'shown' => true)), 'to be looked at');
	pg_assert_false(ws_ai_holds_answer('edit_canvas', array('ok' => true, 'looked' => 1)), 'nothing to wait for');
}

function test_workspace_look_rounds_the_picture_of_a_version()
{
	$file = array('message_id' => 5, 'file_id' => 9, 'name' => 'Banner.png', 'drawn' => 2, 'url' => 'data:x');
	$kept = ws_ai_images_kept(array($file));

	pg_assert_same(2, $kept[0]['drawn']);
	pg_assert_true(!isset($kept[0]['url']), 'no data: URL is kept');
	pg_assert_contains('the canvas you drew, version 2', ws_ai_images_lines(array('shown' => $kept, 'not_shown' => array()))[0]);
	// It takes no place of the pictures a person sends.
	pg_assert_same(1, ws_ai_images_count(array('images_asked' => array($file, array('message_id' => 6)))));
	// Its file holds the newest version, so an older one is not sent as itself.
	pg_assert_contains("\$state['drawn_now']", pg_test_function_source('ws_ai_images_messages'));
	pg_assert_contains("\$state['drawn_now']", pg_test_function_source('ws_canvas_look'));
}

function test_workspace_look_rounds_rows_of_the_talk()
{
	$rows = ws_talk_work_rows(array(
		array('tool' => 'draw_canvas', 'ok' => true),
		array('tool' => 'look', 'of' => 'canvas', 'n' => 0, 'found' => array()),
		array('tool' => 'mend', 'n' => 2),
	));

	pg_assert_same(3, count($rows));
	pg_assert_same(array('text' => 'Looked at the result', 'ok' => true, 'note' => 'Nothing to mend', 'warn' => false), $rows[1]);
	pg_assert_same('Mended 2 things', $rows[2]['text']);
}
