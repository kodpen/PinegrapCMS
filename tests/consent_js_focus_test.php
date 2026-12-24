<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cookie notice (assets/js/pg_consent.js) and a visitor who
 * uses the keyboard: the open notice moves away from the control that has
 * the focus, and an answer leaves the focus in the page. Runs the script
 * itself under Node with a small stand-in for the page; skips when Node is
 * not available.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the script on a page of 1000 by 800 whose notice is 300 high at the
// bottom left edge (at the top one with pg-cc-top), then $code, which fills
// `out`. $before runs ahead of the script. Null when Node cannot run.
function consent_js_focus_test_run($code, $before = '')
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$page = <<<'JS'
var out = null, chat = null, on = {}, jar = '', links = [];
function rect(top, bottom, left, right) { return { top: top, bottom: bottom, left: left, right: right }; }
function el(name, box) {
    var classes = {};
    return { name: name, attrs: {}, hidden: false, kids: [], box: box || rect(0, 0, 0, 0), heard: {},
        getAttribute: function (n) { return this.attrs.hasOwnProperty(n) ? this.attrs[n] : null; },
        setAttribute: function (n, v) { this.attrs[n] = String(v); },
        querySelector: function () { return null; }, querySelectorAll: function () { return []; },
        addEventListener: function (type, fn) { this.heard[type] = fn; },
        contains: function (n) { return n === this || this.kids.some(function (k) { return k.contains(n); }); },
        focus: function (o) { document.activeElement = this; this.focusOptions = o || {}; },
        getBoundingClientRect: function () { return this.box; },
        getClientRects: function () { return this.drawn === false ? [] : [this.box]; },
        closest: function () { return this; },
        classList: { add: function (c) { classes[c] = 1; }, remove: function (c) { delete classes[c]; }, contains: function (c) { return !!classes[c]; } } };
}
var body = el('body'), root = el('root'), fab = el('fab'), card = el('card'), accept = el('accept'), intro = el('intro'), prefs = el('prefs');
accept.attrs['data-pg-cc'] = 'accept';
root.attrs = { 'data-path': '/', 'data-categories': 'analytics' };
root.kids = [fab, card]; card.kids = [accept];
card.getBoundingClientRect = function () { return card.hidden ? rect(0, 0, 0, 0) : root.classList.contains('pg-cc-top') ? rect(16, 316, 16, 376) : rect(484, 784, 16, 376); };
root.querySelector = function (s) { return s === '.pg-cc-fab' ? fab : s === '.pg-cc-card' ? card : s.indexOf('intro') !== -1 ? intro : s.indexOf('prefs') !== -1 ? prefs : null; };
var document = { activeElement: body, body: body, cookie: '',
    getElementById: function (id) { return id === 'pg-chat-site' ? chat : root; },
    querySelector: function () { return links[0] || null; },
    querySelectorAll: function (s) { return s.indexOf('cookie-settings') !== -1 ? links : []; },
    addEventListener: function (type, fn) { (on[type] = on[type] || []).push(fn); }, dispatchEvent: function () {}, contains: function () { return true; } };
var window = { addEventListener: function (type, fn) { (on[type] = on[type] || []).push(fn); }, setTimeout: function (fn) { window.later = fn; return 1; }, clearTimeout: function () { window.later = null; } };
var location = { hostname: 'www.example.com', protocol: 'https:', hash: '' }, navigator = {};
function CustomEvent() {}
function fire(type, event) { (on[type] || []).forEach(function (fn) { fn(event || {}); }); }
function tab(to) { fire('keydown', { key: 'Tab', target: document.activeElement }); to.focus(); fire('focusin', { target: to }); if (window.later) { window.later(); } return at(); }
function at() { return root.classList.contains('pg-cc-top') ? 'top' : 'bottom'; }
function press(button) { root.heard.click({ target: button }); }
JS;

	$file = @tempnam(sys_get_temp_dir(), 'pgcf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $page . "\n" . $before . "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_consent.js') . "\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Tab goes on in the page under the open notice: the field with the focus
// was behind it.
function test_consent_js_open_notice_leaves_the_focused_control_in_sight()
{
	$result = consent_js_focus_test_run('out = [tab(el("clear", rect(100, 140, 20, 300))), tab(el("beside", rect(600, 640, 500, 900))),'
		. ' tab(el("under", rect(600, 640, 20, 300))), tab(el("next", rect(700, 740, 20, 300))), tab(el("up", rect(100, 140, 20, 300))),'
		. ' tab(el("tall", rect(100, 700, 20, 300)))];');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('bottom', 'bottom', 'top', 'top', 'bottom', 'bottom'), $result, 'the notice stands where it does not cover the focus');
}

// The focus reaches a control before a smooth scroll has brought it to its
// place; the place it ends at counts.
function test_consent_js_notice_moves_once_the_page_has_scrolled()
{
	$result = consent_js_focus_test_run('var field = el("field", rect(1200, 1240, 20, 300)); tab(field); out = [at()];'
		. ' field.box = rect(700, 740, 20, 300); fire("scroll"); if (window.later) { window.later(); } out.push(at());');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('bottom', 'top'), $result);
}

// A press on a field half under the notice does not move the notice under
// the pointer.
function test_consent_js_notice_stays_for_a_pointer()
{
	$result = consent_js_focus_test_run('fire("pointerdown"); var field = el("field", rect(460, 500, 20, 300)); field.focus(); fire("focusin"); if (window.later) { window.later(); } out = at();');

	if ($result === null) {
		return;
	}

	pg_assert_same('bottom', $result);
}

// With a cookie settings link of its own the page draws no corner button:
// the pressed button went with the notice and the focus fell to the top of
// the page.
function test_consent_js_answer_moves_the_focus_to_the_settings_link()
{
	$run = 'var folded = el("folded"), link = el("link"); folded.drawn = false; links = [folded, link]; accept.focus();'
		. ' %s press(accept); out = [document.activeElement.name, document.activeElement.focusOptions, card.hidden];';

	$result = consent_js_focus_test_run(sprintf($run, 'fire("keydown", { key: "Enter", target: accept });'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('link', array('preventScroll' => false), true), $result, 'by keyboard');

	$result = consent_js_focus_test_run(sprintf($run, 'fire("pointerdown");'));
	pg_assert_same(array('link', array('preventScroll' => true), true), $result, 'by pointer the page does not scroll away');

	$result = consent_js_focus_test_run('accept.focus(); press(accept); out = document.activeElement.name;');
	pg_assert_same('fab', $result, 'without such a link the corner button takes it');
}
