<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Present of a canvas saved as a .pptx outside the editor: which
 * saved file gets its kept document's play options (doc.present), what is
 * answered, that the preview's door answers them after its view checks,
 * and the document the Slides view plays by.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A kept canvas document of three scenes with the play options present
// (none: no present member), decoded as the server decodes a kept document.
function canvas_pptx_present_doc($present)
{
	$doc = array('v' => 1, 'artboard' => array('width' => 1920, 'height' => 1080, 'background' => '#ffffff'), 'layers' => array(array('id' => 't', 'type' => 'text')), 'scene' => 's1',
		'scenes' => array(array('id' => 's1', 'name' => 'One'), array('id' => 's2', 'name' => 'Two'), array('id' => 's3', 'name' => 'Three')));

	if ($present !== null) {
		$doc['present'] = $present;
	}

	return json_decode(json_encode($doc));
}

// Only a .pptx the canvas saved, read with its kept document, gets play
// options; a PNG canvas answers its whole document through its own door,
// and a .pptx without a document (changed outside) gets nothing.
function test_canvas_pptx_present_which_file()
{
	$doc = canvas_pptx_present_doc(array('auto' => true, 'stay' => 5, 'loop' => true));
	$all = array('auto' => true, 'stay' => 5, 'loop' => true);

	pg_assert_same($all, pg_image_editor_canvas_pptx_present_pick('deck.pptx', $doc), 'a canvas .pptx: its play options');
	pg_assert_same($all, pg_image_editor_canvas_pptx_present_pick('DECK.PPTX', $doc), 'the extension in capitals');
	pg_assert_same($all, pg_image_editor_canvas_pptx_present_pick('deck.pptx', json_decode(json_encode($doc), true)), 'decoded as arrays');
	pg_assert_same(null, pg_image_editor_canvas_pptx_present_pick('deck.pptx', null), 'changed outside the editor: no document, nothing');
	pg_assert_same(null, pg_image_editor_canvas_pptx_present_pick('deck.png', $doc), 'a PNG canvas reads its document through its own door');
	pg_assert_same(null, pg_image_editor_canvas_pptx_present_pick('deck.pptx.png', $doc), 'the last extension counts');
	pg_assert_same(null, pg_image_editor_canvas_pptx_present_pick('', $doc), 'no file');
	pg_assert_same(null, pg_image_editor_canvas_pptx_present_pick('deck.pptx', (object) array('present' => array('auto' => true))), 'no canvas document: nothing');
}

// What is answered: the present member alone, read as the editor reads it
// (M.presentOptions()): absent or odd values read as off, the scene's own
// time, off; no layer, scene or other key of the document goes with it.
function test_canvas_pptx_present_what_is_answered()
{
	$off = array('auto' => false, 'stay' => 'scene', 'loop' => false);

	pg_assert_same($off, pg_image_editor_canvas_pptx_present_pick('a.pptx', canvas_pptx_present_doc(null)), 'never set: all off, Play still offered');
	pg_assert_same(array('auto' => false, 'stay' => 30, 'loop' => true), pg_image_editor_canvas_pptx_present_pick('a.pptx', canvas_pptx_present_doc(array('stay' => 30, 'loop' => true))), 'the keys set, the rest off');
	pg_assert_same($off, pg_image_editor_canvas_pptx_present_pick('a.pptx', canvas_pptx_present_doc(array('auto' => 1, 'stay' => '10', 'loop' => 'yes'))), 'odd values read as off');
	pg_assert_same(array('auto' => true, 'stay' => 'scene', 'loop' => false), pg_image_editor_canvas_pptx_present_pick('a.pptx', canvas_pptx_present_doc(array('auto' => true, 'stay' => 7, 'layers' => array(1)))), 'an unknown stay and an extra key are dropped');
	pg_assert_same($off, pg_image_editor_canvas_pptx_present_pick('a.pptx', canvas_pptx_present_doc('auto')), 'a present that is no object reads as off');

	$answer = pg_image_editor_canvas_pptx_present_pick('a.pptx', canvas_pptx_present_doc(array('auto' => true)));

	pg_assert_same(array('auto', 'stay', 'loop'), array_keys($answer), 'three keys and nothing of the document');
}

