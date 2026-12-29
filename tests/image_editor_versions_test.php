<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's versions: which saves the retention keeps
 * (the original plus the last 10), the stored file names, which documents a
 * version row may hold, which version a document was drawn on, and the
 * drawer's model section run under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Rows of versions 1..$count of one file, oldest first.
function image_editor_versions_rows($count)
{
	$rows = array();

	for ($n = 1; $n <= $count; $n++) {
		$rows[] = array('version_id' => 100 + $n, 'version_no' => $n, 'base_no' => 1);
	}

	return $rows;
}

// The original and the last 10 saves stay; the rest go, oldest first.
function test_image_editor_versions_retention_keeps_the_original_and_ten()
{
	pg_assert_same(array(), pg_file_versions_pruned(image_editor_versions_rows(11)), 'eleven rows: nothing goes');
	pg_assert_same(array(102), pg_file_versions_pruned(image_editor_versions_rows(12)), 'twelve rows: version 2 goes');
	pg_assert_same(array(102, 103, 104), pg_file_versions_pruned(image_editor_versions_rows(14)), 'fourteen rows: versions 2-4 go');
	pg_assert_same(array(), pg_file_versions_pruned(array()), 'no rows');

	// The file changed outside the editor: version 3 is a base row, the saves
	// after it are drawn on it and keep it past the newest ten.
	$rows = image_editor_versions_rows(16);
	$rows[2]['base_no'] = 3;

	for ($i = 3; $i < 16; $i++) {
		$rows[$i]['base_no'] = 3;
	}

	pg_assert_same(array(102, 104, 105, 106), pg_file_versions_pruned($rows), 'the base the kept saves need stays');

	$rows[15]['base_no'] = 0;
	pg_assert_same(array(102, 104, 105, 106), pg_file_versions_pruned($rows), 'an unknown base keeps nothing more');
}

// A request decoded once as objects reads as json_decode($body, true) would;
// the overlay string is the same.
function test_image_editor_versions_request_arrays()
{
	$body = '{"action":"save","doc":{"v":1,"adjust":{},"layers":[{"id":"a","pts":[1,2]}]},"overlay":"data:image/png;base64,AAAA"}';

	pg_assert_same(json_decode($body, true), pg_image_editor_arrays(json_decode($body)), 'arrays as the assoc decode');
	pg_assert_same('7', pg_image_editor_arrays('7'), 'a scalar as it is');
}

// A version's file name: file, version, a digest and the format; anything
// else gives no name.
function test_image_editor_versions_stored_name()
{
	pg_assert_same('7-3-0123456789abcdef.jpg', pg_file_versions_stored_name(7, 3, 'JPG', '0123456789abcdef0123'), 'file, version, digest, format');
	pg_assert_same('', pg_file_versions_stored_name(0, 3, 'jpg', '0123456789abcdef'), 'no file');
	pg_assert_same('', pg_file_versions_stored_name(7, 0, 'jpg', '0123456789abcdef'), 'no version');
	pg_assert_same('', pg_file_versions_stored_name(7, 1, '../x', '0123456789abcdef'), 'a path is no format');
	pg_assert_same('', pg_file_versions_stored_name(7, 1, 'png', 'not hex'), 'a digest is hex');
}

// A document is kept up to 1 MB and without a picture inside it.
function test_image_editor_versions_doc_storable()
{
	pg_assert_true(pg_file_versions_doc_storable('{"v":1,"layers":[{"type":"text","text":"data: 5"}]}'), 'the word data: in a text is no picture');
	pg_assert_false(pg_file_versions_doc_storable('{"v":1,"layers":[{"type":"image","src":"data:image/png;base64,iVBOR"}]}'), 'a pasted picture is not kept');
	pg_assert_false(pg_file_versions_doc_storable('{"v":1,"t":"' . str_repeat('a', 1048576) . '"}'), 'over 1 MB is not kept');
	pg_assert_false(pg_file_versions_doc_storable(''), 'empty');
}

