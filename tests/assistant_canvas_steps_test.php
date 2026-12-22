<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the open canvas's wider steps (includes/workspace/
 * assistant_talk_canvas.php, pg_image_editor_model.js): the board's size,
 * an svg layer through the sanitizer, a picture of a site file, a line, a
 * corner radius, a shape filled by its colour ("none" an outline), a text
 * of a given width; the layer's kind kept beside the work list so a style
 * that does not apply to it is refused; a call past an answer's limit
 * refused whole; and Claude told its own routes, never Pinegrap AI's tools.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/svg_sanitize.php');

// A canvas of a text, a rectangle, an ellipse and an svg layer, scope Canvas.
function assistant_canvas_steps_asked()
{
	$layers = array();

	foreach (array(array('l1', 'text', 'Title'), array('l2', 'rect', 'Box'), array('l3', 'ellipse', 'Dot'), array('l4', 'svg', 'Logo')) as $l) {
		$layers[] = array('id' => $l[0], 'kind' => $l[1], 'name' => $l[2], 'box' => array(0, 0, 10, 10), 'text' => '', 'fill' => '');
	}

	return ws_talk_canvas_asked_of(ws_talk_canvas_check(array('size' => array('w' => 800, 'h' => 600), 'scope' => 'canvas', 'layers' => $layers))['outline']);
}

// A site file the asker may add: 7 only.
function assistant_canvas_steps_file($id)
{
	return ($id === 7) ? array('id' => 7, 'name' => 'kupa.png', 'url' => '/kupa.png', 'width' => 1200, 'height' => 800) : null;
}

