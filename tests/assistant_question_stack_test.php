<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the questions of a talk drawn as the channel's stack
 * (assets/js/pg_assistant_questions.js over pg_question_stack.js): which
 * card comes next, what the one Send carries, that nothing is sent before
 * it, and that a talk without questions loads none of it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function assistant_question_stack_test_source($name = 'pg_assistant_questions')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $name . '.js');
}

// The answers of a pure function for each list of arguments, run with the
// file's other pure functions; false when node is missing.
function assistant_question_stack_test_js($function, $calls)
{
	$code = '';

	foreach (array('answered', 'nextOpen', 'answersOf', 'screenYes', 'ticked', 'stackRoom') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\([^)]*\) \{.*?^    \}$/ms', assistant_question_stack_test_source(), $found), $name);
		$code .= $found[0] . "\n";
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgaqs') : false;

	if ($file === false) {
		return false;
	}

	file_put_contents($file, $code . 'console.log(JSON.stringify(' . json_encode($calls) . '.map(function (c) { return ' . $function . '.apply(null, c); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

// A question without an "Other" of the person's own (the one about the
// screen) is ticked and sent as any other: its click is not the answer.
function test_question_stack_ticks_a_question_without_other_words()
{
	$given = array('can_answer' => true, 'direct' => true, 'send' => false, 'shape' => 'rows');
	$read = assistant_question_stack_test_js('ticked', array(array($given), array(array('can_answer' => false, 'direct' => false, 'send' => false))));

	if ($read !== false) {
		pg_assert_same(array(false, true, 'rows'), array($read[0]['direct'], $read[0]['send'], $read[0]['shape']));
		pg_assert_same(array(false, false), array($read[1]['direct'], $read[1]['send']));
	}

	pg_assert_same(1, preg_match('/view\.pollLayout = function \(poll, picture\) \{\s+return ticked\(parts\.methods\.pollLayout\.call\(view, poll, picture\)\);/', assistant_question_stack_test_source()));
}

// One question has no next one: its button says Send from the start.
function test_question_stack_names_the_button_of_a_single_question()
{
	pg_assert_same(1, preg_match('/send\.textContent = t\(\(ready \|\| \(all\.length === 1\)\) \? "send" : "qs_next"\);/', assistant_question_stack_test_source()));
}

function test_question_stack_brings_the_next_unanswered_question()
{
	$one = array('ticks' => array(4), 'words' => '');
	$own = array('ticks' => array(), 'words' => 'the shop');
	$none = array('ticks' => array(), 'words' => '  ');
	$result = assistant_question_stack_test_js('nextOpen', array(
		array(array(1, 2, 3), 1, array('1' => $one)),
		array(array(1, 2, 3), 1, array('1' => $one, '2' => $own)),
		array(array(1, 2, 3), 3, array('1' => $none, '3' => $one)),
		array(array(1, 2, 3), 2, array('1' => $one, '3' => $one)),
		array(array(1, 2, 3), 3, array('1' => $one, '2' => $own, '3' => $one)),
	));

	if ($result !== false) {
		pg_assert_same(array(2, 3, 1, 2, 0), $result, 'after the front one, round to the first, itself while open, 0 when none is left');
	}
}

// Only the ticks of the question about the screen are its yes.
function test_question_stack_knows_the_yes_to_the_screen()
{
	$screen = array('watch' => 4, 'picture' => 5);
	$answer = function ($id) {
		return array(array('poll_id' => 1, 'option_ids' => $id ? array($id) : array(), 'other_text' => ''));
	};
	$result = assistant_question_stack_test_js('screenYes', array(array($answer(4), $screen), array($answer(5), $screen), array($answer(6), $screen), array(array(), $screen), array($answer(4), null)));

	if ($result !== false) {
		pg_assert_same(array('watch', 'picture', '', '', ''), $result);
	}
}

function test_question_stack_sends_every_answer_together()
{
	$item = function ($id, $first) {
		return array('poll_id' => $id, 'message' => array('poll' => array('options' => array(array('id' => $first), array('id' => $first + 1), array('id' => $first + 2, 'other' => 1)))));
	};
	$result = assistant_question_stack_test_js('answersOf', array(
		array(array($item(5, 10), $item(6, 20), $item(7, 30)), array(
			'5' => array('ticks' => array(10), 'words' => ''),
			'6' => array('ticks' => array(20, 21), 'words' => ' and the shop '),
			'7' => array('ticks' => array(), 'words' => ' '),
		)),
	));

	if ($result !== false) {
		pg_assert_same(array(
			array('poll_id' => 5, 'option_ids' => array(10), 'other_text' => ''),
			array('poll_id' => 6, 'option_ids' => array(20, 21, 22), 'other_text' => 'and the shop'),
		), $result[0], 'words go with "Other"; a question left open is not in it');
	}
}

function test_question_stack_leaves_the_talk_its_room()
{
	$result = assistant_question_stack_test_js('stackRoom', array(array(600), array(300), array(200)));

	if ($result !== false) {
		pg_assert_same(array(408, false), array($result[0]['max'], $result[0]['folds']));
		pg_assert_same(true, $result[1]['folds'], 'a low column starts folded');
		pg_assert_same(180, $result[2]['max']);
	}
}

// One way out of the page, taken by the last button and by "Go on without
// answering"; a choice only keeps the answer.
function test_question_stack_sends_from_one_place()
{
	$source = assistant_question_stack_test_source();

	pg_assert_same(1, substr_count($source, 'host.send('));
	pg_assert_same(array('post(false)', 'post(true)', 'post(skip)'), array_values(array_unique(array_filter(array('post(false)', 'post(true)', 'post(skip)'), function ($call) use ($source) {
		return substr_count($source, $call) === 1;
	}))));
	pg_assert_same(1, preg_match('/view\.questionKept = function.*?\n        \};/s', $source, $kept));
	pg_assert_same(0, substr_count($kept[0], 'post('), 'a choice sends nothing');
	pg_assert_contains('window.pgQuestionStack(kit())', $source, 'the cards are the channel\'s');
}

// The script and its words come only where something of it is drawn.
function test_question_stack_is_loaded_only_with_a_question()
{
	$plain = array('lines' => array(array('id' => 1), array('id' => 2, 'answer' => null)), 'questions' => array('request_id' => 0, 'items' => array()));
	pg_assert_same($plain, pg_assistant_talk_questions_kit($plain));
	pg_assert_same(array('running' => false), pg_assistant_talk_questions_kit(array('running' => false)));

	foreach (array(
		array('lines' => array(), 'questions' => array('items' => array(array('poll_id' => 1)))),
		array('lines' => array(array('id' => 1, 'answer' => array('poll_id' => 1)))),
	) as $data) {
		$kit = pg_assistant_talk_questions_kit($data)['questions_kit'];
		pg_assert_contains('pg_assistant_questions', implode(' ', $kit['scripts']));
		pg_assert_true($kit['words']['qa_skip'] !== '');
	}

	pg_assert_same(0, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/pg_assistant.txt'), 'pg_assistant_questions.js'));
}

// Every word the cards ask for is given to the talk, but for those of the
// channel's own foot and of a question found again in the channel's lines.
function test_question_stack_has_its_words()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions_screen.php');
	$words = ws_talk_questions_words();

	preg_match_all("/\bt\(['\"]([a-z_]+)['\"]/", assistant_question_stack_test_source() . assistant_question_stack_test_source('pg_question_stack'), $asked);
	pg_assert_same(array(), array_values(array_diff(array_unique($asked[1]), array_keys($words), array('qs_', 'aq_taken_back_note', 'aq_click_answers', 'aq_only'))));
	pg_assert_true(isset($words['qs_prev'], $words['qs_next']));
}
