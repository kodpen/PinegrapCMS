<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a presentation's save in the Artifact Canvas: the kind chosen by
 * the open option and the scene count, the server's kind and names, a
 * replace refused across kinds, the slides taken from the browser and
 * written as a .pptx read back, the Save arrow's rows in their order, the
 * notice for a .png canvas that gained a scene, the open path; a plain
 * scene told from a rich one and its boxes taken with their pictures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_write.php');

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_pptx_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiepptx');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A JPEG data: URL of width x height; '' without GD.
function image_editor_pptx_jpeg_url($width, $height)
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);
	imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
	ob_start();
	imagejpeg($image, null, 90);

	return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
}

// The editor: a file keeps its kind; a new canvas is a presentation when
// opened as one or holding two scenes or more.
function test_image_editor_pptx_save_kind()
{
	$r = image_editor_pptx_node(
		'console.log(JSON.stringify([M.canvasSaveKind({ presentation: true, scenes: 1, file: "" }), M.canvasSaveKind({ presentation: false, scenes: 2, file: "" }),'
		. ' M.canvasSaveKind({ presentation: false, scenes: 1, file: "" }), M.canvasSaveKind({ presentation: false, scenes: 3, file: "Old.png" }),'
		. ' M.canvasSaveKind({ presentation: true, scenes: 1, file: "Deck.PPTX" }), M.canvasSaveKind(null)]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('pptx', 'pptx', 'png', 'png', 'pptx', 'png'), $r, 'option, scene count, then the file\'s own kind');
}

