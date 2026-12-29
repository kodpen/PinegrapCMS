<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the letters of the Artifact Canvas's texts where a text is
 * drawn piece by piece (pg_image_editor_model.js's text section run under
 * Node): curved, letter spaced, typed, and appearing by word or by letter.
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

require_once(__DIR__ . '/image_editor_text_test.php');
require_once(__DIR__ . '/image_editor_looks_hunt_test.php');

// Runs $script as image_editor_text_node() does, with every letter as a
// person sees it 10 px wide (measure) and the signs that only steer the
// drawing none.
function image_editor_text_letters_node($script)
{
	return image_editor_text_node('
		var seg = new Intl.Segmenter("en", { granularity: "grapheme" });
		var bare = function (s) { return String(s).replace(/[\u2066-\u2069\u200e\u200f]/g, ""); };
		var measure = function (font, s) { return Array.from(seg.segment(bare(s).replace(/^\u200d/, ""))).length * 10; };
		var family = "\ud83d\udc68\u200d\ud83d\udc69\u200d\ud83d\udc67", flag = "\ud83c\uddf9\ud83c\uddf7", accent = "e\u0301";
		' . $script);
}

function test_image_editor_text_letters_of_several_signs_stay_whole()
{
	$result = image_editor_text_letters_node('
		var text = "a" + family + flag + accent + "b", base = { type: "text", text: text, size: 20 };
		var spaced = M.textLayout(Object.assign({ spacing: 0.5 }, base), measure);
		var curved = M.textLayout(Object.assign({ arc: 90 }, base), measure);
		var typed = M.textLayout(Object.assign({ typed: 2 }, base), measure);
		var moving = Object.assign({ anim: { "in": { kind: "fade", unit: "letter" } } }, base);
		var units = M.motionUnits(M.textLayout(moving, measure), "letter");
		console.log(JSON.stringify({
			whole: [family, flag, accent],
			spaced: spaced.lines[0].chars.filter(function (c) { return c[0]; }), count: spaced.lines[0].chars.length, all: Array.from(text).length, w: spaced.w,
			curved: curved.curve.letters.map(function (c) { return c.c; }), n: curved.curve.letters[4].n,
			curveTyped: M.textLayout(Object.assign({ arc: 90, typed: 2 }, base), measure).curve.letters.length,
			typed: typed.lines[0].text, typedWidth: typed.lines[0].width,
			units: units.map(function (u) { return [u.from, u.to, u.box.x, u.box.w]; }),
			cut: M.textLayout(Object.assign({ cut: [units[1].from, units[1].to] }, moving), measure).lines[0].text,
			plain: M.textUnitRanges("a b", "letter")
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the letters run: ' . (isset($result['error']) ? $result['error'] : ''));
	list($family, $flag, $accent) = $result['whole'];
	pg_assert_same(array(array('a', 0), array($family, 20), array($flag, 40), array($accent, 60), array('b', 80)), $result['spaced'], 'letter spacing goes between letters, never inside an emoji, a flag or an accented letter');
	pg_assert_same($result['all'], $result['count'], 'one place a code point stays, as marks, typing and outlines count them');
	pg_assert_same(90, $result['w'], 'the spaced width counts letters');
	pg_assert_same(array('a', $family, $flag, $accent, 'b'), $result['curved'], 'a curve turns whole letters');
	pg_assert_same($result['all'] - 1, $result['n'], 'a curved letter keeps its count in the text');
	pg_assert_same(2, $result['curveTyped'], 'a typing curve shows whole letters');
	pg_assert_same(array('a' . $family, 20), array($result['typed'], $result['typedWidth']), 'typing shows an emoji whole');
	pg_assert_same(array(array(0, 1, 0, 10), array(1, 6, 10, 10), array(6, 8, 20, 10), array(8, 10, 30, 10), array(10, 11, 40, 10)), $result['units'], 'an emoji, a flag and an accented letter are one unit each');
	pg_assert_same($family, $result['cut'], 'a unit draws the emoji whole');
	pg_assert_same(array(array(0, 1), array(2, 3)), $result['plain'], 'plain letters are counted as before');
}

// A line's letters are kept in the order they are written; those of a
// right-to-left script are seen from the right on.
function test_image_editor_text_letters_right_to_left()
{
	$result = image_editor_text_letters_node('
		var he = "\u05e9\u05dc\u05d5\u05dd", ar = "\u0628\u0643\u0627";
		var chars = function (text, more) { return M.textLayout(Object.assign({ type: "text", text: text, size: 20 }, more), measure).lines[0].chars.filter(function (c) { return c[0]; }).map(function (c) { return [c[0], c[1]]; }); };
		var strings = function (text, more) { return M.textStrings(M.textLayout(Object.assign({ type: "text", text: text, size: 20 }, more), measure).lines[0]).map(function (p) { return [bare(p.text), p.x]; }); };
		var moving = { type: "text", text: "ab " + he + " \u05d0\u05d1", size: 20, anim: { "in": { kind: "rise", unit: "word" } } };
		var lay = M.textLayout(moving, measure), words = M.motionUnits(lay, "word");
		var marked = M.textLayout({ type: "text", text: he, size: 20, typed: 2, marks: [{ from: 1, to: 4 , kind: "underline" }] }, measure);
		console.log(JSON.stringify({
			spaced: chars(he, { spacing: 0.5 }).map(function (c) { return c[1]; }),
			mixed: chars("ab " + he, { spacing: 0.5 }).map(function (c) { return c[1]; }),
			number: chars("\u05d0 12 \u05d1", { spacing: 0.5 }).map(function (c) { return c[1]; }),
			joined: chars(ar, { spacing: 0.5 }).map(function (c) { return Array.from(c[0]).map(function (d) { return d.codePointAt(0).toString(16); }).join(" "); }),
			ligature: chars("\u0633\u0644\u0627\u0645", { spacing: 0.5 }).map(function (c) { return Array.from(c[0]).map(function (d) { return d.codePointAt(0).toString(16); }).join(" "); }),
			bracket: chars("\u05d0(\u05d1)", { spacing: 0.5 }).map(function (c) { return [c[0], c[1]]; }).filter(function (c) { return /[()]/.test(c[0]); }),
			curved: M.textLayout({ type: "text", text: he, size: 20, arc: 60 }, measure).curve.letters.map(function (c) { return c.x; }),
			typed: strings("ab " + he, { typed: 5 }), typedNumber: strings("\u05d0 123", { typed: 4 }),
			back: M.textLayout({ type: "text", text: he, size: 20, typed: 1 }, measure).back,
			boxes: words.map(function (u) { return [u.box.x, u.box.w]; }),
			cut: words.map(function (u) { return M.textStrings(M.textLayout(Object.assign({ cut: [u.from, u.to] }, moving), measure).lines[0])[0].x; }),
			cutBack: M.textLayout(Object.assign({ cut: [words[1].from, words[1].to] }, moving), measure).back.x,
			marks: M.marksRects(marked, [{ from: 1, to: 4, kind: "underline" }]).map(function (m) { return [m.x, m.w]; }),
			latin: strings("abcd", { typed: 2 })
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the letters run: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(60, 40, 20, 0), $result['spaced'], 'the first Hebrew letter of a spaced line stands at its right');
	pg_assert_same(array(0, 20, 40, 120, 100, 80, 60), $result['mixed'], 'Latin letters before it stay where they were');
	pg_assert_same(array(100, 80, 40, 60, 20, 0), $result['number'], 'a number between two Hebrew letters reads from its left');
	pg_assert_same(array('628 200d 200f', '200d 643 200d 200f', '200d 627'), $result['joined'], 'Arabic letters drawn one by one keep their joined shapes');
	pg_assert_same(array('633 200d 200f', '200d 644 627', '645'), $result['ligature'], 'a lam and its alef are one sign that joins nothing after it');
	pg_assert_same(array(array("\u{2067}(\u{2069}", 40), array("\u{2067})\u{2069}", 0)), $result['bracket'], 'a bracket between Hebrew letters faces the other way');
	pg_assert_true(($result['curved'][0] > $result['curved'][1]) && ($result['curved'][2] > $result['curved'][3]), 'a curved Hebrew word begins at the curve\'s right');
	pg_assert_same(array(array('ab ', 0), array('של', 50)), $result['typed'], 'typed Hebrew letters come where the whole line has them');
	pg_assert_same(array(array('א ', 30), array('12', 0)), $result['typedNumber'], 'a number typed in Hebrew comes from its left');
	pg_assert_same(array(30, 10), array($result['back']['x'], $result['back']['w']), 'the background covers the letter typed');
	pg_assert_same(array(array(0, 20), array(60, 40), array(30, 20)), $result['boxes'], 'the word written first is the one at the right');
	pg_assert_same(array(0, 60, 30), $result['cut'], 'each word appears where the whole text has it');
	pg_assert_same(60, $result['cutBack'], 'with its background');
	pg_assert_same(array(array(20, 10)), $result['marks'], 'a mark lies under the typed letters alone');
	pg_assert_same(array(array('ab', 0)), $result['latin'], 'a Latin text types as before');
}

// The letters some fonts draw differently by language (the small i of a
// face drawn in capitals) are the stage's in the save: every canvas a text
// is drawn on and a saved SVG's text carry the page's language.
function test_image_editor_text_letters_page_language()
{
	$result = image_editor_looks_hunt_node('
		Object.defineProperty(Object.prototype, "setProperty", { value: function () {}, writable: true, configurable: true });
		var made = [], tag = document.createElement;
		document.documentElement = { lang: "tr" };
		document.createElement = function (t) { var n = tag(t); if (t === "canvas") { made.push(n); n.getContext = function () { var c = this; return new Proxy({}, { get: function (o, k) { return (k in o) ? o[k] : ((k === "canvas") ? c : function (s) { return (k === "measureText") ? { width: String(s).length * 10 } : { a: 1, b: 0, c: 0, d: 1 }; }); } }); }; } return n; };
		var l = Object.assign(M.textDefaults(), { type: "text", text: "Fikir", x: 0, y: 0, rot: 0, opacity: 0.5, echo: { count: 2, dx: 0.1, dy: 0.1 }, grad: { kind: "linear", angle: 0, stops: [{ at: 0, color: "#ff0000" }, { at: 1, color: "#0000ff" }] } });
		var e = fake([l]), g = tag("canvas"), type = Editor.layerTypes.text;
		window.PgImageEditor.parts.gradPaint = function () { return "#000000"; };
		window.PgImageEditor.parts.gradNode = function () { var n = new Node("linearGradient"); n.setAttribute("id", "g"); return n; };
		e.loadTextFont = function () {};
		type.paint.call(e, document.createElement("canvas").getContext("2d"), l);
		var langs = made.map(function (c) { return c.lang; });
		var stage = find(type.node.call(e, l), "text").getAttribute("lang");
		e.svgWriting = true;
		console.log(JSON.stringify({ langs: langs, stage: stage, file: find(type.node.call(e, l), "text").getAttribute("lang") }));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the painter runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_true(count($result['langs']) >= 5, 'the text, its echo and its gradient have canvases of their own');
	// The first canvas is the save's own, which this part does not make.
	pg_assert_same(array('tr'), array_values(array_unique(array_slice($result['langs'], 1))), 'each in the page\'s language');
	pg_assert_same(null, $result['stage'], 'the stage has it from the page');
	pg_assert_same('tr', $result['file'], 'a saved SVG says it');
}

// A picture fill whose file is gone: the letters stay in the text's colour
// on the stage as in the save, and the stage is drawn again when that is
// known.
function test_image_editor_text_letters_lost_picture()
{
	$result = image_editor_looks_hunt_node('
		var images = [], drawn = 0;
		global.Image = function () { images.push(this); };
		var l = Object.assign(M.textDefaults(), { type: "text", text: "Sea", color: "#123456", x: 0, y: 0, rot: 0, opacity: 1, pic: { fileId: 5, src: "/gone.jpg" } });
		var e = fake([l]), type = Editor.layerTypes.text;
		e.loadTextFont = function () {};
		e.renderView = function () { drawn++; };
		var before = !!find(type.node.call(e, l), "image");
		type.node.call(e, l);
		var asked = images.length;
		images[0].onerror(new Error("404"));
		setTimeout(function () {
			var n = type.node.call(e, l);
			console.log(JSON.stringify({ before: before, asked: asked, drawn: drawn, after: !!find(n, "image"), fill: find(n, "text").getAttribute("fill") }));
		}, 5);');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the stage draws: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(true, 1), array($result['before'], $result['asked']), 'the picture is shown while it loads, asked for once');
	pg_assert_same(1, $result['drawn'], 'the stage is drawn again when it does not load');
	pg_assert_same(array(false, '#123456'), array($result['after'], $result['fill']), 'the letters are in the text\'s colour');
}
