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
	pg_assert_same('q is the words to search Openverse for.', $got['error']);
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
