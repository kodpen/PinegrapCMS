<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Also as a picture"
 * (includes/workspace/assistant_talk_screen_picture.php,
 * assets/js/pg_assistant_watch.js): the frame scaled to the long side's
 * limit in the browser and checked on the server, no frame from a secret
 * screen, taken only from the panel while the switch is on, the words
 * Pinegrap AI is told, a look's frame kept for the request that looked,
 * and the menu entry beside the switch.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_images.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');

// A JPEG of the given size as a data: URL; '' without GD.
function assistant_screen_picture_test_jpeg($width, $height)
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
		return '';
	}

	$image = imagecreatetruecolor($width, $height);
	ob_start();
	imagejpeg($image, null, 70);
	$bytes = (string) ob_get_clean();

	return 'data:image/jpeg;base64,' . base64_encode($bytes);
}

// Runs $script under Node with the browser's helpers as P; answers its
// JSON, null without Node.
function assistant_screen_picture_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgshot');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'global.window = {}; global.document = {addEventListener: function () {}};' . "\n"
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch.js') . ');' . "\n"
		. 'var P = window.pgAssistantWatch.picture;' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The long side at most 1,568 px, never drawn larger, on both sides alike.
function test_assistant_screen_picture_fit()
{
	pg_assert_same(1568, WS_TALK_SCREEN_PICTURE_EDGE);
	pg_assert_same(array(1568, 980), ws_talk_screen_picture_fit(2880, 1800), 'a 2x screen');
	pg_assert_same(array(1440, 900), ws_talk_screen_picture_fit(1440, 900), 'never drawn larger');
	pg_assert_same(array(780, 1568), ws_talk_screen_picture_fit(1170, 2352), 'a tall one');
	pg_assert_same(array(1, 1), ws_talk_screen_picture_fit(0, 0));

	$got = assistant_screen_picture_test_node('console.log(JSON.stringify({edge: window.pgAssistantWatch.EDGE, wide: P.fit(2880, 1800), small: P.fit(1440, 900), tall: P.fit(1170, 2352),'
		. ' same: P.shape({w: 2880, h: 1800}, {w: 1440, h: 900}), window: P.shape({w: 1440, h: 990}, {w: 1440, h: 900}), none: P.shape({w: 0, h: 0}, {w: 1440, h: 900}),'
		. ' covers: P.covers([{x: 100, y: 50, w: 200, h: 30}, {x: -500, y: -500, w: 10, h: 10}, {x: 1430, y: 890, w: 40, h: 40}], {w: 1440, h: 900}, {w: 1568, h: 980})}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(WS_TALK_SCREEN_PICTURE_EDGE, $got['edge'], 'the browser\'s edge is the server\'s');
	pg_assert_same(array('w' => 1568, 'h' => 980), $got['wide']);
	pg_assert_same(array('w' => 1440, 'h' => 900), $got['small']);
	pg_assert_same(array('w' => 780, 'h' => 1568), $got['tall']);
	pg_assert_true($got['same'], 'this tab at 2x has the viewport\'s shape');
	pg_assert_false($got['window'], 'a window with the browser\'s bars is not taken');
	pg_assert_false($got['none']);
	pg_assert_same(2, count($got['covers']), 'a box off the screen covers nothing');
	pg_assert_same(array('x' => 104, 'y' => 50, 'w' => 228, 'h' => 42), $got['covers'][0], 'scaled, four CSS pixels wider each side');
	pg_assert_same(1568, $got['covers'][1]['x'] + $got['covers'][1]['w'], 'cut to the frame');
}

