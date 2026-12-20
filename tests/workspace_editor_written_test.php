<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that what a Workspace writing box shows is what the server draws
 * after Send (assets/js/workspace_editor.js, serializeNode() and the helpers
 * it uses; includes/workspace/render.php, ws_render_inline()): marks whose
 * own sign is in their words, an italic inside a word, a mark or a link
 * around a tag, words longer than the server reads, a link around code, a
 * link whose address holds brackets. Also the Ctrl keys the box takes, and
 * where a dropped text lands. Run under Node on a stand-in for the nodes.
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

// Builds the box's nodes from a tree under Node and answers what each tree
// is written back as; null when Node is not installed. A tree is a list of
// pieces: a string is text, ['b', piece...] an element, ['chip', token] a
// tag, ['a', href, piece...] a link.
function workspace_editor_written_test_run($trees, $tail = '')
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\n"
		. "function sib(node, by) { if (!node.parentNode) { return null; } var all = node.parentNode.childNodes; return all[all.indexOf(node) + by] || null; }\n"
		. "function Text(value) { this.nodeType = 3; this.nodeValue = String(value); this.parentNode = null; }\n"
		. "function Node(tag) { var self = this; this.nodeType = 1; this.tagName = tag.toUpperCase(); this.childNodes = []; this.attrs = {}; this.className = ''; this.parentNode = null;\n"
		. "  this.classList = { contains: function (name) { return self.className.split(' ').indexOf(name) !== -1; } }; }\n"
		. "[Text, Node].forEach(function (Kind) {\n"
		. "  Object.defineProperty(Kind.prototype, 'nextSibling', { get: function () { return sib(this, 1); } });\n"
		. "  Object.defineProperty(Kind.prototype, 'previousSibling', { get: function () { return sib(this, -1); } }); });\n"
		. "Node.prototype.appendChild = function (child) { this.childNodes.push(child); child.parentNode = this; return child; };\n"
		. "Node.prototype.hasAttribute = function (name) { return Object.prototype.hasOwnProperty.call(this.attrs, name); };\n"
		. "Node.prototype.getAttribute = function (name) { return this.hasAttribute(name) ? this.attrs[name] : null; };\n"
		. "Node.prototype.setAttribute = function (name, value) { this.attrs[name] = String(value); };\n"
		. "Object.defineProperty(Node.prototype, 'textContent', { get: function () { return this.childNodes.map(function (child) { return (child.nodeType === 3) ? child.nodeValue : child.textContent; }).join(''); } });\n"
		. "var document = { createElement: function (tag) { return new Node(tag); }, createTextNode: function (value) { return new Text(value); } };\n"
		. "function build(parent, pieces) { pieces.forEach(function (piece) {\n"
		. "  if (typeof piece === 'string') { parent.appendChild(new Text(piece)); return; }\n"
		. "  if (piece[0] === 'chip') { var chip = parent.appendChild(new Node('span')); chip.setAttribute('data-token', piece[1]); chip.appendChild(new Text('@x')); return; }\n"
		. "  var node = parent.appendChild(new Node(piece[0]));\n"
		. "  if (piece[0] === 'a') { node.setAttribute('href', piece[1]); build(node, piece.slice(2)); } else { build(node, piece.slice(1)); } });\n"
		. "  return parent; }\n";

	foreach (array('LISTS', 'BLOCKS') as $name) {
		$part = workspace_editor_highlight_test_var($name);
		pg_assert_true($part !== '', $name . ' is found');
		$script .= $part;
	}

	foreach (array('urlParens', 'cleanUrl', 'escapedLength', 'wrapLines', 'markWords', 'italicFits', 'serializeChildren', 'serializeNode', 'headingLevel', 'lineBlock', 'listKind', 'markKey') as $name) {
		$part = workspace_editor_highlight_test_function($name);
		$script .= $part;
	}

	$script .= "\nvar trees = " . json_encode($trees) . ";\n"
		. ($tail !== '' ? $tail : "console.log(JSON.stringify(trees.map(function (tree) { return serializeChildren(build(new Node('div'), tree), false); })));\n");

	$file = tempnam(sys_get_temp_dir(), 'pgwswritten');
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

