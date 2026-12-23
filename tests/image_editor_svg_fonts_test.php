<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the font of the words left in a drawing on the Artifact Canvas
 * (the last block of assets/js/pg_image_editor_svg.js and its two functions in the model,
 * run under Node): which face a word names, what a font file says it is, and
 * the layer's picture with the faces inside, over a stand-in of the page.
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
function image_editor_svg_fonts_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiesf');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . '), fs = require("fs");' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The part over a stand-in of the page. A drawing's markup is written here
// as "family/weight/style:letters" per word, joined by "|". $answer gives
// the answer of the action font.
function image_editor_svg_fonts_part($answer, $script)
{
	return image_editor_svg_fonts_node(
		'var asked = [], added = [], waits = [], font = fs.readFileSync(' . json_encode(__DIR__ . '/fixtures/outline/fixture.ttf') . ');' . "\n"
		. 'var bytes = font.buffer.slice(font.byteOffset, font.byteOffset + font.length);' . "\n"
		. 'var word = function (s) { var m = /^(?:<text )?(.*)\/(\d+)\/(\w+):(.*)$/.exec(s), n = { cs: { fontFamily: m[1], fontWeight: m[2], fontStyle: m[3] }, letters: m[4], named: "", childNodes: [{ nodeType: 3, nodeValue: m[4] }] };' . "\n"
		. '  n.closest = function () { return n; }; n.style = { setProperty: function (k, v) { n.named = v; } }; return n; };' . "\n"
		. 'var markupNode = function (s) { var kids = s.split("|").map(word); return { kids: kids, childNodes: [], closest: function () { return null; }, querySelectorAll: function () { return kids; } }; };' . "\n"
		. 'var element = function () { return { setAttribute: function () {}, appendChild: function (c) { return c; }, attachShadow: function () { return { appendChild: function () {} }; } }; };' . "\n"
		. 'global.window = { PgGoogleFonts: { all: function () { return ["Inter", "Lora"]; } }, getComputedStyle: function (n) { return n.cs; }, FontFace: function (name, buf, d) { this.family = name; this.d = d; } };' . "\n"
		. 'global.document = { createElement: element, createElementNS: element, body: { appendChild: function () {}, removeChild: function () {} }, fonts: { add: function (f) { added.push(f.family); } } };' . "\n"
		. 'global.Blob = function (p) { this.p = p; };' . "\n"
		. 'global.FileReader = function () { this.readAsDataURL = function () { this.result = "data:font/ttf;base64,FONT"; this.onload(); }; };' . "\n"
		. 'global.XMLSerializer = function () { this.serializeToString = function (n) { return n.kids.map(function (k) { return k.named + ":" + k.letters; }).join("|"); }; };' . "\n"
		. 'global.Image = function () { var i = this; Object.defineProperty(i, "src", { set: function (v) { i.at = v; i.complete = true; setImmediate(i.onload); } }); };' . "\n"
		. 'global.setTimeout = function (f, ms) { waits.push({ f: f, ms: ms }); };' . "\n"
		. 'var used = null, own = { ready: function (l) { this.pictures[X.svgPictureSrc(this.doc, l)] = "plain"; return Promise.resolve(); }, paint: function (g, l) { used = this.pictures[X.svgPictureSrc(this.doc, l)]; }, node: function (l) { return markupNode(l.markup); } };' . "\n"
		. 'var Editor = function () {}; Editor.layerTypes = { svg: own }; Editor.views = [];' . "\n"
		. 'var answer = ' . $answer . ';' . "\n"
		. 'var X = { Editor: Editor, M: M, SVGNS: "svg", config: function () { return { api: "x" }; }, svgMarkupNode: markupNode, svgPictureSrc: function (doc, l, o) { return o ? o.rules + o.markup : l.markup; },' . "\n"
		. '  post: function (b) { asked.push(b.action === "font" ? b.family + " " + b.weight + (b.italic ? "i" : "") : b.action); return b.action === "font" ? answer() : Promise.resolve({ json: function () { return Promise.resolve({ status: "success", fonts: ["Own Face"] }); } }); } };' . "\n"
		. 'var good = function () { return Promise.resolve({ ok: true, headers: { get: function () { return "font/ttf"; } }, arrayBuffer: function () { return Promise.resolve(bytes); } }); };' . "\n"
		. 'global.window.PgImageEditor = { parts: X };' . "\n"
		. 'var part = fs.readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_svg.js') . ', "utf8"); (0, eval)(part.slice(part.lastIndexOf("\n(function (X) {")));' . "\n"
		. 'var e = new Editor(); e.doc = { layers: [] }; e.pictures = {}; e.renderView = function () {};' . "\n"
		. 'var layer = function (m) { return { type: "svg", markup: "<text " + m }; };' . "\n"
		. $script
	);
}

