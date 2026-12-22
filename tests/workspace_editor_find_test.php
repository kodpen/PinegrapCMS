<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for find and replace in the Workspace writing boxes
 * (assets/js/workspace_editor.js). Run under Node: findFold() answers how a
 * search without "Match case" compares letters, findMatches() where a query
 * occurs, findReplace() what the text nodes hold after a replacement. The
 * rest holds the wiring: Ctrl+F in a message box opens the search palette
 * narrowed to the channel, find and replace on Ctrl+H (Cmd+Option+F on a
 * Mac) and on Ctrl+F in the other boxes, the bar's labelled fields, its live
 * count, Escape, one undo step and the labels sent from
 * ws_editor_js_strings().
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
require_once(__DIR__ . '/workspace_editor_link_keys_test.php');

// Letters as a search without "Match case" compares them, one for one.
function test_workspace_editor_find_fold()
{
	$answer = workspace_editor_link_keys_test_run(array('findFold'), 'cases.map(function (one) { return findFold(one); })', array('Kodpen', 'İSTANBUL', 'ılık', 'Iğdır', 'ÇAĞ', ''));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('kodpen', 'istanbul', 'ilik', 'iğdir', 'çağ', ''), $answer);

	foreach (array('Kodpen', 'İSTANBUL', 'ılık', 'Iğdır', 'ÇAĞ') as $i => $word) {
		pg_assert_same(mb_strlen($word, 'UTF-8'), mb_strlen($answer[$i], 'UTF-8'), $word . ' keeps its length');
	}
}

// Where a query occurs: left to right, never overlapping, case as asked.
function test_workspace_editor_find_matches()
{
	$cases = array(
		array('one two one', 'one', false),
		array('One two ONE', 'one', false),
		array('One two ONE', 'one', true),
		array('aaaa', 'aa', false),
		array('abc', '', false),
		array('abc', 'x', false),
		array('İstanbul istanbul', 'istanbul', false),
		array("one\ntwo", "e\nt", false),
	);
	$answer = workspace_editor_link_keys_test_run(array('findFold', 'findMatches'), 'cases.map(function (one) { return findMatches(one[0], one[1], one[2]); })', $cases);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(0, 3), array(8, 11)), $answer[0], 'both words');
	pg_assert_same(array(array(0, 3), array(8, 11)), $answer[1], 'case folded');
	pg_assert_same(array(), $answer[2], 'Match case finds none');
	pg_assert_same(array(array(0, 2), array(2, 4)), $answer[3], 'not overlapping');
	pg_assert_same(array(), $answer[4], 'an empty query finds nothing');
	pg_assert_same(array(), $answer[5], 'nothing found');
	pg_assert_same(array(array(0, 8), array(9, 17)), $answer[6], 'the dotted capital I as i');
	pg_assert_same(array(array(2, 5)), $answer[7], 'pieces are plain text to the matcher');
}

// The text nodes after a replacement: the new words in the piece a match
// starts in, the rest of the match cut from the pieces after it.
function test_workspace_editor_find_replace()
{
	$cases = array(
		// One node, two matches.
		array(array('one two one'), array(array(0, 3), array(8, 11)), '1'),
		// A match across a mark: "he" in <b>, "llo" after it.
		array(array('say he', 'llo there'), array(array(4, 9)), 'hi'),
		// A match over a whole middle node.
		array(array('a', 'bc', 'd'), array(array(0, 4)), 'X'),
		// A line break piece is never touched.
		array(array('foo', "\n", 'foo'), array(array(0, 3), array(4, 7)), 'bar'),
		// Replaced with nothing.
		array(array('x', 'yz'), array(array(1, 3)), ''),
		// Replacement longer and containing the query.
		array(array('ab ab'), array(array(0, 2), array(3, 5)), 'abab'),
	);
	$answer = workspace_editor_link_keys_test_run(array('findReplace'), 'cases.map(function (one) { return findReplace(one[0], one[1], one[2]); })', $cases);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('1 two 1'), $answer[0]);
	pg_assert_same(array('say hi', ' there'), $answer[1], 'the replacement stays where the match starts');
	pg_assert_same(array('X', '', ''), $answer[2], 'the nodes it covered are emptied');
	pg_assert_same(array('bar', "\n", 'bar'), $answer[3]);
	pg_assert_same(array('x', ''), $answer[4]);
	pg_assert_same(array('abab abab'), $answer[5], 'each match replaced once');
}

