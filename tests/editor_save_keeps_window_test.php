<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Save in the Word, Excel and image editors only saves (#12607): the window
 * stays open, the unsaved mark clears and a line says it was saved; Close
 * closes it. The Artifact Canvas (assets/js/pg_image_editor.js and
 * pg_image_editor_versions.js, run under Node on an editor without a page),
 * the File Manager's file window (view_folders.php) and a channel's Preview
 * (assets/js/workspace.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M, the editor's prototype as Editor and a
// bare editor from fake() whose page calls only note what they were asked
// (calls: finish, onSave, messages, states); answers its JSON, null without
// Node.
function editor_save_keeps_window_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiekeep');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = 'global.window = global; global.document = { activeElement: null, addEventListener: function () {} };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor.js') . '); require(' . json_encode($js . 'pg_image_editor_versions.js') . ');' . "\n"
		. 'var Editor = window.PgImageEditor.parts.Editor;' . "\n"
		. 'function fake(mode, opts) {' . "\n"
		. ' var e = Object.create(Editor.prototype), none = function () {};' . "\n"
		. ' e.opts = opts || { fileId: 1, fileName: "a.png" }; e.saveMode = mode; e.versionBase = 0; e.versionUrls = [];' . "\n"
		. ' e.doc = M.newDocument({ fileId: e.opts.fileId || 0 }); e.opening = M.clone(e.doc); e.history = new M.History(); e.dirty = false;' . "\n"
		. ' e.calls = { finish: [], onSave: 0, messages: [], states: [], names: [] };' . "\n"
		. ' e.opts.onSave = function () { e.calls.onSave++; };' . "\n"
		. ' e.head = { setState: function (s) { e.calls.states.push(s); }, setName: function (n) { e.calls.names.push(n); }, closeMenu: none };' . "\n"
		. ' e.dialog = { setAttribute: none }; e.renderSave = none; e.hasVersions = function () { return false; };' . "\n"
		. ' e.setSaving = function (on) { e.saving = on; e.showState(); };' . "\n"
		. ' e.showMessage = function (m) { e.calls.messages.push(m); }; e.hideMessage = none;' . "\n"
		. ' e.finish = function (r) { e.finished = true; e.calls.finish.push(r ? (r.fileId || true) : null); };' . "\n"
		. ' e.undoBtn = {}; e.redoBtn = {}; e.render = none; e.renderView = none; e.renderMeta = none; e.keepSelection = none; e.setReady = none;' . "\n"
		. ' return e;' . "\n"
		. '}' . "\n"
		. 'function edited(e) { e.change(function (d) { d.filter = "bw"; }); }' . "\n";

	file_put_contents($file, $head . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A save over the file leaves the canvas open on it: the caller hears the
// save, the unsaved mark clears, the head says Saved, and Close afterwards
// hands the save over without asking.
function test_editor_save_keeps_window_image_replace_stays_open()
{
	$r = editor_save_keeps_window_node(
		'var e = fake("replace"); edited(e); var before = e.dirty; e.saving = true;' . "\n"
		. 'e.sent({ status: "success", id: 1, name: "a.png", url: "/a.png" }, null, "replace");' . "\n"
		. 'var after = { dirty: e.dirty, saving: e.saving, finish: e.calls.finish.slice(), onSave: e.calls.onSave, state: e.calls.states[e.calls.states.length - 1], messages: e.calls.messages };' . "\n"
		. 'edited(e); var again = e.dirty;' . "\n"
		. 'var f = fake("replace"); edited(f); f.sent({ status: "success", id: 1 }, null, "replace"); f.requestClose();' . "\n"
		. 'console.log(JSON.stringify({ before: before, after: after, again: again, closed: f.calls.finish }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['before'], 'a change is unsaved');
	pg_assert_same(array(), $r['after']['finish'], 'Save does not close the canvas');
	pg_assert_same(1, $r['after']['onSave'], 'the caller hears the save');
	pg_assert_false($r['after']['dirty'], 'the unsaved mark clears');
	pg_assert_false($r['after']['saving'], 'Save is at hand again');
	pg_assert_same('saved', $r['after']['state'], 'the head says Saved');
	pg_assert_same(1, count($r['after']['messages']), 'a line says it was saved');
	pg_assert_false($r['again'], 'the same change again is not a new one');
	pg_assert_same(array(1), $r['closed'], 'Close after a save closes without asking and hands the save over');
}

// A new file is the canvas's own from its first save: the next Save writes
// over it. A copy keeps the canvas open on the original. A canvas posted
// elsewhere (url) or handed back (callback) still closes.
function test_editor_save_keeps_window_modes()
{
	$r = editor_save_keeps_window_node(
		'var n = fake("new", { save: { mode: "new", folderId: 3, name: "Image" } }); edited(n);' . "\n"
		. 'n.sent({ status: "success", id: 7, name: "image.png", url: "/image.png" }, null, "new");' . "\n"
		. 'var c = fake("copy"); edited(c); c.sent({ status: "success", id: 8, name: "a-1.png" }, null, "copy");' . "\n"
		. 'var u = fake("url", { save: { mode: "url", url: "/ws" } }); edited(u); u.sent({ status: "success", id: 9 }, null, "url");' . "\n"
		. 'var k = fake("callback", { fileId: 1 }); k.ready = true; k.save();' . "\n"
		. 'var s = fake("replace"); s.ready = true; s.save();' . "\n"
		. 'console.log(JSON.stringify({ newMode: n.saveMode, newId: n.opts.fileId, newName: n.calls.names, newOpen: n.calls.finish, copyMode: c.saveMode, copyId: c.opts.fileId, copyOpen: c.calls.finish, url: u.calls.finish, callback: k.calls.finish.length, unchanged: s.calls.finish }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(), $r['newOpen'], 'a new file leaves the canvas open');
	pg_assert_same('replace', $r['newMode'], 'the next Save writes over the new file');
	pg_assert_same(7, $r['newId'], 'the canvas is on the new file');
	pg_assert_same(array('image.png'), $r['newName'], 'the head names the new file');
	pg_assert_same(array(), $r['copyOpen'], 'a copy leaves the canvas open');
	pg_assert_same(array('copy', 1), array($r['copyMode'], $r['copyId']), 'the canvas stays on the original');
	pg_assert_same(array(9), $r['url'], 'a canvas posted elsewhere closes');
	pg_assert_same(1, $r['callback'], 'a canvas handed back closes');
	pg_assert_same(array(), $r['unchanged'], 'Save with nothing changed does not close the canvas');
}

// A photo saved over its file while drawn on the file itself: the next
// save is drawn on the version that save kept (the open answer's base), so
// the edits do not go in twice; Saving holds until the answer.
function test_editor_save_keeps_window_photo_takes_the_new_base()
{
	$r = editor_save_keeps_window_node(
		'var e = fake("replace", { fileId: 5, fileName: "p.jpg" }); e.hasVersions = function () { return true; }; e.versionCountEl = null;' . "\n"
		. 'var asked = []; e.request = function (b) { asked.push(b.action); return Promise.resolve({ status: "success", base: 42, versions: 2, doc: {} }); };' . "\n"
		. 'edited(e); e.saving = true; e.sent({ status: "success", id: 5 }, null, "replace"); var during = e.saving;' . "\n"
		. 'setTimeout(function () {' . "\n"
		. ' var body = { action: "save" }; Editor.saveHooks.forEach(function (h) { h.call(e, body, "replace"); });' . "\n"
		. ' console.log(JSON.stringify({ asked: asked, during: during, saving: e.saving, base: e.versionBase, sent: body.base, open: e.calls.finish, dirty: e.dirty }));' . "\n"
		. '}, 0);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('open'), $r['asked'], 'the file is asked for its base again');
	pg_assert_true($r['during'], 'Saving holds until the answer');
	pg_assert_false($r['saving'], 'then Save is at hand');
	pg_assert_same(42, $r['base'], 'the canvas is on the version the save kept');
	pg_assert_same(42, $r['sent'], 'the next save names it');
	pg_assert_same(array(), $r['open'], 'the canvas stays open');
	pg_assert_false($r['dirty'], 'nothing is unsaved');
}

// The File Manager's file window: Save no longer closes it; the window
// takes the saved file and reads a workbook or a document again where it
// was left.
function test_editor_save_keeps_window_file_manager()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, 'function saveFileEditor(closed)');
	$save = substr($source, $start, strpos($source, 'function keepFileEditorOpen(', $start) - $start);

	pg_assert_true($start !== false, 'the file window saves in saveFileEditor()');
	pg_assert_false(strpos($save, 'hideModal(') !== false, 'Save does not close the window');
	pg_assert_contains('keepFileEditorOpen(file, response.file,', $save, 'the window stays open on the saved file');
	pg_assert_contains("head.setState('saved', { time: Date.now() });", $save, 'the head says Saved');
	pg_assert_contains('fileEdit.baseline = fileEditSnapshot();', $save, 'the unsaved mark clears');
	pg_assert_contains('reload();', $save, 'the list behind shows the saved file');
	pg_assert_contains('loadOfficePreview(document.getElementById(\'file_edit_office\'), file.id, true, place);', $source, 'a workbook or a document is read again');
	pg_assert_contains('sheet: again ? again.sheet : -1', $source, 'on the sheet it was left at');
}

// A channel's Preview: Save over one's own file keeps the window open on
// the file read again; Send of an edited copy closes it.
function test_editor_save_keeps_window_workspace_preview()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($source, "api('ws_file_office_save', request).then(function (result) {");
	$then = substr($source, $start, strpos($source, '}).catch(function (error) {', $start) - $start);

	pg_assert_true($start !== false, 'the Preview saves through ws_file_office_save');
	pg_assert_contains('previewFile(fresh, onSaved, {', $then, 'Save keeps the window open on the file read again');
	pg_assert_contains('if (!fresh || state.closing) {', $then, 'only a save over one\'s own file');
	pg_assert_true(strpos($then, 'pgUI.dialog.hide(previewModal);') > strpos($then, 'if (!fresh || state.closing) {'), 'Send still closes the window');
	pg_assert_contains("previewHead.setState(now.saved ? 'saved' : null,", $source, 'the head says Saved');
	pg_assert_contains('function previewFile(file, onSaved, again) {', $source, 'the window is drawn again in place');
}

// A save that wrote the picture but could not keep the canvas's layers says
// the server's reason in place of "Saved", and Save is at hand again with
// nothing changed. A copy leaves the canvas on its own, kept file.
function test_editor_save_keeps_window_says_lost_layers()
{
	$r = editor_save_keeps_window_node(
		'window.PgImageEditor.parts.t = function (k) { return "[" + k + "]"; };' . "\n"
		. 'var no = { status: "success", id: 1, name: "a.png", kept: false, why: "too_large", why_text: "Too large." }, yes = { status: "success", id: 1, name: "a.png", kept: true, why: "", why_text: "" };' . "\n"
		. 'function sent(mode, answer, to) { var e = fake(mode === "copy" ? "replace" : mode); edited(e); e.sent(answer, to || null, mode); return e; }' . "\n"
		. 'var a = sent("replace", no), again = 0; a.ready = true; a.layersReady = function () { again++; return Promise.resolve(); }; a.send = function () {}; a.save();' . "\n"
		. 'var b = sent("replace", yes), c = sent("copy", no), d = sent("new", no), f = sent("new", no, { folder: { id: 3, name: "Shop" } });' . "\n"
		. 'var g = sent("replace", no); g.sent(yes, null, "replace");' . "\n"
		. 'var asks = {}; [["lost", no], ["kept", yes]].forEach(function (x) { var e = sent("replace", x[1]); asks[x[0] + "State"] = e.calls.states[e.calls.states.length - 1]; try { e.requestClose(); } catch (err) { asks[x[0] + "Asked"] = true; } asks[x[0]] = e.calls.finish.length; });' . "\n"
		. 'console.log(JSON.stringify({ a: a.calls.messages, open: a.calls.finish, again: again, b: b.calls.messages, bFlag: b.unkept, c: c.calls.messages, cFlag: !!c.unkept, d: d.calls.messages, f: f.calls.messages, g: g.unkept, gLast: g.calls.messages[1], asks: asks }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('Too large.'), $r['a'], 'the reason, not Saved');
	pg_assert_same(array(), $r['open'], 'the canvas stays open');
	pg_assert_same(1, $r['again'], 'Save writes again with nothing changed');
	pg_assert_same(1, count($r['b']), 'a kept save says one line');
	pg_assert_true($r['b'] !== array('Too large.'), 'and no reason');
	pg_assert_false($r['bFlag'], 'nothing to write again');
	pg_assert_same(array('Too large.'), $r['c'], 'a copy says it too');
	pg_assert_false($r['cFlag'], 'the canvas itself is kept');
	pg_assert_same(array('Too large.'), $r['d'], 'a new file says it');
	pg_assert_same(array('Too large.'), $r['f'], 'Save to Files from a channel says it');
	pg_assert_false($r['g'], 'the next kept save clears it');
	pg_assert_true($r['gLast'] !== 'Too large.', 'and says Saved');
	pg_assert_same('unsaved', $r['asks']['lostState'], 'the head does not say Saved over lost layers');
	pg_assert_same(0, $r['asks']['lost'], 'Close does not drop them without asking');
	pg_assert_same('saved', $r['asks']['keptState'], 'a kept save says Saved');
	pg_assert_same(1, $r['asks']['kept'], 'and closes');
}
