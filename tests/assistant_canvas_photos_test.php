<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the free photos both assistants add to a canvas
 * (includes/workspace/canvas_ai_photos.php): an add of type photo checked
 * for its source and id, the six photos an answer, the refusals told to the
 * assistant, the open canvas's picture step with its credit and alt text,
 * a design's photo turned into the picture the photo route places, the
 * search's arguments, Pinegrap AI's find_photos and Claude's own route. No
 * network: every refusal here comes before a source is asked.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php');

// A canvas with one text layer, scope Canvas, as the work file keeps it.
function assistant_canvas_photos_asked()
{
	$layers = array(array('id' => 'l1', 'kind' => 'text', 'name' => 'Title', 'box' => array(0, 0, 10, 10), 'text' => '', 'fill' => ''));

	return ws_talk_canvas_asked_of(ws_talk_canvas_check(array('size' => array('w' => 800, 'h' => 600), 'scope' => 'canvas', 'layers' => $layers))['outline']);
}

// An Openverse and an Unsplash photo as their sources' records.
function assistant_canvas_photos_openverse()
{
	return ws_canvas_photo_openverse_record(array(
		'id' => 'A1B2C3D4-0000-4000-8000-00000000000F', 'title' => 'Pine cone', 'creator' => 'Ada', 'creator_url' => 'https://example.org/ada',
		'license' => 'CC0', 'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/', 'foreign_landing_url' => 'https://example.org/page',
		'url' => 'https://elsewhere.example/raw.jpg', 'width' => 4000, 'height' => 3000,
	));
}

function assistant_canvas_photos_unsplash()
{
	return ws_canvas_photo_unsplash_record(array(
		'id' => 'Ab_9-x', 'width' => 6000, 'height' => 4000, 'alt_description' => 'a pine forest',
		'urls' => array('regular' => 'https://images.unsplash.com/photo-1?w=1080', 'small' => 'https://images.unsplash.com/photo-1?w=400'),
		'links' => array('html' => 'https://unsplash.com/photos/Ab_9-x', 'download_location' => 'https://api.unsplash.com/photos/Ab_9-x/download?ixid=1'),
		'user' => array('name' => 'Grace', 'links' => array('html' => 'https://unsplash.com/@grace')),
	));
}

// The source and id's shape: the open canvas's check takes a photo and
// refuses a bad one whole.
function test_assistant_canvas_photos_shape()
{
	$asked = assistant_canvas_photos_asked();
	$good = ws_talk_canvas_ops_check(array(array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'a1b2', 'x' => 10, 'y' => 20, 'w' => 300, 'name' => 'Cone')), $asked);

	pg_assert_same(true, $good['ok'], (string) $good['error']);
	pg_assert_same('photo', $good['operations'][0]['type']);

	$bad = array(
		array(array('op' => 'add', 'type' => 'photo', 'id' => 'a1b2'), 'source openverse or unsplash'),
		array(array('op' => 'add', 'type' => 'photo', 'source' => 'flickr', 'id' => 'a1b2'), 'source openverse or unsplash'),
		array(array('op' => 'add', 'type' => 'photo', 'source' => 'openverse'), 'takes id'),
		array(array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => '  '), 'takes id'),
		array(array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => str_repeat('a', 98)), 'takes id'),
		array(array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 7), 'takes id'),
		array(array('op' => 'add', 'type' => 'image', 'file_id' => 7, 'source' => 'openverse'), 'use type photo'),
		array(array('op' => 'style', 'layer' => 'l1', 'source' => 'openverse'), '"source" is not a field of style'),
	);

	foreach ($bad as $case) {
		$got = ws_talk_canvas_ops_check(array($case[0]), $asked);
		pg_assert_same(false, $got['ok'], json_encode($case[0]));
		pg_assert_contains($case[1], $got['error'], json_encode($case[0]));
		pg_assert_contains('Nothing was changed.', $got['error']);
	}

	pg_assert_same('', ws_canvas_ai_photo_fault(array('source' => 'unsplash', 'id' => 'Ab_9-x')));
	pg_assert_same(true, ws_canvas_ai_photo_is(array('op' => 'add', 'type' => 'photo')));
	pg_assert_same(false, ws_canvas_ai_photo_is(array('op' => 'add', 'type' => 'image')));
	pg_assert_same(2, ws_canvas_ai_photo_count(array(array('op' => 'add', 'type' => 'photo'), array('op' => 'remove', 'layer' => 'l1'), array('op' => 'add', 'type' => 'photo'))));
}

