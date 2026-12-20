<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's layout grids: the grids file (twelve grids
 * that tile their box), the cells laid in a box inside the margin with the
 * gap and the corners, a group laid again (a slider, a resize, a moved
 * group, a deleted frame) with its pictures kept, another grid, ungroup and
 * copy, the server leaving the field to a browser, and the Layouts chip on
 * an editor (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and the shipped grids file as L and
// answers its JSON; null without Node.
function image_editor_layout_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgielayout');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var L = JSON.parse(require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/canvas/layouts.json') . ', "utf8"));' . "\n"
		. 'var near = function (a, b) { return Math.abs(a - b) < 0.05; };' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The shipped file: twelve grids, six bento then six collage, each passing
// the check whole and tiling its box (the cells' areas make 1, none
// overlaps); a broken entry is left out.
function test_image_editor_layout_grids_file()
{
	$r = image_editor_layout_node(
		'var g = M.layoutGrids(L), out = { count: L.layouts.length, kept: g.length, kinds: g.map(function (x) { return x.kind; }), tiled: [], keys: Object.keys(g[0]) };'
		. 'g.forEach(function (x) { var a = 0, over = 0; x.cells.forEach(function (p, i) { a += p[2] * p[3]; x.cells.forEach(function (q, j) {'
		. ' var w = Math.min(p[0] + p[2], q[0] + q[2]) - Math.max(p[0], q[0]), h = Math.min(p[1] + p[3], q[1] + q[3]) - Math.max(p[1], q[1]); if ((i < j) && (w > 1e-6) && (h > 1e-6)) { over++; } }); });'
		. ' out.tiled.push(near(a, 1) && !over); });'
		. 'out.bad = M.layoutGrids({ layouts: [{ id: "A", kind: "bento", cells: [[0, 0, 1, 1], [0, 0, 1, 1]] }, { id: "a", kind: "grid", cells: [[0, 0, 1, 1], [0, 0, 1, 1]] },'
		. ' { id: "b", kind: "bento", cells: [[0, 0, 1, 1]] }, { id: "c", kind: "bento", cells: [[0, 0, 0.7, 1], [0.5, 0, 0.6, 1]] }, { id: "d", kind: "collage", cells: [[0, 0, 0.5, 1], [0.5, 0, 0.5, 1]] },'
		. ' { id: "d", kind: "collage", cells: [[0, 0, 0.5, 1], [0.5, 0, 0.5, 1]] }] }).map(function (x) { return x.id; });'
		. 'out.none = M.layoutGrids(null).length;'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(12, $r['count'], 'twelve grids shipped');
	pg_assert_same(12, $r['kept'], 'each passes the check');
	pg_assert_same(array_merge(array_fill(0, 6, 'bento'), array_fill(0, 6, 'collage')), $r['kinds'], 'six bento, then six collage');
	pg_assert_same(array_fill(0, 12, true), $r['tiled'], 'every grid tiles its box');
	pg_assert_same(array('id', 'kind', 'cells'), $r['keys'], 'a grid is an id, a kind and its cells');
	pg_assert_same(array('d'), $r['bad'], 'a bad id, kind, cell count, a cell past the box and a second id are left out');
	pg_assert_same(0, $r['none'], 'no file, no grids');
}

// Every grid laid in a 1000 x 500 box (the shorter side 500, so a
// thousandth is half a pixel): the cells lie inside the margin, touch its
// edge where the grid does, neighbours stand the gap apart, and each corner
// is the radius held to half the cell's shorter side.
function test_image_editor_layout_cells()
{
	$r = image_editor_layout_node(
		'var box = { x: 0, y: 0, w: 1000, h: 500 }, out = { inside: [], edges: [], gaps: [], corners: [] };'
		. 'M.layoutGrids(L).forEach(function (g) {'
		. ' var c = M.layoutCells(box, { cells: g.cells, gap: 40, radius: 60, margin: 80, side: 500 }), ok = true, gap = true, r = true;'
		. ' c.forEach(function (a, i) { ok = ok && (a.x >= 40 - 1e-6) && (a.y >= 40 - 1e-6) && (a.x + a.w <= 960 + 1e-6) && (a.y + a.h <= 460 + 1e-6);'
		. '  r = r && near(a.r, Math.min(30, a.w / 2, a.h / 2));'
		. '  c.forEach(function (b, j) { var f = g.cells[i], h = g.cells[j];'
		. '   if (Math.abs(f[0] + f[2] - h[0]) < 1e-6) { gap = gap && near(b.x - (a.x + a.w), 20); }'
		. '   if (Math.abs(f[1] + f[3] - h[1]) < 1e-6) { gap = gap && near(b.y - (a.y + a.h), 20); } }); });'
		. ' out.inside.push(ok); out.gaps.push(gap); out.corners.push(r);'
		. ' out.edges.push(near(Math.min.apply(null, c.map(function (a) { return a.x; })), 40) && near(Math.max.apply(null, c.map(function (a) { return a.x + a.w; })), 960)'
		. '  && near(Math.min.apply(null, c.map(function (a) { return a.y; })), 40) && near(Math.max.apply(null, c.map(function (a) { return a.y + a.h; })), 460)); });'
		. 'out.quad = M.layoutCells(box, { cells: L.layouts[0].cells, gap: 0, radius: 0, margin: 0 });'
		. 'out.held = M.layoutValues({ gap: 900, radius: -4, margin: "x" });'
		. 'out.round = M.layoutPath(100, 50, 10); out.square = M.layoutPath(100, 50, 0);'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array_fill(0, 12, true), $r['inside'], 'each grid\'s cells lie inside the margin');
	pg_assert_same(array_fill(0, 12, true), $r['edges'], 'and reach its edges');
	pg_assert_same(array_fill(0, 12, true), $r['gaps'], 'neighbours stand the gap apart');
	pg_assert_same(array_fill(0, 12, true), $r['corners'], 'the corners are the radius, held to half the cell');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 500, 'h' => 250, 'r' => 0), $r['quad'][0], 'no gap and no margin: the box in quarters');
	pg_assert_same(array('gap' => 100, 'radius' => 0, 'margin' => 40), $r['held'], 'values held to their ranges, a word taken as the start');
	pg_assert_true((bool) preg_match('/^M[0-9 .HVCZ-]+$/', $r['round']), 'a rounded cell is lines and curves');
	pg_assert_same('M0 0 H100 V50 H0 Z', $r['square'], 'a square one is four lines');
}

