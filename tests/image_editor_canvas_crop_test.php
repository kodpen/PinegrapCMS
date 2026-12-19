<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Crop on a canvas: which layers it takes, the crop numbers (a
 * picture layer turned into a rectangle frame showing the box, the photo
 * staying where it was, turned or not), the whole photo a picture layer
 * again, the zoom limit, the same numbers on the stage and on a save, and
 * a layer without crop fields drawing as before (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_canvas_crop_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiecrop');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Rounds every number of a decoded answer to $places; -0 is 0.
function image_editor_canvas_crop_round($v, $places = 3)
{
	if (is_array($v)) {
		return array_map(function ($x) use ($places) {
			return image_editor_canvas_crop_round($x, $places);
		}, $v);
	}

	if (!is_int($v) && !is_float($v)) {
		return $v;
	}

	$v = round($v, $places);

	// A whole number compares as the integer the expectation writes.
	return (floor($v) == $v) ? intval($v) : $v;
}

// A picture layer, a filled rectangle frame the crop made, and the layers
// it refuses: a video, an svg layer, an Unsplash photo, a locked or empty
// one, another frame's shape.
function test_image_editor_canvas_crop_refusal()
{
	$r = image_editor_canvas_crop_node(
		'var pic = { type: "image", src: "/a.jpg", x: 0, y: 0, w: 100, h: 50 };' . "\n"
		. 'var rect = M.cropLayer(pic, M.cropPhoto(pic), { x: 10, y: 0, w: 50, h: 50 });' . "\n"
		. 'console.log(JSON.stringify([M.cropRefusal(pic), M.cropRefusal(rect), M.cropRefusal({ type: "video" }), M.cropRefusal({ type: "svg" }),'
		. ' M.cropRefusal({ type: "image", src: "https://images.unsplash.com/x", credit: { source: "unsplash" } }), M.cropRefusal({ type: "image", locked: true }),'
		. ' M.cropRefusal(null), M.cropRefusal({ type: "text" }), M.cropRefusal(Object.assign({}, rect, { shape: "circle" })), M.cropRefusal(M.frameClear(rect)),'
		. ' M.cropRefusal({ type: "image", src: "/o.jpg", credit: { source: "openverse" } })]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('', '', 'video', 'svg', 'unsplash', 'none', 'none', 'none', 'none', 'none', ''), $r, 'a picture and the crop\'s frame are cropped; the line names a video, an svg layer and an Unsplash photo');
}

// Apply makes a rectangle frame whose box is the crop box and whose photo
// stays where the picture was: frameFit() of the frame is the picture's
// box; the picture's size is kept as pw, ph; the other fields are carried;
// cropping the frame again starts from the whole photo and its box.
function test_image_editor_canvas_crop_numbers()
{
	$r = image_editor_canvas_crop_node(
		'var pic = { id: "l1", type: "image", src: "/a.jpg", fileId: 7, alt: "A", credit: { source: "openverse", title: "T" }, name: "Photo", x: 100, y: 50, w: 400, h: 200, rot: 0, opacity: 0.8, anim: { in: { kind: "fade" } } };' . "\n"
		. 'var photo = M.cropPhoto(pic), box = { x: 100, y: 20, w: 150, h: 100 }, f = M.cropLayer(pic, photo, box, { w: 1600, h: 800 });' . "\n"
		. 'var again = M.cropPhoto(f);' . "\n"
		. 'var odd = M.cropLayer(pic, photo, box, { w: 1000, h: 800 });' . "\n"
		. 'console.log(JSON.stringify({ photo: photo, f: f, fit: M.frameFit(f), oddFit: M.frameFit(odd), oddSize: [odd.pw, odd.ph], again: again,'
		. ' same: M.cropLayer(pic, photo, photo.box), back: M.cropLayer(f, again, { x: 0, y: 0, w: 400, h: 200 }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$r = image_editor_canvas_crop_round($r);
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 400, 'h' => 200), $r['photo']['box'], 'a picture layer\'s box is its whole photo');
	pg_assert_same(array('frame', 'rect', 200, 70, 150, 100, 0), array($r['f']['type'], $r['f']['shape'], $r['f']['x'], $r['f']['y'], $r['f']['w'], $r['f']['h'], $r['f']['rot']), 'the frame is the crop box');
	pg_assert_same(array(1600, 800), array($r['f']['pw'], $r['f']['ph']), 'the picture\'s own size is kept');
	pg_assert_same(array('x' => 100, 'y' => 50, 'w' => 400, 'h' => 200), $r['fit'], 'the photo stays where the picture was');
	pg_assert_same(array('x' => 100, 'y' => 50, 'w' => 400, 'h' => 200), $r['oddFit'], 'a stretched picture stays as drawn');
	pg_assert_same(array(400, 200), $r['oddSize'], 'its drawn size is kept when the picture\'s shape differs');
	pg_assert_same(array('l1', '/a.jpg', 7, 'A', 'openverse', 'Photo', 0.8, 'fade'), array($r['f']['id'], $r['f']['src'], $r['f']['fileId'], $r['f']['alt'], $r['f']['credit']['source'], $r['f']['name'], $r['f']['opacity'], $r['f']['anim']['in']['kind']), 'id, picture, file, alt, credit, name, opacity and motion are carried');
	pg_assert_same(array('x' => 100, 'y' => 20, 'w' => 150, 'h' => 100), $r['again']['box'], 'Crop on the frame starts from its box in the whole photo');
	pg_assert_same(array(100, 50, 400, 200), array($r['again']['x'], $r['again']['y'], $r['again']['w'], $r['again']['h']), 'with the whole photo');
	pg_assert_same(array('image', 100, 50, 400, 200), array($r['same']['type'], $r['same']['x'], $r['same']['y'], $r['same']['w'], $r['same']['h']), 'the whole photo leaves a picture layer as it was');
	pg_assert_false(isset($r['same']['zoom']) || isset($r['same']['pw']), 'with no frame fields');
	pg_assert_same(array('image', 100, 50, 400, 200, '/a.jpg'), array($r['back']['type'], $r['back']['x'], $r['back']['y'], $r['back']['w'], $r['back']['h'], $r['back']['src']), 'Reset and Apply on the frame make the picture layer again');
	pg_assert_false(isset($r['back']['shape']) || isset($r['back']['fx']), 'without the frame\'s fields');
}

