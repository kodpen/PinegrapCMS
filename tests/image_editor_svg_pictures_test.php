<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures written inside an SVG that Import takes out as
 * picture layers: the answer of the action svg_import
 * (includes/fn/image_editor_svg_pictures.php), and in
 * assets/js/pg_image_editor_svgpictures.js where they are laid and what the
 * person is told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A drawn picture's address, the type written in it as given. The BMP is
// written by hand: not every GD has imagebmp().
function image_editor_svg_pictures_data($format, $type = '', $red = 200)
{
	if ($format === 'bmp') {
		$bytes = 'BM' . pack('VvvV', 54 + 2400, 0, 0, 54) . pack('VVVvvVVVVVV', 40, 40, 20, 1, 24, 0, 2400, 0, 0, 0, 0) . str_repeat("\x3C\x3C" . chr($red), 800);

		return 'data:image/' . (($type === '') ? $format : $type) . ';base64,' . base64_encode($bytes);
	}

	$image = imagecreatetruecolor(40, 20);
	imagefill($image, 0, 0, imagecolorallocate($image, $red, 60, 60));
	ob_start();
	call_user_func('image' . $format, $image);

	return 'data:image/' . (($type === '') ? $format : $type) . ';base64,' . base64_encode(ob_get_clean());
}

function image_editor_svg_pictures_ask($body, $request = array())
{
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 400 200" width="400" height="200">' . $body . '</svg>';
	list($r) = pg_image_editor_action_svg_import($request + array('svg' => $svg, 'taken' => array()), array());

	return $r;
}

// The layers in a word: a for a piece of the art, t for a text, p for a picture.
function image_editor_svg_pictures_order($r)
{
	$letters = array('svg' => 'a', 'text' => 't', 'image' => 'p');

	return implode('', array_map(function ($l) use ($letters) { return $letters[$l['type']] ?? '?'; }, $r['layers'] ?? array()));
}

// The picture stands in its place, the art cut around it, the texts still in
// the art; its bytes are the ones the drawing held.
function test_image_editor_svg_pictures_taken_out()
{
	$data = image_editor_svg_pictures_data('png');
	$r = image_editor_svg_pictures_ask('<rect width="400" height="200" fill="#eee"/><g transform="translate(10 20)"><image x="5" y="5" width="80" height="40" xlink:href="' . $data . '"/></g><text x="20" y="50">Over it</text>');

	pg_assert_same('success', $r['status'] ?? '', 'answered');
	pg_assert_same('apa', image_editor_svg_pictures_order($r), 'the drawing under it, the picture, the drawing over it');

	$p = $r['layers'][1] ?? array();
	pg_assert_same(array(15, 25, 80, 40), array_map('intval', array($p['x'] ?? 0, $p['y'] ?? 0, $p['w'] ?? 0, $p['h'] ?? 0)), 'its place');
	pg_assert_same(array($data), $r['pictures'] ?? null, 'its bytes');
	pg_assert_same(0, $p['picture'] ?? null, 'the layer names them');
	pg_assert_false(isset($p['src']) || isset($p['fileId']), 'and no file yet');
	pg_assert_contains('Over it', $r['layers'][2]['markup'] ?? '', 'the text stays in the art');
	pg_assert_false(strpos(json_encode($r['layers'] ?? ''), 'data:') !== false, 'no pixels in the drawing');
	pg_assert_same(array(array(), array()), array($r['left'] ?? null, $r['out'] ?? null), 'nothing stayed, nothing left out');
}

// The bytes say what a picture is, not the type its address names; one twice
// is sent once.
function test_image_editor_svg_pictures_by_bytes()
{
	$jpeg = image_editor_svg_pictures_data('jpeg', 'jpg');
	$r = image_editor_svg_pictures_ask('<image width="80" height="40" href="' . $jpeg . '"/><image x="100" width="80" height="40" href="' . chunk_split($jpeg, 76, "\n") . '"/>'
		. '<image x="200" width="80" height="40" href="' . image_editor_svg_pictures_data('gif', 'png') . '"/><image x="300" width="80" height="40" href="' . image_editor_svg_pictures_data('webp') . '"/>');

	pg_assert_same('pppp', image_editor_svg_pictures_order($r), 'four pictures');
	pg_assert_same(array('data:image/jpeg', 'data:image/gif;', 'data:image/webp'), array_map(function ($p) { return substr($p, 0, 15); }, $r['pictures'] ?? array()), 'three files, each its own type');
	pg_assert_same(array(0, 0, 1, 2), array_column($r['layers'] ?? array(), 'picture'), 'the same picture twice is one');
}

