<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stack of agent questions over the message box
 * (assets/js/workspace.js): how high it may stand, which question comes to
 * the front after a look or an answer, what its keys do and what it leaves to
 * the channel bar's chip, run under node; and that one press answers once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The answers of one pure function for each list of arguments; null when it
// is not found, false when node is missing.
function workspace_question_cards_test_js($function, $calls)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/^    function ' . $function . '\([^)]*\) \{.*?^    \}$/ms', $source, $found)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwsqs') : false;

	if ($file === false) {
		return false;
	}

	file_put_contents($file, $found[0] . "\n" . 'console.log(JSON.stringify(' . json_encode($calls) . '.map(function (c) { return ' . $function . '.apply(null, c); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_question_cards_leave_the_conversation_its_room()
{
	$result = workspace_question_cards_test_js('questionStackRoom', array(array(800), array(520), array(480), array(430), array(200)));

	pg_assert_true($result !== null, 'workspace.js defines questionStackRoom()');

	if (!$result) {
		return;
	}

	pg_assert_same(array('max' => 400, 'folds' => false), $result[0], 'half the pane');
	pg_assert_same(array('max' => 260, 'folds' => false), $result[1], 'a pane 520 px high');
	pg_assert_same(false, $result[2]['folds'], '480 px still holds the head and a row');
	pg_assert_same(array('max' => 250, 'folds' => true), $result[3], 'folded; opened by hand it leaves 160 px');
	pg_assert_same(array('max' => 140, 'folds' => true), $result[4], 'never less than can be read');
}

function test_workspace_question_cards_keep_the_front_and_the_order()
{
	$held = array('ids' => array(3, 5, 8), 'front' => 5);
	$result = workspace_question_cards_test_js('questionStackNext', array(
		array($held, array(3, 5, 8, 9)),
		array($held, array(3, 8, 9)),
		array($held, array(3)),
		array($held, array(9)),
		array($held, array()),
		array(array('ids' => array(), 'front' => 0), array(3, 5)),
		array($held, array(5, 8)),
	));

	pg_assert_true($result !== null, 'workspace.js defines questionStackNext()');

	if (!$result) {
		return;
	}

	pg_assert_same(array('front' => 5, 'at' => 1, 'fresh' => array(9)), $result[0], 'a new question joins behind the card in front');
	pg_assert_same(array('front' => 8, 'at' => 1, 'fresh' => array(9)), $result[1], 'the front left: the next takes its place');
	pg_assert_same(array('front' => 3, 'at' => 0, 'fresh' => array()), $result[2], 'none after it: the one before');
	pg_assert_same(9, $result[3]['front'], 'all others left');
	pg_assert_same(array('front' => 0, 'at' => 0, 'fresh' => array()), $result[4], 'none');
	pg_assert_same(3, $result[5]['front'], 'the oldest first');
	pg_assert_same(array('front' => 5, 'at' => 0, 'fresh' => array()), $result[6], 'one before the front left');
}

function test_workspace_question_cards_take_the_keys_of_a_stack()
{
	$rows = array('words' => false, 'rtl' => false, 'rows' => 3);
	$result = workspace_question_cards_test_js('questionStackKey', array(
		array('ArrowRight', $rows), array('ArrowLeft', $rows), array('2', $rows), array('4', $rows), array('0', $rows), array('Escape', $rows), array('a', $rows),
		array('ArrowRight', array('rtl' => true) + $rows),
		array('2', array('words' => true) + $rows), array('ArrowLeft', array('words' => true) + $rows), array('Escape', array('words' => true) + $rows),
	));

	pg_assert_true($result !== null, 'workspace.js defines questionStackKey()');

	if ($result) {
		pg_assert_same(array('next', 'prev', 2, null, null, 'fold', null, 'prev', null, null, 'fold'), $result);
	}
}

// The chip leaves out what the stack holds, and only that.
function test_workspace_question_cards_take_the_questions_off_the_chip()
{
	$items = array(array('kind' => 'question', 'mine' => true), array('kind' => 'poll', 'mine' => true), array('kind' => 'question', 'mine' => false));
	$result = workspace_question_cards_test_js('openItemsBesideStack', array(array($items, true), array($items, false), array(null, true)));

	pg_assert_true($result !== null, 'workspace.js defines openItemsBesideStack()');

	if ($result) {
		pg_assert_same(array($items[1], $items[2]), $result[0]);
		pg_assert_same($items, $result[1], 'no stack on this screen: the chip lists them');
		pg_assert_same(array(), $result[2]);
	}
}

function test_workspace_question_cards_answer_once_and_by_the_boxs_own_call()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("            if (questionsBusy[item.poll_id]) {\n                return;", $js, 'one answer is on its way at a time');
	pg_assert_contains('stack.quietUntil = Date.now() + 400;', $js, 'the second press of a double click meets the next card');
	pg_assert_contains("            stack: null,\n", $js, 'a discussion beside the channel has no stack of its own');
	pg_assert_contains('question_stack: self.questionsAsked(),', $js, 'a look sends the stamp held');
	pg_assert_contains('self.questionsLook(data.question_stack, data.messages);', $js, 'and takes the stack that moved');
}
