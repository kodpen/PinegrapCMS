<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the weight of the photos put on the Artifact Canvas: a phone's
 * JPEG made smaller stays a JPEG (readPicture() of
 * assets/js/pg_image_editor_layers.js), and a save the server refuses as too
 * large says so (request() of assets/js/pg_image_editor.js). Run under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the editor's core and layers part loaded (Editor) and
// answers its JSON; null without Node.
function image_editor_photo_weight_node($script)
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

	$js = PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor';
	$head = 'global.window = global; global.navigator = { platform: "Linux" };' . "\n"
		. 'global.document = { activeElement: null, addEventListener: function () {}, createTextNode: function () { return {}; }, createElement: function () {'
		. ' return { style: {}, setAttribute: function () {}, appendChild: function () {}, addEventListener: function () {},'
		. ' getContext: function () { return { drawImage: function () {} }; },'
		. ' toDataURL: function (type, q) { return "data:" + type + ";base64,small" + this.width + "x" + this.height; } }; } };' . "\n"
		. 'window.PgImageEditorModel = require(' . json_encode($js . '_model.js') . ');' . "\n"
		. 'require(' . json_encode($js . '.js') . '); require(' . json_encode($js . '_layers.js') . ');' . "\n"
		. 'var Editor = window.PgImageEditor.parts.Editor;' . "\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwt') . '.js';
	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A photo from a phone is larger than the canvas keeps and is drawn smaller.
// As a PNG it grew to several times the file it came from, and a board of
// eight photos was past what a server takes.
function test_image_editor_photo_stays_jpeg()
{
	$r = image_editor_photo_weight_node(
		'var file, size;' . "\n"
		. 'global.FileReader = function () {}; FileReader.prototype.readAsDataURL = function (f) { this.result = "data:" + f + ";base64,raw"; this.onload(); };' . "\n"
		. 'global.Image = function () {}; Object.defineProperty(Image.prototype, "src", { set: function () { this.naturalWidth = size[0]; this.naturalHeight = size[1]; this.onload(); } });' . "\n"
		. 'var read = function (type, w, h) { size = [w, h]; return Editor.prototype.readPicture(type); };' . "\n"
		. 'Promise.all([read("image/jpeg", 4000, 3000), read("image/jpeg", 1200, 900), read("image/png", 4000, 3000), read("image/webp", 800, 600)])'
		. '.then(function (l) { console.log(JSON.stringify(l.map(function (p) { return [p.src, p.w, p.h]; }))); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		array('data:image/jpeg;base64,small2000x1500', 4000, 3000),
		array('data:image/jpeg;base64,raw', 1200, 900),
		array('data:image/png;base64,small2000x1500', 4000, 3000),
		array('data:image/png;base64,small800x600', 800, 600),
	), $r, 'a JPEG stays one, a PNG keeps its transparency, another type becomes a PNG');
}

// A save the web server or PHP turns away for its size has no JSON answer:
// the person read only that the image could not be saved.
function test_image_editor_too_large_is_said()
{
	$r = image_editor_photo_weight_node(
		'window.PG_IMAGE_EDITOR = { api: "/api", token: "t", strings: {} };' . "\n"
		. 'var e = Object.create(Editor.prototype), answer; global.fetch = function () { return Promise.resolve(answer); };' . "\n"
		. 'var ask = function (status, json) { answer = { status: status, json: function () { return json ? Promise.resolve(json) : Promise.reject(new Error("html")); } }; return e.request({}, "/x"); };' . "\n"
		. 'ask(413, null).then(function (a) { return ask(500, null).then(function (b) { return ask(413, { status: "error", message: "own" }).then(function (c) { console.log(JSON.stringify([a, b, c])); }); }); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(
		array('status' => 'error', 'message' => 'saveTooLarge'),
		null,
		array('status' => 'error', 'message' => 'own'),
	), $r, 'too large is told, no answer stays no answer, an answer of its own is kept');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');
	$strings = pg_image_editor_strings();
	pg_assert_true(!empty($strings['saveTooLarge']), 'the sentence is there');
}