// The match a Replace moves on to: the first one starting at or after the
// end of the replacement, else the first in the box, so a replacement that
// holds the query (a word's case changed, "cat" to "cats") is not found
// and replaced again.
function test_workspace_editor_find_after()
{
	$cases = array(
		array(array(array(0, 4), array(5, 8)), 4),
		array(array(array(0, 3), array(5, 8)), 3),
		array(array(array(0, 3), array(5, 8)), 6),
		array(array(array(0, 3), array(5, 8)), 9),
		array(array(), 0),
		array(array(array(2, 5)), 2),
	);
	$answer = workspace_editor_link_keys_test_run(array('findAfter'), 'cases.map(function (one) { return findAfter(one[0], one[1]); })', $cases);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(1, 1, 0, 0, 0, 0), $answer);
}

// How far a scroller moves to show a match: nothing while it is in view,
// up to put it under the bar, down to put it above the foot.
function test_workspace_editor_find_scroll_by()
{
	$cases = array(
		array(array('top' => 120, 'bottom' => 140), 100, 400),
		array(array('top' => 90, 'bottom' => 110), 100, 400),
		array(array('top' => 500, 'bottom' => 520), 100, 400),
		array(array('top' => 390, 'bottom' => 410), 100, 400),
		array(array('top' => 50, 'bottom' => 600), 100, 400),
	);
	$answer = workspace_editor_link_keys_test_run(array('findScrollBy'), 'cases.map(function (one) { return findScrollBy(one[0], one[1], one[2]); })', $cases);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(0, -26, 136, 26, -66), $answer);
}

// Which key opens find and replace: Ctrl+H, Cmd+Option+F on a Mac (Cmd+H
// hides the application there, Cmd+Shift+H is the highlight).
function test_workspace_editor_find_replace_key()
{
	// Each case: the key event, and whether the browser runs on a Mac.
	$cases = array(
		array(array('key' => 'h', 'ctrlKey' => true), false),
		array(array('key' => 'H', 'ctrlKey' => true), false),
		array(array('key' => 'h', 'ctrlKey' => true, 'shiftKey' => true), false),
		array(array('key' => 'h', 'ctrlKey' => true, 'altKey' => true), false),
		array(array('key' => 'f', 'ctrlKey' => true), false),
		array(array('key' => 'ƒ', 'code' => 'KeyF', 'metaKey' => true, 'altKey' => true), true),
		array(array('key' => 'h', 'metaKey' => true, 'shiftKey' => true), true),
		array(array('key' => 'h', 'metaKey' => true), true),
		array(array('key' => 'f', 'code' => 'KeyF', 'metaKey' => true), true),
	);
	$answer = workspace_editor_link_keys_test_run(array('findReplaceKey'), 'cases.map(function (one) { return findReplaceKey(one[0], one[1]); })', $cases);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false, true, false, false, false), $answer);
}

