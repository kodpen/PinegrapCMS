<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Was this helpful?" script (assets/js/pg_kb_vote.js) run in Node
 * against a small stand-in for the page: where the keyboard focus goes
 * after a vote, what a record the server no longer takes answers for
 * shows, and a link made a button answering the Space key. Skipped where
 * Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the script on a page with a Yes and a No button of record 7 (tag
// 'button' or 'a'), the given cookie, then $steps: 'click:yes',
// 'key:yes: ' (a key on a button), 'elsewhere' (the user moves the focus
// to another element) or 'reply:<status>' (the server's answer to the
// request sent). A hidden element loses the focus, as in a
// browser, and so does a real button when it is disabled (Chrome blurs it at
// once; a link's disabled is only a property). Returns the buttons' state, the note's
// text and attributes, the focused element's name, the requests sent;
// null when Node cannot run.
function kb_votes_js_test_run($tag, $cookie, $steps)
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

	$script = 'var jar = ' . json_encode($cookie) . ";\n"
		. 'var focused = null, requests = [];' . "\n"
		. 'function el(name, tag, attrs) {' . "\n"
		. '    var node = { name: name, tagName: tag.toUpperCase(), attrs: attrs || {}, classes: {}, listeners: {}, disabled: false, textContent: "", parentNode: null,' . "\n"
		. '        getAttribute: function (n) { return this.attrs.hasOwnProperty(n) ? this.attrs[n] : null; },' . "\n"
		. '        setAttribute: function (n, v) { this.attrs[n] = String(v); if (n === "hidden" && focused === this) focused = null; },' . "\n"
		. '        removeAttribute: function (n) { delete this.attrs[n]; },' . "\n"
		. '        hasAttribute: function (n) { return this.attrs.hasOwnProperty(n); },' . "\n"
		. '        addEventListener: function (t, fn) { (this.listeners[t] = this.listeners[t] || []).push(fn); },' . "\n"
		. '        fire: function (t, ev) { ev = ev || {}; ev.type = t; ev.target = this; ev.defaultPrevented = false; ev.preventDefault = function () { ev.defaultPrevented = true; };' . "\n"
		. '            (this.listeners[t] || []).forEach(function (fn) { fn.call(node, ev); }); return ev; },' . "\n"
		. '        focus: function () { focused = this; },' . "\n"
		. '        blur: function () { if (focused === this) focused = null; } };' . "\n"
		. '    if (tag === "button") { var off = false; Object.defineProperty(node, "disabled", { get: function () { return off; }, set: function (v) { off = !!v; if (off && focused === node) focused = null; } }); }' . "\n"
		. '    node.classList = { add: function (c) { node.classes[c] = true; if (c === "d-none" && focused === node) focused = null; }, remove: function (c) { delete node.classes[c]; }, contains: function (c) { return !!node.classes[c]; } };' . "\n"
		. '    return node;' . "\n"
		. '}' . "\n"
		. 'var box = el("box", "div");' . "\n"
		. 'box.children = [];' . "\n"
		. 'box.querySelector = function (s) { for (var i = 0; i < box.children.length; i++) { if (s === "[data-pg-kb-thanks]" && box.children[i].hasAttribute("data-pg-kb-thanks")) return box.children[i]; } return null; };' . "\n"
		. 'box.insertBefore = function (n, ref) { n.parentNode = box; var at = ref ? box.children.indexOf(ref) : -1; if (at < 0) box.children.push(n); else box.children.splice(at, 0, n); };' . "\n"
		. 'function button(answer) { var attrs = { "data-pg-kb-vote": answer, "data-pg-kb-record": "7", hidden: "" }; if (' . json_encode($tag) . ' === "a") { attrs.href = "#"; attrs.role = "button"; } else { attrs.type = "button"; }' . "\n"
		. '    var b = el(answer, ' . json_encode($tag) . ', attrs); b.classes["d-none"] = true; box.children.push(b); b.parentNode = box; return b; }' . "\n"
		. 'var yes = button("yes"), no = button("no");' . "\n"
		. 'Object.defineProperty(yes, "nextSibling", { get: function () { return box.children[box.children.indexOf(yes) + 1] || null; } });' . "\n"
		. 'Object.defineProperty(no, "nextSibling", { get: function () { return box.children[box.children.indexOf(no) + 1] || null; } });' . "\n"
		. 'var document = { readyState: "complete",' . "\n"
		. '    querySelectorAll: function () { return [yes, no]; },' . "\n"
		. '    createElement: function (t) { return el("note", t); },' . "\n"
		. '    addEventListener: function () {} };' . "\n"
		. 'Object.defineProperty(document, "activeElement", { get: function () { return focused; } });' . "\n"
		. 'Object.defineProperty(document, "cookie", { get: function () { return jar; }, set: function () {} });' . "\n"
		. 'function XMLHttpRequest() { this.readyState = 0; this.status = 0; this.headers = {}; }' . "\n"
		. 'XMLHttpRequest.prototype.open = function (m, u) { this.method = m; this.url = u; };' . "\n"
		. 'XMLHttpRequest.prototype.setRequestHeader = function (n, v) { this.headers[n] = v; };' . "\n"
		. 'XMLHttpRequest.prototype.send = function (b) { this.body = b; requests.push(this); };' . "\n"
		. 'var window = { pgKbVote: { url: "/kb_vote.php", cookie: "pg_kb_votes", thanks: "THANKS", failed: "FAILED", gone: "GONE" } };' . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_kb_vote.js') . "\n"
		. 'var pressed = [];' . "\n"
		. json_encode(array_values($steps)) . '.forEach(function (step) {' . "\n"
		. '    var p = step.split(":"), target = p[1] === "no" ? no : yes;' . "\n"
		. '    if (p[0] === "click") { target.focus(); target.fire("click"); }' . "\n"
		. '    else if (p[0] === "key") { target.focus(); var ev = target.fire("keydown", { key: p[2] }); pressed.push(ev.defaultPrevented); }' . "\n"
		. '    else if (p[0] === "elsewhere") { focused = { name: "other" }; }' . "\n"
		. '    else if (p[0] === "reply") { var r = requests[requests.length - 1]; r.readyState = 4; r.status = +p[1]; r.onreadystatechange(); }' . "\n"
		. '});' . "\n"
		. 'var note = box.querySelector("[data-pg-kb-thanks]");' . "\n"
		. 'function state(b) { return { hidden: b.hasAttribute("hidden") || b.classList.contains("d-none"), disabled: !!b.disabled }; }' . "\n"
		. 'console.log(JSON.stringify({ yes: state(yes), no: state(no), note: note ? note.textContent : null, note_tabindex: note ? note.getAttribute("tabindex") : null,' . "\n"
		. '    focused: focused ? focused.name : null, requests: requests.map(function (r) { return r.body; }), pressed: pressed }));';

	$file = @tempnam(sys_get_temp_dir(), 'pgkb');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The stand-in page works: a press sends the answer, a 200 hides both
// buttons and thanks.
function test_kb_votes_js_vote_thanks()
{
	$result = kb_votes_js_test_run('button', '', array('click:yes', 'reply:200'));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('record=7&answer=yes'), $result['requests'], 'one request');
	pg_assert_same(true, $result['yes']['hidden'], 'Yes hidden');
	pg_assert_same(true, $result['no']['hidden'], 'No hidden');
	pg_assert_same('THANKS', $result['note'], 'thanked');
}