// A turned picture: the frame turns as the picture did, and every corner
// of the photo stays on the same point of the board.
function test_image_editor_canvas_crop_turned()
{
	$r = image_editor_canvas_crop_node(
		'function corners(l, fit) { var a = (l.rot || 0) * Math.PI / 180, cx = l.x + l.w / 2, cy = l.y + l.h / 2;' . "\n"
		. ' return [[fit.x, fit.y], [fit.x + fit.w, fit.y + fit.h]].map(function (p) { var dx = p[0] - cx, dy = p[1] - cy;'
		. ' return [cx + dx * Math.cos(a) - dy * Math.sin(a), cy + dx * Math.sin(a) + dy * Math.cos(a)]; }); }' . "\n"
		. 'var pic = { type: "image", src: "/a.jpg", x: 100, y: 50, w: 400, h: 200, rot: 30 };' . "\n"
		. 'var photo = M.cropPhoto(pic), f = M.cropLayer(pic, photo, { x: 20, y: 30, w: 100, h: 60 });' . "\n"
		. 'var p = M.cropPoint(photo, 300, 150), q = M.cropPlace(photo, { x: 0, y: 0, w: 400, h: 200 });' . "\n"
		. 'console.log(JSON.stringify({ before: corners(pic, pic), after: corners(f, M.frameFit(f)), rot: f.rot, middle: p, whole: q }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$r = image_editor_canvas_crop_round($r, 2);
	pg_assert_same($r['before'], $r['after'], 'the turned photo stays where it was');
	pg_assert_same(30, $r['rot'], 'the frame turns as the picture did');
	pg_assert_same(array(200, 100), $r['middle'], 'the middle of the board\'s picture is the middle of the photo');
	pg_assert_same(array('x' => 100, 'y' => 50, 'w' => 400, 'h' => 200, 'rot' => 30), $r['whole'], 'the whole photo\'s place is the layer\'s');
}

// The box stops where the frame's zoom stops: at most FRAME_ZOOM's top on
// the axis that zooms least.
function test_image_editor_canvas_crop_held()
{
	$r = image_editor_canvas_crop_node(
		'var photo = M.cropPhoto({ type: "image", x: 0, y: 0, w: 800, h: 400 });' . "\n"
		. 'console.log(JSON.stringify([M.FRAME_ZOOM[1], M.cropHeld(photo, { x: 0, y: 0, w: 100, h: 50 }), M.cropHeld(photo, { x: 0, y: 0, w: 99, h: 49 }),'
		. ' M.cropHeld(photo, { x: 0, y: 0, w: 99, h: 400 }), M.cropHeld(photo, { x: 0, y: 0, w: 0, h: 10 }),'
		. ' M.cropLayer({ type: "image", x: 0, y: 0, w: 800, h: 400 }, photo, { x: 0, y: 0, w: 100, h: 50 }).zoom]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(8, true, false, true, false, 8), $r, 'an eighth of the photo is the smallest box');
}

// The part is listed and bundled after the frames and the free photos, its
// lines labelled.
function test_image_editor_canvas_crop_part()
{
	pg_assert_true(in_array('layercrop', pg_image_editor_parts(), true), 'the part is listed');

	$strings = pg_image_editor_strings_layercrop();

	foreach (array('layerCropNone', 'layerCropVideo', 'layerCropSvg', 'layerCropUnsplash') as $key) {
		pg_assert_true(isset($strings[$key]), $key . ' is labelled');
	}

	$bundles = pg_js_bundles();
	$files = $bundles['assets/js/pg_image_editor.min.js'];
	$at = array_search('assets/js/pg_image_editor_layercrop.js', $files, true);

	pg_assert_true($at !== false, 'bundled');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_frames.js', $files, true), 'after the frames');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_openverse.js', $files, true), 'after the free photos');
}

