<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a language's copy of an animation made in the Artifact Canvas:
 * the switch that leaves animations out of the footer's tag and the
 * server's job, the words an animation's save writes and turns out of
 * date, and the refusals of action picture_language_animation.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
}

// The footer's tag leaves an animation's row to the queue view and the
// Languages list: the switch leaves a file whose newest version is an
// animation out; the server's job lets all but a video's in
// (picture_server_frames_test.php).
function test_picture_translation_animation_queue_switch()
{
	$all = pg_picture_tr_queue_sql(array('de'), 200);
	$stills = pg_picture_tr_queue_sql(array('de'), 200, false);

	pg_assert_false(strpos($all, 'file_versions') !== false, 'by default animations are listed (the queue view)');
	pg_assert_contains('NOT EXISTS (SELECT 1 FROM file_versions v', $stills, 'the switch leaves animations out');
	pg_assert_contains("v.source = 'animation'", $stills, 'by the newest version\'s source');
	pg_assert_contains('v.version_no = (SELECT MAX(n.version_no) FROM file_versions n WHERE n.file_id = ft.file_id)', $stills, 'only the newest version counts');
	pg_assert_contains('ft.state IN (0, 2)', $stills, 'the queue\'s own query');

	// The server's job with the switch: a query that finds nothing keeps the
	// mark, as an animation may still wait.
	$mark = tempnam(sys_get_temp_dir(), 'pgpicmark');
	$sqls = array();

	pg_picture_tr_mark_set($mark);
	pg_picture_tr_draw_due_with(array('de'), 20, function ($sql) use (&$sqls) {
		$sqls[] = $sql;

		return array();
	}, function () {
		pg_assert_true(false, 'nothing is drawn');

		return '';
	}, $mark, null, false);

	pg_assert_contains('FROM file_versions v', $sqls[0], 'the job\'s query leaves animations out');
	pg_assert_true(pg_picture_tr_marked($mark), 'an empty answer without animations keeps the mark');
	@unlink($mark);

	$server = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
	pg_assert_contains("null, null, pg_file_versions_ready() ? \$animations : true);", $server, 'the job passes the switch: a video\'s only where ffmpeg makes one');

	$queue = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
	pg_assert_contains('if (is_array($rows) && !$rows && $animations) {', $queue, 'the footer\'s query keeps the mark');
}

/**
 * A canvas animation's document over two scenes, as action animation keeps
 * it (its animation member), and its version row.
 *
 * @return array array(row, doc)
 */
function picture_animation_test_row($format = 'gif', $source = 'animation')
{
	pg_tr_load();

	$doc = array('v' => 1, 'artboard' => array('width' => 640, 'height' => 360, 'background' => '#ffffff'), 'scene' => 's2', 'layers' => array(
		array('id' => 'l1', 'type' => 'text', 'text' => 'Second scene', 'x' => 10, 'y' => 10, 'w' => 300, 'h' => 60),
	), 'scenes' => array(
		array('id' => 's1', 'name' => '', 'layers' => array(array('id' => 'l1', 'type' => 'text', 'text' => 'First scene', 'x' => 10, 'y' => 10, 'w' => 300, 'h' => 60))),
		array('id' => 's2', 'name' => ''),
	), 'animation' => array('source' => 7, 'base' => 0, 'format' => $format, 'save' => array('edge' => 480, 'fps' => 15)));

	return array(array('source' => $source, 'doc_json' => json_encode($doc)), $doc);
}

