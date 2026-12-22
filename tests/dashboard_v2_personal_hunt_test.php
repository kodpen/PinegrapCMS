<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Pinned and My notes cards
 * (assets/js/pg_dash_cards_personal.js), run in Node on a small stand-in
 * for the page: the renderers are drawn, their buttons pressed and the
 * api.php requests they send read back before any answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The stand-in page: elements with the few DOM calls the cards make, $.ajax
// keeping each request until the test answers it (ajax.answer(i, reply) or
// ajax.fail(i)), timers run by timers.run().
function dashboard_v2_personal_hunt_test_page()
{
	return <<<'JS'
var activeElement = null;
function Node(tag) {
	this.tagName = String(tag || "").toUpperCase();
	this.children = [];
	this.parentNode = null;
	this.attrs = {};
	this.listeners = {};
	this.hidden = false;
	this.disabled = false;
	this.value = "";
	this.text = "";
	this.className = "";
	var self = this;
	this.style = {setProperty: function () {}};
	this.classList = {
		toggle: function (name, on) {
			var list = self.className.split(" ").filter(function (c) { return c && c !== name; });
			if (on) { list.push(name); }
			self.className = list.join(" ");
		},
		add: function (name) { this.toggle(name, true); },
		remove: function (name) { this.toggle(name, false); },
		contains: function (name) { return self.className.split(" ").indexOf(name) !== -1; }
	};
}
Object.defineProperty(Node.prototype, "textContent", {
	get: function () { return this.text + this.children.map(function (c) { return c.textContent; }).join(""); },
	set: function (value) { this.children.forEach(function (c) { c.parentNode = null; }); this.children = []; this.text = String(value); }
});
Object.defineProperty(Node.prototype, "firstChild", {get: function () { return this.children[0] || null; }});
Object.defineProperty(Node.prototype, "lastChild", {get: function () { return this.children[this.children.length - 1] || null; }});
Node.prototype.appendChild = function (child) { if (child.parentNode) { child.remove(); } child.parentNode = this; this.children.push(child); return child; };
Node.prototype.insertBefore = function (child, before) {
	if (child.parentNode) { child.remove(); }
	var at = before ? this.children.indexOf(before) : -1;
	child.parentNode = this;
	if (at === -1) { this.children.push(child); } else { this.children.splice(at, 0, child); }
	return child;
};
Node.prototype.removeChild = function (child) { var at = this.children.indexOf(child); if (at !== -1) { this.children.splice(at, 1); } child.parentNode = null; return child; };
Node.prototype.remove = function () { if (this.parentNode) { this.parentNode.removeChild(this); } };
Node.prototype.contains = function (node) { while (node) { if (node === this) { return true; } node = node.parentNode; } return false; };
Node.prototype.setAttribute = function (name, value) { this.attrs[name] = String(value); };
Node.prototype.getAttribute = function (name) { return (name in this.attrs) ? this.attrs[name] : null; };
Node.prototype.addEventListener = function (type, run) { (this.listeners[type] = this.listeners[type] || []).push(run); };
Node.prototype.fire = function (type, extra) {
	var event = {type: type, target: this, defaultPrevented: false, preventDefault: function () { this.defaultPrevented = true; }};
	Object.keys(extra || {}).forEach(function (key) { event[key] = extra[key]; });
	var node = this;
	while (node) {
		(node.listeners[type] || []).forEach(function (run) { run.call(node, event); });
		node = ((type === "focus") || (type === "blur")) ? null : node.parentNode;
	}
	return event;
};
Node.prototype.focus = function () { var was = activeElement; activeElement = this; if (was !== this) { this.fire("focus"); } };
Node.prototype.click = function () { if (!this.disabled) { this.fire("click"); if (this.type === "submit") { var form = this.parentNode; while (form && form.tagName !== "FORM") { form = form.parentNode; } if (form) { form.fire("submit"); } } } };
Node.prototype.all = function (test) {
	var out = [];
	(function walk(node) { node.children.forEach(function (c) { if (test(c)) { out.push(c); } walk(c); }); })(this);
	return out;
};
Node.prototype.byClass = function (name) { return this.all(function (c) { return c.classList.contains(name); }); };
var document = {
	createTextNode: function (text) { var node = new Node("#text"); node.text = String(text); return node; },
	get activeElement() { return activeElement; }
};
var timers = {list: [], run: function () { var list = this.list; this.list = []; list.forEach(function (t) { if (!t.off) { t.run(); } }); }};
var window = {
	setTimeout: function (run) { var t = {run: run}; timers.list.push(t); return t; },
	clearTimeout: function (t) { if (t) { t.off = true; } },
	requestAnimationFrame: function () {}
};
var software_token = "t";
var ajax = {sent: []};
function Pending(request) {
	this.request = JSON.parse(request.data);
	this.on = {done: [], fail: [], always: []};
}
Pending.prototype.done = function (run) { this.on.done.push(run); return this; };
Pending.prototype.fail = function (run) { this.on.fail.push(run); return this; };
Pending.prototype.always = function (run) { this.on.always.push(run); return this; };
ajax.answer = function (i, reply) { var p = ajax.sent[i]; p.on.done.forEach(function (r) { r(reply); }); p.on.always.forEach(function (r) { r(); }); };
ajax.fail = function (i) { var p = ajax.sent[i]; p.on.fail.forEach(function (r) { r(); }); p.on.always.forEach(function (r) { r(); }); };
var $ = {ajax: function (request) { var p = new Pending(request); ajax.sent.push(p); return p; }};
JS;
}

