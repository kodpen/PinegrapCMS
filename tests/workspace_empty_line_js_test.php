<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line of a conversation nobody has written in
 * (nothingWritten() and drawEmptyLine() in workspace.js): it goes with the
 * first message, whatever that is, comes back when the last one is deleted,
 * and is drawn in one place alone. The Node part is skipped where Node
 * cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_agent_card_js_test.php');

// One method of the channel screen, from its name to its closing brace.
function workspace_empty_line_js_test_method($name)
{
	return preg_match('/\n        ' . $name . ': function \([^)]*\) \{\n.*?\n        \},\n/s', workspace_agent_card_js_test_source(), $match) ? $match[0] : '';
}

// The line's text after each step on a stand-in screen, '' when it is away.
function workspace_empty_line_js_test_run()
{
	return workspace_agent_card_js_test_node('
function Node(text) { this.text = text || ""; this.kids = []; this.parent = null; this.marked = false; }
Object.defineProperty(Node.prototype, "textContent", { set: function (value) { this.text = value; } });
Node.prototype.setAttribute = function (name) { if (name === "data-ws-nothing-written") { this.marked = true; } };
Node.prototype.appendChild = function (kid) { kid.parent = this; this.kids.push(kid); this.text += kid.text; };
Node.prototype.insertBefore = function (kid, before) { kid.parent = this; this.kids.splice(before ? this.kids.indexOf(before) : this.kids.length, 0, kid); };
Node.prototype.remove = function () { this.parent.kids.splice(this.parent.kids.indexOf(this), 1); };
Node.prototype.querySelector = function (what) {
	return this.kids.filter(function (kid) { return (what === ".ws-ephemeral") ? kid.ephemeral : kid.marked; })[0] || null;
};
var document = { createTextNode: function (text) { return new Node(text); } };
function el(tag, name, text) { return new Node(text); }
function icon() { return new Node(); }
function t(key, value) { return key + (value ? ":" + value : ""); }
var methods = {' . workspace_empty_line_js_test_method('nothingWritten') . workspace_empty_line_js_test_method('drawEmptyLine') . '};
function look(part) {
	var screen = { tab: "messages", isThread: false, hasMore: false, hasNewer: false, messages: [], channel: {}, pane: new Node(),
		nothingWritten: methods.nothingWritten, drawEmptyLine: methods.drawEmptyLine,
		drawnInHead: function (message) { return !!message.inHead; } };
	Object.keys(part).forEach(function (key) { screen[key] = part[key]; });
	return screen;
}
function shown(screen) {
	screen.drawEmptyLine();
	return screen.pane.kids.filter(function (kid) { return kid.marked; }).map(function (kid) { return kid.text; }).join("|");
}
var out = {};
var talk = look({ isThread: true });
out.thread = shown(talk);
out.twice = shown(talk);
talk.messages.push({ id: 1, kind: "system" });
out.joined = shown(talk);
talk.messages.push({ id: 2, kind: "message" });
out.written = shown(talk);
talk.messages[1].deleted = true;
out.deleted = shown(talk);
talk.messages[1].trace = true;
out.trace = shown(talk);
out.channel = shown(look({}));
out.system = shown(look({ messages: [{ id: 1, kind: "system" }] }));
out.direct = shown(look({ channel: { direct: { person: { name: "Ada" } } } }));
["message", "decision", "note", "task"].forEach(function (kind) {
	out["kind_" + kind] = shown(look({ isThread: true, messages: [{ id: 1, kind: kind }] }));
});
out.older = shown(look({ hasMore: true, messages: [{ id: 9, kind: "message", deleted: true }] }));
out.newer = shown(look({ hasNewer: true }));
out.group = shown(look({ messages: [{ id: 1, kind: "message", deleted: true }, { id: 2, kind: "message", inHead: true }] }));
out.tab = shown(look({ tab: "files" }));
var answered = look({});
var answer = new Node("answer");
answer.ephemeral = true;
answered.pane.appendChild(answer);
answered.drawEmptyLine();
out.order = answered.pane.kids.map(function (kid) { return kid.marked ? "line" : kid.text; }).join(",");
console.log(JSON.stringify(out));');
}

function test_workspace_empty_line_js_stands_only_while_nobody_has_written()
{
	$out = workspace_empty_line_js_test_run();

	if ($out === null) {
		return;
	}

	pg_assert_same('th_empty', $out['thread'], 'an empty discussion says so');
	pg_assert_same('th_empty', $out['twice'], 'once, however often it is asked');
	pg_assert_same('th_empty', $out['joined'], 'somebody who joined has not written');
	pg_assert_same('', $out['written'], 'the first message takes the line away');
	pg_assert_same('th_empty', $out['deleted'], 'the last message deleted brings it back');
	pg_assert_same('', $out['trace'], 'the line a deleted message leaves is something on the screen');
	pg_assert_same('no_messages', $out['channel'], 'an empty channel');
	pg_assert_same('', $out['system'], 'a channel with a system line is not empty');
	pg_assert_same('dm_start:Ada', $out['direct'], 'a direct message names the person');

	foreach (array('message', 'decision', 'note', 'task') as $kind) {
		pg_assert_same('', $out['kind_' . $kind], 'a first ' . $kind);
	}

	pg_assert_same('', $out['older'], 'older messages wait above');
	pg_assert_same('', $out['newer'], 'newer messages wait below');
	pg_assert_same('no_messages', $out['group'], 'the files of a deleted group are not on the screen');
	pg_assert_same('', $out['tab'], 'another tab\'s list gets no line');
	pg_assert_same('line,answer', $out['order'], 'over an application\'s answer to the reader');
}

function test_workspace_empty_line_js_is_drawn_in_one_place()
{
	$source = workspace_agent_card_js_test_source();

	foreach (array('th_empty', 'no_messages', 'dm_start') as $key) {
		pg_assert_same(1, substr_count($source, "t('" . $key . "'"), $key . ' is written by drawEmptyLine() alone');
	}

	foreach (array('drawMessages', 'removeMessageNode', 'sync') as $name) {
		pg_assert_contains('.drawEmptyLine();', workspace_empty_line_js_test_method($name), $name . '() asks for it');
	}
}