// On an editor: Crop takes the selected picture; the stage draws the whole
// photo faint and the box's part, a save the layer as it is; Apply is one
// step to a frame whose stage drawing and save painting use the photo's
// numbers the crop showed; Escape leaves the layer as it was; a picture
// layer with no crop fields draws as before.
function test_image_editor_canvas_crop_editor()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" }; global.Path2D = function () {};' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElementNS: function (ns, name) {'
		. ' var n = { localName: name, attrs: {}, childNodes: [], firstChild: null,'
		. ' setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return this.attrs[k]; },'
		. ' appendChild: function (c) { this.childNodes.push(c); this.firstChild = this.childNodes[0]; return c; } };'
		. ' return n; } };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_crop', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames', '_layercrop') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_canvas_crop_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "crop"] }; e.tool = "crop"; e.ready = true;' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 100, y: 50, w: 400, h: 200, rot: 30, opacity: 1 };' . "\n"
		. 'e.doc = { layers: [pic] }; e.sel = ["l1"]; e.steps = 0; e.history = { key: null };' . "\n"
		. 'e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.change = function (fn) { this.steps++; fn(this.doc); };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.pictures = { "/a.jpg": { naturalWidth: 1600, naturalHeight: 800, complete: true } };' . "\n"
		. 'var images = function (n) { return (n.localName === "image" ? [n.attrs] : []).concat.apply(n.localName === "image" ? [n.attrs] : [], n.childNodes.map(images)); };' . "\n"
		. 'var box = function (a) { return [Number(a.x), Number(a.y), Number(a.width), Number(a.height)]; };' . "\n"
		. 'var out = { plain: e.layerNode(pic).attrs };' . "\n"
		. 'e.layerCropSync(); out.taken = !!e.layerCrop && e.layerCropping();' . "\n"
		. 'e.layerCropBox({ x: 100, y: 20, w: 150, h: 100 }); e.layerCropBox({ x: 0, y: 0, w: 10, h: 10 });' . "\n"
		. 'out.box = e.layerCrop.box;' . "\n"
		. 'e.frameStage = true; out.stage = images(e.layerNode(pic)).map(function (a) { return [box(a), a.opacity || "", a.transform || ""]; });' . "\n"
		. 'e.frameStage = false; out.save = e.layerNode(pic).localName;' . "\n"
		. 'out.esc = Editor.escapes.some(function (fn) { return fn.call(e); }) && e.tool === "select" && e.doc.layers[0] === pic && e.steps === 0;' . "\n"
		. 'e.tool = "crop"; e.layerCropSync(); e.layerCropBox({ x: 100, y: 20, w: 150, h: 100 }); e.applyLayerCrop();' . "\n"
		. 'var f = e.doc.layers[0], fit = M.frameFit(f), drawn = [];' . "\n"
		. 'out.apply = { steps: e.steps, tool: e.tool, type: f.type, sel: e.sel, crop: e.layerCrop, pw: f.pw };' . "\n"
		. 'e.frameStage = true; out.frameStage = images(e.layerNode(f)).map(box);' . "\n"
		. 'Editor.layerTypes.frame.paint.call(e, { translate: none, rotate: none, scale: none, clip: none, drawImage: function (i, x, y, w, h) { drawn.push([x + f.x, y + f.y, w, h]); } }, f);' . "\n"
		. 'out.fit = [fit.x, fit.y, fit.w, fit.h]; out.painted = drawn[0];' . "\n"
		. 'var corners = function (l, a) { var r = (l.rot || 0) * Math.PI / 180, cx = l.x + l.w / 2, cy = l.y + l.h / 2;'
		. ' return [[a[0], a[1]], [a[0] + a[2], a[1] + a[3]]].map(function (p) { var dx = p[0] - cx, dy = p[1] - cy; return [cx + dx * Math.cos(r) - dy * Math.sin(r), cy + dx * Math.sin(r) + dy * Math.cos(r)]; }); };' . "\n"
		. 'out.where = [corners(pic, out.stage[0][0]), corners(f, out.fit)];' . "\n"
		. 'e.tool = "crop"; e.layerCropSync(); out.again = e.layerCrop.box;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$r = image_editor_canvas_crop_round($r);
	pg_assert_same(array('href' => '/a.jpg', 'x' => '100', 'y' => '50', 'width' => '400', 'height' => '200', 'preserveAspectRatio' => 'none', 'transform' => 'rotate(30 300 150)'), $r['plain'], 'a picture layer with no crop fields draws as before');
	pg_assert_true($r['taken'], 'Crop takes the selected picture');
	pg_assert_same(array('x' => 100, 'y' => 20, 'w' => 150, 'h' => 100), $r['box'], 'a box past the frame\'s zoom is not taken');
	pg_assert_same(array(array(array(100, 50, 400, 200), '0.35', ''), array(array(100, 50, 400, 200), '', '')), $r['stage'], 'the stage draws the whole photo faint and again cut to the box');
	pg_assert_same('image', $r['save'], 'a drawing outside the stage holds the layer as it is');
	pg_assert_true($r['esc'], 'Escape leaves the layer as it was, in no step');
	pg_assert_same(array('steps' => 1, 'tool' => 'select', 'type' => 'frame', 'sel' => array('l1'), 'crop' => null, 'pw' => 1600), $r['apply'], 'Apply is one step to a frame, selected, in Select');
	pg_assert_same($r['where'][0], $r['where'][1], 'the frame\'s photo is where the crop showed it');
	pg_assert_same(array($r['fit']), $r['frameStage'], 'the stage draws the frame\'s photo there');
	pg_assert_same($r['fit'], $r['painted'], 'and a save paints it there');
	pg_assert_same(array('x' => 100, 'y' => 20, 'w' => 150, 'h' => 100), $r['again'], 'Crop on the frame opens the whole photo with its box');
}

