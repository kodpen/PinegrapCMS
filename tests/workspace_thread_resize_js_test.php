<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for dragging the discussion panel's left edge (workspace.js, the
 * thread view's resizer; issue #15526): the moves of one frame make one
 * write of the width, the Workspace is measured once a drag and not once a
 * move, the edge stays where the pointer was let go, and the limits hold.
 * The rows are marked once, when a drag starts, and letting go writes none
 * of them; the agent status lines wait for the release. The stylesheet
 * keeps the width from being inherited, sets nothing inherited on the
 * Workspace while dragging and keeps the marked rows out of sight out of
 * the layout. The Node part is skipped where Node cannot run.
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
require_once(__DIR__ . '/workspace_agent_card_js_test.php');

// From the panel's limits to the window's resize listener: the resizer, its
// width functions and its pointer and key handlers.
function workspace_thread_resize_js_test_block()
{
	return preg_match('/\n        var THREAD_MIN = 320;\n.*?\n(?=        \/\/ A narrower window takes)/s', workspace_agent_card_js_test_source(), $match) ? $match[0] : '';
}

// Runs the block on a stand-in Workspace 1400 px wide with the panel's right
// edge at 1400; $steps drives it. Answers what $steps printed.
function workspace_thread_resize_js_test_run($block, $steps)
{
	return workspace_agent_card_js_test_node('
var reads = 0, writes = [], frames = [], stored = {}, rowWrites = 0, holds = [];
var style = { props: {}, setProperty: function (k, v) { writes.push(v); this.props[k] = v; }, getPropertyValue: function (k) { return this.props[k] || ""; }, removeProperty: function (k) { delete this.props[k]; } };
function classes() { var set = {}; return { add: function (c) { set[c] = true; }, remove: function (c) { delete set[c]; }, contains: function (c) { return !!set[c]; } }; }
function row() { var list = classes(), add = list.add, remove = list.remove; list.add = function (c) { rowWrites++; add(c); }; list.remove = function (c) { rowWrites++; remove(c); }; var item = { classList: list, focused: false, closest: function (selector) {
	if (selector !== ".ws-pane-messages > .ws-msg.ws-msg-held") { throw new Error("unexpected selector " + selector); }
	return list.contains("ws-msg-held") ? item : null;
} }; return item; }
var rootHandlers = {};
var rows = [row(), row(), row()];
var main = { root: { style: style, classList: classes(), querySelectorAll: function (selector) {
	if (selector !== ".ws-pane-messages > .ws-msg:not(.ws-msg-held):not(:focus-within)") { throw new Error("unexpected selector " + selector); }
	return rows.filter(function (item) { return !item.classList.contains("ws-msg-held") && !item.focused; });
}, addEventListener: function (name, fn) { rootHandlers[name] = fn; } } };
function claudeStatesHold(on) { holds.push(on); }
Object.defineProperty(main.root, "clientWidth", { get: function () { reads++; return 1400; } });
var window = {
	matchMedia: function () { return { matches: false }; },
	requestAnimationFrame: function (fn) { frames.push(fn); return frames.length; },
	cancelAnimationFrame: function (id) { frames[id - 1] = null; },
	localStorage: { getItem: function (k) { return stored[k] || null; }, setItem: function (k, v) { stored[k] = v; }, removeItem: function (k) { delete stored[k]; } }
};
var handlers = {};
function el() { return { classList: classes(), setAttribute: function () {}, setPointerCapture: function () {}, addEventListener: function (name, fn) { handlers[name] = fn; } }; }
function t(key) { return key; }
var panel = { getBoundingClientRect: function () { return { right: 1400, width: 400 }; } };
var view = {};
' . $block . '
function frame() { var run = frames; frames = []; run.forEach(function (fn) { if (fn) { fn(); } }); }
function down() { handlers.pointerdown({ button: 0, pointerId: 1, preventDefault: function () {} }); }
function move(x) { handlers.pointermove({ clientX: x }); }
' . $steps);
}

function test_workspace_thread_resize_js_one_write_a_frame()
{
	$block = workspace_thread_resize_js_test_block();

	pg_assert_true($block !== '', 'the resizer is in workspace.js');

	$result = workspace_thread_resize_js_test_run($block, '
down();
var readsAtDown = reads;
move(900); move(890); move(880); move(870);
var beforeFrame = writes.length;
frame();
var afterFrame = writes.slice();
move(860); move(850);
frame();
frame();
console.log(JSON.stringify({ readsAtDown: readsAtDown, reads: reads, beforeFrame: beforeFrame, afterFrame: afterFrame, writes: writes, pending: frames.length }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(1, $result['readsAtDown'], 'the Workspace is measured when the drag starts');
	pg_assert_same(1, $result['reads'], 'and not again on any move');
	pg_assert_same(0, $result['beforeFrame'], 'a move writes nothing before the frame');
	pg_assert_same(array('530px'), $result['afterFrame'], 'four moves of one frame make one write, the last one');
	pg_assert_same(array('530px', '550px'), $result['writes'], 'one write a frame, none for a frame without a move');
	pg_assert_same(0, $result['pending'], 'no frame is asked for while the pointer rests');
}

function test_workspace_thread_resize_js_release_and_limits()
{
	$block = workspace_thread_resize_js_test_block();
	$result = workspace_thread_resize_js_test_run($block, '
down();
move(700);
handlers.pointerup();
var released = { writes: writes.slice(), stored: stored["ws-thread-w"] };
frame();
var late = writes.length;
down(); move(100); frame(); var widest = style.props["--ws-thread-w"];
move(1390); frame(); var narrowest = style.props["--ws-thread-w"];
move(1385); frame();
handlers.pointerup();
console.log(JSON.stringify({ released: released, late: late, widest: widest, narrowest: narrowest, writes: writes.length, stored: stored["ws-thread-w"] }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('700px'), $result['released']['writes'], 'letting go puts the edge where the pointer was');
	pg_assert_same('700', $result['released']['stored'], 'and keeps that width');
	pg_assert_same(1, $result['late'], 'the frame asked for before letting go writes nothing more');
	pg_assert_same('980px', $result['widest'], 'the channel keeps its 420 px');
	pg_assert_same('320px', $result['narrowest'], 'the panel keeps its 320 px');
	pg_assert_same(3, $result['writes'], 'the same width is not written again');
	pg_assert_same('320', $result['stored']);
}

// Every row is marked when a drag starts, once: letting go writes no row
// and a later drag marks only the rows drawn since. The agent status lines
// are fitted once, at the release.
function test_workspace_thread_resize_js_rows_held()
{
	$block = workspace_thread_resize_js_test_block();
	$result = workspace_thread_resize_js_test_run($block, '
down();
var dragging = resizer.classList.contains("ws-thread-dragging");
var marked = rows.filter(function (item) { return item.classList.contains("ws-msg-held"); }).length;
var atDown = rowWrites;
move(700); frame(); move(690); frame();
handlers.pointerup();
var atRelease = rowWrites;
var released = !resizer.classList.contains("ws-thread-dragging");
rows.push(row());
down();
var again = rowWrites - atRelease;
handlers.pointerup();
console.log(JSON.stringify({ dragging: dragging, marked: marked, atDown: atDown, atRelease: atRelease, released: released, again: again, held: rows.filter(function (item) { return item.classList.contains("ws-msg-held"); }).length, holds: holds }));');

	if ($result === null) {
		return;
	}

	pg_assert_true($result['dragging'], 'the resizer is marked while it is dragged');
	pg_assert_same(3, $result['marked'], 'every row is marked when the drag starts');
	pg_assert_same(3, $result['atDown'], 'one write a row');
	pg_assert_same(3, $result['atRelease'], 'moving and letting go write no row');
	pg_assert_true($result['released'], 'the resizer loses its mark when let go');
	pg_assert_same(1, $result['again'], 'a later drag marks only the row drawn since');
	pg_assert_same(4, $result['held'], 'the marks stay after the drag');
	pg_assert_same(array(true, false, true, false), $result['holds'], 'the agent status lines wait from the press to the release');
}

// A marked row clips its tool bar (paint containment): the pointer or the
// focus coming into it lifts the mark, not while a drag runs, and the next
// drag puts it back but on a row holding the focus.
function test_workspace_thread_resize_js_row_released_on_hover_and_focus()
{
	$block = workspace_thread_resize_js_test_block();
	$result = workspace_thread_resize_js_test_run($block, '
function held(item) { return item.classList.contains("ws-msg-held"); }
down();
rootHandlers.pointerover({ target: rows[0] });
var keptWhileDragging = held(rows[0]);
handlers.pointerup();
rootHandlers.pointerover({ target: rows[0] });
rootHandlers.focusin({ target: rows[1] });
rootHandlers.pointerover({ target: { closest: null } });
var afterHover = rows.map(held);
rows[1].focused = true;
var before = rowWrites;
down();
var again = rowWrites - before;
handlers.pointerup();
console.log(JSON.stringify({ keptWhileDragging: keptWhileDragging, afterHover: afterHover, again: again, afterDrag: rows.map(held) }));');

	if ($result === null) {
		return;
	}

	pg_assert_true($result['keptWhileDragging'], 'a row keeps its mark while the edge is dragged');
	pg_assert_same(array(false, false, true), $result['afterHover'], 'the hovered and the focused row lose the mark, the others keep it');
	pg_assert_same(1, $result['again'], 'the next drag marks only the row left by the pointer');
	pg_assert_same(array(true, false, true), $result['afterDrag'], 'a row holding the focus stays unmarked');
}

// The width is read by .ws-app alone: not inherited, a new one leaves the
// style of the messages under it as it was. Nothing on the Workspace itself
// changes while dragging (an inherited cursor there restyled every message
// when the drag started and ended); the cover and the cursor are the
// resizer's. Marked rows out of sight are not laid out, but on paper.
function test_workspace_thread_resize_css()
{
	$css = preg_replace('#/\*.*?\*/#s', '', (string) pg_test_css_bundle_text('assets/css/backend.min.css'));
	$compact = preg_replace('/\s+/', '', $css);

	pg_assert_true(strpos($compact, "@property--ws-thread-w{syntax:'*';inherits:false;}") !== false, '--ws-thread-w is not inherited');
	pg_assert_true(strpos($compact, '.ws-pane-messages>.ws-msg{contain-intrinsic-size:auto3rem;}') !== false, 'a row remembers its height');
	pg_assert_true(strpos($compact, '.ws-pane-messages>.ws-msg.ws-msg-held{content-visibility:auto;}') !== false, 'marked rows out of sight skip layout');
	pg_assert_true((bool) preg_match('/@mediaprint\{[^{}]*\.ws-pane-messages>\.ws-msg\.ws-msg-held\{content-visibility:visible;\}/', $compact), 'a printed page lays out every row');
	pg_assert_true(strpos($compact, '.ws-thread-resizer.ws-thread-dragging::before{content:\'\';position:fixed;inset:0;cursor:col-resize;}') !== false, 'the cover over the page is the resizer\'s');
	pg_assert_same(0, preg_match('/\.ws-thread-resizing/', $compact), 'no class of the Workspace restyles it while dragging');
	pg_assert_same(0, preg_match('/var\(--ws-thread-w/', preg_replace('/\.ws-app\.ws-thread-open\s*\{[^}]*\}/', '', $css)), 'only .ws-app reads the width');
}
