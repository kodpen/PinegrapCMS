<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a canvas of several scenes shown as Slides outside the editor:
 * what the File Manager's doors answer by scene count, the view chosen by
 * scene count, the scenes' documents made from one canvas document, the
 * card's pill, and that the doors keep their checks before the answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A canvas document of count scenes (none: no scenes list), decoded as the
// server decodes a kept document.
function canvas_slides_doc($count)
{
	$doc = array('v' => 1, 'artboard' => array('width' => 1920, 'height' => 1080, 'background' => '#ffffff'), 'layers' => array());

	if ($count !== null) {
		$doc['scenes'] = array();

		for ($i = 1; $i <= $count; $i++) {
			$doc['scenes'][] = array('id' => 's' . $i, 'name' => 'Scene ' . $i);
		}

		$doc['scene'] = 's1';
	}

	return json_decode(json_encode($doc));
}

// The answer by scene count: none for one scene or no list, the document
// from two scenes on; only for a PNG canvas.
function test_canvas_slides_answer_by_scene_count()
{
	pg_assert_same(0, pg_image_editor_canvas_scene_count(canvas_slides_doc(null)), 'no scenes list: 0');
	pg_assert_same(1, pg_image_editor_canvas_scene_count(canvas_slides_doc(1)), 'one scene');
	pg_assert_same(5, pg_image_editor_canvas_scene_count(canvas_slides_doc(5)), 'five scenes, as objects');
	pg_assert_same(2, pg_image_editor_canvas_scene_count(json_decode(json_encode(canvas_slides_doc(2)), true)), 'two scenes, as arrays');
	pg_assert_same(0, pg_image_editor_canvas_scene_count(null), 'no document');
	pg_assert_same(0, pg_image_editor_canvas_scene_count((object) array('scenes' => array(1, 2))), 'no artboard: no canvas');

	pg_assert_same(null, pg_image_editor_canvas_slides_pick('a.png', canvas_slides_doc(null)), 'one scene: none, the picture shows');
	pg_assert_same(null, pg_image_editor_canvas_slides_pick('a.png', canvas_slides_doc(1)), 'a list of one scene: none');

	$two = canvas_slides_doc(2);

	pg_assert_same($two, pg_image_editor_canvas_slides_pick('a.png', $two), 'two scenes: the document');
	pg_assert_same($two, pg_image_editor_canvas_slides_pick('A.PNG', $two), 'the extension in capitals');
	pg_assert_same(null, pg_image_editor_canvas_slides_pick('a.pptx', $two), 'a presentation reads through its own preview');
	pg_assert_same(null, pg_image_editor_canvas_slides_pick('a.jpg', $two), 'not a canvas file');
	pg_assert_same(null, pg_image_editor_canvas_slides_pick('', $two), 'no file');
}

// A file changed outside the editor: its newest version no longer matches,
// pg_image_editor_canvas_open_doc() answers null, and so does the door.
function test_canvas_slides_changed_file_answers_none()
{
	pg_assert_same(null, pg_image_editor_canvas_slides_pick('a.png', null), 'no document read: none');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	pg_assert_contains("pg_image_editor_canvas_slides_pick(\$name, pg_image_editor_canvas_slides_named(\$name) ? pg_image_editor_canvas_open_doc((int) \$file_id) : null)", $source,
		'the door reads only the newest document, kept while the file holds its bytes');
}

// The doors keep their checks: Quick Look's answer comes after the view
// door's refusals, unchanged; the file window's after its edit check.
function test_canvas_slides_doors_keep_their_checks()
{
	$media = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files_media.php');
	$refused = strpos($media, "(check_view_access(\$office_file['folder']) == false)");
	$verdict = strpos($media, 'pg_file_panel_content_verdict($office_file[\'attachment\']');
	$answer = strpos($media, "'canvas_doc' => \$canvas_doc");

	pg_assert_true(($refused !== false) && ($verdict !== false) && ($answer !== false), 'the checks and the answer are there');
	pg_assert_true(($refused < $answer) && ($verdict < $answer), 'a reader without view access is refused before the document');
	pg_assert_contains('pg_explorer_file_editable_by($office_file, $user)', $media, 'Edit in Artifact Canvas only for whoever may edit');

	$window = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_window.php');
	$edit = strpos($window, 'pg_explorer_file_editable_by($file, $user) == false');
	$doc = strpos($window, "\$payload['canvas_doc']");

	pg_assert_true(($edit !== false) && ($doc !== false) && ($edit < $doc), 'the file window answers the document after its edit check');
}

// Runs a script in Node with the view's helpers as S and the editor's model
// as M; answers what it printed as JSON, null when Node cannot run.
function canvas_slides_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgcanvasslides');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar S = window.pgOfficeView.slides;\n"
		. 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ");\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The view by scene count, the scenes' documents from one canvas document