// The kept document carries its base and keeps {} an object.
function test_image_editor_versions_doc_json_keeps_objects_and_base()
{
	$doc = json_decode('{"v":1,"source":{"fileId":4,"width":30,"height":20},"geometry":{"rot":0},"adjust":{},"layers":[]}');
	$json = pg_file_versions_doc_json($doc, 1);

	pg_assert_contains('"adjust":{}', $json, 'an empty object stays one');
	pg_assert_contains('"base":1', $json, 'the base is kept');
	pg_assert_false(isset($doc->source->base), 'the request\'s document is left as it was');
	pg_assert_same('', pg_file_versions_doc_json(array('v' => 1, 'source' => array()), 1), 'an array is refused: it would lose {}');
	pg_assert_same('', pg_file_versions_doc_json(json_decode('{"v":1,"source":{"fileId":4},"layers":[{"src":"data:image/png;base64,AAAA"}]}'), 1), 'a picture inside: not kept');

	pg_assert_same(3, pg_file_versions_base_no(array('version_no' => 3, 'doc_json' => '')), 'a base row is its own base');
	pg_assert_same(1, pg_file_versions_base_no(array('version_no' => 5, 'doc_json' => $json)), 'a save row names its base');
	pg_assert_same(0, pg_file_versions_base_no(array('version_no' => 5, 'doc_json' => '{"v":1}')), 'unknown base');
}

// Every label of the drawer is translated.
function test_image_editor_versions_labels()
{
	$strings = pg_image_editor_strings_versions();

	foreach (array('versions', 'versionN', 'versionRestore', 'versionPreview', 'versionDelete', 'versionYou', 'versionLatest', 'versionOriginal', 'versionSaved', 'versionRestored', 'versionRedacted') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), 'label ' . $key);
	}
}

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_versions_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgievers');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The model's versions section: labels, kinds and the document an open
// brings back.
function test_image_editor_versions_model()
{
	$node = image_editor_versions_node('console.log(JSON.stringify({'
		. ' text: M.versionText("Version {n}", 4),'
		. ' kinds: ["original", "restored", "redacted", "saved", "other"].map(M.versionKindKey),'
		. ' line: [M.versionLine({ when: "09:41", user: "" }, "You"), M.versionLine({ when: "09:41", user: "ayse" }, "You")],'
		. ' doc: M.versionOpenDoc({ v: 1, source: { fileId: 9, width: 30, height: 20, base: 1 }, geometry: { rot: 90 }, adjust: [], layers: [{ id: "a" }] }, 4),'
		. ' bad: [M.versionOpenDoc(null, 4), M.versionOpenDoc({ v: 2, source: {}, geometry: {} }, 4), M.versionOpenDoc({ v: 1, source: {}, geometry: {}, artboard: { width: 9 } }, 4)]'
		. '}));');

	if ($node === null) {
		return;
	}

	pg_assert_false(isset($node['error']), isset($node['error']) ? $node['error'] : 'node ran');
	pg_assert_same('Version 4', $node['text'], 'the number in the label');
	pg_assert_same(array('versionOriginal', 'versionRestored', 'versionRedacted', 'versionSaved', 'versionSaved'), $node['kinds'], 'kinds to labels');
	pg_assert_same(array('09:41 · You', '09:41 · ayse'), $node['line'], 'when and who');
	pg_assert_same(4, $node['doc']['source']['fileId'], 'the file opened');
	pg_assert_false(isset($node['doc']['source']['base']), 'the base is the request\'s');
	pg_assert_same(array(), $node['doc']['adjust'], 'adjust is an object');
	pg_assert_same(90, $node['doc']['geometry']['rot'], 'the geometry stays');
	pg_assert_same(array(null, null, null), $node['bad'], 'no picture document, no document');
}

// A write made against a version lands only on it: a version that came in
// meanwhile (a person's save while an agent's edit was made) stops it.
function test_image_editor_versions_next_no_after()
{
	pg_assert_same(1, pg_file_versions_next_no(0), 'the first version');
	pg_assert_same(6, pg_file_versions_next_no(5), 'any write goes over the newest');
	pg_assert_same(6, pg_file_versions_next_no(5, 5), 'made against the newest');
	pg_assert_same(0, pg_file_versions_next_no(6, 5), 'a save came in meanwhile');
	pg_assert_same(0, pg_file_versions_next_no(0, 5), 'the versions are gone');
}

