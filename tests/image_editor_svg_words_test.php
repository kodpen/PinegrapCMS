<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Take the words out" in the Artifact Canvas: the action
 * svg_words (includes/fn/image_editor_words.php), and in
 * assets/js/pg_image_editor_svg.js where the taken texts are laid, what a
 * drawing holds all its texts for, and the notice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function image_editor_svg_words_ask($request)
{
	if (!function_exists('pg_image_editor_action_svg_words')) {
		pg_assert_true(false, 'the action svg_words exists');
		return array(array('status' => 'missing'), 0);
	}

	return pg_image_editor_action_svg_words($request, array());
}

// The editor's own scripts under Node, without a page; null without Node.
function image_editor_svg_words_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgiewords') : false;

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';

	file_put_contents($file, 'var none = function () {}, M = require(' . json_encode($js . 'pg_image_editor_model.js') . ');' . "\n"
		. 'var Editor = function () {}; Editor.layerTypes = {}; Editor.views = []; Editor.stillNotes = [];' . "\n"
		. 'global.window = { PgImageEditor: { parts: { Editor: Editor, M: M, SVGNS: "", t: function (k) { return k + " {n} {m}"; }, el: none, section: none, swatches: none } } };' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor_svg.js') . ');' . "\n"
		. 'var W = Editor.svgWords;' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$r = json_decode(implode("\n", $out), true);

	return is_array($r) ? $r : array('error' => implode("\n", array_slice($out, 0, 8)));
}

// The action answers the layers of the server's one function: the texts as
// text layers, the art as imported layers, the rest named with a reason.
function test_image_editor_svg_words_action()
{
	list($r, $status) = image_editor_svg_words_ask(array('svg' => pg_svg_sanitize(file_get_contents(dirname(__FILE__) . '/fixtures/canvas_words/scene.svg'))));

	pg_assert_same(array('success', 200), array($r['status'] ?? '', $status), 'answered');

	$kinds = array_count_values(array_map(function ($l) { return $l['type']; }, $r['layers'] ?? array()));

	pg_assert_same(10, $kinds['text'] ?? 0, 'ten text layers');
	pg_assert_same(array('part', 'slant', 'slant'), array_map(function ($l) { return $l['reason']; }, $r['left'] ?? array()), 'the others with their reasons');
	pg_assert_same(array(1200, 675), array($r['w'] ?? 0, $r['h'] ?? 0), 'the drawing\'s size');
}

// Ids the document holds are not given again, whatever a request carries.
function test_image_editor_svg_words_taken()
{
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" id="a" viewBox="0 0 100 50" width="100" height="50"><rect id="b" width="9" height="9"/><text x="5" y="30">One</text></svg>';
	$first = image_editor_svg_words_ask(array('svg' => $svg));
	$art = implode('', array_map(function ($l) { return $l['markup'] ?? ''; }, $first[0]['layers'] ?? array()));

	preg_match_all('/\sid="([^"]+)"/', $art, $ids);
	pg_assert_true(count($ids[1]) > 0, 'the art has ids');

	$again = image_editor_svg_words_ask(array('svg' => $svg, 'taken' => array_merge($ids[1], array(5, array('x'), null))));
	$art = implode('', array_map(function ($l) { return $l['markup'] ?? ''; }, $again[0]['layers'] ?? array()));

	preg_match_all('/\sid="([^"]+)"/', $art, $new);
	pg_assert_true(count($new[1]) > 0, 'again');
	pg_assert_same(array(), array_values(array_intersect($ids[1], $new[1])), 'none of the taken ids');
}