// (each as M.sceneView() gives it), the card's pill and the reads a
// painter holds.
function test_canvas_slides_view_helpers()
{
	$result = canvas_slides_node(<<<'JS'
function canvas(n) {
	var doc = { v: 1, source: null, geometry: { rot: 0 }, artboard: { width: 1920, height: 1080, background: '#ffffff' },
		layers: [{ id: 'open', type: 'text' }, { id: 'd', type: 'data', data: { table: 7 } }], motion: { duration: 4000, loop: 0, base: 'none' } };

	if (n) {
		doc.scenes = [];
		for (var i = 1; i <= n; i++) {
			doc.scenes.push({ id: 's' + i, name: 'Scene ' + i, layers: [{ id: 'l' + i, type: 'text' }], background: '#00000' + i, duration: 1000 * i });
		}
		doc.scene = 's1';
	}

	return doc;
}

var five = canvas(5);
var office = S.canvasPages(five, M.sceneView);

console.log(JSON.stringify({
	views: [S.canvasView(canvas(0)), S.canvasView(canvas(1)), S.canvasView(canvas(2)), S.canvasView(five), S.canvasView(null)],
	counts: [S.canvasCount(canvas(0)), S.canvasCount(five)],
	none: S.canvasPages(canvas(1), M.sceneView),
	kind: office.kind,
	size: [office.design.width, office.design.height, office.design.count],
	numbers: office.design.pages.map(function (p) { return p.n; }),
	titles: office.slides.map(function (s) { return s.title; }),
	first: office.design.pages[0].doc.layers.map(function (l) { return l.id; }),
	third: office.design.pages[2].doc.layers.map(function (l) { return l.id; }),
	thirdBg: office.design.pages[2].doc.artboard.background,
	same: JSON.stringify(office.design.pages[3].doc) === JSON.stringify(M.sceneView(five, 3)),
	noScenes: office.design.pages.every(function (p) { return !p.doc.scenes && !p.doc.scene; }),
	kept: five.scenes.length,
	pill: S.scenesPill({ scenes_count: '{1} scenes' }, 5),
	reads: S.heldReads(five, { 7: { rows: [] }, 9: { rows: [] } }),
	noReads: S.heldReads(five, null)
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('picture', 'picture', 'slides', 'slides', 'picture'), $result['views'], 'two scenes or more read as Slides; one as its picture');
	pg_assert_same(array(0, 5), $result['counts'], 'the scenes counted');
	pg_assert_same(null, $result['none'], 'one scene: no pages');
	pg_assert_same('pptx', $result['kind'], 'drawn by the Slides view');
	pg_assert_same(array(1920, 1080, 5), $result['size'], 'the board\'s size and the count');
	pg_assert_same(array(1, 2, 3, 4, 5), $result['numbers'], 'one page a scene, in order');
	pg_assert_same(array('Scene 1', 'Scene 2', 'Scene 3', 'Scene 4', 'Scene 5'), $result['titles'], 'each scene\'s name as the title');
	pg_assert_same(array('open', 'd'), $result['first'], 'the open scene draws the document\'s own layers');
	pg_assert_same(array('l3'), $result['third'], 'another scene its own');
	pg_assert_same('#000003', $result['thirdBg'], 'with its own background');
	pg_assert_true($result['same'], 'each page is M.sceneView()\'s document');
	pg_assert_true($result['noScenes'], 'a page is one scene');
	pg_assert_same(5, $result['kept'], 'the canvas document is not changed');
	pg_assert_same('5 scenes', $result['pill'], 'the card\'s pill');
	pg_assert_same(array('7' => array('rows' => array())), $result['reads'], 'a painter holds the reads of its data layers\' tables only');
	pg_assert_same(array('7' => null), $result['noReads'], 'no reads: the table draws with no rows');
}

// Quick Look on a phone: the folder's arrows sit at the stage's middle,
// where the Slides view's thumbnail strip lies under the slide; a press on
// a thumbnail there went to another file. Below 576 px they go to the
// stage's foot while it holds the Slides view.
function test_canvas_slides_quick_look_phone_arrows_clear_thumbnails()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_true((bool) preg_match('/@media \(max-width: 575\.98px\) \{ #explorer_quicklook \.ql-stage:has\(\.office-slides-view\) \.ql-nav \{[^}]*top: auto;[^}]*bottom: [^;]+;[^}]*transform: none;[^}]*\} \}/', $page),
		'below 576 px the arrows leave the middle of a stage showing Slides');
}

// A channel's Preview: its body has no padding, and the Slides view's head
// (Present, Edit in Artifact Canvas) stood against the dialog's edge, the
// focus ring of Present cut off by the view's overflow. The view keeps a
// margin there, as the File Manager's window gives it.
function test_canvas_slides_channel_preview_keeps_margin()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true((bool) preg_match('/\.ws-preview-office > \.office-slides-view \{\s*padding: [^;]+;/', $css),
		'the Slides view in a channel\'s Preview keeps a margin');
}