// Six photos an answer, with the reason.
function test_assistant_canvas_photos_limit()
{
	pg_assert_same(6, WS_CANVAS_AI_PHOTOS);
	pg_assert_same('', ws_canvas_ai_photo_room(0, 6));
	pg_assert_same('', ws_canvas_ai_photo_room(5, 1));
	pg_assert_same('', ws_canvas_ai_photo_room(6, 0), 'a call without photos always fits');

	$past = ws_canvas_ai_photo_room(4, 3);
	pg_assert_contains('at most 6 photos', $past);
	pg_assert_contains('has added 4', $past);
	pg_assert_contains('add at most 2 more', $past);
	pg_assert_contains('Nothing was changed.', $past);
	pg_assert_contains('add no more', ws_canvas_ai_photo_room(6, 1));

	// The open canvas: refused before any source is asked.
	$state = array('photos' => 6);
	$ops = array(array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'a1b2'));
	$steps = ws_talk_canvas_photo_steps(array('id' => 0), $state, $ops);
	pg_assert_contains('add no more', $steps['error']);

	// A design: the same room, and seven in one call refused whole.
	$seven = array_fill(0, 7, array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'a1b2'));
	pg_assert_contains('at most 6 photos', ws_canvas_ai_photo_edit_ops($seven, 0)['error']);
	pg_assert_contains('has added 5', ws_canvas_ai_photo_edit_ops(array($ops[0], $ops[0]), 5)['error']);

	// The open canvas's work file keeps the count beside the steps.
	$run = pg_test_function_source('ws_talk_canvas_ops_keep');
	pg_assert_contains('ws_canvas_ai_photo_room(', $run);
	pg_assert_contains("\$file['photos']", $run);
}

// The refusals the assistant is told.
function test_assistant_canvas_photos_refusals()
{
	$op = array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'zz');

	pg_assert_same('Operation 2: the photo "zz" is not a photo of openverse the canvas takes; take an id from the photo search. Nothing was changed.', ws_canvas_ai_photo_refusal('missing', 2, $op));
	pg_assert_contains('busy', ws_canvas_ai_photo_refusal('busy', 0, $op));
	pg_assert_contains('did not answer', ws_canvas_ai_photo_refusal('down', 0, $op));
	pg_assert_contains('Unsplash is not set up', ws_canvas_ai_photo_refusal('nokey', 0, $op));

	// A design's bad photo is refused before anything is asked.
	$edit = ws_canvas_ai_photo_edit_ops(array(array('op' => 'remove', 'layer' => 'l1'), array('op' => 'add', 'type' => 'photo', 'source' => 'openverse')), 0);
	pg_assert_contains('Operation 1: type photo takes id', $edit['error']);
	pg_assert_contains('Nothing was changed.', $edit['error']);

	// Edits without photos pass untouched.
	$plain = array(array('op' => 'text', 'layer' => 'l1', 'text' => 'Q4'));
	pg_assert_same(array('error' => '', 'operations' => $plain, 'found' => array()), ws_canvas_ai_photo_edit_ops($plain, 6));
}

// The open canvas's step: a picture as the Photos panel's pick makes it.
function test_assistant_canvas_photos_step()
{
	$op = array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'a1b2', 'x' => 10, 'w' => 300, 'name' => 'Cone');
	$open = ws_canvas_ai_photo_step($op, 'openverse', assistant_canvas_photos_openverse());

	pg_assert_same('image', $open['type'], 'a picture step the canvas already runs');
	pg_assert_same(array(10, 300, 'Cone'), array($open['x'], $open['w'], $open['name']));
	pg_assert_same(array(4000, 3000), $open['natural']);
	pg_assert_same(false, isset($open['src']), 'the canvas reads an Openverse photo\'s pixels itself');
	pg_assert_contains('/thumb/?full_size=true', $open['photo']['full']);
	pg_assert_same(array('openverse', 'Ada', 'cc0'), array($open['credit']['source'], $open['credit']['creator'], $open['credit']['license']), 'the credit carried');
	pg_assert_same(array('Pine cone', 'Pine cone'), array($open['alt'], $open['fileName']), 'the alt text and the file\'s name');
	pg_assert_same(false, isset($open['source']) || isset($open['id']), 'no photo fields the canvas does not know');

	$un = ws_canvas_ai_photo_step(array('op' => 'add', 'type' => 'photo', 'source' => 'unsplash', 'id' => 'Ab_9-x'), 'unsplash', assistant_canvas_photos_unsplash());
	pg_assert_same('https://images.unsplash.com/photo-1?w=1080', $un['src'], 'Unsplash keeps its address');
	pg_assert_same(array('unsplash', 'Grace'), array($un['credit']['source'], $un['credit']['name']));
	pg_assert_same('a pine forest', $un['alt']);
	pg_assert_same(false, isset($un['fileName']));
}