// A canvas's Save over its file is refused only when it names a version
// (after) and another one is newest; an editor that sends none goes on.
function test_image_editor_versions_canvas_stale()
{
	pg_assert_false(pg_image_editor_canvas_stale(0, 7), 'no version sent: saved as before');
	pg_assert_false(pg_image_editor_canvas_stale(7, 7), 'made against the newest');
	pg_assert_true(pg_image_editor_canvas_stale(7, 8), 'an agent\'s edit came in since');
	pg_assert_true(pg_image_editor_canvas_stale(8, 7), 'a version the file no longer has');
	pg_assert_false(pg_image_editor_canvas_stale(7, 0), 'no versions: nothing to write over');
}

// The answer the editor gets: 409, nothing written, the newest version with
// who saved it and when; the asker's own save from another window is "mine".
function test_image_editor_versions_canvas_conflict_answer()
{
	$row = array('version_no' => 9, 'user_id' => 4, 'created_at' => 1700000000);

	list($payload, $status) = pg_image_editor_canvas_conflict($row, 2, 'ayse', '17 Dec 09:41');

	pg_assert_same(409, $status, 'HTTP conflict');
	pg_assert_same('conflict', $payload['status'], 'not success: the editor writes nothing over');
	pg_assert_same(array('no' => 9, 'by' => 'ayse', 'mine' => false, 'when' => '17 Dec 09:41'), $payload['newest'], 'the newer version');
	pg_assert_true($payload['message'] !== '', 'a sentence for an editor without the question');

	list($payload) = pg_image_editor_canvas_conflict($row, 4, 'ayse', 'now');
	pg_assert_same(array('no' => 9, 'by' => '', 'mine' => true, 'when' => 'now'), $payload['newest'], 'saved by the asker');

	list($payload) = pg_image_editor_canvas_conflict(array('version_no' => 3, 'user_id' => 0, 'created_at' => 0), 4, '', 'now');
	pg_assert_same(array('no' => 3, 'by' => '', 'mine' => false, 'when' => 'now'), $payload['newest'], 'nobody named on the row');
}

// The editor carries the version it opened, sends it with a canvas's
// replace only, adopts what a save over the file answers, and asks on a
// conflict with the three buttons, the filled one first.
function test_image_editor_versions_canvas_conflict_editor()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_versions.js');

	pg_assert_true(strpos($core, 'self.fileVersion = Number(r.version) || 0;') !== false, 'the open answer\'s version is kept');
	pg_assert_true(strpos($core, "(r.status === 'conflict') && !to && r.newest && this.saveConflict") !== false, 'a conflict is asked, not shown as an error');
	pg_assert_true(strpos($part, "if ((mode === 'replace') && this.doc.artboard && this.fileVersion) {\n            body.after = this.fileVersion;") !== false, 'after only with a canvas\'s replace');
	pg_assert_true(strpos($part, "if (((mode === 'replace') || (mode === 'new')) && (file.version !== undefined)) {") !== false, 'a copy keeps the open file\'s version');
	pg_assert_true(strpos($part, "[save, open, cancel]") !== false, 'three buttons, the filled one first');
	pg_assert_true(preg_match("/var save = el\\('button', \\{ type: 'button', class: 'pgie-btn pgie-primary', text: t\\('conflictSave'\\)/", $part) === 1, 'Save mine as the newest is the filled one');

	$labels = pg_image_editor_strings_versions();

	foreach (array('conflictTitle', 'conflictBy', 'conflictMine', 'conflictWhen', 'conflictKeep', 'conflictSave', 'conflictOpen', 'conflictOpenAsk', 'conflictDiscard') as $key) {
		pg_assert_true(isset($labels[$key]) && ($labels[$key] !== ''), $key . ' has its words');
	}
}

