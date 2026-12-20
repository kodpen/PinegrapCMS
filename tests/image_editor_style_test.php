<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for copy and paste style on the Artifact Canvas (the STYLE section
 * of assets/js/pg_image_editor_model.js, run under Node): what M.styleOf()
 * takes from a drawn layer, an element and a text, what M.styleOnto() lays
 * on within a family and across, that the text, the box and a picture
 * never pass, the context menu's two rows and the part's labels.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and sample layers; answers its JSON,
// null without Node.
function image_editor_style_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiestyle');

	if ($file === false) {
		return null;
	}

	$head = 'global.window = global;' . "\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var grad = { kind: "linear", angle: 90, stops: [{ at: 0, color: "#112233" }, { at: 1, color: "#445566" }] };' . "\n"
		. 'var rect = { id: 1, type: "rect", x: 10, y: 20, w: 200, h: 100, rot: 0, color: "#ff0000", stroke: 6, fill: "gradient", grad: grad, dash: "dashed", radius: 30,'
		. ' shadow: { color: "#000000", blur: 20, dx: 4, dy: 8 }, blend: "multiply", texture: { kind: "grain", amount: 40, size: 2, seed: 3 }, opacity: 0.5 };' . "\n"
		. 'var ell = { id: 2, type: "ellipse", x: 0, y: 0, w: 40, h: 40, rot: 0, color: "#00ff00", stroke: 2, fill: "solid", opacity: 1 };' . "\n"
		. 'var line = { id: 3, type: "line", x: 0, y: 49, w: 100, h: 2, rot: 0, color: "#0000ff", stroke: 2 };' . "\n"
		. 'var text = { id: 4, type: "text", x: 5, y: 6, w: 300, h: 60, text: "Hello", size: 40, font: "g:Inter", weight: 800, italic: true, spacing: 0.1, lineHeight: 1.1,'
		. ' color: "#123456", hollow: true, outline: { color: "#ffffff", width: 0.05 }, shadow: { color: "#000000", blur: 0.5, dx: 0.1, dy: 0.2 }, opacity: 0.8 };' . "\n"
		. 'var other = { id: 5, type: "text", x: 50, y: 60, w: 100, h: 30, text: "World", size: 20, font: "sans", weight: 400, color: "#ffffff",'
		. ' pic: { fileId: 9, src: "/p.png", name: "p" }, echo: { count: 3, dx: 0.06, dy: 0.06 } };' . "\n"
		. 'var elem = M.elementLayer({ id: "blob", w: 10, h: 10, d: "M0 0H10V10Z", fill: true }, { x: 0, y: 0, w: 100, h: 100 }, [50, 50], "#abcdef");' . "\n"
		. 'var pic = { id: 7, type: "image", x: 0, y: 0, w: 10, h: 10, src: "a.png", opacity: 1 };' . "\n";

	file_put_contents($file, $head . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code !== 0) {
		return array('error' => implode("\n", $out));
	}

	$json = json_decode(implode("\n", $out), true);

	return (($json === null) && (implode('', $out) !== 'null')) ? array('error' => 'not JSON: ' . implode("\n", $out)) : $json;
}

function image_editor_style_ok($r)
{
	pg_assert_true(!isset($r['error']), isset($r['error']) ? $r['error'] : 'runs');
}

