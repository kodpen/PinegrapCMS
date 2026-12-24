<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the server's own fetch of a canvas's font files
 * (includes/fn/image_font_fetch.php): the faces a document names and which
 * of them may be asked for, the addresses called, the limits and the time,
 * the wait after a failure, and the places that call it. No request leaves
 * the test: the caller of the service is handed in.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/image_font_fetch.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_font_fetch.php');
}

/**
 * A folder of the test's own and a service that answers a stylesheet and a
 * font, or what $answer says; the addresses asked are in $calls.
 *
 * @param array         $calls
 * @param callable|null $answer (url) => array ok, status, body; null for the usual one
 * @return array the options of pg_image_font_fetch_doc()
 */
function image_font_fetch_options(&$calls, $answer = null)
{
	$dir = sys_get_temp_dir() . '/pg_font_fetch_' . bin2hex(random_bytes(6));

	return array(
		'dir'   => $dir,
		'state' => $dir . '.json',
		'get'   => function ($url, $options) use (&$calls, $answer) {
			$calls[] = array('url' => $url) + $options;
			$given = $answer ? call_user_func($answer, $url) : null;

			if ($given !== null) {
				return $given;
			}

			return array('ok' => true, 'status' => 200, 'body' => (strpos($url, 'https://fonts.googleapis.com/') === 0)
				? "src: url(https://fonts.gstatic.com/s/a/v1/a.ttf) format('truetype');" : "\x00\x01\x00\x00font");
		},
	);
}

/**
 * The test's folder and notes removed.
 *
 * @param array $options
 */
function image_font_fetch_clean($options)
{
	array_map('unlink', (array) glob($options['dir'] . '/*'));
	@rmdir($options['dir']);
	@unlink($options['state']);
}

/**
 * A document with one text layer for each font given.
 *
 * @param array $fonts
 * @return array
 */
function image_font_fetch_doc(...$fonts)
{
	return array('artboard' => array('width' => 100, 'height' => 60), 'layers' => array_map(function ($font) {
		return array('type' => 'text', 'text' => 'Ab', 'font' => $font, 'weight' => 400);
	}, $fonts));
}

// Only a family of the catalogue, in its spelling, and a weight of whole
// hundreds; every scene is read, a hidden or empty text is not.
function test_image_font_faces()
{
	$known = array('inter' => 'Inter', 'open sans' => 'Open Sans');
	$text = function ($font, $more = array()) {
		return $more + array('type' => 'text', 'text' => 'Ab', 'font' => $font);
	};
	$doc = array(
		'layers' => array(
			$text('g:inter', array('weight' => 700)),
			$text('g:Inter', array('weight' => 700)),
			$text('g:Inter', array('weight' => 650)),
			$text('g:Inter', array('weight' => 1000)),
			$text('g:Inter', array('weight' => '600')),
			$text('g:No Such Family'),
			$text('g:Inter&family=Evil'),
			$text('https://evil.example/a.ttf'),
			$text('g:https://evil.example/a.ttf'),
			$text('sans'),
			$text(array('g:Inter')),
			$text('g:Inter', array('hidden' => true)),
			$text('g:Inter', array('text' => " \n")),
			array('type' => 'rect', 'font' => 'g:Inter'),
			'x',
		),
		'scenes' => array(array('id' => 's2', 'layers' => array($text('g:Open Sans', array('italic' => true)))), 'x'),
	);
	$faces = pg_image_font_faces($doc, $known);

	pg_assert_same(array('inter-700.ttf', 'open-sans-400i.ttf'), array_column($faces, 'file'));
	pg_assert_same(array('Inter', 'Open Sans'), array_column($faces, 'family'), 'the catalogue\'s spelling');
	pg_assert_same($faces, pg_image_font_faces(json_decode(json_encode($doc)), $known), 'objects read as arrays');
	pg_assert_same(array(), pg_image_font_faces('x', $known), 'no document');
	pg_assert_same(array(), pg_image_font_faces($doc, array()), 'no catalogue, nothing');
}