// Inside the mode Ctrl+Z and Ctrl+Y step through the crop's own changes (a
// drag, a ratio tile, Reset), stop at the first state and never reach the
// document's history; the stage takes the focus from the button that
// opened the mode, so Enter applies.
function test_image_editor_canvas_crop_keys()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" }; global.Path2D = function () {};' . "\n"
		. 'var button = { tagName: "BUTTON", type: "button", getAttribute: function () { return null; } };' . "\n"
		. 'global.document = { activeElement: button, addEventListener: function () {}, createElementNS: function () { return {}; } };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_crop', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames', '_layercrop') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_canvas_crop_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'var S = X.layerCropSteps, out = {};' . "\n"
		. 'if (!S) { console.log(JSON.stringify({ error: "no layerCropSteps" })); process.exit(0); }' . "\n"
		. 'var s = { past: [], future: [] };' . "\n"
		. 'out.same = S.push(s, { box: 1, ratio: 0 }, { box: 1, ratio: 0 });' . "\n"
		. 'out.pushed = S.push(s, { box: 1, ratio: 0 }, { box: 2, ratio: 0 }) && S.push(s, { box: 2, ratio: 0 }, { box: 3, ratio: 1 });' . "\n"
		. 'out.walk = [S.undo(s, { box: 3, ratio: 1 }), S.undo(s, { box: 2, ratio: 0 }), S.undo(s, { box: 1, ratio: 0 }), S.redo(s, { box: 1, ratio: 0 })];' . "\n"
		. 'S.push(s, { box: 2, ratio: 0 }, { box: 4, ratio: 0 }); out.dropped = s.future.length;' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "crop"] }; e.tool = "crop"; e.ready = true;' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var focused = []; e.stage = { focus: function () { focused.push("stage"); document.activeElement = e.stage; }, contains: function (n) { return n === e.stage; } };' . "\n"
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 0, y: 0, w: 400, h: 200 };' . "\n"
		. 'e.doc = { layers: [pic] }; e.sel = ["l1"]; e.steps = 0; e.undos = 0; e.history = { key: null };' . "\n"
		. 'e.render = e.renderView = e.renderPanel = none;' . "\n"
		. 'e.change = function (fn) { this.steps++; fn(this.doc); }; e.undo = e.redo = function () { this.undos++; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.pictures = {};' . "\n"
		. 'var key = function (k, mod, shift) { var ev = { key: k, shiftKey: !!shift, target: document.activeElement };'
		. ' return Editor.keys.some(function (fn) { return fn.call(e, ev, !!mod, k); }); };' . "\n"
		. 'var b = function () { var x = e.layerCrop.box; return [x.x, x.y, x.w, x.h]; };' . "\n"
		. 'e.layerCropSync(); out.focus = focused;' . "\n"
		. 'var whole = b();' . "\n"
		. 'e.layerCropDrag = { id: 1, box: e.layerCrop.box, was: e.layerCropState() }; e.layerCropBox({ x: 100, y: 0, w: 300, h: 200 }); e.endLayerCropDrag({ pointerId: 1 });' . "\n"
		. 'var dragged = b(); e.layerCropRatio(1); var square = b();' . "\n"
		. 'out.z1 = [key("z", true), b(), e.cropRatio]; out.z2 = [key("z", true), b()]; out.z3 = [key("z", true), b()];' . "\n"
		. 'out.y1 = [key("y", true), b()]; out.y2 = [key("Z", true, true), b(), e.cropRatio]; out.y3 = [key("y", true), b()];' . "\n"
		. 'out.kept = { undos: e.undos, steps: e.steps, layer: e.doc.layers[0] === pic };' . "\n"
		. 'out.expect = [whole, dragged, square];' . "\n"
		. 'out.enter = [key("Enter"), e.tool, e.steps, e.doc.layers[0].type];' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	$r = image_editor_canvas_crop_round($r);
	pg_assert_false($r['same'], 'no change takes no step');
	pg_assert_true($r['pushed'], 'each change takes a step');
	pg_assert_same(array(array('box' => 2, 'ratio' => 0), array('box' => 1, 'ratio' => 0), null, array('box' => 2, 'ratio' => 0)), $r['walk'], 'undo walks back to the first state and stops; redo walks forward');
	pg_assert_same(0, $r['dropped'], 'a new change drops the steps forward');
	pg_assert_same(array('stage'), $r['focus'], 'the stage takes the focus from the button that opened the mode');
	list($whole, $dragged, $square) = $r['expect'];
	pg_assert_true($whole !== $dragged && $dragged !== $square, 'the drag and the ratio tile each changed the box');
	pg_assert_same(array(true, $dragged, 0), $r['z1'], 'Ctrl+Z takes back the ratio tile');
	pg_assert_same(array(true, $whole), $r['z2'], 'Ctrl+Z takes back the drag');
	pg_assert_same(array(true, $whole), $r['z3'], 'at the first state Ctrl+Z does nothing more');
	pg_assert_same(array(true, $dragged), $r['y1'], 'Ctrl+Y brings the drag back');
	pg_assert_same(array(true, $square, 1), $r['y2'], 'Ctrl+Shift+Z brings the ratio tile back');
	pg_assert_same(array(true, $square), $r['y3'], 'at the last state Ctrl+Y does nothing more');
	pg_assert_same(array('undos' => 0, 'steps' => 0, 'layer' => true), $r['kept'], 'the document and its history are not touched');
	pg_assert_same(array(true, 'select', 1, 'frame'), $r['enter'], 'Enter applies after the mode took the focus');
}

