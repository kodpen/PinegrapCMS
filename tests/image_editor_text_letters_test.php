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
