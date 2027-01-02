<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a record dragged into a talk does on the page
 * (assets/js/workspace_ref_drag.js), run under Node over a small stand-in
 * for the document: where the tag lands in a talk's field.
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

// Runs the module over a stand-in document, then $body, and answers what
// $body put in `out`; null when Node is not installed. In $body: fire(type,
// event) calls the document's listeners, newField(value, start, end, max)
// is a talk's field, node(matches, parent) a node whose closest() finds
// itself for the selectors named.
function record_drag_hunt_run($body)
{
	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_ref_drag.js');
	$script = <<<'JS'
'use strict';
var heard = {};
var out = {};
var toasts = [];
var document = {
    activeElement: null,
    typed: [],
    addEventListener: function (type, call) { (heard[type] = heard[type] || []).push(call); },
    getElementById: function () { return null; },
    querySelector: function () { return null; },
    querySelectorAll: function () { return []; },
    execCommand: function (name, ui, text) {
        var field = document.activeElement;
        if (name !== 'insertText' || !field) { return false; }
        document.typed.push(text);
        field.native = field.native.slice(0, field.selectionStart) + text + field.native.slice(field.selectionEnd);
        field.selectionStart = field.selectionEnd = field.selectionStart + text.length;
        field.heard.push('input');
        return true;
    }
};
var window = {
    matchMedia: function () { return { matches: true }; },
    pgToast: function (said) { toasts.push(said); }
};
function Event(type) { this.type = type; }
function fire(type, event) { (heard[type] || []).forEach(function (call) { call(event); }); }
function newField(value, start, end, max) {
    var field = {
        native: value, written: 0, selectionStart: start, selectionEnd: end, maxLength: max || -1, heard: [],
        focus: function () { document.activeElement = field; },
        setSelectionRange: function (from, to) { field.selectionStart = from; field.selectionEnd = to; },
        dispatchEvent: function (event) { field.heard.push(event.type); }
    };
    Object.defineProperty(field, 'value', {
        get: function () { return field.native; },
        set: function (text) { field.native = text; field.written++; }
    });
    return field;
}
function node(matches, parent, attributes) {
    var made = {
        parent: parent || null, parentElement: parent || null, attributes: attributes || {}, draggable: true, nodeType: 1,
        closest: function (selector) {
            var parts = selector.split(',').map(function (one) { return one.trim(); });
            for (var at = made; at; at = at.parent) {
                if (at.matches.some(function (one) { return parts.indexOf(one) !== -1; })) { return at; }
            }
            return null;
        },
        contains: function (other) { for (var at = other; at; at = at.parent) { if (at === made) { return true; } } return false; },
        getAttribute: function (name) { return Object.prototype.hasOwnProperty.call(made.attributes, name) ? made.attributes[name] : null; },
        hasAttribute: function (name) { return Object.prototype.hasOwnProperty.call(made.attributes, name); },
        querySelector: function () { return made.opens || null; },
        querySelectorAll: function () { return made.opens ? [made.opens] : []; },
        matches: matches
    };
    return made;
}
JS;
	$script .= "\n" . $source . "\nvar ref = { token: '<#task:12>', label: 'Fix the cart', icon: '' };\n" . $body . "\nconsole.log(JSON.stringify(out));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgrefhunt');
	file_put_contents($file, $script);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	$printed = implode("\n", $lines);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);

	return is_array($answer) ? $answer : array();
}

