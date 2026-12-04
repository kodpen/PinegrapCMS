<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the note groups on the My Notes screen
 * (assets/js/workspace_note_groups.js), run in Node against a small stand-in
 * for the page (skipped where Node cannot run): what the My notes section
 * draws during a search, and how a move inside a folder is sent while a
 * search shows only part of the folder or a pinned note stands first; the
 * count of the My notes section.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body against the script in Node with a stand-in page and kit, and
// answers what it printed as JSON; null when Node cannot run. The body sees
// G (window.PGWsNoteGroups), ctxFor(search, notes, groups) and texts(node).
function workspace_note_groups_js_test_node($body)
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

	$stub = <<<'JS'
function Node(tag, cls, text) {
    this.tagName = tag;
    this.className = cls || '';
    this.textContent = text || '';
    this.children = [];
    this.dataset = {};
    this.style = {};
    this.attrs = {};
    var self = this;
    this.classList = {
        add: function (name) { self.className += ' ' + name; },
        remove: function () {},
        toggle: function () {},
        contains: function (name) { return (' ' + self.className + ' ').indexOf(' ' + name + ' ') !== -1; }
    };
}
Node.prototype.appendChild = function (child) { this.children.push(child); return child; };
Node.prototype.setAttribute = function (name, value) { this.attrs[name] = value; };
Node.prototype.removeAttribute = function (name) { delete this.attrs[name]; };
Node.prototype.addEventListener = function (name, fn) { this.on = this.on || {}; this.on[name] = fn; };
Node.prototype.getBoundingClientRect = function () { return { top: 0, height: 10 }; };
// The node of the note row drawn for noteId, searched under node.
function rowOf(node, noteId) {
    if (node.dataset.noteId === String(noteId)) {
        return node;
    }
    for (var at = 0; at < node.children.length; at++) {
        var found = rowOf(node.children[at], noteId);
        if (found) {
            return found;
        }
    }
    return null;
}
// Drags the row of fromId onto the top half of the row of toId (the bottom
// half when below is set).
function dragOnto(section, fromId, toId, below) {
    var event = { clientY: below ? 9 : 1, preventDefault: function () {}, stopPropagation: function () {}, dataTransfer: { setData: function () {} } };
    rowOf(section, fromId).on.dragstart(event);
    rowOf(section, toId).on.drop(event);
}
var window = { localStorage: { getItem: function () { return null; }, setItem: function () {} }, setTimeout: function () {} };
var document = { createTextNode: function (text) { return new Node('#text', '', text); }, querySelectorAll: function () { return []; }, querySelector: function () { return null; } };
var sent = [];
var kit = {
    el: function (tag, cls, text) { return new Node(tag, cls, text); },
    icon: function (name) { return new Node('i', name); },
    button: function (cls) { return new Node('button', cls); },
    lookButton: function (cls) { return new Node('button', cls); },
    onContext: function () {},
    t: function (key) { return key; },
    toast: function () {},
    fail: function () {},
    ask: function () { return Promise.resolve(true); },
    api: function (action, data) { sent.push([action, data]); return Promise.resolve({}); }
};
function texts(node) {
    var out = node.textContent ? [node.textContent] : [];
    node.children.forEach(function (child) { out = out.concat(texts(child)); });
    return out;
}
function ctxFor(search, notes, groups) {
    return {
        kit: kit,
        groups: groups,
        notes: notes,
        mine: notes.filter(function (note) { return note.access === 'owner'; }),
        search: search,
        title: 'My notes',
        emptyText: search ? 'No note matches.' : 'No notes yet.',
        section: function (key, title, count) {
            var box = new Node('div', 'section');
            box.count = count;
            var head = new Node('div', 'head', title);
            var body = new Node('div', 'body');
            box.appendChild(head);
            box.appendChild(body);
            return { box: box, head: head, body: body };
        },
        drawItem: function (note) { return new Node('a', 'row', 'note:' + note.name); },
        ctxMenu: function () {},
        setGroups: function () {},
        reload: function () { return Promise.resolve(); }
    };
}
JS;

	$script = $stub . "\n" . (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_note_groups.js') . "\n"
		. "var G = window.PGWsNoteGroups;\n"
		. '(async function () { var result = await (async function () {' . $body . '}()); console.log(JSON.stringify(result)); }());';

	$file = @tempnam(sys_get_temp_dir(), 'pggroups');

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

// A search whose every match sits in a folder draws those folders and no
// "No note matches." under them; a search that matches nothing in My notes
// still says so, and with no search an empty list of loose notes under the
// folders says nothing.
function test_workspace_note_groups_search_in_folders()
{
	$result = workspace_note_groups_js_test_node('
		var groups = [{ id: 7, name: "Work", count: 2 }];
		var inFolder = [{ id: 1, name: "plan", access: "owner", group_id: 7, group_sort: 1 }];

		return {
			found: texts(G.mine(ctxFor("plan", inFolder, groups))),
			nothing: texts(G.mine(ctxFor("zzz", [], groups))),
			plain: texts(G.mine(ctxFor("", inFolder, groups)))
		};
	');

	if ($result === null) {
		return;
	}

	pg_assert_true(in_array('note:plan', $result['found'], true), 'the note found in the folder is drawn');
	pg_assert_false(in_array('No note matches.', $result['found'], true), 'a match in a folder is not followed by "No note matches."');
	pg_assert_true(in_array('No note matches.', $result['nothing'], true), 'no match in My notes says so');
	pg_assert_false(in_array('No notes yet.', $result['plain'], true), 'folders without loose notes need no empty line');
}

// A folder holds A, B, C, D and a search shows C and D: D dropped before C,
// or moved up from its menu, would be sent as place 0 and land above A. During
// a search a drop inside the folder sends nothing and the menu offers no
// Move up or Move down; with no search D goes to place 2.
function test_workspace_note_groups_order_during_search()
{
	$result = workspace_note_groups_js_test_node('
		var groups = [{ id: 7, name: "Work", count: 4 }];
		var all = ["A", "B", "C", "D"].map(function (name, at) {
			return { id: at + 1, name: name, access: "owner", group_id: 7, group_sort: at + 1 };
		});
		var found = all.slice(2);
		var out = {};

		var ctx = ctxFor("x", found, groups);
		dragOnto(G.mine(ctx), 4, 3);
		await new Promise(function (done) { setTimeout(done, 0); });
		out.searchSent = sent.slice();
		out.searchMenu = G.menuItems(ctx, found[1]).map(function (item) { return item.icon; });

		sent.length = 0;
		ctx = ctxFor("", all, groups);
		dragOnto(G.mine(ctx), 4, 3);
		await new Promise(function (done) { setTimeout(done, 0); });
		out.plainSent = sent.slice();
		out.plainMenu = G.menuItems(ctx, all[3]).map(function (item) { return item.icon; });

		return out;
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(), $result['searchSent'], 'a drop inside the folder during a search sends no place');
	pg_assert_same(array('bi-folder-symlink'), $result['searchMenu'], 'during a search the menu offers Move to group only');
	pg_assert_same(array(array('ws_note_place', array('note_id' => 4, 'group_id' => 7, 'position' => 2))), $result['plainSent'], 'with no search D goes before C, place 2');
	pg_assert_same(array('bi-folder-symlink', 'bi-arrow-up', 'bi-arrow-down'), $result['plainMenu'], 'with no search Move up and Move down are offered');
}

// A folder holds A, B, P, C in its own order with P pinned, so it shows
// P, A, B, C. Move down on B was sent as place 2, which put it back where it
// stood; C dropped just under P was sent last. The places are now counted
// as the folder shows them: B goes under C (3), C above A (0).
function test_workspace_note_groups_order_with_pinned()
{
	$result = workspace_note_groups_js_test_node('
		var groups = [{ id: 7, name: "Work", count: 4 }];
		var all = ["A", "B", "P", "C"].map(function (name, at) {
			return { id: at + 1, name: name, access: "owner", group_id: 7, group_sort: at + 1, pinned: name === "P" };
		});
		var ctx = ctxFor("", all, groups);
		var out = {};

		G.menuItems(ctx, all[1]).filter(function (item) { return item.icon === "bi-arrow-down"; })[0].action();
		await new Promise(function (done) { setTimeout(done, 0); });
		out.down = sent.slice();

		sent.length = 0;
		G.menuItems(ctx, all[3]).filter(function (item) { return item.icon === "bi-arrow-up"; })[0].action();
		await new Promise(function (done) { setTimeout(done, 0); });
		out.up = sent.slice();

		sent.length = 0;
		dragOnto(G.mine(ctx), 4, 3, true);
		await new Promise(function (done) { setTimeout(done, 0); });
		out.dropped = sent.slice();

		sent.length = 0;
		G.menuItems(ctx, all[0]).filter(function (item) { return item.icon === "bi-arrow-up"; })[0].action();
		await new Promise(function (done) { setTimeout(done, 0); });
		out.topUp = sent.slice();

		return out;
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('ws_note_place', array('note_id' => 2, 'group_id' => 7, 'position' => 3))), $result['down'], 'Move down on B puts it under C');
	pg_assert_same(array(array('ws_note_place', array('note_id' => 4, 'group_id' => 7, 'position' => 1))), $result['up'], 'Move up on C puts it above B');
	pg_assert_same(array(array('ws_note_place', array('note_id' => 4, 'group_id' => 7, 'position' => 0))), $result['dropped'], 'C dropped under the pinned P goes above A');
	pg_assert_same(array(), $result['topUp'], 'Move up on A, the first under the pinned note, sends nothing');
}

// A note shared with the person and kept in one of their folders is drawn
// under My notes, so the section's count holds it: one loose own note and
// that shared note make 2, where the own notes alone made 1.
function test_workspace_note_groups_section_count()
{
	$result = workspace_note_groups_js_test_node('
		var groups = [{ id: 7, name: "Work", count: 1 }];
		var notes = [
			{ id: 1, name: "mine", access: "owner", group_id: 0 },
			{ id: 2, name: "theirs", access: "edit", group_id: 7, group_sort: 1 }
		];

		return { count: G.mine(ctxFor("", notes, groups)).count, found: G.mine(ctxFor("the", [notes[1]], groups)).count };
	');

	if ($result === null) {
		return;
	}

	pg_assert_same(2, $result['count'], 'the count holds the shared note drawn in a folder');
	pg_assert_same(1, $result['found'], 'during a search the count is what was found');
}
