<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line "Add a task…" at the foot of a channel Board's column
 * (addLine() in assets/js/workspace_board_channel.js): one task a title, in
 * the order entered, with what the column stands for; a refused title is
 * never lost; the line outlives a new reading of the board.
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

function workspace_board_column_add_line_test_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
}

// The source of the board from one function up to the next one named.
function workspace_board_column_add_line_test_part($from, $to)
{
	$js = workspace_board_column_add_line_test_js();
	$start = strpos($js, "\n    function " . $from . '(');
	$end = ($start === false) ? false : strpos($js, "\n    function " . $to . '(', $start);

	return ($end === false) ? '' : substr($js, $start, $end - $start);
}

// Runs the line in Node over stand-in elements. $calls drive it with
// type(text), key(name), answer(index, result) and refused(index, message);
// $column is the column it stands in. Null without Node.
function workspace_board_column_add_line_test_run($calls, $column = "{ key: 'todo', title: 'To do', items: [], add: { status: 'todo' } }")
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = workspace_board_column_add_line_test_part('columnDefaults', 'moveToDrop');
	pg_assert_true($source !== '', 'the line\'s functions are found');

	$script = <<<'JS'
function el(tag, className, text) {
	var names = {}, attrs = {};
	return { value: '', children: [], on: {}, textContent: text || '', attrs: attrs, className: className || '',
		appendChild: function (child) { this.children.push(child); return child; },
		contains: function () { return false; }, blur: function () { blurred += 1; }, focus: function () {},
		setAttribute: function (name, value) { attrs[name] = value; }, removeAttribute: function (name) { delete attrs[name]; },
		addEventListener: function (name, act) { this.on[name] = act; } };
}
var blurred = 0, sent = [], waiting = [], drawer = [], toasts = [], reloads = 0, note = null, input = null, opener = null, onScreen = true;
var document = { activeElement: null, body: { contains: function () { return onScreen; } } }, window = {};
var prefs = { view: 'board' };
var k = { el: function (tag, className, text) {
		var node = el(tag, className, text);
		if (tag === 'input') { input = node; }
		if (className === 'ws-cb-line-note') { note = node; }
		return node;
	},
	icon: function () { return el('i'); },
	button: function () { opener = el('button'); return opener; },
	toast: function (message) { toasts.push(message); },
	fail: function (error) { toasts.push(error.message); },
	openTask: function (id, defaults, saved) { drawer.push(defaults); k.saved = saved; },
	api: function (action, data) { sent.push([action, data]); return new Promise(function (yes, no) { waiting.push([yes, no]); }); } };
function kit() { return k; }
function t(key) { return [key].concat([].slice.call(arguments, 1)).join('|'); }
function clear(node) { node.children = []; return node; }
function held(column) { return column.items.length; }
function reload() { reloads += 1; }
var self = { data: { group_by: 'status', can_post: true, columns: [] }, lines: {}, made: [], pane: {}, hooks: { taskDefaults: function () { return { channel_id: 4, department_id: 2 }; } } };
var board = self;
JS
		. $source . "\nvar column = " . $column . ";\nself.data.columns = [column];\nvar line = lineOf(self, column);\n"
		. <<<'JS'
function type(text) { input.value = text; input.on.input(); }
function key(name, extra) { input.on.keydown(Object.assign({ key: name, preventDefault: function () {}, stopPropagation: function () {} }, extra || {})); }
function settle() { return new Promise(function (done) { setTimeout(done, 0); }); }
function answer(index, result) { waiting[index][0](result); return settle(); }
function refused(index, message) { waiting[index][1](new Error(message)); return settle(); }
JS
		. "\n(async function () {\n" . $calls . "\n"
		. "console.log(JSON.stringify({ field: input.value, invalid: !!input.attrs['aria-invalid'], note: note.children.map(function (one) { return one.textContent; }), sent: sent, drawer: drawer, toasts: toasts, reloads: reloads, made: self.made.length, said: line.node.children[2].textContent, blurred: blurred }));\n})();\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwscol');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));

	return is_array($answer) ? $answer : array();
}

// The titles of the saves asked for, in order.
function workspace_board_column_add_line_test_titles($ran)
{
	$titles = array();

	foreach ($ran['sent'] as $call) {
		if ($call[0] === 'ws_task_save') {
			$titles[] = $call[1]['title'];
		}
	}

	return $titles;
}

function test_workspace_board_column_add_line_enter_makes_one_task()
{
	$ran = workspace_board_column_add_line_test_run("type('  '); key('Enter'); type(' One '); key('Enter'); key('Enter'); await answer(0, { task_id: 9 });");

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('ws_task_save', array('title' => 'One', 'channel_id' => 4, 'department_id' => 2))), $ran['sent'], 'an empty title and a second Enter on the emptied field make nothing');
	pg_assert_same('', $ran['field']);
	pg_assert_same(1, $ran['reloads']);
	pg_assert_same(1, $ran['made'], 'the next reading says where the card stands');
}

function test_workspace_board_column_add_line_fast_titles_are_saved_in_turn()
{
	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); type('Two'); key('Enter'); type('Thr'); var before = sent.length; await answer(0, { task_id: 9 }); await answer(1, { task_id: 10 }); toasts.push(before);");

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('One', 'Two'), workspace_board_column_add_line_test_titles($ran));
	pg_assert_same(array(1), $ran['toasts'], 'the second waits for the first answer');
	pg_assert_same('Thr', $ran['field'], 'the title being typed stays');
}