// The door reads the newest kept document only while the file holds its
// saved bytes, and answers after the preview's view checks, for every
// reader (not behind the copy right of Edit in Artifact Canvas).
function test_canvas_pptx_present_door()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	pg_assert_contains("pg_image_editor_canvas_pptx_present_pick(\$name, (pg_image_editor_canvas_kind_of(\$name) === 'pptx') ? pg_image_editor_canvas_open_doc((int) \$file_id) : null)", $source,
		'only the newest document, kept while the file holds its bytes');

	$media = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files_media.php');
	$refused = strpos($media, "pg_file_refused(\$office_file['id'], \$user)");
	$answer = strpos($media, "\$answer['canvas_present'] = pg_image_editor_canvas_pptx_present((int) \$office_file['id'])");
	$copy = strpos($media, "\$canvas = (\$office['kind'] === 'pptx') ? pg_explorer_office_canvas_door(\$office_file, \$office_erp) : null;");

	pg_assert_true(($refused !== false) && ($answer !== false) && ($copy !== false), 'the check, the answer and the copy right are there');
	pg_assert_true($refused < $answer, 'a reader without view access is refused before the options');
	pg_assert_true($answer < $copy, 'answered for every reader, before the copy right\'s block');

	$folders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('present: response.canvas_present || null', $folders, 'the file window and Quick Look hand them to the Slides view');

	// The canvas door's rule, shared by the preview, its light canvas_door
	// answer and the list row's pptx_canvas behind the right-click menu.
	pg_assert_contains("if (\$office_erp || !pg_explorer_office_copy_allowed(\$office_file)) {", $media, 'the door: the copy right and no ERP document');
	pg_assert_true(strpos($media, "if (!empty(\$request['canvas_door'])) {") > $refused, 'the light door is asked after the view check');

	$rows = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	pg_assert_contains("'pptx_canvas' => (\$type === 'pptx') && pg_explorer_office_copy_allowed(\$file) && !isset(pg_explorer_erp_presentations()[(int) \$file['id']]),", $rows, 'a row offers the menu door under the same rule');
	pg_assert_contains("SELECT id FROM files WHERE (erp_doc_type != '') AND ((name LIKE '%.pptx') OR (type = 'pptx'))", $rows, 'the presentations the ERP module keeps are read once for a list');
	pg_assert_contains("if (item.pptx_canvas && !item.erp) {", $folders, 'the right-click menu offers Edit in Artifact Canvas for it');
	pg_assert_contains("api({ type: 'explorer_office_preview', id: item.id, canvas_door: 1 }", $folders, 'and opens it through the same door');
}

// The document the Slides view plays by: a canvas's own, else the play
// options a .pptx was answered wrapped as one, else none (no Play).
function test_canvas_pptx_present_play_doc()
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

	$file = @tempnam(sys_get_temp_dir(), 'pgpptxpresent');

	if ($file === false) {
		return;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar S = window.pgOfficeView.slides;\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ");\n" . <<<'JS'
var canvas = { v: 1, artboard: { width: 10, height: 10 }, layers: [], present: { auto: false, stay: 'scene', loop: false } };
var pptx = S.playDoc(null, { auto: true, stay: 5, loop: true });
console.log(JSON.stringify({
	canvas: S.playDoc(canvas, { auto: true, stay: 5, loop: true }) === canvas,
	pptx: pptx,
	none: S.playDoc(null, null),
	odd: S.playDoc(null, 'auto'),
	list: S.playDoc(null, [true]),
	options: M.presentOptions(pptx),
	auto: [M.presentAutoStart(pptx, false), M.presentAutoStart(pptx, true)],
	stay: M.presentStay(pptx, 2),
	next: M.presentNext(2, 3, M.presentOptions(pptx).loop),
	sceneStay: M.presentStay(S.playDoc(null, { auto: false, stay: 'scene', loop: false }), 0) >= M.PRESENT_STAY_MIN
}));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	$result = json_decode(implode("\n", $out), true);

	pg_assert_true($result['canvas'], 'a canvas plays by its own document');
	pg_assert_same(array('present' => array('auto' => true, 'stay' => 5, 'loop' => true)), $result['pptx'], 'a .pptx\'s options wrapped as a document');
	pg_assert_same(null, $result['none'], 'no options: no Play, as today');
	pg_assert_same(null, $result['odd'], 'options that are no object: none');
	pg_assert_same(null, $result['list'], 'a list: none');
	pg_assert_same(array('auto' => true, 'stay' => 5, 'loop' => true), $result['options'], 'read as the editor reads them');
	pg_assert_same(array(true, false), $result['auto'], 'starts by itself, never under reduced motion');
	pg_assert_same(5000, $result['stay'], 'each slide stays the seconds chosen');
	pg_assert_same(0, $result['next'], 'after the last the first again with loop');
	pg_assert_true($result['sceneStay'], 'the scene\'s own time, unknown in a .pptx, reads as the canvas\'s default stay');
}
