<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's SVG part (the SVG section of
 * assets/js/pg_image_editor_model.js, run under Node): a root's size and
 * view box, transform attributes, an element's box placed as a layer and
 * drawn back where it was, and the written file.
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
function image_editor_svg_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiesvg');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var r3 = function (v) { return Math.round(v * 1000) / 1000; };' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A root's artboard: its size in px, else its view box; the view box
// fitted centred.
function test_image_editor_svg_root()
{
	$r = image_editor_svg_node(
		'var a = M.svgRoot("100", "50", "0 0 200 100"), b = M.svgRoot(null, null, "10 10 40 20"), c = M.svgRoot("1in", "", ""), d = M.svgRoot("100", "100", "0 0 50 25");' . "\n"
		. 'console.log(JSON.stringify({ a: [a.w, a.h, a.m], b: [b.w, b.h, b.m], c: [c.w, c.h], d: d.m, none: [M.svgRoot("50%", "", "").w, M.svgRoot("50%", "", "").h] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(100, 50, array(0.5, 0, 0, 0.5, 0, 0)), $r['a'], 'the size, the view box scaled into it');
	pg_assert_same(array(40, 20, array(1, 0, 0, 1, -10, -10)), $r['b'], 'no size: the view box\'s');
	pg_assert_same(array(96, 96), $r['c'], 'inches in px, the missing side square');
	pg_assert_same(array(2, 0, 0, 2, 0, 25), $r['d'], 'a view box of another ratio fits centred');
	pg_assert_same(array(300, 150), $r['none'], 'a percentage: the default size');
}

// Transform attributes in order; a layer box from an element's box and
// matrix draws the element's corners where they were; a skew has no box.
function test_image_editor_svg_place()
{
	$r = image_editor_svg_node(
		'var m = M.svgTransform("translate(10, 20) rotate(90) scale(2 3)"), vb = { x: 1, y: 2, w: 10, h: 4 };' . "\n"
		. 'var corners = function (mx) { return [[vb.x, vb.y], [vb.x + vb.w, vb.y + vb.h]].map(function (p) { return M.apply(mx, p[0], p[1]).map(r3); }); };' . "\n"
		. 'var flip = M.svgTransform("scale(-1 1) translate(-50 0)"), fb = M.svgPlace(vb, flip), vflip = M.svgTransform("matrix(1 0 0 -1 0 30)"), vb2 = M.svgPlace(vb, vflip);' . "\n"
		. 'var box = M.svgPlace(vb, m), l = Object.assign({ vb: vb }, box), lf = Object.assign({ vb: vb }, fb), lv = Object.assign({ vb: vb }, vb2);' . "\n"
		. 'console.log(JSON.stringify({ m: m.map(r3), box: [r3(box.x), r3(box.y), r3(box.w), r3(box.h), box.rot], same: [corners(m), corners(M.svgMatrix(l))],'
		. ' flip: [corners(flip), corners(M.svgMatrix(lf)), !!fb.mirror], vflip: [corners(vflip), corners(M.svgMatrix(lv))],'
		. ' skew: M.svgPlace(vb, M.svgTransform("skewX(30)")), own: M.svgOwnBox({ x: 0, y: 5, w: 10, h: 0 }), text: M.svgMatrixText([1, 0, 0, 1, 0.1234567, 2]) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(0, 2, -3, 0, 10, 20), $r['m'], 'translate, rotate and scale in order');
	pg_assert_same(array(-12, 26, 20, 12, 90), $r['box'], 'the box around the turned element');
	pg_assert_same($r['same'][0], $r['same'][1], 'the layer draws the element where it was');
	pg_assert_same($r['flip'][0], $r['flip'][1], 'a mirrored element too');
	pg_assert_true($r['flip'][2], 'and its layer is mirrored');
	pg_assert_same($r['vflip'][0], $r['vflip'][1], 'an upside-down one too');
	pg_assert_same(null, $r['skew'], 'a skew has no box');
	pg_assert_same(array('x' => 0, 'y' => 4.5, 'w' => 10, 'h' => 1), $r['own'], 'a flat box is a unit high');
	pg_assert_same('matrix(1 0 0 1 0.123457 2)', $r['text'], 'a matrix as an attribute');
}

// The written file: size, view box, the artboard's fill, definitions and
// layers in order; a transparent artboard has no fill.
function test_image_editor_svg_file()
{
	$r = image_editor_svg_node(
		'console.log(JSON.stringify({ a: M.svgFile(20, 10, "#ffffff", "<defs/>", ["<rect/>", "<circle/>"]), b: M.svgFile(5, 5, "transparent", "", []), c: M.svgFile(5, 5, "", "", [], "art"), e: M.svgEscape("a<\"&>") }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="20" height="10" viewBox="0 0 20 10"><defs/><rect width="20" height="10" fill="#ffffff"/><rect/><circle/></svg>', $r['a'], 'the whole file');
	pg_assert_false(strpos($r['b'], '<rect') !== false, 'no fill on a transparent artboard');
	pg_assert_contains('xmlns:xlink="http://www.w3.org/1999/xlink" id="art" width="5"', $r['c'], 'the root\'s id, which its style rules are scoped to');
	pg_assert_same('a&lt;&quot;&amp;&gt;', $r['e'], 'escaped');

	// The file the editor writes passes the sanitizer unchanged in substance.
	pg_assert_contains('<rect width="20" height="10" fill="#ffffff"/>', pg_svg_sanitize($r['a']), 'the sanitizer keeps it');
}

// The cases of the frame a layer is painted in: markup, definitions, view
// box, and how far it paints out of it across and down.
function image_editor_svg_reach_cases()
{
	$marker = '<defs><marker id="m" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="6" markerHeight="6"><path d="M0 0L10 5L0 10z"/></marker></defs>';
	$blur = '<defs><filter id="f" x="-60%" y="-60%" width="220%" height="220%"><feGaussianBlur stdDeviation="5"/></filter></defs>';

	return array(
		'nothing outside'        => array('<rect width="100" height="50" fill="red"/>', '', 0, 0),
		'half a stroke'          => array('<rect width="100" height="50" stroke="#000" stroke-width="8"/>', '', 4, 4),
		'a stroke of none'       => array('<rect width="100" height="50" stroke="none" stroke-width="8"/>', '', 0, 0),
		'the default width'      => array('<circle r="25" stroke="red"/>', '', 0.5, 0.5),
		'a round end'            => array('<path d="M0 0L100 50" stroke="#000" stroke-width="24" stroke-linecap="round" stroke-linejoin="round"/>', '', 12, 12),
		'a square end'           => array('<line x2="100" y2="50" stroke="#000" stroke-width="10" stroke-linecap="square"/>', '', 5 * M_SQRT2, 5 * M_SQRT2),
		'a pointed corner'       => array('<path d="M0 0L100 25L0 50" stroke="#000" stroke-width="10"/>', '', 20, 20),
		'a miter limit'          => array('<path d="M0 0L100 25L0 50" stroke="#000" stroke-width="10" stroke-miterlimit="2"/>', '', 10, 10),
		'a group\'s stroke'      => array('<g style="stroke:#000;stroke-width:6"><circle r="9"/></g>', '', 3, 3),
		'scaled inside'          => array('<g><rect width="10" height="10" stroke="#000" stroke-width="2" transform="scale(3 2)"/></g>', '', 3, 2),
		'turned inside'          => array('<g><rect width="10" height="10" stroke="#000" stroke-width="2" transform="rotate(45)"/></g>', '', M_SQRT2, M_SQRT2),
		'a class rule'           => array('<circle class="a b" r="9"/>', '<defs><style>#pg .a{stroke:#000;stroke-width:4px} g > .c{stroke-width:90}</style></defs>', 2, 2),
		'the root\'s rule'       => array('<circle r="9"/>', '<defs><style>#pg{stroke:#000;stroke-width:4}</style></defs>', 2, 2),
		'a blur'                 => array('<rect width="100" height="50" filter="url(#f)"/>', $blur, 15, 15),
		'a blur of a stroke'     => array('<rect width="100" height="50" stroke="#000" stroke-width="4" style="filter:url(\'#f\')"/>', $blur, 17, 17),
		'cut by its region'      => array('<rect width="100" height="50" filter="url(#f)"/>', '<filter id="f"><feGaussianBlur stdDeviation="50"/></filter>', 10, 5),
		'a drop shadow'          => array('<rect width="100" height="50" filter="url(#f)"/>', '<filter id="f" x="-1" y="-1" width="3" height="3"><feDropShadow dx="2" dy="-6" stdDeviation="4 2"/></filter>', 14, 12),
		'a filled region'        => array('<rect width="100" height="50" filter="url(#f)"/>', '<filter id="f" x="-.2" y="0" width="1.4" height="1.5"><feFlood/></filter>', 20, 25),
		'a region in place'      => array('<rect width="100" height="50" filter="url(#f)"/>', '<filter id="f" filterUnits="userSpaceOnUse" x="-30" y="-5" width="140" height="60"><feFlood/></filter>', 30, 5),
		'a filter function'      => array('<rect width="100" height="50" style="filter:drop-shadow(0 4px 6px rgba(0,0,0,.5)) blur(1px)"/>', '', 21, 25),
		'an arrow head'          => array('<path d="M0 0H100" stroke="#000" stroke-width="2" stroke-linejoin="round" marker-end="url(#m)"/>', $marker, 2 * hypot(6, 3), 2 * hypot(6, 3)),
		'letters'                => array('<text font-size="20">abc</text>', '', 40, 10),
		'letters on two lines'   => array('<text style="font-size:10px"><tspan x="0">abcd</tspan><tspan x="0" font-size="2em">&amp;b</tspan></text>', '', 50, 10),
		'a use'                  => array('<use href="#s" width="20" height="20" x="5"/>', '<symbol id="s" viewBox="0 0 10 10"><circle r="5" stroke="#000" stroke-width="3"/></symbol>', 3, 3),
		'a kept stroke width'    => array('<path d="M0 0H9" stroke="#000" stroke-width="4" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>', '', 1, 4),
		'a definition inside'    => array('<g><defs><circle r="9" stroke="#000" stroke-width="90"/></defs><path d="M0 0"/></g>', '', 0, 0),
		'a use of itself'        => array('<g id="s"><use href="#s"/></g>', '', 0, 0),
	);
}

// What a layer paints out of its box, the same in the editor's model and on
// the server.
function test_image_editor_svg_reach()
{
	$cases = image_editor_svg_reach_cases();
	$vb = array('x' => 0, 'y' => 0, 'w' => 100, 'h' => 50);
	$near = function ($a, $b) {
		return (abs($a[0] - $b[0]) < 1e-6) && (abs($a[1] - $b[1]) < 1e-6);
	};

	foreach ($cases as $name => $case) {
		$got = pg_image_draw_svg_reach($case[0], $case[1], 'pg', $vb, array(0.5, 2));
		pg_assert_true($near($got, array($case[2], $case[3])), 'server: ' . $name . ' ' . json_encode($got));
	}

	$r = image_editor_svg_node('var c = ' . json_encode($cases) . ', out = {}; Object.keys(c).forEach(function (k) { out[k] = M.svgReach(c[k][0], c[k][1], "pg", { x: 0, y: 0, w: 100, h: 50 }, [0.5, 2]); });' . "\n"
		. 'console.log(JSON.stringify(out));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	foreach ($cases as $name => $case) {
		pg_assert_true($near($r[$name], array($case[2], $case[3])), 'editor: ' . $name . ' ' . json_encode($r[$name]));
	}
}

// A turned, mirrored layer's picture grows around the same centre with the
// layer's own matrix; an imported one ends at its frame.
function test_image_editor_svg_frame()
{
	$l = array('x' => 10, 'y' => 20, 'w' => 200, 'h' => 50, 'rot' => 30, 'mirror' => true, 'vb' => array('x' => 5, 'y' => 0, 'w' => 100, 'h' => 50),
		'markup' => '<rect x="5" width="100" height="50" stroke="#000" stroke-width="8"/>');
	$f = pg_image_draw_svg_frame($l, '', '');
	$m = pg_image_draw_matrix($l, $l['vb']);
	$n = pg_image_draw_matrix($f, $f['vb']);

	pg_assert_same(array(2.0, 16.0, 216.0, 58.0), array($f['x'], $f['y'], $f['w'], $f['h']), 'the box grown by the stroke as the layer stretches it');
	pg_assert_same(array(1.0, -4.0, 108.0, 58.0), array_values($f['vb']), 'the view box');
	pg_assert_true(max(array_map(function ($a, $b) { return abs($a - $b); }, $m, $n)) < 1e-9, 'the same matrix');
	pg_assert_same(array('imported' => true) + $l, pg_image_draw_svg_frame(array('imported' => true) + $l, '', ''), 'an imported SVG ends at its frame');
	pg_assert_same(array('type' => 'text', 'x' => 1), pg_image_draw_svg_frame(array('type' => 'text', 'x' => 1), '', ''), 'another kind is left as it is');

	$r = image_editor_svg_node('var l = ' . json_encode($l) . ', f = M.svgFrame(l, "", ""), g = Object.assign({}, l, f);' . "\n"
		. 'console.log(JSON.stringify({ f: [f.x, f.y, f.w, f.h, f.vb.x, f.vb.y, f.vb.w, f.vb.h].map(r3), a: M.svgMatrix(l).map(r3), b: M.svgMatrix(g).map(r3), i: M.svgFrame(Object.assign({ imported: true }, l), "", "").vb }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(2, 16, 216, 58, 1, -4, 108, 58), $r['f'], 'the editor grows it alike');
	pg_assert_same($r['a'], $r['b'], 'and keeps its matrix');
	pg_assert_same($l['vb'], $r['i'], 'and leaves an imported one');
}
