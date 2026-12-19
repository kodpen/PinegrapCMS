<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's clipping mask (the CLIPMASK section of
 * assets/js/pg_image_editor_model.js, run under Node): Make clipping mask
 * marking the topmost layer of a new group, Release putting the layers
 * back, the mark following tidy, copy and delete, a press passing through
 * what a mask hides, the layers list's rows, the bars' and the menu's
 * commands, and the server leaving a clipped document to a browser.
 * Skipped where there is no Node.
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

// Runs $script with the model as M, L(id, type, n, grp) a 50 x 50 layer at
// x = 10 * n and marks(list) each layer's [id, grp, clipMask]; with $editor
// the core, the layers part and the menu loaded and fake(layers) a bare
// editor on them. Answers the script's JSON, null without Node.
function image_editor_clip_mask_node($script, $editor = false)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieclm');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n"
		. 'function L(id, type, n, grp) { var o = { id: id, type: type, x: 10 * (n || 0), y: 10, w: 50, h: 50, rot: 0, opacity: 1 }; if (grp) { o.grp = grp; } return o; }' . "\n"
		. 'function marks(list) { return list.map(function (l) { return [l.id, l.grp || null, l.clipMask || null]; }); }' . "\n";

	if ($editor) {
		foreach (array('', '_layers', '_menu') as $part) {
			$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
		}

		$head .= 'var Editor = window.PgImageEditor.parts.Editor, none = function () {};' . "\n"
			. 'function fake(layers) {' . "\n"
			. ' var e = Object.create(Editor.prototype);' . "\n"
			. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
			. ' e.doc = M.newDocument({ width: 200, height: 100 }); e.doc.layers = layers;' . "\n"
			. ' e.tool = "select"; e.sel = []; e.view = { k: 1, x: 0, y: 0 }; e.ready = true; e.steps = 0; e.tools = { list: ["select"] };' . "\n"
			. ' e.render = e.renderView = e.renderPanel = none; e.change = function (fn) { this.steps++; fn(this.doc); };' . "\n"
			. ' e.actionState = function () { return { layers: this.sel.length, free: this.sel.length, picture: false, area: false, can: {} }; };' . "\n"
			. ' return e;' . "\n"
			. '}' . "\n";
	}

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Make groups the selection and marks its topmost layer as the mask; only a
// shape, a path or a text on top makes one; Release puts the layers back
// as they were.
function test_image_editor_clip_mask_make_and_release()
{
	$r = image_editor_clip_mask_node(
		'var a = [L("pic", "image", 0), L("x", "rect", 1), L("shape", "ellipse", 2)], out = {};' . "\n"
		. 'var c = M.clipMake(a, ["pic", "shape"], "g1"); out.made = marks(c);' . "\n"
		. 'out.text = !!M.clipMake([L("p", "image"), L("t", "text", 1)], ["p", "t"], "g1");' . "\n"
		. 'var v = L("v", "path", 1); v.closed = true; out.path = !!M.clipMake([L("p", "image"), v], ["p", "v"], "g1");' . "\n"
		. 'out.openPath = M.clipMake([L("p", "image"), L("o", "path", 1)], ["p", "o"], "g1");' . "\n"
		. 'out.imageTop = M.clipMake([L("s", "rect"), L("p", "image", 1)], ["s", "p"], "g1");' . "\n"
		. 'out.lineTop = M.clipMake([L("p", "image"), L("l", "line", 1)], ["p", "l"], "g1");' . "\n"
		. 'out.one = M.clipMake(a, ["shape"], "g1");' . "\n"
		. 'out.masks = M.clipMasks(c, c[1]).map(function (l) { return l.id; }); out.maskOfMask = M.clipMasks(c, c[2]).length;' . "\n"
		. 'out.isMask = [M.clipIsMask(c[2]), M.clipIsMask(c[1]), M.clipIsMask(c[0])];' . "\n"
		. 'out.of = [M.clipOfSelection(c, ["pic", "shape"]), M.clipOfSelection(c, ["pic"]), M.clipOfSelection(c, ["x"])];' . "\n"
		. 'out.can = [M.clipCan(a, ["pic", "shape"]), M.clipCan(c, ["pic", "shape"]), M.clipCan(c, ["pic"])];' . "\n"
		. 'out.released = marks(M.clipRelease(c, "g1")); out.ungrouped = marks(M.groupBreak(c, "g1"));' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('x', null, null), array('pic', array('g1'), null), array('shape', array('g1'), 'g1')), $r['made'], 'the picture and the shape grouped where the shape lay, the shape marked');
	pg_assert_true($r['text'], 'a text masks');
	pg_assert_true($r['path'], 'a closed path masks');
	pg_assert_same(null, $r['openPath'], 'an open path makes no mask');
	pg_assert_same(null, $r['imageTop'], 'a picture on top makes no mask');
	pg_assert_same(null, $r['lineTop'], 'a line on top makes no mask');
	pg_assert_same(null, $r['one'], 'one layer makes no mask');
	pg_assert_same(array('shape'), $r['masks'], 'the picture is drawn inside the shape');
	pg_assert_same(0, $r['maskOfMask'], 'the mask clips no layer of its own');
	pg_assert_same(array(true, false, false), $r['isMask'], 'only the shape is a mask');
	pg_assert_same(array('g1', 'g1', ''), $r['of'], 'Release from the group or a member of it');
	pg_assert_same(array(array('make' => true, 'release' => false), array('make' => false, 'release' => true), array('make' => false, 'release' => true)), $r['can'], 'what is offered');
	pg_assert_same(array(array('x', null, null), array('pic', null, null), array('shape', null, null)), $r['released'], 'Release puts the layers back unmarked');
	pg_assert_same($r['released'], $r['ungrouped'], 'Ungroup releases the mask too');
}

