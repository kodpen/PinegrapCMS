<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the searched record field of the record drawer's new mode
 * (saRecordPicker() and recordNamed() in workspace.js): its keys and roles, a
 * typed name taken when it is one record's whole name and refused otherwise,
 * and the product group of the very name typed found first. The Node parts
 * are skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

// One "function name(" of workspace.js up to the closing brace at its own
// indent; '' when it is not there.
function workspace_record_picker_test_function($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// The picker run with Node on a small page of its own: what each step left,
// from the JSON the script prints; null without Node.
function workspace_record_picker_test_run($steps)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgrecordjs');

	if ($file === false) {
		return null;
	}

	$page = <<<'JS'
function Node(tag, className, text) {
    this.tagName = tag.toUpperCase();
    this.className = className || '';
    this.textContent = text || '';
    this.children = [];
    this.attributes = {};
    this.on = {};
    this.value = '';
    this.hidden = false;
    var self = this;
    this.classList = {
        toggle: function (name, on) {
            var names = self.className.split(' ').filter(function (one) { return one && one !== name; });
            if (on) { names.push(name); }
            self.className = names.join(' ');
        },
        contains: function (name) { return self.className.split(' ').indexOf(name) !== -1; }
    };
}
Node.prototype = {
    appendChild: function (node) { this.children.push(node); return node; },
    setAttribute: function (name, value) { this.attributes[name] = String(value); },
    getAttribute: function (name) { return (name in this.attributes) ? this.attributes[name] : null; },
    removeAttribute: function (name) { delete this.attributes[name]; },
    addEventListener: function (name, run) { (this.on[name] = this.on[name] || []).push(run); },
    dispatchEvent: function () {},
    scrollIntoView: function () {},
    focus: function () { document.activeElement = this; },
    fire: function (name, extra) {
        var event = Object.assign({ prevented: false, stopped: false }, extra || {});
        event.preventDefault = function () { event.prevented = true; };
        event.stopPropagation = function () { event.stopped = true; };
        (this.on[name] || []).forEach(function (run) { run(event); });
        return event;
    }
};
function Event() {}
var document = { activeElement: null };
var el = function (tag, className, text) { return new Node(tag, className, text); };
var icon = function () { return new Node('i'); };
var clear = function (node) { node.children = []; return node; };
var button = function (className, label) { return new Node('button', className, label); };
var t = function (key) { return key; };
var ids = 0;
var nextId = function (prefix) { ids += 1; return prefix + ids; };
var debounce = function (run) { return run; };
var records = [{ id: 4, label: 'Blue shoes' }, { id: 5, label: 'Shoes' }, { id: 6, label: '\u0130plik' }, { id: 7, label: 'Twin' }, { id: 8, label: 'Twin' }];
var fails = false;
var api = function (action, ask) {
    var q = ask.q.toLowerCase();
    return fails ? Promise.reject(new Error('down')) : Promise.resolve({ items: records.filter(function (one) {
        return one.label.toLowerCase().indexOf(q) !== -1 || (q === 'iplik' && one.id === 6);
    }) });
};
var rest = function () { return new Promise(function (done) { setTimeout(done, 5); }); };
var said = [];
JS;

	$script = $page . workspace_record_picker_test_function('recordNamed') . workspace_record_picker_test_function('saRecordPicker')
		. "\n(async function () {\n    var box = saRecordPicker('product_group', 0, '');\n    var input = box.children[0];\n    var list = box.children[1];\n"
		. "    var type = async function (text) { document.activeElement = input; input.value = text; input.fire('input'); await rest(); };\n"
		. "    var marked = function () { return list.children.filter(function (row) { return row.getAttribute('aria-selected') === 'true'; }).map(function (row) { return row.textContent || row.children.map(function (part) { return part.textContent; }).join(''); }).join('|'); };\n"
		. $steps . "\n    console.log(JSON.stringify(said).replace(/[\\u0080-\\uffff]/g, function (c) { return '\\\\u' + ('000' + c.charCodeAt(0).toString(16)).slice(-4); }));\n})().catch(function (error) { console.log(JSON.stringify('' + error)); });\n";

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_record_picker_is_worked_by_keys()
{
	$said = workspace_record_picker_test_run(<<<'JS'
    await type('shoes');
    said.push(marked());
    said.push(input.fire('keydown', { key: 'ArrowDown' }).prevented, marked());
    input.fire('keydown', { key: 'ArrowDown' });
    said.push(marked());
    input.fire('keydown', { key: 'ArrowUp' });
    said.push(marked(), input.getAttribute('aria-activedescendant') === list.children[1].id);
    said.push(input.fire('keydown', { key: 'Enter' }).prevented, box.value(), input.value, list.hidden, input.getAttribute('aria-expanded'));
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(array('Blue shoes', true, 'Shoes', 'Blue shoes', 'Shoes', true, true, 5, 'Shoes', true, 'false'), $said,
		'the arrows move and go round, Enter takes the marked record');
}

function test_workspace_record_picker_escape_closes_the_list_alone()
{
	$said = workspace_record_picker_test_run(<<<'JS'
    await type('shoes');
    var key = input.fire('keydown', { key: 'Escape' });
    said.push(key.prevented, key.stopped, list.hidden, box.value());
    key = input.fire('keydown', { key: 'Escape' });
    said.push(key.prevented, key.stopped);
    input.fire('keydown', { key: 'ArrowDown' });
    await rest();
    said.push(list.hidden);
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(array(true, true, true, 0, false, false, false), $said, 'the first Escape is the list\'s, the next the drawer\'s; Down opens the list again');
}

function test_workspace_record_picker_picks_nothing_nobody_asked_for()
{
	$said = workspace_record_picker_test_run(<<<'JS'
    document.activeElement = input;
    input.fire('focus');
    await rest();
    said.push(list.hidden, marked(), input.fire('keydown', { key: 'Enter' }).prevented, box.value());
    await type('shoes');
    input.value = 'twin';
    input.fire('input');
    said.push(input.fire('keydown', { key: 'Enter' }).prevented, box.value());
    document.activeElement = null;
    list.hidden = true;
    await rest();
    said.push(list.hidden);
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(array(false, '', false, 0, false, 0, true), $said,
		'an empty box marks no row, a letter typed takes the mark away, an answer after the field was left opens nothing');
}

function test_workspace_record_picker_takes_or_refuses_a_typed_name()
{
	$said = workspace_record_picker_test_run(<<<'JS'
    said.push(await box.settle());
    await type('  shoes ');
    said.push(await box.settle(), box.value(), input.value);
    await type('iplik');
    said.push(await box.settle(), box.value());
    await type('shoe');
    said.push(await box.settle(), box.value(), input.value);
    await type('Twin');
    said.push(await box.settle(), box.value());
    fails = true;
    said.push(await box.settle().catch(function (error) { return error.message; }));
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(array(true, true, 5, 'Shoes', true, 6, false, 0, 'shoe', false, 0, 'down'), $said,
		'the one record of that very name is taken; a part of a name or a name of two is not');
}

function test_workspace_record_picker_stops_create_on_an_unread_name()
{
	$form = workspace_record_picker_test_function('quickCreateSection');

	pg_assert_contains('.settle()', $form, 'Create asks every record field for its typed name first');
	pg_assert_contains('picker.refuse(', $form, 'and says at the field that it named no record');
}

function test_workspace_record_picker_finds_the_group_of_that_name_first()
{
	$kinds = ws_record_kinds();
	$rank = $kinds['product_group']['search']['rank'] ?? '';

	pg_assert_true(is_callable($rank), 'the product groups are ranked');
	pg_assert_contains("(product_groups.name = 'Shoes') DESC, ", call_user_func($rank, ' Shoes '), 'the very name first');
	pg_assert_same('', call_user_func($rank, ''), 'nothing typed, no rank');
}