// The pressed button is hidden once the answer is saved; a keyboard or
// screen reader user's focus must not drop to the top of the page with it,
// so it moves to the thank-you line.
function test_kb_votes_js_focus_moves_to_the_note()
{
	$result = kb_votes_js_test_run('button', '', array('click:no', 'reply:200'));

	if ($result === null) {
		return;
	}

	pg_assert_same('note', $result['focused'], 'focus on the thank-you line');
	pg_assert_same('-1', $result['note_tabindex'], 'the line takes focus from the script only');
}

// A failed save shows the buttons again; the focus returns to the button
// pressed, not to the top of the page.
function test_kb_votes_js_failure_keeps_focus_on_the_button()
{
	$result = kb_votes_js_test_run('button', '', array('click:no', 'reply:500'));

	if ($result === null) {
		return;
	}

	pg_assert_same('FAILED', $result['note'], 'the failure line');
	pg_assert_same(false, $result['no']['hidden'], 'No shown again');
	pg_assert_same(false, $result['no']['disabled'], 'No pressable again');
	pg_assert_same('no', $result['focused'], 'focus back on the button pressed');
}

// A record deleted, unpublished or moved off its collection after the page
// was opened answers 404 for good: the buttons must not come back with
// "try again later", only a line that the article takes no answer.
function test_kb_votes_js_record_gone_hides_the_buttons()
{
	foreach (array(404, 400) as $status) {
		$result = kb_votes_js_test_run('button', '', array('click:yes', 'reply:' . $status));

		if ($result === null) {
			return;
		}

		pg_assert_same('GONE', $result['note'], $status . ': the line says no answer is taken');
		pg_assert_same(true, $result['yes']['hidden'], $status . ': Yes stays hidden');
		pg_assert_same(true, $result['no']['hidden'], $status . ': No stays hidden');
		pg_assert_same('note', $result['focused'], $status . ': focus on the line');
	}
}

