<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "New presentation" doors of the Artifact Canvas: how a blank
 * canvas starts by the open option (M.blankStart(), run under Node), the New
 * image dialog and the strip reading it, the File Manager's and a channel's
 * door opening the editor as a presentation, and their labels.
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

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_presentation_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgiedeck');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// A presentation starts under its own title and name at 16:9 with the strip
// open; any other blank canvas keeps the size it opened at.
function test_image_editor_presentation_blank_start()
{
	$r = image_editor_presentation_node(
		'console.log(JSON.stringify({ deck: M.blankStart(true, 1080, 1080), image: M.blankStart(false, 1080, 1920), odd: M.blankStart(false, 1000, 700),'
		. ' first: M.BOARD_PRESETS[0] }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array('title' => 'newPresentation', 'name' => 'presentationName', 'preset' => 'presentation', 'scenesOpen' => true), $r['deck'], 'a presentation, whatever size it opened at');
	pg_assert_same(array('title' => 'newImage', 'name' => 'newImage', 'preset' => 'story', 'scenesOpen' => false), $r['image'], 'a new image keeps its size\'s preset');
	pg_assert_same('custom', $r['odd']['preset'], 'a size of no preset is custom');
	pg_assert_same(array('presentation', 1920, 1080), $r['first'], '1920 x 1080, first in the list');
}

// The dialog, the head's name, the strip and the design file's window read
// the open option; the designs row stays out of a presentation.
function test_image_editor_presentation_editor_reads_option()
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$board = (string) file_get_contents($js . 'pg_image_editor_artboard.js');
	$core = (string) file_get_contents($js . 'pg_image_editor.js');
	$scenes = (string) file_get_contents($js . 'pg_image_editor_scenes.js');
	$design = (string) file_get_contents($js . 'pg_image_editor_design.js');
	$starts = (string) file_get_contents($js . 'pg_image_editor_starts.js');

	pg_assert_contains("start = M.blankStart(!!this.opts.presentation, a.width, a.height)", $board, 'the dialog asks how the canvas starts');
	pg_assert_contains("preset: start.preset", $board, 'the chosen size');
	pg_assert_contains("text: t(start.title)", $board, 'the dialog\'s title');
	pg_assert_contains("M.blankStart(!!this.opts.presentation, 0, 0).name", $core, 'the canvas\'s name');
	pg_assert_contains("this.opts.blank ? this.blankName()", $core, 'the head names a blank canvas by it');
	pg_assert_contains("M.blankStart(!!this.opts.presentation, 0, 0).scenesOpen", $scenes, 'the strip opens unfolded');
	pg_assert_contains("this.sceneFoldOpen ? false : this.sceneFoldKept()", $scenes, 'over the kept fold');
	pg_assert_contains("asScenes.checked = many && !!self.opts.presentation", $design, 'a design file\'s pages as the scenes of one canvas');
	pg_assert_contains("this.tools.mini || this.opts.presentation", $starts, 'no post designs in a presentation');
}

// The File Manager's New menu and right-click New, and a channel's insert
// menu, open the editor as a presentation after their image or canvas door.
function test_image_editor_presentation_doors()
{
	$folders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$ws = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	$image = strpos($folders, 'id="new_image_item"');
	$deck = strpos($folders, 'id="new_presentation_item"');
	pg_assert_true(($image !== false) && ($deck !== false) && ($deck > $image), 'New presentation after New image');
	pg_assert_contains("document.getElementById('new_presentation_item').classList.toggle('d-none', catalogArea || backupArea || insideShortLinks());", $folders, 'shown where New image is');
	pg_assert_contains("document.getElementById('new_presentation_button').classList.toggle('disabled', !actions.image);", $folders, 'greyed out where New image is');
	pg_assert_contains("menuItem('bi-file-earmark-slides', L.new_presentation, 'new_presentation_link', !actions.image)", $folders, 'in the right-click New menu too');
	pg_assert_contains("case 'new_presentation_link': createBlankImage(true); break;", $folders, 'the right-click door');
	pg_assert_contains("presentation: !!presentation,", $folders, 'opened as a presentation');

	$canvas = strpos($ws, "label: t('canvas_new'), action: function () { self.newCanvas(false); }");
	$present = strpos($ws, "label: t('canvas_new_presentation'), action: function () { self.newCanvas(true); }");
	pg_assert_true(($canvas !== false) && ($present !== false) && ($present > $canvas), 'New presentation after New canvas');
	pg_assert_contains("presentation: !!presentation,", $ws, 'the channel opens it as a presentation');
}

// The labels the doors, the dialog and the size show.
function test_image_editor_presentation_labels()
{
	$core = pg_image_editor_strings_core();
	$board = pg_image_editor_strings_artboard();
	$ws = ws_canvas_js_strings();

	foreach (array('newPresentation' => $core, 'presentationName' => $core, 'preset_presentation' => $board, 'canvas_new_presentation' => $ws) as $key => $labels) {
		pg_assert_true(isset($labels[$key]) && ($labels[$key] !== ''), $key);
	}

	pg_assert_contains("'new_presentation' => lang('New presentation')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php'), 'the File Manager\'s label');
}
