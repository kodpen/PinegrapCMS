<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a locked layer in the Artifact Canvas's side panel
 * (assets/js/pg_image_editor_lock.js): the panel of a locked text, sticker
 * and shape has its controls off with one line and Unlock, a style a locked
 * text refused is not the next text's, and with some of the selected layers
 * locked the controls take the unlocked ones alone. The parts are bundled in
 * the list's order and run under Node on a small stand-in DOM.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

// The bundle's files in their order.
function image_editor_locked_panel_files()
{
	$list = file(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/pg_image_editor.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

	return array_values(array_filter(array_map('trim', $list), function ($line) {
		return strpos($line, 'assets/js/pg_') === 0;
	}));
}

// Runs $script after the editor's parts and answers its JSON; null without
// Node.
function image_editor_locked_panel_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgielock');

	if ($file === false) {
		return null;
	}

	$head = <<<'JS'
global.window = global; global.Path2D = function () {};
Object.defineProperty(global, 'navigator', { value: { platform: 'Linux', userAgent: '' }, configurable: true });
global.addEventListener = global.removeEventListener = function () {};
global.matchMedia = function () { return { matches: false, addEventListener: function () {}, addListener: function () {} }; };

// An element with a real tree, classes and the disabled property.
var CONTROLS = ['button', 'input', 'select', 'textarea'];
function Node(name) {
	var n = this, own = '';
	this.localName = name; this.attrs = {}; this.childNodes = []; this.on = {}; this.parentNode = null; this.dataset = {};
	this.style = { setProperty: function () {} };
	if (CONTROLS.indexOf(name) >= 0) { this.disabled = false; this.value = ''; }
	this.classes = [];
	Object.defineProperty(this, 'className', { get: function () { return n.classes.join(' '); }, set: function (v) { n.classes = String(v).split(/\s+/).filter(Boolean); } });
	Object.defineProperty(this, 'textContent', { get: function () { return own + n.childNodes.map(function (c) { return c.textContent; }).join(''); }, set: function (v) { own = String(v); n.childNodes = []; } });
	Object.defineProperty(this, 'children', { get: function () { return n.childNodes.filter(function (c) { return c.localName !== '#text'; }); } });
	Object.defineProperty(this, 'firstChild', { get: function () { return n.childNodes[0] || null; } });
	Object.defineProperty(this, 'lastChild', { get: function () { return n.childNodes[n.childNodes.length - 1] || null; } });
	this.classList = {
		add: function (c) { if (n.classes.indexOf(c) < 0) { n.classes.push(c); } },
		remove: function (c) { n.classes = n.classes.filter(function (x) { return x !== c; }); },
		contains: function (c) { return n.classes.indexOf(c) >= 0; },
		toggle: function (c, on) { if (on === undefined) { on = !this.contains(c); } this[on ? 'add' : 'remove'](c); }
	};
}
Node.prototype = {
	setAttribute: function (k, v) { this.attrs[k] = String(v); if (k === 'disabled') { this.disabled = true; } if (k === 'value') { this.value = String(v); } if (k === 'class') { this.className = v; } },
	getAttribute: function (k) { return (k in this.attrs) ? this.attrs[k] : null; },
	hasAttribute: function (k) { return k in this.attrs; },
	removeAttribute: function (k) { delete this.attrs[k]; if (k === 'disabled') { this.disabled = false; } },
	addEventListener: function (k, fn) { (this.on[k] = this.on[k] || []).push(fn); },
	removeEventListener: function () {},
	removeChild: function (c) { this.childNodes = this.childNodes.filter(function (x) { return x !== c; }); c.parentNode = null; return c; },
	insertBefore: function (c, before) { if (c.parentNode) { c.parentNode.removeChild(c); } var i = before ? this.childNodes.indexOf(before) : -1; this.childNodes.splice((i < 0) ? this.childNodes.length : i, 0, c); c.parentNode = this; return c; },
	appendChild: function (c) { return this.insertBefore(c, null); },
	remove: function () { if (this.parentNode) { this.parentNode.removeChild(this); } },
	contains: function (c) { return all(this).indexOf(c) >= 0; },
	closest: function () { return null; },
	focus: function () {}, blur: function () {},
	getBoundingClientRect: function () { return { left: 0, top: 0, width: 100, height: 20, right: 100, bottom: 20 }; },
	getContext: function () { return new Proxy({}, { get: function (o, k) { return (k in o) ? o[k] : function () { return { addColorStop: function () {}, data: [], width: 10 }; }; }, set: function (o, k, v) { o[k] = v; return true; } }); },
	toDataURL: function () { return ''; },
	// Classes, tag names and attributes, in a list; no combinators.
	matches: function (list) {
		var n = this;
		return list.split(',').some(function (s) {
			var m = /^([a-z]*)((?:\.[\w-]+)*)(?:\[([\w-]+)(?:="([^"]*)")?\])?$/.exec(s.trim());
			return !!m && (!m[1] || (m[1] === n.localName)) && m[2].split('.').filter(Boolean).every(function (c) { return n.classes.indexOf(c) >= 0; }) && (!m[3] || ((m[3] in n.attrs) && ((m[4] === undefined) || (n.attrs[m[3]] === m[4]))));
		});
	},
	querySelectorAll: function (list) { return all(this).filter(function (n) { return (n.localName !== '#text') && n.matches(list); }); },
	querySelector: function (list) { return this.querySelectorAll(list)[0] || null; }
};
function all(n) { return [].concat.apply([], n.childNodes.map(function (c) { return [c].concat(all(c)); })); }
var make = function (name) { return new Node(name); };
global.document = { activeElement: null, addEventListener: function () {}, removeEventListener: function () {}, createElement: make, createElementNS: function (ns, name) { return make(name); },
	createTextNode: function (s) { var n = make('#text'); n.textContent = s; return n; }, querySelector: function () { return null; }, querySelectorAll: function () { return []; }, documentElement: make('html'), body: make('body'), head: make('head') };
JS;

	$load = '';

	foreach (image_editor_locked_panel_files() as $part) {
		$path = json_encode(PG_FUNCTIONS_DIR . '/' . $part);
		$load .= (basename($part) === 'pg_image_editor_model.js') ? 'var M = window.PgImageEditorModel = require(' . $path . ');' . "\n" : 'require(' . $path . ');' . "\n";
	}

	$tail = <<<'JS'
var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};
X.t = function (k) { return k; };
var LAYERS = {
	text: { id: 'text', type: 'text', text: 'Sale', font: 'sans', size: 48, weight: 400, color: '#1a1c1e', align: 'left', x: 0, y: 0, w: 300, h: 64, rot: 0, opacity: 1 },
	sticker: { id: 'sticker', type: 'sticker', kind: 'star', color: '#e53935', ink: '#ffffff', x: 0, y: 0, w: 100, h: 100, rot: 0, opacity: 1 },
	rect: { id: 'rect', type: 'rect', x: 0, y: 0, w: 160, h: 100, color: '#1e88e5', stroke: 4, fill: 'soft', rot: 0, opacity: 1 }
};
var layer = function (type, id, locked) { var l = M.clone(LAYERS[type]); l.id = id; if (locked) { l.locked = true; } return l; };
var editor = function (layers, sel) {
	var e = Object.create(Editor.prototype);
	e.opts = {}; e.tools = { list: ['select', 'text', 'sticker', 'draw'] }; e.tool = 'select'; e.ready = true; e.pictures = {}; e.root = make('div'); e.zoom = 1;
	e.doc = { artboard: { width: 800, height: 600 }, canvas: { width: 800, height: 600 }, layers: layers }; e.sel = sel; e.history = { key: null };
	Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });
	e.sel = sel; e.render = e.renderView = e.renderPanel = none;
	e.change = function (fn) { var doc = M.clone(this.doc); fn(doc); this.doc = doc; };
	e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };
	return e;
};
// The enabled controls of a tool's panel, and the ones that are off.
var panel = function (e, tool) {
	var body = make('div'), list;
	e.tool = tool; e.lockShown = false;
	Editor.panels[tool].call(e, body);
	list = body.querySelectorAll('button, input, select, textarea');
	return { body: body, on: list.filter(function (n) { return !n.disabled; }), off: list.filter(function (n) { return n.disabled; }), stops: body.querySelectorAll('[tabindex]').filter(function (n) { return !('disabled' in n) && (n.attrs.tabindex !== '-1'); }).length, said: e.lockShown };
};
JS;

	file_put_contents($file, $head . "\n" . $load . $tail . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Bundled after the panels it goes round (the dates and the menu follow),
// with its words.
function test_image_editor_locked_panel_part()
{
	$files = image_editor_locked_panel_files();

	$after = array_slice($files, array_search('assets/js/pg_image_editor_lock.js', $files, true) + 1);

	pg_assert_same(array('assets/js/pg_image_editor_menu.js'), $after, 'of the editor\'s parts the menu alone follows');
	pg_assert_true(in_array('lock', pg_image_editor_parts(), true), 'its words are read');
	pg_assert_same(array('lockedOne', 'lockedAll', 'lockedSome'), array_keys(pg_image_editor_strings_lock()), 'one locked, all locked, some locked');
}

// Select's panel of one locked layer has nothing to press; unlocked it has.
function test_image_editor_locked_panel_controls_off()
{
	$r = image_editor_locked_panel_node(
		'var out = {}; Object.keys(LAYERS).forEach(function (type) { out[type] = [true, false].map(function (locked) {'
		. ' var p = panel(editor([layer(type, "a", locked)], ["a"]), "select"); return [p.on.length, p.off.length > 5, p.stops, p.said]; }); });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	foreach (array('text', 'sticker', 'rect') as $type) {
		pg_assert_same(array(0, true, 0, true), $r[$type][0], 'a locked ' . $type . ': every control off, no other stop of the Tab key, the line asked for');
		pg_assert_true($r[$type][1][0] > 5, 'an unlocked ' . $type . ' has its controls');
		pg_assert_false($r[$type][1][3], 'and no line');
	}
}

// What a locked text refuses is not the next text's style; with no text
// selected, or an unlocked one, the style is kept as before.
function test_image_editor_locked_panel_next_text()
{
	$r = image_editor_locked_panel_node(
		'var out = {}; [["locked", [layer("text", "a", true)], ["a"]], ["none", [layer("text", "a", true)], []], ["free", [layer("text", "a", false)], ["a"]],'
		. ' ["mixed", [layer("text", "a", true), layer("text", "b", false)], ["a", "b"]]].forEach(function (c) {'
		. ' var e = editor(c[1], c[2]); e.textStyle = { color: "#1a1c1e" }; e.setTextStyle({ color: "#ff0000" }, "color");'
		. ' out[c[0]] = [e.textStyle.color].concat(e.doc.layers.map(function (l) { return l.color; })); });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('#1a1c1e', '#1a1c1e'), $r['locked'], 'a locked text refuses it, and it is not the next one\'s');
	pg_assert_same(array('#ff0000', '#1a1c1e'), $r['none'], 'nothing selected: the next text\'s');
	pg_assert_same(array('#ff0000', '#ff0000'), $r['free'], 'an unlocked text takes it, and the next one');
	pg_assert_same(array('#ff0000', '#1a1c1e', '#ff0000'), $r['mixed'], 'of two the unlocked one takes it');
}

// Of a locked and an unlocked sticker the controls change the unlocked one.
function test_image_editor_locked_panel_some_locked()
{
	$r = image_editor_locked_panel_node(
		'var out = {}, e = editor([layer("sticker", "a", true), layer("sticker", "b", false)], ["a", "b"]);' . "\n"
		. 'out.pick = [e.lockPick(e.selected()), e.lockPick([e.layer("a")]), e.lockPick([])].map(function (l) { return l.map(function (x) { return x.id; }).join(); });' . "\n"
		. 'var p = panel(e, "select"); out.said = p.said; out.on = p.on.length > 5;' . "\n"
		. 'var was = JSON.stringify(e.layer("a")), free = JSON.stringify(e.layer("b"));' . "\n"
		. 'p.body.querySelectorAll(".pgie-dot").concat(p.body.querySelectorAll(".pgie-swatch")).forEach(function (n) { (n.on.click || []).forEach(function (fn) { fn.call(n, { target: n, currentTarget: n, preventDefault: none, stopPropagation: none }); }); });' . "\n"
		. 'e.arrangeLayers("down", ["b"]); out.order = e.doc.layers.map(function (l) { return l.id; }).join();' . "\n"
		. 'e.setOpacity(e.lockPick(e.selected()), 0.5);' . "\n"
		. 'out.locked = JSON.stringify(e.layer("a")) === was; out.free = JSON.stringify(e.layer("b")) !== free; out.opacity = e.layer("b").opacity;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('b', 'a', ''), $r['pick'], 'the unlocked ones, or all when every one is locked');
	pg_assert_true($r['said'], 'the line says some are locked');
	pg_assert_true($r['on'], 'the controls are on');
	pg_assert_true($r['locked'], 'the locked one stays as it was');
	pg_assert_true($r['free'], 'the unlocked one changed');
	pg_assert_same(0.5, $r['opacity'], 'its opacity too');
	pg_assert_same('b,a', $r['order'], 'the order moves the unlocked one');
}

// The line's words and its Unlock.
function test_image_editor_locked_panel_line()
{
	$r = image_editor_locked_panel_node(
		'var out = {}; [["one", [true], ["0"]], ["all", [true, true], ["0", "1"]], ["some", [true, false], ["0", "1"]]].forEach(function (c) {'
		. ' var e = editor(c[1].map(function (locked, i) { return layer("rect", String(i), locked); }), c[2]), n = e.lockNote(), b = n.querySelector("button");'
		. ' out[c[0]] = [n.querySelector("p").textContent, n.attrs.role]; b.on.click[0].call(b, { preventDefault: none, stopPropagation: none });'
		. ' out[c[0]].push(e.doc.layers.some(function (l) { return l.locked; })); });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('lockedOne', 'status', false), $r['one'], 'one locked layer');
	pg_assert_same(array('lockedAll', 'status', false), $r['all'], 'several, all locked');
	pg_assert_same(array('lockedSome', 'status', false), $r['some'], 'some locked; Unlock unlocks them');
}
