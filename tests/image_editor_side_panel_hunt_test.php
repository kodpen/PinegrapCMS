<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults met in the Artifact Canvas's side panel: undo steps that
 * change nothing, the keyboard focus after a redraw, Adjust's Reset, the
 * free photos' search and typed thousands, each run on an editor made of
 * the model and the parts it needs under a small page stand-in (run under
 * Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script after the model (M) and the editor parts named in $parts
// (file suffixes after pg_image_editor) are loaded; answers its JSON, null
// without Node. The page stand-in keeps children, classes, attributes,
// listeners and the focused element, which leaves with its removed parent.
function image_editor_side_panel_run(array $parts, $script)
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

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . ');' . "\n"
		. 'global.window = global; global.navigator = { platform: "Linux" }; window.PgImageEditorModel = M;' . "\n"
		. <<<'JS'
function Node_(tag) { this.tagName = String(tag).toUpperCase(); this.childNodes = []; this.attrs = {}; this.style = { setProperty: function () {} }; this.on = {}; this.parentNode = null; this.value = ''; }
Node_.prototype = {
	setAttribute: function (k, v) { this.attrs[k] = String(v); if ((k === 'value') || (k === 'type')) { this[k] = String(v); } if (k === 'hidden') { this.hidden = true; } },
	getAttribute: function (k) { return (this.attrs[k] === undefined) ? null : this.attrs[k]; },
	removeAttribute: function (k) { delete this.attrs[k]; },
	appendChild: function (c) { return this.insertBefore(c, null); },
	insertBefore: function (c, at) {
		if (typeof c === 'string') { c = document.createTextNode(c); }
		var i = at ? this.childNodes.indexOf(at) : -1;
		this.childNodes.splice((i < 0) ? this.childNodes.length : i, 0, c); c.parentNode = this;
		return c;
	},
	contains: function (n) { while (n) { if (n === this) { return true; } n = n.parentNode; } return false; },
	addEventListener: function (type, fn) { (this.on[type] = this.on[type] || []).push(fn); },
	fire: function (type, more) { var e = Object.assign({ type: type, target: this, preventDefault: function () {}, stopPropagation: function () { this.stopped = true; } }, more); (this.on[type] || []).forEach(function (fn) { fn(e); }); return e; },
	focus: function () { for (var n = this; n; n = n.parentNode) { if (n.hidden || n.disabled) { return; } } document.activeElement = this; },
	setSelectionRange: function (a, b) { this.selectionStart = a; this.selectionEnd = b; },
	all: function () { return this.childNodes.reduce(function (list, c) { return c.all ? list.concat([c], c.all()) : list; }, []); },
	querySelectorAll: function () { return this.all().filter(function (n) { return /^(BUTTON|INPUT|SELECT|TEXTAREA)$/.test(n.tagName); }); },
	get children() { return this.childNodes.filter(function (c) { return !!c.all; }); },
	get firstChild() { return this.childNodes[0] || null; },
	get lastChild() { return this.childNodes[this.childNodes.length - 1] || null; },
	get textContent() { return this.childNodes.map(function (c) { return c.textContent; }).join(''); },
	set textContent(s) {
		if (this.childNodes.some(function (c) { return c.contains && c.contains(document.activeElement); })) { document.activeElement = document.body; }
		this.childNodes = s ? [document.createTextNode(s)] : [];
	},
	get className() { return this.attrs['class'] || ''; },
	set className(s) { this.attrs['class'] = s; },
	get classList() {
		var self = this, list = function () { return self.className.split(' ').filter(Boolean); };
		return {
			contains: function (c) { return list().indexOf(c) >= 0; },
			add: function (c) { if (!this.contains(c)) { self.className = list().concat(c).join(' '); } },
			remove: function (c) { self.className = list().filter(function (o) { return o !== c; }).join(' '); },
			toggle: function (c, on) { this[on ? 'add' : 'remove'](c); }
		};
	}
};
global.document = {
	addEventListener: function () {}, createTextNode: function (s) { return { textContent: String(s) }; },
	createElement: function (tag) { return new Node_(tag); }, createElementNS: function (ns, tag) { return new Node_(tag); }
};
document.body = new Node_('body');
document.activeElement = document.body;
JS
		. "\n";

	foreach ($parts as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$head .= 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {}, clone = function (v) { return JSON.parse(JSON.stringify(v)); };' . "\n"
		. 'function editor(layers) {' . "\n"
		. ' var e = Object.create(Editor.prototype);' . "\n"
		. ' e.doc = M.newDocument({ width: 200, height: 100 }); e.doc.layers = layers || []; e.opening = clone(e.doc); e.history = new M.History(); e.sel = []; e.opts = {}; e.tools = {};' . "\n"
		. ' e.undoBtn = {}; e.redoBtn = {}; e.redraws = 0; e.render = function () { e.redraws++; }; e.renderView = e.renderMeta = e.keepSelection = e.setReady = none;' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n";

	$file = @tempnam(sys_get_temp_dir(), 'pgieside');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A change that leaves the document as it was makes no undo step and keeps
// what Redo would bring back: a colour input's closing change after its
// live ones, the same swatch pressed again.
function test_image_editor_side_panel_no_empty_undo_step()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var e = editor([{ id: 'l1', type: 'text', x: 0, y: 0, w: 9, h: 9, color: '#000000' }]), out = {};
var color = function (c, key) { e.change(function (doc) { doc.layers[0].color = c; }, key, !!key); };
color('#111111', 'c'); color('#222222', 'c'); color('#222222');
out.steps = e.history.past.length;
e.undo(); out.undone = e.doc.layers[0].color;
color('#000000'); out.redo = e.history.canRedo();
e.redo(); out.redone = e.doc.layers[0].color;
color('#333333', 'c'); color('#444444', 'c'); out.after = e.history.past.length;
e.undo(); out.back = e.doc.layers[0].color;
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('steps' => 1, 'undone' => '#000000', 'redo' => true, 'redone' => '#222222', 'after' => 2, 'back' => '#222222'), $r);
}

