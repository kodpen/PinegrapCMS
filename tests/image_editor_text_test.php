<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's text layers: the one line layout the stage
 * and the saved overlay share (assets/js/pg_image_editor_model.js, run under
 * Node), the font list and the text labels.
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
function image_editor_text_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgietext');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Every character 10 px wide: a measure the tests can count on.
function image_editor_text_measure()
{
	return 'var measure = function (font, s) { return Array.from(s).length * 10; };' . "\n";
}

function test_image_editor_text_layout_lines_and_alignment()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var base = { text: "abcd\nab", size: 20, lineHeight: 1.5, align: "left" };
		var out = {};
		["left", "center", "right"].forEach(function (a) {
			out[a] = M.textLayout(Object.assign({}, base, { align: a }), measure);
		});
		console.log(JSON.stringify(out));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the layout runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(40, $result['left']['w'], 'the widest line sets the width');
	pg_assert_same(60, $result['left']['h'], 'two lines of 1.5 times the size');
	pg_assert_same(array(0, 0), array($result['left']['lines'][0]['x'], $result['left']['lines'][1]['x']), 'left: both lines start at the left');
	pg_assert_same(10, $result['center']['lines'][1]['x'], 'centre: the short line sits in the middle');
	pg_assert_same(20, $result['right']['lines'][1]['x'], 'right: the short line ends at the right');
	// 30 px a line, the 0.8/0.2 ascent and descent of 20 px: 5 px above.
	pg_assert_same(array(21, 51), array($result['left']['lines'][0]['base'], $result['left']['lines'][1]['base']), 'baselines in the middle of each line');
}

function test_image_editor_text_layout_spacing_and_background()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var spaced = M.textLayout({ text: "abc", size: 10, spacing: 0.5 }, measure);
		var boxed = M.textLayout({ text: "ab", size: 10, bg: "#000", pad: 0.5, lineHeight: 1 }, measure, function () { return { ascent: 7, descent: 3 }; });
		var empty = M.textLayout({ text: "", size: 10 }, measure);
		console.log(JSON.stringify({ spaced: spaced, boxed: boxed, empty: empty }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('a', 0), array('b', 15), array('c', 30)), $result['spaced']['lines'][0]['chars'], 'each character placed after the spacing');
	pg_assert_same(40, $result['spaced']['w'], 'no spacing after the last character');
	pg_assert_same(array(30, 20, 5), array($result['boxed']['w'], $result['boxed']['h'], $result['boxed']['pad']), 'a background adds its padding round the text');
	pg_assert_same(array(5, 12), array($result['boxed']['lines'][0]['x'], $result['boxed']['lines'][0]['base']), 'the text sits inside the padding on the font\'s baseline');
	pg_assert_same(6, $result['empty']['w'], 'an empty text keeps room for the caret');
}

