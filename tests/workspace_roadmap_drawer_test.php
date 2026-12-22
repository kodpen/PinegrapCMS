<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the roadmap in the plan drawer of My calendar
 * (assets/js/workspace_my_calendar_roadmap.js), run in Node on a small
 * stand-in for the page: what a save sends while the steps are still being
 * read, a button pressed twice, and what the list keeps.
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

/**
 * Runs a scenario on the roadmap script and gives what it printed.
 *
 * The scenario has: open(plan, hooks) => the section; calls (the requests
 * made: action, data, answer(), refuse()); find(node, class) => nodes;
 * settle() => a promise once every waiting then() has run; out (printed).
 *
 * @param string $scenario the body of an async function
 * @return array|null null when Node is not here
 */
function workspace_roadmap_drawer_run($scenario)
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

	$page = <<<'JS'
function El(tag, cls, text) {
	var self = this;
	self.tag = tag; self.children = []; self.on = {}; self.attrs = {}; self.style = {}; self.value = ''; self.textContent = text || ''; self.parentNode = null;
	self.names = String(cls || '').split(' ').filter(Boolean);
	self.classList = {
		add: function (n) { if (self.names.indexOf(n) < 0) { self.names.push(n); } },
		remove: function (n) { self.names = self.names.filter(function (o) { return o !== n; }); },
		contains: function (n) { return self.names.indexOf(n) >= 0; },
		toggle: function (n, on) { if (on === undefined ? self.names.indexOf(n) < 0 : on) { self.classList.add(n); } else { self.classList.remove(n); } }
	};
}
El.prototype = {
	appendChild: function (c) { c.parentNode = this; this.children.push(c); return c; },
	setAttribute: function (k, v) { this.attrs[k] = v; },
	addEventListener: function (k, f) { (this.on[k] = this.on[k] || []).push(f); },
	fire: function (k) { if (!this.disabled) { (this.on[k] || []).forEach(function (f) { f({}); }); } },
	focus: function () { document.activeElement = this; },
	querySelectorAll: function (s) { return find(this, s.replace('.', '')); },
	querySelector: function (s) { return this.querySelectorAll(s)[0] || null; }
};
Object.defineProperty(El.prototype, 'firstChild', { get: function () { return this.children[0] || null; } });
function find(node, cls) {
	return node.children.reduce(function (all, c) {
		return all.concat(c.classList && c.classList.contains(cls) ? [c] : [], c.children ? find(c, cls) : []);
	}, []);
}
var document = { activeElement: null, createTextNode: function (t) { return { text: t }; } };
var window = { setTimeout: setTimeout };
var calls = [], out = {}, toasts = [], fails = [], drawers = [], moved = null;
var h = {
	el: function (t, c, x) { return new El(t, c, x); },
	icon: function (n) { return new El('i', n); },
	clear: function (n) { n.children = []; return n; },
	dmy: function (d) { return d; }, statusName: function (n) { return n; },
	cfg: { me: 1 }, toast: function (t) { toasts.push(t); }, fail: function (e) { fails.push(String(e.message || e)); },
	taskDrawer: function (id, fill, done) { drawers.push({ fill: fill, done: done }); }, openTask: function () {},
	form: {
		input: function (type, value) { var n = new El('input'); n.type = type; n.value = value || ''; return n; },
		select: function (options, value) { var n = new El('select'); n.options = options; n.value = value; return n; },
		switchRow: function () { moved = new El('input'); return { row: new El('div'), input: moved }; }
	},
	api: function (action, data) {
		return new Promise(function (yes, no) {
			calls.push({ action: action, data: JSON.parse(JSON.stringify(data)), answer: yes, refuse: function (m) { no(new Error(m)); } });
		});
	}
};
function settle() { return new Promise(function (go) { setTimeout(go, 5); }); }
function step(id, title, more) { return Object.assign({ id: id, title: title, day: '', done: false, follows: false, task_id: 0 }, more || {}); }
function open(plan, hooks) {
	return window.PGWsRoadmap.section(h, function (k) { return k; }, plan, Object.assign({
		range: function () { return { start: '2026-12-01', end: '2026-12-30' }; }, saveAll: function () { return Promise.resolve(null); }, reopen: function () {}
	}, hooks || {}));
}
JS;
	$script = $page . "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar_roadmap.js')
		. "\n(async function () {\n" . $scenario . "\n})().then(function () { console.log(JSON.stringify(out)); }, function (e) { console.log(e.stack); process.exit(1); });\n";
	$file = @tempnam(sys_get_temp_dir(), 'pgroadmap');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	$result = json_decode(implode("\n", $out), true);
	// A scenario left waiting for an answer nobody gave prints nothing.
	pg_assert_true(is_array($result), 'the scenario runs to its end');

	return is_array($result) ? $result : null;
}

