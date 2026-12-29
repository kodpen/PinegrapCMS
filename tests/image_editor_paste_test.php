<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a paste on the Artifact Canvas (Ctrl+V): what each clipboard file
 * becomes through Import (M.importKind(), M.pasteChoice() of
 * assets/js/pg_image_editor_model.js, run under Node), the paste handed to
 * importFile() as a drop is, and the Select tool's hint naming it.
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
function image_editor_paste_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiepaste');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Each file's kind by its type, by its name where the type is missing or
// generic; a type Import refuses is ''.
function test_image_editor_paste_kinds()
{
	$r = image_editor_paste_node(
		'var k = function (type, name) { return M.importKind({ type: type, name: name }); };' . "\n"
		. 'console.log(JSON.stringify({'
		. ' png: k("image/png", "image.png"), shot: k("image/png", ""), svg: k("image/svg+xml", "a.svg"), svgName: k("", "logo.SVG"),'
		. ' mp4: k("video/mp4", "Screen Recording.mp4"), webm: k("video/webm", "r.webm"), m4v: k("video/x-m4v", "a.m4v"),'
		. ' octet: k("application/octet-stream", "clip.webm"), mov: k("video/quicktime", "a.mov"),'
		. ' mp3: k("audio/mpeg", "a.mp3"), wavName: k("", "b.wav"),'
		. ' pdf: k("application/pdf", "a.pdf"), none: k("", ""), empty: M.importKind(null)'
		. ' }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('picture', $r['png'], 'a picture file');
	pg_assert_same('picture', $r['shot'], 'a screenshot without a name');
	pg_assert_same('svg', $r['svg'], 'an SVG by its type');
	pg_assert_same('svg', $r['svgName'], 'an SVG by its name');
	pg_assert_same('video', $r['mp4'], 'an MP4 screen recording');
	pg_assert_same('video', $r['webm'], 'a WebM recording');
	pg_assert_same('video', $r['m4v'], 'an M4V');
	pg_assert_same('video', $r['octet'], 'a generic type falls back to the name');
	pg_assert_same('', $r['mov'], 'a QuickTime file is refused, as Import refuses it');
	pg_assert_same('sound', $r['mp3'], 'a sound by its type');
	pg_assert_same('sound', $r['wavName'], 'a sound by its name');
	pg_assert_same('', $r['pdf'], 'a PDF is refused');
	pg_assert_same('', $r['none'], 'no type and no name');
	pg_assert_same('', $r['empty'], 'no file');
}

// Files go to Import in the clipboard's order, refused ones kept for the
// notice; without files the copied layers, else nothing (a text, a file's
// path among them, is never fetched).
function test_image_editor_paste_choice()
{
	$r = image_editor_paste_node(
		'var files = [{ type: "video/mp4", name: "rec.mp4" }, null, { type: "image/png", name: "image.png" }, { type: "application/zip", name: "a.zip" }];' . "\n"
		. 'console.log(JSON.stringify({ files: M.pasteChoice(files, true), layers: M.pasteChoice([], true), none: M.pasteChoice(null, false) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same('files', $r['files']['action'], 'files come before copied layers');
	pg_assert_same(array('video', 'picture', ''), array_column($r['files']['files'], 'kind'), 'in the clipboard\'s order, a missing file skipped');
	pg_assert_same(array('rec.mp4', 'image.png', 'a.zip'), array_column($r['files']['files'], 'name'), 'names kept for the notice');
	pg_assert_same(array('action' => 'layers', 'files' => array()), $r['layers'], 'copied layers without files');
	pg_assert_same(array('action' => '', 'files' => array()), $r['none'], 'a text-only clipboard pastes nothing on the canvas');
}

// The paste goes through importFile() as a drop does, says a refusal, and
// leaves a text field's paste to the field.
function test_image_editor_paste_handler()
{
	$layers = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_layers.js');
	$start = strpos($layers, 'Editor.prototype.onPaste = function');
	$body = substr($layers, $start, strpos($layers, 'Editor.prototype.toSelect') - $start);

	pg_assert_contains('M.pasteChoice(', $body, 'the pure choice decides');
	pg_assert_contains('this.dropFiles(files, null)', $body, 'each file goes through Import as a dropped one');
	pg_assert_contains('isContentEditable', $body, 'an edited text keeps its paste');
	pg_assert_false(strpos($body, 'addPicture(') !== false, 'no pictures-only path left');

	$artboard = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js');
	$start = strpos($artboard, 'Editor.prototype.importFile = function');
	$body = substr($artboard, $start, strpos($artboard, 'Editor.prototype.importSvgRequest') - $start);

	pg_assert_contains('M.importKind(', $body, 'Import reads the same kind');
	pg_assert_contains('soundImport', $body, 'a sound file becomes a sound');
	pg_assert_contains("importSays(f, 'importRefused')", $body, 'a refused file is said');
	pg_assert_contains('Promise.resolve(this.addPicture(f))', $body, 'a picture that cannot be opened is said, a frame or slot taking it too');
}

// The Select tool's hint names the drop and the paste of a picture, a
// video or a sound; the refusal names what Import takes.
function test_image_editor_paste_words()
{
	$layers = pg_image_editor_strings_layers();
	$board = pg_image_editor_strings_artboard();

	pg_assert_contains('Drop a picture, a video or a sound here, or paste it with Ctrl+V, to add it as a layer.', $layers['hintSelect'], 'the hint names the drop and the paste');
	pg_assert_false(strpos($layers['hintSelect'], 'Ctrl+V pastes a picture') !== false, 'not the paste alone');
	pg_assert_contains('{name}', $board['importRefused'], 'the refusal names the file');
	pg_assert_contains('MP4', $board['importRefused'], 'and what Import takes');
}

// The status line cuts a long hint, so the tool's hint is its title too.
function test_image_editor_paste_hint_title()
{
	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');

	pg_assert_contains('this.hint.title = this.hint.textContent;', $core, 'the full hint on hover');
}