// The new steps pass, each with its own fields.
function test_assistant_canvas_steps_wider_kept()
{
	$asked = assistant_canvas_steps_asked();
	$ops = array(
		array('op' => 'size', 'w' => 1080, 'h' => 1350),
		array('op' => 'add', 'type' => 'shape', 'shape' => 'line', 'x' => 10, 'y' => 20, 'x2' => 300, 'y2' => 20, 'color' => '#ff0000', 'stroke' => 4),
		array('op' => 'add', 'type' => 'shape', 'shape' => 'rectangle', 'w' => 200, 'h' => 100, 'color' => '#00aa00', 'radius' => 24),
		array('op' => 'add', 'type' => 'shape', 'shape' => 'ellipse', 'color' => '#00aa00', 'fill' => 'none'),
		array('op' => 'style', 'layer' => 'Box', 'radius' => 12, 'stroke' => 3, 'fill' => 'none'),
		array('op' => 'add', 'type' => 'text', 'text' => 'Yaz indirimi', 'x' => 100, 'y' => 200, 'w' => 400, 'align' => 'center'),
		array('op' => 'add', 'type' => 'image', 'file_id' => 7, 'x' => 0, 'y' => 0, 'w' => 300),
		array('op' => 'add', 'type' => 'svg', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><circle cx="5" cy="5" r="4" fill="#123456"/></svg>', 'name' => 'Badge'),
	);
	$got = ws_talk_canvas_ops_check($ops, $asked, 'assistant_canvas_steps_file');

	pg_assert_same('', $got['error']);
	pg_assert_true($got['ok']);
	pg_assert_same(8, count($got['operations']));
	pg_assert_same(array('op' => 'size', 'w' => 1080, 'h' => 1350), $got['operations'][0]);
	pg_assert_same('none', $got['operations'][3]['fill'], 'fill none: an outline');

	// The picture carries the file's address and size, read on the server.
	$image = $got['operations'][6];
	pg_assert_same('/kupa.png', $image['src']);
	pg_assert_same(array(1200, 800), $image['natural']);
	pg_assert_same(7, $image['file_id']);

	// The svg went through the sanitizer: the script is gone, the circle kept.
	pg_assert_false(strpos($got['operations'][7]['svg'], '<script') !== false);
	pg_assert_contains('<circle', $got['operations'][7]['svg']);
}

// Faults of the new steps refuse the whole call.
function test_assistant_canvas_steps_wider_refused()
{
	$asked = assistant_canvas_steps_asked();
	$refused = array(
		'size too small'      => array('op' => 'size', 'w' => 10, 'h' => 600),
		'size too large'      => array('op' => 'size', 'w' => 800, 'h' => 9000),
		'size one side'       => array('op' => 'size', 'w' => 800),
		'line without end'    => array('op' => 'add', 'type' => 'shape', 'shape' => 'line', 'x' => 10, 'y' => 20),
		'radius on ellipse'   => array('op' => 'add', 'type' => 'shape', 'shape' => 'ellipse', 'radius' => 4),
		'negative radius'     => array('op' => 'add', 'type' => 'shape', 'shape' => 'rectangle', 'radius' => -4),
		'fill word'           => array('op' => 'add', 'type' => 'shape', 'shape' => 'rectangle', 'fill' => 'solid'),
		'text width zero'     => array('op' => 'add', 'type' => 'text', 'text' => 'a', 'w' => 0),
		'image not allowed'   => array('op' => 'add', 'type' => 'image', 'file_id' => 8),
		'image no file'       => array('op' => 'add', 'type' => 'image'),
		'image id as text'    => array('op' => 'add', 'type' => 'image', 'file_id' => '7'),
		'svg not svg'         => array('op' => 'add', 'type' => 'svg', 'svg' => '<html></html>'),
		'svg missing'         => array('op' => 'add', 'type' => 'svg'),
		'src from the caller' => array('op' => 'add', 'type' => 'image', 'file_id' => 7, 'src' => 'https://evil.example/x.png'),
	);

	foreach ($refused as $why => $op) {
		$got = ws_talk_canvas_ops_check(array($op), $asked, 'assistant_canvas_steps_file');
		pg_assert_false($got['ok'], $why);
		pg_assert_contains('Nothing was changed.', $got['error'], $why);
	}

	// Without a file reader, a picture is refused, never added unchecked.
	pg_assert_false(ws_talk_canvas_ops_check(array(array('op' => 'add', 'type' => 'image', 'file_id' => 7)), $asked)['ok']);
}

// #16473: the layer's kind is kept, so a style that does not apply to it is refused.
function test_assistant_canvas_steps_kind()
{
	$asked = assistant_canvas_steps_asked();

	pg_assert_same(array('l1' => 'text', 'l2' => 'rect', 'l3' => 'ellipse', 'l4' => 'svg'), $asked['kinds']);

	$colour = ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'Logo', 'color' => '#ff0000')), $asked);
	pg_assert_false($colour['ok'], 'a colour on an svg layer changes nothing: refused');
	pg_assert_contains('svg layer', $colour['error']);
	pg_assert_true(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'l4', 'opacity' => 0.5)), $asked)['ok'], 'opacity applies to every layer');
	pg_assert_false(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'Box', 'font' => 'serif')), $asked)['ok'], 'a font on a shape');
	pg_assert_false(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'Dot', 'radius' => 4)), $asked)['ok'], 'a radius on an ellipse');
	pg_assert_true(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'Title', 'font' => 'serif', 'color' => '#000000')), $asked)['ok']);
	pg_assert_false(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'Title', 'radius' => 4)), $asked)['ok'], 'a radius on a text');

	// A layer the outline does not know (added since) is left to the canvas.
	pg_assert_true(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'l99', 'color' => '#ff0000')), $asked)['ok']);

	// A work file kept before kinds were kept: no kind, no refusal.
	unset($asked['kinds']);
	pg_assert_true(ws_talk_canvas_ops_check(array(array('op' => 'style', 'layer' => 'Logo', 'color' => '#ff0000')), $asked)['ok']);
}

