<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's looks (the LOOKS section of
 * assets/js/pg_image_editor_model.js, run under Node): the document's
 * colours ranked by area and role, the mapping to a palette, the 4.5:1
 * fallback of a text, the heading and body fonts, the shuffle of the
 * accents, a look from the site's colours, and the part's labels.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and a sample document as doc; answers
// its JSON, null without Node.
function image_editor_look_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgielook');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var doc = { artboard: { width: 1000, height: 600, background: "#ffffff" }, layers: [' . "\n"
		. ' { id: 1, type: "rect", x: 0, y: 0, w: 400, h: 200, fill: "solid", color: "#ff0000" },' . "\n"
		. ' { id: 2, type: "ellipse", x: 600, y: 300, w: 100, h: 100, fill: "solid", color: "#00ff00" },' . "\n"
		. ' { id: 3, type: "line", x: 0, y: 500, w: 900, h: 0, color: "#0000ff" },' . "\n"
		. ' { id: 4, type: "text", x: 500, y: 20, w: 300, h: 80, size: 60, color: "#000000", font: "sans", weight: 700, text: "Hi" },' . "\n"
		. ' { id: 5, type: "text", x: 500, y: 400, w: 300, h: 40, size: 20, color: "#333333", font: "sans", weight: 400, text: "x" },' . "\n"
		. ' { id: 6, type: "image", x: 0, y: 0, w: 10, h: 10, src: "a.png" }' . "\n"
		. ']};' . "\n"
		. 'var look = { id: "t", colors: ["#fafafa", "#101010", "#aa0000", "#00aa00", "#0000aa"], head: { family: "Playfair Display", weight: 700 }, body: { family: "Open Sans", weight: 400 } };' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// lookColors(): each colour once, with the role it covers most, largest
