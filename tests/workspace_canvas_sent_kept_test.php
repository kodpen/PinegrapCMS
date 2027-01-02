<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A canvas sent to a channel or kept for a note whose layers cannot be kept
 * says so: what ws_canvas_keep() and the answers of workspace_file_save.php
 * carry, the sentences, and the screens that opened the editor
 * (assets/js/workspace.js, workspace_wtables.php and, for a copy sent to
 * another channel, assets/js/pg_image_editor.js run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');

// The part of $source from $from up to $to.
function workspace_canvas_sent_kept_part($source, $from, $to)
{
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start + strlen($from));

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

// Runs $script under Node; its JSON, null without Node.
function workspace_canvas_sent_kept_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwskept') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Without the versions table nothing is kept: the keep says which reason it
// was and its sentence.
function test_workspace_canvas_sent_kept_reason()
{
	if (!pg_file_versions_ready()) {
		$kept = ws_canvas_keep(5, null, 1);

		pg_assert_false($kept['kept'], 'not kept');
		pg_assert_same('no_versions', $kept['why'] ?? null, 'the code');
		pg_assert_same(pg_image_editor_canvas_sent_why_text('no_versions'), $kept['why_text'] ?? null, 'the sentence');
	}

	$keep = pg_test_function_source('ws_canvas_keep');

	pg_assert_contains("'new', false, 0, \$why, \$from)", $keep, 'the reason is taken');
}

// Each reason has a sentence of its own; none asks to save again in an
// editor that has closed.
function test_workspace_canvas_sent_kept_sentences()
{
	$said = array();

	foreach (array('too_large', 'svg_picture', 'picture', 'no_versions', 'failed') as $why) {
		$text = pg_image_editor_canvas_sent_why_text($why);
		$said[] = $text;
		pg_assert_true($text !== '', $why . ' has a sentence');
		pg_assert_false(stripos($text, 'save again'), $why . ' does not ask to save again');
	}

	pg_assert_same(5, count(array_unique($said)), 'each its own');
	pg_assert_same('', pg_image_editor_canvas_sent_why_text(''), 'kept says nothing');
}

// The note's, the channel's and the message's save hand all three on.
function test_workspace_canvas_sent_kept_answers()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_file_save.php');

	pg_assert_same(3, substr_count($source, ') + $kept);'), 'three answers carry what the keep said');
	pg_assert_same(2, substr_count($source, ': ws_canvas_kept_answer(array(), \'\')'), 'nothing to keep: said as kept');
	pg_assert_same(array('kept', 'why', 'why_text', 'pictures'), array_keys(ws_canvas_kept_answer(array(), '')), 'the keys');
	pg_assert_true(ws_canvas_kept_answer(array(), '')['kept'], 'kept');
	pg_assert_same('{}', json_encode(ws_canvas_kept_answer(array(), '')['pictures']), 'no pictures is an empty object');
}

// The Workspace's notice: the reason as a warning that stays longer, else
// the screen's own line, nothing for a note whose canvas was kept.
function test_workspace_canvas_sent_kept_notice()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$said = workspace_canvas_sent_kept_part($source, '    function canvasSaid(', "\n    }\n");

	pg_assert_true($said !== '', 'canvasSaid() is there');

	foreach (array('editImage: function (message) {' => 'canvasSend: function', 'newCanvas: function (presentation) {' => '// ── Share by link', 'function drawCanvas() {' => 'var canvasDocs', 'function editNoteCanvas(media) {' => 'function recordVoice') as $from => $to) {
		pg_assert_contains('canvasSaid(', workspace_canvas_sent_kept_part($source, $from, $to), $from);
	}

	$r = workspace_canvas_sent_kept_node('var calls = []; function toast(m, k, a) { calls.push([m, k, a ? a.delay : 0]); }' . "\n" . $said . "\n    }\n"
		. 'canvasSaid({ file: { kept: false, why_text: "Why." } }, "Sent"); canvasSaid({ file: { kept: true, why_text: "" } }, "Sent"); canvasSaid({ file: {} }); canvasSaid(null);' . "\n"
		. 'console.log(JSON.stringify(calls));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array('Why.', 'warning', 20000), array('Sent', 'success', 0)), $r, 'what is said');
}

// A copy sent to another channel: the editor stays open and its line says
// where it went and that its layers did not.
function test_workspace_canvas_sent_kept_other_channel()
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$r = workspace_canvas_sent_kept_node('global.window = global; global.document = { activeElement: null, addEventListener: function () {} };' . "\n"
		. 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n"
		. 'require(' . json_encode($js . 'pg_image_editor.js') . '); var Editor = window.PgImageEditor.parts.Editor;' . "\n"
		. 'function sent(r) { var e = Object.create(Editor.prototype), c = { lines: [], unkept: [], sent: 0 };' . "\n"
		. ' e.opts = { send: { onSent: function () { c.sent++; } } }; e.setSaving = function () {}; e.unkept = false;' . "\n"
		. ' e.showMessage = function (m) { c.lines.push(m); }; e.showUnkept = function (m) { c.unkept.push(m); };' . "\n"
		. ' e.sent(r, { url: "/x", name: "Design" }, "url"); c.marked = e.unkept; return c; }' . "\n"
		. 'console.log(JSON.stringify([sent({ status: "success", kept: false, why_text: "Why." }), sent({ status: "success", kept: true, why_text: "" })]));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(1, count($r[0]['unkept']), 'the line that stays');
	pg_assert_contains('Why.', $r[0]['unkept'][0] ?? '', 'the reason');
	pg_assert_same(1, $r[0]['sent'], 'the channel is still read again');
	pg_assert_false($r[0]['marked'], 'the open canvas is as it was');
	pg_assert_same(array(1, 0), array(count($r[1]['lines']), count($r[1]['unkept'])), 'a kept one: the short line');
}

// "Show on a canvas" stays on the table with the reason and a way to the
// channel, where a kept canvas goes there by itself.
function test_workspace_canvas_sent_kept_data_show()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');
	$part = workspace_canvas_sent_kept_part($source, 'dataShow: { table: cfg.table', '// The views of the bar');

	pg_assert_contains('file.kept === false', $part, 'asks whether the layers were kept');
	pg_assert_contains('message: file.why_text', $part, 'the reason');
	pg_assert_contains('label: cfg.open_label', $part, 'the way to the channel');
	pg_assert_contains("\$config['open_label'] = lang('Open the channel');", pg_test_function_source('pg_image_editor_data_show_assets'), 'its words');
}

// A picture Pinegrap AI drew that nothing can draw without its document is
// not left as a blank; one already drawn says its layers are lost.
function test_workspace_canvas_sent_kept_talk_picture()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_picture.php');
	$draw = workspace_canvas_sent_kept_part($source, 'function ws_talk_picture_draw(', "\n}\n");

	pg_assert_contains('$layers = pg_image_editor_canvas_keep($file_id,', $draw, 'the answer is read');
	pg_assert_true(preg_match('/if \(!\$layers && \$pending\) \{\s*ws_upload_discard\(\$file_id\);\s*return array\(\'error\'/', $draw) === 1, 'a blank is taken away');
	pg_assert_contains("\$layers ? '' :", $draw, 'the note says it');
}