// A laid group of three frames, the first holding a picture: a slider lays
// it again in the same outer box (a margin grows inward), a resize lays it
// in the new box instead of scaling (the gap stays), a moved group and one
// with a frame deleted are laid where they are; the picture stays.
function test_image_editor_layout_lay_again()
{
	$r = image_editor_layout_node(
		'var grid = { id: "bento-feature", kind: "bento", cells: [[0, 0, 0.6, 1], [0.6, 0, 0.4, 0.5], [0.6, 0.5, 0.4, 0.5]] };'
		. 'var f = M.layoutFrames(grid, { x: 0, y: 0, w: 1000, h: 500 }, { gap: 40, radius: 20, margin: 40 }, 500, "g1");'
		. 'f.forEach(function (l, i) { l.id = "l" + i; }); f[0] = M.frameFill(f[0], { src: "/a.jpg", w: 800, h: 600 }); f[0].fx = 0.5; f[0].zoom = 2;'
		. 'var out = { first: f[1], of: M.layoutOf(f, "g1"), picked: M.layoutPicked(f, ["l0", "l1", "l2"]), part: M.layoutPicked(f, ["l0"]) };'
		. 'var g = M.layoutLay(f, "g1", { gap: 80, margin: 100 }, 500);'
		. 'out.slider = { x0: g[0].x, right: g[1].x + g[1].w, gap: g[1].x - (g[0].x + g[0].w), of: M.layoutOf(g, "g1"), src: g[0].src, fx: g[0].fx, zoom: g[0].zoom };'
		. 'var s = M.layoutLay(f, "g1", {}, 500, { x: 20, y: 20, w: 600, h: 460 });'
		. 'out.resize = { x0: s[0].x, right: s[1].x + s[1].w, gap: s[1].x - (s[0].x + s[0].w), w1: s[1].w, h1: s[1].h, vw: s[1].vw, d: s[1].d === M.layoutPath(s[1].w, s[1].h, 10), src: s[0].src };'
		. 'var moved = f.map(function (l) { var c = M.clone(l); c.x += 100; c.y += 30; return c; });'
		. 'var mv = M.layoutLay(moved, "g1", {}, 500); out.moved = [mv[0].x, mv[0].y, mv[1].x + mv[1].w];'
		. 'var gone = M.layoutLay(f.slice(0, 2), "g1", {}, 500); out.gone = [gone[0].x, gone[0].y, gone[0].w, gone[1].x, gone[1].w, gone[1].h];'
		. 'out.before = [f[0].x, f[0].y, f[0].w, f[1].x, f[1].w, f[1].h];'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('frame', $r['first']['type'], 'a laid cell is a photo frame');
	pg_assert_same(array('g1'), $r['first']['grp'], 'in the group');
	pg_assert_same(array('g' => 'g1', 'id' => 'bento-feature', 'cell' => array(0.6, 0, 0.4, 0.5), 'gap' => 40, 'radius' => 20, 'margin' => 40), $r['first']['layout'], 'keeping its layout and its cell');
	pg_assert_same(array('x' => 608, 'y' => 20, 'w' => 372, 'h' => 220), array_intersect_key($r['first'], array('x' => 1, 'y' => 1, 'w' => 1, 'h' => 1)), 'laid inside the margin of 20 px with a gap of 20 px');
	pg_assert_same(array('id' => 'bento-feature', 'gap' => 40, 'radius' => 20, 'margin' => 40), $r['of'], 'the group\'s layout');
	pg_assert_same('g1', $r['picked'], 'the whole group picks the layout');
	pg_assert_same('', $r['part'], 'one frame of it does not');
	pg_assert_same(50, $r['slider']['x0'], 'a margin of 100 grows inward from the same outer box');
	pg_assert_same(950, $r['slider']['right'], 'on both sides');
	pg_assert_same(40, $r['slider']['gap'], 'the new gap');
	pg_assert_same(array('id' => 'bento-feature', 'gap' => 80, 'radius' => 20, 'margin' => 100), $r['slider']['of'], 'kept on the frames');
	pg_assert_same(array('/a.jpg', 0.5, 2), array($r['slider']['src'], $r['slider']['fx'], $r['slider']['zoom']), 'the picture and its place are kept');
	pg_assert_same(20, $r['resize']['x0'], 'a resize lays in the new box');
	pg_assert_same(620, $r['resize']['right'], 'to its right edge');
	pg_assert_same(20, $r['resize']['gap'], 'the gap is not scaled');
	pg_assert_same(array(228, 220, 228), array($r['resize']['w1'], $r['resize']['h1'], $r['resize']['vw']), 'the cell takes the new proportions, its own box with it');
	pg_assert_true($r['resize']['d'], 'its corners redrawn at the same radius');
	pg_assert_same('/a.jpg', $r['resize']['src'], 'the picture stays');
	pg_assert_same(array(120, 50, 1080), $r['moved'], 'a moved group is laid where it is');
	pg_assert_same($r['before'], $r['gone'], 'a deleted frame leaves the others where they were');
}

// Another grid in the same box: the filled frame keeps its picture, a
// missing cell gets an empty frame in the group, a shorter grid drops the
// surplus empty frame and lets a filled one leave the group. Ungroup leaves
// plain frames; a copy carries the layout under its group's new id.
function test_image_editor_layout_change_ungroup_copy()
{
	$r = image_editor_layout_node(
		'var grid = L.layouts[1], quad = L.layouts[0], strips = L.layouts[7];'
		. 'var f = M.layoutFrames(grid, { x: 0, y: 0, w: 1000, h: 500 }, {}, 500, "g1"); f.forEach(function (l, i) { l.id = "l" + i; });'
		. 'f[2] = M.frameFill(f[2], { src: "/b.jpg", w: 100, h: 100 }); f.unshift({ id: "bg", type: "rect", x: 0, y: 0, w: 10, h: 10 });'
		. 'var c = M.layoutChange(f, "g1", quad, 500), m = c.filter(function (l) { return l.layout; });'
		. 'var out = { ids: c.map(function (l) { return l.id; }), ids4: m.map(function (l) { return l.layout.id; }), grp: m.map(function (l) { return l.grp; }),'
		. ' filled: m.filter(function (l) { return l.src; }).map(function (l) { return [l.id, l.layout.cell]; }), newer: c[c.length - 1].type };'
		. 'var two = M.layoutChange(c.map(function (l) { return (l.id === "l1") ? M.frameFill(l, { src: "/c.jpg", w: 10, h: 10 }) : l; }), "g1", { id: "two", cells: [[0, 0, 0.5, 1], [0.5, 0, 0.5, 1]] }, 500);'
		. 'out.two = two.map(function (l) { return [l.id, l.grp || null, l.layout ? l.layout.id : null, l.src || null]; });'
		. 'var b = M.groupBreak(c, "g1"); out.broken = b.filter(function (l) { return l.type === "frame"; }).map(function (l) { return [l.grp || null, l.layout || null, l.d.charAt(0)]; });'
		. 'var copy = M.groupCopy({ layers: c }, c.filter(function (l) { return l.layout; })); out.copy = copy.map(function (l) { return [l.grp, l.layout.g]; })[0];'
		. 'var one = M.groupCopy({ layers: c }, [c[1]]); out.one = [one[0].grp || null, one[0].layout || null];'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('bg', 'l0', 'l1', 'l2'), array_slice($r['ids'], 0, 4), 'the frames keep their place');
	pg_assert_same(5, count(array_unique($r['ids'])), 'a fourth frame joins on top of the group, an id of its own');
	pg_assert_same(array_fill(0, 4, 'bento-quad'), $r['ids4'], 'every frame on the new grid');
	pg_assert_same(array_fill(0, 4, array('g1')), $r['grp'], 'in the group');
	pg_assert_same(array(array('l2', array(0, 0, 0.5, 0.5))), $r['filled'], 'the filled frame takes the first cell, its picture kept');
	pg_assert_same('frame', $r['newer'], 'the new one is a frame');
	pg_assert_same(array(
		array('bg', null, null, null),
		array('l1', array('g1'), 'two', '/c.jpg'),
		array('l2', array('g1'), 'two', '/b.jpg'),
	), array_slice($r['two'], 0, 3), 'two cells: the filled frames keep them');
	pg_assert_same(3, count($r['two']), 'the surplus empty frames go');
	pg_assert_same(array_fill(0, 4, array(null, null, 'M')), $r['broken'], 'ungroup leaves plain frames, their shapes kept');
	pg_assert_true($r['copy'][0][0] !== 'g1' && $r['copy'][0][0] === $r['copy'][1], 'a copied group keeps its layout under its new id');
	pg_assert_same(array(null, null), $r['one'], 'a frame copied out of its group is a plain frame');
}

// The server's drawing leaves a laid frame to a browser (the frame type is
// not its own, nor is the layout field).
function test_image_editor_layout_server_leaves_it()
{
	pg_assert_false(pg_image_draw_known(array('type' => 'rect', 'layout' => array('g' => 'g1', 'id' => 'bento-quad')), array()), 'layout is not a field it draws');
	pg_assert_true(pg_image_draw_known(array('type' => 'rect', 'grp' => array('g1')), array()), 'a plain grouped layer still is');
}

// The chip's labels and the grids file reach the editor.
function test_image_editor_layout_strings_and_config()
{
	$strings = pg_image_editor_strings_frames();

	foreach (array('elementSet_layouts', 'layoutBento', 'layoutCollage', 'layoutHead', 'layoutGap', 'layoutCorners', 'layoutMargin', 'layoutChange', 'layoutError') as $key) {
		pg_assert_true(isset($strings[$key]), $key . ' is labelled');
	}

	pg_assert_true((bool) preg_match('#/assets/canvas/layouts\.json\?v=\d+$#', pg_image_editor_layouts_url()), 'the file\'s address carries its time');
	pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/assets/canvas/layouts.json'), 'the file is shipped');
}

// On an editor: the Layouts chip follows Picture frames; a grid laid from
// its tile is one undo step and its frames come picked as one group; the
// Gap slider lays it again in one step a drag; a corner of the group's box
// lays it in the new box; Ungroup leaves plain frames.
function test_image_editor_layout_editor()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_layout_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker"], mini: false }; e.tool = "select";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.doc = M.newDocument({ blank: { width: 1000, height: 500 } }); e.doc.layers = [];' . "\n"
		. 'e.sel = []; e.steps = 0; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none; e.view = { k: 1 };' . "\n"
		. 'e.change = function (fn, key) { if (!key || key !== this.history.key) { this.steps++; } this.history.key = key || null; fn(this.doc); };' . "\n"
		. 'e.select = function (ids) { this.sel = ids; }; e.stickerCentre = function () { return [500, 250]; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'var out = { sets: e.elementSets().slice(-3) };' . "\n"
		. 'e.addLayout(M.layoutGrids(L)[1]);' . "\n"
		. 'var gid = M.layoutPicked(e.doc.layers, e.sel);' . "\n"
		. 'out.add = { steps: e.steps, count: e.doc.layers.length, sel: e.sel.length, gid: gid !== "", names: e.doc.layers.map(function (l) { return l.name; }), x: e.doc.layers[0].x, gap: e.doc.layers[0].layout.gap };' . "\n"
		. 'var before = e.steps; e.layoutSet(gid, { gap: 30 }, true); e.layoutSet(gid, { gap: 60 }, true); e.history.key = null;' . "\n"
		. 'out.gap = { steps: e.steps - before, gap: M.layoutOf(e.doc.layers, gid).gap, apart: e.doc.layers[1].x - (e.doc.layers[0].x + e.doc.layers[0].w) };' . "\n"
		. 'var b = M.groupBox(e.doc.layers, gid); e.drag = { kind: "gsize", h: "se", box: b, at: [b.x + b.w, b.y + b.h], start: e.selected().map(M.clone) };' . "\n"
		. 'e.groupHandleMove({}, [b.x + b.w - 400, b.y + b.h]);' . "\n"
		. 'var nb = M.groupBox(e.doc.layers, gid); out.resize = { w: Math.round(nb.w), h: Math.round(nb.h), apart: e.doc.layers[1].x - (e.doc.layers[0].x + e.doc.layers[0].w) };' . "\n"
		. 'e.drag = null; e.ungroupLayers(); out.ungroup = e.doc.layers.map(function (l) { return [l.type, l.grp || null, l.layout || null]; });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('frames', 'devices', 'layouts'), $r['sets'], 'the Layouts chip follows Picture frames and Devices');
	pg_assert_same(1, $r['add']['steps'], 'a grid is one undo step');
	pg_assert_same(3, $r['add']['count'], 'a frame a cell');
	pg_assert_same(3, $r['add']['sel'], 'all picked');
	pg_assert_true($r['add']['gid'], 'as one laid group');
	pg_assert_same(array('[framePicture] 1', '[framePicture] 2', '[framePicture] 3'), $r['add']['names'], 'named in order');
	pg_assert_same(20, $r['add']['x'], 'inside the starting margin (40 thousandths of 500 px)');
	pg_assert_same(16, $r['add']['gap'], 'with the starting gap');
	pg_assert_same(1, $r['gap']['steps'], 'a slider drag is one step');
	pg_assert_same(60, $r['gap']['gap'], 'the gap kept');
	pg_assert_same(30, $r['gap']['apart'], 'and laid: 60 thousandths of 500 px');
	pg_assert_same(array('w' => 560, 'h' => 460), array('w' => $r['resize']['w'], 'h' => $r['resize']['h']), 'a corner lays the group in the new box, its proportions free');
	pg_assert_same(30, $r['resize']['apart'], 'the gap not scaled');
	pg_assert_same(array_fill(0, 3, array('frame', null, null)), $r['ungroup'], 'Ungroup leaves plain frames');
}