// The first family the site knows; a system font before it ends the search,
// one nobody knows is passed; the alias stands right before the family.
function test_image_editor_svg_fonts_face()
{
	$r = image_editor_svg_fonts_node(
		'var known = { inter: "Inter", "playfair display": "Playfair Display" };' . "\n"
		. 'var f = function (a, b, c) { return M.svgWordFace(a, b, c, known); };' . "\n"
		. 'console.log(JSON.stringify([f("inter, Arial", "700", "normal"), f("\"Playfair Display\", serif", "450", "italic"), f("Arial, Inter", "400", "normal"), f("Gotham, \'Inter\', serif", "800", "oblique 14deg"), f("Gotham", "400", "normal"), f("", "", ""), f("constructor", "400", "normal")]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('Inter', $r[0]['family'], 'written in another case');
	pg_assert_same('"pgie-w-inter-700", inter, Arial', $r[0]['stack'], 'alias before the family');
	pg_assert_same('pgie-w-playfair-display-500i', $r[1]['alias'], 'a face each for weight and slant, weight to hundreds');
	pg_assert_same('', $r[2]['family'], 'a system font first');
	pg_assert_false($r[2]['unknown'], 'a system font is not unknown');
	pg_assert_same('Gotham, "pgie-w-inter-800i", \'Inter\', serif', $r[3]['stack'], 'a font the computer may have stays before');
	pg_assert_true($r[4]['unknown'] && ($r[4]['family'] === ''), 'nobody knows it');
	pg_assert_same('', $r[5]['family'], 'no list');
	pg_assert_same('', $r[6]['family'], 'not a family of the list');
}

// What the file is counts, not what was asked; bytes cut short: as asked.
function test_image_editor_svg_fonts_facts()
{
	$r = image_editor_svg_fonts_node(
		'var make = function (weight, sel) { var b = Buffer.alloc(200); b.writeUInt32BE(0x10000, 0); b.writeUInt16BE(1, 4); b.write("OS/2", 12); b.writeUInt32BE(40, 20); b.writeUInt16BE(weight, 44); b.writeUInt16BE(sel, 102); return b.buffer.slice(b.byteOffset, b.byteOffset + 200); };' . "\n"
		. 'console.log(JSON.stringify([M.svgFontFacts(make(400, 0x40), 700, true), M.svgFontFacts(make(700, 0x21), 700, false), M.svgFontFacts(new ArrayBuffer(3), 600, true)]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('weight' => 400, 'italic' => false), $r[0], 'the family has neither');
	pg_assert_same(array('weight' => 700, 'italic' => true), $r[1], 'an italic file');
	pg_assert_same(array('weight' => 600, 'italic' => true), $r[2], 'cut short');
}

// The picture holds each face as data and names it, one fetch a face for
// all layers; the layer's markup stays as written, the stage names it too.
function test_image_editor_svg_fonts_picture()
{
	$r = image_editor_svg_fonts_part('function () { return good(); }',
		'var a = layer("Inter/400/normal:one|Inter/700/normal:two|Lora/400/italic:three|Arial/400/normal:four"), b = layer("Inter/700/normal:five"), was = a.markup;' . "\n"
		. 'Promise.all([own.ready.call(e, a), own.ready.call(e, b)]).then(function () { return own.ready.call(e, a); }).then(function () {' . "\n"
		. '  own.paint.call(e, {}, a); var node = own.node.call(e, a);' . "\n"
		. '  console.log(JSON.stringify({ asked: asked.sort(), added: added.length, src: used.at, kept: a.markup === was, plain: e.pictures[was], stage: node.kids.map(function (k) { return k.named; }) }));' . "\n"
		. '});'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('Inter 400', 'Inter 700', 'Lora 400i'), $r['asked'], 'one fetch a face, none for a system font');
	pg_assert_same(3, $r['added'], 'the stage has the same faces');
	pg_assert_same(3, substr_count($r['src'], 'base64,FONT'), 'three faces as data');
	pg_assert_contains('"pgie-w-inter-700", Inter:two', $r['src'], 'a word named by its face');
	pg_assert_contains('|:four', $r['src'], 'a system font as written');
	pg_assert_true($r['kept'], 'the document is not touched');
	pg_assert_same('plain', $r['plain'], 'the plain picture stays');
	pg_assert_same(array('"pgie-w-inter-400", Inter', '"pgie-w-inter-700", Inter', '"pgie-w-lora-400i", Lora', ''), $r['stage'], 'the stage names them');
}

// A refused face, and one that does not come in time: the drawing is
// painted as written and the save goes on.
function test_image_editor_svg_fonts_without_a_face()
{
	$script = 'var a = layer("Inter/400/normal:one"); var end = function () { own.paint.call(e, {}, a); console.log(JSON.stringify({ used: used, asked: asked.length, waits: waits.map(function (w) { return w.ms; }) })); };' . "\n"
		. 'own.ready.call(e, a).then(function () { return own.ready.call(e, a); }).then(end); setImmediate(function () { if (late) { waits.forEach(function (w) { w.f(); }); global.setTimeout = function (f) { f(); }; } });';
	$refused = image_editor_svg_fonts_part('function () { return Promise.resolve({ ok: false, headers: { get: function () { return ""; } } }); }', 'var late = false;' . "\n" . $script);
	$late = image_editor_svg_fonts_part('function () { return new Promise(function () {}); }', 'var late = true;' . "\n" . $script);

	if ($refused === null) {
		return;
	}

	pg_assert_same('plain', isset($refused['used']) ? $refused['used'] : $refused['error'], 'refused: as written');
	pg_assert_same(1, $refused['asked'], 'a refused face is not asked at once again');
	pg_assert_same('plain', isset($late['used']) ? $late['used'] : $late['error'], 'late: as written');
	pg_assert_same(8000, $late['waits'][0], 'the longest wait');
}

// A family the catalogue does not have is looked for among the site's own,
// asked once.
function test_image_editor_svg_fonts_site_family()
{
	$r = image_editor_svg_fonts_part('function () { return good(); }',
		'var a = layer("Own Face/400/normal:one|Nobody/400/normal:two");' . "\n"
		. 'own.ready.call(e, a).then(function () { return own.ready.call(e, layer("Nobody/700/normal:x")); }).then(function () { own.paint.call(e, {}, a); console.log(JSON.stringify({ asked: asked, src: used.at })); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('text_fonts', 'Own Face 400'), $r['asked'], 'the site\'s list once, then its face only');
	pg_assert_contains('"pgie-w-own-face-400", Own Face:one', $r['src'], 'the site\'s family');
}
