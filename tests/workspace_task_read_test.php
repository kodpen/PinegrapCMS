<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the task opened to read in My Tasks' drawer
 * (assets/js/workspace_task_read.js, called from taskDrawer.render() of
 * assets/js/workspace.js): the date picker's month, the day arithmetic its
 * arrow keys use, the words of a value row left empty, and that every value
 * is saved through the drawer's own action. The Node parts are skipped where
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

// The source of workspace_task_read.js, '' when it is missing.
function workspace_task_read_test_source()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js';

	return is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
}

// One "function name(" of the file up to its closing brace at its indent.
function workspace_task_read_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_task_read_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without Node.
function workspace_task_read_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgtaskread');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_workspace_task_read_month_days()
{
	$iso = workspace_task_read_test_function('isoDay');
	$month = workspace_task_read_test_function('monthDays');

	pg_assert_true($iso !== '', 'isoDay() is in workspace_task_read.js');
	pg_assert_true($month !== '', 'monthDays() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($iso . $month . '
var nov = monthDays(2026, 10);
var feb = monthDays(2027, 1);
console.log(JSON.stringify({
	count: nov.length,
	first: nov[0].iso,
	firstIn: nov[0].inMonth,
	one: nov[6].iso,
	oneIn: nov[6].inMonth,
	last: nov[41].iso,
	feb: feb[0].iso,
	febEnd: feb[27].iso
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(42, $result['count'], 'six weeks are drawn');
	pg_assert_same('2026-10-26', $result['first'], 'the month opens on the Monday before its first day');
	pg_assert_false($result['firstIn'], 'a day of the month before is marked');
	pg_assert_same('2026-11-01', $result['one'], '1 November 2026 is a Sunday, the last of the first row');
	pg_assert_true($result['oneIn']);
	pg_assert_same('2026-12-06', $result['last']);
	pg_assert_same('2027-02-01', $result['feb'], 'a month starting on a Monday starts the grid');
	pg_assert_same('2027-02-28', $result['febEnd']);
}

function test_workspace_task_read_shift_day()
{
	$iso = workspace_task_read_test_function('isoDay');
	$shift = workspace_task_read_test_function('shiftDay');

	pg_assert_true($shift !== '', 'shiftDay() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($iso . $shift . '
console.log(JSON.stringify({
	next: shiftDay("2026-11-30", 1),
	week: shiftDay("2026-12-29", 7),
	back: shiftDay("2026-03-01", -1),
	leap: shiftDay("2028-02-28", 1),
	dst: shiftDay("2026-10-24", 7)
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same('2026-12-01', $result['next']);
	pg_assert_same('2027-01-05', $result['week'], 'a week on crosses the year');
	pg_assert_same('2026-02-28', $result['back']);
	pg_assert_same('2028-02-29', $result['leap']);
	pg_assert_same('2026-10-31', $result['dst'], 'a clock change does not move the day');
}

function test_workspace_task_read_saves_through_the_drawer_action()
{
	$save = workspace_task_read_test_function('saveValue');

	pg_assert_true($save !== '', 'saveValue() is in workspace_task_read.js');
	pg_assert_contains("h.api('ws_task_save', data)", $save, 'a value row saves with the action the form saved with');
	pg_assert_contains('drawer.values()', $save, 'every field is sent as it stands, so one change keeps the rest');
	pg_assert_contains('result.needs_confirm', $save, 'a clash is asked about, as the form asked');
	pg_assert_contains("h.api('ws_task_get'", $save, 'the page is drawn again from the stored task');
	pg_assert_contains('notSaved(ctx, key, refusalText(h, error))', $save, 'a refusal is said under its row');
}

function test_workspace_task_read_wired_into_the_drawer()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('window.PGWsTaskRead.page(self, task, readHelpers())', $source, 'an existing task opens as a page');
	pg_assert_contains('window.PGWsTaskRead.newForm(self, body, readHelpers())', $source, 'New task keeps a short form');
	pg_assert_contains("window.PGWsTaskRead = { page: page, again: again, newForm: newForm };", workspace_task_read_test_source());

	$bundles = pg_js_bundles()['assets/js/workspace.min.js'];

	pg_assert_true(in_array('assets/js/workspace_task_read.js', $bundles, true), 'the part is in the Workspace bundle');
	pg_assert_true(array_search('assets/js/workspace_task_read.js', $bundles, true) < array_search('assets/js/workspace.js', $bundles, true), 'and before workspace.js, which calls it');
}

function test_workspace_task_read_keys_stay_in_the_picker()
{
	$keys = workspace_task_read_test_function('pickerKeys');

	pg_assert_true($keys !== '', 'pickerKeys() is in workspace_task_read.js');
	pg_assert_contains("event.key === 'Escape'", $keys);
	pg_assert_contains('event.stopPropagation()', $keys, 'Esc closes the picker, not the drawer');
	pg_assert_contains("'ArrowDown'", $keys, 'the arrows move in a menu');
}

// Whether Node runs here: where it does, a script of the tests below that
// fails is a failure, not a skip.
function workspace_task_read_test_has_node()
{
	if (!function_exists('exec')) {
		return false;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	return $code === 0;
}

// The dates the picker writes (window.PGWsDates).
function workspace_task_read_test_dates()
{
	return "var window = {};\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_dates.js');
}

// A few stand-ins for the DOM, enough for a picker or a save to run in Node.
function workspace_task_read_test_dom()
{
	return '
function El(tag, cls, text) {
	this.tag = tag; this.className = cls || ""; this.children = []; this.attrs = {}; this.listeners = {};
	this.value = ""; this.style = { setProperty: function () {} }; this.textContent = text || "";
	this.classList = { add: function () {}, remove: function () {}, toggle: function () {}, contains: function () { return false; } };
}
El.prototype.appendChild = function (child) { this.children.push(child); child.parentNode = this; return child; };
El.prototype.addEventListener = function (type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); };
El.prototype.dispatchEvent = function (event) { (this.listeners[event.type] || []).forEach(function (fn) { fn(event); }); };
El.prototype.setAttribute = function (key, value) { this.attrs[key] = value; };
El.prototype.getAttribute = function (key) { return (key in this.attrs) ? this.attrs[key] : null; };
El.prototype.querySelector = function () { return null; };
Object.defineProperty(El.prototype, "firstChild", { get: function () { return this.children[0] || null; } });
Object.defineProperty(El.prototype, "lastChild", { get: function () { return this.children[this.children.length - 1] || null; } });
function all(node, test, out) {
	out = out || [];
	(node.children || []).forEach(function (child) { if (test(child)) { out.push(child); } all(child, test, out); });
	return out;
}
var made = [];
global.Event = function (type) { this.type = type; };
global.document = { createTextNode: function (text) { return new El("#text", "", text); } };
var LANG = "en";
var h = {
	el: function (tag, cls, text) { var node = new El(tag, cls, text); made.push(node); return node; },
	button: function (cls, text) { var node = new El("button", cls, text); made.push(node); return node; },
	icon: function (name, cls) { return new El("i", name + " " + (cls || "")); },
	clear: function (node) { node.children = []; return node; },
	dateField: function (input) { return input; },
	dateShown: function () {},
	nextId: function (prefix) { return prefix + made.length; },
	t: function (key) { return key; }
};
';
}

// A due time set before the day: kept in the picker, not written into the
// form, so the next value saved does not carry a time with no date.
function test_workspace_task_read_due_time_waits_for_a_day()
{
	$parts = workspace_task_read_test_dates();

	foreach (array('isoDay', 'shiftDay', 'quickDays', 'monthDays', 'localToday', 'dateName', 'dayText', 'clockText', 'pickDate') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var saved = [];
function closePicker() {}
function saveValue(ctx, key, shown) { saved.push(key); }
var due = new El("input"); var remindTime = new El("input");
var ctx = { h: h, drawer: { fields: { due: due, remind: { time: remindTime } } } };
var box = new El("div");
pickDate(ctx, box, "due");
var time = made.filter(function (node) { return /ws-tr-time\b/.test(node.className) && node.tag === "input"; })[0];
time.value = "14:30";
time.dispatchEvent(new Event("change"));
var early = { form: remindTime.value, saves: saved.length };
var day = all(box, function (node) { return node.getAttribute("data-ws-tr-day") && /\bws-tr-day\b/.test(node.className) && !/is-out/.test(node.className); })[10];
day.dispatchEvent(new Event("click"));
console.log(JSON.stringify({ early: early, form: remindTime.value, due: due.value, day: day.getAttribute("data-ws-tr-day"), saved: saved }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same('', $result['early']['form'], 'a time with no day is not written into the form');
	pg_assert_same(0, $result['early']['saves'], 'and nothing is saved');
	pg_assert_same($result['day'], $result['due'], 'the day chosen is written');
	pg_assert_same('14:30', $result['form'], 'the waiting time goes with the day');
	pg_assert_same(array('due'), $result['saved'], 'one save, the due date with its time');
}

// The shared drawer opened on another task before a save was answered: the
// answer draws nothing over it; of two saves only the later one draws.
function test_workspace_task_read_late_answer_draws_nothing()
{
	$parts = '';

	foreach (array('filesCame', 'wordsKept', 'redraw', 'notSaved', 'clashText', 'refusalText', 'filesOut', 'withLateFiles', 'busy', 'saveValue') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$parts .= workspace_task_read_test_function('stillShown');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var next = null; var saves = 0;
function closePicker() {}
var drawn = []; var waiting = [];
h.api = function (action, data) {
	return new Promise(function (resolve) { waiting.push(function () { resolve(action === "ws_task_get" ? { task: { id: data.task_id, title: "stored" } } : {}); }); });
};
function makeCtx(drawer, id) {
	return { h: h, task: { id: id, title: "T" }, body: new El("div"), drawer: drawer };
}
function makeDrawer(id) {
	return { task: { id: id }, node: new El("div"), fields: { description: {} }, values: function () { return { title: "T" }; }, render: function (task) { drawn.push(task.id); this.task = task; }, changed: function () {} };
}
function flush() { return new Promise(function (resolve) { setTimeout(resolve, 0); }); }
function answerAll() { var list = waiting; waiting = []; list.forEach(function (fn) { fn(); }); return flush(); }
var out = {};
var one = makeDrawer(5);
saveValue(makeCtx(one, 5), "priority");
one.task = { id: 9 };
answerAll().then(answerAll).then(function () {
	out.otherTask = drawn.slice();
	drawn = [];
	var two = makeDrawer(5);
	var ctx = makeCtx(two, 5);
	saveValue(ctx, "people");
	saveValue(ctx, "people");
	var first = waiting.shift();
	first();
	return flush().then(function () { var list = waiting; waiting = []; list.forEach(function (fn) { fn(); }); return flush(); }).then(answerAll).then(answerAll);
}).then(function () {
	out.twoSaves = drawn.slice();
	console.log(JSON.stringify(out));
});');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(), $result['otherTask'], 'a save answered after another task was opened draws nothing');
	pg_assert_same(array(5), $result['twoSaves'], 'of two saves of the same task only the later one draws the page');
}

// A tagged record the store refused says why in its part, shown, and the
// focus goes back to the part's search.
function test_workspace_task_read_refused_record_says_why()
{
	$parts = '';

	foreach (array('why', 'section', 'tileHeld', 'partKeys', 'recordCount', 'folds') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var opened = { task: 5, keys: {} };
var wrap = new El("div"); var chips = new El("div"); var search = new El("input");
wrap.appendChild(chips); wrap.appendChild(search);
wrap.querySelector = function (selector) { return (selector === "input") ? search : null; };
var form = new El("div");
var ctx = { h: h, task: { id: 5, notes: [] }, editable: true, state: { why: { key: "refs", text: "Not allowed" } },
	drawer: { fields: { refs: chips }, refs: [], notesBox: null, delegatePart: null } };
folds(ctx, form);
var lines = all(wrap, function (node) { return node.className === "ws-tr-why"; });
console.log(JSON.stringify({ lines: lines.length, open: !!opened.keys.refs, key: search.getAttribute("data-ws-tr-key"), described: !!search.getAttribute("aria-describedby") }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(1, $result['lines'], 'the refusal is said in the Tagged records part');
	pg_assert_true($result['open'], 'the part is open to show it');
	pg_assert_same('refs', $result['key'], 'the search is where the focus comes back to');
	pg_assert_true($result['described'], 'the search is described by the sentence');
}

// The value chips of the page's top (Board B line 4): one a value the task
// holds, in the drawing's order; a dashed "Due date" without a due date and
// "Add" last for who may change the task; Normal priority shows no chip and
// a channel field none (it stands in the part "Fields").
function test_workspace_task_read_chip_order()
{
	$chips = workspace_task_read_test_function('chipKeys');

	pg_assert_true($chips !== '', 'chipKeys() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($chips . '
var full = { assignees: [{ id: 1 }], due_date: "2026-12-13", priority: "urgent", start_date: "2026-12-10", estimate_label: "2 h", department: { id: 4 },
	field_drawer: { rows: [{ id: 7, type: "text", text: "Blue" }, { id: 8, type: "number", text: "" }, { id: 9, type: "checkbox", text: "Yes", form: "1" }, { id: 10, type: "checkbox", text: "", form: "" }] } };
var made = { assignees: [{ id: 1 }], due_date: null, priority: "normal", start_date: null, estimate_label: "", department: null, field_drawer: null };
console.log(JSON.stringify({
	full: chipKeys(full, { repeat: true, remind: true, editable: true }),
	reader: chipKeys(full, { repeat: false, remind: false, editable: false }),
	made: chipKeys(made, { editable: true }),
	madeReader: chipKeys(made, { editable: false }),
	nobody: chipKeys({ assignees: [], priority: "low" }, { editable: true })
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('people', 'due', 'priority', 'start', 'estimate', 'repeat', 'remind', 'department', 'add'), $result['full'], 'people, due, priority, starts, estimate, repeat, remind, department, then "Add"; the channel\'s fields stand in their own part, never as chips');
	pg_assert_same(array('people', 'due', 'priority', 'start', 'estimate', 'department'), $result['reader'], 'a reader who may not change the task gets no "Add"');
	pg_assert_same(array('people', 'due-add', 'add'), $result['made'], 'a task just made: the people, the dashed "Due date" and "Add"');
	pg_assert_same(array('people'), $result['madeReader'], 'a reader gets no dashed chip');
	pg_assert_same(array('due-add', 'priority', 'add'), $result['nobody'], 'Low priority is a chip; the dashed due chip keeps the due place');
}

// Due soon is amber, late rose; a finished task's due date is plain.
function test_workspace_task_read_due_tone()
{
	$parts = workspace_task_read_test_function('isoDay') . workspace_task_read_test_function('shiftDay') . workspace_task_read_test_function('dueTone');

	pg_assert_true(workspace_task_read_test_function('dueTone') !== '', 'dueTone() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($parts . '
var today = "2026-12-12";
console.log(JSON.stringify([
	dueTone({ due_date: "2026-12-11", overdue: true, open: true }, today),
	dueTone({ due_date: "2026-12-12", overdue: false, open: true }, today),
	dueTone({ due_date: "2026-12-13", overdue: false, open: true }, today),
	dueTone({ due_date: "2026-12-14", overdue: false, open: true }, today),
	dueTone({ due_date: "2026-12-13", overdue: false, open: false }, today),
	dueTone({ due_date: null, open: true }, today)
]));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('late', 'soon', 'soon', '', '', ''), $result);
}

// "Add to the task" (Board C lines 1 and 2): the tiles of what the task does
// not hold yet, in the drawing's order, each only where the page offers it;
// the channel's fields with no value under their own heading.
function test_workspace_task_read_add_tiles()
{
	$parts = workspace_task_read_test_function('tileHeld') . workspace_task_read_test_function('addTiles');

	pg_assert_true(workspace_task_read_test_function('addTiles') !== '', 'addTiles() is in workspace_task_read.js');
	pg_assert_same('', workspace_task_read_test_function('fieldTiles'), 'a channel field has no tile of "Add": it stands in the part "Fields"');

	$result = workspace_task_read_test_node('var ADD_TILES = ' . workspace_task_read_test_tiles_literal() . ';' . $parts . '
var all = { people: 1, labels: 1, cover: 1, file: 1, checklist: 1, start: 1, remind: 1, repeat: 1, estimate: 1, priority: 1, department: 1, refs: 1, links: 1, approval: 1, assistant: 1, time: 1 };
var made = { assignees: [{ id: 1 }], labels: [], cover: null, files: [], checklist: { own_count: 0, message: null }, start_date: null, remind_label: "", estimate_label: "", priority: "normal", department: null, links: { blocked_by: [], blocks: [] }, approvals: { items: [] }, delegate_name: "" };
var full = { assignees: [{ id: 1 }], labels: [{ id: 2 }], cover: { file_id: 3 }, files: [{ id: 3 }], checklist: { own_count: 2 }, start_date: "2026-12-01", remind_label: "1 day before", estimate_label: "2 h", priority: "high", department: { id: 1 }, links: { blocked_by: [{ id: 5 }], blocks: [] }, approvals: { items: [{ id: 1 }] }, delegate_name: "Claude", time: { total: 30, timer: null } };
var keys = function (list) { return list.map(function (tile) { return tile.key; }); };
console.log(JSON.stringify({
	made: keys(addTiles(made, { offer: all, repeat: false, refs: 0 })),
	full: keys(addTiles(full, { offer: all, repeat: true, refs: 1 })),
	nobody: keys(addTiles({ assignees: [], priority: "normal" }, { offer: { people: 1, priority: 1, labels: 0 }, refs: 0 }))
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('labels', 'cover', 'file', 'checklist', 'start', 'remind', 'repeat', 'estimate', 'priority', 'department', 'refs', 'links', 'approval', 'assistant', 'time'), $result['made'], 'a task just made lists everything a task can hold, in the drawing\'s order; Time spent last, as its part is drawn only once time is logged');
	pg_assert_same(array(), $result['full'], 'a task holding every part lists nothing');
	pg_assert_same(array('people', 'priority'), $result['nobody'], 'a task with nobody offers the people first; a part the page does not offer is left out');
}

// The part "Fields" (plan task-fields-in-place, TF1): one cell a channel
// field in the window's order, empty or not, read as text by who may not
// change the task ("—" for an empty one); "Edit fields" and the dashed "Add
// a field" for who manages the channel, "Add a field" only under the limit;
// a channel with no field draws no part and gives who manages it the tile
// "New field" in "Add".
function test_workspace_task_read_field_cells()
{
	$cells = workspace_task_read_test_function('fieldCells');

	pg_assert_true($cells !== '', 'fieldCells() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($cells . '
var rows = [{ id: 7, type: "text", name: "Budget", text: "12" }, { id: 8, type: "status", name: "Stage", text: "" }, { id: 9, type: "checkbox", name: "Printed", text: "", form: "" }];
var ten = [];
for (var i = 1; i <= 10; i++) { ten.push({ id: i, type: "number", name: "F" + i, text: "" }); }
var pick = function (out) { return { keys: out.cells.map(function (cell) { return cell.key; }), edit: out.edit, add: out.add, fresh: out.fresh }; };
console.log(JSON.stringify({
	manager: pick(fieldCells({ field_drawer: { rows: rows, manage: true } }, { editable: true, max: 10 })),
	member: pick(fieldCells({ field_drawer: { rows: rows, manage: false } }, { editable: true, max: 10 })),
	reader: fieldCells({ field_drawer: { rows: rows, manage: false } }, { editable: false, max: 10 }).cells.map(function (cell) { return [cell.read, cell.text]; }),
	full: pick(fieldCells({ field_drawer: { rows: ten, manage: true } }, { editable: true, max: 10 })),
	none: pick(fieldCells({ field_drawer: { rows: [], manage: true } }, { editable: true, max: 10 })),
	noneReader: pick(fieldCells({ field_drawer: { rows: [], manage: true } }, { editable: false, max: 10 })),
	noneMember: pick(fieldCells({ field_drawer: { rows: [], manage: false } }, { editable: true, max: 10 })),
	noChannel: pick(fieldCells({ field_drawer: null }, { editable: true, max: 10 }))
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('keys' => array('tf-7', 'tf-8', 'tf-9'), 'edit' => true, 'add' => true, 'fresh' => false), $result['manager'], 'every field a cell, empty or not, in the window\'s order; "Edit fields" and "Add a field" for who manages the channel');
	pg_assert_same(array('keys' => array('tf-7', 'tf-8', 'tf-9'), 'edit' => false, 'add' => false, 'fresh' => false), $result['member'], 'who only changes the task gets the cells alone');
	pg_assert_same(array(array(true, '12'), array(true, '—'), array(true, '—')), $result['reader'], 'a reader reads the values as text, an empty one as a dash');
	pg_assert_same(10, count($result['full']['keys']), 'ten fields, ten cells');
	pg_assert_true($result['full']['edit'] && !$result['full']['add'], 'at the limit "Edit fields" stays and "Add a field" goes');
	pg_assert_same(array('keys' => array(), 'edit' => false, 'add' => false, 'fresh' => true), $result['none'], 'no field: no part, the tile "New field" in "Add" for who manages the channel');
	pg_assert_false($result['noneReader']['fresh'], 'no "New field" where "Add" is not drawn');
	pg_assert_false($result['noneMember']['fresh'], 'no "New field" for who may not manage the channel');
	pg_assert_same(array('keys' => array(), 'edit' => false, 'add' => false, 'fresh' => false), $result['noChannel'], 'a task outside a channel has no fields');
}

// The ADD_TILES table of workspace_task_read.js, as written there.
function workspace_task_read_test_tiles_literal()
{
	return preg_match('/\n    var ADD_TILES = (\[.*?\n    \]);\n/s', workspace_task_read_test_source(), $match) ? $match[1] : '[]';
}

// The parts under the description (Board B line 7): drawn only when they
// hold something, in today's order; the survey answer always holds one.
function test_workspace_task_read_part_keys()
{
	$parts = workspace_task_read_test_function('tileHeld') . workspace_task_read_test_function('partKeys');

	pg_assert_true(workspace_task_read_test_function('partKeys') !== '', 'partKeys() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($parts . '
var made = { files: [], delegate_name: "", time: { total: 0, timer: null }, links: { blocked_by: [], blocks: [] }, approvals: { items: [] }, feedback: null, notes: [] };
var full = { files: [{ id: 1 }], delegate_name: "Claude", time: { total: 30, timer: null }, links: { blocked_by: [{ id: 5 }], blocks: [] }, approvals: { items: [{ id: 1 }] }, feedback: { title: "Survey" }, notes: [{ id: 1 }] };
var timer = { files: [], time: { total: 0, timer: { here: true } }, notes: [] };
var elsewhere = { files: [], time: { total: 0, timer: { here: false } }, notes: [] };
console.log(JSON.stringify({
	made: partKeys(made, { refs: 0 }),
	full: partKeys(full, { refs: 2 }),
	timer: partKeys(timer, { refs: 0 }),
	elsewhere: partKeys(elsewhere, { refs: 0 })
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(), $result['made'], 'a task just made draws no part');
	pg_assert_same(array('files', 'refs', 'assistant', 'time', 'links', 'approval', 'feedback', 'notes'), $result['full'], 'Files, Tagged records, Assistant, Time spent, Dependencies, Customer approval, the survey answer, Notes');
	pg_assert_same(array('time'), $result['timer'], 'a timer running on the task is time it holds');
	pg_assert_same(array(), $result['elsewhere'], 'a timer on another task is not');
}

// "Files" as tiles (Board B line 7): the cover's tile first and marked, then
// the rest in the task's order; a picture shows itself, another file its
// extension.
function test_workspace_task_read_file_tiles()
{
	pg_assert_true(workspace_task_read_test_function('fileTiles') !== '', 'fileTiles() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_function('fileTiles') . '
console.log(JSON.stringify({
	tiles: fileTiles({ files: [
		{ id: 1, name: "brief.pdf", size: 10, url: "/f/1" },
		{ id: 2, name: "banner.png", thumb: "/t/2", cover: true, picture: true, url: "/f/2" },
		{ id: 3, name: "README", url: "" },
		{ id: 4, name: "sketch.jpeg", thumb: "/t/4", picture: true, url: "/f/4" }
	] }),
	none: fileTiles({ files: null })
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(2, 1, 3, 4), array_map(function ($tile) { return $tile['id']; }, $result['tiles']), 'the cover first, then the task\'s order');
	pg_assert_same(array(true, false, false, false), array_map(function ($tile) { return $tile['cover']; }, $result['tiles']), 'only the cover\'s tile is marked');
	pg_assert_same(array('', 'PDF', '', ''), array_map(function ($tile) { return $tile['ext']; }, $result['tiles']), 'a picture shows itself; a file its extension; none without one');
	pg_assert_same(array('/t/2', '', '', '/t/4'), array_map(function ($tile) { return $tile['thumb']; }, $result['tiles']));
	pg_assert_same(array(), $result['none']);
}

// The foot's button (Board B lines 9 and 12): "Start work" filled on a task
// to do, "Mark done" on one in progress or waiting, none on a finished one
// or for who may not change the task.
function test_workspace_task_read_foot_step()
{
	pg_assert_true(workspace_task_read_test_function('footStep') !== '', 'footStep() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_function('footStep') . '
var one = function (status, editable) { return footStep({ status: status, open: (status !== "done") && (status !== "cancelled") }, editable); };
console.log(JSON.stringify([one("todo", true), one("doing", true), one("waiting", true), one("done", true), one("cancelled", true), one("todo", false)]));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('status' => 'doing', 'text' => 'start_work', 'icon' => 'bi-play-fill', 'look' => 'fill'), $result[0], 'a task to do: "Start work", filled');
	pg_assert_same(array('status' => 'done', 'text' => 'mark_done', 'icon' => 'bi-check2', 'look' => 'done'), $result[1], 'in progress: "Mark done", green subtle');
	pg_assert_same($result[1], $result[2], 'waiting: "Mark done" too');
	pg_assert_same(null, $result[3], 'a finished task has no button');
	pg_assert_same(null, $result[4], 'nor a cancelled one');
	pg_assert_same(null, $result[5], 'who may not change the task gets none');
}

// Notes (Board B line 8): the two newest, oldest of them first; "Show all n"
// shows every note.
function test_workspace_task_read_notes_shown()
{
	pg_assert_true(workspace_task_read_test_function('notesShown') !== '', 'notesShown() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_function('notesShown') . '
var ids = function (list) { return list.map(function (note) { return note.id; }); };
var notes = [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }];
console.log(JSON.stringify({ two: ids(notesShown(notes, false)), all: ids(notesShown(notes, true)), few: ids(notesShown([{ id: 9 }], false)), none: notesShown(null, false) }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(3, 4), $result['two'], 'the two newest, in the order they were written');
	pg_assert_same(array(1, 2, 3, 4), $result['all']);
	pg_assert_same(array(9), $result['few']);
	pg_assert_same(array(), $result['none']);
}

// The four quick dates over the month of "Starts" and "Due": today,
// tomorrow, the Monday of next week, and no date.
function test_workspace_task_read_quick_days()
{
	$iso = workspace_task_read_test_function('isoDay');
	$shift = workspace_task_read_test_function('shiftDay');
	$quick = workspace_task_read_test_function('quickDays');

	pg_assert_true($quick !== '', 'quickDays() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($iso . $shift . $quick . '
console.log(JSON.stringify({
	sat: quickDays("2026-12-12"),
	sun: quickDays("2026-12-13"),
	mon: quickDays("2026-12-14"),
	year: quickDays("2026-12-30"),
	leap: quickDays("2028-02-28")
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('today', 'tomorrow', 'next_week', 'none'), array_column($result['sat'], 'key'), 'four chips in the drawn order');
	pg_assert_same(array('2026-12-12', '2026-12-13', '2026-12-14', ''), array_column($result['sat'], 'iso'), 'a Saturday: next week starts on Monday the 14th');
	pg_assert_same('2026-12-14', $result['sun'][2]['iso'], 'a Sunday: next week is tomorrow\'s Monday');
	pg_assert_same('2026-12-21', $result['mon'][2]['iso'], 'a Monday: next week is seven days on');
	pg_assert_same(array('2026-12-30', '2026-12-31', '2027-01-04', ''), array_column($result['year'], 'iso'), 'crosses the year');
	pg_assert_same(array('2028-02-28', '2028-02-29', '2028-03-06', ''), array_column($result['leap'], 'iso'), 'counts a leap day');
}

// The quick dates stand over the month of "Starts" and "Due" alike: a
// press writes the day and saves once, as a day of the month does; "No
// date" empties the field.
function test_workspace_task_read_quick_days_save()
{
	$parts = workspace_task_read_test_dates();

	foreach (array('isoDay', 'shiftDay', 'quickDays', 'monthDays', 'localToday', 'dateName', 'dayText', 'clockText', 'pickDate') as $name) {
		$parts .= workspace_task_read_test_function($name);
	}

	pg_assert_true(strpos($parts, "'ws-tr-quick'") !== false, 'pickDate() draws the quick dates in their own row');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var saved = [];
function closePicker() {}
function saveValue(ctx, key, shown) { saved.push([key, shown]); }
function chips(box) { return all(box, function (node) { return /\bws-tr-quick-chip\b/.test(node.className); }); }
var start = new El("input"); var due = new El("input"); var remindTime = new El("input");
due.value = "2026-01-05";
var ctx = { h: h, drawer: { fields: { start: start, due: due, remind: { time: remindTime } } } };
var one = new El("div");
pickDate(ctx, one, "start");
var first = chips(one);
first[1].dispatchEvent(new Event("click"));
var two = new El("div");
pickDate(ctx, two, "due");
var second = chips(two);
second[3].dispatchEvent(new Event("click"));
console.log(JSON.stringify({
	words: first.map(function (node) { return node.textContent; }),
	start: start.value,
	tomorrow: shiftDay(localToday(), 1),
	due: due.value,
	saved: saved.map(function (item) { return item[0]; }),
	pressedBefore: second[3].getAttribute("aria-pressed")
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('today', 'tr_tomorrow', 'tr_next_week', 'mt_no_date'), $result['words'], 'the four chips, in the drawn order');
	pg_assert_same($result['tomorrow'], $result['start'], '"Tomorrow" writes tomorrow into Starts');
	pg_assert_same('', $result['due'], '"No date" empties Due');
	pg_assert_same(array('start', 'due'), $result['saved'], 'each press saves once');
	pg_assert_same('false', $result['pressedBefore'], '"No date" is not marked while the field holds a day');
}

// New task (Board E line 4): people (or the dashed "Responsible people"),
// "Due date" (dashed until a day is chosen), the column it starts in, then
// every value set from "Add", then "Add".
function test_workspace_task_read_new_chip_keys()
{
	$chips = workspace_task_read_test_function('newChipKeys');

	pg_assert_true($chips !== '', 'newChipKeys() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($chips . '
var blank = { assignees: [7], due_date: "", priority: "normal", start_date: "", estimate_minutes: 0, department_id: 0, refs: [] };
var full = { assignees: [7, 8], due_date: "2026-12-20", priority: "high", start_date: "2026-12-14", estimate_minutes: 90, department_id: 3, channel_id: 5, refs: ["<#product:4>"] };
console.log(JSON.stringify({
	blank: newChipKeys(blank, {}),
	full: newChipKeys(full, { repeat: true, remind: true }),
	nobody: newChipKeys({ assignees: [], priority: "low", estimate_minutes: 0, refs: [] }, {})
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('people', 'due-add', 'column', 'add'), $result['blank'], 'a new task: the maker, the dashed "Due date", the column and "Add"');
	pg_assert_same(array('people', 'due', 'column', 'priority', 'start', 'estimate', 'repeat', 'remind', 'department', 'refs', 'add'), $result['full'], 'a value chosen under "Add" becomes a chip in the page\'s order; the channel stays in the head');
	pg_assert_same(array('people-add', 'due-add', 'column', 'priority', 'add'), $result['nobody'], 'with nobody chosen the people chip is dashed; Low priority is a chip');
}

// New task's "Add" lists what today's "More" held and is not set yet.
function test_workspace_task_read_new_tiles()
{
	$tiles = workspace_task_read_test_function('newTiles');

	pg_assert_true($tiles !== '', 'newTiles() is in workspace_task_read.js');
	pg_assert_true(preg_match('/\n    var NEW_TILES = (\[.*?\n    \]);\n/s', workspace_task_read_test_source(), $match) === 1, 'NEW_TILES is in workspace_task_read.js');

	$result = workspace_task_read_test_node('var NEW_TILES = ' . ($match[1] ?? '[]') . ';' . $tiles . '
var all = { start: 1, remind: 1, repeat: 1, estimate: 1, priority: 1, department: 1, channel: 1, refs: 1 };
var blank = { assignees: [7], due_date: "", priority: "normal", start_date: "", estimate_minutes: 0, department_id: 0, channel_id: 0, refs: [] };
var full = { assignees: [7], due_date: "2026-12-20", priority: "urgent", start_date: "2026-12-14", estimate_minutes: 30, department_id: 3, channel_id: 5, refs: ["<#product:4>"] };
var keys = function (list) { return list.map(function (tile) { return tile.key; }); };
console.log(JSON.stringify({
	blank: keys(newTiles(blank, { offer: all })),
	full: keys(newTiles(full, { offer: all, repeat: true, remind: true })),
	noRepeat: keys(newTiles(blank, { offer: { start: 1, priority: 1, channel: 0 } }))
}));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('start', 'remind', 'repeat', 'estimate', 'priority', 'department', 'channel', 'refs'), $result['blank'], 'everything of today\'s "More": start, reminder, repeat, estimate, priority, department, "Post the card in", tagged records');
	pg_assert_same(array(), $result['full'], 'a value set is a chip, not a tile');
	pg_assert_same(array('start', 'priority'), $result['noRepeat'], 'a tile the form does not offer is left out');
}

// New task builds no "More" fold; Ctrl+Enter creates.
function test_workspace_task_read_new_form_shape()
{
	$form = workspace_task_read_test_function('newForm');

	pg_assert_true($form !== '', 'newForm() is in workspace_task_read.js');
	pg_assert_true(strpos($form, 'ws-tr-more') === false, 'the "More" fold is gone: its fields are tiles of "Add"');
	pg_assert_contains("event.key === 'Enter'", $form, 'Ctrl+Enter creates the task');
	pg_assert_contains('drawer.save(false)', $form, 'through the drawer\'s own save');
}

// Esc in the title of an opened task: with the title as stored it goes on to
// close the drawer; with the title being changed it gives the change up and
// stays in the page.
function test_workspace_task_read_title_esc_closes_unchanged()
{
	$parts = workspace_task_read_test_function('titlePart') . workspace_task_read_test_function('why');

	pg_assert_true(strpos($parts, 'function titlePart(') !== false, 'titlePart() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
El.prototype.blur = function () {};
function saveValue() {}
function press(area) {
	var event = { type: "keydown", key: "Escape", stopped: false, prevented: false,
		preventDefault: function () { this.prevented = true; }, stopPropagation: function () { this.stopped = true; } };
	area.dispatchEvent(event);
	return { stopped: event.stopped, prevented: event.prevented, value: area.value };
}
var ctx = { h: h, task: { title: "Stored" }, editable: true, state: {}, drawer: { fields: { title: {} } } };
titlePart(ctx);
var area = made.filter(function (node) { return node.tag === "textarea"; })[0];
var same = press(area);
area.value = "Stored and more";
var changed = press(area);
console.log(JSON.stringify({ same: same, changed: changed }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_false($result['same']['stopped'], 'Esc on the stored title reaches the drawer');
	pg_assert_false($result['same']['prevented'], 'and the drawer closes');
	pg_assert_true($result['changed']['stopped'], 'Esc on a title being changed stays in the page');
	pg_assert_same('Stored', $result['changed']['value'], 'and puts the stored title back');
}

// The due date emptied ("Clear", "No date"): its time is emptied with it, so
// the store keeps no due time without a date and a day chosen later does
// not bring the old time back.
function test_workspace_task_read_no_due_date_no_due_time()
{
	$parts = workspace_task_read_test_dates();

	foreach (array('isoDay', 'shiftDay', 'quickDays', 'monthDays', 'localToday', 'dateName', 'dayText', 'clockText', 'pickDate') as $name) {
		$parts .= workspace_task_read_test_function($name);
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var saved = [];
function closePicker() {}
function saveValue(ctx, key) { saved.push(key); }
var due = new El("input"); var start = new El("input"); var remindTime = new El("input");
due.value = "2026-01-05"; start.value = "2026-01-02"; remindTime.value = "14:00";
var ctx = { h: h, drawer: { fields: { due: due, start: start, remind: { time: remindTime } } } };
var box = new El("div");
pickDate(ctx, box, "start");
all(box, function (node) { return /\bws-tr-quick-chip\b/.test(node.className); })[3].dispatchEvent(new Event("click"));
var afterStart = remindTime.value;
box = new El("div");
pickDate(ctx, box, "due");
all(box, function (node) { return /\bws-tr-quick-chip\b/.test(node.className); })[3].dispatchEvent(new Event("click"));
console.log(JSON.stringify({ afterStart: afterStart, due: due.value, time: remindTime.value, saved: saved }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same('14:00', $result['afterStart'], 'Starts emptied leaves the due time alone');
	pg_assert_same('', $result['due'], '"No date" empties Due');
	pg_assert_same('', $result['time'], 'and the due time with it');
	pg_assert_same(array('start', 'due'), $result['saved'], 'each press saves once');
}

// "Use as cover" refused after another task was opened in the shared
// drawer: the refusal draws nothing over that task.
function test_workspace_task_read_refused_cover_draws_nothing_elsewhere()
{
	$parts = workspace_task_read_test_function('setCover') . workspace_task_read_test_function('stillShown');

	pg_assert_true(strpos($parts, 'function setCover(') !== false, 'setCover() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var drawn = [];
var window = { PGWsTaskCover: { choice: function () { return {}; } } };
function redraw(ctx, task) { drawn.push(task.id); }
h.api = function () { return Promise.reject(new Error("refused")); };
var drawer = { task: { id: 5 }, changed: function () {} };
var ctx = { h: h, task: { id: 5 }, drawer: drawer };
setCover(ctx, { id: 1 });
drawer.task = { id: 9 };
setTimeout(function () {
	var other = drawn.slice();
	drawn = [];
	var same = { h: h, task: { id: 7 }, drawer: { task: { id: 7 }, changed: function () {} } };
	setCover(same, { id: 1 });
	setTimeout(function () { console.log(JSON.stringify({ other: other, same: drawn })); }, 0);
}, 0);');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(), $result['other'], 'a refusal answered after another task was opened draws nothing');
	pg_assert_same(array(7), $result['same'], 'on the task still shown it draws the page with the sentence');
}

// The day a date already holds pressed again (a day of the month, a quick
// date, "No date" on an empty one): the picker closes and nothing is sent,
// as a menu row of the value shown does; a time changed with it still saves.
function test_workspace_task_read_same_day_saves_nothing()
{
	$parts = workspace_task_read_test_dates();

	foreach (array('isoDay', 'shiftDay', 'quickDays', 'monthDays', 'localToday', 'dateName', 'dayText', 'clockText', 'pickDate') as $name) {
		$parts .= workspace_task_read_test_function($name);
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var saved = []; var closed = 0;
function closePicker() { closed++; }
function saveValue(ctx, key) { saved.push(key); }
function quick(box) { return all(box, function (node) { return /\bws-tr-quick-chip\b/.test(node.className); }); }
var start = new El("input"); var due = new El("input"); var remindTime = new El("input");
var ctx = { h: h, drawer: { fields: { start: start, due: due, remind: { time: remindTime } } } };
var box = new El("div");
pickDate(ctx, box, "start");
quick(box)[3].dispatchEvent(new Event("click"));
var emptyAgain = { saved: saved.length, closed: closed };
due.value = localToday();
box = new El("div");
pickDate(ctx, box, "due");
quick(box)[0].dispatchEvent(new Event("click"));
var sameDay = { saved: saved.length, closed: closed };
box = new El("div");
made = [];
pickDate(ctx, box, "due");
var time = made.filter(function (node) { return /ws-tr-time\b/.test(node.className) && node.tag === "input"; })[0];
time.value = "09:15";
quick(box)[0].dispatchEvent(new Event("click"));
console.log(JSON.stringify({ emptyAgain: emptyAgain, sameDay: sameDay, withTime: saved, form: remindTime.value }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('saved' => 0, 'closed' => 1), $result['emptyAgain'], '"No date" on an empty date closes and saves nothing');
	pg_assert_same(array('saved' => 0, 'closed' => 2), $result['sameDay'], 'the day the date holds closes and saves nothing');
	pg_assert_same(array('due'), $result['withTime'], 'the same day with a time changed saves');
	pg_assert_same('09:15', $result['form'], 'and writes the time');
}

// The reminder box opens on its number, not on the due time, whose time
// picker would open over the box; the repeat box on how it repeats.
function test_workspace_task_read_box_opens_on_its_choice()
{
	$part = workspace_task_read_test_function('pickBox');

	pg_assert_true($part !== '', 'pickBox() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $part . '
function closePicker() {}
function redraw() {}
function saveValue() {}
function hosted(key) {
	var home = new El("div");
	var part = new El("div");
	var select = new El("select"); var number = new El("input"); var time = new El("input");
	part.querySelector = function (selector) {
		return (selector === "select") ? select : ((selector.indexOf("number") !== -1) ? number : null);
	};
	home.appendChild(part);
	pickBox({ h: h }, new El("div"), {}, key, part);
	return { select: select.getAttribute("data-ws-tr-first"), number: number.getAttribute("data-ws-tr-first"), time: time.getAttribute("data-ws-tr-first") };
}
console.log(JSON.stringify({ repeat: hosted("repeat"), remind: hosted("remind") }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same('', $result['repeat']['select'], 'the repeat box opens on how it repeats');
	pg_assert_same('', $result['remind']['number'], 'the reminder box opens on its number');
	pg_assert_same(null, $result['remind']['time'], 'not on the due time');
}

// A file on its way while the page is closed, another task is opened or
// words are being written: it is posted in the channel already, so it is
// tagged on its task all the same; the page is drawn again only when it
// still shows the task and nobody writes on it.
function test_workspace_task_read_upload_ends_elsewhere()
{
	$parts = workspace_task_read_test_function('uploadFile') . workspace_task_read_test_function('stillShown') . workspace_task_read_test_function('writing') . workspace_task_read_test_function('lateFile') . workspace_task_read_test_function('withLateFiles');

	pg_assert_true(strpos($parts, 'function uploadFile(') !== false, 'uploadFile() is in workspace_task_read.js');

	$result = workspace_task_read_test_node('
var tagged = [], drawn = [], toasts = [], changed = 0;
var window = { PGWsTaskCover: { tag: function (h, id, ids) { tagged.push([id, ids]); return Promise.resolve(true); } } };
function refresh(ctx) { drawn.push(ctx.task.id); ctx.drawer.changed(); }
function redraw(ctx) { drawn.push(ctx.task.id); }
var h = {
	t: function (key, a) { return key + (a !== undefined ? "(" + a + ")" : ""); }, boot: function () { return {}; }, toast: function (text) { toasts.push(text); }, fail: function () {},
	uploadCard: function () { return { remove: function () {}, progress: function () {} }; },
	apiUpload: function () { return { done: Promise.resolve({ file_id: 11 }) }; }
};
function run(id, shown, writes) {
	var drawer = { task: shown ? { id: shown } : null, refs: [], node: { querySelector: function () { return writes ? {} : null; } }, changed: function () { changed++; } };
	uploadFile({ h: h, task: { id: id, number: "T-" + id, channel: { id: 1 } }, drawer: drawer }, { name: "a.pdf", size: 1 });
	return drawer;
}
' . $parts . '
run(5, 5, false); run(6, 9, false); run(7, 0, false);
var kept = run(8, 8, true);
setTimeout(function () { console.log(JSON.stringify({ tagged: tagged, drawn: drawn, toasts: toasts, changed: changed, refs: kept.refs.map(function (ref) { return ref.token; }),
	saved: withLateFiles("My words", kept.lateFiles), there: withLateFiles("A <#file:11>", kept.lateFiles), held: kept.task.description })); }, 20);');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(array(5, array(11)), array(6, array(11)), array(7, array(11)), array(8, array(11))), $result['tagged'], 'every file sent is tagged on its task');
	pg_assert_same(array(5), $result['drawn'], 'only the page still showing its task is drawn again');
	pg_assert_same(array('cv_file_added(T-6)', 'cv_file_added(T-7)', 'cv_file_added(T-8)'), $result['toasts'], 'elsewhere, and while something is written, a toast says it');
	pg_assert_same(4, $result['changed'], 'the lists behind follow');
	pg_assert_same(array('<#file:11>'), $result['refs'], 'the form\'s records hold the file');
	pg_assert_same(array("My words\n<#file:11>", 'A <#file:11>', '<#file:11>'), array($result['saved'], $result['there'], $result['held']), 'the words saved next carry its tag once, and so does the task Cancel goes back to');
}

// "Add a file" on a task takes several files at once and sends them one after
// another; one that fails leaves the others going.
function test_workspace_task_read_adds_several_files()
{
	$result = workspace_task_read_test_node(workspace_task_read_test_function('chooseFile') . workspace_task_read_test_function('uploadFile') . workspace_task_read_test_function('stillShown') . workspace_task_read_test_function('writing') . '
var said = [], sent = [], waiting = [], input = null, refreshed = 0;
var window = { PGWsTaskCover: { tag: function (h, id, ids) { said.push("tag " + id + ":" + ids[0]); return Promise.resolve(true); } } };
function refresh() { refreshed++; }
function redraw() {}
function lateFile() {}
var h = {
	el: function () { input = { listeners: {}, files: [], addEventListener: function (name, then) { this.listeners[name] = then; }, remove: function () {}, click: function () {} }; return input; },
	t: function (key) { return key; },
	boot: function () { return { upload: { max: 1048576 } }; },
	toast: function (text) { said.push(text); },
	fail: function (error) { said.push(error.message); },
	uploadCard: function () { return { progress: function () {}, remove: function () {} }; },
	apiUpload: function (action, fields, file) {
		var out = {};
		out.done = new Promise(function (resolve, reject) { waiting.push({ resolve: resolve, reject: reject }); });
		sent.push(file.name);
		return out;
	}
};
var drawer = { task: { id: 7 }, node: { querySelector: function () { return null; } }, changed: function () {} };
var tick = function () { return new Promise(function (done) { setTimeout(done, 5); }); };
chooseFile({ h: h, task: { id: 7, number: "T-7", channel: { id: 1 } }, drawer: drawer, body: { appendChild: function () {} } });
input.files = [{ name: "a.jpg", size: 1 }, { name: "big.jpg", size: 9999999 }, { name: "b.jpg", size: 1 }, { name: "c.jpg", size: 1 }];
input.listeners.change();
tick().then(function () {
	said.push("on its way " + sent.length);
	waiting[0].resolve({ file_id: 11 });
	return tick();
}).then(function () {
	waiting[1] && waiting[1].reject(new Error("b lost"));
	return tick();
}).then(function () {
	waiting[2] && waiting[2].resolve({ file_id: 13 });
	return tick();
}).then(function () {
	console.log(JSON.stringify({ multiple: input.multiple === true, sent: sent, tags: said.filter(function (x) { return x.indexOf("tag ") === 0; }), lost: said.indexOf("b.jpg: b lost") !== -1, first: said.indexOf("on its way 1") !== -1, big: said.some(function (x) { return x.indexOf("big.jpg") === 0; }) }));
});
');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(true, $result['multiple'], 'the chooser takes several files');
	pg_assert_same(array('a.jpg', 'b.jpg', 'c.jpg'), $result['sent'], 'every file picked is sent, the one too large left out');
	pg_assert_same(true, $result['first'], 'one is on its way at a time');
	pg_assert_same(true, $result['big'], 'the one too large is named');
	pg_assert_same(true, $result['lost'], 'a failed one is named');
	pg_assert_same(array('tag 7:11', 'tag 7:13'), $result['tags'], 'the others are put on the task');
}

// A file's tag taken out of the description takes the file off "Files": the
// form's own list of records held it, and a file has no other way off.
function test_workspace_task_read_description_lets_a_file_go()
{
	$parts = workspace_task_read_test_function('filesOut');

	pg_assert_true($parts !== '', 'filesOut() is in workspace_task_read.js');

	$result = workspace_task_read_test_node($parts . '
var old = "Text <#file:1> <#file:12> <#order:3>";
console.log(JSON.stringify([filesOut(old, "Text <#file:12>"), filesOut(old, old), filesOut("", "<#file:1>"), filesOut(old, "")]));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(array(1), array(), array(), array(1, 12)), $result, 'the files taken out, records of another kind never');
	pg_assert_true(strpos(workspace_task_read_test_function('saveValue'), 'data.files_out = filesOut(task.description, data.description)') !== false, 'the page names them with the save');
}

// Words the task did not take: refused by the store, stopped by a leave, "No"
// to "Save it anyway?" or a request that never arrived. The page is drawn
// again with the writing box carried over, its caret and late files with it,
// and the reason; "Cancel" drops the box, another value refused keeps it.
function test_workspace_task_read_words_not_saved_stay()
{
	$parts = '';

	foreach (array('filesCame', 'wordsKept', 'redraw', 'notSaved', 'clashText', 'refusalText', 'filesOut', 'withLateFiles', 'busy', 'stillShown', 'saveValue') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var next = null; var saves = 0; var asked = [];
function closePicker() {}
h.warningList = function (check) { return check; };
function flush() { return new Promise(function (resolve) { setTimeout(resolve, 5); }); }
function run(key, answer, yes, typedTitle) {
	var words = new El("div"); var box = new El("div"); var input = new El("div");
	var note = new El("div"); var area = new El("textarea");
	var body = new El("div"); var node = new El("div"); var drawn = null;
	input.closest = function () { return box; };
	input.contains = function (one) { return one === words; };
	input.scrollTop = 12;
	area.value = typedTitle || "T";
	area.wsTrSent = typedTitle || "";
	body.querySelector = function (selector) {
		return (selector === "textarea.ws-tr-title") ? area : ((selector === ".ws-tr-desc.is-writing") ? new El("section") : null);
	};
	node.querySelector = function (selector) { return (selector === ".drawer-footer .ws-tr-note-write") ? note : null; };
	h.ask = function (text) { asked.push(text); return Promise.resolve(yes); };
	h.api = function () { return (answer instanceof Error) ? Promise.reject(answer) : Promise.resolve(answer); };
	var task = { id: 5, title: "T", description: "Old" };
	var drawer = { task: task, node: node, lateFiles: ["<#file:3>"], values: function () { return { title: area.value, description: "New" }; },
		fields: { description: { input: input, rich: { savedRange: { startContainer: words, startOffset: 4, endContainer: words, endOffset: 6 } } } },
		render: function (shown) { drawn = { task: shown === task, state: next }; }, changed: function () {} };
	var ctx = { h: h, task: task, body: body, drawer: drawer, reopen: "people" };
	saveValue(ctx, key);
	return flush().then(function () {
		var state = drawn.state;
		var kept = state.kept;
		return { task: drawn.task, why: state.why, focus: state.focus, box: kept.box === box, late: kept.late, scroll: kept.scroll, note: kept.note === note,
			caret: kept.caret && [kept.caret[0] === words, kept.caret[1], kept.caret[2] === words, kept.caret[3]], title: kept.title, sent: kept.sent, reopen: ctx.reopen };
	});
}
var clash = function (hard) { return { needs_confirm: true, check: { hard: hard, may_override: false, items: [{ message: "Ayse is away." }, { message: "Two tasks that day." }] } }; };
var out = {};
run("description", new Error("Not in the team.")).then(function (got) { out.refused = got; return run("description", clash(true), true); })
.then(function (got) { out.leave = got; return run("description", clash(false), false); })
.then(function (got) { out.no = got; return run("description", new TypeError("Failed to fetch")); })
.then(function (got) { out.network = got; return run("priority", new Error("Not in the team.")); })
.then(function (got) { out.priority = got; return run("priority", clash(false), false); })
.then(function (got) { out.priorityNo = got; return run("title", new Error("Not in the team."), false, "New title"); })
.then(function (got) { out.title = got; return run("title", new Error("x"), false, " "); })
.then(function (got) { out.asked = asked; console.log(JSON.stringify(out)); });');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	$reasons = array('refused' => 'Not in the team.', 'leave' => 'Ayse is away. Two tasks that day.', 'no' => 'Ayse is away. Two tasks that day.', 'network' => 'error_generic');

	foreach ($reasons as $case => $text) {
		pg_assert_true($result[$case]['box'], $case . ': the box stays with its words');
		pg_assert_same(array(true, 4, true, 6), $result[$case]['caret'], $case . ': the caret is known');
		pg_assert_same(12, $result[$case]['scroll'], $case . ': so is the box\'s scroll');
		pg_assert_same(array('<#file:3>'), $result[$case]['late'], $case . ': a file that came in meanwhile still goes with the next save');
		pg_assert_same(array('key' => 'description', 'text' => $text), $result[$case]['why'], $case . ': the reason is said');
		pg_assert_same('description', $result[$case]['focus'], $case . ': the focus goes back to the words');
		pg_assert_true($result[$case]['task'], $case . ': the form is the stored task\'s again');
		pg_assert_true($result[$case]['note'], $case . ': a note begun stays');
		pg_assert_same('', $result[$case]['reopen'], $case . ': the next save opens no picker');
	}

	pg_assert_same(array('leave_blocks', 'save_despite', 'save_despite'), $result['asked'], 'the questions are asked as before');
	pg_assert_true($result['priority']['box'], 'another value refused keeps the description being written');
	pg_assert_same('priority', $result['priority']['why']['key'], 'its reason under the chips');
	pg_assert_same(null, $result['priorityNo']['why'], 'a value given up at the question goes back without a line');
	pg_assert_same(array('New title', 'New title'), array($result['title']['title'], $result['title']['sent']), 'a title refused stays as typed');
}

// What saves on its own (a label, the cover, a task field, a note) draws the
// page again with the description's open box carried over; a file tagged in
// the store meanwhile goes with the words. Only the box's own save and its
// "Cancel" leave it behind.
function test_workspace_task_read_words_stay_over_another_save()
{
	$parts = '';

	foreach (array('filesCame', 'filesOut', 'withLateFiles', 'wordsKept', 'redraw', 'notSaved', 'clashText', 'refusalText', 'busy', 'stillShown', 'saveValue') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var next = null; var saves = 0;
function closePicker() {}
function makeCtx(late, focused) {
	var box = new El("div"); var input = new El("div"); var body = new El("div"); var node = new El("div");
	input.closest = function () { return box; };
	input.contains = function (one) { return one === input; };
	document.activeElement = focused ? input : null;
	global.window = { getSelection: function () { return { rangeCount: 1, getRangeAt: function () { return { startContainer: input, startOffset: 2, endContainer: input, endOffset: 2 }; } }; } };
	body.querySelector = function (selector) { return (selector === ".ws-tr-desc.is-writing") ? new El("section") : null; };
	var task = { id: 5, title: "T", description: "Old <#file:1>" };
	return { h: h, task: task, body: body, reopen: "", box: box, drawer: { task: task, node: node, lateFiles: late,
		values: function () { return { title: "T", description: "New" }; }, fields: { description: { input: input } }, render: function () {}, changed: function () {} } };
}
var out = {};
var stored = { id: 5, title: "T", description: "Old <#file:1>\n<#file:7>\n<#order:2>\n<#file:3>" };
var ctx = makeCtx(["<#file:3>"], false);
redraw(ctx, stored, { saved: true, focus: "labels", reopen: "labels" });
out.other = { box: next.kept.box === ctx.box, late: next.kept.late, focused: !!next.kept.focused };
ctx = makeCtx([], true);
redraw(ctx, stored, { focus: "cover" });
out.typing = !!next.kept.focused; out.caret = next.kept.caret && next.kept.caret[1];
ctx = makeCtx([], false);
redraw(ctx, ctx.task, { focus: "description", writing: false });
out.cancel = next.kept.box;
ctx = makeCtx([], false);
h.api = function (action) { return Promise.resolve((action === "ws_task_get") ? { task: stored } : {}); };
saveValue(ctx, "description");
setTimeout(function () { out.saved = next.kept.box; console.log(JSON.stringify(out)); }, 20);');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_true($result['other']['box'], 'a label saved keeps the description being written');
	pg_assert_same(array('<#file:3>', '<#file:7>'), $result['other']['late'], 'the files tagged in the store meanwhile go with the next save, each once');
	pg_assert_false($result['other']['focused'], 'the picker keeps the focus when the words had it not');
	pg_assert_true($result['typing'], 'a box typed in when the answer comes keeps the focus');
	pg_assert_same(2, $result['caret'], 'at the caret it has now');
	pg_assert_same(null, $result['cancel'], '"Cancel" leaves the box behind');
	pg_assert_same(null, $result['saved'], 'so does the save of the words');
}

// A new status (the pill, "Start work", "Mark done", the "⋯" menu) reads the
// task again and draws the same page over it, so the words being written
// stay; the drawer is not opened anew, which would drop the box.
function test_workspace_task_read_words_stay_over_a_new_status()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$set_status = preg_match('/\n        setStatus: (function \(status, outcome, stage\) \{\n.*?\n        \})\n/s', $source, $match) ? $match[1] : '';
	$parts = '';

	pg_assert_true($set_status !== '', 'setStatus() of the drawer is in workspace.js');

	foreach (array('stillShown', 'refresh', 'again') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var drawn = [], opened = [], listed = [], toasts = [], failed = [];
var answers = {};
function api(action, data) { return (action === "ws_task_get") ? (answers.get || Promise.resolve({ task: { id: data.task_id, status: "done" } })) : Promise.resolve({}); }
function toast(text) { toasts.push(text); }
function fail(error) { failed.push(error.message); }
function t(key) { return key; }
function redraw(ctx, task, state) { drawn.push([task.id, task.status, state.focus, state.writing !== false]); }
h.api = api; h.fail = fail;
global.window = { PGWsTaskRead: { again: again } };
var setStatus = ' . $set_status . ';
function run(meanwhile, get) {
	drawn = []; opened = []; listed = []; toasts = []; failed = [];
	answers.get = get;
	var task = { id: 5, status: "todo" };
	var drawer = { task: task, setStatus: setStatus, open: function (id) { opened.push(id); }, onSaved: function (id) { listed.push(id); }, changed: function () { this.onSaved(this.task.id); } };
	drawer.page = { h: h, task: task, drawer: drawer };
	drawer.setStatus("done");
	if (meanwhile) { drawer.task = meanwhile.task; }
	return new Promise(function (resolve) { setTimeout(function () { resolve({ drawn: drawn, opened: opened, listed: listed, toasts: toasts, failed: failed }); }, 5); });
}
var out = {};
run(null).then(function (got) { out.same = got; return run({ task: { id: 8 } }); }).then(function (got) { out.other = got; return run({ task: null }); })
	.then(function (got) { out.none = got; return run(null, Promise.reject(new Error("No line."))); })
	.then(function (got) { out.unread = got; console.log(JSON.stringify(out)); });');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(array(5, 'done', 'status', true)), $result['same']['drawn'], 'the page is drawn again with the box carried over');
	pg_assert_same(array(), $result['same']['opened'], 'the drawer is not opened anew');
	pg_assert_same(array(5), $result['same']['listed'], 'the list behind it is told once');
	pg_assert_same(array('task_saved'), $result['same']['toasts'], 'and the change is said');
	pg_assert_same(array(), $result['other']['drawn'], 'another task opened meanwhile is not drawn over');
	pg_assert_same(array(5), $result['other']['listed'], 'the list is told of the task that changed');
	pg_assert_same(array(array(), array(5)), array($result['none']['drawn'], $result['none']['listed']), 'so it is with New task opened meanwhile');
	pg_assert_same(array('No line.'), $result['unread']['failed'], 'a task that could not be read again is said');
	$head = workspace_task_read_test_function('head');

	pg_assert_contains("again(ctx.drawer, task.id, 'more')", $head, 'the "⋯" menu draws the page again the same way');
	pg_assert_contains('ctx.drawer.open(task.id, null, list);', $head, 'after "Duplicate" the task opens with the list it had, not with this function itself');
}

// "Save" and "Cancel" of a box carried over a drawing work on the page drawn
// last, not on the one the box was opened on: that one's task is older.
function test_workspace_task_read_carried_box_works_on_the_page_shown()
{
	$parts = workspace_task_read_test_function('editDescription');

	pg_assert_true($parts !== '', 'editDescription() is in workspace_task_read.js');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var saved = [], drawn = [];
function saveValue(ctx, key) { saved.push([ctx.task.labels, key]); }
function redraw(ctx, task, state) { drawn.push([task.labels, state.writing]); }
function refresh() {}
function showWriting() {}
var box = new El("div"); var input = new El("div"); box.appendChild(new El("div"));
input.closest = function () { return box; }; input.focus = function () {};
var drawer = { fields: { description: { input: input, dirty: function () { return false; } } }, lateFiles: [] };
var first = { h: h, task: { labels: 0 }, drawer: drawer };
drawer.page = first;
editDescription(first, new El("section"), null);
drawer.page = { h: h, task: { labels: 1 }, drawer: drawer };
made.filter(function (node) { return node.tag === "button"; }).forEach(function (node) { node.dispatchEvent({ type: "click" }); });
box.dispatchEvent({ type: "keydown", key: "Enter", ctrlKey: true, preventDefault: function () {} });
console.log(JSON.stringify({ saved: saved, drawn: drawn }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(array(1, 'description'), array(1, 'description')), $result['saved'], '"Save" and Ctrl+Enter save over the task as the page shows it');
	pg_assert_same(array(array(1, false)), $result['drawn'], '"Cancel" goes back to it, without the box');
}

// The drawing puts the carried box where the form's new one would stand and
// gives its field back to the form, so the next save sends the words.
function test_workspace_task_read_carried_box_is_put_back()
{
	$parts = '';

	foreach (array('why', 'showWriting', 'writeOn', 'caretBack') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . '
El.prototype.remove = function () { var at = this.parentNode.children.indexOf(this); this.parentNode.children.splice(at, 1); };
El.prototype.removeAttribute = function (key) { delete this.attrs[key]; };
El.prototype.focus = function () { focused = this; };
var focused = null; var selected = null;
global.window = { getSelection: function () { return { setBaseAndExtent: function (a, b, c, d) { selected = [b, d]; } }; } };
' . $parts . '
var part = new El("section"); var heading = new El("div"); var edit = new El("button"); var text = new El("div");
part.appendChild(heading); heading.appendChild(edit); part.appendChild(text);
part.querySelector = function () { return edit; };
var input = new El("div"); var box = new El("div");
var field = { input: input, rich: { savedRange: null } };
global.document.createRange = function () { return { setStart: function (node, at) { this.from = [node === text, at]; }, setEnd: function (node, at) { this.to = [node === text, at]; } }; };
var kept = { field: field, box: box, late: ["<#file:3>"], scroll: 12, caret: [text, 4, text, 6] };
var ctx = { h: h, state: { why: { key: "description", text: "Not in the team." } }, drawer: { fields: {}, lateFiles: [] } };
writeOn(ctx, part, kept);
caretBack(kept);
console.log(JSON.stringify({ parts: part.children.map(function (one) { return one === heading ? "heading" : (one === box ? "box" : one.className); }), edit: heading.children.length,
	field: ctx.drawer.fields.description === field, late: ctx.drawer.lateFiles, described: !!input.getAttribute("aria-describedby"), focused: focused === input, selected: selected, scroll: input.scrollTop, place: [field.rich.savedRange.from, field.rich.savedRange.to] }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(array(true, 4), array(true, 6)), $result['place'], 'a tool of the box writes where the caret was');
	pg_assert_same(array('heading', 'box', 'ws-tr-why'), $result['parts'], 'the box in the text\'s place, the reason under it');
	pg_assert_same(0, $result['edit'], '"Edit" is gone while the box is open');
	pg_assert_true($result['field'], 'the form reads the words from the carried box');
	pg_assert_same(array('<#file:3>'), $result['late'], 'the late files with it');
	pg_assert_true($result['described'], 'the box names its reason');
	pg_assert_true($result['focused'], 'the focus is in the box');
	pg_assert_same(array(4, 6), $result['selected'], 'at the caret it had');
	pg_assert_same(12, $result['scroll'], 'scrolled as it was');
}

// A refused title stays in its box; leaving it does not send it again, Enter
// does.
function test_workspace_task_read_refused_title_waits_for_enter()
{
	$parts = workspace_task_read_test_function('titlePart') . workspace_task_read_test_function('why');

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var saved = [];
function saveValue(ctx, key) { saved.push(ctx.drawer.fields.title.value); }
function draw(kept) {
	made = [];
	titlePart({ h: h, task: { title: "T" }, editable: true, state: { kept: kept }, drawer: { fields: { title: {} } } });
	return made.filter(function (node) { return node.tag === "textarea"; })[0];
}
function press(area, key) { area.dispatchEvent({ type: "keydown", key: key, preventDefault: function () {}, stopPropagation: function () {} }); }
var area = draw({ title: "New", sent: "New" });
var shown = area.value;
area.dispatchEvent({ type: "blur" });
var left = saved.length;
press(area, "Enter");
var entered = saved.slice();
saved = [];
draw({ title: "New", sent: "" }).dispatchEvent({ type: "blur" });
console.log(JSON.stringify({ shown: shown, left: left, entered: entered, unsent: saved, stored: draw(undefined).value }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same('New', $result['shown'], 'the typed title is shown');
	pg_assert_same(0, $result['left'], 'leaving a refused title does not send it again');
	pg_assert_same(array('New'), $result['entered'], 'Enter does');
	pg_assert_same(array('New'), $result['unsent'], 'one never sent is saved as the box is left');
	pg_assert_same('T', $result['stored'], 'with nothing carried the stored title is shown');
}

// The estimate is typed in a text box: a number box drops a comma or a
// point the browser's language does not use, and "2,5" was saved as 25.
function test_workspace_task_read_estimate_reads_a_comma()
{
	$parts = '';

	foreach (array('typedHours', 'pickEstimate') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
El.prototype.removeAttribute = function (key) { delete this.attrs[key]; };
El.prototype.focus = function () { this.focused = true; };
var closed = 0; var saved = [];
function closePicker() { closed++; }
function saveValue(ctx, key, shown) { saved.push([key, shown]); }
function type(text) {
	made = []; closed = 0; saved = [];
	var field = new El("input"); field.value = "1.5";
	var box = new El("div");
	pickEstimate({ h: h, drawer: { fields: { estimate: field } } }, box);
	var input = made.filter(function (node) { return node.tag === "input"; })[0];
	var opened = input.value;
	input.value = text;
	made.filter(function (node) { return node.tag === "button"; })[0].dispatchEvent(new Event("click"));
	return { type: input.type, mode: input.inputMode, opened: opened, field: field.value, saved: saved, closed: closed,
		invalid: input.getAttribute("aria-invalid"), focused: !!input.focused };
}
var out = {};
["2,5", "2.5", " 3 ", ",5", "", "abc", "1,2,3", "-2"].forEach(function (text) { out["t:" + text] = type(text); });
console.log(JSON.stringify(out));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same('text', $result['t:2,5']['type'], 'a text box');
	pg_assert_same('decimal', $result['t:2,5']['mode'], 'with the decimal keyboard');
	pg_assert_same('1.5', $result['t:2,5']['opened'], 'it opens on the stored hours');

	foreach (array('2,5' => '2.5', '2.5' => '2.5', ' 3 ' => '3', ',5' => '0.5', '' => '') as $typed => $hours) {
		$row = $result['t:' . $typed];
		pg_assert_same($hours, $row['field'], '"' . $typed . '" is written as ' . $hours);
		pg_assert_same(array(array('estimate', $hours)), $row['saved'], '"' . $typed . '" is saved once');
	}

	foreach (array('abc', '1,2,3', '-2') as $typed) {
		$row = $result['t:' . $typed];
		pg_assert_same('1.5', $row['field'], '"' . $typed . '" is not written');
		pg_assert_same(array(), $row['saved'], '"' . $typed . '" is not saved');
		pg_assert_same(0, $row['closed'], 'the picker stays open');
		pg_assert_same('true', $row['invalid'], 'the box is marked');
		pg_assert_true($row['focused'], 'and focused');
	}
}

// A canvas's picture drawn while the drawer is open: the page is read again
// once, when a file that was blank is blank no more.
function test_workspace_task_read_follows_a_picture_drawn_later()
{
	$blank = workspace_task_read_test_function('blankFiles');
	$drawn = workspace_task_read_test_function('drawnSince');

	pg_assert_true(($blank !== '') && ($drawn !== ''), 'blankFiles() and drawnSince() are in workspace_task_read.js');
	pg_assert_contains('watchDrawn(ctx, drawer.delegatePart.node)', workspace_task_read_test_source(), 'the assistant part is watched');

	$result = workspace_task_read_test_node($blank . $drawn . '
var one = { runs: [{ made: { designs: [{ file_id: 7, pending: true }, { file_id: 8, pending: false }], pictures: [{ file_id: "9", pending: true }] } }, { made: null }] };
var two = { runs: [{ made: { designs: [{ file_id: 7, pending: false }, { file_id: 8, pending: false }], pictures: [{ file_id: "9", pending: true }] } }, { made: null }] };
console.log(JSON.stringify({ one: blankFiles(one), two: blankFiles(two), none: blankFiles(null),
	drawn: drawnSince(blankFiles(one), blankFiles(two)), same: drawnSince(blankFiles(two), blankFiles(two)), fresh: drawnSince(blankFiles(null), blankFiles(one)) }));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array(7, 9), $result['one'], 'the files still blank');
	pg_assert_same(array(9), $result['two'], 'one drawn');
	pg_assert_same(array(), $result['none'], 'a task no assistant worked on');
	pg_assert_true($result['drawn'], 'a file drawn since');
	pg_assert_false($result['same'], 'nothing drawn: nothing read');
	pg_assert_false($result['fresh'], 'a new blank file is no drawing');
}

// Time, a dependency or an approval added or taken away draws its own part
// alone: the figure beside the part's heading follows it.
function test_workspace_task_read_heading_figures_follow_their_parts()
{
	$parts = '';

	foreach (array('partFigure', 'section', 'figures') as $name) {
		$part = workspace_task_read_test_function($name);
		pg_assert_true($part !== '', $name . '() is in workspace_task_read.js');
		$parts .= $part;
	}

	$result = workspace_task_read_test_node(workspace_task_read_test_dom() . $parts . '
var opened = { keys: {} };
var task = { time_label: "1h", time: { total_label: "1h" }, blocked_by: [], approvals: { items: [] }, files: [1, 2] };
var ctx = { h: h, task: task, held: {}, heads: {} };
var said = [];
var read = function () {
	return ["time", "links", "approval", "files"].map(function (key) {
		var count = all(sections[key], function (node) { return node.className === "ws-tr-part-count"; })[0];
		return (count && !count.hidden) ? count.textContent : "";
	}).join(",");
};
var sections = {};
["time", "links", "approval", "files"].forEach(function (key) { sections[key] = section(ctx, key, key, partFigure(task, key), new El("div")); });
said.push(read());
task.time = { total_label: "1h 30m" };
task.blocked_by = [{ id: 3 }];
task.approvals = { items: [1, 2] };
figures(ctx);
said.push(read());
task.time = { total_label: "" };
task.blocked_by = [];
figures(ctx);
said.push(read());
console.log(JSON.stringify(said));');

	if ($result === null) {
		pg_assert_false(workspace_task_read_test_has_node(), 'the Node script ran');
		return;
	}

	pg_assert_same(array('1h,,,2', '1h 30m,1,2,2', ',,2,2'), $result, 'each figure is of what its part holds now');

	$workspace = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('drawer.figuresChanged = function () { figures(ctx); };', workspace_task_read_test_source(), 'the page gives the drawer its figures');
	pg_assert_contains('self.figuresChanged = null;', $workspace, 'another task drawn drops them');
	pg_assert_contains("PGWsTaskTime.drawer(task, partHelpers(), partChanged)", $workspace, 'time tells the page');
	pg_assert_contains("PGWsTaskLinks.drawer(task, partHelpers(), partChanged)", $workspace, 'a dependency too');
	pg_assert_contains("PGWsTaskApproval.drawer(task, partHelpers(), figuresDrawn)", $workspace, 'an approval too');
}
