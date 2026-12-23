<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Bug hunt tests for the assistants' free photos on a canvas
 * (includes/workspace/canvas_ai_photos.php): the search's arguments when
 * the model sends something other than text, and a design edit's picture
 * that names a photo's internal file to copy it past the answer's limit.
 * No network: every case here is refused or read before a source is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

// Runs $call and returns what it returned with the PHP notices it raised.
function canvas_ai_photos_hunt_quiet($call)
{
	$raised = array();

	set_error_handler(function ($no, $text) use (&$raised) {
		$raised[] = $text;

		return true;
	});

	try {
		$result = call_user_func($call);
	} finally {
		restore_error_handler();
	}

	return array($result, $raised);
}

// A q or source that is not text (a list the model sent) is refused, never
// searched as the word "Array" with a PHP warning.
function test_canvas_ai_photos_hunt_search_args_not_text()
{
	list($got, $raised) = canvas_ai_photos_hunt_quiet(function () {
		return ws_canvas_ai_photo_search_args(array('q' => array('pine', 'cone')));
	});

	pg_assert_same(array(), $raised, 'no PHP warning');
	pg_assert_same('q is the words to search the free photos for.', $got['error']);
	pg_assert_same('', $got['q']);

	list($got, $raised) = canvas_ai_photos_hunt_quiet(function () {
		return ws_canvas_ai_photo_search_args(array('source' => array('unsplash'), 'q' => 'pine'));
	});

	pg_assert_same(array(), $raised, 'no PHP warning');
	pg_assert_same('source is openverse or unsplash.', $got['error']);

	list($got, $raised) = canvas_ai_photos_hunt_quiet(function () {
		return ws_canvas_ai_photo_search_args(array('source' => 'unsplash', 'q' => array('x')));
	});

	pg_assert_same(array(), $raised, 'no PHP warning');
	pg_assert_same('', $got['error'], 'Unsplash without words lists its popular photos');
	pg_assert_same('', $got['q']);

	// A number is text enough to search for.
	pg_assert_same('2026', ws_canvas_ai_photo_search_args(array('q' => 2026))['q']);
}

// A design edit's other operations may not name a photo's internal file
// ("photo:n"): that copied an already-found photo onto the canvas without
// counting it, past WS_CANVAS_AI_PHOTOS.
function test_canvas_ai_photos_hunt_edit_internal_file()
{
	$photo = array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'a1b2c3d4-0000-4000-8000-00000000000f');
	$ops = array($photo);

	for ($i = 0; $i < 10; $i++) {
		$ops[] = array('op' => 'add', 'type' => 'picture', 'file' => 'photo:0');
	}

	$got = ws_canvas_ai_photo_edit_ops($ops, 0);

	pg_assert_same('Operation 1: file "photo:0" is not a file; add a free photo with type photo, source and id. Nothing was changed.', $got['error']);
	pg_assert_same(array(), $got['operations']);

	// Refused the same way when the edit adds no photo of its own.
	$got = ws_canvas_ai_photo_edit_ops(array(array('op' => 'add', 'type' => 'picture', 'file' => 'photo:3')), 0);

	pg_assert_contains('Operation 0: file "photo:3" is not a file', $got['error']);

	// A picture of the channel's own files is left alone.
	$plain = array(array('op' => 'add', 'type' => 'picture', 'file' => 'logo.png'));
	$got = ws_canvas_ai_photo_edit_ops($plain, 0);

	pg_assert_same('', $got['error']);
	pg_assert_same($plain, $got['operations']);
}