// An animation's words are read over the scenes it plays: at its save
// (action animation through pg_picture_tr_saved()) and at the extraction,
// by the newest version's kind; a still's at rest as before.
function test_picture_translation_animation_words_written()
{
	list($row, $doc) = picture_animation_test_row();
	$nodes = function ($words) {
		return array_map(function ($w) { return $w['node_id'] . '=' . $w['text']; }, $words);
	};

	pg_assert_same(array('s1:l1=First scene', 's2:l1=Second scene'), $nodes(pg_picture_tr_row_words($row)), 'an animation: every scene, by scene and layer');
	pg_assert_same(array('l1=Second scene'), $nodes(pg_picture_tr_row_words(array('source' => 'save', 'doc_json' => $row['doc_json']))), 'a still save of the same document: the open scene at rest');
	pg_assert_same(array(), pg_picture_tr_row_words(array('source' => 'animation', 'doc_json' => '')), 'no document, no words');

	list($pdf) = picture_animation_test_row('pdf');
	pg_assert_same(array('l1=Second scene'), $nodes(pg_picture_tr_row_words($pdf)), 'a PDF of the scenes is no animation: read as its canvas');

	pg_assert_true(pg_image_editor_animation_copied('webm'), 'a WebM gets copies');
	pg_assert_true(pg_image_editor_animation_copied('png'), 'an APNG gets copies');
	pg_assert_false(pg_image_editor_animation_copied('pdf'), 'a PDF does not');

	$saved = picture_animation_body('includes/fn/picture_translation.php', 'pg_picture_tr_saved');
	pg_assert_contains('$motion ? pg_picture_tr_anim_words($doc) : pg_picture_tr_doc_words($doc)', $saved, 'the save reads an animation over its scenes');
	pg_assert_contains("UPDATE file_translation SET state = 2 WHERE file_id = '\$file_id' AND state = 1", $saved, 'a save turns drawn rows out of date');

	$action = picture_animation_body('includes/fn/image_editor.php', 'pg_image_editor_action_animation');
	pg_assert_contains('if (pg_image_editor_animation_copied($format)) {', $action, 'action animation writes the words of a format with copies');
	pg_assert_contains("(int) \$user['id'], true);", $action, 'read as an animation, opened by the user who saved it');

	$extract = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
	pg_assert_contains('pg_picture_tr_row_words(pg_file_versions_newest($file_id))', $extract, 'the extraction reads by the version\'s kind');
}

// The action's refusals: the draw's own (access, language, right to left,
// no animation with its save, a text untranslated, the stamp), then the
// file's format read from its bytes against the animation's, then the
// largest file this server takes.
function test_picture_translation_animation_refusals()
{
	$ok = array('access' => true, 'language' => true, 'rtl' => false, 'live' => true, 'missing' => 0, 'sent' => 'abc', 'stamp' => 'abc',
		'format' => 'gif', 'source' => 'gif', 'size' => 1000, 'max' => 2000);

	pg_assert_same('', pg_picture_tr_copy_refusal($ok), 'taken');
	pg_assert_same('access', pg_picture_tr_copy_refusal(array_merge($ok, array('access' => false))), 'no right');
	pg_assert_same('language', pg_picture_tr_copy_refusal(array_merge($ok, array('language' => false))), 'not a target language');
	pg_assert_same('rtl', pg_picture_tr_copy_refusal(array_merge($ok, array('rtl' => true))), 'right to left');
	pg_assert_same('changed', pg_picture_tr_copy_refusal(array_merge($ok, array('live' => false))), 'no animation with its save');
	pg_assert_same('untranslated', pg_picture_tr_copy_refusal(array_merge($ok, array('missing' => 1))), 'a text not translated');
	pg_assert_same('stamp', pg_picture_tr_copy_refusal(array_merge($ok, array('sent' => 'old'))), 'changed meanwhile');
	pg_assert_same('format', pg_picture_tr_copy_refusal(array_merge($ok, array('format' => 'webp'))), 'another format than the source\'s');
	pg_assert_same('format', pg_picture_tr_copy_refusal(array_merge($ok, array('format' => '', 'source' => ''))), 'bytes of no animation');
	pg_assert_same('large', pg_picture_tr_copy_refusal(array_merge($ok, array('size' => 2001))), 'over the upload limit');
	pg_assert_same('', pg_picture_tr_copy_refusal(array_merge($ok, array('size' => 9000000, 'max' => 0))), 'no bound known');

	pg_assert_same('apng', pg_picture_tr_animation_key('png'), 'APNG\'s png is the dialog\'s apng');
	pg_assert_same('mp4', pg_picture_tr_animation_key('mp4'), 'a video keeps its key');
	pg_assert_same('', pg_picture_tr_animation_key('pdf'), 'a PDF has none');

	// The action answers 409 for a stamp or an untranslated text, 413 over
	// the limit, takes the bytes as action animation does and keeps the
	// copy as a language's picture.
	$answer = picture_animation_body('includes/fn/picture_translation.php', 'pg_picture_tr_animation_answer');
	pg_assert_contains("pg_image_editor_upload_take(\$request, \$user, 'animation')", $answer, 'one body or parts, as action animation');
	pg_assert_contains('pg_picture_tr_source_file(', $answer, 'the right on the animation\'s folder');
	pg_assert_contains("(\$live['save'] === null)", $answer, 'an animation saved before its save was kept gets no copy');
	pg_assert_contains('pg_image_editor_animation_type($bytes)', $answer, 'the format read from the bytes');
	pg_assert_contains("Open the Languages list again.'), 409)", $answer, 'the stamp: 409');
	pg_assert_contains('), 413));', $answer, 'over the limit: 413');
	pg_assert_contains('pg_picture_tr_keep($file[\'row\'], $language', $answer, 'kept as a language\'s picture');
	pg_assert_contains('pg_image_editor_upload_drop(', $answer, 'a refused copy\'s parts are dropped');
	pg_assert_true(function_exists('pg_image_editor_action_picture_language_animation'), 'the action is the editor\'s');
	pg_assert_true(preg_match('/^[a-z][a-z_]{0,30}$/', 'picture_language_animation') === 1, 'its name passes the action check');

	// A still's draw still refuses an animation.
	pg_assert_contains("(\$canvas['kind'] === 'animation')", picture_animation_body('includes/fn/picture_translation.php', 'pg_picture_tr_draw_answer'), 'never a still in an animation\'s place');
}

