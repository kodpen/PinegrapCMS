<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for dragging the discussion panel's left edge (workspace.js, the
 * thread view's resizer; issue #15526): the moves of one frame make one
 * write of the width, the Workspace is measured once a drag and not once a
 * move, the edge stays where the pointer was let go, and the limits hold.
 * The stylesheet keeps the width from being inherited and the rows out of
 * sight out of the layout while the edge moves. The Node part is skipped
 * where Node cannot run.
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
var reads = 0, writes = [], frames = [], stored = {};
var style = { props: {}, setProperty: function (k, v) { writes.push(v); this.props[k] = v; }, getPropertyValue: function (k) { return this.props[k] || ""; }, removeProperty: function (k) { delete this.props[k]; } };
var main = { root: { style: style, classList: { add: function () {}, remove: function () {}, contains: function () { return true; } } } };
Object.defineProperty(main.root, "clientWidth", { get: function () { reads++; return 1400; } });
var window = {
	matchMedia: function () { return { matches: false }; },
	requestAnimationFrame: function (fn) { frames.push(fn); return frames.length; },
	cancelAnimationFrame: function (id) { frames[id - 1] = null; },
	localStorage: { getItem: function (k) { return stored[k] || null; }, setItem: function (k, v) { stored[k] = v; }, removeItem: function (k) { delete stored[k]; } }
};
var handlers = {};
function el() { return { setAttribute: function () {}, setPointerCapture: function () {}, addEventListener: function (name, fn) { handlers[name] = fn; } }; }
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

// The width is read by .ws-app alone: not inherited, a new one leaves the
// style of the messages under it as it was. While the edge moves, rows out
// of sight keep their last height and are not laid out.
function test_workspace_thread_resize_css()
{
	$css = preg_replace('#/\*.*?\*/#s', '', (string) pg_css_bundle_text('assets/css/backend.min.css'));
	$compact = preg_replace('/\s+/', '', $css);

	pg_assert_true(strpos($compact, "@property--ws-thread-w{syntax:'*';inherits:false;}") !== false, '--ws-thread-w is not inherited');
	pg_assert_true(strpos($compact, '.ws-pane-messages>.ws-msg{contain-intrinsic-size:auto3rem;}') !== false, 'a row remembers its height');
	pg_assert_true(strpos($compact, '.ws-app.ws-thread-resizing.ws-pane-messages>.ws-msg{content-visibility:auto;}') !== false, 'rows out of sight skip layout while dragging');
	pg_assert_same(0, preg_match('/var\(--ws-thread-w/', preg_replace('/\.ws-app\.ws-thread-open\s*\{[^}]*\}/', '', $css)), 'only .ws-app reads the width');
}