// Told once, on a .png canvas of two scenes or more only.
function test_image_editor_pptx_notice_once()
{
	$r = image_editor_pptx_node(
		'console.log(JSON.stringify([M.pptxNoticeDue({ file: "a.png", scenes: 2, said: false }), M.pptxNoticeDue({ file: "a.png", scenes: 2, said: true }),'
		. ' M.pptxNoticeDue({ file: "a.png", scenes: 1, said: false }), M.pptxNoticeDue({ file: "a.pptx", scenes: 3, said: false }), M.pptxNoticeDue({ file: "", scenes: 3 })]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false, false), $r, 'once, a .png of several scenes');
}

// The arrow's rows by kind: the scene's PNG on a presentation, video and
// GIF while something moves where Save animation is.
function test_image_editor_pptx_arrow_rows()
{
	$r = image_editor_pptx_node(
		'console.log(JSON.stringify([M.saveArrowRows({ artboard: true, kind: "pptx", files: true, offered: true, moves: true }),'
		. ' M.saveArrowRows({ artboard: true, kind: "png", files: true, offered: true, moves: false }),'
		. ' M.saveArrowRows({ artboard: true, kind: "png", files: true, offered: true, moves: true }),'
		. ' M.saveArrowRows({ artboard: true, kind: "pptx", files: false, offered: false, moves: true }),'
		. ' M.saveArrowRows({ artboard: false, kind: "png", files: true, offered: true, moves: true })]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('scenePng', 'saveAsVideo', 'saveAsGif'), $r[0], 'a presentation');
	pg_assert_same(array(), $r[1], 'a still canvas of one scene: none');
	pg_assert_same(array('saveAsVideo', 'saveAsGif'), $r[2], 'a moving canvas: the two rows');
	pg_assert_same(array(), $r[3], 'no Files, no Save animation');
	pg_assert_same(array('saveAsVideo', 'saveAsGif'), $r[4], 'a moving photo');
}

// The arrow's order: the copy (core), the scene's PNG, video, GIF, the PDF,
// Export settings, Save as template; no Save animation in the top bar.
function test_image_editor_pptx_arrow_order()
{
	$scenes = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_scenes.js');
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');
	$render = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_render.js');

	pg_assert_contains("['scenePng', 'saveAsVideo', 'saveAsGif'].forEach(function (key, i) {", $scenes, 'three rows');
	pg_assert_contains('}, { order: 10 * (i + 1) }));', $scenes, 'first, in that order');
	pg_assert_contains("}, { order: 40 }));", $scenes, 'then the PDF');
	pg_assert_contains("}, { order: 60 }));", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_export.js'), 'then Export settings');
	pg_assert_contains("}, { order: 70 }));", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js'), 'Save as template last');
	pg_assert_contains('}).sort(function (a, b) { return a.at - b.at; })', $core, 'the menu sorts its parts\' rows');
	pg_assert_contains("saveAsVideo: function () { this.openAnimation('mp4'); }", $scenes, 'the video row opens Save animation on MP4');
	pg_assert_contains("saveAsGif: function () { this.openAnimation('gif'); }", $scenes, 'the GIF row on GIF');
	pg_assert_contains("scenePng: function () { this.openFilesPick('picture'); }", $scenes, 'the picture row writes the open scene to Files');
	pg_assert_false(strpos($render, "t('animSave')") !== false, 'no Save animation button in the top bar');
}

// The server: a file's kind by its name, a replace refused across kinds,
// the file name with the kind's extension.
function test_image_editor_pptx_server_kind()
{
	pg_assert_same('pptx', pg_image_editor_canvas_kind_of('Deck.PPTX'), 'a .pptx');
	pg_assert_same('png', pg_image_editor_canvas_kind_of('Deck.png'), 'anything else a picture');
	pg_assert_same('pptx', pg_image_editor_canvas_kind('pptx', 'new'), 'new as asked');
	pg_assert_same('png', pg_image_editor_canvas_kind('', 'new'), 'a picture by default');
	pg_assert_same('pptx', pg_image_editor_canvas_kind('pptx', 'replace', 'Deck.pptx'), 'a .pptx over a .pptx');
	pg_assert_same('', pg_image_editor_canvas_kind('pptx', 'replace', 'Deck.png'), 'never over a .png');
	pg_assert_same('', pg_image_editor_canvas_kind('png', 'replace', 'Deck.pptx'), 'nor a .png over a .pptx');
	pg_assert_same('pptx', pg_image_editor_canvas_kind('pptx', 'copy', 'Deck.png'), 'a copy beside a .png may be a presentation');
	pg_assert_same('Q4 review.pptx', pg_image_editor_canvas_file_name('Q4 review', 'pptx', 'x'), 'the title with .pptx');
	pg_assert_same('Q4 review.pptx', pg_image_editor_canvas_file_name('Q4 review.png', 'pptx', 'x'), 'a .png canvas\'s presentation');
	pg_assert_same('Q4 review.png', pg_image_editor_canvas_file_name(' Q4 review.pptx ', 'png', 'x'), 'and back');
	pg_assert_same('New image.png', pg_image_editor_canvas_file_name('', 'png', 'New image'), 'no name');
}

// The slides from the browser, at the board's size, written and read back.
function test_image_editor_pptx_slides_written()
{
	$url = image_editor_pptx_jpeg_url(64, 36);

	if ($url === '') {
		return;
	}

	$stem = tempnam(sys_get_temp_dir(), 'pgiepptx');
	$board = array('width' => 64, 'height' => 36);

	pg_assert_false(pg_image_editor_take_slides(array(array('name' => 'a', 'data' => image_editor_pptx_jpeg_url(64, 40))), $board, $stem), 'another size refused');
	pg_assert_false(pg_image_editor_take_slides(array(array('name' => 'a', 'data' => 'data:image/png;base64,AAAA')), $board, $stem), 'a PNG refused');
	pg_assert_false(pg_image_editor_take_slides(array_fill(0, 51, array('data' => $url)), $board, $stem), 'over 50 scenes refused');
	pg_assert_false(pg_image_editor_take_slides(array(), $board, $stem), 'none refused');

	$slides = pg_image_editor_take_slides(array(array('name' => 'Opening', 'data' => $url), array('name' => '', 'data' => $url), (object) array('name' => 'End', 'data' => $url)), $board, $stem);

	pg_assert_true(is_array($slides), 'three taken');
	pg_assert_same(array('Opening', str_replace('{n}', '2', lang('Scene {n}')), 'End'), array_column($slides, 'name'), 'named, an unnamed scene by its number');

	$path = $stem . '.pptx';

	pg_assert_true(pg_pptx_write_slides($path, 64, 36, $slides, 'Deck'), 'written');

	foreach ($slides as $slide) {
		@unlink($slide['jpeg']);
	}

	$read = pg_pptx_design_read($path);

	pg_assert_true($read['ok'], 'read back');
	pg_assert_same(3, count($read['slides']), 'a slide per scene');
	pg_assert_same(64 * 9525 * $read['height'], 36 * 9525 * $read['width'], 'the board\'s shape');

	@unlink($path);
	@unlink($stem);
}

// The open path: a .pptx the canvas saved opens before a picture's open;
// the File Manager routes one holding a document to it.
function test_image_editor_pptx_open_path()
{
	$editor = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
	$open = substr($editor, (int) strpos($editor, 'function pg_image_editor_open($request, $user)'), 1600);

	pg_assert_true(strpos($open, 'pg_image_editor_pptx_open(') < strpos($open, 'pg_image_editor_file($file_id, $user)'), 'a .pptx is not read as a picture');
	pg_assert_same(null, pg_image_editor_pptx_open(0, array('id' => 1, 'role' => 0)), 'no file: the picture\'s open answers');

	$media = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files_media.php');
	$folders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains("'document'  => pg_image_editor_canvas_open_doc((int) \$office_file['id']) !== null,", $media, 'the preview says whether it holds a canvas');
	pg_assert_contains('if (source.document && source.id) {', $folders, 'Edit in Artifact Canvas opens its document');
}

// A plain scene as boxes: texts, pictures, rectangles and ellipses,
// unturned, nothing the slide cannot say; anything else keeps it a picture.
function test_image_editor_pptx_slide_boxes()
{
	$r = image_editor_pptx_node(
		'var text = { id: "t", type: "text", x: 10, y: 20, w: 300, h: 60, rot: 0, opacity: 0.5, text: "Hi\nthere", font: "g:Roboto", size: 48, weight: 700,'
		. ' italic: true, align: "center", lineHeight: 1.25, spacing: 0, color: "#FFFFFF", bg: "", pad: 0.3, radius: 0.16, outline: null, shadow: null };'
		. ' var rect = { id: "r", type: "rect", x: 0, y: 0, w: 100, h: 50, rot: 360, opacity: 1, color: "#ff0000", fill: "soft", stroke: 2, radius: 80 };'
		. ' var pic = { id: "p", type: "image", src: "/files/a.jpg", fileId: 4, x: 5, y: 5, w: 20, h: 20, rot: 0, opacity: 1 };'
		. ' var oval = { id: "o", type: "ellipse", x: 5, y: 5, w: 20, h: 20, rot: 0, opacity: 1, color: "#00ff00", fill: "none", stroke: 0, mirror: true };'
		. ' var hid = { id: "h", type: "star", x: 0, y: 0, w: 9, h: 9, hidden: true };'
		. ' function view(layers, bg) { return { artboard: { width: 1920, height: 1080, background: bg }, filter: "none", adjust: {}, frame: null, layers: layers }; }'
		. ' function one(change) { return M.slideBoxes(view([Object.assign({}, text, change)], "#ffffff")) === null; }'
		. ' function oneShape(change) { return M.slideBoxes(view([Object.assign({}, rect, change)], "#ffffff")) === null; }'
		. ' var plain = M.slideBoxes(view([rect, text, pic, oval, hid], ""));'
		. ' var doc = { artboard: { width: 1920, height: 1080, background: "#000000" }, layers: [text], scenes: [{ id: "a", name: "A" }, { id: "b", name: "B", layers: [rect], background: "#123456" }], scene: "a" };'
		. ' console.log(JSON.stringify({ plain: plain, sceneB: M.slideBoxes(M.sceneView(doc, 1)),'
		. ' turned: one({ rot: 12 }), shadow: one({ shadow: { color: "#000000", blur: 0.1 } }), outline: one({ outline: { color: "#000000", width: 0.05 } }),'
		. ' bg: one({ bg: "#ffff00" }), moving: one({ anim: { in: { kind: "fade" } } }), groupKeys: one({ grp: ["g1"], gfx: { g1: { keys: [{ t: 0 }] } } }),'
		. ' groupFade: M.slideBoxes(view([Object.assign({}, text, { grp: ["g1"], gfx: { g1: { opacity: 0.5 } } })], "#ffffff")).items[0].opacity,'
		. ' system: M.slideBoxes(view([Object.assign({}, text, { font: "serif", weight: 400 })], "#ffffff")).items[0],'
		. ' empty: one({ text: "  " }), star: M.slideBoxes(view([{ id: "s", type: "star", x: 0, y: 0, w: 9, h: 9 }], "#ffffff")) === null,'
		. ' dashed: oneShape({ dash: "dashed" }), ink: oneShape({ ink: "#000000" }), erased: oneShape({ erase: [{ pts: [[0, 0]], r: 2 }] }),'
		. ' warped: oneShape({ warp: { kind: "arc", bend: 0.3 } }), solidDash: oneShape({ dash: "solid" }),'
		. ' gradientBoard: M.slideBoxes(view([rect], "linear-gradient(red, blue)")) === null, filtered: M.slideBoxes(Object.assign(view([rect], "#ffffff"), { filter: "mono" })) === null,'
		. ' none: M.slideBoxes(view([hid], "#ffffff")), picture: M.slideBoxes({ layers: [rect] }) }));'
	);

	if ($r === null) {
		pg_assert_true(true, 'no Node: the model is not run');
		return;
	}

	pg_assert_true(!isset($r['error']), 'the model runs' . (isset($r['error']) ? ': ' . $r['error'] : ''));
	pg_assert_same('#ffffff', $r['plain']['background'], 'a clear board is white, as the JPEG is');
	pg_assert_same(array('rect', 'text', 'picture', 'ellipse'), array_column($r['plain']['items'], 'kind'), 'the visible layers in order, a hidden one left out');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 100, 'h' => 50, 'opacity' => 1, 'kind' => 'rect', 'fill' => '#ff0000', 'fillAlpha' => 0.28, 'line' => '#ff0000', 'lineWidth' => 2, 'radius' => 25),
		$r['plain']['items'][0], 'a soft fill as its tint, the outline in its colour, the radius kept to the box');
	pg_assert_same(array('x' => 10, 'y' => 20, 'w' => 300, 'h' => 60, 'opacity' => 0.5, 'kind' => 'text', 'text' => "Hi\nthere", 'font' => 'Roboto', 'size' => 48, 'bold' => true,
		'italic' => true, 'align' => 'center', 'lineHeight' => 1.25, 'spacing' => 0, 'color' => '#ffffff'), $r['plain']['items'][1], 'a text by its family\'s name');
	pg_assert_same(array('x' => 5, 'y' => 5, 'w' => 20, 'h' => 20, 'opacity' => 1, 'kind' => 'picture', 'src' => '/files/a.jpg'), $r['plain']['items'][2], 'a picture by its address');
	pg_assert_same(array('', 0), array($r['plain']['items'][3]['fill'], $r['plain']['items'][3]['lineWidth']), 'an ellipse mirrored looks the same');
	pg_assert_same('#123456', $r['sceneB']['background'], 'a closed scene by its own background');
	pg_assert_same(array('Georgia', false), array($r['system']['font'], $r['system']['bold']), 'a system stack by one family, 400 not bold');
	pg_assert_same(0.25, $r['groupFade'], 'a group\'s opacity on its member\'s');

	foreach (array('turned', 'shadow', 'outline', 'bg', 'moving', 'groupKeys', 'empty', 'star', 'dashed', 'ink', 'erased', 'warped', 'gradientBoard', 'filtered') as $key) {
		pg_assert_true($r[$key], 'stays a picture: ' . $key);
	}

	pg_assert_false($r['solidDash'], 'a solid dash is no dash');
	pg_assert_same(null, $r['none'], 'nothing visible: a picture');
	pg_assert_same(null, $r['picture'], 'no board: a picture');
}

// The server takes a plain scene's boxes with their pictures on the disk;
// anything refused leaves the scene its picture.
function test_image_editor_pptx_slides_boxes_taken()
{
	$url = image_editor_pptx_jpeg_url(64, 36);

	if ($url === '') {
		return;
	}

	$stem = tempnam(sys_get_temp_dir(), 'pgiepptx');
	$board = array('width' => 64, 'height' => 36);
	$boxes = array('background' => '#ffffff', 'items' => array(
		array('kind' => 'text', 'x' => 2, 'y' => 2, 'w' => 40, 'h' => 10, 'text' => 'Title', 'font' => 'Arial', 'size' => 8, 'align' => 'left', 'color' => '#000000'),
		array('kind' => 'picture', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 10, 'data' => image_editor_pptx_jpeg_url(20, 10)),
	));
	$bad = $boxes;
	$bad['items'][1]['data'] = 'data:image/jpeg;base64,AAAA';
	$slides = pg_image_editor_take_slides(array(array('name' => 'Plain', 'data' => $url, 'boxes' => $boxes), array('name' => 'Bad', 'data' => $url, 'boxes' => $bad),
		array('name' => 'Rich', 'data' => $url)), $board, $stem);

	pg_assert_true(is_array($slides), 'taken');
	pg_assert_same('jpeg', $slides[0]['boxes']['items'][1]['ext'], 'a picture box on the disk');
	pg_assert_true(is_file($slides[0]['boxes']['items'][1]['file']), 'its file');
	pg_assert_false(isset($slides[0]['boxes']['items'][1]['data']), 'its data dropped');
	pg_assert_same(null, $slides[1]['boxes'], 'a picture that is no JPEG: the scene stays its picture');
	pg_assert_same(null, $slides[2]['boxes'], 'a scene without boxes is its picture');

	$path = $stem . '.pptx';

	pg_assert_true(pg_pptx_write_slides($path, 64, 36, $slides, 'Deck'), 'written');

	$file = $slides[0]['boxes']['items'][1]['file'];
	pg_image_editor_drop_slides($slides);
	pg_assert_false(is_file($file), 'the box pictures deleted with the slides');

	$read = pg_pptx_design_read($path);

	pg_assert_same(array(array('text', 'picture'), array('picture'), array('picture')), array_map(function ($slide) {
		return array_column($slide['elements'], 'type');
	}, $read['slides']), 'the plain scene as boxes, the others as pictures');

	@unlink($path);
	@unlink($stem);
}

// Runs $script with the model as M and the editor's core and canvas parts
// loaded, Editor their constructor; null without Node.
function image_editor_pptx_parts_node($script)
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';

	return image_editor_pptx_node('global.window = global; global.document = { activeElement: null, addEventListener: function () {} };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor.js') . '); require(' . json_encode($js . 'pg_image_editor_layers.js') . ');' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor_area.js') . '); require(' . json_encode($js . 'pg_image_editor_artboard.js') . ');' . "\n"
		. 'var Editor = window.PgImageEditor.parts.Editor;' . "\n" . $script);
}