// The words the server draws of a stored line, tags dropped.
function workspace_editor_written_test_shown($line)
{
	return html_entity_decode(strip_tags(ws_render_inline($line, array())), ENT_QUOTES, 'UTF-8');
}

// A mark whose own sign is in its words is written without its signs, as a
// highlight's is: the server shows "**5*3**" as characters.
function test_workspace_editor_written_mark_holding_its_sign()
{
	$answer = workspace_editor_written_test_run(array(
		array(array('b', '5*3')),
		array(array('s', 'a~b')),
		array(array('i', 'snake_case')),
		array(array('b', 'bold')),
		array('a ', array('i', 'word'), ' b'),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same('5*3', $answer[0], 'bold holding *');
	pg_assert_same('a~b', $answer[1], 'strike holding ~');
	pg_assert_same('snake_case', $answer[2], 'italic holding _');
	pg_assert_same('**bold**', $answer[3], 'plain bold keeps its signs');
	pg_assert_same('a _word_ b', $answer[4], 'plain italic keeps its signs');

	foreach (array(0, 1, 2) as $index) {
		pg_assert_same($answer[$index], workspace_editor_written_test_shown($answer[$index]), 'the server shows the words alone');
	}
}

// An italic inside a word cannot be written with underscores the server
// reads: its words go without them.
function test_workspace_editor_written_italic_inside_a_word()
{
	$answer = workspace_editor_written_test_run(array(
		array('un', array('i', 'believ'), 'able'),
		array(array('i', 'believ'), 'able'),
		array('un', array('i', 'believ')),
		array(array('b', 'un'), array('i', 'believ'), ' x'),
		array('çok ', array('i', 'güzel'), '.'),
		array('ş', array('i', 'x')),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same('unbelievable', $answer[0], 'a letter on both sides');
	pg_assert_same('believable', $answer[1], 'a letter after');
	pg_assert_same('unbeliev', $answer[2], 'a letter before');
	pg_assert_same('**un**_believ_ x', $answer[3], 'a bold sign before is no letter');
	pg_assert_same('çok _güzel_.', $answer[4], 'a stop after is no letter');
	pg_assert_same('şx', $answer[5], 'a Turkish letter is a letter');

	pg_assert_contains('<em>believ</em>', ws_render_inline($answer[3], array()), 'the server draws the italic it is given');
}

// The server draws a tag apart from the words around it: a mark or a link
// around a tag is written around the words on either side.
function test_workspace_editor_written_mark_around_a_tag()
{
	$answer = workspace_editor_written_test_run(array(
		array(array('b', 'hi ', array('chip', '<@user:5>'), ' there')),
		array(array('a', 'https://a.test', 'see ', array('chip', '<@user:5>'))),
		array(array('b', array('chip', '<@user:5>'))),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same('**hi** <@user:5> **there**', $answer[0], 'bold on both sides of a tag');
	pg_assert_same('[see](https://a.test) <@user:5>', $answer[1], 'a link on the words before a tag');
	pg_assert_same('<@user:5>', $answer[2], 'a tag alone takes no signs');

	pg_assert_true(strpos(workspace_editor_written_test_shown($answer[0]), '*') === false, 'the server shows no sign');
	pg_assert_true(strpos(workspace_editor_written_test_shown($answer[1]), '](') === false, 'the server shows no link markup');
}

// Words longer than the server reads (300 characters once escaped) and a
// link's words holding code are written so the server shows no signs.
function test_workspace_editor_written_limits_and_code_in_a_link()
{
	$long = str_repeat('a', 301);
	$amps = str_repeat('&', 70);
	$answer = workspace_editor_written_test_run(array(
		array(array('b', $long)),
		array(array('b', $amps)),
		array(array('code', $long)),
		array(array('a', 'https://a.test', $long)),
		array(array('a', 'https://a.test', 'run ', array('code', 'make'), ' now')),
		array(array('b', str_repeat('a', 300))),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same($long, $answer[0], 'bold over 300 characters');
	pg_assert_same($amps, $answer[1], 'bold over 300 once escaped');
	pg_assert_same($long, $answer[2], 'code over 300 characters');
	pg_assert_same($long, $answer[3], 'link words over 300 characters');
	pg_assert_same('[run make now](https://a.test)', $answer[4], 'code inside a link loses its backticks');
	pg_assert_same('**' . str_repeat('a', 300) . '**', $answer[5], '300 characters keep the mark');

	foreach (array(0, 1, 2, 3) as $index) {
		pg_assert_same($answer[$index], workspace_editor_written_test_shown($answer[$index]), 'the server shows the words alone: ' . $index);
	}

	pg_assert_contains('>run make now</a>', ws_render_inline($answer[4], array()), 'the server draws the link');
}

// A link's address holding brackets is written with %28 and %29, which the
// server and the box read as one address.
function test_workspace_editor_written_link_with_brackets()
{
	$answer = workspace_editor_written_test_run(array(
		array(array('a', 'https://en.wikipedia.org/wiki/Mercury_(planet)', 'Mercury')),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same('[Mercury](https://en.wikipedia.org/wiki/Mercury_%28planet%29)', $answer[0], 'brackets written as %28 and %29');
	pg_assert_contains('<a href="https://en.wikipedia.org/wiki/Mercury_%28planet%29" target="_blank" rel="noopener noreferrer">Mercury</a>', ws_render_inline($answer[0], array()), 'the server draws one link');
	pg_assert_same('Mercury', workspace_editor_written_test_shown($answer[0]), 'no markup shows');

	$links = workspace_editor_links_test_run(array(
		array('clean', 'https://en.wikipedia.org/wiki/Mercury_(planet)'),
		array('paste', 'https://en.wikipedia.org/wiki/Mercury_(planet)'),
	));

	if ($links !== null) {
		pg_assert_same('https://en.wikipedia.org/wiki/Mercury_%28planet%29', $links[0], 'the tip takes the address');
		pg_assert_same('https://en.wikipedia.org/wiki/Mercury_%28planet%29', $links[1], 'a pasted address over words links them');
	}

	$walk = workspace_editor_highlight_test_function('pasteWalk');
	pg_assert_contains("urlParens(String(node.getAttribute('href')", $walk, 'a pasted link keeps an address with brackets');
}

// Ctrl+Shift+B, I, E and K stay the browser's own; Ctrl+Shift+X and H mark.
function test_workspace_editor_written_mark_keys()
{
	$cases = array(array('b', false), array('i', false), array('e', false), array('k', false), array('x', true), array('h', true),
		array('b', true), array('i', true), array('e', true), array('k', true), array('x', false), array('h', false), array('v', false));
	$answer = workspace_editor_written_test_run($cases, "console.log(JSON.stringify(trees.map(function (one) { return markKey(one[0], one[1]); })));\n");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('bold', 'italic', 'code', 'link', 'strike', 'highlight', '', '', '', '', '', '', ''), $answer, 'the mark of each key');

	$shortcut = workspace_editor_highlight_test_function('shortcut');
	pg_assert_contains('markKey(key, !!event.shiftKey)', $shortcut, 'the shortcut asks markKey()');
}

// A dropped text goes in where it is dropped, not over the words selected;
// a drag of the box's own words changes nothing (their plain text replaced
// them, marks and tags lost).
function test_workspace_editor_written_drop_lands_where_dropped()
{
	$bind = workspace_editor_highlight_test_function('bindSurface');
	pg_assert_contains("dropCaret(surface, event);\n                command('insertText'", $bind, 'the caret moves to the drop point first');
	pg_assert_contains('if (surface.wsDragging) {', $bind, 'a drag from the box itself');
	pg_assert_contains("surface.addEventListener('dragstart'", $bind, 'the drag start is seen');

	$caret = workspace_editor_highlight_test_function('dropCaret');
	pg_assert_contains('caretPositionFromPoint', $caret, 'the standard reader');
	pg_assert_contains('caretRangeFromPoint', $caret, 'the older one');
	pg_assert_contains('surface.contains(inside)', $caret, 'only inside the box');
	pg_assert_contains("closest('[contenteditable=\"false\"]')", $caret, 'never inside a tag or a card');
}
