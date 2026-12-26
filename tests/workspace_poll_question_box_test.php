<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the poll box's layout in assets/js/workspace.js when the
 * question carries a picture of its own: pollShape() and pollLayout() run
 * in Node; the message's picture drawn in the box and never also as its
 * file card; the viewer opening on the question's picture; the poll's
 * distinct pictures (pollPictureList()) and the count mark on the figure.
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

// The channel's screen: workspace.js with the poll parts it shares with a
// talk (pg_question_stack.js).
function workspace_poll_question_box_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_question_stack.js')
		. "\n" . (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

// The text of one method of the channel screen, or ''.
function workspace_poll_question_box_test_method($name)
{
	$source = workspace_poll_question_box_test_source();

	if (!preg_match('/\n        (' . preg_quote($name, '/') . ': function \([^)]*\) \{\n.*?\n        \}),\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// Runs the layout methods in Node with the script given, which prints its
// result as JSON; null where Node is not there.
function workspace_poll_question_box_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$methods = array();

	foreach (array('pollShape', 'pollQuestionPicture', 'pollLayout', 'pollPictureList') as $name) {
		$method = workspace_poll_question_box_test_method($name);
		pg_assert_true($method !== '', 'workspace.js has ' . $name . '()');
		$methods[] = $method;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpollbox');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var S = {\n" . implode(",\n", $methods) . "\n};\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The layouts of the cases below, keyed by name.
function workspace_poll_question_box_test_layouts()
{
	return workspace_poll_question_box_test_node(<<<'JS'
var pic = { url: 'p.png', image: true };
var plain = [{ id: 1, label: 'Yes' }, { id: 2, label: 'No' }];
var other = plain.concat([{ id: 3, label: 'Other', other: true }]);
var thumbs = [{ id: 1, label: 'A', picture: pic }, { id: 2, label: 'B' }];
var allPictured = [{ id: 1, label: 'A', picture: pic }, { id: 2, label: 'B', picture: pic }];
var ask = function (extra) { return Object.assign({ agent_question: true, can_answer: true }, extra); };
var out = {
    one_other: S.pollLayout(ask({ options: other }), pic),
    several: S.pollLayout(ask({ options: plain, multiple: true }), pic),
    one_click: S.pollLayout(ask({ options: plain }), pic),
    thumbs: S.pollLayout(ask({ options: thumbs }), pic),
    answered: S.pollLayout(ask({ options: other, answered_by: { name: 'Ali' }, can_answer: false }), pic),
    withdrawn: S.pollLayout(ask({ options: other, withdrawn: true, can_answer: false }), pic),
    not_asked: S.pollLayout(ask({ options: other, can_answer: false }), pic),
    person: S.pollLayout({ options: other, can_vote: true }, pic),
    person_split: S.pollLayout({ options: allPictured }, pic),
    none_split: S.pollLayout({ options: allPictured }, null),
    none_rows: S.pollLayout({ options: thumbs }, null),
    none_text: S.pollLayout({ options: plain }, null),
    picture_of: [
        S.pollQuestionPicture({ poll: { id: 1 }, file: { url: 'q.png', image: true } }),
        S.pollQuestionPicture({ poll: { id: 1 }, file: { url: 'q.pdf', image: false } }),
        S.pollQuestionPicture({ file: { url: 'q.png', image: true } }),
        S.pollQuestionPicture({ poll: { id: 1 }, deleted: true, file: { url: 'q.png', image: true } }),
        S.pollQuestionPicture({ poll: { id: 1 }, file: null })
    ],
    list_shared: S.pollPictureList({ options: [
        { id: 1, label: 'A', picture: { url: 's.png', image: true } },
        { id: 2, label: 'B', picture: { url: 's.png', image: true } }
    ] }, null),
    list_three: S.pollPictureList({ options: [
        { id: 1, label: 'A', picture: { url: 'a.png', image: true } },
        { id: 2, label: 'B', picture: { url: 'b.png', image: true } }
    ] }, { src: 'q.png', alt: 'Which one?' }),
    list_skipped: S.pollPictureList({ options: [
        { id: 1, label: 'A', picture: { url: 'a.png', image: true } },
        { id: 2, label: 'B' },
        { id: 3, label: 'C', picture: { url: 'c.pdf', image: false } },
        { id: 4, label: 'D', picture: { url: 'd.png', image: true } }
    ] }, null),
    list_listed: S.pollPictureList({ options: [
        { id: 1, label: 'A', picture: { url: 'a.png', image: true } },
        { id: 2, label: 'B', picture: { url: 'b.png', image: true } },
        { id: 3, label: 'C', picture: { url: 'a.png', image: true } }
    ] }, { src: 'q.png', alt: 'Which one?' })
};
console.log(JSON.stringify(out));
JS
	);
}

// A question with a picture of its own takes the "question" shape whatever
// else the poll has; options keep their own pictures as thumbnails.
function test_workspace_poll_question_picture_shape()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	foreach (array('one_other', 'several', 'one_click', 'thumbs', 'answered', 'withdrawn', 'person', 'person_split') as $case) {
		pg_assert_same('question', $all[$case]['shape'], $case . ': the question\'s picture leads');
		pg_assert_same('question', $all[$case]['figure'], $case . ': the large picture is the question\'s');
		pg_assert_true($all[$case]['thumbs'], $case . ': options show their own as thumbnails');
	}
}

// Without a picture of its own the three approved shapes stay.
function test_workspace_poll_question_picture_none_keeps_three_shapes()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array('split', 'option', false), array($all['none_split']['shape'], $all['none_split']['figure'], $all['none_split']['thumbs']));
	pg_assert_same(array('rows', '', true), array($all['none_rows']['shape'], $all['none_rows']['figure'], $all['none_rows']['thumbs']));
	pg_assert_same(array('text', '', false), array($all['none_text']['shape'], $all['none_text']['figure'], $all['none_text']['thumbs']));
}

// An agent question: "Other" stays the words field with one Send; one answer
// without "Other" stays one click; several answers go with Send.
function test_workspace_poll_question_picture_answering()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false), array($all['one_other']['other_field'], $all['one_other']['direct'], $all['one_other']['send'], $all['one_other']['other_row']));
	pg_assert_same(array(false, false, true), array($all['several']['other_field'], $all['several']['direct'], $all['several']['send']));
	pg_assert_same(array(false, true, false), array($all['one_click']['other_field'], $all['one_click']['direct'], $all['one_click']['send']));
	pg_assert_same(array(false, false, true), array($all['not_asked']['other_field'], $all['not_asked']['send'], $all['not_asked']['other_row']), 'a reader not asked sees "Other" as a row');
	pg_assert_same(array(false, true), array($all['person']['other_field'], $all['person']['other_row']), 'a person\'s poll keeps "Other" as a row');
}