// An answer's limit: a call that does not fit is refused whole, never cut.
function test_assistant_canvas_steps_answer_limit()
{
	pg_assert_same('', ws_talk_canvas_room(40, 20));
	pg_assert_contains('Nothing was changed.', ws_talk_canvas_room(51, 20));
	pg_assert_contains('9 more', ws_talk_canvas_room(51, 20), 'says how many still fit');
	pg_assert_contains('answer now', ws_talk_canvas_room(WS_TALK_CANVAS_OPS, 1));
	pg_assert_contains('ws_talk_canvas_room(', pg_test_function_source('ws_talk_canvas_ops_keep'));
	pg_assert_contains('ws_talk_canvas_ops_keep(', pg_test_function_source('ws_talk_canvas_tool_run'));
	pg_assert_false(strpos(pg_test_function_source('ws_talk_canvas_ops_keep'), 'array_slice(') !== false, 'nothing is cut');
}

// Claude hears its own routes; Pinegrap AI its tools and the new steps.
function test_assistant_canvas_steps_told()
{
	$outline = ws_talk_canvas_check(array('size' => array('w' => 800, 'h' => 600), 'scope' => 'canvas', 'layers' => array()))['outline'];
	$row = array('id' => 57, 'ai_state' => ws_talk_canvas_state($outline));
	$claude = ws_talk_canvas_parts($row, true)[2];

	pg_assert_false(strpos($claude, 'change_canvas') !== false, 'Claude has no change_canvas');
	pg_assert_contains('POST /workspace/claude/requests/57/canvas-steps', $claude);

	$conflict = ws_api_claude_canvas_error_text('The canvas changed since: its newest version is 4. Read it again with read_canvas.', 57);
	pg_assert_false(strpos($conflict, 'read_canvas') !== false);
	pg_assert_contains('POST /workspace/claude/requests/57/canvas', $conflict);
	pg_assert_contains('action read', $conflict);
	pg_assert_same('Operation 2: no such layer.', ws_api_claude_canvas_error_text('Operation 2: no such layer.', 57), 'other refusals are kept');

	$tool = ws_talk_canvas_tool(function ($name, $description, $properties, $required) {
		return $description;
	});

	foreach (array('size (w, h', 'type svg', 'type image', 'file_id', 'line', 'radius', '"none"', 'w: the text', 'stroke') as $word) {
		pg_assert_contains($word, $tool, $word);
		pg_assert_contains($word, $claude, 'Claude: ' . $word);
	}

	// Through an OAuth connection another person's request is a 404 before
	// its closed state is told.
	$talk = pg_test_function_source('ws_api_claude_talk_request');
	pg_assert_true(strpos($talk, 'api_fail_not_found(') < strpos($talk, "'closed'"), 'ownership before the closed answer');

	// GET of a talk's canvas called by Claude answers 409 talk, as the edit does.
	pg_assert_contains('ws_api_claude_talk_canvas_stop(', pg_test_function_source('ws_api_canvas_get'));
}

