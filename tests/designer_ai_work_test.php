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

function test_designer_ai_work_other_tools_leave_no_line()
{
	pg_assert_same(null, pg_design_ai_work_line_of('read_record', array(), array(), ''), 'only page tools are listed');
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

function pg_test_talk_turn($id, $words, $reply = '', $proposals = array(), $lines = array())
{
	return pg_design_ai_talk_turn(
		array('id' => $id, 'page_id' => 7, 'node_id' => '', 'message_id' => 0, 'note_id' => 0, 'requested_by' => 3, 'status' => 'answered',
			'note_text' => $words, 'note_reply' => $reply, 'error' => '', 'created_at' => 1765500000 + $id),
		$proposals, $lines);
}

function test_designer_ai_talk_turn_without_tools_is_told()
{
	$turns = array(
		pg_test_talk_turn(1, 'Can you see this conversation?', 'Yes, I see it.'),
		pg_test_talk_turn(2, 'I already changed the heading myself.', ''),
		pg_test_talk_turn(3, 'Make the button green.', 'Done.', array(array('summary' => 'Green button', 'status' => 'applied', 'steps' => '{"lines":["Set the button colour"]}'))),
	);
	$text = pg_design_ai_talk_text($turns);

	pg_assert_contains('Person: Can you see this conversation?', $text, 'a turn in words only is told');
	pg_assert_contains('Assistant: Yes, I see it.', $text, 'with its reply');
	pg_assert_contains('Person: I already changed the heading myself.', $text, 'a turn without a reply is told');
	pg_assert_contains('Assistant: (no reply)', $text, 'and says it has none');
	pg_assert_contains('Proposed (applied): Green button', $text, 'a proposal: its status and summary');
	pg_assert_contains('  - Set the button colour', $text, 'and its rows');
	pg_assert_true(strpos($text, 'Can you see') < strpos($text, 'Make the button'), 'oldest first');
	pg_assert_same('', pg_design_ai_talk_text(array()), 'no turn, no text');
}

function test_designer_ai_talk_six_full_turns_then_lines()
{
	$turns = array();

	for ($i = 1; $i <= 30; $i++) {
		$turns[] = pg_test_talk_turn($i, 'Words ' . $i . ' ' . str_repeat('w', 200), 'Reply ' . $i);
	}

	$text = pg_design_ai_talk_text($turns);

	pg_assert_same(PG_DESIGN_AI_TALK_FULL, substr_count($text, "\nPerson: "), 'the newest six in full');
	pg_assert_same(PG_DESIGN_AI_TALK_LINES, preg_match_all('/^- \d{4}-/m', $text), 'twenty older turns in one line each');
	pg_assert_contains('Person: Words 30 ', $text, 'the newest is full');
	pg_assert_contains('"Words 24 ', $text, 'the one before the six is a line');
	pg_assert_false(strpos($text, 'Words 4 ') !== false, 'past the twenty lines nothing is told');
	pg_assert_contains('…" -> answered "Reply 24"', $text, 'a line: the words shortened and what was done');
}

function test_designer_ai_talk_limit_turns_full_into_lines()
{
	$turns = array();

	for ($i = 1; $i <= 6; $i++) {
		$turns[] = pg_test_talk_turn($i, 'Ask ' . $i, 'Reply ' . $i . ' ' . str_repeat('r', 1900));
	}

	$text = pg_design_ai_talk_text($turns, 6000);

	pg_assert_true(mb_strlen($text) <= 6000, 'the block stays under the limit');
	pg_assert_contains('Person: Ask 6', $text, 'the newest stays full');
	pg_assert_contains('"Ask 1" -> answered', $text, 'the oldest full turn became a line');
	pg_assert_true(substr_count($text, "\nPerson: ") < 6, 'fewer turns in full');
	pg_assert_true(mb_strlen(pg_design_ai_talk_text($turns)) <= PG_DESIGN_AI_TALK_MAX, 'the default limit holds');
}

function test_designer_ai_talk_belongs_to_the_page_after_the_mark()
{
	$row = array('id' => 100, 'page_id' => 7, 'requested_by' => 3);
	$old = array('id' => 60, 'page_id' => 7, 'node_id' => '', 'message_id' => 0, 'note_id' => 0, 'requested_by' => 9);

	pg_assert_true(pg_design_ai_talk_belongs($old, $row, 0), 'an earlier request of the page, by anyone');
	pg_assert_false(pg_design_ai_talk_belongs($old, $row, 60), 'nothing before the separator');
	pg_assert_true(pg_design_ai_talk_belongs($old, $row, 59), 'after the separator');
	pg_assert_false(pg_design_ai_talk_belongs(array_merge($old, array('id' => 100)), $row, 0), 'not the request itself');
	pg_assert_false(pg_design_ai_talk_belongs(array_merge($old, array('id' => 120)), $row, 0), 'nothing newer');
	pg_assert_false(pg_design_ai_talk_belongs(array_merge($old, array('page_id' => 8)), $row, 0), 'another page');
	pg_assert_false(pg_design_ai_talk_belongs(array_merge($old, array('message_id' => 5)), $row, 0), 'a channel message');
	pg_assert_false(pg_design_ai_talk_belongs(array_merge($old, array('note_id' => 5)), $row, 0), 'a note');

	$site = array_merge($old, array('page_id' => 8, 'node_id' => PG_DESIGN_AI_SITE));

	pg_assert_true(pg_design_ai_talk_belongs(array_merge($site, array('requested_by' => 3)), $row, 0), 'the asker\'s request for the whole site, as the tab shows it');
	pg_assert_false(pg_design_ai_talk_belongs($site, $row, 0), 'another person\'s site request on another page');
}

function test_designer_ai_talk_marks()
{
	$marks = pg_design_ai_talk_add_mark(array(), array('after' => 40, 'at' => 1, 'by' => 3));
	$marks = pg_design_ai_talk_add_mark($marks, array('after' => 40, 'at' => 2, 'by' => 3));

	pg_assert_same(1, count($marks), 'pressed twice with no request between: one mark');

	$marks = pg_design_ai_talk_add_mark($marks, array('after' => 55, 'at' => 3, 'by' => 4));

	pg_assert_same(55, pg_design_ai_talk_after($marks), 'the newest mark counts');
	pg_assert_same(0, pg_design_ai_talk_after(array()), 'no mark, the whole list');

	for ($i = 1; $i <= 30; $i++) {
		$marks = pg_design_ai_talk_add_mark($marks, array('after' => 100 + $i, 'at' => $i, 'by' => 3));
	}

	pg_assert_same(PG_DESIGN_AI_TALK_MARKS, count($marks), 'the oldest marks go');
}