// Crop pressed again in the mode bar while the mode already holds the layer
// (Photo opened it): the stage takes the focus back from the Crop button, and a press on
// the box takes it too, so Enter applies. Ctrl held for Ctrl+Z draws the
// selection in a tool that does not show it; neither the selection bar nor
// the layer's outline and handles are drawn over the crop box.
function test_image_editor_canvas_crop_refocus_and_bar()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" }; global.Path2D = function () {};' . "\n"
		. 'function N(tag) { var on = {}, n = { tagName: String(tag).toUpperCase(), kids: [], attrs: {}, style: { setProperty: function () {} },'
		. ' classList: { add: function (c) { on[c] = true; }, remove: function (c) { delete on[c]; }, contains: function (c) { return !!on[c]; },'
		. ' toggle: function (c, v) { if (v === undefined ? !on[c] : v) { on[c] = true; } else { delete on[c]; } } },'
		. ' setAttribute: function (k, v) { n.attrs[k] = v; }, getAttribute: function (k) { return (k in n.attrs) ? n.attrs[k] : null; },'
		. ' appendChild: function (c) { n.kids.push(c); return c; }, ons: {}, addEventListener: function (type, fn) { n.ons[type] = fn; }, querySelectorAll: function () { return []; },'
		. ' getBoundingClientRect: function () { return { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 }; } };'
		. ' Object.defineProperty(n, "textContent", { set: function () { n.kids = []; }, get: function () { return ""; } }); return n; }' . "\n"
		. 'var button = { tagName: "BUTTON", type: "button", getAttribute: function () { return null; } };' . "\n"
		. 'global.document = { activeElement: button, addEventListener: function () {}, createElement: N, createElementNS: function (ns, tag) { return N(tag); }, createTextNode: function () { return N("#text"); } };' . "\n"
		. 'window.matchMedia = function () { return { matches: false }; };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_crop', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames', '_layercrop', '_actions') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_canvas_crop_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {}, out = {};' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["select", "crop"] }; e.tool = "crop"; e.ready = true;' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'var focused = 0; e.stage = { focus: function () { focused++; document.activeElement = e.stage; }, contains: function (n) { return n === e.stage; } };' . "\n"
		. 'var pic = { id: "l1", type: "image", src: "/a.jpg", x: 0, y: 0, w: 400, h: 200 };' . "\n"
		. 'e.doc = { layers: [pic] }; e.sel = ["l1"]; e.history = { key: null }; e.pictures = {};' . "\n"
		. 'e.render = e.renderView = e.renderPanel = e.fit = none;' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'e.layerCropSync(); out.first = [focused, e.layerCropping()];' . "\n"
		. 'e.tools.list = ["select", "photos", "crop"]; e.railItems = M.railItems(e.tools.list); var modes = e.modeSwitch(), crop = modes.kids.filter(function (b) { return b.className === "on"; })[0];' . "\n"
		. 'document.activeElement = crop; crop.ons.click({}); out.again = [focused, document.activeElement === e.stage, e.tool];' . "\n"
		. 'document.activeElement = button; e.toDoc = function () { return [0, 0]; }; e.cropEl = { setPointerCapture: none };' . "\n"
		. 'e.startLayerCropDrag({ button: 0, pointerId: 1, clientX: 0, clientY: 0, preventDefault: none, stopPropagation: none, target: N("span") });' . "\n"
		. 'out.drag = [focused, document.activeElement === e.stage];' . "\n"
		. 'e.stage = N("div"); e.selEl = N("div"); e.selectKey = true;' . "\n"
		. 'out.shown = e.selectShown(); e.renderActions(); out.bar = [e.actBar.kids.length, e.actWrap.classList.contains("on")];' . "\n"
		. 'e.view = { x: 0, y: 0, k: 1 }; e.viewRect = function () { return { x: 0, y: 0 }; }; e.renderSelection(); out.outline = e.selEl.kids.length;' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(1, true), $r['first'], 'the mode takes the layer and the stage the focus');
	pg_assert_same(array(2, true, 'crop'), $r['again'], 'Crop pressed again gives the focus back to the stage');
	pg_assert_same(array(3, true), $r['drag'], 'a press on the crop box focuses the stage');
	pg_assert_true($r['shown'], 'Ctrl held asks for the selection in the crop tool');
	pg_assert_same(array(0, false), $r['bar'], 'Ctrl held in the mode leaves the selection bar empty and hidden');
	pg_assert_same(0, $r['outline'], 'nor are the layer\'s outline and handles drawn over the crop box');
}