// The address is the font service's, made from the catalogue's name; a file
// that is there is not asked for again.
function test_image_font_fetch_doc_once()
{
	$calls = array();
	$options = image_font_fetch_options($calls);
	$doc = image_font_fetch_doc('g:inter', 'g:Evil');

	pg_assert_same(1, pg_image_font_fetch_doc($doc, microtime(true) + 60, $options), 'one face fetched');
	pg_assert_same(array('https://fonts.googleapis.com/css2?family=Inter:wght@400', 'https://fonts.gstatic.com/s/a/v1/a.ttf'), array_column($calls, 'url'));
	pg_assert_same("\x00\x01\x00\x00font", (string) @file_get_contents($options['dir'] . '/inter-400.ttf'));
	pg_assert_same(array(262144, 16777216), array_column($calls, 'cap'), 'the sizes');
	pg_assert_same(array(15, 30), array_column($calls, 'timeout'), 'the times');

	pg_assert_same(0, pg_image_font_fetch_doc($doc, microtime(true) + 60, $options), 'nothing left to fetch');
	pg_assert_same(2, count($calls), 'no call');
	pg_assert_false(is_file($options['state']), 'no note without a failure');
	image_font_fetch_clean($options);

	$calls = array();
	pg_assert_same(0, pg_image_font_fetch_doc(image_font_fetch_doc('g:Roboto'), microtime(true) + 60, $options), 'a bundled face');
	pg_assert_same(array(), $calls);
}

// The time left cuts the action's limits, and none is started without it.
function test_image_font_fetch_doc_time()
{
	$calls = array();
	$options = image_font_fetch_options($calls);

	pg_assert_same(0, pg_image_font_fetch_doc(image_font_fetch_doc('g:Inter'), microtime(true) + 1, $options));
	pg_assert_same(array(), $calls, 'too late to start');
	pg_assert_false(is_file($options['state']), 'not a failure');

	pg_image_font_fetch_doc(image_font_fetch_doc('g:Inter'), microtime(true) + 8.5, $options);
	pg_assert_same(array(8, 8), array_column($calls, 'timeout'));
	image_font_fetch_clean($options);
}

// A stylesheet that names another host, and bytes that are no font, are
// not taken; the face is left alone for a while, the others are not.
function test_image_font_fetch_doc_face_fails()
{
	$calls = array();
	$options = image_font_fetch_options($calls, function ($url) {
		return (strpos($url, 'family=Inter') !== false) ? array('ok' => true, 'status' => 200, 'body' => "src: url(https://evil.example/a.ttf) format('truetype');") : null;
	});
	$doc = image_font_fetch_doc('g:Inter', 'g:Lato');

	pg_assert_same(1, pg_image_font_fetch_doc($doc, microtime(true) + 60, $options), 'the other face is fetched');
	pg_assert_false(in_array('https://evil.example/a.ttf', array_column($calls, 'url'), true), 'no other host');
	pg_assert_true(is_file($options['dir'] . '/lato-400.ttf'));

	$calls = array();
	pg_image_font_fetch_doc($doc, microtime(true) + 60, $options);
	pg_assert_same(array(), $calls, 'no call on the next run');
	image_font_fetch_clean($options);

	$options = image_font_fetch_options($calls, function ($url) {
		return (strpos($url, 'gstatic') !== false) ? array('ok' => true, 'status' => 200, 'body' => '<html>') : null;
	});
	pg_assert_same(0, pg_image_font_fetch_doc(image_font_fetch_doc('g:Inter'), microtime(true) + 60, $options), 'no font in the answer');
	pg_assert_same(array(), glob($options['dir'] . '/*'), 'nothing kept');
	image_font_fetch_clean($options);
}

// No answer from the service: one call, and no face is asked for until the
// wait is over; a face fetched then clears the notes.
function test_image_font_fetch_doc_service_fails()
{
	$calls = array();
	$down = true;
	$options = image_font_fetch_options($calls, function () use (&$down) {
		return $down ? array('ok' => false, 'status' => 0, 'body' => '') : null;
	});
	$doc = image_font_fetch_doc('g:Inter', 'g:Lato');

	pg_assert_same(0, pg_image_font_fetch_doc($doc, microtime(true) + 60, $options));
	pg_assert_same(1, count($calls), 'one call, not one a face');
	pg_image_font_fetch_doc(image_font_fetch_doc('g:Oswald'), microtime(true) + 60, $options);
	pg_assert_same(1, count($calls), 'another document waits too');

	$down = false;
	$later = array('now' => time() + 3700) + $options;
	pg_assert_same(2, pg_image_font_fetch_doc($doc, microtime(true) + 60, $later), 'after the wait');
	pg_assert_same(array(), json_decode((string) @file_get_contents($options['state']), true), 'the notes are cleared');
	image_font_fetch_clean($options);
}