// What an import refuses is refused here too, and what a script would do in
// a drawing never comes back.
function test_image_editor_svg_words_refused_and_cleaned()
{
	foreach (array(array(), array('svg' => ''), array('svg' => array('x')), array('svg' => '<p>no</p>'), array('svg' => '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat(' ', pg_svg_sanitize_max_bytes()) . '</svg>')) as $i => $request) {
		list($r) = image_editor_svg_words_ask($request);
		pg_assert_same('error', $r['status'] ?? '', 'refused ' . $i);
		pg_assert_true(($r['message'] ?? '') !== '', 'with a sentence ' . $i);
	}

	list($r) = image_editor_svg_words_ask(array('svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 50" width="100" height="50"><script>x()</script><rect width="9" height="9" onclick="x()"/><text x="5" y="30">One</text></svg>'));

	pg_assert_same('success', $r['status'] ?? '', 'a drawing with a script is cleaned');
	pg_assert_same(0, preg_match('/script|onclick/i', json_encode($r)), 'nothing of it is left');
}

// A taken text is laid where the drawing showed it: moved, turned and sized
// with the drawing's layer, its opacity and its groups with it.
function test_image_editor_svg_words_place()
{
	$r = image_editor_svg_words_node(
		'var l = { type: "svg", kind: "g", imported: true, id: "l1", fileName: "a.svg", name: "Card", markup: "<g/>", vb: { x: 0, y: 0, w: 100, h: 50 }, x: 10, y: 20, w: 200, h: 100, rot: 90, opacity: 0.5, grp: ["g1"], gfx: { g1: { opacity: 0.4 } }, anim: { "in": { kind: "fade" } }, clipMask: "g1" };' . "\n"
		. 'var text = { type: "text", text: "One", name: "title", size: 10, x: 0, y: 0, w: 20, h: 10, rot: 100, opacity: 0.8 }, art = { type: "svg", kind: "g", imported: true, markup: "<g id=\\"b\\"/>", vb: { x: 0, y: 0, w: 100, h: 50 }, x: 0, y: 0, w: 100, h: 50, rot: 0, opacity: 1 };' . "\n"
		. 'var out = W.place(l, [text, art, Object.assign({}, art, { blend: "multiply" })], M.svgMatrix(l));' . "\n"
		. 'console.log(JSON.stringify({ text: out[0], art: out[1], more: out[2], same: l.markup }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	// The drawing's middle is at 110, 70; the text's middle (10, 5) lies 80
	// left and 40 above it, which a quarter turn puts 40 right and 80 above.
	pg_assert_same(array(130, -20, 40, 20, 20, -170, 0.4), array($r['text']['x'], $r['text']['y'], $r['text']['w'], $r['text']['h'], $r['text']['size'], $r['text']['rot'], $r['text']['opacity']), 'the text\'s box');
	pg_assert_same(array('text', 'One', 'title', array('g1'), 0.4, 'fade'), array($r['text']['type'], $r['text']['text'], $r['text']['name'], $r['text']['grp'], $r['text']['gfx']['g1']['opacity'], $r['text']['anim']['in']['kind']), 'in the drawing\'s group, with its motion');
	pg_assert_false(isset($r['text']['markup']) || isset($r['text']['vb']) || isset($r['text']['imported']) || isset($r['text']['fileName']) || isset($r['text']['clipMask']), 'nothing of an SVG layer');
	pg_assert_same(array(10, 20, 200, 100, 90, 0.5, 'l1', '<g id="b"/>', 'Card'), array($r['art']['x'], $r['art']['y'], $r['art']['w'], $r['art']['h'], $r['art']['rot'], $r['art']['opacity'], $r['art']['id'], $r['art']['markup'], $r['art']['name']), 'the art stays the layer it was');
	pg_assert_same(array(false, 'multiply'), array(isset($r['more']['id']), $r['more']['blend']), 'a further piece is a new layer with its blend');
	pg_assert_same('<g/>', $r['same'], 'the layer itself is not changed');
}

// A part of a drawing stays hidden, in the groups and in the motion of the
// drawing it comes from; a shadow or a blend of the whole is not put on each.
function test_image_editor_svg_words_a_part_stays_where_the_drawing_stood()
{
	$r = image_editor_svg_words_node(
		'var l = { type: "svg", hidden: true, grp: ["g1"], gfx: { g1: { opacity: 0.4 } }, anim: { "in": { kind: "fade" } }, shadow: { color: "#ff0000", blur: 4, dx: 6, dy: 2 }, blend: "multiply", fileName: "a.svg" };' . "\n"
		. 'console.log(JSON.stringify({ part: W.state ? W.state(l, { type: "svg" }) : {}, plain: W.state ? W.state({ type: "svg" }, { type: "svg" }) : {} }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('type' => 'svg', 'grp' => array('g1'), 'gfx' => array('g1' => array('opacity' => 0.4)), 'hidden' => true, 'anim' => array('in' => array('kind' => 'fade'))), $r['part'], 'hidden, in its group, with its motion');
	pg_assert_same(array('type' => 'svg'), $r['plain'], 'nothing for a plain drawing');
}

// The server sets the first line by estimated letter heights (0.8 and 0.2 of
// the size), the stage by the font's own: the line stays where it was drawn,
// also in a turned text.
function test_image_editor_svg_words_fit()
{
	$r = image_editor_svg_words_node(
		'var measure = function (f, s) { return s.length * 6; }, real = function () { return { ascent: 9.6, descent: 2.4 }; };' . "\n"
		. 'var one = function (rot, align) { var l = { type: "text", text: "One", size: 10, lineHeight: 1.25, align: align, x: 100, y: 50, w: 30, h: 12.5, rot: rot, opacity: 1 }; W.fit(l, M.textLayout(l, measure, real)); return [r2(l.x), r2(l.y), l.w, l.h]; }, r2 = function (v) { return Math.round(v * 100) / 100; };' . "\n"
		. 'console.log(JSON.stringify([one(0, "center"), one(90, "center"), one(90, "left"), one(0, "right")]));'
	);

	if ($r === null) {
		return;
	}

	// The stage's line is 0.6 lower in its box (9.85 against 9.25).
	pg_assert_same(array(array(106, 49.4, 18, 12.5), array(106.6, 50, 18, 12.5), array(106.6, 44, 18, 12.5), array(112, 49.4, 18, 12.5)), $r, 'the box moved up by the difference, its aligned end kept');
}

// A stretched, mirrored or blended drawing holds every text of its own.
function test_image_editor_svg_words_held()
{
	$r = image_editor_svg_words_node(
		'var l = { vb: { x: 0, y: 0, w: 100, h: 50 }, x: 0, y: 0, w: 200, h: 100 }, w = function (o) { return W.held(Object.assign({}, l, o)); };' . "\n"
		. 'console.log(JSON.stringify([w({}), w({ h: 100.2, rot: 30, blend: "normal" }), w({ h: 120 }), w({ mirror: true }), w({ blend: "multiply" })]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('', '', 'slant', 'slant', 'blend'), $r, 'the reason');
}

// The notice counts what came out and what stayed.
function test_image_editor_svg_words_notice()
{
	$r = image_editor_svg_words_node('console.log(JSON.stringify([W.notice(11, 2), W.notice(1, 2), W.notice(3, 0), W.notice(1, 0), W.notice(0, 3)]));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('svgWordsSome 11 2', 'svgWordsSomeOne 1 2', 'svgWordsAll 3 0', 'svgWordsAllOne 1 0', 'svgWordsNone 0 3'), $r, 'the sentence and its numbers');
}

// Every reason the server gives a text has its sentence on the panel.
function test_image_editor_svg_words_reasons_named()
{
	$labels = pg_image_editor_strings_svg();
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');

	preg_match_all("/(?:return|\\['reason'\\] =|'reason' =>) '([a-z]+)';?/", $source, $m);
	pg_assert_true(count(array_unique($m[1])) >= 10, 'the reasons are found');

	foreach (array_unique(array_merge($m[1], array('filter', 'mask', 'clip'))) as $reason) {
		if ($reason !== 'file') {
			pg_assert_true(!empty($labels['svgWord_' . $reason]), 'a sentence for ' . $reason);
		}
	}
}