// The panel drawn again without the rest of the editor (a style set with no
// layer selected) gives the focus to the new copy of the control that had
// it, with a field's caret; the page body would take no key.
function test_image_editor_side_panel_focus_kept()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var e = editor(), out = {}, controls = ['Bold', 'Italic'], hid = '';
e.tool = 'demo'; e.dialog = new Node_('dialog'); e.panel = e.dialog.appendChild(new Node_('aside')); e.stage = e.dialog.appendChild(new Node_('main'));
e.modeSwitch = function () { return null; }; e.selected = function () { return []; };
Editor.panels.demo = function (body) {
	controls.forEach(function (name) { var b = document.createElement('button'); b.setAttribute('aria-label', name); b.hidden = (name === hid); body.appendChild(b); });
	var i = document.createElement('input'); i.setAttribute('aria-label', 'Find'); i.setAttribute('type', 'search'); i.value = 'lake'; body.appendChild(i);
};
var at = function () { return document.activeElement.getAttribute('aria-label') || document.activeElement.tagName; };
var named = function (name) { return e.panel.querySelectorAll('').filter(function (n) { return n.getAttribute('aria-label') === name; })[0]; };
e.holdPanelFocus(); e.renderPanel();
out.free = at();
named('Italic').focus(); e.renderPanel(); out.button = at(); out.fresh = document.activeElement === named('Italic');
named('Find').focus(); document.activeElement.setSelectionRange(2, 3); e.renderPanel(); out.field = [at(), document.activeElement.selectionStart, document.activeElement.selectionEnd];
named('Bold').focus(); hid = 'Bold'; e.renderPanel(); out.hidden = at(); hid = ''; e.renderPanel();
named('Bold').focus(); controls = []; e.renderPanel(); out.gone = at();
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('free' => 'BODY', 'button' => 'Italic', 'fresh' => true, 'field' => array('Find', 2, 3), 'hidden' => 'MAIN', 'gone' => 'MAIN'), $r);
}

// Adjust's Reset comes with the first value set and goes with the last one
// put back at 0, once the slider is let go and not under a drag.
function test_image_editor_side_panel_adjust_reset()
{
	$r = image_editor_side_panel_run(array('', '_adjust'), <<<'JS'
var e = editor(), out = [], row = null, first = true;
e.tool = 'adjust'; e.adjustTab = 'adjust';
X.slideRow = function (o) { if (first) { row = o; first = false; } return document.createElement('div'); };
var body = document.createElement('div');
e.adjustPanel(body);
var shown = function () { return body.all().some(function (n) { return (n.className === 'pgie-link') && !n.parentNode.hidden; }); };
var move = function (n) { row.input(n); var live = shown(); row.change(n); out.push([live, shown()]); };
out.push(shown());
move(20); move(30); move(0); move(0);
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(false, array(false, true), array(true, true), array(true, false), array(false, false)), $r);
}

