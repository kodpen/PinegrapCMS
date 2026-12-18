<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a file dropped on the Artifact Canvas: which drags the window
 * takes and where a dropped picture lands (M.dropTakes(), M.dropPlace() of
 * assets/js/pg_image_editor_model.js, run under Node), the listeners on the
 * editor's whole window, the sign's words and a photo frame under the drop.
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
function image_editor_drop_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiedrop');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A drag carrying a file is taken; text or a link dragged from a page is not.
function test_image_editor_drop_takes()
{
	$r = image_editor_drop_node(
		'console.log(JSON.stringify({'
		. ' files: M.dropTakes(["Files"]), mixed: M.dropTakes(["text/uri-list", "Files"]),'
		. ' text: M.dropTakes(["text/plain"]), link: M.dropTakes(["text/uri-list", "text/html"]),'
		. ' none: M.dropTakes([]), missing: M.dropTakes(null), list: M.dropTakes({ length: 1, 0: "Files" })'
		. ' }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['files'], 'a file is taken');
	pg_assert_true($r['mixed'], 'a file with an address beside it is taken');
	pg_assert_false($r['text'], 'text dragged from a page is left to the browser');
	pg_assert_true($r['link'], 'an address without a file is taken (M.dropAddress())');
	pg_assert_false($r['none'], 'an empty list');
	pg_assert_false($r['missing'], 'no list at all');
	pg_assert_true($r['list'], 'the browser\'s DOMStringList-like list');
}

// A picture is centred on the pointer, moved back inside what is seen of the
// document, each next one a step right and down; off the stage the middle.
function test_image_editor_drop_place()
{
	$r = image_editor_drop_node(
		'var box = { x: 0, y: 0, w: 1000, h: 800 };' . "\n"
		. 'var p = function (o) { o.box = o.box || box; return M.dropPlace(o); };' . "\n"
		. 'console.log(JSON.stringify({'
		. ' centre: p({ w: 100, h: 50, at: [500, 400] }),'
		. ' edge: p({ w: 200, h: 100, at: [20, 790] }),'
		. ' second: p({ w: 100, h: 50, at: [500, 400], n: 1, step: 24 }),'
		. ' third: p({ w: 100, h: 50, at: [500, 400], n: 2, step: 24 }),'
		. ' middle: p({ w: 100, h: 50, at: null }),'
		. ' middleNext: p({ w: 100, h: 50, at: null, n: 1, step: 24 }),'
		. ' seen: p({ w: 100, h: 100, at: [450, 350], seen: { x: 400, y: 300, w: 200, h: 200 } }),'
		. ' seenMiddle: p({ w: 100, h: 100, at: null, seen: { x: 400, y: 300, w: 200, h: 200 } }),'
		. ' big: p({ w: 300, h: 300, at: [450, 350], seen: { x: 400, y: 300, w: 200, h: 200 } }),'
		. ' away: p({ w: 100, h: 50, at: null, seen: { x: 2000, y: 2000, w: 200, h: 200 } }),'
		. ' far: p({ w: 100, h: 50, at: [900, 700], n: 10, step: 24 })'
		. ' }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('x' => 450, 'y' => 375), $r['centre'], 'centred on the pointer');
	pg_assert_same(array('x' => 0, 'y' => 700), $r['edge'], 'moved back inside where it would pass the edge');
	pg_assert_same(array('x' => 474, 'y' => 399), $r['second'], 'the next one 24 right and down');
	pg_assert_same(array('x' => 498, 'y' => 423), $r['third'], 'the third 48 right and down');
	pg_assert_same(array('x' => 450, 'y' => 375), $r['middle'], 'off the stage: the middle');
	pg_assert_same(array('x' => 474, 'y' => 399), $r['middleNext'], 'off the stage the next ones step too');
	pg_assert_same(array('x' => 400, 'y' => 300), $r['seen'], 'kept inside what the stage shows when zoomed in');
	pg_assert_same(array('x' => 450, 'y' => 350), $r['seenMiddle'], 'the middle of what is seen');
	pg_assert_same(array('x' => 350, 'y' => 250), $r['big'], 'one larger than what is seen is centred on it');
	pg_assert_same(array('x' => 450, 'y' => 375), $r['away'], 'a stage showing none of the document falls back to the document');
	pg_assert_same(array('x' => 900, 'y' => 750), $r['far'], 'many steps stay inside');
}

// The whole window listens, every file drag is prevented, dropEffect none
// while the canvas cannot take it; the stage no longer listens alone.
function test_image_editor_drop_window()
{
	$artboard = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js');
	$start = strpos($artboard, 'Editor.prototype.bindDrop = function');
	$body = substr($artboard, $start, strpos($artboard, 'Editor.prototype.dropFiles = function') - $start);

	pg_assert_true($start !== false, 'bindDrop is there');
	pg_assert_contains('this.dialog', $body, 'the editor\'s window listens');
	pg_assert_false(strpos($body, 'this.stage.addEventListener') !== false, 'not the stage alone');

	foreach (array('dragenter', 'dragover', 'dragleave', 'drop') as $name) {
		pg_assert_contains("addEventListener('" . $name . "'", $body, $name . ' is listened to');
	}

	pg_assert_contains('M.dropTakes(', $body, 'the pure rule decides which drags are taken');
	pg_assert_contains('e.preventDefault()', $body, 'the browser never opens the file');
	pg_assert_contains("open ? 'copy' : 'none'", $body, 'refused while the canvas cannot take it');
	pg_assert_contains('depth', $body, 'enters and leaves are counted');

	$start = strpos($artboard, 'Editor.prototype.dropOpen = function');
	$open = substr($artboard, $start, 400);

	foreach (array('this.ready', 'this.saving', 'this.board.dialog', 'this.confirmBox', 'this.lv') as $gate) {
		pg_assert_contains($gate, $open, 'no drop past ' . $gate);
	}

	$start = strpos($artboard, 'Editor.prototype.dropFiles = function');
	$files = substr($artboard, $start, 600);

	pg_assert_contains('self.importFile(f)', $files, 'each file goes through Import');
	pg_assert_contains('M.dropPlace(', $artboard, 'the landing place is the pure rule');

	$layers = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_layers.js');
	$start = strpos($layers, 'Editor.prototype.addPicture = function');
	$add = substr($layers, $start, 1200);

	pg_assert_contains('this.dropSpot', $add, 'a dropped picture reads its spot');
	pg_assert_contains('self.dropPlace(spot', $add, 'and lands there');
}

// A photo frame under the drop is filled as before and outlined while the
// drag is over it; the sign's words are the editor's strings.
function test_image_editor_drop_frame_and_words()
{
	$frames = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_frames.js');

	pg_assert_contains('this.frameDropAt(at[0], at[1])', $frames, 'a drop on a frame fills it as before');
	pg_assert_contains('Editor.prototype.dropFrameUnder = function', $frames, 'the frame under the drag is found');
	pg_assert_false(strpos($frames, 'this.stage.addEventListener(\'drop\'') !== false, 'no stage listener left');

	$php = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

	pg_assert_contains("'dropLayer'         => lang('Drop to add as a layer')", $php, 'the sign\'s sentence');
	pg_assert_contains("'dropFrame'         => lang('Drop to fill the frame')", $php, 'over a frame');
	pg_assert_contains("'dropKinds'         => lang('Pictures, SVG, video or sound')", $php, 'the kinds');

	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css');

	pg_assert_contains('.pgie-dropsign {', $css, 'the sign is styled');
	pg_assert_contains('pointer-events: none', substr($css, strpos($css, '.pgie-dropsign {'), 200), 'the window under the sign takes the drop');
}

// The sign's frame clears the rail, a notice stands above the stage's dock,
// and the phone's Layers button keeps its whole label.
function test_image_editor_drop_sign_room()
{
	$board = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_artboard.js');

	pg_assert_contains('this.dropFrameRoom(d.sign);', $board, 'the frame is measured when the sign shows');
	pg_assert_contains("sign.style.setProperty('--pgie-drop-left'", $board, 'the rail at the left');
	pg_assert_contains("sign.style.setProperty('--pgie-drop-bottom'", $board, 'a phone\'s bar at the bottom');

	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_image_editor.src.css');
	$frame = substr($css, strpos($css, '.pgie-dropsign::before {'), 200);

	pg_assert_contains('calc(var(--pgie-drop-left, 0px) + 6px)', $frame, 'the frame starts past the rail');
	pg_assert_contains('calc(var(--pgie-drop-bottom, 0px) + 6px)', $frame, 'and ends above a bottom bar');
	pg_assert_contains('min-width: max-content;', substr($css, strpos($css, '/* The Layers button keeps its whole label'), 400), 'the Layers label is whole');

	$editor = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor.js');
	$show = substr($editor, strpos($editor, 'Editor.prototype.showMessage = function'), 900);

	pg_assert_contains("this.toastEl.style.bottom = (this.stageBar.offsetHeight + 16) + 'px';", $show, 'the notice stands above the dock');
}