// Runs `$code` after the card script with D = window.pgDash, D.el and a
// counted D.reload; its `out` comes back decoded. Null when Node cannot run.
function dashboard_v2_personal_hunt_test_node($code)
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

	$file = PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_personal.js';
	pg_assert_true(is_file($file), 'pg_dash_cards_personal.js exists');

	if (!is_file($file)) {
		return null;
	}

	$script = dashboard_v2_personal_hunt_test_page() . "\n"
		. file_get_contents($file) . "\n"
		. "var D = window.pgDash, out = null, reloads = 0;\n"
		. "D.el = function (tag, className, text) { var n = new Node(tag); n.className = className || ''; if (text !== undefined) { n.textContent = text; } return n; };\n"
		. "D.reload = function () { reloads++; };\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgdp');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A Pinned card holding three pins.
function dashboard_v2_personal_hunt_test_pins()
{
	return 'var pins = {stored: [{t: "page", id: 1, l: "A"}, {t: "page", id: 2, l: "B"}, {t: "page", id: 3, l: "C"}],'
		. ' pins: [{text: "A", url: "a", icon: "bi-file"}, {text: "B", url: "b", icon: "bi-file"}, {text: "C", url: "c", icon: "bi-file"}],'
		. ' types: ["page"], most: 8, locked: false, labels: {remove: "Unpin {var:1}", add: "Pin", failed: "No", nothing: "None", search: "Search", cancel: "Cancel"}};'
		. ' var body = new Node("div"); D.renderers.pins(body, pins, {id: "pins"});';
}

// Two pins unpinned before the first save answered: each save sent the
// stored list less its own pin only, so the second wrote the first pin back.
// While one save runs another press sends nothing.
function test_dashboard_v2_pins_one_save_at_a_time()
{
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_pins()
		. ' var x = body.byClass("pg-dash-pin-remove"); x[0].click(); x[1].click();'
		. ' var first = ajax.sent.length; ajax.answer(0, {status: "error", message: "No"}); x[1].click();'
		. ' out = [first, ajax.sent.length, ajax.sent[1].request.value.map(function (p) { return p.id; })];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(1, 2, array(1, 3)), $res, 'one save at a time; after a failed one the next goes');
}

// Two found records picked before the first save answered: the second save
// left the first pin out.
function test_dashboard_v2_pins_one_pick_at_a_time()
{
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_pins()
		. ' body.byClass("pg-dash-personal-add")[0].click();'
		. ' var input = body.all(function (n) { return n.tagName === "INPUT"; })[0];'
		. ' input.value = "pag"; input.fire("input"); timers.run();'
		. ' ajax.answer(0, {results: [{type: "page", id: 7, name: "G"}, {type: "page", id: 8, name: "H"}]});'
		. ' var picks = body.byClass("pg-dash-pin-choice"); picks[0].click(); picks[1].click();'
		. ' out = ajax.sent.length;');

	if ($res === null) {
		return;
	}

	pg_assert_same(2, $res, 'the search and one pin save');
}

// A new goal's form with "Only for" shown: Orders (one product group) picked,
// Visits (one page) beside it.
function dashboard_v2_personal_hunt_test_goal_form()
{
	return 'var goals = {goals: [], stored: [], most: 12, locked: false, metrics: {orders: "Orders", visits: "Visits"}, spans: {month: "Month"},'
		. ' narrow: {orders: "product_group", visits: "page"}, labels: {add: "Add", only: "Only for", nothing: "Nothing", failed: "No", save: "Save", cancel: "Cancel", find: {}}};'
		. ' var body = new Node("div"); D.renderers.goals(body, goals, {id: "goals"});'
		. ' body.byClass("pg-dash-personal-add")[0].click();'
		. ' var metric = body.all(function (n) { return n.tagName === "SELECT"; })[0]; metric.value = "orders"; metric.fire("change");'
		. ' var input = body.byClass("pg-dash-goal-only")[0].all(function (n) { return n.tagName === "INPUT"; })[0];'
		. ' var offered = function () { return body.byClass("pg-dash-pin-choice-text").map(function (n) { return n.textContent; }); };'
		. ' input.value = "shoe"; input.fire("input"); timers.run();';
}