// The list sent is the roadmap, so a Save pressed before the steps were read
// waits for them, and one after a failed read sends no list at all: an empty
// list would delete every step.
function test_workspace_roadmap_save_before_the_steps_are_read_keeps_them()
{
	$result = workspace_roadmap_drawer_run(<<<'JS'
	var part = open({ id: 7, mine: true });
	out.bar = find(part.node, 'ws-roadmap-bar')[0].classList.contains('d-none');
	out.add = find(part.node, 'ws-roadmap-foot')[0].children[0].disabled === true;
	part.save(7);
	await settle();
	out.early = calls.map(function (c) { return c.action; });
	calls[0].answer({ roadmap: { plan_id: 7, can_edit: true, steps: [step(4, 'Draft'), step(5, 'Send')] } });
	await settle();
	out.sent = calls[1] && calls[1].data.steps.map(function (s) { return s.id; });
	out.known = calls[1] && calls[1].data.known;
	out.addAfter = !find(part.node, 'ws-roadmap-foot')[0].children[0].disabled;

	calls = [];
	var broken = open({ id: 8, mine: true });
	calls[0].refuse('offline');
	await settle();
	broken.save(8).then(function (r) { out.saved = r; });
	await settle();
	out.after = calls.map(function (c) { return c.action; });
	out.fails = fails;
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true($result['bar'], 'no full bar while the steps are read');
	pg_assert_true($result['add'], 'no step is added to a list not read yet');
	pg_assert_same(array('ws_personal_plan_roadmap'), $result['early'], 'the save waits for the steps');
	pg_assert_same(array(4, 5), $result['sent'], 'and sends the steps the plan has');
	pg_assert_same(array(4, 5), $result['known'], 'with the ids it had read, so a step another tab added stays');
	pg_assert_true($result['addAfter'], 'a step can be added once they are read');
	pg_assert_same(array('ws_personal_plan_roadmap'), $result['after'], 'steps that could not be read are not overwritten');
	pg_assert_same(null, $result['saved'], 'the plan itself is saved');
	pg_assert_same(array('offline'), $result['fails'], 'the failed read is said');
}

// A second press while the first is still saving: one task drawer, one
// template, one save. Each press sent the whole save again, so a new step was
// written twice and the team got the template twice.
function test_workspace_roadmap_buttons_pressed_twice_save_once()
{
	$result = workspace_roadmap_drawer_run(<<<'JS'
	var saves = [];
	var hooks = { saveAll: function () { return new Promise(function (yes, no) { saves.push({ yes: yes, no: no }); }); } };
	var part = open({ id: 7, mine: true }, hooks);
	calls[0].answer({ roadmap: { plan_id: 7, can_edit: true, steps: [step(4, 'Draft', { day: '2026-12-02' })] } });
	await settle();

	var make = find(part.node, 'ws-roadmap-tools')[0].children[0];
	make.fire('click');
	make.fire('click');
	out.taskSaves = saves.length;
	saves[0].no(new Error('no title'));
	await settle();
	out.kept = find(part.node, 'ws-roadmap-title')[0].value;
	make.fire('click');
	out.again = saves.length;
	saves[1].yes({ plan_id: 7, steps: [step(4, 'Draft', { day: '2026-12-02' })] });
	await settle();
	out.drawers = drawers.map(function (d) { return d.fill.title; });

	saves = [];
	calls = [];
	var keep = find(part.node, 'ws-roadmap-foot')[0].children[1];
	keep.fire('click');
	calls[0].answer({ templates: [] });
	await settle();
	keep.fire('click');
	await settle();
	out.templateSaves = saves.length;
	saves[0].no(new Error('offline'));
	await settle();
	out.keepBack = !keep.disabled;
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(1, $result['taskSaves'], 'Make a task pressed twice saves once');
	pg_assert_same('Draft', $result['kept'], 'a failed save keeps the words');
	pg_assert_same(2, $result['again'], 'and the button works again');
	pg_assert_same(array('Draft'), $result['drawers'], 'one task drawer');
	pg_assert_same(1, $result['templateSaves'], 'Save as team template pressed twice saves one template');
	pg_assert_true($result['keepBack'], 'the button comes back after a failed save');
}

// Repeat chosen on a plan whose roadmap has steps: the section stays in view
// and the save says why, instead of dropping the typed steps without a word;
// steps removed in the same drawer refuse no rule, and are deleted only once
// the plan is saved.
function test_workspace_roadmap_steps_are_not_dropped_when_a_repeat_is_set()
{
	$result = workspace_roadmap_drawer_run(<<<'JS'
	var told = 0;
	var part = open(null, { changed: function () { told++; } });
	out.empty = part.filled();
	var add = find(part.node, 'ws-roadmap-foot')[0].children[0];
	add.fire('click');
	out.blank = part.filled();
	var title = find(part.node, 'ws-roadmap-title')[0];
	title.value = 'Draft';
	title.fire('input');
	out.typed = part.filled();

	told = 0;
	var saved = open({ id: 7, mine: true }, { changed: function () { told++; } });
	calls[0].answer({ roadmap: { plan_id: 7, can_edit: true, steps: [step(4, 'Draft')] } });
	await settle();
	out.told = told > 0;
	out.cleared = [saved.removed()];
	find(saved.node, 'ws-roadmap-tools')[0].children[1].fire('click');
	out.cleared.push(saved.removed());
JS
	);

	if ($result !== null) {
		pg_assert_false($result['empty'], 'a new plan has no step');
		pg_assert_false($result['blank'], 'a row with no title is no step');
		pg_assert_true($result['typed']);
		pg_assert_true($result['told'], 'the drawer hears once the steps are read');
		pg_assert_same(array(array(), array(4)), $result['cleared'], 'the saved steps were removed in the drawer');
	}

	$drawer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js');
	pg_assert_contains("roadmap.node.classList.toggle('d-none', !!repeat.value && !roadmap.filled());", $drawer, 'the section with steps stays in view');
	pg_assert_contains("return Promise.reject(new Error(s('roadmap_no_repeat')));", $drawer, 'the save is refused, the words kept');
	pg_assert_contains('steps_removed: removed', $drawer, 'the plan is saved first, the removed steps deleted after it');
	pg_assert_contains("(array) (\$data['steps_removed'] ?? array())", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php'));
	pg_assert_same(lang('A roadmap does not repeat. Remove its steps first.'), ws_personal_plan_steps_js_strings()['roadmap_no_repeat'] ?? '', 'in the server\'s words');
}

// Remove the step draws the list again; the keyboard stays in it, on the
// step that took its place, else on the one before, else on Add a step.
function test_workspace_roadmap_removing_a_step_keeps_the_focus_in_the_list()
{
	$result = workspace_roadmap_drawer_run(<<<'JS'
	var part = open({ id: 7, mine: true });
	calls[0].answer({ roadmap: { plan_id: 7, can_edit: true, steps: [step(4, 'A'), step(5, 'B')] } });
	await settle();
	function tools() { return find(part.node, 'ws-roadmap-tools'); }
	function remove(at) { document.activeElement = null; tools()[at].children[1].fire('click'); }
	remove(1);
	out.before = document.activeElement === tools()[0].children[1];
	remove(0);
	out.add = document.activeElement === find(part.node, 'ws-roadmap-foot')[0].children[0];
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('before' => true, 'add' => true), $result);
}

// A day changed with "Move the following steps too" draws the list again;
// the focus goes to the date box people use, which the panel draws a moment
// after its hidden field, never to the hidden field.
function test_workspace_roadmap_moved_day_focuses_the_box_people_see()
{
	$result = workspace_roadmap_drawer_run(<<<'JS'
	var part = open({ id: 7, mine: true });
	calls[0].answer({ roadmap: { plan_id: 7, can_edit: true, steps: [step(4, 'A', { day: '2026-12-02' }), step(5, 'B', { day: '2026-12-05' })] } });
	await settle();
	moved.checked = true;
	var day = find(part.node, 'ws-roadmap-day')[0];
	day.value = '2026-12-03';
	day.fire('change');
	Promise.resolve().then(function () { find(part.node, 'ws-roadmap-step')[0].appendChild(new El('input', 'pg-date-box')); });
	await settle();
	out.box = !!document.activeElement && document.activeElement.names.indexOf('pg-date-box') >= 0;
	out.days = find(part.node, 'ws-roadmap-day').map(function (d) { return d.value; });
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('2026-12-03', '2026-12-06'), $result['days']);
	pg_assert_true($result['box'], 'the drawn box, not the hidden field');
}
