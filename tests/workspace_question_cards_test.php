<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stack of agent questions over the message box
 * (assets/js/pg_question_stack.js, workspace.js): how high it may stand, which question comes to
 * the front after a look or an answer, what its keys do and what it leaves to
 * the channel bar's chip, run under node; that one press answers once; and
 * the phone's form of it, a line and a sheet from the bottom.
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

// The channel's screen: workspace.js with the stack it shares with a talk
// (pg_question_stack.js).
function workspace_question_cards_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_question_stack.js')
		. "\n" . (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

// The answers of one pure function for each list of arguments; null when it
// is not found, false when node is missing.
function workspace_question_cards_test_js($function, $calls, $file = 'workspace.js')
{
	$source = ($file === 'workspace.js') ? workspace_question_cards_test_source() : (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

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

// Which key sends the words of "Other": the same in the panel and on the
// guest's page.
function test_workspace_question_words_are_sent_by_enter_alone()
{
	$cases = array(
		array(true, array('key' => 'Enter'), false, 'Enter'),
		array(false, array('key' => 'Enter', 'shiftKey' => true), false, 'Shift+Enter starts a line'),
		array(true, array('key' => 'Enter', 'ctrlKey' => true), false, 'Ctrl+Enter'),
		array(true, array('key' => 'Enter', 'metaKey' => true), false, 'Cmd+Enter'),
		array(false, array('key' => 'Enter', 'ctrlKey' => true, 'shiftKey' => true), false, 'Shift never sends'),
		array(false, array('key' => 'Enter', 'isComposing' => true), false, 'the Enter of an input method'),
		array(false, array('key' => 'Enter', 'keyCode' => 229), false, 'the same in Safari'),
		array(false, array('key' => 'Enter'), true, 'a touch screen: the button sends'),
		array(false, array('key' => 'a'), false, 'a letter'),
	);
	$calls = array_map(function ($case) { return array($case[1], $case[2]); }, $cases);

	foreach (array('workspace.js' => 'wordsKeySends', 'workspace_guest.js' => 'enterSends') as $file => $function) {
		$result = workspace_question_cards_test_js($function, $calls, $file);

		pg_assert_true($result !== null, $file . ' defines ' . $function . '()');

		foreach ($result ?: array() as $at => $sends) {
			pg_assert_same($cases[$at][0], $sends, $file . ': ' . $cases[$at][3]);
		}
	}

	$js = workspace_question_cards_test_source();
	pg_assert_same(3, preg_match_all('/= wordsField\(/', $js), 'the poll, the question\'s box and the stack share one field');
	pg_assert_contains("querySelectorAll('input, textarea, button.ws-poll-send-button')", $js, 'the field is off while the answer is on its way');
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
	$js = workspace_question_cards_test_source();

	pg_assert_contains("            if (questionsBusy[item.poll_id]) {\n                return;", $js, 'one answer is on its way at a time');
	pg_assert_contains('stack.quietUntil = Date.now() + 400;', $js, 'the second press of a double click meets the next card');
	pg_assert_contains("            stack: null,\n", $js, 'a discussion beside the channel has no stack of its own');
	pg_assert_contains('question_stack: self.questionsAsked(),', $js, 'a look sends the stamp held');
	pg_assert_contains('self.questionsLook(data.question_stack, data.messages);', $js, 'and takes the stack that moved');
}

// The sheet of a phone: the dimmed page stays in reach over it, and with the
// keyboard up it stands on the keyboard and takes what is left.
function test_workspace_question_cards_sheet_fits_the_screen_and_the_keyboard()
{
	$result = workspace_question_cards_test_js('questionSheetRoom', array(array(844, 844, 0), array(640, 640, 0), array(500, 844, 0), array(290, 640, 60), array(140, 640, 0)));

	pg_assert_true($result !== null, 'workspace.js defines questionSheetRoom()');

	if (!$result) {
		return;
	}

	pg_assert_same(array('max' => 717, 'under' => 0), $result[0], '390 x 844');
	pg_assert_same(array('max' => 544, 'under' => 0), $result[1], '360 x 640: 96 px of the page to press on');
	pg_assert_same(array('max' => 484, 'under' => 344), $result[2], 'on the keyboard');
	pg_assert_same(array('max' => 274, 'under' => 290), $result[3], 'the page pushed up by the keyboard');
	pg_assert_same(140, $result[4]['max'], 'never less than can be read');
}

function workspace_question_cards_test_method($name)
{
	$source = workspace_question_cards_test_source();

	return preg_match('/^        ' . $name . ': function \(.*?^        \},?$/ms', $source, $found) ? $found[0] : '';
}

// A phone has the same stack: its chip leaves the questions out and its look
// asks for it. Only the form differs.
function test_workspace_question_cards_are_asked_for_on_a_phone_too()
{
	$shown = workspace_question_cards_test_method('questionsShown');

	pg_assert_true($shown !== '', 'questionsShown() is there');
	pg_assert_false(strpos($shown, 'questionsWide') !== false, 'whatever the width');
	pg_assert_false(strpos(workspace_question_cards_test_method('messageNode'), 'questionsWide') !== false, 'the line of an answer too');
}

// Never by itself, never over the message box: the card opens only on the
// press of the line, in a dialog of its own, and one function draws and
// answers it at every width.
function test_workspace_question_cards_open_as_a_sheet_on_a_phone()
{
	$js = workspace_question_cards_test_source();
	$sheet = workspace_question_cards_test_method('openQuestionSheet');

	pg_assert_contains("el('dialog', 'drawer drawer-bottom ws-qs-sheet pg-round')", $sheet);
	pg_assert_contains('showOffcanvas(sheet)', $sheet);
	pg_assert_same(2, substr_count($js, 'self.openQuestionSheet('), 'the line\'s press, and a card in use when the phone is turned');
	pg_assert_contains('self.openQuestionSheet(', workspace_question_cards_test_method('foldQuestions'));
	pg_assert_contains('return !this.stack.sheet;', workspace_question_cards_test_method('questionsFolded'));
	pg_assert_same(1, substr_count($js, 'self.questionCardNode('), 'one card');
	pg_assert_same(1, substr_count($js, "\n        answerQuestion: function ("), 'one answer');
	pg_assert_contains('self.closeQuestionSheet(', workspace_question_cards_test_method('drawCenter'));
}

// Runs methods of the stack under node on a view with no page behind it: $script
// prints its result as JSON. null where node is not there.
function workspace_question_cards_test_run($names, $script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwsqv') : false;

	if ($file === false) {
		return null;
	}

	$methods = array();

	foreach ($names as $name) {
		$method = rtrim(workspace_question_cards_test_method($name), ',');
		pg_assert_true($method !== '', $name . '() is there');
		$methods[] = $method;
	}

	file_put_contents($file, "var questionDrafts = {}, questionsBusy = {};\nfunction t(key) { return Array.prototype.slice.call(arguments).join(' '); }\n"
		. "var view = {\n" . implode(",\n", $methods) . "\n};\n"
		. "view.channel = {id: 4}; view.sayQuestions = function () {}; view.findMessage = function () { return null; };\n"
		. "function draft(id, words, channel) { questionDrafts[id] = {ticks: [], words: words, channelId: channel || 4, item: {poll_id: id, message_id: id * 10}}; }\n"
		. "function item(id) { return {poll_id: id, message_id: id * 10}; }\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Words half written in a question that left stand in the line until the
// reader takes them or closes it: another word about a question does not take
// their place.
function test_workspace_question_cards_keep_the_words_of_each_question_that_left()
{
	$result = workspace_question_cards_test_run(array('questionDropped', 'noteQuestions'), <<<'JS'
var out = {};
draft(1, 'Ship on Monday');
draft(2, 'Ask Ayla first');
view.questionDropped(item(1), true);
view.questionDropped(item(2), false);
out.two = view.questionNotes[4].words;
view.noteQuestions(null);
out.answered = view.questionNotes[4] && view.questionNotes[4].words;
view.noteQuestions({pollId: 3, text: 'refused', words: ''});
out.refused = [view.questionNotes[4].text, view.questionNotes[4].words];
view.noteQuestions(null, true);
out.closed = view.questionNotes[4];
view.noteQuestions({pollId: 3, text: 'refused', words: ''});
view.noteQuestions(null);
out.plain = view.questionNotes[4];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same("Ship on Monday\nAsk Ayla first", $result['two'], 'two questions left in one look');
	pg_assert_same("Ship on Monday\nAsk Ayla first", $result['answered'], 'an answer to a third question takes nothing away');
	pg_assert_same(array('refused', "Ship on Monday\nAsk Ayla first"), $result['refused'], 'nor does a refusal');
	pg_assert_same(null, $result['closed'], 'closed, or taken, by the reader');
	pg_assert_same(null, $result['plain'], 'a word without the reader\'s words goes by itself');

	$note = workspace_question_cards_test_method('questionNoteNode');
	pg_assert_same(2, substr_count($note, 'self.noteQuestions(null, true);'), 'the line\'s two buttons');
}

// Drafts are kept from one channel to another; a question answered or taken
// back while the reader was in the other one says so and gives the words back.
function test_workspace_question_cards_give_the_words_back_when_the_channel_opens()
{
	$result = workspace_question_cards_test_run(array('questionsOpened', 'questionDropped', 'noteQuestions'), <<<'JS'
var out = {};
view.questions = {items: [item(2)], total: 1};
draft(1, 'Ship on Monday');
draft(2, 'Ask Ayla first');
draft(3, 'Of another channel', 9);
view.questionsOpened();
out.note = view.questionNotes[4];
out.drafts = Object.keys(questionDrafts);
view.questionNotes = {};
draft(1, 'Past the thirty shown');
view.questions = {items: [item(2)], total: 40};
view.questionsOpened();
out.more = view.questionNotes[4] || null;
view.questions = null;
view.questionsOpened();
console.log(JSON.stringify(out));
JS
	);

	if (is_array($result)) {
		pg_assert_same('Ship on Monday', $result['note']['words']);
		pg_assert_same(array('2', '3'), $result['drafts'], 'the open one and the other channel\'s stay');
		pg_assert_same(null, $result['more'], 'it may be past those the stack holds');
	}

	$js = workspace_question_cards_test_source();
	pg_assert_contains("self.takeQuestions(data.question_stack || null);\n                self.questionsOpened();", $js);
	pg_assert_contains('draft.channelId = self.channel.id;', workspace_question_cards_test_method('questionCardNode'));
}

// A card that comes by itself under the pointer, or changes its words there,
// takes no press for a moment: nobody answers what they could not read.
function test_workspace_question_cards_come_quiet_with_new_words()
{
	$result = workspace_question_cards_test_run(array('questionIsNew'), <<<'JS'
function asks(id, mark) { return {poll_id: id, message: {poll: {words_mark: mark}}}; }
view.stack = {asks: ''};
var out = [];
[asks(1, 'a'), asks(1, 'a'), asks(1, 'b'), null, asks(1, 'b'), asks(2, 'c'), asks(2, 'c')].forEach(function (one) {
    out.push(view.questionIsNew(one));
});
console.log(JSON.stringify(out));
JS
	);

	if (is_array($result)) {
		pg_assert_same(array(true, false, true, false, true, true, false), $result, 'the first, reworded, folded, opened again, the next');
	}

	pg_assert_contains('if (fresh || motion) {', workspace_question_cards_test_method('drawQuestions'));
}