// A save sends the pictures from this computer of every scene, not only the
// open one's: a closed scene's left as a data: address kept the canvas's
// document from being stored, so the saved .pptx no longer opened with its
// layers.
function test_image_editor_pptx_save_sends_every_scene_picture()
{
	$r = image_editor_pptx_parts_node(
		'var png = "data:image/png;base64,iVBORw0KGgo=";' . "\n"
		. 'var e = Object.create(Editor.prototype); e.opts = { save: { folderId: 3 } };' . "\n"
		. 'e.doc = { v: 1, artboard: { width: 100, height: 50, background: "#ffffff" }, layers: [{ id: "a", type: "image", src: png, x: 0, y: 0, w: 10, h: 10 }],' . "\n"
		. ' scene: "s1", scenes: [{ id: "s1", name: "" }, { id: "s2", name: "", layers: [{ id: "b", type: "image", src: png, x: 0, y: 0, w: 10, h: 10, fileName: "b.png" },' . "\n"
		. ' { id: "c", type: "image", src: "/kept.png", fileId: 4, x: 0, y: 0, w: 10, h: 10 }] }] };' . "\n"
		. 'var out = {};' . "\n"
		. '["new", "replace"].forEach(function (mode) { var body = {}; Editor.saveHooks.forEach(function (h) { try { h.call(e, body, mode); } catch (err) {} });' . "\n"
		. ' out[mode] = (body.pictures || []).map(function (p) { return p.id + ":" + p.name; }); });' . "\n"
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('a:', 'b:b.png'), $r['new'], 'a new canvas sends the open and the closed scene\'s pictures');
	pg_assert_same(array('a:', 'b:b.png'), $r['replace'], 'a save over the file too');
}