// Answered keeps the picture beside the chosen rows; taken back greys it.
function test_workspace_poll_question_picture_answered_and_taken_back()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array(true, false, false), array($all['answered']['answered'], $all['answered']['withdrawn'], $all['answered']['send']));
	pg_assert_same(array(false, true, false), array($all['withdrawn']['answered'], $all['withdrawn']['withdrawn'], $all['withdrawn']['send']));
}

// The question's picture is the poll message's own image file, never a
// deleted message's and never another kind of file.
function test_workspace_poll_question_picture_of_message()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array('url' => 'q.png', 'image' => true), $all['picture_of'][0]);
	pg_assert_same(array(null, null, null, null), array_slice($all['picture_of'], 1));
}

// The message draws the picture once: in the box, not also as a file card;
// the large picture opens the viewer on it, the options' pictures after it.
function test_workspace_poll_question_picture_drawn_once()
{
	$source = workspace_poll_question_box_test_source();

	pg_assert_true(strpos($source, 'if (message.file && !self.pollQuestionPicture(message)) {') !== false, 'the file card leaves out the question\'s picture');
	pg_assert_true(strpos(workspace_poll_question_box_test_method('pollPictureList'), 'images.push({ src: question.src, alt: question.alt, caption: question.alt });') !== false, 'the question\'s picture comes first in the viewer');
	pg_assert_true(substr_count($source, 'self.pollQuestionFigure(') >= 3, 'both boxes and the answered box draw the question\'s figure');
}

// The figure's text is translated.
function test_workspace_poll_question_picture_text()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	pg_assert_true(strpos($source, "'poll_question_picture_open' => lang('Open the question\\'s picture')") !== false, 'the figure\'s name is a translated text');
}

// The viewer's list holds each picture once: one file on two options is one
// entry captioned with the first option's label, and both open it.
function test_workspace_poll_pictures_one_file_once()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array(array('src' => 's.png', 'alt' => 'A', 'caption' => 'A')), $all['list_shared']['images']);
	pg_assert_same(array('1' => 0, '2' => 0), $all['list_shared']['start']);
}

// The question's picture first, then the options' in their order.
function test_workspace_poll_pictures_question_and_options()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array('q.png', 'a.png', 'b.png'), array_column($all['list_three']['images'], 'src'));
	pg_assert_same('Which one?', $all['list_three']['images'][0]['caption']);
	pg_assert_same(array('1' => 1, '2' => 2), $all['list_three']['start']);
}

// An option without a picture, or with a file that is not one, is skipped.
function test_workspace_poll_pictures_skip_unpictured()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(array('a.png', 'd.png'), array_column($all['list_skipped']['images'], 'src'));
	pg_assert_same(array('1' => 0, '4' => 1), $all['list_skipped']['start']);
}

// A clicked option whose picture was already listed starts on that entry.
function test_workspace_poll_pictures_start_of_listed()
{
	$all = workspace_poll_question_box_test_layouts();

	if ($all === null) {
		return;
	}

	pg_assert_same(3, count($all['list_listed']['images']));
	pg_assert_same(1, $all['list_listed']['start']['3'], 'the third option opens the first option\'s entry');
}

// Both large figures carry the count mark, its words translated with the
// number as a placeholder; pollPictures() opens the distinct list.
function test_workspace_poll_pictures_count_mark()
{
	$source = workspace_poll_question_box_test_source();
	$figure = workspace_poll_question_box_test_method('pollQuestionFigure');
	$pictures = workspace_poll_question_box_test_method('pollPictures');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	pg_assert_true(strpos($figure, 'self.pollFigureCount(figure, poll, question);') !== false, 'the question\'s figure carries the mark');
	pg_assert_true(strpos(workspace_poll_question_box_test_method('pollFigureCount'), "el('span', 'ws-poll-picture-count')") !== false, 'the mark has its own class, apart from a row\'s vote count (ws-poll-count)');
	pg_assert_true(strpos(workspace_poll_question_box_test_method('pollOptionFigure'), 'self.pollFigureCount(figure, poll, null);') !== false, 'the split figure carries the mark');
	pg_assert_same(3, substr_count($source, 'self.pollOptionFigure(poll)'), 'both boxes and the stack of questions draw that one figure');
	pg_assert_true(strpos($pictures, 'this.pollPictureList(poll, question)') !== false, 'the viewer opens the distinct list');
	pg_assert_true(strpos($screen, "'poll_pictures_count'    => ws_js_template('{var:1} pictures', 1)") !== false, 'the mark\'s words are a translated text');
}