function test_image_editor_text_fit_keeps_the_aligned_side()
{
	$result = image_editor_text_node('
		var layout = { w: 60, h: 30 };
		console.log(JSON.stringify(["left", "center", "right"].map(function (a) {
			return M.textFit({ x: 100, y: 50, w: 40, h: 30, align: a }, layout);
		})));');

	if ($result === null) {
		return;
	}

	pg_assert_same(100, $result[0]['x'], 'left text grows to the right');
	pg_assert_same(90, $result[1]['x'], 'centred text grows both ways');
	pg_assert_same(80, $result[2]['x'], 'right text grows to the left');
	pg_assert_same(array(50, 60, 30), array($result[1]['y'], $result[1]['w'], $result[1]['h']), 'the top stays, the box takes the layout');
}

// Before a letter is typed the box measures the hint, so it holds the
// whole of it; a typed text is measured as it is.
function test_image_editor_text_shown_is_the_hint_until_typed()
{
	$result = image_editor_text_node('
		var empty = { text: "", size: 20 }, typed = { text: "Hi", size: 20 };
		console.log(JSON.stringify([M.textShown(empty, "Type here"), empty.text, M.textShown(typed, "Type here") === typed, M.textShown({ size: 20 }, "Type here").text]));');

	if ($result === null) {
		return;
	}

	pg_assert_same('Type here', $result[0]['text'], 'an empty text shows the hint');
	pg_assert_same('', $result[1], 'the layer itself stays empty');
	pg_assert_true($result[2], 'a typed text is measured as typed');
	pg_assert_same('Type here', $result[3], 'a text with no field is empty too');
}

// A text added in the middle: its fitted box (the hint's width) is centred
// on the view's middle whatever its alignment.
function test_image_editor_text_middle_centres_the_whole_box()
{
	$result = image_editor_text_node('
		var layout = { w: 90, h: 30 };
		console.log(JSON.stringify(["left", "center", "right"].map(function (a) {
			var l = { y: 50, w: 10, h: 30, align: a };

			l.x = M.textMiddleX(l, layout, 500);
			return M.textFit(l, layout).x;
		})));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(455, 455, 455), $result, 'the box spans 455 to 545 for every alignment');
}

function test_image_editor_text_resize_scales_the_letters()
{
	$result = image_editor_text_node('
		var start = { x: 0, y: 0, w: 100, h: 40, size: 20, rot: 0 };
		var turned = { x: 0, y: 0, w: 100, h: 40, size: 20, rot: 90 };
		console.log(JSON.stringify({
			corner: M.textResize(start, { x: 0, y: 0, w: 200, h: 80 }, "se"),
			side: M.textResize(start, { x: -50, y: 0, w: 150, h: 40 }, "w"),
			turned: M.textResize(turned, { x: 0, y: 0, w: 200, h: 80 }, "se"),
			tiny: M.textResize(start, { x: 0, y: 0, w: 1, h: 0.1 }, "se")
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 200, 'h' => 80, 'size' => 40), $result['corner'], 'a corner doubles the letters and keeps the opposite corner');
	pg_assert_same(array('x' => -50, 'y' => -10, 'w' => 150, 'h' => 60, 'size' => 30), $result['side'], 'a side scales by the width, the right side and the middle stay');
	// Turned 90 degrees, the frame's top left corner stays at (70, -30):
	// the middle moves from (50, 20) to (30, 70).
	pg_assert_same(array('x' => -70, 'y' => 30, 'w' => 200, 'h' => 80, 'size' => 40), $result['turned'], 'a turned text keeps the corner of its own frame');
	pg_assert_same(2, $result['tiny']['size'], 'the letters keep a smallest size');
}

function test_image_editor_text_fonts_and_effects()
{
	$result = image_editor_text_node('
		console.log(JSON.stringify({
			site: M.textFamily("g:Open Sans"),
			bad: M.textFamily("g:Evil\"; } body { x"),
			unknown: M.textFamily("nope") === M.TEXT_FONTS.sans,
			font: M.textFont({ size: 12.345, weight: 700, italic: true, font: "serif" }),
			fx: M.textEffects({ size: 50, bg: "#fff", radius: 0.2, outline: { color: "#000", width: 0.04 }, shadow: { color: "rgba(0,0,0,.5)", blur: 0.1, dx: 0.02, dy: 0.04 } }),
			none: M.textEffects({ size: 50, bg: "", radius: 0.2, outline: { color: "#000", width: 0 } })
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(strpos($result['site'], '"Open Sans", ') === 0, 'a site font comes first, quoted');
	pg_assert_true(strpos($result['bad'], '"Evil body x", ') === 0, 'quotes and braces are dropped from a site font\'s family: ' . $result['bad']);
	pg_assert_true($result['unknown'], 'an unknown font is the plain sans');
	pg_assert_same(0, strpos($result['font'], 'italic 700 12.35px Georgia'), 'the canvas font string');
	pg_assert_same(array('color' => '#000', 'width' => 2), $result['fx']['outline'], 'the outline width in px');
	pg_assert_same(array('color' => 'rgba(0,0,0,.5)', 'blur' => 5, 'dx' => 1, 'dy' => 2), $result['fx']['shadow'], 'the shadow in px');
	pg_assert_same(10, $result['fx']['radius'], 'the corner radius in px');
	pg_assert_same(array(null, null, 0), array($result['none']['outline'], $result['none']['shadow'], $result['none']['radius']), 'no background, no radius; a zero outline is none');
}

// The face is asked again for a layer whose text has letters the earlier
// asks did not hold (digits, then Cyrillic), so each part of a Google font
// is loaded before the draw; a text of known letters asks nothing.
function test_image_editor_text_font_letters_asked_per_text()
{
	$result = image_editor_text_node('
		console.log(JSON.stringify({
			first: M.textFontLetters("", "Sale 20"),
			same: M.textFontLetters("Sale 20", "sale 02 Sale"),
			cyrillic: M.textFontLetters("Sale 20", "Скидка 20"),
			empty: M.textFontLetters("", ""),
			pair: M.textFontLetters("a", "a\ud83d\ude00")
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_same('Sale 20', $result['first'], 'a first text asks its own letters, each once');
	pg_assert_same('s', $result['same'], 'only the letters not asked yet');
	pg_assert_same('Скида', $result['cyrillic'], 'a second text of another part asks that part');
	pg_assert_same('', $result['empty'], 'an empty text asks nothing');
	pg_assert_same("\u{1F600}", $result['pair'], 'a surrogate pair is one letter');
}

function test_image_editor_text_site_families()
{
	$json = json_encode(array(
		array('family' => 'Open Sans', 'weights' => array('400', '700')),
		array('family' => 'Lobster', 'enabled' => false),
		array('family' => 'Bad"; } x {', 'weights' => array('400')),
		array('family' => ''),
		'not a font'));

	pg_assert_same(array('Open Sans', 'Bad x'), pg_image_editor_text_families($json), 'enabled families, cleaned for quoting');
	pg_assert_same(array(), pg_image_editor_text_families("https://fonts.googleapis.com/css2?family=Roboto\n"), 'the old one-URL-a-line form names none');
	pg_assert_same(array(), pg_image_editor_text_families(''), 'nothing set');
}

function test_image_editor_text_labels_cover_the_tool()
{
	$strings = pg_image_editor_strings_text();
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_text.js');

	preg_match_all("/t\\('(text[A-Za-z0-9]+|layer_text|hintText)'\\)|\\['[^']*', '(text[A-Za-z0-9]+)'\\]/", $source, $m);

	foreach (array_filter(array_merge($m[1], $m[2])) as $key) {
		pg_assert_true(isset($strings[$key]), 'the label ' . $key . ' is in pg_image_editor_strings_text()');
	}

	foreach (array(300, 400, 500, 600, 700, 800, 900) as $weight) {
		pg_assert_true(isset($strings['textWeight' . $weight]), 'weight ' . $weight . ' has a label');
	}
}

// A painter with no stage (a picture drawn in the background, a download)
// draws a text at its box fitted to the measured layout, as the stage's
// textNode() does: the aligned side kept, whatever width was stored.
function test_image_editor_text_paint_fits_the_stored_box()
{
	$text = json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_text.js');
	$result = image_editor_text_node('
		var calls = [];
		function ctx(log) {
			return {
				getTransform: function () { return { a: 1, b: 0 }; },
				setTransform: function () {}, beginPath: function () {}, rect: function () {}, fill: function () {},
				strokeText: function () {}, fillText: function () {},
				measureText: function (s) { return { width: Array.from(s).length * 10 }; },
				translate: function (x, y) { if (log) { calls.push([x, y]); } },
				rotate: function () {}, drawImage: function () {}
			};
		}
		var Editor = function () {};
		Editor.prototype = {};
		Editor.layerTypes = {}; Editor.selectTools = []; Editor.panels = {}; Editor.hints = {};
		Editor.pointers = {}; Editor.keys = []; Editor.views = []; Editor.inits = []; Editor.headers = {};
		var noop = function () {};
		global.window = { PgImageEditor: { parts: { Editor: Editor, M: M, SVGNS: "", find: noop, t: String, el: noop, icon: noop,
			button: noop, part: noop, iconRow: noop, slideRow: noop, icons: {}, config: function () { return {}; } } } };
		global.document = { createElement: function () { return { getContext: function () { return ctx(false); } }; } };
		require(' . $text . ');
		var paint = Editor.layerTypes.text.paint, editor = { loadTextFont: noop };
		var out = ["left", "center", "right"].map(function (a) {
			var l = { type: "text", text: "YENI", size: 20, align: a, x: 100, y: 50, w: 200, h: 40, rot: 0 };
			var lay = M.textLayout(l, function (f, s) { return Array.from(s).length * 10; }, function () { return { ascent: 16, descent: 4 }; });
			calls = [];
			paint.call(editor, ctx(true), l);
			return { left: calls[0][0] - lay.w / 2, fit: M.textFit(l, lay).x };
		});
		console.log(JSON.stringify(out));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the text part ran: ' . json_encode($result));

	foreach ($result as $i => $row) {
		pg_assert_same((float) $row['fit'], round((float) $row['left'], 2), 'drawn at the fitted x (' . array('left', 'centre', 'right')[$i] . ')');
	}

	pg_assert_same(100.0, (float) $result[0]['fit'], 'a left text keeps its x');
	pg_assert_true($result[2]['fit'] > $result[1]['fit'] && $result[1]['fit'] > 100, 'centred and right texts keep their middle and right side');
}

// A typing text's letters sit where the finished, aligned line has them:
// the cut keeps the full layout's box and each line's x (stage and
// painter both draw from textLayout() with `typed`).
function test_image_editor_text_typed_letters_keep_their_final_place()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var out = {};
		["left", "center", "right"].forEach(function (a) {
			var l = { text: "YENI URUN", size: 20, align: a, x: 100, y: 0, w: 120 };
			var full = M.textLayout(l, measure), fx = M.textFit(l, full).x + full.lines[0].x;
			out[a] = { full: fx };
			[3, 6].forEach(function (n) {
				var t = Object.assign({}, l, { typed: n }), lay = M.textLayout(t, measure);
				out[a][n] = { x: M.textFit(t, lay).x + lay.lines[0].x, text: lay.lines[0].text, w: lay.w, back: lay.back };
			});
		});
		var two = { text: "AB\nCDEF", size: 20, align: "center", bg: "#000", pad: 0.5 };
		out.lines = M.textLayout(Object.assign({}, two, { typed: 4 }), measure);
		out.none = M.textLayout(Object.assign({}, two, { typed: 0 }), measure).back;
		console.log(JSON.stringify(out));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the layout runs: ' . (isset($result['error']) ? $result['error'] : ''));
	// The stored box is 120 wide, the text 90: the fitted box starts at 100,
	// 115 or 130; the typed letters start there too, whatever the count.
	pg_assert_same(array(100, 115, 130), array($result['left']['full'], $result['center']['full'], $result['right']['full']), 'the finished line starts at its aligned place');

	foreach (array('left', 'center', 'right') as $a) {
		foreach (array('3', '6') as $n) {
			pg_assert_same($result[$a]['full'], $result[$a][$n]['x'], $a . ', ' . $n . ' of 9 letters: the first letter is where the finished line has it');
			pg_assert_same(90, $result[$a][$n]['w'], $a . ', ' . $n . ': the box keeps the finished line\'s width');
		}
	}

	pg_assert_same('YEN', $result['center']['3']['text'], 'three letters shown');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 60, 'h' => 25), $result['left']['6']['back'], 'left: the background covers the letters typed so far');
	// The box is fitted to the one line, so its letters start at the box's
	// left for every alignment; the box itself sits at 100, 115 or 130.
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 60, 'h' => 25), $result['right']['6']['back'], 'right: the background covers the typed letters from the line\'s start');

	// "AB\nCDEF" centred, four characters typed ("AB", new line, "C"):
	// AB stays in the middle of the finished box, C starts the second line.
	$lines = $result['lines']['lines'];
	pg_assert_same(array('AB', 'C'), array($lines[0]['text'], $lines[1]['text']), 'multi-line: the lines typed so far');
	pg_assert_same(array(20, 10), array($lines[0]['x'], $lines[1]['x']), 'multi-line: each line keeps the finished line\'s x');
	pg_assert_same(60, $result['lines']['w'], 'multi-line: the box keeps the finished width');
	// Padding 10: AB from 20 to 40, C from 10 to 20, padded on both sides.
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 50, 'h' => 70), $result['lines']['back'], 'multi-line: the background spans the typed lines');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 0, 'h' => 0), $result['none'], 'no letter typed: no background');
}

// The stage and the painter cut a typing text the same way: the full text
// with `typed`, never a shorter text fitted on its own.
function test_image_editor_text_typed_shared_by_stage_and_painter()
{
	$motion = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_motion.js');
	$render = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_render.js');

	pg_assert_true(strpos($motion, '{ typed: st.chars }') !== false, 'the stage cuts with typed');
	pg_assert_true(strpos($render, '{ typed: st.chars }') !== false, 'the painter cuts with typed');
	pg_assert_true(strpos($motion . $render, '.slice(0, st.chars)') === false, 'neither cuts the text itself');
}

// A curved text (arc, degrees): each letter's place and angle on the
// circle whose arc is the line's width, from the one layout; the box is
// the curve's bounds. 0, absent or no number is straight.
function test_image_editor_text_curve_places_letters_on_the_arc()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var base = { text: "abcd", size: 20, align: "left" };
		var lay = function (arc) { return M.textLayout(Object.assign({}, base, { arc: arc }), measure); };
		var up = lay(90), down = lay(-90), full = lay(360);
		console.log(JSON.stringify({
			straight: [lay(0).curve || null, lay(undefined).curve || null, lay("x").curve || null, M.textCurve(lay(0), 0)],
			up: up, down: down, full: full, over: lay(900).curve.arc, under: lay(-900).curve.arc
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the curve runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(null, null, null, null), $result['straight'], 'no arc, 0 or no number: a straight text');

	$up = $result['up']['curve']['letters'];
	pg_assert_same(4, count($up), 'a letter each');
	pg_assert_same(array('a', 'b', 'c', 'd'), array_column($up, 'c'), 'the letters in order');
	// The line is 40 wide, bent through 90 degrees: the radius is 40 / (pi / 2);
	// the letters' middles at -15, -5, 5 and 15 along it.
	pg_assert_same(array(-33.75, -11.25, 11.25, 33.75), array_column($up, 'a'), 'each letter turned by its place on the arc');
	pg_assert_same(round($result['up']['w'], 2), round($up[0]['x'] + $up[3]['x'], 2), 'the letters mirror round the box\'s middle');
	pg_assert_true($up[1]['y'] < $up[0]['y'], 'a plus bends upward: the middle letters stand higher');

	$down = $result['down']['curve']['letters'];
	pg_assert_same(array(33.75, 11.25, -11.25, -33.75), array_column($down, 'a'), 'a minus turns the other way');
	pg_assert_true($down[1]['y'] > $down[0]['y'], 'a minus bends downward');

	$c = $result['up']['curve'];
	$r = sqrt(pow($up[2]['x'] - $c['cx'], 2) + pow($up[2]['y'] - $c['cy'], 2));
	pg_assert_same(round(40 / (M_PI / 2), 1), round($r, 1), 'the baseline lies on the circle whose arc is the line\'s width');

	pg_assert_same(array(-135.0, -45.0, 45.0, 135.0), array_map('floatval', array_column($result['full']['curve']['letters'], 'a')), '360: the line goes round the whole circle');
	pg_assert_true($result['up']['h'] > 25, 'the box is the curve\'s bounds: taller than one straight line');

	foreach ($up as $letter) {
		pg_assert_true($letter['x'] > 0 && $letter['x'] < $result['up']['w'] && $letter['y'] > 0 && $letter['y'] < $result['up']['h'], 'the letter ' . $letter['c'] . ' lies inside the box');
	}
	pg_assert_same(array(360, -360), array((int) $result['over'], (int) $result['under']), 'the arc is kept within -360 and 360');
}

// Several lines lie on circles one inside the other; a typing text shows
// its first letters where the finished curve has them.
function test_image_editor_text_curve_lines_and_typed_letters()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var l = { text: "abcd\nab", size: 20, lineHeight: 1.5, align: "center", arc: 60 };
		var full = M.textLayout(l, measure), typed = M.textLayout(Object.assign({}, l, { typed: 6 }), measure);
		var down = M.textLayout(Object.assign({}, l, { arc: -60 }), measure);
		console.log(JSON.stringify({ full: full, typed: typed, down: down }));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the curve runs: ' . (isset($result['error']) ? $result['error'] : ''));

	foreach (array('full' => -1, 'down' => 1) as $key => $sign) {
		$c = $result[$key]['curve'];
		$radius = function ($p) use ($c) {
			return round(sqrt(pow($p['x'] - $c['cx'], 2) + pow($p['y'] - $c['cy'], 2)), 1);
		};
		$r0 = $radius($c['letters'][0]);
		$r1 = $radius($c['letters'][4]);

		pg_assert_same($r0, $radius($c['letters'][3]), $key . ': one line, one circle');
		pg_assert_same(round($r0 + $sign * 30, 1), $r1, $key . ': the second line 1.5 times the size ' . (($sign < 0) ? 'inside' : 'outside') . ' the first');
	}

	pg_assert_same(array(0, 1, 2, 3, 5, 6), array_column($result['full']['curve']['letters'], 'n'), 'each letter counts as the motion counts, a new line as one');
	pg_assert_same(array('a', 'b', 'c', 'd', 'a'), array_column($result['typed']['curve']['letters'], 'c'), 'six typed: the first line and the new line\'s first letter');
	pg_assert_same(array($result['full']['w'], $result['full']['h']), array($result['typed']['w'], $result['typed']['h']), 'the box stays the finished curve\'s');
	pg_assert_same($result['full']['curve']['letters'][4], $result['typed']['curve']['letters'][4], 'a typed letter sits where the finished curve has it');
}

// A curved text keeps its middle when its box changes (the curve is even
// round it), whatever its alignment.
function test_image_editor_text_curve_keeps_the_middle()
{
	$result = image_editor_text_node('
		var l = { x: 100, y: 10, w: 200, align: "left", arc: 120 };
		console.log(JSON.stringify([M.textFit(l, { w: 100, h: 50 }), M.textFit(Object.assign({}, l, { arc: 0 }), { w: 100, h: 50 })]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(150, $result[0]['x'], 'curved: the middle stays');
	pg_assert_same(100, $result[1]['x'], 'straight: the left side stays');
}

// The server's drawing does not bend text: a curved one is left to a
// browser, a straight one (arc 0) is still drawn there.
function test_image_editor_text_curve_left_to_a_browser()
{
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png'), 'paused' => 0, 'engine' => 'test');
	$text = array('type' => 'text', 'text' => 'Merhaba', 'font' => 'sans', 'weight' => 400, 'size' => 20, 'color' => '#000000', 'x' => 1, 'y' => 1, 'w' => 1, 'h' => 1);
	$plan = function ($layer) use ($can) {
		$out = pg_image_draw_plan(array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => array($layer)), $can);

		return isset($out['error']) ? $out['error'] : '';
	};

	pg_assert_same('text', $plan(array('arc' => 90) + $text), 'a curved text waits for a browser');
	pg_assert_same('text', $plan(array('arc' => -360) + $text), 'bent downward too');
	pg_assert_true($plan(array('arc' => 0) + $text) !== 'text', 'an arc of 0 is straight and drawn');
}

// A text's fill in place of its colour: hollow first, then a usable
// gradient, then a picture from Files; anything else is the colour.
function test_image_editor_text_fill_kinds()
{
	$result = image_editor_text_node('
		var grad = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#ff0000" }, { at: 1, color: "#0000ff" }] };
		var pic = { fileId: "12", src: "/files/a.png", name: "a.png" };
		var kind = function (l) { return M.textFill(l).kind; };
		console.log(JSON.stringify({
			plain: M.textFill({ color: "#123456" }), none: M.textFill({}),
			grad: kind({ color: "#123456", grad: grad }), badGrad: kind({ color: "#123456", grad: { stops: [{ at: 0, color: "red" }] } }),
			pic: M.textFill({ pic: pic }), noId: kind({ pic: { src: "/files/a.png" } }), inline: kind({ pic: { fileId: 3, src: "data:image/png;base64,AA" } }),
			hollow: kind({ hollow: true, grad: grad, pic: pic }), notHollow: kind({ hollow: "yes", color: "#123456" }),
			both: kind({ grad: grad, pic: pic })
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('kind' => 'color', 'color' => '#123456'), $result['plain'], 'no fill field: the colour');
	pg_assert_same('#000000', $result['none']['color'], 'no colour: black');
	pg_assert_same('grad', $result['grad'], 'a gradient in place of the colour');
	pg_assert_same('color', $result['badGrad'], 'a gradient with no stops to draw falls back to the colour');
	pg_assert_same(array('kind' => 'pic', 'pic' => array('fileId' => 12, 'src' => '/files/a.png', 'name' => 'a.png')), $result['pic'], 'a picture by its file id');
	pg_assert_same('color', $result['noId'], 'a picture without a file id is no fill');
	pg_assert_same('color', $result['inline'], 'pixels in the document are no picture fill');
	pg_assert_same('hollow', $result['hollow'], 'hollow wins over a gradient and a picture');
	pg_assert_same('color', $result['notHollow'], 'only true is hollow');
	pg_assert_same('grad', $result['both'], 'a gradient before a picture');
}

// A hollow text always has an outline: an outline of 0 becomes 0.04 em,
// in the outline's colour, else the text's.
function test_image_editor_text_hollow_outline()
{
	$result = image_editor_text_node('
		var base = { size: 50, color: "#00ff00", hollow: true };
		console.log(JSON.stringify([
			M.textEffects(base).outline,
			M.textEffects(Object.assign({}, base, { outline: { color: "#ff0000", width: 0 } })).outline,
			M.textEffects(Object.assign({}, base, { outline: { color: "#ff0000", width: 0.1 } })).outline,
			M.textEffects(Object.assign({}, base, { hollow: false, outline: { color: "#ff0000", width: 0 } })).outline
		]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('color' => '#00ff00', 'width' => 2), $result[0], 'no outline: 0.04 em in the text\'s colour');
	pg_assert_same(array('color' => '#ff0000', 'width' => 2), $result[1], 'an outline of 0 becomes 0.04 em');
	pg_assert_same(array('color' => '#ff0000', 'width' => 5), $result[2], 'an outline\'s own width is kept');
	pg_assert_same(null, $result[3], 'a filled text with an outline of 0 has none');
}

// The picture covers the text's box: centred, in proportion, cut by it.
function test_image_editor_text_picture_covers_the_box()
{
	$result = image_editor_text_node('
		console.log(JSON.stringify([
			M.textPicCover({ w: 200, h: 50 }, 100, 100),
			M.textPicCover({ w: 100, h: 100 }, 400, 200),
			M.textPicCover({ w: 80, h: 40 }, 0, 0)
		]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('x' => 0, 'y' => -75, 'w' => 200, 'h' => 200), $result[0], 'a square picture over a wide box: its width, cut top and bottom');
	pg_assert_same(array('x' => -50, 'y' => 0, 'w' => 200, 'h' => 100), $result[1], 'a wide picture over a square box: its height, cut at the sides');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 80, 'h' => 40), $result[2], 'no size yet: the box');
}

// The server's drawing knows no text fill: a gradient, a picture or a
// hollow text is left to a browser.
function test_image_editor_text_fill_left_to_a_browser()
{
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png'), 'paused' => 0, 'engine' => 'test');
	$text = array('type' => 'text', 'text' => 'Merhaba', 'font' => 'sans', 'weight' => 400, 'size' => 20, 'color' => '#000000', 'x' => 1, 'y' => 1, 'w' => 1, 'h' => 1);
	$plan = function ($layer) use ($can) {
		$out = pg_image_draw_plan(array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => array($layer)), $can);

		return isset($out['error']) ? $out['error'] : '';
	};

	pg_assert_same('text', $plan(array('grad' => array('kind' => 'linear', 'angle' => 90, 'stops' => array(array('at' => 0, 'color' => '#ff0000'), array('at' => 1, 'color' => '#0000ff')))) + $text), 'a gradient fill');
	pg_assert_same('text', $plan(array('pic' => array('fileId' => 4, 'src' => '/files/a.png', 'name' => 'a.png')) + $text), 'a picture fill');
	pg_assert_same('text', $plan(array('hollow' => true) + $text), 'a hollow text');
}

// An echo: 1 to 5 copies offset in parts of the size, at most one size
// away; a splice: the fill's offset. No offset is no effect; a colour is
// '#rrggbb' or '' for the text's own letters.
function test_image_editor_text_echo_and_splice_norm()
{
	$result = image_editor_text_node('
		console.log(JSON.stringify({
			echo: M.textEcho({ count: 3, dx: 0.06, dy: -0.04, color: "#F00" }),
			many: M.textEcho({ count: 9, dx: 3, dy: 0 }), few: M.textEcho({ count: 0.2, dx: 0.1 }),
			still: M.textEcho({ count: 3, dx: 0, dy: 0 }), notObject: M.textEcho("3"), badColor: M.textEcho({ dx: 0.1, color: "red" }).color,
			splice: M.textSplice({ dx: -0.05, dy: 0.05, color: "#00ff00" }), spliceStill: M.textSplice({ dx: "a" }),
			spliceFar: M.textSplice({ dx: -7, dy: 0.5 })
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('count' => 3, 'dx' => 0.06, 'dy' => -0.04, 'color' => '#ff0000'), $result['echo'], 'an echo as drawn');
	pg_assert_same(array('count' => 5, 'dx' => 1, 'dy' => 0, 'color' => ''), $result['many'], 'at most five copies, one size away');
	pg_assert_same(1, $result['few']['count'], 'at least one copy');
	pg_assert_same(null, $result['still'], 'no offset is no echo');
	pg_assert_same(null, $result['notObject'], 'only an object is an echo');
	pg_assert_same('', $result['badColor'], 'a colour not in hex is the text\'s own');
	pg_assert_same(array('dx' => -0.05, 'dy' => 0.05, 'color' => '#00ff00'), $result['splice'], 'a splice as drawn');
	pg_assert_same(null, $result['spliceStill'], 'no offset is no splice');
	pg_assert_same(array('dx' => -1, 'dy' => 0.5, 'color' => ''), $result['spliceFar'], 'a splice at most one size away');
}

// The copies lie one offset apart, the farthest drawn first, each fainter
// by an equal step.
function test_image_editor_text_echo_copies()
{
	$result = image_editor_text_node('
		console.log(JSON.stringify([
			M.textEchoCopies({ count: 3, dx: 2, dy: -1 }),
			M.textEchoCopies({ count: 1, dx: 4, dy: 0 }),
			M.textEchoCopies(null)
		]));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		array('dx' => 6, 'dy' => -3, 'alpha' => 0.25),
		array('dx' => 4, 'dy' => -2, 'alpha' => 0.5),
		array('dx' => 2, 'dy' => -1, 'alpha' => 0.75)
	), $result[0], 'three copies, the farthest and faintest first');
	pg_assert_same(array(array('dx' => 4, 'dy' => 0, 'alpha' => 0.5)), $result[1], 'one copy at half');
	pg_assert_same(array(), $result[2], 'no echo, no copies');
}

// One effect at a time: echo, then splice, then the shadow. An echo or a
// splice drops the shadow; a splice keeps an outline (0.04 em in the
// text's colour without one); lengths in px.
function test_image_editor_text_one_effect_at_a_time()
{
	$result = image_editor_text_node('
		var shadow = { color: "rgba(0,0,0,0.5)", blur: 0.1, dx: 0.02, dy: 0.02 };
		var base = { size: 50, color: "#112233" };
		var fx = function (o) { return M.textEffects(Object.assign({}, base, o)); };
		var echo = fx({ echo: { count: 2, dx: 0.1, dy: 0.04 }, splice: { dx: 0.1 }, shadow: shadow });
		var splice = fx({ splice: { dx: 0.1, dy: -0.06, color: "#ffcc00" }, shadow: shadow });
		console.log(JSON.stringify({
			kinds: [M.textEffectKind(base), M.textEffectKind({ shadow: shadow }), M.textEffectKind({ shadow: shadow, splice: { dy: 0.1 } }), M.textEffectKind({ splice: { dy: 0.1 }, echo: { dx: 0.1 } }), M.textEffectKind({ echo: { dx: 0, dy: 0 }, shadow: shadow })],
			echo: echo, splice: splice,
			spliceOutline: fx({ splice: { dx: 0.1 }, outline: { color: "#ff0000", width: 0.1 } }).outline,
			plain: fx({ shadow: shadow }),
			reach: [M.textEffectReach(echo), M.textEffectReach(splice), M.textEffectReach(fx({}))]
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('none', 'soft', 'splice', 'echo', 'soft'), $result['kinds'], 'echo, then splice, then the shadow\'s kind');
	pg_assert_same(array('count' => 2, 'dx' => 5, 'dy' => 2, 'color' => ''), $result['echo']['echo'], 'an echo in px');
	pg_assert_same(null, $result['echo']['shadow'], 'an echo drops the shadow');
	pg_assert_same(null, $result['echo']['splice'], 'an echo drops a splice');
	pg_assert_same(null, $result['echo']['outline'], 'an echo adds no outline');
	pg_assert_same(array('dx' => 5, 'dy' => -3, 'color' => '#ffcc00'), $result['splice']['splice'], 'a splice in px');
	pg_assert_same(null, $result['splice']['shadow'], 'a splice drops the shadow');
	pg_assert_same(array('color' => '#112233', 'width' => 2), $result['splice']['outline'], 'a splice without an outline gets 0.04 em in the text\'s colour');
	pg_assert_same(array('color' => '#ff0000', 'width' => 5), $result['spliceOutline'], 'a splice keeps its own outline');
	pg_assert_same(null, $result['plain']['echo'], 'a shadow alone has no echo');
	pg_assert_same(5, $result['plain']['shadow']['blur'], 'a shadow alone still draws');
	pg_assert_same(array(10, 5, 0), $result['reach'], 'the room an echo\'s copies and a splice need');
}

// The server's drawing knows no echo or splice: such a text is left to a
// browser.
function test_image_editor_text_effects_left_to_a_browser()
{
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png'), 'paused' => 0, 'engine' => 'test');
	$text = array('type' => 'text', 'text' => 'Merhaba', 'font' => 'sans', 'weight' => 400, 'size' => 20, 'color' => '#000000', 'x' => 1, 'y' => 1, 'w' => 1, 'h' => 1);
	$plan = function ($layer) use ($can) {
		$out = pg_image_draw_plan(array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => array($layer)), $can);

		return isset($out['error']) ? $out['error'] : '';
	};

	pg_assert_same('text', $plan(array('echo' => array('count' => 3, 'dx' => 0.06, 'dy' => 0.06)) + $text), 'an echo');
	pg_assert_same('text', $plan(array('splice' => array('dx' => 0.06, 'dy' => 0.06)) + $text), 'a splice');
}

// The Effects part's tiles set the ready echo and splice; their labels are
// in the text tool's strings.
function test_image_editor_text_effect_labels()
{
	$strings = pg_image_editor_strings_text();

	foreach (array('textEffects', 'textEffectNone', 'textEcho', 'textSplice', 'textEchoCopies') as $key) {
		pg_assert_true(isset($strings[$key]), 'the label ' . $key . ' is in pg_image_editor_strings_text()');
	}

	$result = image_editor_text_node('console.log(JSON.stringify([M.textEcho(M.TEXT_EFFECT_READY.echo) !== null, M.textSplice(M.TEXT_EFFECT_READY.splice) !== null]));');

	if ($result !== null) {
		pg_assert_same(array(true, true), $result, 'the ready echo and splice draw');
	}
}

// Marks on a straight text: a rectangle a line a range touches, from the
// first character's left edge to the last one's right; a new line counts
// as one character; a curved text and a text without marks have none.
function test_image_editor_text_marks_rects()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var l = { text: "ab cd\nefg", size: 20, lineHeight: 1.5, align: "left", marks: [{ from: 1, to: 8, kind: "underline", color: "#00FF00" }, { from: 3, to: 5, kind: "brush" }] };
		var lay = M.textLayout(l, measure);
		console.log(JSON.stringify({
			stops: lay.lines.map(function (line) { return [line.start, line.stops]; }),
			rects: M.marksRects(lay, l.marks),
			centred: M.marksRects(M.textLayout(Object.assign({}, l, { align: "center", marks: [{ from: 6, to: 9 }] }), measure), [{ from: 6, to: 9 }]),
			typed: M.marksRects(M.textLayout(Object.assign({}, l, { typed: 2 }), measure), l.marks).length,
			curved: M.marksRects(M.textLayout(Object.assign({}, l, { arc: 90 }), measure), l.marks),
			plain: M.textLayout({ text: "ab", size: 20 }, measure).lines[0].stops === undefined,
			norm: M.textMarks([{ from: 4, to: 2 }, { from: 0, to: 30, kind: "glow", color: "red" }, null, { from: "x", to: 1 }], 9)
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the marks run: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(array(0, array(0, 10, 20, 30, 40, 50)), array(6, array(0, 10, 20, 30))), $result['stops'], 'each line\'s first character and its characters\' edges');
	pg_assert_same(3, count($result['rects']), 'the underline over two lines, the brush on one');
	pg_assert_same(array('x' => 10, 'y' => 23, 'w' => 40, 'h' => 1.8, 'kind' => 'underline', 'color' => '#00ff00', 'seed' => 195), $result['rects'][0], 'the underline from b to the line\'s end, under the baseline');
	pg_assert_same(array(0, 20), array($result['rects'][1]['x'], $result['rects'][1]['w']), 'the next line up to its second letter');
	pg_assert_same(array(27.6, 24.8, '#ff8fab'), array($result['rects'][2]['x'], $result['rects'][2]['w'], $result['rects'][2]['color']), 'a brush a little past its letters, in its own colour');
	pg_assert_same(array(8.8, 32.4), array($result['centred'][0]['x'], $result['centred'][0]['w']), 'a centred line\'s mark moves with the line');
	pg_assert_same(1, $result['typed'], 'a typing cut marks only the letters typed');
	pg_assert_same(array(), $result['curved'], 'a curved text has no marks');
	pg_assert_true($result['plain'], 'a text without marks measures no edges');
	pg_assert_same(array(array('from' => 0, 'to' => 9, 'kind' => 'marker', 'color' => '#ffe066')), $result['norm'], 'reversed and broken ranges go; a range ends at the text\'s end');
}

// A mark lies under its own words where a text runs from right to left: the
// first word of an Arabic line stands at its right.
function test_image_editor_text_marks_right_to_left()
{
	$result = image_editor_text_node(image_editor_text_measure() . '
		var at = function (text, from, to, more) {
			var l = Object.assign({ text: text, size: 20, marks: [{ from: from, to: to, kind: "underline" }] }, more || {});
			return M.marksRects(M.textLayout(l, measure), l.marks).map(function (r) { return [r.x, r.w]; });
		};
		var ar = "\u0645\u0631\u062d\u0628\u0627 \u0628\u0643\u0645";
		console.log(JSON.stringify({
			first: at(ar, 0, 5),
			last: at(ar, 6, 9),
			all: at(ar, 0, 9),
			hebrew: at("\u05e9\u05dc \u05d0\u05d1", 0, 2),
			latin: at("ab " + ar, 0, 2),
			after: at("ab " + ar, 3, 8),
			between: at(ar + " Pop " + ar, 10, 13),
			across: at("ab " + ar, 1, 8),
			number: at("\u0628\u0643 123 \u0645", 3, 5),
			numbers: at("\u0628\u0643 1,234", 0, 8),
			second: at("ab\n" + ar, 3, 8),
			emoji: at("a \ud83d\ude00 b", 2, 3),
			plain: at("ab 12 cd", 3, 5),
			spaced: at(ar, 0, 5, { spacing: 0.1 }).length
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the marks run: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(array(40, 50)), $result['first'], 'the first Arabic word stands at the line\'s right');
	pg_assert_same(array(array(0, 30)), $result['last'], 'the last one at its left');
	pg_assert_same(array(array(0, 90)), $result['all'], 'the whole line is one band');
	pg_assert_same(array(array(30, 20)), $result['hebrew'], 'Hebrew alike');
	pg_assert_same(array(array(0, 20)), $result['latin'], 'a Latin word before stays where it was');
	pg_assert_same(array(array(70, 50)), $result['after'], 'the Arabic after it turns in its own stretch');
	pg_assert_same(array(array(100, 30)), $result['between'], 'a Latin word between two Arabic stretches');
	pg_assert_same(array(array(10, 20), array(70, 50)), $result['across'], 'a range over both directions is drawn in its two pieces');
	pg_assert_same(array(array(20, 20)), $result['number'], 'a number\'s first digits stand at its left');
	pg_assert_same(array(array(0, 80)), $result['numbers'], 'letters and their number are one band');
	pg_assert_same(array(array(40, 50)), $result['second'], 'on a second line too');
	pg_assert_same(array(array(20, 10)), $result['emoji'], 'an emoji is one character');
	pg_assert_same(array(array(30, 20)), $result['plain'], 'digits in a Latin text stay');
	pg_assert_same(1, $result['spaced'], 'a spaced line keeps every character\'s own place');
}

// The marks follow an edit by the common start and end of the text before
// and after it; a range left empty goes.
function test_image_editor_text_marks_after_edit()
{
	$result = image_editor_text_node('
		var marks = [{ from: 0, to: 5, kind: "marker" }, { from: 6, to: 11, kind: "brush" }];
		var after = function (a, b) { return M.marksAfterEdit(a, b, marks).map(function (m) { return [m.from, m.to]; }); };
		console.log(JSON.stringify({
			before: after("hello world", "my hello world"),
			inside: after("hello world", "helXlo world"),
			end: after("hello world", "hello world!"),
			wordEnd: after("hello world", "hello! world"),
			gone: after("hello world", "world"),
			cut: after("hello world", "heXorld"),
			same: after("hello world", "hello world")
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the edit runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(array(3, 8), array(9, 14)), $result['before'], 'letters before a range move it');
	pg_assert_same(array(array(0, 6), array(7, 12)), $result['inside'], 'a letter inside a range widens it');
	pg_assert_same(array(array(0, 5), array(6, 11)), $result['end'], 'a letter after the text moves nothing');
	pg_assert_same(array(array(0, 5), array(7, 12)), $result['wordEnd'], 'a letter typed at a range\'s end stays outside it');
	pg_assert_same(array(array(0, 5)), $result['gone'], 'an emptied range goes; the next one moves');
	pg_assert_same(array(array(0, 3), array(3, 7)), $result['cut'], 'a range\'s edge inside the changed part goes to the end of what was put');
	pg_assert_same(array(array(0, 5), array(6, 11)), $result['same'], 'no edit, no change');
}

// Highlight marks the selection or the word at the caret, and pressed on
// a marked range clears the marks it meets.
function test_image_editor_text_marks_toggle_and_word()
{
	$result = image_editor_text_node('
		console.log(JSON.stringify({
			words: [M.textWordAt("ab cd, ef", 4), M.textWordAt("ab cd, ef", 5), M.textWordAt("ab cd, ef", 0), M.textWordAt("ab  cd", 3), M.textWordAt("", 0)],
			add: M.marksToggle([{ from: 6, to: 8 }], 0, 2, "brush", "#123456"),
			clear: M.marksToggle([{ from: 0, to: 2 }, { from: 3, to: 5 }, { from: 6, to: 8 }], 1, 4, "marker"),
			empty: M.marksToggle([], 2, 2, "marker").length,
			chars: [M.textCharAt("a\ud83d\ude00b", 3), M.textCharAt("abc", 9)]
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the toggle runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(array(3, 5), array(3, 5), array(0, 2), null, null), $result['words'], 'the word round the caret, the one it ends, none between words');
	pg_assert_same(array(array('from' => 0, 'to' => 2, 'kind' => 'brush', 'color' => '#123456'), array('from' => 6, 'to' => 8, 'kind' => 'marker', 'color' => '#ffe066')), $result['add'], 'a new mark in order along the text');
	pg_assert_same(array(array('from' => 6, 'to' => 8, 'kind' => 'marker', 'color' => '#ffe066')), $result['clear'], 'a range on marks clears every mark it meets');
	pg_assert_same(0, $result['empty'], 'an empty range marks nothing');
	pg_assert_same(array(2, 3), $result['chars'], 'a text box\'s caret counted in characters');
}

// What the Highlight button reads: the characters its next press works on
// and whether they meet a mark, so that the press takes the mark away.
function test_image_editor_text_mark_button_state()
{
	$result = image_editor_text_node('
		var text = "make it pop now", marks = [{ from: 8, to: 11 }], wide = [{ from: 8, to: 12 }], stop = [{ from: 0, to: 4 }];
		var at = function (t, m, a, b) { return M.textMarkAt(t, m, a, b === undefined ? a : b); };
		console.log(JSON.stringify({
			meets: at(text, marks, 5, 9),
			misses: at(text, marks, 0, 7),
			touches: at(text, marks, 11, 15),
			whole: at(text, marks, 0, 15),
			end: at(text, marks, 11),
			start: at(text, marks, 8),
			word: at(text, marks, 13),
			space: at(text, wide, 12),
			sign: at("pop!", stop, 4),
			after: at(text, wide, 13),
			none: at("a  b", [], 2),
			empty: at("", undefined, 0)
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the state runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array('from' => 5, 'to' => 9, 'marked' => true), $result['meets'], 'a selection that meets a mark in part takes it away');
	pg_assert_same(array('from' => 0, 'to' => 7, 'marked' => false), $result['misses'], 'a selection that meets none marks');
	pg_assert_same(array('from' => 11, 'to' => 15, 'marked' => false), $result['touches'], 'a selection that starts where a mark ends does not meet it');
	pg_assert_same(true, $result['whole']['marked'], 'a selection round a mark meets it');
	pg_assert_same(array('from' => 8, 'to' => 11, 'marked' => true), $result['end'], 'the caret at a mark\'s end stands at the marked word');
	pg_assert_same(true, $result['start']['marked'], 'the caret before the marked word stands at it');
	pg_assert_same(array('from' => 12, 'to' => 15, 'marked' => false), $result['word'], 'the caret in a bare word marks that word');
	pg_assert_same(array('from' => 8, 'to' => 12, 'marked' => true), $result['space'], 'a mark made with the space after the word is the one at its end, not the next word');
	pg_assert_same(array('from' => 0, 'to' => 4, 'marked' => true), $result['sign'], 'a mark that ends with a sign is met at its end');
	pg_assert_same(array('from' => 12, 'to' => 15, 'marked' => false), $result['after'], 'past the mark\'s end the next word counts');
	pg_assert_same(null, $result['none'], 'between words there is nothing to mark');
	pg_assert_same(null, $result['empty'], 'an empty text has nothing to mark');
}

// The caret goes to the end of the marked characters: a place counted in
// characters given back in a text box's UTF-16 units, whole characters only.
function test_image_editor_text_mark_end_in_units()
{
	$result = image_editor_text_node('
		var emoji = "hi \ud83d\ude00 yo", arabic = "\u0645\u0631\u062d\u0628\u0627 \u0628\u0643", joined = "cafe\u0301 ok";
		var word = M.textMarkAt(joined, [], 2, 2);
		console.log(JSON.stringify({
			emoji: [M.textUnitAt(emoji, 4), M.textCharAt(emoji, M.textUnitAt(emoji, 4))],
			arabic: M.textUnitAt(arabic, M.textMarkAt(arabic, [], 0, 0).to),
			joined: [word.to, M.textUnitAt(joined, word.to)],
			edges: [M.textUnitAt("abc", 0), M.textUnitAt("abc", 9), M.textUnitAt("", 3), M.textUnitAt("abc", -1)],
			outside: M.marksAfterEdit(emoji, "hi \ud83d\ude00! yo", [{ from: 3, to: 4 }]).map(function (m) { return [m.from, m.to]; })
		}));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the places run: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(array(5, 4), $result['emoji'], 'the end of an emoji is past both its units');
	pg_assert_same(5, $result['arabic'], 'the end of an Arabic word is its last letter in reading order');
	pg_assert_same(array(5, 5), $result['joined'], 'a combined letter\'s accent stays with its word');
	pg_assert_same(array(0, 3, 0, 0), $result['edges'], 'a place stays inside the text');
	pg_assert_same(array(array(3, 4)), $result['outside'], 'a letter typed there stays outside the mark');
}

// A brush stroke comes from a seeded generator: the same seed, the same
// path; another seed, another one; it stays round its rectangle.
function test_image_editor_text_brush_path_is_seeded()
{
	$result = image_editor_text_node('
		var r = { x: 10, y: 20, w: 120, h: 24 };
		var a = M.brushPath(r, 7), nums = a.match(/-?[0-9.]+/g).map(Number);
		var xs = nums.filter(function (v, i) { return i % 2 === 0; }), ys = nums.filter(function (v, i) { return i % 2 === 1; });
		console.log(JSON.stringify({ same: a === M.brushPath(r, 7), other: a !== M.brushPath(r, 8), closed: /^M.*Z$/.test(a),
			box: [Math.min.apply(null, xs) >= 10 - 24 * 0.15, Math.max.apply(null, xs) <= 130 + 24 * 0.15, Math.min.apply(null, ys) >= 20, Math.max.apply(null, ys) <= 44] }));');

	if ($result === null) {
		return;
	}

	pg_assert_true(!isset($result['error']), 'the brush runs: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_true($result['same'], 'the same seed draws the same stroke');
	pg_assert_true($result['other'], 'another seed draws another stroke');
	pg_assert_true($result['closed'], 'a closed path');
	pg_assert_same(array(true, true, true, true), $result['box'], 'the stroke stays round its rectangle');
}

// The server's drawing knows no marks: a highlighted text is left to a
// browser. The Highlight part's labels are in the text tool's strings.
function test_image_editor_text_marks_left_to_a_browser()
{
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png'), 'paused' => 0, 'engine' => 'test');
	$text = array('type' => 'text', 'text' => 'Merhaba', 'font' => 'sans', 'weight' => 400, 'size' => 20, 'color' => '#000000', 'x' => 1, 'y' => 1, 'w' => 1, 'h' => 1);
	$out = pg_image_draw_plan(array('artboard' => array('width' => 100, 'height' => 60, 'background' => '#ffffff'), 'layers' => array(array('marks' => array(array('from' => 0, 'to' => 3, 'kind' => 'marker'))) + $text)), $can);

	pg_assert_same('text', isset($out['error']) ? $out['error'] : '', 'a highlighted text');

	$strings = pg_image_editor_strings_text();

	foreach (array('textHighlight', 'textMarkMarker', 'textMarkBrush', 'textMarkUnderline', 'textMarkColor', 'textMarkHint') as $key) {
		pg_assert_true(isset($strings[$key]), 'the label ' . $key . ' is in pg_image_editor_strings_text()');
	}
}