// The File Manager's New image and New presentation say a save by the
// file's own kind: a presentation saved as Name.pptx is the name typed, not
// a warning that it was stored under another name.
function test_image_editor_pptx_new_file_saved_notice()
{
	$folders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_false(strpos($folders, "response.name !== name + '.png'") !== false, 'no .png expected of a presentation');
	pg_assert_contains("var made = name + '.' + ((response.kind === 'pptx') ? 'pptx' : 'png');", $folders, 'the name typed with the kind saved');
	pg_assert_contains("if (response.name && (notice || (response.name !== made))) {", $folders, 'warned only when stored under another name');
}

// "Save as a video…" opens Save animation on MP4 once the browser has said
// it makes one: the dialog's first draw comes before the video formats are
// known and fell back to GIF for good.
function test_image_editor_pptx_video_row_format()
{
	$r = image_editor_pptx_node(
		'var set = M.animDefaults({}, "mp4", false), first = M.animShown(set, ["gif", "apng", "pdf"], set),' . "\n"
		. ' then = M.animShown(first.set, ["gif", "apng", "mp4", "webm", "pdf"], first.want),' . "\n"
		. ' none = M.animShown(first.set, ["gif", "apng", "pdf"], null), own = M.animShown(M.animSwitch(set, "webm"), ["gif", "webm"], null);' . "\n"
		. 'console.log(JSON.stringify({ first: [first.set.format, first.want && first.want.format], then: [then.set.format, then.want, then.set.edge, then.set.fps],' . "\n"
		. ' none: [none.set.format, none.want], own: own.set.format }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('gif', 'mp4'), $r['first'], 'GIF while the video formats are not known, MP4 still asked for');
	pg_assert_same(array('mp4', null, 1280, 30), $r['then'], 'MP4 at its own size and rate once known');
	pg_assert_same(array('gif', null), $r['none'], 'nothing asked: GIF');
	pg_assert_same('webm', $r['own'], 'a format the browser makes stays');
}
