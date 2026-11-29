<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the note groups on the My Notes screen
 * (assets/js/workspace_note_groups.js), run in Node against a small stand-in
 * for the page (skipped where Node cannot run): what the My notes section
 * draws during a search, and how a move inside a folder is sent while a
 * search shows only part of the folder.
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
Node.prototype.addEventListener = function () {};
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
        section: function (key, title) {
            var box = new Node('div', 'section');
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
