<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of a task's row (PGWsMyTasks.parts,
 * assets/js/workspace_my_tasks.js): built once, placed by My Tasks' row, by
 * taskRows() (a channel's List, a room's Tasks tab, a record's window) and
 * by a Board card; Mark done in taskRows() keeps the focus and reads the
 * list again when the server refuses it, as on My Tasks.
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

function workspace_task_row_parts_test_source($file)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file));
}

// The body of a top-level function of a Workspace script, or ''.
function workspace_task_row_parts_test_function($file, $signature)
{
	return preg_match('/\n    function ' . preg_quote($signature, '/') . ' \{\n(.*?)\n    \}\n/s', workspace_task_row_parts_test_source($file), $match) ? $match[1] : '';
}

// Runs $script in Node over workspace_my_tasks.js and a small page: P is
// PGWsMyTasks.parts, h the helpers, rows(ids) draws rows with a Mark done
// into box as taskRows() does. The script leaves its answer in out. Null
// without Node.
function workspace_task_row_parts_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$page = <<<'JS'
var log = [], out = null, answers = [];
function Node(tag, className, text) {
	this.tag = tag; this.className = className || ''; this.children = []; this.on = {}; this.parentNode = null; this.text = text || ''; this.disabled = false;
}
Node.prototype = {
	appendChild: function (child) { child.parentNode = this; this.children.push(child); return child; },
	addEventListener: function (name, act) { this.on[name] = act; },
	setAttribute: function () {},
	has: function (selector) { var node = this; return selector.split(', ').some(function (one) { return (' ' + node.className + ' ').indexOf(' ' + one.slice(1) + ' ') !== -1; }); },
	closest: function (selector) { var node = this; while (node && !node.has(selector)) { node = node.parentNode; } return node; },
	querySelectorAll: function (selector) {
		return this.children.reduce(function (found, child) { return found.concat(child.has(selector) ? [child] : [], child.querySelectorAll(selector)); }, []);
	},
	querySelector: function (selector) { return this.querySelectorAll(selector)[0] || null; },
	contains: function (other) { while (other && (other !== this)) { other = other.parentNode; } return !!other; },
	focus: function () { document.activeElement = this; },
	get textContent() { return this.text + this.children.map(function (child) { return child.textContent; }).join(''); }
};
var document = { createTextNode: function (text) { return new Node('#text', '', text); } };
document.body = document.activeElement = new Node('body');
global.document = document;
global.window = {};
var h = {
	el: function (tag, className, text) { return new Node(tag, className, text); },
	icon: function (name, extra) { return new Node('i', name + (extra ? ' ' + extra : '')); },
	button: function (className, label, iconName, title) { var node = new Node('button', className); node.title = title; node.appendChild(h.icon(iconName)); return node; },
	t: function () { return [].slice.call(arguments).join('|'); },
	boot: function () { return { me: { id: 1 }, priorities: { high: 'High', urgent: 'Urgent' } }; },
	progressBar: function (progress) { return new Node('div', 'bar'); },
	toast: function (text) { log.push(text); }, fail: function (error) { log.push(error.message); },
	api: function (action, data) { log.push([action, data.task_id, data.status]); return new Promise(function (yes, no) { answers.push([yes, no]); }); },
	refMark: function (node, kind, id) { log.push([kind, id]); }, onContext: function (node, build) { node.menu = build; },
	directMessage: function (id) { log.push(id); },
	taskMenu: function (task, onChange, extra) { return extra; }
};
function shape(node) { return node && [node.className, node.title || '', node.textContent, node.children.map(function (child) { return child.className; })]; }
function settle() { return new Promise(function (done) { setTimeout(done, 0); }); }
JS;
	$rows = <<<'JS'
var P = (window.PGWsMyTasks || {}).parts || {};
var box = new Node('div', 'ws-task-grid'), drawn = 0;
document.body.appendChild(box);
function rows(ids) {
	if (box.contains(document.activeElement)) { document.activeElement = document.body; }
	box.children = [];
	drawn += 1;
	ids.forEach(function (id) {
		var row = new Node('div', 'ws-list-row');
		row.id = id;
		row.done = P.done({ id: id, can_edit: true, open: true }, h, function () { rows(next); }, true);
		row.appendChild(row.done);
		box.appendChild(row);
	});
	P.refocus(box);
}
var next = [];
function press(index) { var node = box.children[index].done; node.on.click({ stopPropagation: function () {} }); return node; }
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgwsparts');
	file_put_contents($file, $page . "\n" . workspace_task_row_parts_test_source('workspace_my_tasks.js') . "\n" . $rows . "\n(async function () {\n" . $script . "\nconsole.log(JSON.stringify(out));\n})();\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(($code === 0) && is_array($answer), 'the script runs: ' . substr(implode("\n", $out), 0, 400));

	return is_array($answer) ? $answer : array();
}