// Another type is left out and named, whatever its address says.
function test_image_editor_svg_pictures_left_out()
{
	$r = image_editor_svg_pictures_ask('<rect width="9" height="9"/><image width="80" height="40" href="' . image_editor_svg_pictures_data('bmp', 'png') . '"/><image width="80" height="40" href="data:image/svg+xml;base64,PHN2Zy8+"/>');

	pg_assert_same(array('BMP', 'SVG'), $r['out'] ?? null, 'named');
	pg_assert_false(isset($r['layers']), 'no layer of them');
	pg_assert_contains('<rect', $r['svg'] ?? '', 'the drawing is imported');
	pg_assert_same(0, preg_match('/data:|onload/', $r['svg'] ?? 'data:'), 'without them');
}

// What a picture layer cannot show stays drawn as it was, with its reason.
function test_image_editor_svg_pictures_stay()
{
	$data = image_editor_svg_pictures_data('png');
	$image = '<image %s width="80" height="40" href="' . $data . '"/>';
	$rows = array(
		'clip'    => '<clipPath id="c"><circle r="9"/></clipPath><g clip-path="url(#c)">' . sprintf($image, '') . '</g>',
		'mask'    => '<mask id="c"><circle r="9"/></mask>' . sprintf($image, 'mask="url(#c)"'),
		'reused'  => '<defs>' . sprintf($image, 'id="i"') . '</defs><use href="#i"/>',
		'slant'   => sprintf($image, 'transform="skewX(20)"'),
	);

	foreach ($rows as $reason => $body) {
		$r = image_editor_svg_pictures_ask($body);

		pg_assert_same(array($reason), $r['left'] ?? null, $reason . ': the reason');
		pg_assert_contains($data, $r['svg'] ?? '', $reason . ': still drawn');
		pg_assert_false(isset($r['layers']), $reason . ': one drawing, as before');
	}

	$r = image_editor_svg_pictures_ask('<pattern id="p" width="9" height="9">' . sprintf($image, '') . '</pattern><rect width="50" height="50" fill="url(#p)"/>');
	pg_assert_same(array('reused'), $r['left'] ?? null, 'in a pattern');

	// One comes out, another stays: the drawing keeps the one that stays.
	$other = image_editor_svg_pictures_data('png', '', 20);
	$r = image_editor_svg_pictures_ask('<image width="80" height="40" href="' . $other . '"/>' . $rows['clip']);
	pg_assert_same(array(array($other), array('clip')), array($r['pictures'] ?? null, $r['left'] ?? null), 'one of the two');
	pg_assert_contains($data, implode('', array_column($r['layers'] ?? array(), 'markup')), 'the other still drawn');
	pg_assert_false(strpos(json_encode($r['layers'] ?? 'pgfile'), 'pgfile') !== false, 'no mark is left');

	// Turned and faded, it is a layer turned and faded.
	$r = image_editor_svg_pictures_ask('<g opacity="0.5">' . sprintf($image, 'transform="rotate(30)"') . '</g>');
	pg_assert_same(array(30, 0.5), array((int) round($r['layers'][0]['rot'] ?? 0), $r['layers'][0]['opacity'] ?? 0), 'turned and faded');
}

// A drawing without a picture, an unknown page and what the sanitizer
// refuses are answered as ever.
function test_image_editor_svg_pictures_as_before()
{
	$r = image_editor_svg_pictures_ask('<rect width="9" height="9"/>');
	pg_assert_same(array('status', 'svg', 'name'), array_keys($r), 'no picture');

	$data = image_editor_svg_pictures_data('png');
	list($r) = pg_image_editor_action_svg_import(array('svg' => '<svg xmlns="http://www.w3.org/2000/svg"><image width="9" height="9" href="' . $data . '"/></svg>'), array());
	pg_assert_same(array('status', 'svg', 'name'), array_keys($r), 'a page that does not name its ids');

	list($r) = pg_image_editor_action_svg_import(array('taken' => array(), 'svg' => '<!DOCTYPE svg><svg xmlns="http://www.w3.org/2000/svg"><image width="9" height="9" href="' . $data . '"/></svg>'), array());
	pg_assert_same('error', $r['status'] ?? '', 'a document type');

	$r = image_editor_svg_pictures_ask('<script>x()</script><rect width="9" height="9" onclick="x()"/><image width="9" height="9" onload="x()" href="' . $data . '"/>');
	pg_assert_same(0, preg_match('/script|onclick|onload|x\(\)/', json_encode($r)), 'cleaned with a picture too');
}

