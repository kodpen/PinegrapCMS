<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's blend modes (the BLEND section of
 * assets/js/pg_image_editor_model.js and setBlend()/blendRow() of
 * pg_image_editor_layers.js, run under Node): a layer's and a group's
 * mode, the drawing order a blended group makes, the Blend row, and the
 * server leaving a blended group to a browser.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php';

// Runs $script with the model as M and L(id, grp, n) a 10 x 10 box; with
// $editor the core and layers parts loaded, fake() a bare editor on those
// layers and a stand-in document enough for el(). Answers the script's
// JSON, null without Node.
function image_editor_blend_node($script, $editor = false)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieblend');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'function Node(tag) { this.localName = tag; this.tagName = tag.toUpperCase(); this.childNodes = []; this.children = this.childNodes; this.attrs = {}; this.style = {}; this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; this.listeners = {}; }' . "\n"
		. 'Node.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };' . "\n"
		. 'Node.prototype.getAttribute = function (k) { return (k in this.attrs) ? this.attrs[k] : null; };' . "\n"
		. 'Node.prototype.removeAttribute = function (k) { delete this.attrs[k]; };' . "\n"
		. 'Node.prototype.appendChild = function (n) { this.childNodes.push(n); n.parentNode = this; return n; };' . "\n"
		. 'Node.prototype.addEventListener = function (k, fn) { this.listeners[k] = fn; };' . "\n"
		. 'Object.defineProperty(Node.prototype, "firstChild", { get: function () { return this.childNodes[0] || null; } });' . "\n"
		. 'Object.defineProperty(Node.prototype, "textContent", { get: function () { return this.text || ""; }, set: function (v) { this.text = String(v); this.childNodes = []; this.children = this.childNodes; } });' . "\n"
		. 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElement: function (t) { return new Node(t); }, createElementNS: function (ns, t) { return new Node(t); }, createTextNode: function (t) { var n = new Node("#text"); n.text = t; return n; } };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n"
		. 'function L(id, grp, extra) { var o = { id: id, type: "rect", x: 0, y: 0, w: 10, h: 10, rot: 0, opacity: 1 }; if (grp) { o.grp = grp; } return Object.assign(o, extra || {}); }' . "\n"
		. 'function shape(items) { return items.map(function (it) { return it.layer ? it.layer.id : { g: it.group, b: it.blend, k: shape(it.kids) }; }); }' . "\n";

	if ($editor) {
		foreach (array('', '_layers') as $part) {
			$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
		}

		$head .= 'var Editor = window.PgImageEditor.parts.Editor, none = function () {};' . "\n"
			. 'function fake(layers) {' . "\n"
			. ' var e = Object.create(Editor.prototype);' . "\n"
			. ' e.doc = M.newDocument({ width: 200, height: 100 }); e.doc.layers = layers; e.sel = []; e.steps = [];' . "\n"
			. ' e.change = function (fn, key) { this.steps.push(key || "step"); fn(this.doc); };' . "\n"
			. ' return e;' . "\n"
			. '}' . "\n"
			. 'function opts(row) { var s = row.childNodes[1]; return { label: row.childNodes[0].text, value: s.value, options: s.childNodes.map(function (o) { return [o.attrs.value, o.text || "", "disabled" in o.attrs]; }) }; }' . "\n";
	}

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A layer's blend is one of four modes; anything else reads as normal.
// Several layers share one mode or none (the row's dash).
function test_image_editor_blend_of()
{
	$r = image_editor_blend_node(
		'console.log(JSON.stringify({'
		. ' modes: ["multiply", "screen", "overlay", "soft-light"].map(function (b) { return M.blendOf({ blend: b }); }),'
		. ' odd: [M.blendOf({ blend: "difference" }), M.blendOf({ blend: 3 }), M.blendOf({}), M.blendOf(null), M.blendOf({ blend: "normal" })],'
		. ' shared: [M.blendShared([{ blend: "screen" }, { blend: "screen" }]), M.blendShared([{}, { blend: "x" }]), M.blendShared([{ blend: "screen" }, {}])]'
		. ' }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('multiply', 'screen', 'overlay', 'soft-light'), $r['modes'], 'the four modes');
	pg_assert_same(array('', '', '', '', ''), $r['odd'], 'an unknown or missing mode is normal');
	pg_assert_same(array('screen', '', null), $r['shared'], 'one mode, all normal, or a mix');
}

// Only a group with a blend of its own becomes an item drawn as one; the
// others pass through. Nested groups nest; the stack order stays.
function test_image_editor_blend_tree()
{
	$r = image_editor_blend_node(
		'var fx = { g1: { blend: "multiply" } }, inner = { g1: { blend: "multiply" }, g2: { blend: "screen" } };' . "\n"
		. 'console.log(JSON.stringify({'
		. ' flat: shape(M.blendTree([L("a", null, { blend: "screen" }), L("b", ["g0"]), L("c", ["g0"])])),'
		. ' group: shape(M.blendTree([L("a"), L("b", ["g1"], { gfx: fx }), L("c", ["g1"], { gfx: fx }), L("d")])),'
		. ' nested: shape(M.blendTree([L("a", ["g1", "g2"], { gfx: inner }), L("b", ["g1", "g2"], { gfx: inner }), L("c", ["g1"], { gfx: fx }), L("d", ["g3"]), L("e", ["g3"])])),'
		. ' through: shape(M.blendTree([L("a", ["g0", "g1"], { gfx: fx }), L("b", ["g0", "g1"], { gfx: fx }), L("c", ["g0"])])),'
		. ' unknown: shape(M.blendTree([L("a", ["g1"], { gfx: { g1: { blend: "hue" } } }), L("b", ["g1"], { gfx: { g1: { blend: "hue" } } })]))'
		. ' }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('a', 'b', 'c'), $r['flat'], 'layers and an unblended group stay flat');
	pg_assert_same(array('a', array('g' => 'g1', 'b' => 'multiply', 'k' => array('b', 'c')), 'd'), $r['group'], 'a blended group is one item in its place');
	pg_assert_same(array(array('g' => 'g1', 'b' => 'multiply', 'k' => array(array('g' => 'g2', 'b' => 'screen', 'k' => array('a', 'b')), 'c')), 'd', 'e'), $r['nested'], 'groups nest');
	pg_assert_same(array(array('g' => 'g1', 'b' => 'multiply', 'k' => array('a', 'b')), 'c'), $r['through'], 'a blended group inside an unblended one');
	pg_assert_same(array('a', 'b'), $r['unknown'], 'an unknown group mode is normal');
}

// A group's blend is kept on every member beside its opacity and keys,
// travels with a copy, and goes with Normal.
function test_image_editor_blend_group_fx()
{
	$r = image_editor_blend_node(
		'var ls = M.groupFxSet([L("a", ["g1"]), L("b", ["g1"]), L("c")], "g1", { blend: "overlay" }), out = {};' . "\n"
		. 'out.set = ls.map(function (l) { return l.gfx || null; });' . "\n"
		. 'out.fx = M.groupFx(ls, "g1").blend;' . "\n"
		. 'ls = M.groupFxSet(ls, "g1", { opacity: 0.5 }); out.both = ls[0].gfx;' . "\n"
		. 'var copy = M.groupCopy({ layers: ls }, [ls[0], ls[1]]); out.copy = copy.map(function (l) { return [l.grp[0], M.groupFx(copy, l.grp[0]).blend]; });' . "\n"
		. 'ls = M.groupFxSet(ls, "g1", { blend: "", opacity: 1 }); out.normal = ls.map(function (l) { return l.gfx || null; });' . "\n"
		. 'ls = M.groupFxSet(ls, "g1", { blend: "difference" }); out.bad = ls[0].gfx || null;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('g1' => array('blend' => 'overlay')), array('g1' => array('blend' => 'overlay')), null), $r['set'], 'on every member');
	pg_assert_same('overlay', $r['fx'], 'read back');
	pg_assert_same(array('g1' => array('opacity' => 0.5, 'blend' => 'overlay')), $r['both'], 'beside the opacity');
	pg_assert_same('overlay', $r['copy'][0][1], 'a copied group keeps its blend');
	pg_assert_true($r['copy'][0][0] !== 'g1', 'under a new group id');
	pg_assert_same(array(null, null, null), $r['normal'], 'Normal leaves nothing');
	pg_assert_same(null, $r['bad'], 'an unknown mode is not stored');
}

// setBlend(): a layer's own, a picked group's own, Normal deletes it; one
// undo step each. The Blend row shows the shared mode or a dash.
function test_image_editor_blend_editor()
{
	$r = image_editor_blend_node(
		'var e = fake([L("a"), L("b"), L("c", ["g1"]), L("d", ["g1"])]), out = {}, pick = function (ids) { return e.doc.layers.filter(function (l) { return ids.indexOf(l.id) >= 0; }); };' . "\n"
		. 'e.setBlend(pick(["a"]), "multiply"); out.one = e.doc.layers.map(function (l) { return l.blend || ""; });' . "\n"
		. 'out.rowMixed = opts(e.blendRow(pick(["a", "b"]), ""));' . "\n"
		. 'e.setBlend(pick(["a", "b"]), "soft-light"); out.two = e.doc.layers.map(function (l) { return l.blend || ""; });' . "\n"
		. 'out.rowOne = opts(e.blendRow(pick(["a", "b"]), "")).value;' . "\n"
		. 'e.setBlend(pick(["a"]), ""); out.normal = Object.prototype.hasOwnProperty.call(e.doc.layers[0], "blend");' . "\n"
		. 'e.setBlend(pick(["c", "d"]), "screen"); out.group = [e.doc.layers[2].blend || "", e.doc.layers[2].gfx, e.doc.layers[3].gfx];' . "\n"
		. 'out.rowGroup = opts(e.blendRow(pick(["c", "d"]), "g1")).value;' . "\n"
		. 'e.setBlend(pick(["b"]), "hue"); out.bad = Object.prototype.hasOwnProperty.call(e.doc.layers[1], "blend");' . "\n"
		. 'out.steps = e.steps.length;' . "\n"
		. 'console.log(JSON.stringify(out));',
		true
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('multiply', '', '', ''), $r['one'], 'a layer\'s own');
	pg_assert_same('-', $r['rowMixed']['value'], 'a dash for a mix');
	pg_assert_same(array('-', "\u{2014}", true), $r['rowMixed']['options'][0], 'the dash cannot be chosen');
	pg_assert_same(array('', 'multiply', 'screen', 'overlay', 'soft-light'), array_map(function ($o) { return $o[0]; }, array_slice($r['rowMixed']['options'], 1)), 'Normal and the four modes');
	pg_assert_same(array('soft-light', 'soft-light', '', ''), $r['two'], 'every picked layer');
	pg_assert_same('soft-light', $r['rowOne'], 'their one mode');
	pg_assert_false($r['normal'], 'Normal deletes the field');
	pg_assert_same(array('', array('g1' => array('blend' => 'screen')), array('g1' => array('blend' => 'screen'))), $r['group'], 'a picked group\'s own');
	pg_assert_same('screen', $r['rowGroup'], 'the row shows the group\'s');
	pg_assert_false($r['bad'], 'an unknown mode reads as normal');
	pg_assert_same(5, $r['steps'], 'one undo step a choice');
}

// The server's drawing does not mix modes: a layer's blend is an unknown
// field, a group's blend in gfx is refused too.
function test_image_editor_blend_server_draw()
{
	pg_assert_false(pg_image_draw_known(array('type' => 'rect', 'blend' => 'multiply'), array()), 'a layer\'s blend');
	pg_assert_true(pg_image_draw_known(array('type' => 'rect', 'grp' => array('g1'), 'gfx' => array('g1' => array('opacity' => 0.5))), array()), 'a group\'s opacity');
	pg_assert_false(pg_image_draw_known(array('type' => 'rect', 'grp' => array('g1'), 'gfx' => array('g1' => array('blend' => 'screen'))), array()), 'a group\'s blend');
}