// first; a picture keeps its own.
function test_image_editor_look_colors_ranked()
{
	$r = image_editor_look_node('console.log(JSON.stringify(M.lookColors(doc)));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('#ffffff', '#ff0000', '#000000', '#333333', '#00ff00', '#0000ff'), array_column($r, 'color'), 'ranked by area');
	pg_assert_same(array('ground', 'accent', 'text', 'text', 'accent', 'accent'), array_column($r, 'role'), 'roles');
}

// A shape over half the board is a ground and takes the palette's ground;
// the board's fill counts by what it leaves shown, here nothing.
function test_image_editor_look_big_shape_ground()
{
	$r = image_editor_look_node('var d = M.clone(doc); d.layers[0].w = 1000; d.layers[0].h = 600;' . "\n"
		. 'var out = M.lookApply(d, look);' . "\n"
		. 'console.log(JSON.stringify({ roles: M.lookColors(d).map(function (e) { return e.role; }), board: out.artboard.background, rect: out.layers[0].color }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same('ground', $r['roles'][0], 'a shape filling the board is a ground');
	pg_assert_same('#0000aa', $r['board'], 'a board hidden by a ground shape ranks last among the accents');
	pg_assert_same('#fafafa', $r['rect'], 'the largest ground takes the palette ground');
}

// lookApply(): grounds, texts and accents mapped; the document given is
// not changed; a picture and the ids stay.
function test_image_editor_look_apply_maps()
{
	$r = image_editor_look_node('var before = JSON.stringify(doc), out = M.lookApply(doc, look);' . "\n"
		. 'console.log(JSON.stringify({ same: JSON.stringify(doc) === before, board: out.artboard.background, colors: out.layers.map(function (l) { return l.color || null; }), image: out.layers[5], ids: out.layers.map(function (l) { return l.id; }) }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true($r['same'], 'the given document is not changed');
	pg_assert_same('#fafafa', $r['board'], 'the board takes the ground');
	pg_assert_same(array('#aa0000', '#00aa00', '#0000aa', '#101010', '#101010', null), $r['colors'], 'accents by area in turn, texts the text colour');
	pg_assert_same(array('id' => 6, 'type' => 'image', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'src' => 'a.png'), $r['image'], 'a picture keeps its own');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), $r['ids'], 'layers and ids stay');
}

// The canvas's own colour under a see-through gradient ground takes the
// look's ground colour; where much of it shows, the stops take accents, so
// a gradient that fades out in one colour does not vanish into the canvas.
function test_image_editor_look_canvas_colour_under_gradient()
{
	$r = image_editor_look_node('var on = function (background, stops) { var d = M.clone(doc), out; d.artboard.background = background; d.artboard.grad = { kind: "linear", angle: 90, stops: stops }; out = M.lookApply(d, look); return [out.artboard.background].concat(out.artboard.grad.stops.map(function (s) { return s.color; })); };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' fades: on("#ffee00", [{ at: 0, color: "#123456" }, { at: 1, color: "#123456", alpha: 0 }]),' . "\n"
		. ' faint: on("#ffee00", [{ at: 0, color: "#123456" }, { at: 1, color: "#654321", alpha: 0.9 }]),' . "\n"
		. ' opaque: on("#ffee00", [{ at: 0, color: "#123456" }, { at: 1, color: "#654321" }]),' . "\n"
		. ' none: on("transparent", [{ at: 0, color: "#123456" }, { at: 1, color: "#654321", alpha: 0 }])' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same('#fafafa', $r['fades'][0], 'the canvas takes the ground');
	pg_assert_true(($r['fades'][1] !== '#fafafa') && ($r['fades'][1] === $r['fades'][2]), 'a gradient fading out in one colour stays seen');
	pg_assert_same('#fafafa', $r['faint'][0], 'a little seen through: the canvas takes the ground');
	pg_assert_same('#fafafa', $r['faint'][1], 'and the largest stop too');
	pg_assert_same('#ffee00', $r['opaque'][0], 'under an opaque gradient the colour stays');
	pg_assert_same('#fafafa', $r['opaque'][1], 'and the first stop is the ground as before');
	pg_assert_same('transparent', $r['none'][0], 'a canvas with no colour stays so');
	pg_assert_same('#fafafa', $r['none'][1], 'its stops are mapped as before');
}

// The same under a shape that covers the whole board: by its opacity or its
// gradient's stops; a photo over the board changes nothing.
function test_image_editor_look_canvas_colour_under_shape()
{
	$r = image_editor_look_node('var on = function (set, look2) { var d = M.clone(doc), out; Object.assign(d.layers[0], { w: 1000, h: 600 }, set); out = M.lookApply(d, look2 || look); return [out.artboard.background, out.layers[0].color || null, out.layers[3].color]; };' . "\n"
		. 'var dark = { id: "d", colors: ["#111111", "#f0f0f0", "#eeeeee", "#cccccc", "#ffffff"], head: look.head, body: look.body };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' half: on({ opacity: 0.5 }),' . "\n"
		. ' faint: on({ opacity: 0.9 }),' . "\n"
		. ' stops: on({ fill: "gradient", grad: { kind: "linear", angle: 0, stops: [{ at: 0, color: "#ff0000", alpha: 0.2 }, { at: 1, color: "#ff0000", alpha: 0.2 }] } }),' . "\n"
		. ' thin: on({ opacity: 0.1 }, dark),' . "\n"
		. ' solid: on({}),' . "\n"
		. ' hidden: on({ opacity: 0.5, hidden: true }),' . "\n"
		. ' photo: on({ type: "image", src: "a.png", opacity: 0.5 })' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same('#fafafa', $r['half'][0], 'half seen through: the canvas takes the ground');
	pg_assert_true($r['half'][1] !== '#fafafa', 'the shape an accent');
	pg_assert_same(array('#fafafa', '#fafafa'), array_slice($r['faint'], 0, 2), 'a little seen through: both take the ground');
	pg_assert_same('#fafafa', $r['stops'][0], 'the shape\'s see-through stops count too');
	pg_assert_same('#f0f0f0', $r['thin'][2], 'a text is checked against the ground as seen, here nearly the canvas');
	pg_assert_same('#0000aa', $r['solid'][0], 'under an opaque shape as before');
	pg_assert_same('#0000aa', $r['hidden'][0], 'a hidden shape is not looked through');
	pg_assert_same('#fafafa', $r['photo'][0], 'a photo is no ground: the canvas is mapped as before');
}

// A text over a see-through gradient is checked against what is seen where
// it stands: at the faded end that is the canvas's colour.
function test_image_editor_look_canvas_colour_text_at_its_place()
{
	$r = image_editor_look_node('var stops = [{ at: 0, color: "#123456" }, { at: 1, color: "#123456", alpha: 0 }];' . "\n"
		. 'var on = function (set) { var d = M.clone(doc), out; d.layers = [d.layers[3], d.layers[4]]; d.layers[0].y = 0; d.layers[0].h = 40; d.layers[1].y = 560; set(d); out = M.lookApply(d, look); return out.layers.filter(function (l) { return l.type === "text"; }).map(function (l) { return l.color; }); };' . "\n"
		. 'var shape = function (extra) { return function (d) { d.layers.unshift(Object.assign({ id: 9, type: "rect", x: 0, y: 0, w: 1000, h: 600, fill: "gradient", color: "#123456", grad: { kind: "linear", angle: 180, stops: stops } }, extra)); }; };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' down: on(function (d) { d.artboard.grad = { kind: "linear", angle: 180, stops: stops }; }),' . "\n"
		. ' radial: on(function (d) { d.artboard.grad = { kind: "radial", cx: 0.65, cy: 0, stops: stops }; }),' . "\n"
		. ' shape: on(shape({})),' . "\n"
		. ' turned: on(shape({ rot: 180 }))' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');

	foreach (array('down', 'radial', 'shape') as $at) {
		pg_assert_same(array('#fafafa', '#101010'), $r[$at], $at . ': light on the accent, dark at the faded end');
	}

	pg_assert_same(array('#101010', '#fafafa'), $r['turned'], 'a turned shape the other way round');
}

// A text under 4.5:1 against its ground takes the palette's darkest or
// lightest, whichever stands out more.
function test_image_editor_look_contrast_fallback()
{
	$r = image_editor_look_node('var dark = { id: "d", colors: ["#111111", "#222222", "#eeeeee", "#cccccc", "#ffffff"], head: look.head, body: look.body };' . "\n"
		. 'var onShape = M.clone(doc); onShape.layers[3].x = 10; onShape.layers[3].y = 10;' . "\n"
		. 'var light = { id: "l", colors: ["#ffffff", "#000000", "#ffee00", "#00aa00", "#0000aa"], head: look.head, body: look.body };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' ratio: Math.round(M.lookContrast("#000000", "#ffffff") * 10) / 10,' . "\n"
		. ' darkText: M.lookApply(doc, dark).layers[3].color,' . "\n"
		. ' onYellow: M.lookApply(onShape, light).layers[3].color,' . "\n"
		. ' kept: M.lookApply(doc, look).layers[3].color' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_true($r['ratio'] == 21, 'black on white is 21:1');
	pg_assert_same('#ffffff', $r['darkText'], 'a dark text on a dark ground takes the lightest');
	pg_assert_same('#000000', $r['onYellow'], 'a text on a light accent shape keeps a dark colour');
	pg_assert_same('#101010', $r['kept'], 'a text that keeps 4.5:1 stays the text colour');
}

// A text's other colours follow the look too: its gradient, its outline,
// its echo and splice, its highlight and a gradient background; and what
// the letters are drawn in keeps 4.5:1 against what they stand on.
function test_image_editor_look_text_effects()
{
	$r = image_editor_look_node('var night = M.LOOKS_READY.filter(function (l) { return l.id === "night"; })[0];' . "\n"
		. 'var grad = function (a, b) { return { kind: "linear", angle: 0, stops: [{ at: 0, color: a }, { at: 1, color: b }] }; };' . "\n"
		. 'var text = function (id, more) { return Object.assign({ id: id, type: "text", text: "Sale", x: 10, y: 10, w: 100, h: 30, size: 20, color: "#222222" }, more); };' . "\n"
		. 'var old = ["#111111", "#333333", "#123123", "#321321", "#ff00ff", "#00ffff", "#ffe066", "#fffffe", "#ffc0cb"];' . "\n"
		. 'var d = { artboard: { width: 400, height: 300, background: "#ffffff" }, layers: [' . "\n"
		. ' text(1, { grad: grad("#111111", "#333333") }), text(2, { hollow: true, outline: { color: "#123123", width: 0.04 } }),' . "\n"
		. ' text(3, { outline: { color: "#321321", width: 0.04 }, echo: { count: 2, dx: 0.1, dy: 0.1, color: "#ff00ff" } }), text(4, { splice: { dx: 0.1, dy: 0.1, color: "#00ffff" } }),' . "\n"
		. ' text(5, { marks: [{ from: 0, to: 2, kind: "marker", color: "#ffe066" }] }), text(6, { bg: "#fffffe", bgGrad: grad("#fffffe", "#ffc0cb") })] };' . "\n"
		. 'var out = M.lookApply(d, night), n = out.layers, ground = out.artboard.background, c = M.lookContrast, all = JSON.stringify(out);' . "\n"
		. 'var low = function (list, on) { return Math.min.apply(null, list.map(function (s) { return c(s.color, on); })); };' . "\n"
		. 'var plain = M.lookApply({ artboard: d.artboard, layers: [text(1, { grad: grad("#111111", "#333333"), hollow: false })] }, night).layers[0];' . "\n"
		. 'console.log(JSON.stringify({ left: old.filter(function (h) { return all.indexOf(h) >= 0; }), ground: ground, grad: low(n[0].grad.stops, ground), two: n[0].grad.stops[0].color !== n[0].grad.stops[1].color,' . "\n"
		. ' hollow: c(n[1].outline.color, ground), mark: c(n[4].color, n[4].marks[0].color), on: low(n[5].bgGrad.stops, n[5].color), own: Object.keys(plain).indexOf("outline") }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array(), $r['left'], 'no colour of a text stays behind');
	pg_assert_true($r['grad'] >= 4.5, 'gradient letters are read on the look\'s ground: ' . $r['grad']);
	pg_assert_true($r['two'], 'and stay a gradient');
	pg_assert_true($r['hollow'] >= 4.5, 'a hollow text\'s outline is read on it: ' . $r['hollow']);
	pg_assert_true($r['mark'] >= 4.5, 'letters are read on their highlight: ' . $r['mark']);
	pg_assert_true($r['on'] >= 4.5, 'and on every colour of their gradient background: ' . $r['on']);
	pg_assert_same(-1, $r['own'], 'a text without an outline gets none');
}

// A locked layer keeps its colours, its effects and its font; the others are
// mapped as if only they were there.
function test_image_editor_look_locked_kept()
{
	$r = image_editor_look_node('var d = M.clone(doc), out;' . "\n"
		. 'd.layers[0].locked = true;' . "\n"
		. 'Object.assign(d.layers[3], { locked: true, bg: "#ffff00", outline: { width: 0.02, color: "#123123" }, marks: [{ from: 0, to: 1, kind: "marker", color: "#00ff00" }] });' . "\n"
		. 'out = M.lookApply(d, look);' . "\n"
		. 'console.log(JSON.stringify({ rect: JSON.stringify(out.layers[0]) === JSON.stringify(d.layers[0]), text: JSON.stringify(out.layers[3]) === JSON.stringify(d.layers[3]), ground: out.artboard.background === look.colors[0], free: [out.layers[1].color, out.layers[2].color], ranked: M.lookColors(d).map(function (c) { return c.color; }), font: out.layers[4].font === "g:" + look.head.family, look: look.colors, left: M.lookLeft(d), none: M.lookLeft(doc) }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['rect'], 'a locked shape stays as it was');
	pg_assert_true($r['text'], 'a locked text too: colour, background, effects, font and weight');
	pg_assert_true($r['ground'], 'the board takes the look\'s ground');
	pg_assert_true(!in_array('#ff0000', $r['ranked'], true), 'a locked colour takes no place of the palette');
	sort($r['free']);
	$accents = array_slice($r['look'], 2, 2);
	sort($accents);
	pg_assert_same($accents, $r['free'], 'the unlocked ones take the first accents');
	pg_assert_true($r['font'], 'the largest unlocked text takes the heading font');
	pg_assert_same(2, $r['left']);
	pg_assert_same(0, $r['none']);
}

// A colour a locked and an unlocked layer share changes on the unlocked one
// alone; an unlocked text on a locked shape is made readable against the
// colour that shape keeps; a picture is not counted as left.
function test_image_editor_look_locked_beside_unlocked()
{
	$r = image_editor_look_node('var d = M.clone(doc), out, two, night = M.LOOKS_READY.filter(function (l) { return l.id === "night"; })[0];' . "\n"
		. 'Object.assign(d.layers[0], { w: 1000, h: 600, color: "#ffffff", locked: true }); d.layers[1].color = "#ffffff"; d.layers[5].locked = true;' . "\n"
		. 'out = M.lookApply(d, night); two = M.lookApply(out, Object.assign({}, night, { shuffle: 1 }));' . "\n"
		. 'console.log(JSON.stringify({ locked: [out.layers[0].color, two.layers[0].color], free: out.layers[1].color, read: M.lookContrast(out.layers[3].color, "#ffffff"), left: M.lookLeft(d) }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('#ffffff', '#ffffff'), $r['locked'], 'kept, a shuffle after it too');
	pg_assert_true($r['free'] !== '#ffffff', 'the unlocked one changes');
	pg_assert_true($r['read'] >= 4.5, 'a text on the kept shape can be read');
	pg_assert_same(1, $r['left'], 'the shape; a picture never changes');
}

// The assistant's step goes the same way and says how many it left.
function test_image_editor_look_locked_assistant()
{
	$r = image_editor_look_node('var run = function (lock) { var d = M.clone(doc), was, r; lock.forEach(function (i) { d.layers[i].locked = true; }); was = d.layers.map(function (l) { return JSON.stringify(l); }); r = M.assistApply(d, { op: "look", look: "night" }, { scope: "canvas" }, {}); return { ok: r.ok, kept: r.kept, same: lock.every(function (i) { return JSON.stringify(d.layers[i]) === was[i]; }) }; };' . "\n"
		. 'console.log(JSON.stringify([run([]), run([3]), run([0, 3])]));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(array('ok' => true, 'kept' => 0, 'same' => true), array('ok' => true, 'kept' => 1, 'same' => true), array('ok' => true, 'kept' => 2, 'same' => true)), $r);
}

// The texts of the largest size take the heading font, the others the
// body font.
function test_image_editor_look_fonts()
{
	$r = image_editor_look_node('var out = M.lookApply(doc, look);' . "\n"
		. 'console.log(JSON.stringify([out.layers[3].font, out.layers[3].weight, out.layers[4].font, out.layers[4].weight]));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('g:Playfair Display', 700, 'g:Open Sans', 400), $r, 'heading and body fonts');
}

// Shuffle starts the accents a place on; grounds and texts stay.
function test_image_editor_look_shuffle()
{
	$r = image_editor_look_node('var colors = function (n) { var out = M.lookApply(doc, Object.assign({}, look, { shuffle: n })); return [out.artboard.background].concat(out.layers.slice(0, 5).map(function (l) { return l.color; })); };' . "\n"
		. 'console.log(JSON.stringify([colors(1), colors(3)]));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('#fafafa', '#00aa00', '#0000aa', '#aa0000', '#101010', '#101010'), $r[0], 'one place on');
	pg_assert_same(array('#fafafa', '#aa0000', '#00aa00', '#0000aa', '#101010', '#101010'), $r[1], 'three places on is round again');
}

// A look from the site's colours: the lightest light one the ground, the
// darkest dark one the text, the rest the accents; none without an accent;
// a bad look leaves the document as it is.
function test_image_editor_look_from_site()
{
	$r = image_editor_look_node('var pair = { id: "classic", head: { family: "Playfair Display", weight: 700 }, line: { family: "Source Sans 3", weight: 400 } };' . "\n"
		. 'console.log(JSON.stringify({' . "\n"
		. ' site: M.lookFromSite([{ color: "#0d6efd" }, { color: "#fff" }, { color: "#212529" }, { color: "#6610f2" }, { color: "url(x)" }], pair),' . "\n"
		. ' noAccent: M.lookFromSite([{ color: "#ffffff" }, { color: "#000000" }], pair),' . "\n"
		. ' bad: JSON.stringify(M.lookApply(doc, { colors: ["#ffffff"] })) === JSON.stringify(doc),' . "\n"
		. ' ready: M.LOOKS_READY.filter(function (l) { return !!M.lookNorm(l); }).length' . "\n"
		. '}));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
	pg_assert_same(array('#ffffff', '#212529', '#0d6efd', '#6610f2', '#0d6efd'), $r['site']['colors'], 'ground, text, accents filled round');
	pg_assert_same('site-classic', $r['site']['id'], 'named by its pair');
	pg_assert_same('Source Sans 3', $r['site']['body']['family'], 'the pair\'s line is the body');
	pg_assert_same(null, $r['noAccent'], 'no look without an accent');
	pg_assert_true($r['bad'], 'an unusable look changes nothing');
	pg_assert_same(6, $r['ready'], 'six fixed looks');
}

// The part's labels belong to the looks part, the fixed looks' fonts are
// in the Google Fonts catalogue.
function test_image_editor_look_labels()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php';

	$strings = pg_image_editor_strings_looks();
	$model = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js');
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_looks.js');

	pg_assert_true(in_array('looks', pg_image_editor_parts(), true), 'a part of the editor');

	foreach (array('sunset', 'ocean', 'forest', 'night', 'pastel', 'mono') as $id) {
		pg_assert_true(strpos($model, "id: '" . $id . "'") !== false, 'the model has ' . $id);
		pg_assert_true(isset($strings['look' . ucfirst($id)]), 'named: ' . $id);
	}

	pg_assert_true(isset($strings['looks'], $strings['lookShuffle']), 'the part and Shuffle are named');
	pg_assert_true(strpos($script, "t('lookShuffle')") !== false, 'Shuffle is in the part');
}