// Runs $script under Node with the canvas's model as M; null without Node.
function assistant_canvas_steps_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiesteps');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The canvas's side of the new steps.
function test_assistant_canvas_steps_browser()
{
	$got = assistant_canvas_steps_node(<<<'JS'
var doc = M.newDocument({ blank: { width: 800, height: 600, background: '#ffffff' } });
doc.layers = [
    { id: 'l2', type: 'rect', x: 0, y: 0, w: 100, h: 60, rot: 0, color: '#123456', fill: 'solid', stroke: 2, radius: 0 },
    { id: 'l3', type: 'ellipse', x: 0, y: 0, w: 50, h: 50, rot: 0, color: '#123456', fill: 'solid', stroke: 2 },
    { id: 'l4', type: 'svg', kind: 'g', markup: '<g/>', vb: { x: 0, y: 0, w: 10, h: 10 }, x: 0, y: 0, w: 10, h: 10, rot: 0, opacity: 1 }
];
var request = { scope: 'canvas', sel: [] };
// The Draw tool's default is an outline; a text measures 10 px a letter.
var make = {
    name: function (l) { return l.name || l.type; },
    shape: function (kind) { return { type: kind, color: '#000000', fill: 'none', stroke: 3, opacity: 1 }; },
    layout: function (l) {
        var lines = String(l.text).split('\n'), w = Math.max.apply(null, lines.map(function (s) { return s.length * 10; }));
        return { w: w, h: lines.length * 20 };
    },
    svg: function (text) { return text.indexOf('<svg') === 0 ? { type: 'svg', kind: 'g', imported: true, markup: '<g/>', vb: { x: 0, y: 0, w: 10, h: 10 }, x: 0, y: 0, w: 10, h: 10, rot: 0, opacity: 1 } : null; }
};
function run(op, d) { var c = d || M.clone(doc); var r = M.assistApply(c, op, request, make); return { r: r, doc: c, last: c.layers[c.layers.length - 1] }; }
var filled = run({ op: 'add', type: 'shape', shape: 'ellipse', color: '#00AA00' });
var ring = run({ op: 'add', type: 'shape', shape: 'ellipse', color: '#00aa00', fill: 'none' });
var plain = run({ op: 'add', type: 'shape', shape: 'rectangle' });
var outlined = run({ op: 'style', layer: 'l2', fill: 'none' });
var boxed = run({ op: 'add', type: 'text', text: 'Yaz indirimi basladi', x: 100, y: 50, w: 150, align: 'center' });
var loose = run({ op: 'add', type: 'text', text: 'Yaz', x: 100, y: 50 });
var size = run({ op: 'size', w: 1080, h: 20000 });
var picture = M.assistApply(M.newDocument({ fileId: 4 }), { op: 'size', w: 100, h: 100 }, request, make);
var line = run({ op: 'add', type: 'shape', shape: 'line', x: 10, y: 20, x2: 110, y2: 20, color: '#ff0000', stroke: 4 });
var rounded = run({ op: 'add', type: 'shape', shape: 'rectangle', w: 200, h: 100, radius: 500 });
var radius = run({ op: 'style', layer: 'l2', radius: 12 });
var noRadius = run({ op: 'style', layer: 'l3', radius: 12 });
var svgColour = run({ op: 'style', layer: 'l4', color: '#ff0000' });
var svgOpacity = run({ op: 'style', layer: 'l4', opacity: 50 });
var svg = run({ op: 'add', type: 'svg', svg: '<svg xmlns="http://www.w3.org/2000/svg"/>', x: 40, y: 50, w: 200, name: 'Badge' });
var image = run({ op: 'add', type: 'image', file_id: 7, src: '/kupa.png', natural: [1200, 800], x: 0, y: 0, w: 300 });
var imageFit = run({ op: 'add', type: 'image', file_id: 7, src: '/kupa.png', natural: [1200, 800] });
var outline = M.assistOutline(outlined.doc, { scope: 'canvas', sel: [] });
console.log(JSON.stringify({
    filled: [filled.last.fill, filled.last.color], ring: [ring.last.fill, ring.last.color], plain: plain.last.fill, outlined: outlined.doc.layers[0].fill,
    outlineFill: outline.layers[0].fill,
    boxed: [boxed.last.text, boxed.last.x, boxed.last.w], loose: [loose.last.text, loose.last.x],
    size: [size.r.ok, size.doc.artboard.width, size.doc.artboard.height, size.r.did], picture: picture.reason,
    line: [line.r.ok, line.last.type, Math.round(line.last.x), Math.round(line.last.w), line.last.rot, line.last.stroke, line.last.color],
    rounded: rounded.last.radius, radius: radius.doc.layers[0].radius, noRadius: noRadius.r.reason,
    svgColour: svgColour.r.reason, svgOpacity: svgOpacity.doc.layers[2].opacity,
    svg: [svg.r.ok, svg.last.type, svg.last.x, svg.last.y, svg.last.w, svg.last.h, svg.last.name],
    image: [image.last.type, image.last.src, image.last.fileId, image.last.w, image.last.h],
    imageFit: [imageFit.last.w, imageFit.last.h]
}));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('solid', '#00aa00'), $got['filled'], 'a shape added with a colour is filled');
	pg_assert_same(array('none', '#00aa00'), $got['ring'], 'fill none: an outline in that colour');
	pg_assert_same('none', $got['plain'], 'no colour: the Draw tool\'s own default');
	pg_assert_same('none', $got['outlined']);
	pg_assert_same('none', $got['outlineFill'], 'the outline tells an unfilled shape as none');
	pg_assert_same(array("Yaz indirimi\nbasladi", 115, 120), $got['boxed'], 'a text of width w: wrapped, centred in its box');
	pg_assert_same(array('Yaz', 100), $got['loose'], 'without w: as before');
	pg_assert_same(array(true, 1080, 8000, 'size'), $got['size'], 'the board\'s sides within the editor\'s range');
	pg_assert_same('noboard', $got['picture']);
	pg_assert_same(array(true, 'line', 10, 100, 0, 4, '#ff0000'), $got['line']);
	pg_assert_same(50, $got['rounded'], 'a radius at most half the shorter side');
	pg_assert_same(12, $got['radius']);
	pg_assert_same('nofit', $got['noRadius']);
	pg_assert_same('nofit', $got['svgColour'], '#16473: a colour on an svg layer is not shown as done');
	pg_assert_same(0.5, $got['svgOpacity']);
	pg_assert_same(array(true, 'svg', 40, 50, 200, 200, 'Badge'), $got['svg'], 'an svg layer in its box, the height from its view box');
	pg_assert_same(array('image', '/kupa.png', 7, 300, 200), $got['image'], 'the height kept to the picture\'s shape');
	pg_assert_same(array(320, 213), $got['imageFit'], 'no size: 40 % of the board at most');
}

