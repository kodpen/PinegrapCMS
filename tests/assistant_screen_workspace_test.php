<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Watch my screen" in the assistant column on the Workspace: the
 * switch both columns share (assets/js/pg_assistant_watch_switch.js), the
 * messages the reader tells, and what the Workspace marks as read by no
 * assistant.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $script under Node; its JSON, null without Node.
function assistant_screen_workspace_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwsw');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$got = json_decode((string) end($out), true);
	pg_assert_true(is_array($got), 'the script runs: ' . implode("\n", array_slice($out, 0, 10)));

	return $got;
}

// The switch over a stand-in head: $pressed as the server printed it, $sees
// whether the drawn assistant is shown pictures.
function assistant_screen_workspace_test_switch($pressed, $sees, $script)
{
	return assistant_screen_workspace_test_node('var sharing = true, reads = 0, kept = [], out = {}, sees = ' . ($sees ? 'true' : 'false') . ';' . <<<'JS'

function node(name) {
	var one = {name: name, attributes: {}, hidden: false, heard: {}, kids: [], remove: function () {}, focus: function () {}, querySelector: function () { return null; },
		appendChild: function (kid) { this.kids.push(kid); return kid; }, insertBefore: function (kid) { this.kids.push(kid); },
		setAttribute: function (key, value) { this.attributes[key] = value; }, getAttribute: function (key) { return this.attributes[key]; },
		addEventListener: function (type, does) { this.heard[type] = does; }};
	return one;
}
var eye = node("eye"), item = node("item"), unseen = node("unseen"), row = node("row");
global.window = {setTimeout: setTimeout};
var marked = [], seen = null;
global.document = {createElement: node, body: {}, querySelectorAll: function () { return marked.map(function (much) {
	return {getClientRects: function () { return (much === "unseen") ? [] : [1]; }, getAttribute: function () { return much; }};
}); }};
window.MutationObserver = function (does) { this.observe = function () { seen = does; }; this.disconnect = function () { seen = null; }; };
global.pgAssistantWatch = {picture: {on: function () { return sharing; }, can: function () { return true; }, frame: function () { reads++; return "frame"; },
	stop: function () { sharing = false; }, start: function () { sharing = true; return Promise.resolve(); }}};
JS
		. "\neye.setAttribute('aria-pressed', '" . ($pressed ? 'true' : 'false') . "');\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch_switch.js') . <<<'JS'

var root = {querySelector: function (selector) {
	return {"[data-pg-assistant-watch]": eye, "[data-pg-assistant-picture]": item, "[data-pg-assistant-picture-unseen]": unseen, ".pg-assistant-context": row}[selector] || null;
}};
var watch = window.pgAssistantWatchSwitch.attach({root: root, words: {on: "Watching", stop: "Stop", picture_on: "Picture", unread: "Not watched", unread_part: "A part is not"}, line: node("line"), off: function () {}, kept: function () {},
	text: function () { reads++; return "Heading: x"; }, form: function () { reads++; return ""; }, sees: function () { return sees; },
	keep: function (on) { kept.push(on); return {done: function () { return this; }, fail: function () { return this; }}; }});
watch.draw();
JS
		. "\n" . $script . "\nconsole.log(JSON.stringify(out));");
}

// Off: nothing is read, whatever is asked of it, and a sharing left on
// ends. On is the person's press, and Stop ends it.
function test_screen_workspace_switch_off_reads_nothing()
{
	$got = assistant_screen_workspace_test_switch(false, true, 'out.off = [watch.on(), watch.text(), watch.form(), watch.frame(), watch.sent(), watch.look(), reads, sharing, kept.length];'
		. ' eye.heard.click(); out.on = [watch.on(), watch.sent().screen_view, kept]; eye.heard.click(); reads = 0; out.again = [watch.on(), watch.look(), reads, kept];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(false, '', '', '', array(), '', 0, false, 0), $got['off']);
	pg_assert_same(array(true, 'Heading: x', array(true, false)), array($got['on'][0], $got['on'][1], $got['again'][3]));
	pg_assert_same(array(false, '', 0), array_slice($got['again'], 0, 3));
}

// An assistant that is shown no pictures: the text alone, the sharing ends,
// and the menu says it. One that sees gets the frame with the line.
function test_screen_workspace_switch_and_an_assistant_without_pictures()
{
	$script = 'out.sent = watch.sent(); out.item = [item.disabled, unseen.hidden, sharing];';
	$sees = assistant_screen_workspace_test_switch(true, true, $script);
	$not = assistant_screen_workspace_test_switch(true, false, $script);

	if ($sees === null) {
		return;
	}

	pg_assert_same(array('screen_view' => 'Heading: x', 'screen_picture' => 'frame'), $sees['sent']);
	pg_assert_same(array(false, true, true), $sees['item']);
	pg_assert_same(array('screen_view' => 'Heading: x'), $not['sent']);
	pg_assert_same(array(true, false, false), $not['item']);
}

// A screen kept back is told as not read, with no fields and no frame, and
// the pill says so; a part kept back has its line. Both follow the marks,
// also one that is in the page but not shown.
function test_screen_workspace_says_what_is_not_watched()
{
	$got = assistant_screen_workspace_test_switch(true, true, <<<'JS'
function said() {
	var pill = row.kids.filter(function (kid) { return kid.className === "pg-assistant-watching"; }).pop();
	return pill.kids.map(function (kid) { return kid.textContent; });
}
function turn(marks) { marked = marks; reads = 0; seen(); return [said(), watch.sent(), watch.look().form, reads]; }
out.whole = turn(["part", "screen"]);
out.part = turn(["part"]);
out.hidden = turn(["unseen"]);
eye.heard.click();
out.off = seen;
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('Not watched', 'Stop'), array('screen_view' => '(this screen is not read)'), '', 0), $got['whole']);
	pg_assert_same(array(array('Watching', 'Picture', 'Stop', 'A part is not'), array('screen_view' => 'Heading: x', 'screen_picture' => 'frame')), array_slice($got['part'], 0, 2));
	pg_assert_same(array('Watching', 'Picture', 'Stop'), $got['hidden'][0]);
	pg_assert_same(null, $got['off'], 'nothing is followed while it is off');
}