// The free photos' search: words typed while a photo lands (which draws the
// panel again) stay in the field and are searched once; Escape clears a
// filled field and reaches the editor from an empty one, as Ctrl+S does.
function test_image_editor_side_panel_photo_search()
{
	$r = image_editor_side_panel_run(array('', '_layers', '_artboard', '_openverse'), <<<'JS'
var e = editor(), out = {}, timers = {}, n = 0, asked = [];
global.setTimeout = function (fn) { timers[++n] = fn; return n; };
global.clearTimeout = function (id) { delete timers[id]; };
var tick = function () { Object.keys(timers).forEach(function (id) { var fn = timers[id]; delete timers[id]; fn(); }); };
Editor.inits.forEach(function (fn) { fn.call(e); });
e.wordRow = function () { return document.createElement('div'); };
e.importApi = function () { return false; };
e.loadOpenverse = function () { asked.push(e.openverse.search || e.openverse.topic); };
var draw = function () { Editor.panels.photos.call(e, document.createElement('div')); return e.openverse.find; };
var f = draw();
asked = [];
f.value = 'moun'; f.fire('input');
f = draw(); out.kept = f.value;
f.value += 'tain'; f.fire('input');
tick(); out.asked = asked.slice(); out.shown = draw().value;
f = e.openverse.find; out.escape = !!f.fire('keydown', { key: 'Escape' }).stopped; out.save = !!f.fire('keydown', { key: 's', ctrlKey: true }).stopped;
f.value = ''; out.empty = !!f.fire('keydown', { key: 'Escape' }).stopped;
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('kept' => 'moun', 'asked' => array('mountain'), 'shown' => 'mountain', 'escape' => true, 'save' => false, 'empty' => false), $r);
}

// The tiles drawn again keep the focus on the tile that had it; More
// photos, hidden while the next page is asked, hands it to the last tile.
function test_image_editor_side_panel_photo_focus()
{
	$r = image_editor_side_panel_run(array('', '_layers', '_artboard', '_openverse'), <<<'JS'
var e = editor(), out = {}, st;
var photo = function (n) { return { id: 'p' + n, title: 'Photo ' + n, creator: 'Ann', thumb: 'https://a.test/t.png', source: 'pixabay' }; };
Editor.inits.forEach(function (fn) { fn.call(e); });
st = e.openverse; st.grid = document.createElement('div'); st.moreBtn = document.createElement('button'); st.madeBy = document.createElement('p');
st.photos = [photo(1), photo(2), photo(3)]; st.limit = 3; st.more = true;
var at = function () { return document.activeElement.getAttribute('title') || document.activeElement.tagName; };
e.drawOpenverse(); out.free = at();
st.grid.children[1].focus(); st.busy = 'p2'; e.drawOpenverse(); out.tile = at();
st.moreBtn.focus(); e.drawOpenverse(); out.more = document.activeElement === st.moreBtn;
st.status = 'searching'; st.wanted = 2; e.drawOpenverse(); out.asking = at();
st.status = ''; st.photos.push(photo(4)); st.limit = 4; e.drawOpenverse(); out.answered = at();
console.log(JSON.stringify(out));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('free' => 'BODY', 'tile' => 'Photo 2', 'more' => true, 'asking' => 'Photo 3', 'answered' => 'Photo 3'), $r);
}

// A typed number with its thousands marked is that number in both
// separators' panels; a decimal keeps the panel's meaning.
function test_image_editor_side_panel_thousands()
{
	$r = image_editor_side_panel_run(array(''), <<<'JS'
var p = function (s, sep) { var n = M.numParse(s, sep); return isNaN(n) ? null : n; };
console.log(JSON.stringify({ comma: [p('1.920', ','), p('1.920,5', ','), p('1.234.567', ','), p('1.5', ','), p('0.125', ','), p('12,5', ',')],
	point: [p('1,920', '.'), p('1,920.5', '.'), p('12,5', '.'), p('1.920', '.'), p('1,2,3', '.')] }));
JS
	);

	if ($r === null) {
		return;
	}

	// JSON has one kind of number: 1920 and 1920.0 read the same.
	pg_assert_same(array(1920, 1920.5, 1234567, 1.5, 0.125, 12.5), $r['comma']);
	pg_assert_same(array(1920, 1920.5, null, 1.92, null), $r['point']);
}

// A photo's canvas colour is one part of the Canvas panel, like the others:
// the colour control is a part already, so a part around it insets it twice.
function test_image_editor_side_panel_photo_canvas_colour_is_one_part()
{
	$r = image_editor_side_panel_run(array('', '_layers', '_artboard'), <<<'JS'
var e = editor(), body = document.createElement('div'), has = function (n, c) { return n.classList.contains(c); };
delete e.doc.artboard;
e.board = { anchor: [0.5, 0.5] };
e.boardBox = function () { return { x: 0, y: 0, w: 200, h: 100 }; };
e.boardFill = function () { return '#ffffff'; };
e.boardSection(body, false);
var parts = body.children.filter(function (n) { return has(n, 'pgie-part'); });
console.log(JSON.stringify({ parts: parts.length, inside: parts.filter(function (n) { return n.all().some(function (c) { return has(c, 'pgie-part'); }); }).length,
	colours: parts[1].all().some(function (c) { return has(c, 'pgie-colors'); }) }));
JS
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('parts' => 2, 'inside' => 0, 'colours' => true), $r);
}