// A restore of an animation's version writes an animation row again, so the
// file still opens, reads its words and gets its language copies as the
// animation; the row says which version it restores, for the drawer's kind.
// A still picture, canvas or photo restores as a 'restore' row, unchanged.
function test_image_editor_versions_restore_animation()
{
	$doc = '{"v":1,"layers":[],"animation":{"source":7,"base":2,"format":"gif","save":{"edge":800,"fps":15}}}';
	$row = array('version_no' => 4, 'source' => 'animation', 'doc_json' => $doc);
	$restore = pg_file_versions_restore_row($row);

	pg_assert_same('animation', $restore['source'], 'still the animation action\'s source');
	pg_assert_same('gif', $restore['format'], 'the format, so a video is kept without a size');
	pg_assert_same(array('source' => 7, 'base' => 2, 'format' => 'gif'), pg_image_editor_animation_of($restore['doc_json']), 'the same animation member');
	$kept = json_decode($restore['doc_json'], true);
	pg_assert_same(4, $kept['animation']['restored'], 'the version it restores');
	pg_assert_same(array('edge' => 800, 'fps' => 15), $kept['animation']['save'], 'the save choices stay');
	pg_assert_same('restored', pg_file_versions_kind(array('version_no' => 6, 'source' => 'animation', 'redacted' => 0, 'doc_json' => $restore['doc_json'])), 'the drawer reads it restored');
	pg_assert_same('saved', pg_file_versions_kind(array('version_no' => 4, 'source' => 'animation', 'redacted' => 0, 'doc_json' => $doc)), 'a Save to Files row reads saved');

	$video = pg_file_versions_restore_row(array('version_no' => 2, 'source' => 'animation', 'doc_json' => '{"animation":{"source":0,"base":0,"format":"mp4"},"source":{}}'));
	pg_assert_same('mp4', $video['format'], 'a video');
	pg_assert_true(strpos($video['doc_json'], '"source":{}') !== false, 'an empty object stays one');

	// The member alone proves nothing: a still save's document is the browser's.
	$still = '{"v":1,"source":{"base":1},"animation":{"source":7,"base":2,"format":"gif"}}';
	pg_assert_same(array('source' => 'restore', 'doc_json' => $still, 'format' => ''), pg_file_versions_restore_row(array('version_no' => 3, 'source' => 'save', 'doc_json' => $still)), 'a still save');
	pg_assert_same(array('source' => 'restore', 'doc_json' => '', 'format' => ''), pg_file_versions_restore_row(array('version_no' => 1, 'source' => 'new', 'doc_json' => '')), 'a base row');
	pg_assert_same(array('source' => 'restore', 'doc_json' => '{"v":1}', 'format' => ''), pg_file_versions_restore_row(array('version_no' => 2, 'source' => 'animation', 'doc_json' => '{"v":1}')), 'an animation row without its member');

	pg_assert_same('original', pg_file_versions_kind(array('version_no' => 1, 'source' => 'animation', 'redacted' => 0, 'doc_json' => $doc)), 'version 1');
	pg_assert_same('restored', pg_file_versions_kind(array('version_no' => 3, 'source' => 'restore', 'redacted' => 1, 'doc_json' => '')), 'a still restore');
	pg_assert_same('redacted', pg_file_versions_kind(array('version_no' => 3, 'source' => 'redact', 'redacted' => 1, 'doc_json' => '')), 'a redaction');
	pg_assert_same('saved', pg_file_versions_kind(array('version_no' => 3, 'source' => 'save', 'redacted' => 0, 'doc_json' => '{"animation":{"restored":2}}')), 'a still save naming restored');
}

// Runs $script on the core and the versions part with a bare editor from
// fake(answers): request() answers each call from answers (by action) and
// keeps it in e.sent; the drawing calls do nothing. Null without Node.
function image_editor_versions_editor_node($script)
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';

	return image_editor_versions_node('global.window = global; global.document = { activeElement: null, addEventListener: function () {} }; global.navigator = { platform: "Linux" };' . "\n"
		. 'window.PgImageEditorModel = M;' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor.js') . '); require(' . json_encode($js . 'pg_image_editor_versions.js') . ');' . "\n"
		. 'var X = window.PgImageEditor.parts, Editor = X.Editor, none = function () {};' . "\n"
		. 'X.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'function fake(answers) {' . "\n"
		. ' var e = Object.create(Editor.prototype); e.opts = { fileId: 7 }; e.saveMode = "replace"; e.tools = { list: ["select"] };' . "\n"
		. ' Editor.inits.forEach(function (fn) { try { fn.call(e); } catch (err) {} });' . "\n"
		. ' e.sent = []; e.reopened = []; e.render = e.renderPanel = e.showMessage = e.setSaving = e.loadVersions = none;' . "\n"
		. ' e.request = function (b) { this.sent.push(b.action); return Promise.resolve(answers[b.action]); };' . "\n"
		. ' e.reopen = function (r) { this.reopened.push(r); };' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n"
		. $script);
}