// A free photo of another source: the server keeps its file; an open canvas,
// whose browser may ask only Openverse for pixels, refuses it with a way on.
function test_assistant_canvas_photos_other_source()
{
	$op = array('op' => 'add', 'type' => 'photo', 'source' => 'openverse', 'id' => 'some-longer-source-name-of-thirty:' . str_repeat('a', 63));
	pg_assert_same(PG_PHOTO_ROUTE_ID, strlen($op['id']));
	pg_assert_same('', ws_canvas_ai_photo_fault($op), 'a source and an id as long as they may be');

	$found = function ($full, $source = 'openverse') {
		return array(3 => array('source' => $source, 'record' => array('id' => 'x', 'full' => $full), 'key' => ''));
	};
	pg_assert_same('', ws_canvas_ai_photo_unread($found('https://api.openverse.org/v1/images/a/thumb/?full_size=true')));
	pg_assert_same('', ws_canvas_ai_photo_unread($found('', 'unsplash')));
	$why = ws_canvas_ai_photo_unread($found('https://cdn.pixabay.com/a.jpg'));
	pg_assert_contains('Operation 3: ', $why);
	pg_assert_contains('openverse:', $why, 'which photo to take instead');
	pg_assert_contains('Nothing was changed.', $why);
	pg_assert_contains('ws_canvas_ai_photo_unread($found[\'found\'])', pg_test_function_source('ws_talk_canvas_photo_steps'));
}

// A design's photo becomes the picture the photo route places.
function test_assistant_canvas_photos_design()
{
	$found = array(1 => array('source' => 'unsplash', 'record' => assistant_canvas_photos_unsplash(), 'key' => 'k'));
	$pictures = ws_canvas_ai_photo_pictures($found, false);

	pg_assert_same(ws_canvas_photo_picture('unsplash', assistant_canvas_photos_unsplash(), array()), $pictures[1], 'as POST messages/{id}/canvas/photo builds it');

	$resolve = ws_canvas_ai_photo_resolver($pictures, function ($op) {
		return array('id' => 9, 'from' => 'files');
	});
	pg_assert_same($pictures[1], $resolve(array('file' => 'photo:1')));
	pg_assert_same(null, $resolve(array('file' => 'photo:4')));
	pg_assert_same(array('id' => 9, 'from' => 'files'), $resolve(array('file_id' => 9)), 'another picture is the channel\'s file');

	$run = pg_test_function_source('ws_canvas_ai_tool_run');
	pg_assert_contains('ws_canvas_ai_photo_edit_ops(', $run);
	pg_assert_true(strpos($run, 'ws_canvas_ai_photo_pictures($photos[\'found\'], false)') < strpos($run, 'ws_canvas_ai_photo_pictures($photos[\'found\'], true'), 'checked before anything is downloaded');
	pg_assert_contains('ws_canvas_ai_photo_added(', $run);
}