// The wiring in the editor and the labels on the screen.
function test_workspace_editor_find_wiring()
{
	$shortcut = workspace_editor_lists_test_function('shortcut');
	pg_assert_contains("key === 'f'", $shortcut, 'Ctrl+F is caught');
	pg_assert_contains('surface.wsEditor', $shortcut, 'only in a writing box; the browser\'s find elsewhere');
	pg_assert_contains('openFind(surface, false)', $shortcut, 'Ctrl+F finds in a note, a drawer\'s box and the expanded box');
	pg_assert_contains('openFind(surface, true)', $shortcut, 'Ctrl+H opens find and replace');
	pg_assert_contains('findReplaceKey(event, MAC)', $shortcut, 'by findReplaceKey()');
	pg_assert_contains('searchChannel(surface)', $shortcut, 'Ctrl+F in a message box searches the channel');
	pg_assert_contains('!surface.wsEditor.expanded', $shortcut, 'not in the expanded box');

	$here = workspace_editor_lists_test_function('channelHere');
	pg_assert_contains('editor.options.onEnter', $here, 'a message box is the Editor whose Enter sends');
	pg_assert_contains('PGWsKit.here()', $here, 'the channel the palette reads');

	$search = workspace_editor_lists_test_function('searchChannel');
	pg_assert_contains("scope: 'here'", $search, 'the palette narrowed to the channel');
	pg_assert_contains("indexOf('\\n') === -1", $search, 'a one-line selection as its words');

	$find = workspace_editor_lists_test_function('openFind');
	pg_assert_contains('findMatches(', $find, 'matches from findMatches()');
	pg_assert_contains('findReplace(', $find, 'replacements from findReplace()');
	pg_assert_contains('editor.change(', $find, 'a replacement is one undo step');
	pg_assert_contains("'aria-live', 'polite'", $find, 'the count is a live region');
	pg_assert_contains("'role', 'status'", $find, 'and a status');
	pg_assert_contains("setAttribute('aria-label', t('find_title'))", $find, 'the Find field is labelled');
	pg_assert_contains("setAttribute('aria-label', t('find_replace_with'))", $find, 'the Replace field is labelled');
	pg_assert_contains("caseBox.setAttribute('aria-pressed'", $find, 'Match case is a toggle');
	pg_assert_contains("setAttribute('aria-expanded'", $find, 'Replace says whether its row is open');
	pg_assert_contains("'role', 'search'", $find, 'the bar is a search landmark');
	pg_assert_contains("t('find_in_channel', here.name)", $find, 'no match in a message box offers the channel\'s search');
	pg_assert_contains("box.classList.contains('ws-composer')", $find, 'the message box\'s first row');
	pg_assert_true(strpos($find, 'place(tip') === false, 'no floating tip');
	pg_assert_contains("'Escape'", $find, 'Escape closes it');
	pg_assert_contains('surface.focus()', $find, 'the focus goes back to the box');
	pg_assert_true(strpos($find, 'execCommand') === false, 'no execCommand');
	pg_assert_true(strpos($find, 'innerHTML') === false, 'nodes only, no markup');
	pg_assert_contains('findAfter(matches, at)', $find, 'Replace goes on past its own replacement');
	pg_assert_contains('findReveal(current, mine)', $find, 'next and previous bring the match into view');
	pg_assert_true(strpos($find, 'scrollIntoView') === false, 'not the node\'s parent, which is often the box itself');
	pg_assert_contains('((event.target === replace) || (event.target === query))', $find, 'Enter on a button of the bar presses it');
	pg_assert_contains('findReplaceKey(event, MAC)', $find, 'Ctrl+H in the bar unfolds Replace, not the browser\'s history');

	$hide = workspace_editor_lists_test_function('hideTip');
	pg_assert_contains('findPaint(null, null)', $hide, 'the paint goes with the bar');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	foreach (array('find_title', 'find_replace_with', 'find_case', 'find_prev', 'find_next', 'find_close', 'find_replace', 'find_replace_all', 'find_count', 'find_none', 'find_in_channel', 'find_channel', 'find_and_replace') as $key) {
		pg_assert_contains("'" . $key . "'", $screen, $key . ' is sent to the editor');
	}

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('.ws-composer > .ws-find-bar', $css, 'the bar is the box\'s first row');
	pg_assert_contains('.ws-find-bar.is-sticky', $css, 'and stays in view in a note');
	pg_assert_contains('::highlight(ws-find)', $css, 'matches are painted');
	pg_assert_contains('::highlight(ws-find-current)', $css, 'and the current one');
}