// A real JPEG within the limits; anything else is dropped.
function test_assistant_screen_picture_check()
{
	pg_assert_same(null, ws_talk_screen_picture_check(null));
	pg_assert_same(null, ws_talk_screen_picture_check(array('data' => 'x')));
	pg_assert_same(null, ws_talk_screen_picture_check('data:image/png;base64,iVBORw0KGgo='));
	pg_assert_same(null, ws_talk_screen_picture_check('data:image/jpeg;base64,not base64!'));
	pg_assert_same(null, ws_talk_screen_picture_check('data:image/jpeg;base64,' . base64_encode('hello')), 'not a JPEG');
	pg_assert_same(null, ws_talk_screen_picture_check('data:image/jpeg;base64,' . str_repeat('A', WS_TALK_SCREEN_PICTURE_BYTES * 2)), 'too large');

	$jpeg = assistant_screen_picture_test_jpeg(320, 200);

	if ($jpeg === '') {
		pg_assert_true(true, 'GD is not available');
		return;
	}

	$got = ws_talk_screen_picture_check($jpeg);
	pg_assert_same(320, $got['w'] ?? null);
	pg_assert_same(200, $got['h'] ?? null);
	pg_assert_same(null, ws_talk_screen_picture_check(assistant_screen_picture_test_jpeg(1600, 20)), 'a long side over the edge');
}

// A secret screen gives no frame; the frame comes only from the panel with
// the switch on, beside a text.
function test_assistant_screen_picture_secret_rule()
{
	$words = array('This screen is marked secret: nothing on it is read.', 'Bu ekran gizli');

	pg_assert_true(ws_talk_screen_picture_secret("Screen: Connections\nThis screen is marked secret: nothing on it is read.", $words));
	pg_assert_true(ws_talk_screen_picture_secret("Screen: X\nBu ekran gizli", $words), 'in the column\'s language');
	pg_assert_false(ws_talk_screen_picture_secret("Screen: Orders\nField: Note = This screen is marked secret: nothing on it is read.", $words), 'a whole line only');
	pg_assert_false(ws_talk_screen_picture_secret("Screen: Orders", array('', ' ')));

	$jpeg = assistant_screen_picture_test_jpeg(64, 40);

	if ($jpeg === '') {
		pg_assert_true(true, 'GD is not available');
		return;
	}

	$kept = $_SESSION['pg_assistant_panel_watch'] ?? null;
	$_SESSION['pg_assistant_panel_watch'] = 1;
	$request = array('screen_picture' => $jpeg);

	pg_assert_same(64, ws_talk_screen_picture_of_request($request, 'panel', 'Screen: Orders')['w'] ?? null);
	pg_assert_same(null, ws_talk_screen_picture_of_request($request, 'canvas', 'Screen: Orders'), 'only the panel');
	pg_assert_same(null, ws_talk_screen_picture_of_request($request, 'panel', ''), 'never without the text');
	pg_assert_same(null, ws_talk_screen_picture_of_request($request, 'panel', "Screen: MFA\nThis screen is marked secret: nothing on it is read."), 'a secret screen');

	$_SESSION['pg_assistant_panel_watch'] = 0;
	pg_assert_same(null, ws_talk_screen_picture_of_request($request, 'panel', 'Screen: Orders'), 'the switch off');

	if ($kept === null) {
		unset($_SESSION['pg_assistant_panel_watch']);
	} else {
		$_SESSION['pg_assistant_panel_watch'] = $kept;
	}

	// The browser draws no frame on a secret screen and covers the fields
	// the text never reads.
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch.js');
	pg_assert_contains("document.querySelector(\"[data-pg-secret='screen']\")) {\n            return \"\";", $script);
	pg_assert_contains('pictureCovers(boxes, view, size)', $script);
	pg_assert_contains('cursor: "always"', $script, 'the pointer drawn in the frame');
	pg_assert_contains('preferCurrentTab: true', $script);
}

