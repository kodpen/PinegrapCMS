<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a presentation's save in the Artifact Canvas: the kind chosen by
 * the open option and the scene count, the server's kind and names, a
 * replace refused across kinds, the slides taken from the browser and
 * written as a .pptx read back, the Save arrow's rows in their order, the
 * notice for a .png canvas that gained a scene, the open path.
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