// The search's arguments, Pinegrap AI's tool and Claude's route.
function test_assistant_canvas_photos_search()
{
	pg_assert_same(array('error' => '', 'source' => 'openverse', 'q' => 'pine', 'page' => 1), ws_canvas_ai_photo_search_args(array('q' => ' pine ')));
	pg_assert_contains('q is the words', ws_canvas_ai_photo_search_args(array('source' => 'openverse'))['error']);
	pg_assert_same('', ws_canvas_ai_photo_search_args(array('source' => 'unsplash'))['error'], 'Unsplash lists its popular photos without words');
	pg_assert_contains('source is', ws_canvas_ai_photo_search_args(array('source' => 'flickr', 'q' => 'a'))['error']);
	pg_assert_contains('page is 1 to 50', ws_canvas_ai_photo_search_args(array('q' => 'a', 'page' => 51))['error']);
	pg_assert_same(array('error' => 'q is the words to search the free photos for.', 'code' => 'invalid'), ws_canvas_ai_photo_search(array('q' => '')));

	// A phrase that finds nothing is searched by fewer of its words, until
	// one finds a photo or a search fails.
	$log = array();
	$first = function ($finds) use (&$log) {
		$log = array();

		return ws_canvas_ai_photo_first(ws_canvas_photo_queries('scada control room'), function ($q) use ($finds, &$log) {
			$log[] = $q;

			return ($finds[$q] ?? array()) + array('error' => '', 'photos' => array(), 'more' => false);
		});
	};
	$found = $first(array('control room' => array('photos' => array('p'), 'more' => true)));
	pg_assert_same(array('control room', array('p'), true), array($found['q'], $found['photos'], $found['more']), 'q names the words that found them');
	pg_assert_same(array('scada control room', 'control room'), $log);
	pg_assert_same('scada control room', $first(array())['q'], 'none found: the words asked');
	pg_assert_same(4, count($log), 'four searches at most');
	pg_assert_same('busy', $first(array('scada control room' => array('error' => 'busy')))['error']);
	pg_assert_same(1, count($log), 'a search that fails starts no other');
	pg_assert_contains("(\$checked['source'] === 'openverse') && (\$checked['page'] === 1)", pg_test_function_source('ws_canvas_ai_photo_search'), 'a next page and Unsplash are asked as they are');

	pg_assert_true(in_array('find_photos', ws_ai_tool_names(), true));
	pg_assert_contains('ws_canvas_ai_photo_tool(', pg_test_function_source('ws_ai_tools'));
	pg_assert_contains("'find_photos'", pg_test_function_source('ws_ai_tool_run'));

	$tool = ws_canvas_ai_photo_tool(function ($name, $description, $properties, $required) {
		return array($name, $description);
	});
	pg_assert_same('find_photos', $tool[0]);
	pg_assert_contains('type photo, source and id', $tool[1]);
	pg_assert_contains('At most 6 photos', $tool[1]);
	pg_assert_contains('openverse (free photos of ' . pg_photo_route_source_names(), $tool[1], 'the sources are named, not Openverse alone');

	// "Cannot be searched for now" is told apart from "none was found".
	foreach (array('busy', 'down') as $error) {
		pg_assert_contains('cannot be searched for now', ws_canvas_ai_photo_search_refusal($error));
		pg_assert_contains('not that none was found', ws_canvas_ai_photo_search_refusal($error));
	}

	// Claude: its own route, named in its brief, its routine and the schema.
	$routes = array();

	foreach (ws_claude_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	$photos = $routes['workspace.claude.requests.canvas_photos'];
	pg_assert_contains('Pixabay', $photos['description'], 'the sources are named, not Openverse alone');
	pg_assert_same('string', $photos['returns']['q'] ?? '', 'the words that found the photos');
	pg_assert_same(array('GET', '/workspace/claude/requests/{id}/canvas-photos', 'workspace:read', false), array($photos['method'], $photos['path'], $photos['scope'], $photos['mcp']));
	pg_assert_true(in_array('workspace.claude.requests.canvas_photos', ws_api_claude_session_routes(), true), 'the asker\'s own session reaches it');

	foreach (array('workspace.claude.requests.canvas', 'workspace.claude.requests.canvas_steps') as $id) {
		pg_assert_contains('canvas-photos', $routes[$id]['description'] . json_encode($routes[$id]['params']), $id);
	}

	$outline = ws_talk_canvas_check(array('size' => array('w' => 800, 'h' => 600), 'scope' => 'canvas', 'layers' => array()))['outline'];
	$row = array('id' => 57, 'ai_state' => ws_talk_canvas_state($outline));
	pg_assert_contains('GET /workspace/claude/requests/57/canvas-photos', ws_talk_canvas_parts($row, true)[2]);
	pg_assert_contains('find_photos', ws_talk_canvas_parts($row, false)[2]);
	pg_assert_contains('type photo', ws_talk_canvas_ops_text());
	pg_assert_contains('canvas-photos', ws_claude_routine_text('', ''));
}

// The open canvas carries the credit and reads an Openverse photo's pixels
// before the job runs (pg_image_editor_assistant.js).
function test_assistant_canvas_photos_canvas()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js');

	pg_assert_contains("var PHOTO_KEEP = ['credit', 'alt', 'fileName'];", $js);
	pg_assert_contains('photoCarry(doc, op);', $js);
	pg_assert_contains("t('assistPhotoFailed')", $js);
	pg_assert_contains('this.assistPhotos(', $js);
	pg_assert_contains('talkToEnd(done);', $js, 'a job that waited keeps the talk\'s newest line in sight');
	pg_assert_true(strpos($js, 'replaceChild(done, waited)') < strpos($js, 'talkToEnd(done);'), 'scrolled once its box is in place');

	$strings = pg_image_editor_strings_assistant();
	pg_assert_same(true, isset($strings['assistPhotoFailed'], $strings['assistPhotoLoading']));
}