// A link bound to a vote is made role="button" (_pg_sw_apply_kb_vote_bindings()):
// a button answers Space as well as Enter, so the script must.
function test_kb_votes_js_link_button_answers_space()
{
	$result = kb_votes_js_test_run('a', '', array('key:yes: '));

	if ($result === null) {
		return;
	}

	pg_assert_same(array('record=7&answer=yes'), $result['requests'], 'Space sends the answer');
	pg_assert_same(array(true), $result['pressed'], 'the page does not scroll');

	// A real button gets its click from the browser on Space; the script
	// must not send a second answer for the key.
	$result = kb_votes_js_test_run('button', '', array('key:yes: '));
	pg_assert_same(array(), $result['requests'], 'a button\'s key is left to the browser');
}

// A record this browser answered shows the thank-you line at once and no
// button, and takes no focus on load.
function test_kb_votes_js_answered_record_thanks_on_load()
{
	$result = kb_votes_js_test_run('button', 'pg_kb_votes=3.7', array());

	if ($result === null) {
		return;
	}

	pg_assert_same('THANKS', $result['note'], 'thanked');
	pg_assert_same(true, $result['yes']['hidden'], 'Yes hidden');
	pg_assert_same(null, $result['focused'], 'no focus taken on load');
	pg_assert_same(array(), $result['requests'], 'nothing sent');
}

// A link bound to a vote keeps the focus while disabled; the line takes it
// after the answer, and after a failed save the link has it again.
function test_kb_votes_js_link_focus()
{
	$result = kb_votes_js_test_run('a', '', array('click:yes', 'reply:200'));

	if ($result === null) {
		return;
	}

	pg_assert_same('note', $result['focused'], '200: focus on the thank-you line');

	$result = kb_votes_js_test_run('a', '', array('click:yes', 'reply:404'));
	pg_assert_same('note', $result['focused'], '404: focus on the line');

	$result = kb_votes_js_test_run('a', '', array('click:yes', 'reply:500'));
	pg_assert_same('yes', $result['focused'], '500: focus back on the link pressed');
}

// The user moved on while the answer was on its way: the line does not take
// the focus back from where they went.
function test_kb_votes_js_focus_moved_away_is_left_alone()
{
	foreach (array('button', 'a') as $tag) {
		foreach (array(200, 404, 500) as $status) {
			$result = kb_votes_js_test_run($tag, '', array('click:yes', 'elsewhere', 'reply:' . $status));

			if ($result === null) {
				return;
			}

			pg_assert_same('other', $result['focused'], $tag . ' ' . $status . ': focus left where the user put it');
		}
	}
}