// The press on the row takes the focus from the field; the tag still lands
// where the caret was left, and words left selected stay.
function test_record_drag_hunt_lands_at_the_caret_left()
{
	$answer = record_drag_hunt_run("
		var field = newField('Look at this please', 7, 7);
		window.PGWsRefDrag.intoTalk(field, ref);
		out.left = field.value;
		out.caret = field.selectionStart;
		field = newField('Look at this please', 8, 12);
		window.PGWsRefDrag.intoTalk(field, ref);
		out.selected = field.value;
		field = newField('', 0, 0);
		window.PGWsRefDrag.intoTalk(field, ref);
		out.empty = field.value;
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same('Look at <#task:12> this please', $answer['left'] ?? null, 'at the caret the field kept');
	pg_assert_same(18, $answer['caret'] ?? null, 'the caret after the tag');
	pg_assert_same('Look at this <#task:12> please', $answer['selected'] ?? null, 'after the selected words, which stay');
	pg_assert_same('<#task:12> ', $answer['empty'] ?? null, 'an empty field');
}

// The tag is typed in, not written over the field's value, which would
// clear the browser's undo steps; where the browser cannot type it, it is
// written and the field told.
function test_record_drag_hunt_can_be_undone()
{
	$answer = record_drag_hunt_run("
		var field = newField('Look at this', 7, 7);
		window.PGWsRefDrag.intoTalk(field, ref);
		out.typed = document.typed;
		out.written = field.written;
		out.heard = field.heard;
		out.value = field.value;
		document.execCommand = function () { return false; };
		field = newField('Look at this', 7, 7);
		window.PGWsRefDrag.intoTalk(field, ref);
		out.fallback = [field.value, field.selectionStart, field.heard];
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(' <#task:12>'), $answer['typed'] ?? null, 'typed at the caret');
	pg_assert_same(0, $answer['written'] ?? null, 'the value is not written over');
	pg_assert_same(array('input'), $answer['heard'] ?? null, 'the field hears it once');
	pg_assert_same('Look at <#task:12> this', $answer['value'] ?? null, 'the same words');
	pg_assert_same(array('Look at <#task:12> this', 18, array('input')), $answer['fallback'] ?? null, 'written where it cannot be typed');
}

// In a channel's box the words typed just before the drop are a step of
// their own: an undo takes back the chip alone.
function test_record_drag_hunt_channel_box_keeps_typed_words()
{
	$answer = record_drag_hunt_run("
		window.getSelection = function () { return {}; };
		var steps = [];
		var rich = node(['.ws-rich'], null, { contenteditable: 'true' });
		rich.focus = function () {};
		rich.wsEditor = {
			node: rich, history: { pending: true },
			restore: function () {},
			record: function () { steps.push('record'); this.history.pending = false; },
			replaceTyped: function () { steps.push('chip'); }
		};
		var box = node(['.ws-composer']);
		box.opens = rich;
		box.getClientRects = function () { return [1]; };
		document.querySelectorAll = function (selector) { return (selector === '.ws-composer') ? [box] : []; };
		function drop() {
			fire('drop', {
				target: node([], box), clientX: 1, clientY: 1, preventDefault: function () {}, stopPropagation: function () {},
				dataTransfer: { types: ['application/x-pg-ref'], getData: function () { return JSON.stringify(ref); } }
			});
		}
		drop();
		drop();
		out.steps = steps;
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('record', 'chip', 'chip'), $answer['steps'] ?? null, 'the typed words first, once');
}

// A list's row is grabbed by its name or picture more than anywhere: the
// link that opens the record carries its tag too, beside the link's own
// drag, and any other link stays only itself.
function test_record_drag_hunt_the_name_carries_the_record()
{
	$answer = record_drag_hunt_run("
		function drag(target) {
			var set = {};
			var data = { effectAllowed: 'uninitialized', setData: function (type, text) { set[type] = text; } };
			fire('dragstart', { target: target, dataTransfer: data });
			return [set['application/x-pg-ref'] ? JSON.parse(set['application/x-pg-ref']).token : '', data.effectAllowed];
		}
		var row = node(['[data-pg-ref]'], null, { 'data-pg-ref': '<#contact:5>', 'data-pg-ref-label': 'Ada' });
		var name = node(['a', 'a[data-pg-open]'], row, { 'data-pg-open': '' });
		var again = node(['a'], row);
		var mail = node(['a'], row);
		name.href = again.href = 'https://example.test/edit_contact.php?id=5';
		mail.href = 'mailto:ada@example.test';
		row.opens = name;
		out.row = drag(row);
		out.name = drag(name);
		out.again = drag(again);
		out.mail = drag(mail);
		out.field = drag(node(['input'], row));
		out.words = drag(node(['a'], node(['.ws-msg-body'], row)));
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('<#contact:5>', 'copy'), $answer['row'] ?? null, 'the row');
	pg_assert_same(array('<#contact:5>', 'uninitialized'), $answer['name'] ?? null, 'its name, whose link still drags as one');
	pg_assert_same('<#contact:5>', $answer['again'][0] ?? null, 'another link to the same record');
	pg_assert_same('', $answer['mail'][0] ?? null, 'a link elsewhere');
	pg_assert_same('', $answer['field'][0] ?? null, 'a field\'s words');
	pg_assert_same('', $answer['words'][0] ?? null, 'a link among a message\'s words');
}

// A press in a field of the row (quick edit) selects its text: the row does
// not drag from there, and drags again from the next press beside it.
function test_record_drag_hunt_a_field_in_the_row_selects()
{
	$answer = record_drag_hunt_run("
		var form = node(['form']);
		form.getClientRects = function () { return [1]; };
		var talk = node([], form);
		document.querySelectorAll = function (selector) { return (selector === '.ws-composer') ? [] : [talk]; };
		talk.closest = function () { return form; };
		var row = node(['[data-pg-ref]', '.ws-ref-drag[data-pg-ref]']);
		out.drags = [node(['input'], row), node(['td'], row), node(['textarea'], row), node(['select'], row), node(['[contenteditable=\"true\"]'], row)].map(function (pressed) {
			fire('mousedown', { target: pressed });
			return row.draggable;
		});
		var face = node(['img'], row);
		fire('mousedown', { target: face });
		out.face = [row.draggable, face.draggable];
		var shown = node(['img'], node(['.ws-msg-body'], row));
		fire('mousedown', { target: shown });
		out.shown = [row.draggable, shown.draggable];
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(false, true, false, false, false), $answer['drags'] ?? null, 'a cell drags the row, a field does not');
	pg_assert_same(array(true, false), $answer['face'] ?? null, 'a picture leaves the drag to its row');
	pg_assert_same(array(false, true), $answer['shown'] ?? null, 'one among a message\'s words keeps its own');
}

// A tag that would pass the field's limit is not put in, and that is said.
function test_record_drag_hunt_a_full_field_says_so()
{
	$answer = record_drag_hunt_run("
		document.getElementById = function (id) {
			return (id !== 'assistant_panel') ? null : { getAttribute: function (name) {
				return (name === 'data-pg-ref-words') ? JSON.stringify({ as_full: 'No room' }) : null;
			} };
		};
		var field = newField('Look at this', 12, 12, 20);
		window.PGWsRefDrag.intoTalk(field, ref);
		out.value = field.value;
		out.toasts = toasts.map(function (one) { return one.message; });
		out.focus = document.activeElement === field;
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same('Look at this', $answer['value'] ?? null, 'nothing is cut');
	pg_assert_same(array('No room'), $answer['toasts'] ?? null, 'the person is told');
	pg_assert_same(true, $answer['focus'] ?? null, 'and can shorten the line at once');

	$panel = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
	pg_assert_true(strpos($panel, "'as_full' => lang('The record does not fit") !== false, 'the column brings the sentence');
}

// On a phone the open column covers the screen: a notice lies over it.
function test_record_drag_hunt_a_notice_shows_over_the_column_on_a_phone()
{
	$css = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/@media \(max-width: 767\.98px\) \{\s*\.pg-assistant \{[^}]*z-index: (\d+);[^}]*\}[^{}]*\{\s*z-index: (\d+) !important;/', $css, $found), 'both are placed there');
	pg_assert_true((int) ($found[2] ?? 0) > (int) ($found[1] ?? 0), 'the notice lies over the column');
}

// A file from the computer let go over the assistant's writing box waits
// there for Send, as one chosen with "+"; the browser does not open it. A
// drag of anything else, and one beside the box, is left alone.
function test_record_drag_hunt_a_file_waits_in_the_box()
{
	$lines = array();
	$code = 1;
	@exec('node --version 2>&1', $lines, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$script = <<<'JS'
'use strict';
var heard = {};
var document = { addEventListener: function () {}, documentElement: { lang: 'en' } };
var window = { addEventListener: function (type, call) { (heard[type] = heard[type] || []).push(call); } };
JS;
	$script .= "\n" . $source . "\n" . <<<'JS'
var taken = [];
var box = { pgTakeFile: function (file, others) { taken.push(file.name, !!others); } };
function go(type, over, types, files) {
    var event = {
        stopped: false, preventDefault: function () { event.stopped = true; },
        target: { closest: function (selector) { return (over && (selector === '.pg-assistant-box')) ? box : null; } },
        dataTransfer: { types: types, files: files, dropEffect: 'none' }
    };
    (heard[type] || []).forEach(function (call) { call(event); });
    return [event.stopped, event.dataTransfer.dropEffect];
}
console.log(JSON.stringify({
    over: go('dragover', true, ['Files'], []),
    drop: go('drop', true, ['Files'], [{ name: 'offer.pdf' }, { name: 'second.pdf' }])[0],
    one: go('drop', true, ['Files'], [{ name: 'alone.pdf' }])[0],
    words: go('drop', true, ['text/plain'], [])[0],
    picture: go('drop', true, ['text/uri-list', 'text/html', 'Files'], [{ name: 'page.webp' }])[0],
    beside: go('drop', false, ['Files'], [{ name: 'beside.pdf' }])[0],
    taken: taken
}));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgrefhunt');
	file_put_contents($file, $script);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $lines), true);

	pg_assert_same(array(
		'over' => array(true, 'copy'),
		'drop' => true,
		'one' => true,
		'words' => false,
		'picture' => false,
		'beside' => false,
		'taken' => array('offer.pdf', true, 'alone.pdf', false),
	), $answer, implode("\n", $lines));
	pg_assert_true(strpos($source, 'form.pgTakeFile = takeFile;') !== false, 'the box takes it as "+" does');
	pg_assert_true(strpos($source, 'takeFile((picker.files && picker.files[0])') !== false, 'one road for both');
	// A line carries one file: of several let go together the person is told
	// that the others were left out.
	pg_assert_same(1, preg_match('/if \(others\) \{[^}]*words\.one_file/', $source), 'the others are named');
	pg_assert_true(strpos((string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php'), "'one_file'   => lang(") !== false, 'the column brings the sentence');
}

// One of several picked rows carries them all, in the list's order, ten at
// most, with how many stay behind; the row pressed stands at the top of the
// drag, where a page that reads one record finds it. A row that is not
// picked goes alone, and an untagged one that is picked carries the others.
function test_record_drag_hunt_the_picked_go_together()
{
	$answer = record_drag_hunt_run("
		function drag(target) {
			var set = {};
			fire('dragstart', { target: target, dataTransfer: { effectAllowed: 'copyMove', setData: function (type, text) { set[type] = text; } } });
			return set['application/x-pg-ref'] ? JSON.parse(set['application/x-pg-ref']) : null;
		}
		function brief(got) { return got && [got.token, (got.refs || []).map(function (one) { return one.token; }), got.left || 0]; }
		var list = node(['.list']);
		var picked = [];
		var refs = [];
		var count = 0;
		list.pgRefPicked = function (row) { return (picked.indexOf(row) === -1) ? null : { refs: refs, count: count }; };
		function row(id) { return node(['[data-pg-ref]'], list, { 'data-pg-ref': '<#product:' + id + '>', 'data-pg-ref-label': 'P' + id }); }
		var two = row(2);
		var folder = node(['[draggable=\"true\"]'], list);
		picked = [two, folder];
		refs = [1, 2].map(function (id) { return { token: '<#product:' + id + '>', label: 'P' + id, icon: '' }; });
		count = 3;
		out.two = brief(drag(two));
		out.folder = brief(drag(folder));
		out.beside = brief(drag(row(9)));
		refs = [];
		for (var i = 1; i < 13; i++) { refs.push({ token: '<#product:' + i + '>', label: 'P' + i, icon: '' }); }
		count = 12;
		picked = [row(12)];
		out.many = brief(drag(picked[0]));
		refs = [];
		count = 1;
		picked = [folder];
		out.none = brief(drag(folder));
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('<#product:2>', array('<#product:1>', '<#product:2>'), 1), $answer['two'] ?? null, 'both, and the one with no tag counted');
	pg_assert_same(array('<#product:1>', array('<#product:1>', '<#product:2>'), 1), $answer['folder'] ?? null, 'grabbed by the one with no tag');
	pg_assert_same(array('<#product:9>', array(), 0), $answer['beside'] ?? null, 'a row beside the picking goes alone');
	pg_assert_same('<#product:12>', $answer['many'][0] ?? null, 'the row pressed for a page that reads one');
	pg_assert_same(10, count($answer['many'][1] ?? array()), 'ten at most');
	pg_assert_same('<#product:10>', $answer['many'][1][9] ?? null, 'the first ten of the list');
	pg_assert_same(2, $answer['many'][2] ?? null, 'two stay behind');
	pg_assert_true(array_key_exists('none', $answer) && $answer['none'] === null, 'nothing with a tag, no drag of records');
}

// Several tags go into a talk's field in one step of undo; one already
// there is not put in twice; what stayed behind is said once.
function test_record_drag_hunt_several_land_in_the_field()
{
	$answer = record_drag_hunt_run("
		document.getElementById = function (id) {
			return (id !== 'assistant_panel') ? null : { getAttribute: function (name) {
				return (name === 'data-pg-ref-words') ? JSON.stringify({ as_left: 'Left {var:1} of {var:2}' }) : null;
			} };
		};
		var several = window.PGWsRefDrag.gather([1, 2, 3].map(function (id) { return { token: '<#file:' + id + '>', label: 'F' + id, icon: '' }; }), 5);
		var field = newField('Look at <#file:2> now', 17, 17);
		window.PGWsRefDrag.intoTalk(field, several);
		out.value = field.value;
		out.typed = document.typed.length;
		out.toasts = toasts.map(function (one) { return one.message; });
		window.PGWsRefDrag.intoTalk(field, several);
		window.PGWsRefDrag.intoTalk(field, { token: '<#file:3>', label: 'F3', icon: '' });
		out.again = field.value;
		out.typedAgain = document.typed.length;
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same('Look at <#file:2> <#file:1> <#file:3> now', $answer['value'] ?? null, 'the two that were not there');
	pg_assert_same(1, $answer['typed'] ?? null, 'typed in once');
	pg_assert_same(array('Left 2 of 10'), $answer['toasts'] ?? null, 'one notice');
	pg_assert_same($answer['value'] ?? null, $answer['again'] ?? null, 'none twice');
	pg_assert_same(1, $answer['typedAgain'] ?? null, 'nothing typed');
}

// The same in a channel's box, where each record is a chip.
function test_record_drag_hunt_several_land_in_a_channel_box()
{
	$answer = record_drag_hunt_run("
		window.getSelection = function () { return {}; };
		var chips = ['<#task:2>'];
		var rich = node(['.ws-rich'], null, { contenteditable: 'true' });
		rich.focus = function () {};
		rich.querySelectorAll = function () { return chips.map(function (token) { return node([], null, { 'data-token': token }); }); };
		rich.wsEditor = {
			node: rich, history: { pending: false }, restore: function () {}, record: function () {},
			replaceTyped: function (count, item) { chips.push(item.token + item.shown); }
		};
		var box = node(['.ws-composer']);
		box.opens = rich;
		box.getClientRects = function () { return [1]; };
		document.querySelectorAll = function (selector) { return (selector === '.ws-composer') ? [box] : []; };
		var several = window.PGWsRefDrag.gather([1, 2, 3].map(function (id) { return { token: '<#task:' + id + '>', label: 'T' + id, icon: '' }; }), 3);
		fire('drop', {
			target: node([], box), clientX: 1, clientY: 1, preventDefault: function () {}, stopPropagation: function () {},
			dataTransfer: { types: ['application/x-pg-ref'], getData: function () { return JSON.stringify(several); } }
		});
		out.chips = chips;
		out.toasts = toasts.length;
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('<#task:2>', '<#task:1>#T1', '<#task:3>#T3'), $answer['chips'] ?? null, 'a chip for each that was not there');
	pg_assert_same(0, $answer['toasts'] ?? null, 'nothing stayed behind, nothing is said');
}

// Who tells the drag what is picked: the list driver, the File Manager and
// the messages being chosen. Dragging an item beside the picking does not
// change the picking.
function test_record_drag_hunt_the_picking_is_told()
{
	$list = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js');
	$explorer = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$workspace = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$panel = (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

	pg_assert_true(strpos($list, 'root.pgRefPicked = function (row)') !== false, 'a panel list');
	pg_assert_true(strpos($explorer, 'content.pgRefPicked = function (element)') !== false, 'the File Manager');
	pg_assert_true(strpos($workspace, 'self.pane.pgRefPicked = function (node)') !== false, 'messages being chosen');
	pg_assert_false(strpos($explorer, 'if (dragState) { setSelection([item], item); }') !== false, 'the picking stays as it was');
	pg_assert_true(strpos($panel, "'as_left' => lang('Left out: {var:1}.") !== false, 'the column brings the notice');
}

// Let go over a chip already in the box, the records land after it: a chip
// is sent as its own tag alone, so one put inside it would be lost.
function test_record_drag_hunt_never_lands_inside_a_chip()
{
	$answer = record_drag_hunt_run("
		window.getSelection = function () { return { removeAllRanges: function () {}, addRange: function (range) { out.at = range.at; } }; };
		var rich = node(['.ws-rich'], null, { contenteditable: 'true' });
		rich.focus = function () {};
		rich.wsEditor = { node: rich, history: { pending: false }, restore: function () {}, record: function () {}, replaceTyped: function () {} };
		var chip = node(['[data-token]'], rich);
		var box = node(['.ws-composer']);
		box.opens = rich;
		box.getClientRects = function () { return [1]; };
		document.querySelectorAll = function (selector) { return (selector === '.ws-composer') ? [box] : []; };
		document.caretRangeFromPoint = function () {
			return { startContainer: { nodeType: 3, parent: chip, parentElement: chip }, at: 'inside', setStartAfter: function (one) { this.at = (one === chip) ? 'after' : 'elsewhere'; }, collapse: function () {} };
		};
		rich.querySelectorAll = function () { return []; };
		fire('drop', {
			target: node([], box), clientX: 1, clientY: 1, preventDefault: function () {}, stopPropagation: function () {},
			dataTransfer: { types: ['application/x-pg-ref'], getData: function () { return JSON.stringify(ref); } }
		});
	");

	if ($answer === null) {
		return;
	}

	pg_assert_same('after', $answer['at'] ?? null, 'the caret goes after the chip');
}
