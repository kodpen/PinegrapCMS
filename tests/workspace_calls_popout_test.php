<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the call's pop-out: "Pop out" moves the call window into a
 * small Document Picture-in-Picture window above other windows and tabs
 * (tiles, Mute, camera, Hang up), not drawn where the browser lacks it;
 * closing it returns the call to the page (assets/js/workspace_calls.js,
 * its pure part under node, and the wiring in both sheets).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Runs the script after workspace_calls.js under node and returns what it
// printed as JSON; false when node is missing.
function workspace_calls_popout_test_run($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwscall');

	if ($file === false) {
		return false;
	}

	$stub = "var window = { addEventListener: function () {} }; var navigator = {}; var document = {};\n";
	file_put_contents($file, $stub . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js') . "\nvar C = window.PGWsCalls;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_calls_popout_state()
{
	$got = workspace_calls_popout_test_run(<<<'JS'
console.log(JSON.stringify({
	none: C.popState(false, false, 'video', 2),
	open: C.popState(true, true, 'video', 2),
	two: C.popState(true, false, 'video', 2),
	four: C.popState(true, false, 'video', 4),
	voice: C.popState(true, false, 'voice', 4)
}));
JS
	);

	if ($got === false) {
		pg_assert_true(true, 'node is not installed: the pop-out is checked in CI');
		return;
	}

	pg_assert_false($got['none']['show'], 'without Document Picture-in-Picture there is no Pop out');
	pg_assert_false($got['open']['show'], 'a call already popped out offers no second Pop out');
	pg_assert_true($got['two']['show'], 'a browser that can pops out');
	pg_assert_same(array(360, 320), array($got['two']['width'], $got['two']['height']), 'two people on video: a small window');
	pg_assert_same(array(480, 420), array($got['four']['width'], $got['four']['height']), 'a group on video: room for a grid of four');
	pg_assert_same(array(320, 180), array($got['voice']['width'], $got['voice']['height']), 'a voice call: names and tools only');
}

function test_workspace_calls_popout_wiring()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');

	pg_assert_true(strpos($js, 'documentPictureInPicture.requestWindow(') !== false, 'the pop-out is a Document Picture-in-Picture window');
	pg_assert_true(strpos($js, "'pagehide'") !== false && strpos($js, 'popBack(') !== false, 'closing the small window returns the call to the page');
	pg_assert_true(strpos($js, "t('call_pop_out')") !== false, 'the head button is labelled Pop out');
	pg_assert_true(strpos($js, 'mine.pip.close()') !== false, 'hanging up closes the small window');

	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/calls.php');

	pg_assert_true(strpos($php, "'call_pop_out'") !== false, 'the label is sent to the browser translated');

	foreach (array('assets/css/backend.min.css', 'assets/css/workspace_guest.css') as $sheet) {
		$css = isset(pg_css_bundles()[$sheet]) ? pg_test_css_bundle_text($sheet) : (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $sheet);

		pg_assert_true(strpos($css, '.ws-call.is-popped') !== false, $sheet . ' fills the small window with the call');
		pg_assert_true(strpos($css, '.ws-call.is-popped .ws-call-not-popped') !== false, $sheet . ' hides what the small window leaves out');
	}
}