function test_image_font_wait()
{
	$notes = pg_image_font_note(array(), 'a.ttf', 1000);

	pg_assert_true(pg_image_font_waits($notes, 'a.ttf', 1000 + 3599), 'an hour');
	pg_assert_false(pg_image_font_waits($notes, 'a.ttf', 1000 + 3600));
	pg_assert_false(pg_image_font_waits($notes, 'b.ttf', 1000), 'another face');

	$notes = pg_image_font_note($notes, 'a.ttf', 10000);
	pg_assert_true(pg_image_font_waits($notes, 'a.ttf', 10000 + 21599), 'then six');

	$notes = pg_image_font_note(pg_image_font_note($notes, 'a.ttf', 40000), 'a.ttf', 140000);
	pg_assert_true(pg_image_font_waits($notes, 'a.ttf', 140000 + 86399), 'then a day');
	pg_assert_false(pg_image_font_waits($notes, 'a.ttf', 140000 + 86400), 'never longer');
	pg_assert_true(pg_image_font_waits(pg_image_font_note(array(), '*', 1000), 'b.ttf', 1001), 'the service\'s note holds every face');
	pg_assert_false(pg_image_font_waits(pg_image_font_note(array(), '*', 5000), 'b.ttf', 100), 'a clock set back');
	pg_assert_same(array('b.ttf'), array_keys(pg_image_font_note(array('a.ttf' => array('at' => 1, 'tries' => 9)), 'b.ttf', 9000000)), 'an old note is dropped');
}

// The seconds a request may fetch in, a drawing's time kept free.
function test_image_font_request_time()
{
	pg_assert_same(10.0, pg_image_font_request_time(10, 8, 1000.0, 0, 1001.0), 'no limit: a minute');
	pg_assert_same(10.0, pg_image_font_request_time(10, 8, 1000.0, 300, 1001.0), 'a long limit: a minute too');
	pg_assert_same(7.0, pg_image_font_request_time(10, 8, 1000.0, 30, 1010.0), 'what is left of 30 s');
	pg_assert_same(0.0, pg_image_font_request_time(10, 8, 1000.0, 30, 1020.0), 'none');
}

// Before a request's own drawing: the faces are fetched where this server
// draws words, and nothing is asked where a browser draws them anyway.
function test_image_font_fetch_now()
{
	$calls = array();
	$options = image_font_fetch_options($calls);
	$doc = json_decode(json_encode(image_font_fetch_doc('g:Inter', 'g:Evil')));

	pg_assert_same(0, pg_image_font_fetch_now($doc, array('can' => array('shapes' => true, 'text' => false)) + $options), 'words are left to a browser');
	pg_assert_same(0, pg_image_font_fetch_now($doc, array('can' => array('shapes' => false, 'text' => true)) + $options), 'nothing is drawn here');
	pg_assert_same(array(), $calls, 'no call');

	pg_assert_same(1, pg_image_font_fetch_now($doc, array('can' => array('shapes' => true, 'text' => true)) + $options), 'fetched');
	pg_assert_same('https://fonts.googleapis.com/css2?family=Inter:wght@400', $calls[0]['url']);
	pg_assert_true($calls[0]['timeout'] <= 10, 'ten seconds at most');
	image_font_fetch_clean($options);
}

// A visitor's request never fetches: only the editor's action, the job's
// row, an agent's save and the writer of a drawing name the fetch, and the
// renderer does not.
function test_image_font_fetch_callers()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if ((substr($file->getFilename(), -4) === '.php') && (strpos((string) file_get_contents($file->getPathname()), 'pg_image_font_fetch') !== false)) {
			$found[] = $file->getFilename();
		}
	}

	sort($found);
	pg_assert_same(array('canvas_draw.php', 'image_editor.php', 'image_font_fetch.php', 'picture_drawing.php', 'picture_server_draw.php'), $found);
	pg_assert_contains('pg_image_font_fetch_now($doc)', pg_test_function_source('ws_canvas_draw_now'), 'one time rule for every request');
	pg_assert_contains('pg_image_font_fetch(', pg_test_function_source('pg_image_editor_action_font'));
	pg_assert_false(strpos(pg_test_function_source('pg_image_editor_action_font'), 'pg_curl_run('), 'one fetch, not two');
}