// #16579: a picture whose size was never stored is never sent as 1 x 1;
// the server measures it, else leaves natural out for the canvas to measure.
function test_assistant_canvas_photos_unknown_size()
{
	$asked = assistant_canvas_photos_asked();
	$unsized = function ($id) {
		return array('id' => $id, 'name' => 'lamp.jpg', 'url' => '/lamp.jpg', 'width' => 0, 'height' => 0);
	};
	$got = ws_talk_canvas_ops_check(array(array('op' => 'add', 'type' => 'image', 'file_id' => 5, 'w' => 300)), $asked, $unsized);

	pg_assert_same(true, $got['ok'], (string) $got['error']);
	pg_assert_same(false, isset($got['operations'][0]['natural']), 'no [1, 1] for an unknown size');
	pg_assert_same('/lamp.jpg', $got['operations'][0]['src']);

	pg_assert_same(array(800, 600), ws_talk_canvas_file_size(array('width' => 800, 'height' => 600), function () { return array(1, 1); }), 'a stored size is used');
	pg_assert_same(array(1024, 768), ws_talk_canvas_file_size(array('width' => 0, 'height' => 0), function () { return array(1024, 768); }), 'an unknown size is measured');
	pg_assert_same(null, ws_talk_canvas_file_size(array('width' => 0, 'height' => 0), function () { return null; }), 'not measurable: none');

	$record = assistant_canvas_photos_unsplash();
	$record['width'] = 0;
	pg_assert_same(false, isset(ws_canvas_ai_photo_step(array('op' => 'add', 'type' => 'photo'), 'unsplash', $record)['natural']), 'a photo of unknown size: none either');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_assistant.js');
	pg_assert_contains('assistMeasure(', $js, 'the canvas measures a picture sent without its size');
}

// In a talk a design reads the asker's Files, as the open canvas's steps do.
function test_assistant_canvas_photos_talk_files()
{
	$files = ws_talk_canvas_design_files(function ($id) {
		return ($id === 7) ? array('id' => 7, 'name' => 'store-home-lamp.jpg', 'url' => '/store-home-lamp.jpg', 'width' => 1200, 'height' => 800) : null;
	}, function ($name) {
		return ($name === 'store-home-lamp.jpg') ? 7 : 0;
	});

	pg_assert_same(7, $files(array('file_id' => 7))['id']);
	pg_assert_same(7, $files(array('file' => '/store-home-lamp.jpg'))['id'], 'by its address too');
	pg_assert_same(null, $files(array('file_id' => 8)));
	pg_assert_same(null, $files(array('file' => 'photo:0')), 'a photo is not a file');

	pg_assert_contains('the person who asked may open', ws_canvas_ai_picture_refusal(true));
	pg_assert_same(ws_canvas_edit_error_text('picture'), ws_canvas_ai_picture_refusal(false), 'a channel keeps its rule');

	$run = pg_test_function_source('ws_canvas_ai_tool_run');
	pg_assert_contains('ws_talk_canvas_design_files(', $run);
	pg_assert_contains('ws_canvas_ai_picture_refusal(', $run);
}

// Loading the assistants' canvas code never loads canvas_photos.php, whose
// gate ends a run without PG_API_ENTRY, PG_API_PANEL or PG_INIT_LOADED: the
// installer loads canvas_ai.php without them, and the upgrade stopped.
function test_assistant_canvas_photos_load_outside_a_request()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); require PG_FUNCTIONS_DIR . "/includes/workspace/canvas_ai_photos.php"; echo "loaded";';
	$out = array();
	$status = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out, $status);

	pg_assert_same('loaded', implode("\n", $out), 'the file loads where no request constant is defined');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_photos.php'), "\nrequire_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');") !== false, 'no require at load time');
}