function test_workspace_board_column_add_line_refused_title_comes_back()
{
	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await refused(0, 'No.');");

	if ($ran === null) {
		return;
	}

	pg_assert_same('One', $ran['field']);
	pg_assert_same(array('No.'), $ran['note']);
	pg_assert_true($ran['invalid']);
	pg_assert_same(array(), $ran['toasts'], 'said under the field, not in a notice');
	pg_assert_same(0, $ran['reloads']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); type('Two'); await refused(0, 'No.');");
	pg_assert_same('Two', $ran['field'], 'the next title is not written over');
	pg_assert_same(array('mt_add_lost|One|No.'), $ran['note']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); type('Two'); await refused(0, 'No.'); key('Enter'); await answer(1, { task_id: 9 });");
	pg_assert_same('One', $ran['field'], 'once the next one is saved, the refused title is back in the field');
	pg_assert_same(array('No.'), $ran['note']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); onScreen = false; await refused(0, 'No.');");
	pg_assert_same(array('mt_add_lost|One|No.'), $ran['toasts'], 'a line no longer on the screen says it in a notice');
}

function test_workspace_board_column_add_line_gives_what_the_column_stands_for()
{
	$own = "{ key: 's7', title: 'Review', items: [], stage: { id: 7, first: false }, add: { status: 'doing', stage: 7, column: { name: 'Review' } } }";
	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await answer(0, { task_id: 9 }); await answer(1, {});", $own);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('ws_task_stage', array('task_id' => 9, 'stage' => 7)), $ran['sent'][1]);
	pg_assert_same(1, $ran['reloads'], 'the board is read once the task is in its column');

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await answer(0, { task_id: 9 }); await refused(1, 'Gone.');", $own);
	pg_assert_same('', $ran['field'], 'the task is made: its title does not come back to be made twice');
	pg_assert_same(array('Gone.'), $ran['toasts']);
	pg_assert_same(1, $ran['reloads']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter');", "{ key: 'p5', title: 'Ayse', items: [], add: { assignees: [5] } }");
	pg_assert_same(array(5), $ran['sent'][0][1]['assignees']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter');", "{ key: 'today', title: 'Today', items: [], add: { due_date: '2026-12-24' } }");
	pg_assert_same('2026-12-24', $ran['sent'][0][1]['due_date']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await answer(0, { task_id: 9 });", "{ key: 'l3', title: 'Print', label: { id: 3 }, items: [], add: { labels: [3] } }");
	pg_assert_same(array('ws_task_labels', array('task_id' => 9, 'labels' => array(3))), $ran['sent'][1]);
}

function test_workspace_board_column_add_line_keys()
{
	$ran = workspace_board_column_add_line_test_run("key('Tab'); type('One'); key('Tab', { shiftKey: true }); key('Enter', { isComposing: true }); key('Escape');");

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(), $ran['drawer'], 'Tab from an empty field and Shift+Tab move on');
	pg_assert_same(array(), $ran['sent'], 'Enter that ends a composed word saves nothing');
	pg_assert_same('One', $ran['field'], 'Escape leaves the line, what is typed stays');
	pg_assert_same(1, $ran['blurred']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Tab'); k.saved(9); await settle();");
	pg_assert_same('One', $ran['drawer'][0]['title'], 'New task opens with the title');
	pg_assert_same('', $ran['field'], 'and its save empties the line');

	$ran = workspace_board_column_add_line_test_run("type('One'); opener.on.click();");
	pg_assert_same('One', $ran['drawer'][0]['title'], 'so does the button at its end');
}

function test_workspace_board_column_add_line_clash_opens_new_task()
{
	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await answer(0, { needs_confirm: true, check: { items: [{ message: 'Away.' }] } });");

	if ($ran === null) {
		return;
	}

	pg_assert_same('One', $ran['drawer'][0]['title']);
	pg_assert_same('One', $ran['field'], 'closed without saving, the title is still in the line');
	pg_assert_same(array('Away.'), $ran['note']);
}

function test_workspace_board_column_add_line_says_where_the_card_stands()
{
	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await answer(0, { task_id: 9 }); column.items = [{ id: 3 }, { id: 9 }]; madeShown(self);");

	if ($ran === null) {
		return;
	}

	pg_assert_same('One. cb_dropped|To do. cb_place_at|2|2', $ran['said']);
	pg_assert_same(array(), $ran['toasts']);

	$ran = workspace_board_column_add_line_test_run("type('One'); key('Enter'); await answer(0, { task_id: 9 }); madeShown(self);");
	pg_assert_same(array('task_created'), $ran['toasts'], 'a card the filters leave out is told by a notice');
}

function test_workspace_board_column_add_line_outlives_a_new_reading()
{
	$js = workspace_board_column_add_line_test_js();
	$draw = workspace_board_column_add_line_test_part('draw', 'focusedCard');
	$node = workspace_board_column_add_line_test_part('columnNode', 'dropText');

	pg_assert_contains('clearBut(pane, typed ? self.colsNode : null);', $draw, 'the line typed in is never taken out of the page');
	pg_assert_contains('columnNode(self, column, index, typed.section);', $draw, 'its column is filled anew around it');
	pg_assert_contains('var line = lineIn(self, column) ? lineOf(self, column) : null;', $node, 'the same line for as long as the board is open');
	pg_assert_contains('return !!(column.add && self.data.can_post && !self.source);', $js, 'no line for who may not write, nor in a column nothing is added to');
	pg_assert_false(strpos($js, 'ws-cb-add-foot\'') !== false, 'the button is gone');
}