function test_workspace_task_row_parts_draw_what_the_task_has()
{
	$out = workspace_task_row_parts_test_node(<<<'JS'
var task = { stage_chip: 'Copy', stage_tone: 'teal', priority: 'urgent', files_count: 2, notes_count: 3, made_by_label: 'Made by Bot', agent_channel_name: 'bots', progress: { done: 3, total: 5, percent: 60 } };
out = {
	stage: shape(P.stage(task, h)), priority: shape(P.priority(task, h)), files: shape(P.files(task, h, 'here')), notes: shape(P.notes(task, h, 'here')),
	progress: shape(P.progress(task, h)), made: shape(P.madeBy(task, h)), agent: shape(P.agentChannel(task, h)),
	none: ['stage', 'priority', 'files', 'notes', 'progress', 'madeBy', 'agentChannel'].map(function (part) { return P[part]({ priority: 'normal' }, h, 'here'); }),
	done: [P.done({ id: 1, can_edit: false, open: true }, h), P.done({ id: 1, can_edit: true, open: false }, h)],
	circle: shape(P.done({ id: 1, can_edit: true, open: true }, h)), tick: shape(P.done({ id: 1, can_edit: true, open: true }, h, null, true))
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('ws-stage-chip', 'Copy', 'Copy', array('ws-cb-dot ws-cb-tone-teal', 'ws-stage-chip-name')), $out['stage'] ?? null);
	pg_assert_same(array('pg-pill pg-tone-rose', '', 'Urgent', array()), $out['priority'] ?? null);
	pg_assert_same(array('ws-mt-count here', 'files_count|2', '2', array('bi-paperclip', '')), $out['files'] ?? null);
	pg_assert_same(array('ws-mt-count here', 'notes_count|3', '3', array('bi-chat-left-text', '')), $out['notes'] ?? null);
	pg_assert_same(array('ws-row-progress', 'progress_text|3|5|60', 'percent|60', array('bar', '')), $out['progress'] ?? null);
	pg_assert_same('Made by Bot', $out['made'][2] ?? null);
	pg_assert_same('#bots', $out['agent'][2] ?? null);
	pg_assert_same(array_fill(0, 7, null), $out['none'] ?? null, 'a task without one draws nothing');
	pg_assert_same(array(null, null), $out['done'] ?? null, 'no Mark done for a reader who may not change it, nor on a closed task');
	pg_assert_same(array('bi-circle', 'bi-check-circle ws-mt-done-tick'), $out['circle'][3] ?? null, 'My Tasks\' circle');
	pg_assert_same(array('bi-check2-circle'), $out['tick'][3] ?? null, 'a card\'s tick');
}

// The badges of a task's fields, drawn by the Board card's own maker. My
// Tasks' line draws people as letters only, so a person field's photo is
// letters there too, and the task's own data keeps it.
function test_workspace_task_row_parts_fields()
{
	$out = workspace_task_row_parts_test_node(<<<'JS'
var given = [];
var task = { field_line: [{ name: 'Client', text: 'Acme', person: null }, { name: 'Owner', text: 'Ada', person: { name: 'Ada', avatar: '/a.png', initials: 'A', tone: 3 } }] };
out = { early: P.fields(task, h) };
window.PGWsTaskFields = { cardLine: function (parts) { given.push(parts); return new Node('div', 'ws-tf-badges'); } };
out.none = [P.fields({}, h), P.fields({ field_line: [] }, h)];
out.whole = P.fields(task, h).className;
P.fields(task, h, true);
out.photo = given[0][1].person.avatar;
out.letters = [given[1].length, given[1][0].text, given[1][1].person.avatar, given[1][1].person.initials, given[1][1].person.tone];
out.kept = task.field_line[1].person.avatar;
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('early' => null), array_intersect_key($out, array('early' => 1)), 'nothing without the fields\' script');
	pg_assert_same(array(null, null), $out['none'] ?? '', 'a task without one draws nothing');
	pg_assert_same('ws-tf-badges', $out['whole'] ?? null);
	pg_assert_same('/a.png', $out['photo'] ?? null);
	pg_assert_same(array(2, 'Acme', '', 'A', 3), $out['letters'] ?? null);
	pg_assert_same('/a.png', $out['kept'] ?? null);
}

// Mark done by keyboard in a channel's List dropped the focus to the page's
// start with the old rows, and a refused one left the row standing.
function test_workspace_task_row_parts_mark_done_keeps_the_focus()
{
	$out = workspace_task_row_parts_test_node(<<<'JS'
out = {};
function at() { var row = document.activeElement; return row === document.body ? 'body' : (row.id || row.tag); }
rows([1, 2, 3]); next = [1, 3];
var node = box.children[1].done; node.focus(); press(1);
out.busy = node.disabled;
answers.pop()[0]({}); await settle();
out.saved = [at(), drawn];
next = [1]; box.children[1].done.focus(); press(1); answers.pop()[0]({}); await settle();
out.last = at();
rows([1, 2]); next = [2];
var refusal = new Error('No.'); refusal.field = '';
box.children[0].done.focus(); press(0); answers.pop()[1](refusal); await settle();
out.refused = [at(), drawn, log.indexOf('No.') !== -1];
rows([1, 2]); var before = drawn;
node = box.children[0].done; node.focus(); press(0); document.activeElement = document.body; answers.pop()[1](new Error('Offline')); await settle();
out.offline = [at(), drawn - before, node.disabled];
rows([1, 2]); next = [2]; document.activeElement = document.body; press(0); answers.pop()[0]({}); await settle();
out.mouse = at();
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['busy'] ?? null, 'not pressed twice');
	pg_assert_same(array(3, 2), $out['saved'] ?? null, 'the row that took its place');
	pg_assert_same(1, $out['last'] ?? null, 'the last one when it was the last');
	pg_assert_same(array(2, 5, true), $out['refused'] ?? null, 'the refusal is said, the list read again, the focus kept');
	pg_assert_same(array('button', 0, false), $out['offline'] ?? null, 'a lost connection leaves the row, its button ready and focused');
	pg_assert_same('body', $out['mouse'] ?? null, 'a press that held no focus moves none');
}

// Today's card: its rows hold the circle beside the button that opens the
// task, which takes the focus once the card is drawn again.
function test_workspace_task_row_parts_mark_done_on_today()
{
	$out = workspace_task_row_parts_test_node(<<<'JS'
var card = new Node('div', 'ws-today-rows');
document.body.appendChild(card);
function today(ids) {
	document.activeElement = document.body;
	card.children = [];
	ids.forEach(function (id) {
		var row = new Node('div', 'ws-today-row ws-today-task'), open = new Node('button', 'ws-today-task-open');
		open.id = 'open ' + id;
		row.mark = P.mark({ id: id, title: 'T', can_edit: true, open: true }, h, function () { today([2]); });
		row.appendChild(row.mark);
		row.appendChild(open);
		card.appendChild(row);
	});
	P.refocus(card, 'today');
}
today([1, 2]);
card.children[0].mark.focus();
card.children[0].mark.on.click({ stopPropagation: function () {} });
answers.pop()[0]({}); await settle();
out = { focus: document.activeElement.id || document.activeElement.tag, still: shape(P.mark({ id: 3, can_edit: false, open: true, status_label: 'To do' }, h, null)) };
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('open 2', $out['focus'] ?? null, 'the next task');
	pg_assert_same(array('ws-mt-done is-still', 'To do', '', array('bi-circle')), $out['still'] ?? null, 'a task the reader may not change shows its state');
}

function test_workspace_task_row_parts_menu_and_its_people()
{
	$out = workspace_task_row_parts_test_node(<<<'JS'
var row = new Node('div', 'ws-list-row');
P.menu(row, { id: 9, title: 'T', assignees: [{ id: 1, name: 'Me' }, { id: 2, name: 'Ada' }, { id: 3, name: 'Can' }, { id: 4, name: 'Ece' }] }, h, null);
var items = row.menu();
items[1].action();
out = { items: items.map(function (item) { return item.label || item; }), log: log.slice() };
P.menu(row, { id: 9, title: 'T', assignees: [{ id: 1, name: 'Me' }] }, h, null);
out.alone = row.menu();
window.PGWsTaskLinks = { reader: function (id) { return 'read ' + id; } };
out.card = P.menuTask({ id: 5, title: 'T', blocked_by: [7], can_edit: true });
out.known = P.menuTask({ id: 5 }, []).blocked_by;
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('-', 'direct_message_to|Ada', 'direct_message_to|Can'), $out['items'] ?? null);
	pg_assert_same(array(array('task', 9), 2), $out['log'] ?? null, 'the row carries its tag; a person\'s row writes to them');
	pg_assert_same(array(), $out['alone'] ?? null, 'no line under a menu without people');
	pg_assert_same('read 5', $out['card']['blocked_by'] ?? null, 'a Board card\'s bare ids are not taken for the open tasks');
	pg_assert_same(array('', '', true), array($out['card']['due_date'] ?? null, $out['card']['cover'] ?? null, $out['card']['can_edit'] ?? null));
	pg_assert_same(array(), $out['known'] ?? null, 'the open tasks at hand are used');
}

function test_workspace_task_row_parts_are_built_nowhere_else()
{
	$rows = workspace_task_row_parts_test_function('workspace.js', 'taskRows(container, tasks, onChange)');
	$mine = workspace_task_row_parts_test_function('workspace_my_tasks.js', 'row(task, h, onChange)');
	$card = workspace_task_row_parts_test_function('workspace_board_channel.js', 'taskCard(card, item)');

	foreach (array('fields', 'stage', 'agentChannel', 'madeBy', 'progress', 'notes', 'files', 'priority', 'done', 'menu', 'refocus') as $part) {
		pg_assert_contains('parts.' . $part . '(', $rows, 'taskRows() places ' . $part);
	}

	foreach (array('fieldBadges(task, h, true)', 'stageChip(task, h)', "filesMark(task, h, 'ws-mt-files')", 'priorityPill(task, h)', 'agentChannel(task, h)', 'madeBy(task, h)', 'progressMark(task, h)', 'doneMark(task, h, onChange)', 'rowMenu(node, task, h, onChange)') as $part) {
		pg_assert_contains($part, $mine, 'My Tasks\' row places ' . $part);
	}

	foreach (array('stage', 'notes', 'files') as $part) {
		pg_assert_contains('PGWsMyTasks.parts.' . $part . '(item, k', $card, 'a Board card places ' . $part);
	}

	pg_assert_same(1, preg_match('/\n        homeDue: function \(data\) \{\n(.*?)\n        \},\n/s', workspace_task_row_parts_test_source('workspace.js'), $due));

	foreach (array('mark', 'priority') as $part) {
		pg_assert_contains('parts.' . $part . '(task, helpers', $due[1], 'Today\'s card places ' . $part);
	}

	pg_assert_same(0, preg_match('/ws_task_status|pg-tone-/', $due[1]), 'and draws none of its own');

	pg_assert_true(strpos($rows, 'parts.fields(') > strpos($rows, 'PGWsTaskLabels.chips('), 'the fields after the labels');
	pg_assert_true(strpos($mine, 'fieldBadges(') > strpos($mine, 'PGWsTaskLabels.dots('));

	$all = workspace_task_row_parts_test_source('workspace.js') . workspace_task_row_parts_test_source('workspace_my_tasks.js') . workspace_task_row_parts_test_source('workspace_board_channel.js');

	pg_assert_same(1, substr_count($all, "'ws-stage-chip'"), 'one column chip');
	pg_assert_same(1, substr_count($all, "'ws-row-progress'"), 'one progress');
	pg_assert_same(0, preg_match('/taskMenu\(\{/', $all), 'no menu is handed an object made by hand');
}

// The parts are on every page that draws a row or a channel's Board: they
// are in the file those pages load, before workspace.js runs.
function test_workspace_task_row_parts_are_loaded_with_the_rows()
{
	$bundles = pg_js_bundles();
	$sources = $bundles['assets/js/workspace.min.js'] ?? array();
	$parts = array_search('assets/js/workspace_my_tasks.js', $sources, true);
	$rows = array_search('assets/js/workspace.js', $sources, true);

	pg_assert_true(($parts !== false) && ($rows !== false) && ($parts < $rows));
}
