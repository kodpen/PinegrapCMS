<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the work's list of a request to the Page Design Studio's
 * Assistant (includes/designer_ai_work.php): the line a tool call leaves,
 * the list's limit, the kept transcript, who may take a request up again,
 * and the words the editor shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function test_designer_ai_work_read_page_line()
{
	$line = pg_design_ai_work_line_of('read_page', array(), array('html' => '<p></p>'), 'Home');

	pg_assert_same('read', $line['kind'], 'a whole page read');
	pg_assert_same('Home', $line['where'], 'the page is named');
	pg_assert_true($line['ok'], 'it came out');

	$line = pg_design_ai_work_line_of('read_page', array('node' => 'n4'), array('html' => ''), 'Home');

	pg_assert_same('read_node', $line['kind'], 'one element read');
}

function test_designer_ai_work_search_line_counts_places()
{
	$line = pg_design_ai_work_line_of('find_text', array('words' => "  autumn\n sale "), array('places' => array(1, 2, 3)), 'ignored');

	pg_assert_same('find', $line['kind'], 'a search');
	pg_assert_same('autumn sale', $line['q'], 'the words, spaces folded');
	pg_assert_same(3, $line['n'], 'the places found');
	pg_assert_same('', $line['where'], 'a search is about no one page');
}

function test_designer_ai_work_refused_change_is_marked()
{
	$line = pg_design_ai_work_line_of('page_set', array(), array('error' => 'Read the page first.'), 'Home');

	pg_assert_same('change', $line['kind'], 'a change');
	pg_assert_same('page_set', $line['tool'], 'the tool is kept for its words');
	pg_assert_false($line['ok'], 'an error is a refused line');
}

// A tool of the talk is listed by the talk's words and names no page.
function test_designer_ai_work_lists_the_talks_tools()
{
	$line = pg_design_ai_work_line_of('read_record', array(), array(), 'Home');

	pg_assert_same(array('talk', ''), array($line['kind'], $line['where']));
	pg_assert_same(ws_talk_work_label('read_record'), pg_design_ai_work_present(array($line))[0]['what']);
	pg_assert_same(null, pg_design_ai_work_line_of('load_tools', array(), array(), ''), 'what was loaded is no work');
}

function test_designer_ai_work_list_keeps_the_newest()
{
	$lines = array();

	for ($i = 1; $i <= 5; $i++) {
		$lines = pg_design_ai_work_append($lines, array('n' => $i), 3);
	}

	pg_assert_same(3, count($lines), 'the limit holds');
	pg_assert_same(3, $lines[0]['n'], 'the oldest went');
	pg_assert_same(5, $lines[2]['n'], 'the newest stays last');
}

function test_designer_ai_work_transcript_leaves_out_the_page()
{
	$talk = pg_design_ai_work_transcript(array(
		array('role' => 'system', 'content' => 'the prompt'),
		array('role' => 'user', 'content' => 'the page and the request'),
		array('role' => 'assistant', 'content' => 'Reading.', 'tool_calls' => array(
			array('id' => 'c1', 'type' => 'function', 'function' => array('name' => 'read_page', 'arguments' => '{"node":"n2"}')),
		)),
		array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => str_repeat('x', 2000)),
	));

	pg_assert_same(2, count($talk), 'the prompt and the first message are left out');
	pg_assert_same('assistant', $talk[0][0], 'the assistant first');
	pg_assert_contains('read_page({"node":"n2"})', $talk[0][1], 'its call with its arguments');
	pg_assert_true(mb_strlen($talk[1][1]) <= PG_DESIGN_AI_WORK_TALK_CUT + 1, 'a long tool answer is cut');
}

function test_designer_ai_work_only_the_asker_takes_up_a_stopped_request()
{
	$row = array('id' => 9, 'page_id' => 3, 'message_id' => 0, 'note_id' => 0, 'status' => 'cancelled', 'requested_by' => 7);
	$work = array('continued_by' => 0);

	pg_assert_true(pg_design_ai_work_resumable($row, 7, $work), 'the asker may');
	pg_assert_false(pg_design_ai_work_resumable($row, 8, $work), 'another person may not');
	pg_assert_false(pg_design_ai_work_resumable($row, 7, array('continued_by' => 10)), 'not twice');

	$row['status'] = 'answered';
	pg_assert_false(pg_design_ai_work_resumable($row, 7, $work), 'an answered request is done');

	$row['status'] = 'failed';
	pg_assert_true(pg_design_ai_work_resumable($row, 7, $work), 'a refused one may');

	$row['message_id'] = 5;
	pg_assert_true(pg_design_ai_work_resumable($row, 7, $work), 'its line of the talk keeps it the editor\'s');

	$row['page_id'] = 0;
	pg_assert_false(pg_design_ai_work_resumable($row, 7, $work), 'a channel request is not the editor\'s');
}

function test_designer_ai_work_line_text_for_the_model()
{
	pg_assert_same('- searched for "sale"', pg_design_ai_work_line_text(array('kind' => 'find', 'q' => 'sale', 'ok' => true)), 'a search');
	pg_assert_same('- proposed 4 changes on "Home"', pg_design_ai_work_line_text(array('kind' => 'proposed', 'n' => 4, 'where' => 'Home', 'ok' => true)), 'a proposal');
	pg_assert_same('- called page_css on "Home" (refused)', pg_design_ai_work_line_text(array('kind' => 'change', 'tool' => 'page_css', 'where' => 'Home', 'ok' => false)), 'a refused change');
}

function test_designer_ai_work_present_states()
{
	$shown = pg_design_ai_work_present(array(
		array('kind' => 'read', 'where' => 'Home', 'ok' => true),
		array('kind' => 'proposed', 'n' => 1, 'where' => 'Home', 'ok' => true),
		array('kind' => 'change', 'tool' => 'page_remove', 'where' => 'Home', 'ok' => false),
	));

	pg_assert_same('done', $shown[0]['state'], 'a read is done');
	pg_assert_same('proposed', $shown[1]['state'], 'a proposal');
	pg_assert_same('refused', $shown[2]['state'], 'a refused change');
	pg_assert_true($shown[2]['result'] !== '', 'a refused line says so');
	pg_assert_same('Home', $shown[0]['where'], 'the place');
}