// The mark follows its group: a copy gets the copied group's id, a delete
// that ends the group drops it, a nested mask clips inside the outer one.
function test_image_editor_clip_mask_copy_delete_nest()
{
	$r = image_editor_clip_mask_node(
		'var c = M.clipMake([L("pic", "image"), L("shape", "rect", 1)], ["pic", "shape"], "g1"), out = {};' . "\n"
		. 'out.copy = marks(M.groupCopy({ layers: c }, c));' . "\n"
		. 'out.copyMask = marks(M.groupCopy({ layers: c }, [c[1]]));' . "\n"
		. 'out.picGone = marks(M.groupTidy([c[1]]));' . "\n"
		. 'out.maskGone = marks(M.groupTidy([c[0]]));' . "\n"
		. 'var n = M.clipMake(c.concat([L("star", "star", 2)]), ["pic", "shape", "star"], "g2");' . "\n"
		. 'out.nest = marks(n); out.nestMasks = M.clipMasks(n, n[0]).map(function (l) { return l.id; });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('pic', array('g2'), null), array('shape', array('g2'), 'g2')), $r['copy'], 'a copy is a clipping group of its own');
	pg_assert_same(array(array('shape', null, null)), $r['copyMask'], 'the mask copied alone is a plain shape');
	pg_assert_same(array(array('shape', null, null)), $r['picGone'], 'the shape left alone is drawn again');
	pg_assert_same(array(array('pic', null, null)), $r['maskGone'], 'the picture left alone is not clipped');
	pg_assert_same(array(array('pic', array('g2', 'g1'), null), array('shape', array('g2', 'g1'), 'g1'), array('star', array('g2'), 'g2')), $r['nest'], 'a clipping group clipped again');
	pg_assert_same(array('star', 'shape'), $r['nestMasks'], 'the picture inside both masks, the outermost first');
}

// A press passes through the mask and what it hides; the layers list
// marks the mask's row and the clipping group's.
function test_image_editor_clip_mask_hit_and_rows()
{
	$r = image_editor_clip_mask_node(
		'var c = M.clipMake([L("pic", "image", 0), L("shape", "rect", 3)], ["pic", "shape"], "g1"), out = {};' . "\n"
		. 'var hit = function (x, y) { var l = M.hitLayer({ layers: c }, x, y, 0); return l ? l.id : null; };' . "\n"
		. 'out.hits = [hit(40, 30), hit(10, 30), hit(70, 30)];' . "\n"
		. 'out.rows = M.groupRows(c, { g1: true });' . "\n"
		. 'out.plain = M.groupRows(M.groupMake([L("a", "rect"), L("b", "rect", 1)], ["a", "b"], "g1"), { g1: true });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('pic', null, null), $r['hits'], 'inside both: the picture; the picture outside the shape or the shape alone: nothing');
	pg_assert_same(array(
		array('group' => 'g1', 'depth' => 0, 'count' => 2, 'open' => true, 'clip' => true),
		array('id' => 'shape', 'depth' => 1, 'mask' => true),
		array('id' => 'pic', 'depth' => 1),
	), $r['rows'], 'the clipping group and its mask marked');
	pg_assert_false(isset($r['plain'][0]['clip']), 'a plain group is no clipping group');
}

// What a save's canvas cuts with: the mask's shape solid and opaque, its
// own look left out; a text keeps its letters and its box.
function test_image_editor_clip_mask_solid()
{
	$r = image_editor_clip_mask_node(
		'var s = L("s", "star", 0, ["g1"]); s.clipMask = "g1"; s.fill = "none"; s.color = "#ff0000"; s.stroke = 6; s.opacity = 0.4; s.shadow = { color: "#000" }; s.grad = { kind: "linear" }; s.erase = [{ w: 1, h: 1, r: 1, pts: [[0, 0]] }];' . "\n"
		. 'var t = L("t", "text", 0, ["g1"]); t.clipMask = "g1"; t.text = "Hi"; t.color = "#00ff00"; t.bg = "#ffffff"; t.outline = { color: "#000", width: 0.1 };' . "\n"
		. 'console.log(JSON.stringify({ shape: M.clipSolid(s), text: M.clipSolid(t), kept: s.fill }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('id' => 's', 'type' => 'star', 'x' => 0, 'y' => 10, 'w' => 50, 'h' => 50, 'rot' => 0, 'opacity' => 1, 'fill' => 'solid', 'color' => '#000000', 'stroke' => 0), $r['shape'], 'the shape solid, nothing else of its look');
	pg_assert_same(array('id' => 't', 'type' => 'text', 'x' => 0, 'y' => 10, 'w' => 50, 'h' => 50, 'rot' => 0, 'opacity' => 1, 'text' => 'Hi', 'color' => '#000000', 'bg' => '#000000'), $r['text'], 'the text\'s letters and box solid');
	pg_assert_same('none', $r['kept'], 'the layer itself is left as it was');
}

// The bars and the context menu offer Make and Release as the state says.
function test_image_editor_clip_mask_commands()
{
	$r = image_editor_clip_mask_node(
		'var names = function (list) { return list.map(function (a) { return a.name; }); }, out = {};' . "\n"
		. 'out.object = names(M.actionList({ place: "object", layers: 2, free: 2, clipMake: true }));' . "\n"
		. 'out.objectRelease = names(M.actionList({ place: "object", layers: 2, free: 2, ungroup: true, clipRelease: true }));' . "\n"
		. 'out.phone = names(M.actionList({ place: "stage", layers: 2, free: 2, clipMake: true }));' . "\n"
		. 'out.menu = M.menuList({ layers: 2, free: 2, can: {}, clipMake: true }).filter(function (i) { return /^clipMask/.test(i.name || ""); }).map(function (i) { return [i.name, !!i.off]; });' . "\n"
		. 'out.none = M.menuList({ layers: 2, free: 2, can: {} }).filter(function (i) { return /^clipMask/.test(i.name || ""); }).length;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('clipMaskMake', 'duplicate', 'remove', 'lock', 'more'), $r['object'], 'over the object');
	pg_assert_same(array('ungroup', 'clipMaskRelease', 'duplicate', 'remove', 'lock', 'more'), $r['objectRelease'], 'over a clipping group');
	pg_assert_true(in_array('clipMaskMake', $r['phone'], true), 'on the phone\'s bar');
	pg_assert_same(array(array('clipMaskMake', false), array('clipMaskRelease', true)), $r['menu'], 'the menu, Release off');
	pg_assert_same(0, $r['none'], 'not in the menu when neither works');
}

// A save's document carries the mark; the server leaves it to a browser,
// with the mask hidden too.
function test_image_editor_clip_mask_server_draw()
{
	$rect = array('type' => 'rect', 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 20, 'color' => '#ff0000', 'fill' => 'solid', 'stroke' => 0);
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png', 'jpeg', 'webp'), 'paused' => 0, 'engine' => 'test');
	$doc = function ($layers) {
		return array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => $layers);
	};
	$member = array_merge($rect, array('grp' => array('g1')));
	$mask = array_merge($rect, array('x' => 20, 'grp' => array('g1'), 'clipMask' => 'g1'));

	pg_assert_same('kind', pg_image_draw_plan($doc(array($member, $mask)), $can)['error'], 'a clipped document is a browser\'s');
	pg_assert_same('kind', pg_image_draw_plan($doc(array($member, array_merge($mask, array('hidden' => true)))), $can)['error'], 'a hidden mask still clips');
	pg_assert_same('', pg_image_draw_plan($doc(array($member, array_merge($mask, array('clipMask' => '')))), $can)['error'], 'no mark: drawn by the server');
}

// On the editor: Make and Release are one undo step each and keep the
// layers picked; the menu offers them; the save's canvas paints no mask and
// the clipped layer through clipPaint(); the stage draws no mask.
function test_image_editor_clip_mask_editor()
{
	$r = image_editor_clip_mask_node(
		'var painted = [], seen = []; Editor.layerTypes.rect = { node: function (l) { seen.push(l.id); return { id: l.id }; }, paint: function (g, l) { painted.push(l.id); } };' . "\n"
		. 'Editor.layerTypes.image.paint = Editor.layerTypes.rect.paint; Editor.layerTypes.image.node = Editor.layerTypes.rect.node;' . "\n"
		. 'var e = fake([L("pic", "image", 0), L("shape", "rect", 2)]), out = {};' . "\n"
		. 'e.sel = ["pic", "shape"]; out.state = e.clipMaskState(); out.made = e.clipMaskMake(); out.marks = marks(e.doc.layers); out.sel = e.sel.slice(); out.steps = e.steps;' . "\n"
		. 'out.menu = M.menuList(e.menuState({ at: "stage" })).filter(function (i) { return /^clipMask/.test(i.name || ""); }).map(function (i) { return i.name + (i.off ? "-" : ""); });' . "\n"
		. 'var g = { save: none, restore: none, setTransform: none, globalAlpha: 1 };' . "\n"
		. 'e.clipPaint = function (to, masks, draw) { painted.push("clip:" + masks.map(function (m) { return m.id; }).join()); draw(to); };' . "\n"
		. 'e.paintLayers(g, { x: 0, y: 0, w: 200, h: 100 }, 200, 100); out.painted = painted;' . "\n"
		. 'out.maskNode = e.layerNode(e.doc.layers[1]);' . "\n"
		. 'e.sel = ["pic"]; e.steps = 0; out.released = e.clipMaskRelease(); out.after = marks(e.doc.layers); out.steps2 = e.steps; out.none = e.clipMaskRelease();' . "\n"
		. 'console.log(JSON.stringify(out));',
		true
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('make' => true, 'release' => false), $r['state'], 'Make offered for a picture under a shape');
	pg_assert_true($r['made'], 'made');
	pg_assert_same(array(array('pic', array('g1'), null), array('shape', array('g1'), 'g1')), $r['marks'], 'the shape clips the picture');
	pg_assert_same(array('pic', 'shape'), $r['sel'], 'the clipping group stays picked');
	pg_assert_same(1, $r['steps'], 'one undo step');
	pg_assert_same(array('clipMaskMake-', 'clipMaskRelease'), $r['menu'], 'the menu: Release on, Make off');
	pg_assert_same(array('clip:shape', 'pic'), $r['painted'], 'the picture painted inside the shape, the shape not painted');
	pg_assert_same(null, $r['maskNode'], 'the stage draws no mask');
	pg_assert_true($r['released'], 'released from a member');
	pg_assert_same(array(array('pic', null, null), array('shape', null, null)), $r['after'], 'the layers back as they were');
	pg_assert_same(1, $r['steps2'], 'one undo step');
	pg_assert_false($r['none'], 'nothing to release');
}

// A layer drawn from a list other than the open scene's (a closed scene's
// card, a design page's tile) finds its masks in that list: the card cuts
// as the stage does (#16830).
function test_image_editor_clip_mask_drawn_list()
{
	$r = image_editor_clip_mask_node(
		'function N(name) { return { localName: name, attrs: {}, childNodes: [], nodeType: 1, setAttribute: function (k, v) { this.attrs[k] = v; }, getAttribute: function (k) { return this.attrs[k] || ""; }, removeAttribute: function (k) { delete this.attrs[k]; }, appendChild: function (c) { this.childNodes.push(c); return c; }, cloneNode: function () { var c = N(this.localName); c.attrs = Object.assign({}, this.attrs); return c; } }; }' . "\n"
		. 'document.createElementNS = function (ns, name) { return N(name); };' . "\n"
		. 'function names(n) { return n ? [n.localName + (n.attrs["clip-path"] ? "[clip]" : "")].concat(n.childNodes.map(names)) : null; }' . "\n"
		. 'Editor.layerTypes.rect = { node: function (l) { var n = N("rect"); n.attrs.id = l.id; return n; } }; Editor.layerTypes.image.node = Editor.layerTypes.rect.node;' . "\n"
		. 'var closed = M.clipMake([L("pic", "image", 0), L("shape", "rect", 2)], ["pic", "shape"], "g1"), out = {};' . "\n"
		. 'var e = fake([L("other", "rect", 1)]);' . "\n"
		. 'out.card = names(e.layerNode(M.groupLook(closed[0]), closed));' . "\n"
		. 'out.cardMask = e.layerNode(closed[1], closed);' . "\n"
		. 'out.open = names(e.layerNode(closed[0]));' . "\n"
		. 'e.doc.layers = closed; out.stage = names(e.layerNode(closed[0]));' . "\n"
		. 'console.log(JSON.stringify(out));',
		true
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('g', array('clipPath', array('rect')), array('g[clip]', array('rect'))), $r['card'], 'the closed scene\'s picture drawn inside its shape');
	pg_assert_same(null, $r['cardMask'], 'the closed scene\'s mask not drawn');
	pg_assert_same($r['stage'], $r['card'], 'the card cuts as the stage does');
	pg_assert_same(array('rect'), $r['open'], 'without the list, the open scene\'s masks are read');
}

// A copy made inside a clipping group (duplicate, copy and paste) stays in
// it under its mask, so it is still clipped; a copy of the mask, or of the
// whole group, goes on top outside as before.
function test_image_editor_clip_mask_copy_stays_in()
{
	$r = image_editor_clip_mask_node(
		'var start = function () { var c = M.clipMake([L("pic", "image", 0), L("pic2", "image", 1), L("shape", "rect", 2)], ["pic", "pic2", "shape"], "g1"); c[0].gfx = { g1: { opacity: 0.5 } }; c[1].gfx = { g1: { opacity: 0.5 } }; c[2].gfx = { g1: { opacity: 0.5 } }; return fake(c); }, out = {};' . "\n"
		. 'var e = start(); e.sel = ["pic"]; e.addLayers(e.selected(), 10); out.dup = marks(e.doc.layers); out.dupMasks = M.clipMasks(e.doc.layers, e.doc.layers[2]).map(function (l) { return l.id; }); out.dupLook = e.doc.layers[2].gfx; out.sel = e.sel.length;' . "\n"
		. 'e = start(); e.sel = ["pic"]; var clip = e.selected().map(M.clone); e.addLayers(clip, 10); out.paste = marks(e.doc.layers);' . "\n"
		. 'e = start(); e.sel = ["shape"]; e.addLayers(e.selected(), 10); out.mask = marks(e.doc.layers);' . "\n"
		. 'e = start(); e.sel = ["pic", "pic2", "shape"]; e.addLayers(e.selected(), 10); out.whole = marks(e.doc.layers).map(function (m) { return m[2] ? "mask" : (m[1] ? "in" : "out"); });' . "\n"
		. 'console.log(JSON.stringify(out));',
		true
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(4, count($r['dup']), 'one copy');
	pg_assert_same(array('g1'), $r['dup'][2][1], 'the copy stays in the clipping group');
	pg_assert_same(array('shape', array('g1'), 'g1'), $r['dup'][3], 'the mask stays the group\'s topmost layer');
	pg_assert_same(array('shape'), $r['dupMasks'], 'the copy is clipped by the shape');
	pg_assert_same(array('g1' => array('opacity' => 0.5)), $r['dupLook'], 'the copy keeps the group\'s look');
	pg_assert_same(1, $r['sel'], 'the copy is picked');
	pg_assert_same(array('g1'), $r['paste'][2][1], 'a pasted copy stays in the clipping group');
	pg_assert_same(null, $r['mask'][3][1], 'a copy of the mask alone goes on top, outside the group');
	pg_assert_same(null, $r['mask'][3][2], 'and is no mask');
	pg_assert_same(array('in', 'in', 'mask', 'in', 'in', 'mask'), $r['whole'], 'a copy of the whole group is a new clipping group');
}