// A drawn layer gives colour, stroke, fill, gradient, dash, radius, shadow,
// blend, texture and opacity; never its box.
function test_image_editor_style_of_shape()
{
	$r = image_editor_style_node('console.log(JSON.stringify(M.styleOf(rect)));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	pg_assert_same('shape', $r['family']);
	pg_assert_same('#ff0000', $r['color']);
	pg_assert_same(6, $r['stroke']);
	pg_assert_same('gradient', $r['fill']);
	pg_assert_same('#112233', $r['grad']['stops'][0]['color']);
	pg_assert_same('dashed', $r['dash']);
	pg_assert_same(30, $r['radius']);
	pg_assert_same(20, $r['shadow']['blur']);
	pg_assert_same('multiply', $r['blend']);
	pg_assert_same('grain', $r['texture']['kind']);
	pg_assert_same(0.5, $r['opacity']);

	foreach (array('x', 'y', 'w', 'h', 'rot', 'id', 'type', 'text') as $k) {
		pg_assert_true(!array_key_exists($k, $r), 'no ' . $k);
	}
}

// A text gives font, size, weight, fill, spacing, outline and effects, its
// shadow in px; never its text or a picture fill.
function test_image_editor_style_of_text()
{
	$r = image_editor_style_node('console.log(JSON.stringify([M.styleOf(text), M.styleOf(other)]));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	list($a, $b) = $r;
	pg_assert_same('text', $a['family']);
	pg_assert_same('g:Inter', $a['font']);
	pg_assert_same(40, $a['size']);
	pg_assert_same(800, $a['weight']);
	pg_assert_same(true, $a['italic']);
	pg_assert_same(0.1, $a['spacing']);
	pg_assert_same(true, $a['hollow']);
	pg_assert_same(0.05, $a['outline']['width']);
	pg_assert_same(array('color' => '#000000', 'blur' => 20, 'dx' => 4, 'dy' => 8), $a['shadow'], 'em to px');
	pg_assert_true(!array_key_exists('text', $a) && !array_key_exists('w', $a), 'no text, no box');
	pg_assert_true(!array_key_exists('pic', $b), 'no picture');
	pg_assert_same(3, $b['echo']['count']);
}

// An element gives its paint's colour; a picture gives no style.
function test_image_editor_style_of_element_and_picture()
{
	$r = image_editor_style_node('console.log(JSON.stringify([M.styleOf(elem), M.styleOf(pic), M.styleFamily(elem), M.styleFamily(pic)]));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	pg_assert_same('shape', $r[0]['family']);
	pg_assert_same('#abcdef', $r[0]['color']);
	pg_assert_same(null, $r[1]);
	pg_assert_same(array('shape', null), array($r[2], $r[3]));
}

// Shape onto shape: every field of the family; the box and the id stay.
function test_image_editor_style_onto_shape()
{
	$r = image_editor_style_node('console.log(JSON.stringify(M.styleOnto(ell, M.styleOf(rect))));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	pg_assert_same(array(2, 'ellipse', 0, 0, 40, 40), array($r['id'], $r['type'], $r['x'], $r['y'], $r['w'], $r['h']), 'box kept');
	pg_assert_same('#ff0000', $r['color']);
	pg_assert_same(6, $r['stroke']);
	pg_assert_same('gradient', $r['fill']);
	pg_assert_same('#445566', $r['grad']['stops'][1]['color']);
	pg_assert_same('dashed', $r['dash']);
	pg_assert_true(!array_key_exists('radius', $r), 'an ellipse takes no radius');
	pg_assert_same('multiply', $r['blend']);
	pg_assert_same(0.5, $r['opacity']);
}

// A radius is held to the target's largest.
function test_image_editor_style_radius_held()
{
	$r = image_editor_style_node('console.log(JSON.stringify(M.styleOnto({ id: 8, type: "rect", x: 0, y: 0, w: 20, h: 20, color: "#000000" }, M.styleOf(rect)).radius));');

	if ($r === null) {
		return;
	}

	pg_assert_same(10, $r);
}

// A line takes the stroke and its box is fitted to it again; a fill from a
// closed shape is no word on it. A plain source clears the target's extras.
function test_image_editor_style_onto_line_and_plain()
{
	$r = image_editor_style_node('var a = M.styleOnto(line, M.styleOf(rect)), b = M.styleOnto(rect, M.styleOf(ell));'
		. 'console.log(JSON.stringify([a, b]));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	list($a, $b) = $r;
	pg_assert_same(6, $a['stroke']);
	pg_assert_true($a['h'] > 2, 'line box refitted');
	pg_assert_true(!array_key_exists('fill', $a), 'no fill on a line');
	pg_assert_same('solid', $b['fill']);
	pg_assert_true(!array_key_exists('grad', $b) && !array_key_exists('dash', $b) && !array_key_exists('shadow', $b), 'extras cleared');
	pg_assert_true(!array_key_exists('blend', $b) && !array_key_exists('texture', $b), 'blend and texture cleared');
	pg_assert_same(1, $b['opacity']);
	pg_assert_same(30, $b['radius'], 'an ellipse gives no radius');
}

// Text onto text: font, size, fill and effects; the text and the box stay;
// a picture fill gives way, and an echo goes for the source's shadow.
function test_image_editor_style_onto_text()
{
	$r = image_editor_style_node('console.log(JSON.stringify(M.styleOnto(other, M.styleOf(text))));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	pg_assert_same(array('World', 50, 60, 100, 30), array($r['text'], $r['x'], $r['y'], $r['w'], $r['h']), 'text and box kept');
	pg_assert_same(array('g:Inter', 40, 800, true), array($r['font'], $r['size'], $r['weight'], $r['italic']));
	pg_assert_same('#123456', $r['color']);
	pg_assert_same(true, $r['hollow']);
	pg_assert_true(!array_key_exists('pic', $r), 'picture fill gone');
	pg_assert_true(!array_key_exists('echo', $r), 'echo gone');
	pg_assert_same(array('color' => '#000000', 'blur' => 0.5, 'dx' => 0.1, 'dy' => 0.2), $r['shadow'], 'shadow back in em');
	pg_assert_same(0.8, $r['opacity']);
}

// Across the families only the shared fields pass: colour, gradient,
// shadow (px and em turned), blend, texture, opacity.
function test_image_editor_style_cross_families()
{
	$r = image_editor_style_node('console.log(JSON.stringify([M.styleOnto(other, M.styleOf(rect)), M.styleOnto(ell, M.styleOf(text)), M.styleOnto(rect, M.styleOf(other)), M.styleOnto(other, M.styleOf(elem))]));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	list($t, $s, $g, $e) = $r;
	pg_assert_same(array('sans', 20, 400), array($t['font'], $t['size'], $t['weight']), 'a shape gives no font');
	pg_assert_same('#ff0000', $t['color']);
	pg_assert_same('#112233', $t['grad']['stops'][0]['color'], 'gradient passes');
	pg_assert_same(array('color' => '#000000', 'blur' => 1, 'dx' => 0.2, 'dy' => 0.4), $t['shadow'], 'px to em');
	pg_assert_same('multiply', $t['blend']);
	pg_assert_true(!array_key_exists('dash', $t) && !array_key_exists('stroke', $t) && !array_key_exists('radius', $t), 'no shape fields');
	pg_assert_true(!array_key_exists('pic', $t) && !array_key_exists('echo', $t), 'picture and echo gone');

	pg_assert_same(2, $s['stroke'], 'a text gives no stroke');
	pg_assert_same('solid', $s['fill']);
	pg_assert_same('#123456', $s['color']);
	pg_assert_same(20, $s['shadow']['blur']);
	pg_assert_true(!array_key_exists('font', $s) && !array_key_exists('hollow', $s) && !array_key_exists('outline', $s), 'no text fields');

	pg_assert_same('solid', $g['fill'], 'a plain colour takes a gradient fill\'s place');
	pg_assert_true(!array_key_exists('grad', $g), 'gradient gone');
	pg_assert_same('dashed', $g['dash'], 'dash stays across');
	pg_assert_same(6, $g['stroke']);

	pg_assert_same('#abcdef', $e['color'], 'an element\'s colour');
	pg_assert_same(20, $e['size']);
}

// An element takes the colour into its markup; a picture takes nothing.
function test_image_editor_style_onto_element_and_picture()
{
	$r = image_editor_style_node('var a = M.styleOnto(elem, M.styleOf(rect)), b = M.styleOnto(pic, M.styleOf(rect));'
		. 'console.log(JSON.stringify([M.elementPaint(a.markup).color, a.blend, a.fill === undefined, JSON.stringify(b) === JSON.stringify(pic), M.styleOnto(rect, null).color, M.styleHex(255, 8, 171)]));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	pg_assert_same(array('#ff0000', 'multiply', true, true, '#ff0000', '#ff08ab'), $r);
}

// The context menu's rows: after Paste, each off when it cannot work.
function test_image_editor_style_menu_rows()
{
	$r = image_editor_style_node('var s = { at: "stage", layers: 1, free: 1, can: {}, clip: false };'
		. 'var names = function (o) { return M.menuList(Object.assign({}, s, o)).filter(function (i) { return /Style$/.test(i.name || ""); }).map(function (i) { return [i.name, i.off]; }); };'
		. 'console.log(JSON.stringify([names({}), names({ styleCopy: true }), names({ styleCopy: true, stylePaste: true })]));');

	if ($r === null) {
		return;
	}

	image_editor_style_ok($r);
	pg_assert_same(array(), $r[0], 'a picture alone: no rows');
	pg_assert_same(array(array('copyStyle', false), array('pasteStyle', true)), $r[1]);
	pg_assert_same(array(array('copyStyle', false), array('pasteStyle', false)), $r[2]);
}

// The part is bundled before the menu; its labels are its own and the menu
// knows both rows.
function test_image_editor_style_part_and_labels()
{
	$parts = pg_image_editor_parts();
	$strings = pg_image_editor_strings_style();
	$menu = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_menu.js');
	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');

	pg_assert_true(array_search('style', $parts) < array_search('menu', $parts), 'before the menu');
	pg_assert_same(array('styleCopy', 'stylePaste', 'styleCopied', 'eyedropper', 'eyedropHint'), array_keys($strings));
	pg_assert_true(strpos($menu, "copyStyle: ['styleCopy'") !== false && strpos($menu, "pasteStyle: ['stylePaste'") !== false, 'menu commands');
	pg_assert_true(strpos($core, 'swatchTools.forEach') !== false, 'the colour control\'s tools');
}