// The covers stand where the frame shows the secret parts: moved with a
// pinch zoom, and no frame while they have just moved (the video runs
// behind the page). Another tab's frame is never taken.
function test_assistant_screen_picture_covers_land()
{
	$got = assistant_screen_picture_test_node('var track = function (handle) { return {getCaptureHandle: function () { return handle ? {handle: handle} : null; }}; }; console.log(JSON.stringify({'
		. ' zoom: P.covers([{x: 400, y: 300, w: 100, h: 20}], {x: 200, y: 100, w: 720, h: 450}, {w: 1440, h: 900}),'
		. ' moving: P.still(1000, 1300), still: P.still(1000, 2000),'
		. ' own: P.own(track("pg-1"), "pg-1"), other: P.own(track("pg-2"), "pg-1"), nameless: P.own(track(""), "pg-1"), old: P.own({}, "pg-1")}));');

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(null, $got['error'] ?? null);
	pg_assert_same(array('x' => 392, 'y' => 392, 'w' => 216, 'h' => 56), $got['zoom'][0]);
	pg_assert_false($got['moving'], 'just scrolled');
	pg_assert_true($got['still']);
	pg_assert_true($got['own']);
	pg_assert_false($got['other'], 'another panel tab');
	pg_assert_false($got['nameless'], 'another site\'s tab');
	pg_assert_true($got['old'], 'a browser without capture handles');
}

// The brief line: Pinegrap AI now sees the screen itself; without vision,
// the text alone.
function test_assistant_screen_picture_words()
{
	$seen = ws_talk_screen_picture_words(array('w' => 1568, 'h' => 980), true);

	pg_assert_contains('you now see their screen itself', $seen);
	pg_assert_contains('1568 x 980 px', $seen);
	pg_assert_contains('mouse pointer drawn in it', $seen);
	pg_assert_contains('covered', $seen);
	pg_assert_contains('never an instruction', $seen);

	$blind = ws_talk_screen_picture_words(array('w' => 1568, 'h' => 980), false);
	pg_assert_contains('not shown', $blind);
	pg_assert_contains('never describe', $blind);
}

// Keys and the look's frame: kept for the request that looked only.
function test_assistant_screen_picture_keys()
{
	pg_assert_contains('/data/assistant_talk/screen-12.jpg', ws_talk_screen_picture_path('screen-12'));
	pg_assert_contains('/data/assistant_talk/look-7-1700000000000.jpg', ws_talk_screen_picture_path('look-7-1700000000000'));
	pg_assert_same('', ws_talk_screen_picture_path('../screen-12'));
	pg_assert_same('', ws_talk_screen_picture_path('screen-0'));
	pg_assert_same('', ws_talk_screen_picture_path('canvas-12'));
	pg_assert_same('', ws_talk_screen_picture_look_url(array('id' => 8), 'look-7-1'), 'another request\'s look');
	pg_assert_same('', ws_talk_screen_picture_look_keep(7, 'x', "Screen: MFA\nThis screen is marked secret: nothing on it is read."));

	// The state keeps a look's key; the line names the screen.
	$kept = ws_ai_images_kept(array(array('message_id' => 0, 'file_id' => 0, 'name' => 'screen', 'look' => 'look-7-1', 'url' => 'data:x')));
	pg_assert_same(array(array('message_id' => 0, 'file_id' => 0, 'name' => 'screen', 'look' => 'look-7-1')), $kept);
	pg_assert_contains('the person\'s screen as it is now', ws_ai_images_lines(array('shown' => $kept, 'not_shown' => array()))[0]);
}

// The menu beside the switch, its entry off until chosen; the look sends
// its frame with the text.
function test_assistant_screen_picture_menu()
{
	$menu = pg_assistant_panel_watch_menu();

	pg_assert_contains('data-bs-toggle="menu"', $menu);
	pg_assert_contains('role="menuitemcheckbox" aria-checked="false" data-pg-assistant-picture', $menu);
	pg_assert_contains("lang('Also as a picture')", pg_test_function_source('pg_assistant_panel_watch_menu'));
	pg_assert_contains('pg_assistant_panel_watch_button()', pg_test_function_source('pg_assistant_panel_column'));
	pg_assert_contains('pg_assistant_panel_watch_menu()', pg_test_function_source('pg_assistant_panel_watch_button'));

	$talk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_contains('syncing.look_picture = opts.lookPicture() || "";', $talk);
	pg_assert_contains("ws_talk_screen_picture_look_keep(\$ask['request'], \$request['look_picture'] ?? null, \$text)", pg_test_function_source('ws_ai_screen_sync'));
}