// A canvas's version restored opens as the canvas, its layers editable: the
// restore answer names no canvas (its document has no base row), so the
// editor reads the file as opening does and reopens from that answer. Before,
// the restored canvas opened as a flat picture and its next Save wrote a
// photo over the canvas file.
function test_image_editor_versions_restore_canvas_reopens_as_canvas()
{
	$r = image_editor_versions_editor_node(
		'var doc = { v: 1, source: null, artboard: { width: 800, height: 600 }, geometry: {}, layers: [{ id: "t", type: "text" }] };' . "\n"
		. 'var e = fake({ restore: { status: "success", no: 3, file: { id: 7, name: "Card.png", url: "/Card.png" }, url: "/Card.png", versions: 5, doc: null, base: 0, version: 5 },'
		. ' open: { status: "success", file: { id: 7, name: "Card.png", url: "/Card.png?v=2" }, versions: 5, doc: doc, base: 0, version: 5, canvas: true, template: false } });' . "\n"
		. 'var p = fake({ restore: { status: "success", no: 2, file: { id: 7, name: "P.jpg", url: "/P.jpg" }, url: "/P.jpg", versions: 4, doc: null, base: 0, version: 4 }, open: null });' . "\n"
		. 'e.restoreVersion({ id: 33, no: 3 }); p.restoreVersion({ id: 22, no: 2 });' . "\n"
		. 'setTimeout(function () { console.log(JSON.stringify({ sent: e.sent, canvas: e.reopened.map(function (o) { return [!!o.canvas, o.doc ? o.doc.layers.length : 0, o.url, o.version]; }),'
		. ' file: e.restoredFile.name, failed: p.reopened.map(function (o) { return o.url; }), kept: p.restoredFile.name })); }, 50);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('restore', 'open'), $r['sent'], 'the file is read again after the restore');
	pg_assert_same(array(array(true, 1, '/Card.png?v=2', 5)), $r['canvas'], 'reopened once, as the canvas with its layers');
	pg_assert_same('Card.png', $r['file'], 'Close still hands over the restored file');
	pg_assert_same(array('/P.jpg'), $r['failed'], 'an open that answers nothing reopens from the restore answer');
	pg_assert_same('P.jpg', $r['kept'], 'and still hands over the restored file');
}

// The drawer offers no Delete on the version the open document is drawn on
// (versionBase): every Save, and Save as a copy, renders from that row, and
// the server refuses a base that is gone, so the work could no longer be
// saved. The others keep the server's word.
function test_image_editor_versions_no_delete_of_the_open_base()
{
	$r = image_editor_versions_editor_node(
		'var e = fake({}); e.versionBase = 12;' . "\n"
		. 'console.log(JSON.stringify([e.mayDeleteVersion({ id: 12, "delete": true }), e.mayDeleteVersion({ id: 13, "delete": true }), e.mayDeleteVersion({ id: 14, "delete": false }),'
		. ' (function () { e.versionBase = 0; return e.mayDeleteVersion({ id: 12, "delete": true }); }())]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(false, true, false, true), $r, 'not the base the document is drawn on; the rest as the server says');
}

// Restoring a version adds a row, so the newest version is what the file
// holds; only the version the file already holds adds none. The newest
// version restored after the file was changed outside the editor added none:
// the outside picture stayed the newest row and the file opened flat.
function test_image_editor_versions_restore_adds_a_row()
{
	$older = array('version_id' => '11');
	$newest = array('version_id' => '12');

	pg_assert_true(pg_file_versions_restore_adds($older, $newest, false), 'an older version');
	pg_assert_true(pg_file_versions_restore_adds($older, $newest, true), 'an older version, the file changed outside');
	pg_assert_same(false, pg_file_versions_restore_adds($newest, $newest, false), 'the version the file holds');
	pg_assert_true(pg_file_versions_restore_adds($newest, $newest, true), 'the newest version, the file changed outside');
}

// A presentation the canvas saved is no picture, and its versions are listed
// and restored all the same: the question at a save's conflict promises it.
function test_image_editor_versions_of_a_presentation()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$source = '
define("FILE_DIRECTORY_PATH", "/tmp"); define("PATH", "/");
$file = tempnam(sys_get_temp_dir(), "pgver"); file_put_contents($file, "slides");
$added = array();
function lang($text) { return $text; }
function check_edit_access($folder) { return true; }
function pg_folder_binned($folder) { return false; }
function pg_files_include_erp_document($ids) { return false; }
function pg_file_refused($id, $user) { return false; }
function pg_file_local_copy($id) { return $GLOBALS["file"]; }
function db_value($sql) { return "Talk.pptx"; }
function db_item($sql) { return array("id" => 7, "name" => "Talk.pptx", "folder" => 1, "type" => "pptx", "design" => 0); }
function get_absolute_time($time) { return "today"; }
function convert_bytes_to_string($size) { return $size . " B"; }
function pg_image_editor_refusal($message, $status = 200) { return array(array("status" => "error", "message" => $message), $status); }
function pg_image_editor_file($id, $user) { return array("refusal" => pg_image_editor_refusal("no picture")); }
function pg_image_editor_animation_source() { return "animation"; }
function pg_image_editor_animation_copied($format) { return false; }
function pg_image_editor_put($path, $data) { return true; }
function pg_image_editor_record($mode, $name, $folder, $type, $row, $user) { return array(array("status" => "success", "url" => "/Talk.pptx")); }
function pg_picture_tr_saved() {}
function pg_picture_tr_row_doc($row) { return null; }
function pg_file_versions_ready() { return true; }
function pg_file_versions_rows($id) { return array(pg_file_versions_row($id, 1), pg_file_versions_row($id, 2)); }
function pg_file_versions_row($id, $version) { return array("version_id" => $version, "version_no" => $version, "doc_json" => "{}", "format" => "pptx", "width" => 0, "height" => 0, "size" => 6, "redacted" => 0, "user_id" => 1, "source" => "save", "created_at" => 1); }
function pg_file_versions_newest($id) { return pg_file_versions_row($id, 2); }
function pg_file_versions_newest_no($id) { return 3; }
function pg_file_versions_path($row) { return $GLOBALS["file"]; }
function pg_file_versions_matches_file($row, $path) { return true; }
function pg_file_versions_with_base_no($rows) { return $rows; }
function pg_file_versions_bases($rows) { return array(); }
function pg_file_versions_is_base($row, $bases) { return false; }
function pg_file_versions_prune($id) {}
function pg_file_versions_open_state($id, $path) { return array("count" => 3, "doc" => null, "base" => 0); }
function pg_file_versions_add($id, $path, $doc, $source, $user, $redacted = false, $format = "") { $GLOBALS["added"][] = array($source, $format); return array(); }
';

	foreach (array('pg_image_editor_canvas_kind_of', 'pg_image_editor_canvas_file', 'pg_file_versions_kind', 'pg_file_versions_entry', 'pg_file_versions_restore_row', 'pg_file_versions_restore_adds',
		'pg_image_editor_action_versions', 'pg_image_editor_action_restore') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	$out = pg_test_php_run($source . '
$user = array("id" => 1, "role" => 0);
$list = pg_image_editor_action_versions(array("file_id" => 7), $user)[0];
$back = pg_image_editor_action_restore(array("file_id" => 7, "version_id" => 1), $user)[0];
unlink($file);
echo json_encode(array($list["message"] ?? "", array_column($list["versions"] ?? array(), "no"), array_column($list["versions"] ?? array(), "preview"), $back["status"], $added));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('', array(2, 1), array(false, false), 'success', array(array('restore', 'pptx'))), $out);
}