// #17223: on a photo the board's steps are refused at the tool call, with the reason.
function test_assistant_canvas_steps_photo_board()
{
	$asked = assistant_canvas_steps_asked();
	$asked['photo'] = true;
	$board = array(
		'background' => array('op' => 'background', 'color' => '#0a1f44'),
		'scene'      => array('op' => 'scene', 'name' => 'Two'),
		'size'       => array('op' => 'size', 'w' => 800, 'h' => 600),
		'look'       => array('op' => 'look', 'look' => 'bold'),
	);

	foreach ($board as $why => $op) {
		$got = ws_talk_canvas_ops_check(array(array('op' => 'add', 'type' => 'text', 'text' => 'a'), $op), $asked, 'assistant_canvas_steps_file');
		pg_assert_false($got['ok'], $why);
		pg_assert_contains('Operation 1: this canvas is a photo', $got['error'], $why);
		pg_assert_contains('a ground is a shape added above the photo', $got['error'], $why);
	}

	// A ground as a shape above the photo passes.
	pg_assert_true(ws_talk_canvas_ops_check(array(array('op' => 'add', 'type' => 'shape', 'shape' => 'rectangle', 'x' => 0, 'y' => 0, 'w' => 800, 'h' => 600, 'color' => '#0a1f44')), $asked)['ok']);

	// A blank canvas, and an outline without the field, as before.
	foreach (array(false, null) as $photo) {
		$asked['photo'] = $photo;
		pg_assert_true(ws_talk_canvas_ops_check(array($board['background']), $asked)['ok'], var_export($photo, true));
	}

	unset($asked['photo']);
	pg_assert_true(ws_talk_canvas_ops_check(array($board['size']), $asked)['ok'], 'a work file kept before the field');

	// Claude's canvas-steps route takes the same check.
	pg_assert_contains('ws_talk_canvas_tool_run(', pg_test_function_source('ws_api_claude_canvas_steps'));
	pg_assert_contains('ws_talk_canvas_ops_check(', pg_test_function_source('ws_talk_canvas_tool_run'));
}
