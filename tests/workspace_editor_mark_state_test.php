<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the state the Workspace writing box reads before a mark button
 * puts its mark on or takes it off (assets/js/workspace_editor.js,
 * marksAt()): a selection has a mark when every word it selects carries it.
 * Run under Node on a small stand-in for the page's nodes and a range: a
 * double-click takes the word and the space after it, which starts the next
 * text node; that space is no word, so a marked word reads as marked and the
 * button takes the mark off (bold, italic, strike-through and highlight).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_editor_highlight_test.php');

// Runs marksAt() under Node on each case and answers the marks it read;
// null when Node is not installed. A case is [tag, before, marked, after,
// start offset in before, end offset in after]: the box holds before,
// <tag>marked</tag> and after, and the selection runs from the start offset
// in before (null: from the start of the marked word) to the end offset in
// after (null: to the end of the marked word).
function workspace_editor_mark_state_test_run($cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\n"
		. "function text(value) { return { nodeType: 3, nodeValue: value, parentNode: null }; }\n"
		. "function element(tag, kids) { var e = { nodeType: 1, tagName: tag, nodeName: tag, childNodes: [], parentNode: null,\n"
		. "  closest: function () { return null; },\n"
		. "  contains: function (n) { for (var at = n; at; at = at.parentNode) { if (at === e) { return true; } } return false; } };\n"
		. "  kids.forEach(function (k) { k.parentNode = e; e.childNodes.push(k); }); return e; }\n"
		. "function textsOf(node) { return (node.nodeType === 3) ? [node] : [].concat.apply([], node.childNodes.map(textsOf)); }\n"
		. "var NodeFilter = { SHOW_TEXT: 4 };\n"
		. "var document = { createTreeWalker: function (root) { var list = textsOf(root); var i = -1;\n"
		. "  return { currentNode: null, nextNode: function () { i++; this.currentNode = list[i] || null; return !!list[i]; } }; } };\n";

	$script .= workspace_editor_highlight_test_var('MARKS');

	foreach (array('markOf', 'sealed', 'pickedText', 'textsIn', 'waiting', 'marksAt') as $name) {
		$part = workspace_editor_highlight_test_function($name);
		pg_assert_true($part !== '', $name . ' is found');
		$script .= $part;
	}

	$script .= "\nvar cases = " . json_encode($cases) . ";\n"
		. "console.log(JSON.stringify(cases.map(function (c) {\n"
		. "  var before = text(c[1]); var word = text(c[2]); var after = text(c[3]);\n"
		. "  var surface = element('DIV', [before, element(c[0], [word]), after]);\n"
		. "  var order = textsOf(surface);\n"
		. "  var range = { startContainer: (c[4] === null) ? word : before, startOffset: (c[4] === null) ? 0 : c[4],\n"
		. "    endContainer: (c[5] === null) ? word : after, endOffset: (c[5] === null) ? c[2].length : c[5], collapsed: false,\n"
		. "    commonAncestorContainer: surface,\n"
		. "    intersectsNode: function (n) { var at = order.indexOf(n); return at >= order.indexOf(this.startContainer) && at <= order.indexOf(this.endContainer); } };\n"
		. "  return marksAt(surface, range);\n"
		. "})));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwsstate');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . $printed);

	return is_array($answer) ? $answer : array();
}

// A double-clicked marked word with the space after it: the mark is read as
// on, so the button takes it off, for each of the four marks.
function test_workspace_editor_mark_state_word_and_trailing_space()
{
	$marks = array('bold' => 'B', 'italic' => 'I', 'strike' => 'S', 'highlight' => 'MARK');
	$cases = array();

	foreach ($marks as $tag) {
		$cases[] = array($tag, 'say ', 'word', ' and more', null, 1);
	}

	$answer = workspace_editor_mark_state_test_run($cases);

	if ($answer === null) {
		return;
	}

	$i = 0;

	foreach ($marks as $name => $tag) {
		pg_assert_true($answer[$i][$name] === true, $name . ': the word and the space after it read as marked');
		$i++;
	}
}

// A selection reaching into a word of the unmarked text is not all marked,
// and a space before the word, like the one after it, does not count.
function test_workspace_editor_mark_state_words_beyond_the_mark()
{
	$answer = workspace_editor_mark_state_test_run(array(
		array('MARK', 'say ', 'word', ' and more', null, 4),
		array('MARK', 'say ', 'word', ' and more', 3, 1),
		array('MARK', 'say ', 'word', ' and more', 2, null),
		array('B', 'say ', 'word', ' and more', null, null),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_true($answer[0]['highlight'] === false, 'a word after the mark is selected too');
	pg_assert_true($answer[1]['highlight'] === true, 'spaces on both sides');
	pg_assert_true($answer[2]['highlight'] === false, 'a letter before the mark is selected too');
	pg_assert_true($answer[3]['bold'] === true, 'the word alone');
	pg_assert_true($answer[3]['italic'] === false, 'a mark the word does not carry');
}