// Claude is given the screen's text alone, so the column does not offer it
// the frame; Pinegrap AI is shown it.
function test_screen_workspace_claude_is_not_shown_the_frame()
{
	$list = pg_assistant_panel_assistants(array('claude' => array('key' => 'claude'), 'ai' => array('key' => 'ai')));

	pg_assert_same(array('ai' => true, 'claude' => false), array_column($list, 'sees_screen', 'key'));
	pg_assert_same(array('ai' => true, 'claude' => true), array_column($list, 'pictures', 'key'), 'a line\'s own pictures are another thing');
	pg_assert_contains('!one.sees_screen', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js'));
}

// The messages that stand in the list's view, who and when before the
// words; the bar over one and a secret part are not told.
function test_screen_workspace_messages_in_view()
{
	$got = assistant_screen_workspace_test_node(<<<'JS'
global.document = {addEventListener: function () {}};
global.window = {innerHeight: 900, getComputedStyle: function () { return {display: "block", visibility: "visible"}; }};
function el(tag, name, kids, attributes) {
	var node = {nodeType: 1, tagName: tag.toUpperCase(), className: name, attributes: attributes || {}, childNodes: [], children: [], parentElement: null, hidden: false};
	node.classList = {contains: function (one) { return name.split(" ").indexOf(one) !== -1; }};
	node.getAttribute = function (key) { return (key === "class") ? name : ((key in node.attributes) ? node.attributes[key] : null); };
	node.hasAttribute = function (key) { return key in node.attributes; };
	node.getClientRects = function () { return [{}]; };
	node.closest = function () { return null; };
	(kids || []).forEach(function (kid) {
		var made = (typeof kid === "string") ? {nodeType: 3, nodeValue: kid} : kid;
		if (made.nodeType === 1) { made.parentElement = node; node.children.push(made); }
		node.childNodes.push(made);
	});
	return node;
}
function message(top, follows) {
	var meta = el("div", "ws-msg-meta", follows ? [] : ["Ada 10:12"]);
	var main = el("div", "ws-msg-main", [meta, el("div", "ws-msg-body", ["The mugs are in."]), el("div", "ws-msg-tools", ["Reply"]), el("div", "", ["MADE-UP"], {"data-pg-secret": ""})]);
	var node = el("div", "ws-msg", [main]);
	main.querySelector = function () { return meta; };
	node.querySelector = function () { return main; };
	node.closest = function () { return {getBoundingClientRect: function () { return {top: 100, bottom: 500}; }}; };
	node.previousElementSibling = follows ? {querySelector: function () { return el("b", "", ["Ada"]); }} : null;
	node.getBoundingClientRect = function () { return {top: top, bottom: top + 40}; };
	return node;
}
JS
		. "\nrequire(" . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch.js') . ');'
		. 'console.log(JSON.stringify([[200], [20], [600], [200, true]].map(function (one) { return window.pgAssistantWatch.told.message(message(one[0], one[1])); })));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Message: Ada 10:12: The mugs are in. (not read)', '', '', 'Message: Ada: The mugs are in. (not read)'), $got);
}

// A direct message and a private channel opened to look into are marked,
// and the mark goes as any other place is drawn there.
function test_screen_workspace_marks_what_no_assistant_reads()
{
	$workspace = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_same(1, preg_match('/\n    function centreFor\(.*?\n    \}\n/s', $workspace, $match));
	pg_assert_same(1, preg_match('/\n    function unwatched\(.*?\n    \}\n/s', $workspace, $mark));
	$got = assistant_screen_workspace_test_node('var on = null, node = {toggleAttribute: function (name, is) { on = is; }, setAttribute: function (name, much) { on = name + ":" + much; }, removeAttribute: function () {}};'
		. ' function clear(one) { return one; }' . $match[0] . $mark[0]
		. 'console.log(JSON.stringify([{direct: {}}, {audit: true}, {direct: null, audit: false}, undefined].map(function (channel) { centreFor(node, channel); return on; }).concat([(centreFor(node, {direct: {}}, true), on)])));');

	if ($got !== null) {
		pg_assert_same(array('data-pg-unwatched:screen', 'data-pg-unwatched:screen', false, false, 'data-pg-unwatched:part'), $got);
	}

	pg_assert_same(0, preg_match('/clear\((self|this)\.center\)/', $workspace), 'the centre is cleared with its mark alone');
	pg_assert_same(2, substr_count($workspace, 'centreFor(self.center, channel)'), 'a channel and a direct message');
	pg_assert_contains('centreFor(panel, channel, true)', $workspace, 'a discussion');
	pg_assert_contains("unwatched(pane, window.PGWsNoteLock && window.PGWsNoteLock.behind(current), 'part');", $workspace, 'a note behind its lock');
	pg_assert_contains("unwatched(excerpt, window.PGWsNoteLock && window.PGWsNoteLock.behind(note), 'part');", $workspace, 'its first words in the list');
}

// The fields are filled on the panel's screens alone.
function test_screen_workspace_gives_no_fields()
{
	pg_assert_contains('(window.pgAssistantFill && !askedIn) ? pgAssistantFill.form(column) : ""', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js'));
	pg_assert_same(array(true, true, false, false), array_map('ws_talk_screen_place', array('panel', 'workspace', 'dashboard', 'canvas')));
}