// The search answers the best twenty of every kind, so "Only for" and "+ Pin"
// name the kinds they can take: other kinds that match better filled the
// page, and the field said nothing was found.
function test_dashboard_v2_searches_name_their_kinds()
{
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_goal_form()
		. ' ajax.answer(0, {results: [{type: "product_group", id: 4, name: "Winter"}]});'
		. ' out = [ajax.sent[0].request.types, offered()];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('product_group'), array('Winter')), $res, 'Only for');

	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_pins()
		. ' body.byClass("pg-dash-personal-add")[0].click();'
		. ' var input = body.all(function (n) { return n.tagName === "INPUT"; })[0];'
		. ' input.value = "pag"; input.fire("input"); timers.run();'
		. ' out = ajax.sent[0].request.types;');
	pg_assert_same(array('page'), $res, '+ Pin');
}

// "Only for": a search still out when another metric is picked, or when the
// query is cut below two letters, listed records of the kind asked before,
// and picking one narrowed the goal to a record of the wrong kind.
function test_dashboard_v2_goal_only_for_drops_a_late_answer()
{
	$late = ' ajax.answer(0, {results: [{type: "product_group", id: 4, name: "Winter"}]}); out = offered();';
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_goal_form()
		. ' metric.value = "visits"; metric.fire("change");' . $late);

	if ($res === null) {
		return;
	}

	pg_assert_same(array(), $res, 'another metric picked');

	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_goal_form()
		. ' input.value = "s"; input.fire("input");' . $late);
	pg_assert_same(array(), $res, 'the query cut short');
}

// "+ Pin": the query cut below two letters while its search was out still
// listed that search's records under the shorter query.
function test_dashboard_v2_pins_search_answer_after_short_query()
{
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_pins()
		. ' body.byClass("pg-dash-personal-add")[0].click();'
		. ' var input = body.all(function (n) { return n.tagName === "INPUT"; })[0];'
		. ' input.value = "pag"; input.fire("input"); timers.run();'
		. ' input.value = "p"; input.fire("input");'
		. ' ajax.answer(0, {results: [{type: "page", id: 7, name: "G"}]});'
		. ' out = [body.byClass("pg-dash-pin-choice").length, body.byClass("pg-dash-personal-status").map(function (n) { return n.textContent; }).join("")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(0, ''), $res, 'nothing listed under a query too short to search');
}

// A My notes card with no notes yet.
function dashboard_v2_personal_hunt_test_notes()
{
	return 'var notes = {rows: [], shown: 5, most: 100, api: "api.php", note_url: "n?note=", url: "n", link: "All notes",'
		. ' labels: {label: "Add a note", hint: "Hint", save: "Save", cancel: "Cancel", saved: "Saved", open: "Open", failed: "No", none: "None", locked: "Locked"}};'
		. ' var body = new Node("div"); D.renderers.notes(body, notes, {id: "notes"});'
		. ' var form = body.all(function (n) { return n.tagName === "FORM"; })[0];'
		. ' var box = body.all(function (n) { return n.tagName === "TEXTAREA"; })[0];'
		. ' var made = {status: "success", data: {note: {id: 9, name: "First", updated: "now"}}};';
}

// Text written while a note was being saved was emptied with it when the
// save answered; the box now keeps what was added after the saved text.
function test_dashboard_v2_notes_keeps_text_written_while_saving()
{
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_notes()
		. ' box.focus(); box.value = "First"; box.fire("input");'
		. ' box.fire("keydown", {ctrlKey: true, key: "Enter"});'
		. ' box.value = "First\nSecond"; box.fire("input");'
		. ' ajax.answer(0, made);'
		. ' out = [ajax.sent[0].request.body, box.value, form.classList.contains("is-open")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('First', 'Second', true), $res, 'the second note stays in the open box');
}

// Saved with Ctrl+Enter, the box shrank to one line while it kept the
// focus, and Save, Cancel and the hint stayed hidden while the next note
// was written in it.
function test_dashboard_v2_notes_box_stays_open_with_focus()
{
	$res = dashboard_v2_personal_hunt_test_node(dashboard_v2_personal_hunt_test_notes()
		. ' box.focus(); box.value = "First"; box.fire("input");'
		. ' box.fire("keydown", {ctrlKey: true, key: "Enter"}); ajax.answer(0, made);'
		. ' var after = [box.value, form.classList.contains("is-open"), box.rows];'
		. ' form.classList.toggle("is-open", false); box.value = "Next"; box.fire("input");'
		. ' out = [after, form.classList.contains("is-open")];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('', true, 4), true), $res, 'open after the save, and writing opens it');
}