// The page's part, under Node.
function image_editor_svg_pictures_node($script)
{
	$file = @tempnam(sys_get_temp_dir(), 'pgiepics');
	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if (($code !== 0) || ($file === false)) {
		return null;
	}

	file_put_contents($file, 'var none = function () {}, M = require(' . json_encode($js . 'pg_image_editor_model.js') . ');' . "\n"
		. 'var Editor = function () {}; Editor.layerTypes = {}; Editor.views = []; Editor.stillNotes = [];' . "\n"
		. 'global.window = { PgImageEditor: { parts: { Editor: Editor, M: M, SVGNS: "", t: function (k) { return k + " {n} {types}"; }, el: none, section: none, swatches: none } } };' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor_svg.js') . '); require(' . json_encode($js . 'pg_image_editor_svgpictures.js') . ');' . "\n"
		. 'var W = Editor.svgPictures;' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$r = json_decode(implode("\n", $out), true);

	return is_array($r) ? $r : array('error' => implode("\n", array_slice($out, 0, 8)));
}

function test_image_editor_svg_pictures_laid()
{
	$r = image_editor_svg_pictures_node(
		'var a = { w: 100, h: 50, layers: [{ type: "svg", markup: "<g/>", vb: { x: 0, y: 0, w: 100, h: 50 } }, { type: "image", picture: 0, x: 10, y: 10, w: 20, h: 10, rot: 0, opacity: 1 }, { type: "image", picture: 1, x: 0, y: 0, w: 5, h: 5, rot: 0, opacity: 1 }] };' . "\n"
		. 'console.log(JSON.stringify(W.layers(a, ["data:image/png;base64,AA", null], { x: 0, y: 0, w: 200, h: 100 }, "card.svg")));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), $r['error'] ?? 'ran');
	pg_assert_same(2, count($r), 'a picture the browser cannot open makes no layer');
	pg_assert_same(array('svg', 40, 20, 120, 60, 'card.svg'), array($r[0]['type'], $r[0]['x'], $r[0]['y'], $r[0]['w'], $r[0]['h'], $r[0]['fileName']), 'the drawing in the middle, as an import lays it');
	pg_assert_same(array('image', 52, 32, 24, 12, 'data:image/png;base64,AA', 'card'), array($r[1]['type'], $r[1]['x'], $r[1]['y'], $r[1]['w'], $r[1]['h'], $r[1]['src'], $r[1]['fileName']), 'the picture in its place in it');
	pg_assert_false(array_key_exists('size', $r[1]) || array_key_exists('picture', $r[1]), 'nothing but a picture layer\'s fields');
}

function test_image_editor_svg_pictures_notice()
{
	$r = image_editor_svg_pictures_node('console.log(JSON.stringify([W.notice(3, [], []), W.notice(1, ["clip", "clip"], ["BMP", "BMP"]), W.notice(0, ["filter"], [])]));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		'svgPicsOut 3 {types}',
		'svgPicsOutOne 1 {types} svgPicsStayed 2 {types} svgWord_clip {n} {types} svgPicsLeft {n} BMP',
		'svgPicsStayedOne 1 {types} svgPic_filter {n} {types}'), $r, 'what came out, what stayed and why, what was left out');

	foreach (array('svgPicsOut', 'svgPicsOutOne', 'svgPicsStayed', 'svgPicsStayedOne', 'svgPicsLeft', 'svgPic_filter', 'svgPic_slant') as $key) {
		pg_assert_true(!empty(pg_image_editor_strings_svgpictures()[$key]), 'a sentence for ' . $key);
	}
}