// The model: the settings a copy is made with (the animation's own save
// in its format) and the row's progress from the renderer's stages.
function test_picture_translation_animation_model()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pganimcopy');
	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . <<<'JS'
console.log(JSON.stringify({
    set: M.languageAnimSet({ format: 'apng', save: { edge: 480, fps: 15, loop: 3, dither: false } }),
    video: M.languageAnimSet({ format: 'mp4', save: { edge: 1280, fps: 30, sound: false } }),
    old: M.languageAnimSet({ format: 'gif', save: null }),
    pdf: M.languageAnimSet({ format: 'pdf', save: { edge: 480, fps: 1 } }),
    none: M.languageAnimSet(null),
    steps: [M.languageAnimStep('base', 0, 40), M.languageAnimStep('frames', 20, 40), M.languageAnimStep('frames', 40, 40),
        M.languageAnimStep('mix', 0, 40), M.languageAnimStep('audio', 40, 40), M.languageAnimStep('encode', 40, 40), M.languageAnimStep('upload', 0, 1)]
}));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$r = json_decode(implode("\n", $out), true);

	pg_assert_same(array('format' => 'apng', 'edge' => 480, 'fps' => 15, 'loop' => 3, 'dither' => false, 'sound' => true), $r['set'], 'the save in its format');
	pg_assert_same(array('format' => 'mp4', 'edge' => 1280, 'fps' => 30, 'loop' => 0, 'dither' => true, 'sound' => false), $r['video'], 'a video without its sound');
	pg_assert_same(null, $r['old'], 'saved before its save was kept: none');
	pg_assert_same(null, $r['pdf'], 'a PDF: none');
	pg_assert_same(null, $r['none'], 'no animation: none');
	pg_assert_same(array('frames', 0, 40, 5), array_values($r['steps'][0]), 'the base: frame 0');
	pg_assert_same(array('frames', 20, 40, 48), array_values($r['steps'][1]), 'half the frames');
	pg_assert_same(array('frames', 40, 40, 90), array_values($r['steps'][2]), 'every frame');
	pg_assert_same('frames', $r['steps'][3]['key'], 'the sound\'s mix comes before the frames');
	pg_assert_same(array('encode', 'encode', 'save'), array($r['steps'][4]['key'], $r['steps'][5]['key'], $r['steps'][6]['key']), 'then encoding, then saving');
}

// The Languages list draws an animation's copies with the save's renderer
// and its Cancel; the draw after a Save leaves an animation.
function test_picture_translation_animation_list()
{
	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js');
	$render = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_render.js');

	pg_assert_contains('(r.animation && r.animation.id) || (r.file && r.file.id)', $board, 'an animation opened from Files lists its own languages');
	pg_assert_contains("M.languageDoc(opened, lang.texts, lang.code, true)", $board, 'its words over every scene it plays');
	pg_assert_contains("action: 'picture_language_animation'", $board, 'kept by its own action');
	pg_assert_contains("if (data && (data.kind === 'animation')) {\n                return null;", $board, 'not made right after a Save');
	pg_assert_contains('job = self.animJob(set, false, progress);', $render, 'the Save animation renderer, never the dialog');
	pg_assert_contains("self.uploadSend(blob, 'animation', head", $render, 'sent as Save to Files sends a file');

	$strings = pg_image_editor_strings_artboard();
	pg_assert_same('Frame {n} of {m}', $strings['langAnimFrame'], 'the frame count');
	pg_assert_same('Save the animation again to make its language copies.', $strings['langAnimOld'], 'an animation saved before');
}

/**
 * A function's body in a file under pinegrap/, from its line to the next
 * top-level function.
 *
 * @return string
 */
function picture_animation_body($file, $name)
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$at = strpos($code, "\nfunction " . $name . '(');

	if ($at === false) {
		return '';
	}

	$end = strpos($code, "\nfunction ", $at + 10);

	return ($end === false) ? substr($code, $at) : substr($code, $at, $end - $at);
}
