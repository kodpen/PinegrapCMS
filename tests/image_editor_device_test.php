<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's device frames: each device's body and
 * screen drawn from its box (the screen inside the box, stretched or
 * not), the tones, the device's fields made sound, the photo covering the
 * screen instead of the box, the address text cut to its field, the
 * server leaving a device to a browser, and the Devices chip, a device's
 * panel and its two drawings on an editor (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

// Runs $script with the model as M and answers its JSON; null without
// Node.
function image_editor_device_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiedevice');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var near = function (a, b) { return Math.abs(a - b) < 0.01; };' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Each device in its own box, one stretched wide, one tall and one moved:
// the screen lies inside the box and has room, the clip is its path, the
// body comes first with the screen as its hole, the browser's address line
// lies in the bar above the screen; an unknown kind draws nothing.
function test_image_editor_device_path()
{
	$r = image_editor_device_node(
		'var out = { kinds: M.DEVICE_KINDS, inside: {}, roles: {}, hole: {}, field: {} };'
		. 'M.DEVICES.forEach(function (d) { var ok = true;'
		. ' [{ x: 0, y: 0, w: d.w, h: d.h }, { x: 0, y: 0, w: d.w * 3, h: d.h }, { x: 0, y: 0, w: d.w, h: d.h * 3 }, { x: -40, y: 25, w: 2 * d.w, h: 2 * d.h }].forEach(function (b) {'
		. '  var p = M.devicePath(d.id, b), s = p.screen;'
		. '  ok = ok && (s.x >= b.x - 1e-6) && (s.y >= b.y - 1e-6) && (s.x + s.w <= b.x + b.w + 1e-6) && (s.y + s.h <= b.y + b.h + 1e-6) && (s.w > 0.5 * b.w) && (s.h > 0.4 * b.h);'
		. '  if (p.field) { ok = ok && (p.field.y >= b.y) && (p.field.y + p.field.h <= s.y + 1e-6) && (p.field.x + p.field.w <= b.x + b.w) && (p.field.w > 0); } });'
		. ' var p = M.devicePath(d.id, { x: 0, y: 0, w: d.w, h: d.h });'
		. ' out.inside[d.id] = ok; out.roles[d.id] = p.parts.map(function (x) { return x.role; });'
		. ' out.hole[d.id] = (p.parts[0].d.indexOf(p.clip) > 0) && /^M/.test(p.clip); out.field[d.id] = !!p.field; });'
		. 'out.unknown = M.devicePath("watch", { x: 0, y: 0, w: 10, h: 10 });'
		. 'out.wide = M.devicePath("phone", { x: 0, y: 0, w: 300, h: 100 }).screen;'
		. 'out.path = M.devicePath("desktop", { x: 0, y: 0, w: 200, h: 170 }).parts.map(function (x) { return /^M[0-9 .MAHVZ-]+$/.test(x.d); });'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('phone', 'tablet', 'laptop', 'desktop', 'browser'), $r['kinds'], 'five devices');

	foreach ($r['kinds'] as $kind) {
		pg_assert_true($r['inside'][$kind], $kind . ': the screen lies inside the box, stretched or moved');
		pg_assert_true($r['hole'][$kind], $kind . ': the body is drawn with the screen as its hole');
		pg_assert_same('body', $r['roles'][$kind][0], $kind . ': the body comes first');
		pg_assert_same($kind === 'browser', $r['field'][$kind], $kind . ': only the browser has an address line');
	}

	pg_assert_same(array('body', 'detail'), $r['roles']['phone'], 'a phone: its body and the camera\'s island');
	pg_assert_same(array('body', 'body', 'detail'), $r['roles']['laptop'], 'a laptop: lid, base and notch');
	pg_assert_same(array('body', 'dot0', 'dot1', 'dot2', 'field'), $r['roles']['browser'], 'a browser: the window, three dots and the address line');
	pg_assert_same(null, $r['unknown'], 'an unknown kind draws nothing');
	pg_assert_same(array('x' => 4.5, 'y' => 4.5, 'w' => 291.0, 'h' => 91.0, 'r' => 12.5), array_map(function ($v) { return round($v, 2); }, $r['wide']), 'a stretched phone keeps its bezel, a share of the shorter side');
	pg_assert_same(array(true, true, true), $r['path'], 'paths are lines and arcs');
}

// The tones: dark and light are fixed, a colour is the body with darker
// details and a lighter field, anything else is dark.
function test_image_editor_device_tones()
{
	$r = image_editor_device_node(
		'console.log(JSON.stringify({ dark: M.deviceTone("dark"), light: M.deviceTone("light"), red: M.deviceTone("#C00"), bad: M.deviceTone("purple"), none: M.deviceTone(),'
		. ' fills: ["body", "detail", "field", "ink", "dot0", "dot2"].map(function (r) { return M.deviceFill(r, M.deviceTone("dark")); }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('body', 'detail', 'field', 'ink'), array_keys($r['dark']), 'a tone gives four colours');
	pg_assert_same('#1d1f23', $r['dark']['body'], 'dark');
	pg_assert_same('#e6e8eb', $r['light']['body'], 'light');
	pg_assert_same('#cc0000', $r['red']['body'], 'a colour is the body, read as #rrggbb');
	pg_assert_true(hexdec(substr($r['red']['detail'], 1, 2)) < 0xcc, 'its details darker');
	pg_assert_true(hexdec(substr($r['red']['field'], 3, 2)) > 0x00, 'its field lighter');
	pg_assert_same($r['dark'], $r['bad'], 'an unknown word is dark');
	pg_assert_same($r['dark'], $r['none'], 'no tone is dark');
	pg_assert_same(array('#1d1f23', '#0b0c0e', '#34383e', '#d0d4d9', '#ff5f57', '#28c840'), $r['fills'], 'each role\'s fill; the dots the same in every tone');
}

// A device's fields made sound; a new device's layer; the photo covers the
// screen, not the box; a plain frame is as before.
function test_image_editor_device_norm_and_photo()
{
	$r = image_editor_device_node(
		'var long = new Array(200).join("a");'
		. 'var out = { browser: M.deviceNorm({ type: "frame", shape: "browser", tone: "grey", address: "  shop.example.com \n /sale " }),'
		. ' cut: M.deviceNorm({ type: "frame", shape: "browser", address: long }).address.length,'
		. ' empty: M.deviceNorm({ type: "frame", shape: "browser", tone: "#ABC", address: "   " }),'
		. ' phone: M.deviceNorm({ type: "frame", shape: "phone", tone: "light", address: "x" }) };'
		. 'var plain = { type: "frame", shape: "circle", tone: "x" }; out.plainSame = M.deviceNorm(plain) === plain; out.kindRect = M.deviceKind({ type: "rect", shape: "phone" });'
		. 'var l = M.deviceLayer("phone", { x: 0, y: 0, w: 1000, h: 500 }, [500, 250]);'
		. 'out.layer = { type: l.type, shape: l.shape, tone: l.tone, vw: l.vw, vh: l.vh, d: l.d === M.devicePath("phone", { x: 0, y: 0, w: 100, h: 204 }).clip, mid: near(l.x + l.w / 2, 500) && near(l.y + l.h / 2, 250), ratio: near(l.w / l.h, 100 / 204) };'
		. 'out.browserTone = M.deviceLayer("browser", { x: 0, y: 0, w: 1000, h: 500 }, [500, 250]).tone; out.none = M.deviceLayer("watch", { x: 0, y: 0, w: 10, h: 10 }, [0, 0]);'
		. 'var f = M.frameFill(l, { src: "a.jpg", w: 400, h: 300 }), s = M.devicePath("phone", f).screen, fit = M.frameFit(f);'
		. 'out.covers = near(fit.h, s.h) && (fit.w >= s.w) && near(fit.x + fit.w / 2, s.x + s.w / 2) && near(fit.y, s.y);'
		. 'out.window = M.frameWindow(f); out.screen = { x: s.x, y: s.y, w: s.w, h: s.h };'
		. 'var m = M.frameMove(f, (fit.w - s.w) / 2, 0); out.move = m;'
		. 'var c = M.frameFill({ type: "frame", shape: "circle", x: 10, y: 20, w: 100, h: 100, rot: 0 }, { src: "a.jpg", w: 200, h: 100 });'
		. 'out.circle = M.frameFit(c);'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('dark', $r['browser']['tone'], 'an unknown tone is dark');
	pg_assert_same('shop.example.com /sale', $r['browser']['address'], 'the address is one line, trimmed');
	pg_assert_same(120, $r['cut'], 'at most 120 letters');
	pg_assert_same('#aabbcc', $r['empty']['tone'], 'a colour tone as #rrggbb');
	pg_assert_false(isset($r['empty']['address']), 'an empty address goes');
	pg_assert_same('light', $r['phone']['tone'], 'light kept');
	pg_assert_false(isset($r['phone']['address']), 'only a browser keeps an address');
	pg_assert_true($r['plainSame'], 'another frame is left as it is');
	pg_assert_same('', $r['kindRect'], 'only a frame is a device');
	pg_assert_same(array('type' => 'frame', 'shape' => 'phone', 'tone' => 'dark', 'vw' => 100, 'vh' => 204, 'd' => true, 'mid' => true, 'ratio' => true), $r['layer'], 'a new phone: a frame named by its shape, its screen as the path, centred in its own proportions');
	pg_assert_same('light', $r['browserTone'], 'a browser window starts light');
	pg_assert_same(null, $r['none'], 'an unknown device is not placed');
	pg_assert_true($r['covers'], 'the photo covers the screen, centred');
	pg_assert_same($r['screen'], $r['window'], 'a device\'s window is its screen');
	pg_assert_same(array('fx' => 1, 'fy' => 0), $r['move'], 'a move takes the room past the screen, not the box');
	pg_assert_same(array('x' => -40, 'y' => 20, 'w' => 200, 'h' => 100), $r['circle'], 'a plain frame covers its box as before');
}

// The address text cut to its field: kept when it fits, cut with an
// ellipsis when not, nothing in a field too small.
function test_image_editor_device_address_fit()
{
	$r = image_editor_device_node(
		'console.log(JSON.stringify([M.deviceAddressFit("example.com", 200, 12), M.deviceAddressFit("www.example.com/some/long/path", 60, 12),'
		. ' M.deviceAddressFit("example.com", 10, 12), M.deviceAddressFit("  ", 200, 12), M.deviceAddressFit(null, 200, 12)]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('example.com', $r[0], 'a short text kept');
	pg_assert_same('www.example.…', $r[1], 'a long one cut with an ellipsis');
	pg_assert_same(array('', '', ''), array_slice($r, 2), 'no room or no text: nothing');
}

// The server's drawing leaves a device to a browser: the frame type is not
// its own.
function test_image_editor_device_server_leaves_it()
{
	$doc = array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => array(
		array('id' => 'l1', 'type' => 'frame', 'shape' => 'phone', 'tone' => 'dark', 'd' => 'M0 0 H10 V10 H0 Z', 'vw' => 10, 'vh' => 10, 'x' => 0, 'y' => 0, 'w' => 30, 'h' => 60),
	));
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png', 'jpeg', 'webp'), 'paused' => 0, 'engine' => 'test');

	pg_assert_same('kind', pg_image_draw_plan($doc, $can)['error'], 'a device waits for a browser');
	pg_assert_false(pg_image_draw_known(array('type' => 'rect', 'tone' => 'dark'), array()), 'tone is not a field it draws');
}

// The chip's labels reach the editor.
function test_image_editor_device_strings()
{
	$strings = pg_image_editor_strings_frames();

	foreach (array('elementSet_devices', 'devicePhone', 'deviceTablet', 'deviceLaptop', 'deviceDesktop', 'deviceBrowser', 'deviceTone', 'deviceDark', 'deviceLight', 'deviceColor', 'deviceAddress') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), $key . ' is labelled');
	}
}

// On an editor: the Devices chip sits between Picture frames and Layouts;
// a device from its tile is one undo step, named and picked; a tone and
// a typed address are one step each; the stage draws the photo cut to the
// screen under the body, the canvas the same parts and the address.
function test_image_editor_device_editor()
{
	if (!function_exists('exec')) {
		return;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'var made = []; var node = function (name) { var n = { name: name, attrs: {}, kids: [], setAttribute: function (k, v) { this.attrs[k] = v; }, appendChild: function (c) { this.kids.push(c); return c; } }; made.push(n); return n; };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createElementNS: function (ns, name) { return node(name); } };' . "\n"
		. 'global.Path2D = function (d) { this.d = d; };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n";

	foreach (array('', '_layers', '_sticker', '_svg', '_glyph', '_elements', '_frames') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$r = image_editor_device_node($head
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = {}; e.tools = { list: ["sticker"], mini: false }; e.tool = "select";' . "\n"
		. 'Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. 'e.doc = M.newDocument({ blank: { width: 1000, height: 500 } }); e.doc.layers = [];' . "\n"
		. 'e.sel = []; e.steps = 0; e.history = { key: null }; e.render = e.renderView = e.renderPanel = none; e.view = { k: 1 }; e.pictures = {};' . "\n"
		. 'e.change = function (fn, key) { if (!key || key !== this.history.key) { this.steps++; } this.history.key = key || null; fn(this.doc); };' . "\n"
		. 'e.select = function (ids) { this.sel = ids; }; e.stickerCentre = function () { return [500, 250]; };' . "\n"
		. 'e.layer = function (id) { return this.doc.layers.filter(function (l) { return l.id === id; })[0] || null; };' . "\n"
		. 'var out = { sets: e.elementSets().slice(-3) };' . "\n"
		. 'e.addDevice("browser"); var l = e.doc.layers[0];' . "\n"
		. 'out.add = { steps: e.steps, count: e.doc.layers.length, sel: e.sel.length, shape: l.shape, name: l.name, tone: l.tone };' . "\n"
		. 'var before = e.steps; e.deviceSet(l.id, { tone: "#123456" }); out.tone = { steps: e.steps - before, tone: e.layer(l.id).tone };' . "\n"
		. 'before = e.steps; e.deviceSet(l.id, { address: "shop" }, true); e.deviceSet(l.id, { address: "shop.example.com" }, true); e.history.key = null;' . "\n"
		. 'out.address = { steps: e.steps - before, address: e.layer(l.id).address };' . "\n"
		. 'e.doc.layers[0] = M.frameFill(e.doc.layers[0], { src: "a.jpg", w: 400, h: 300 }); l = e.doc.layers[0];' . "\n"
		. 'made = []; var g = Editor.layerTypes.frame.node.call(e, l);' . "\n"
		. 'out.node = g.kids.map(function (k) { return k.name + (k.attrs["clip-path"] ? ":clip" : "") + (k.attrs["fill-rule"] === "evenodd" ? ":hole" : ""); });' . "\n"
		. 'out.nodeText = g.kids.filter(function (k) { return k.name === "text"; }).map(function (k) { return k.textContent; });' . "\n"
		. 'var calls = []; var ctx = new Proxy({}, { get: function (o, k) { return (k in o) ? o[k] : function () { calls.push([k].concat([].slice.call(arguments).map(function (a) { return (a && a.d) ? "path" : (typeof a === "number" ? Math.round(a) : a); }))); }; }, set: function (o, k, v) { o[k] = v; return true; } });' . "\n"
		. 'e.pictures["a.jpg"] = { complete: true }; Editor.layerTypes.frame.paint.call(e, ctx, l);' . "\n"
		. 'out.paint = calls.map(function (c) { return c[0]; }).filter(function (k) { return ["clip", "drawImage", "fill", "fillText"].indexOf(k) >= 0; });' . "\n"
		. 'out.paintText = calls.filter(function (c) { return c[0] === "fillText"; }).map(function (c) { return c[1]; });' . "\n"
		. 'var fit = M.frameFit(l); out.drawAt = calls.filter(function (c) { return c[0] === "drawImage"; })[0].slice(2, 4); out.fitAt = [Math.round(fit.x - l.x), Math.round(fit.y - l.y)];' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('frames', 'devices', 'layouts'), $r['sets'], 'the Devices chip sits between Picture frames and Layouts');
	pg_assert_same(array('steps' => 1, 'count' => 1, 'sel' => 1, 'shape' => 'browser', 'name' => '[deviceBrowser]', 'tone' => 'light'), $r['add'], 'a device is one undo step, named and picked');
	pg_assert_same(array('steps' => 1, 'tone' => '#123456'), $r['tone'], 'a tone is one step');
	pg_assert_same(array('steps' => 1, 'address' => 'shop.example.com'), $r['address'], 'typing the address is one step');
	pg_assert_same(array('clipPath', 'image:clip', 'path:hole', 'path', 'path', 'path', 'path', 'text'), $r['node'], 'stage: the photo cut to the screen, then the body with its hole, the dots, the field and the text');
	pg_assert_same(array('shop.example.com'), $r['nodeText'], 'the address on the stage');
	pg_assert_same(array('clip', 'drawImage', 'fill', 'fill', 'fill', 'fill', 'fill', 'fillText'), $r['paint'], 'canvas: the same parts in the same order');
	pg_assert_same(array('shop.example.com'), $r['paintText'], 'the address on the canvas');
	pg_assert_same($r['fitAt'], $r['drawAt'], 'the photo where the stage puts it');
}
