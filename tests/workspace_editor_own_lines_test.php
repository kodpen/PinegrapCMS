<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines of a Workspace writing box (assets/js/
 * workspace_editor.js): Enter stands in the box as "\n" in its text, a
 * stored text is opened with <br>, and a list, a quote or a heading takes
 * only the line it is asked for on in both. toggleList() and toggleHeading()
 * run under Node on a small document (helpers/text_dom.js).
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

// What each step leaves in the box: [html, words the selection starts in,
// words it ends in, list kind or heading level]. null without Node.
function workspace_editor_own_lines_test_run($steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_editor.js');
	$script = "'use strict';\nvar dom = require(" . json_encode(__DIR__ . '/helpers/text_dom.js') . ");\nvar document = dom.document;\nvar chosen = null;\n";

	pg_assert_same(1, preg_match('/\n    var BLOCKS = [^\n]+\n/', $source, $part), 'BLOCKS is found');
	$script .= $part[0];
	pg_assert_same(1, preg_match('/\n    var LISTS = \{.*?\n    \};\n/s', $source, $part), 'LISTS is found');
	$script .= $part[0];

	foreach (array('el', 'listKind', 'filled', 'isBreak', 'indexIn', 'hasWords', 'fillEmpty', 'itemAt', 'boundaryItem', 'raiseBreak', 'unwrapLines', 'ownLines',
		'boxLines', 'lineIndex', 'holdSelection', 'putSelection', 'itemNode', 'toItem', 'liftItem', 'lineStart', 'toggleList', 'headingLevel', 'lineHeading', 'headingNode', 'toggleHeading') as $name) {
		$found = preg_match('/\n    function ' . $name . '\(.*?\n    \}\n/s', $source, $part);

		// A file without them is read as it is: its lines are then wrong.
		if (!$found && in_array($name, array('raiseBreak', 'unwrapLines', 'ownLines'), true)) {
			continue;
		}

		pg_assert_same(1, $found, $name . ' is found');
		$script .= $part[0];
	}

	$script .= "\nfunction selectionRange() { return chosen; }\nfunction selectionBackward() { return false; }\n"
		. "function select(start, from, end, to) { chosen = { startContainer: start, startOffset: from, endContainer: end, endOffset: to, collapsed: (start === end) && (from === to) }; }\n"
		. "function textWith(node, words) {\n"
		. "  if (node.nodeType === 3) { return (node.nodeValue.indexOf(words) !== -1) ? node : null; }\n"
		. "  return node.childNodes.reduce(function (found, one) { return found || textWith(one, words); }, null);\n}\n"
		. "var steps = " . json_encode($steps) . ";\n"
		. "console.log(JSON.stringify(steps.map(function (step) {\n"
		. "  var box = dom.fromHtml(step[0]);\n"
		. "  var start = textWith(box, step[1]);\n  var end = textWith(box, step[2]);\n"
		. "  select(start, start.nodeValue.indexOf(step[1]), end, end.nodeValue.indexOf(step[2]) + ((step[1] === step[2]) ? 0 : step[2].length));\n"
		. "  if (typeof step[3] === 'number') { toggleHeading(box, step[3]); } else { toggleList(box, step[3]); }\n"
		. "  var at = chosen.startContainer;\n"
		. "  return [dom.toHtml(box).replace(/ class=\"[^\"]*\"/g, ''), (at.nodeType === 3) ? at.nodeValue.slice(chosen.startOffset) : ''];\n"
		. "})));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwsline');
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

// The box, the caret's words, the last selected words, what is asked for,
// the box after it.
function test_workspace_editor_own_lines_take_one_line()
{
	$cases = array(
		'a list on the last line' => array("one\ntwo\nthree", 'three', 'three', 'bullet', 'one<br>two<br><ul><li>three</li></ul>'),
		'a list on a middle line' => array("one\ntwo\nthree", 'two', 'two', 'number', 'one<br><ol><li>two</li></ol>three'),
		'a quote on the first line' => array("one\ntwo", 'one', 'one', 'quote', '<blockquote><div>one</div></blockquote>two'),
		'a heading on the last line' => array("one\ntwo", 'two', 'two', 1, 'one<br><h2>two</h2><br>'),
		'an empty line stays' => array("one\n\ntwo", 'two', 'two', 'bullet', 'one<br><br><ul><li>two</li></ul>'),
		'two lines, two items' => array("one\ntwo\nthree\nfour", 'two', 'three', 'bullet', 'one<br><ul><li>two</li><li>three</li></ul>four'),
		'two lines, two headings' => array("one\ntwo\nthree", 'two', 'three', 2, 'one<br><h3>two</h3><br><h3>three</h3><br>'),
		'a stored text' => array('one<br>two<br>three', 'two', 'two', 'bullet', 'one<br><ul><li>two</li></ul>three'),
		'a stored line and typed ones' => array("one<br>two\nthree", 'three', 'three', 'quote', 'one<br>two<br><blockquote><div>three</div></blockquote>'),
		'a break inside a mark' => array("<strong>one\ntwo</strong> x", 'two', 'two', 'bullet', '<strong>one</strong><br><ul><li><strong>two</strong> x</li></ul>'),
		'a paragraph of the browser' => array('one<div>two</div><div>three</div>', 'three', 'three', 'bullet', 'one<br>two<br><ul><li>three</li></ul>'),
	);
	$answer = workspace_editor_own_lines_test_run(array_values($cases));

	if ($answer === null) {
		return;
	}

	foreach (array_keys($cases) as $i => $name) {
		pg_assert_same($cases[$name][4], $answer[$i][0], $name);
		pg_assert_same(0, strpos($answer[$i][1], $cases[$name][1]), $name . ': the selection stays at its words');
	}
}

// Text put in by dictation, a saved reply or a drop goes line by line:
// insertText with a line break makes a <div> of each line.
function test_workspace_editor_own_lines_inserted_text()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_editor.js');

	pg_assert_same(1, preg_match("/\n        insertText: function \(text\) \{.*?\n        \},\n/s", $source, $method));
	pg_assert_contains('pastePlain(String(text), false)', $method[0]);
	pg_assert_true(strpos($source, "command('insertText', String(data.getData") === false, 'a dropped text goes line by line too');
}
