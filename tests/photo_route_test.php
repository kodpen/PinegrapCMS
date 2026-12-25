<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the free photo search of the Kodpen API
 * (includes/fn/photo_route.php): what a call carries and what it leaves
 * out, its own installation id, what each answer means, the waits kept in
 * the state file; and for the canvas's photo source over it: when Openverse
 * is asked itself and when it is not. No address is called: a stand-in
 * transport answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor_design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');

// A call's context: its own state file, a fixed time, a transport that takes
// $answers in turn (the last one again) and records each call, and a sleep
// that only records.
function photo_route_test_context(array $answers, array &$calls, array &$slept = array())
{
	$path = sys_get_temp_dir() . '/pg_photo_route_test_' . bin2hex(random_bytes(6)) . '.json';
	register_shutdown_function(function () use ($path) {
		@unlink($path);
	});

	return array(
		'now'       => 1766000000,
		'path'      => $path,
		'url'       => 'https://api.example.test/v1/photos/search',
		'version'   => '2026.11.0',
		'sleep'     => function ($seconds) use (&$slept) {
			$slept[] = $seconds;
		},
		'transport' => function ($method, $url, $options) use ($answers, &$calls) {
			$answer = $answers[min(count($calls), count($answers) - 1)];
			$calls[] = array('method' => $method, 'url' => $url, 'options' => $options);

			return $answer + array('status' => 0, 'body' => '', 'headers' => '', 'content_type' => '');
		},
	);
}

// A photo as the API answers it.
function photo_route_test_photo(array $over = array())
{
	return $over + array(
		'source' => 'openverse', 'source_name' => 'Openverse', 'id' => '43db44dd-1890-460e-8d92-89958980d8da',
		'title' => 'Control room desk', 'creator' => 'Ada', 'creator_url' => 'https://example.com/ada',
		'license' => 'cc0', 'license_name' => 'CC0', 'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
		'page' => 'https://example.com/photo', 'thumb' => 'https://thumbs.example/t.jpg', 'full' => 'https://api.openverse.org/f.jpg',
		'width' => 1600, 'height' => 900, 'keep' => 'copy', 'credit_required' => false,
	);
}

// The same of another source.
function photo_route_test_pixabay(array $over = array())
{
	return $over + photo_route_test_photo(array(
		'source' => 'pixabay', 'source_name' => 'Pixabay', 'id' => '195893', 'title' => 'blossom, bloom, flower', 'license' => 'pixabay',
		'license_name' => 'Pixabay Content License', 'thumb' => 'https://cdn.pixabay.com/photo/195893_150.jpg', 'full' => 'https://cdn.pixabay.com/photo/195893_1280.jpg',
	));
}

/**
 * What goes out: the words, who picks and the page; the installation id and
 * the version. Never the site, a key or a cookie.
 */
function test_photo_route_request()
{
	$calls = array();
	$read = pg_photo_route_search('control room', 2, photo_route_test_context(array(array('status' => 200, 'body' => '{"photos":[],"more":false}')), $calls));

	pg_assert_same('ok', $read['result']);
	pg_assert_same('POST', $calls[0]['method'], 'the words are in no address');
	pg_assert_same(array('q' => 'control room', 'chooser' => 'assistant', 'page' => 2), json_decode($calls[0]['options']['body'], true));

	$options = $calls[0]['options'];
	$names = array_map(function ($line) {
		return strtolower(strstr($line, ':', true));
	}, $options['headers']);
	pg_assert_same(array('accept', 'content-type', 'x-pinegrap-install'), $names, 'no site, no environment, no key, no cookie');
	pg_assert_same(1, preg_match('/^X-Pinegrap-Install: [0-9a-f]{32}$/', $options['headers'][2]));
	pg_assert_same(array('Pinegrap/2026.11.0', 12, 0), array($options['user_agent'], $options['timeout'], $options['follow']));

	$calls = array();
	pg_photo_route_search(str_repeat('ş', 250), 1, photo_route_test_context(array(array('status' => 200, 'body' => '{}')), $calls));
	pg_assert_same(200, mb_strlen(json_decode($calls[0]['options']['body'], true)['q']), 'the words are cut to what it takes');

	$calls = array();
	pg_photo_route_use('openverse', 'abc', photo_route_test_context(array(array('status' => 200, 'body' => '{"photo":{}}')), $calls));
	pg_assert_same(array('source' => 'openverse', 'id' => 'abc'), json_decode($calls[0]['options']['body'], true));
}

/**
 * The installation id is made once, for photo searches alone.
 */
function test_photo_route_own_installation_id()
{
	$calls = array();
	$context = photo_route_test_context(array(array('status' => 200, 'body' => '{"photos":[]}')), $calls);
	pg_problem_report_state_write(array('install_id' => str_repeat('a', 32), 'feedback_id' => str_repeat('b', 32), 'last_sent' => 5), $context['path']);

	pg_photo_route_search('a', 1, $context);
	pg_photo_route_search('b', 1, $context);
	$state = pg_problem_report_state_read($context['path']);

	pg_assert_same($calls[0]['options']['headers'][2], $calls[1]['options']['headers'][2], 'the same id on the next search');
	pg_assert_contains($state['photos_id'], $calls[0]['options']['headers'][2]);
	pg_assert_false(in_array($state['photos_id'], array('', $state['install_id'], $state['feedback_id']), true), 'neither the report\'s nor feedback\'s');
	pg_assert_same(array(str_repeat('a', 32), str_repeat('b', 32), 5), array($state['install_id'], $state['feedback_id'], $state['last_sent']), 'theirs stay');
	pg_assert_same('', pg_problem_report_state_normalize(array('photos_id' => 'not hex'))['photos_id']);
}

/**
 * What each answer means.
 */
function test_photo_route_answers()
{
	$problem = function ($status, $code, $headers = '') {
		return array('status' => $status, 'body' => json_encode(array('code' => $code)), 'content_type' => 'application/problem+json', 'headers' => $headers);
	};
	$read = function ($answer) {
		$read = pg_photo_route_answer($answer, 1766000000);

		return array($read['result'], $read['wait']);
	};

	pg_assert_same(array('ok', 0), $read(array('status' => 200, 'body' => '{"photos":[]}')));
	pg_assert_same(array('down', 0), $read(array('status' => 200, 'body' => '<html>')), 'not JSON');
	pg_assert_same(array('missing', 0), $read($problem(404, 'photo_not_found')));
	pg_assert_same(array('away', 300), $read($problem(404, 'not_found')), 'the address is not there');
	pg_assert_same(array('away', 300), $read(array('status' => 404, 'body' => '<html>')), 'a web server\'s own 404');
	pg_assert_same(array('away', 300), $read(array('status' => 0)), 'no answer');
	pg_assert_same(array('away', 1200), $read($problem(503, 'unavailable', "Retry-After: 1200\r\n")));
	pg_assert_same(array('busy', 40), $read($problem(429, 'rate_limited', "Retry-After: 40\r\n")));
	pg_assert_same(array('busy', 3600), $read($problem(429, 'rate_limited', "Retry-After: 86338\r\n")), 'an hour at most, however long a wait it names');
	pg_assert_same(array('busy', 3600), $read($problem(429, 'rate_limited')), 'no Retry-After');

	foreach (array(400, 403, 413, 422, 500, 502) as $status) {
		pg_assert_same(array('down', 0), $read($problem($status, 'x')), 'status ' . $status);
	}
}

/**
 * A call refused for its form is the software's fault and is logged; a
 * refusal of the installation or a broken server is not.
 */
function test_photo_route_fault_logged()
{
	foreach (array(422 => array('422 invalid'), 413 => array('413 invalid'), 403 => array(), 500 => array(), 404 => array()) as $status => $expected) {
		$calls = array();
		$log = array();
		$context = photo_route_test_context(array(array('status' => $status, 'body' => '{"code":"invalid"}', 'content_type' => 'application/problem+json')), $calls);
		pg_photo_route_search('a', 1, $context + array('log' => function ($fault) use (&$log) {
			$log[] = $fault;
		}));
		pg_assert_same($expected, $log, 'status ' . $status);
	}

	pg_assert_contains("log_activity(", pg_test_function_source('pg_photo_route_log'));
}

/**
 * A wait is kept: the next calls ask nothing until it ends. A wait of a few
 * seconds is waited out once.
 */
function test_photo_route_waits()
{
	foreach (array(429 => 'busy', 503 => 'away') as $status => $result) {
		$calls = array();
		$slept = array();
		$context = photo_route_test_context(array(array('status' => $status, 'headers' => "Retry-After: 600\r\n"), array('status' => 200, 'body' => '{"photos":[]}')), $calls, $slept);
		pg_assert_same($result, pg_photo_route_search('a', 1, $context)['result']);
		pg_assert_same($result, pg_photo_route_search('b', 1, array('now' => $context['now'] + 599) + $context)['result']);
		pg_assert_same($result, pg_photo_route_use('openverse', 'x', $context)['result'], 'the other call too');
		pg_assert_same(1, count($calls), 'nothing is asked while it lasts');
		pg_assert_same('ok', pg_photo_route_search('b', 1, array('now' => $context['now'] + 600) + $context)['result'], 'asked again after it');
		pg_assert_same(array(), $slept);
	}

	$calls = array();
	$slept = array();
	$context = photo_route_test_context(array(array('status' => 429, 'headers' => "Retry-After: 5\r\n"), array('status' => 200, 'body' => '{"photos":[]}')), $calls, $slept);
	pg_assert_same('ok', pg_photo_route_search('a', 1, $context)['result'], 'a short wait is waited out');
	pg_assert_same(array(array(5), 2), array($slept, count($calls)));

	$calls = array();
	$slept = array();
	$context = photo_route_test_context(array(array('status' => 429, 'headers' => "Retry-After: 5\r\n")), $calls, $slept);
	pg_assert_same('busy', pg_photo_route_search('a', 1, $context)['result']);
	pg_assert_same(array(array(5), 2), array($slept, count($calls)), 'once, not for ever');

	$calls = array();
	$context = photo_route_test_context(array(array('status' => 200)), $calls);
	pg_assert_same('away', pg_photo_route_search('a', 1, array('url' => '') + $context)['result'], 'no address: nothing is called');
	pg_assert_same(0, count($calls));
}

/**
 * A photo's id with its source: "source:id", an Openverse id alone for a
 * photo Openverse itself gave; anything else is none. Only an Openverse id
 * is folded, another source's keeps its letters.
 */
function test_photo_route_id()
{
	$uuid = '43db44dd-1890-460e-8d92-89958980d8da';

	foreach (array(
		$uuid                             => $uuid,
		' ' . strtoupper($uuid) . ' '     => $uuid,
		'openverse:' . strtoupper($uuid)  => 'openverse:' . $uuid,
		'pixabay:195893'                  => 'pixabay:195893',
		'some-source_2:Ab_9-x.jpg'        => 'some-source_2:Ab_9-x.jpg',
		'pixabay:' . str_repeat('a', 64)  => 'pixabay:' . str_repeat('a', 64),
		'pixabay:' . str_repeat('a', 65)  => '',
		str_repeat('s', 33) . ':1'        => '',
		'openverse:12'                    => '',
		'195893'                          => '',
		'pixabay:'                        => '',
		':12'                             => '',
		'pixabay:1 2'                     => '',
		'pixabay:"><b'                    => '',
		"pixabay:12\n:3"                  => '',
		''                                => '',
	) as $given => $id) {
		pg_assert_same($id, pg_photo_route_id((string) $given), json_encode($given));
	}

	pg_assert_same('', pg_photo_route_id(array('pixabay:1')), 'not text');
	pg_assert_same($uuid, pg_photo_route_same('openverse:' . strtoupper($uuid)), 'one photo however it was found');
	pg_assert_same($uuid, pg_photo_route_same($uuid));
	pg_assert_same('pixabay:Ab', pg_photo_route_same('pixabay:Ab'));
}

/**
 * A photo of the answer as the search's record: any source's the site may
 * keep a copy of, its addresses as the answer names them; one whose picture
 * lies on a host the site does not ask is left out.
 */
function test_photo_route_record()
{
	$record = ws_canvas_photo_api_record(photo_route_test_photo());
	pg_assert_same('openverse:43db44dd-1890-460e-8d92-89958980d8da', $record['id']);
	pg_assert_same(array('https://thumbs.example/t.jpg', 'https://api.openverse.org/f.jpg'), array($record['thumb'], $record['full']), 'as they came');
	pg_assert_same(array('Control room desk', 'Ada', 'https://example.com/ada', 'cc0', 'https://example.com/photo', 1600, 900),
		array($record['title'], $record['creator'], $record['creatorUrl'], $record['license'], $record['page'], $record['width'], $record['height']));
	pg_assert_same(array('openverse', 'Openverse', 'CC0', false), array($record['source'], $record['sourceName'], $record['licenseName'], $record['creditRequired']));

	$record = ws_canvas_photo_api_record(photo_route_test_pixabay(array('credit_required' => true)));
	pg_assert_same(array('pixabay:195893', 'pixabay', 'Pixabay', 'pixabay', 'Pixabay Content License', true),
		array($record['id'], $record['source'], $record['sourceName'], $record['license'], $record['licenseName'], $record['creditRequired']));
	pg_assert_same('https://cdn.pixabay.com/photo/195893_1280.jpg', $record['full']);

	pg_assert_same('by', ws_canvas_photo_api_record(photo_route_test_photo(array('license' => 'by', 'license_name' => 'CC BY 4.0')))['license'], 'a licence the site does not know is not refused');
	pg_assert_same('https://api.openverse.org/f.jpg', ws_canvas_photo_api_record(photo_route_test_photo(array('thumb' => 'http://thumbs.example/t.jpg')))['thumb'], 'no usable preview: the picture itself');

	foreach (array(array('keep' => 'link'), array('keep' => 'later'), array('id' => '12'), array('source' => ''), array('full' => 'https://elsewhere.example/f.jpg'), array('full' => null)) as $over) {
		pg_assert_same(null, ws_canvas_photo_api_record(photo_route_test_photo($over)), json_encode($over));
	}

	pg_assert_same(null, ws_canvas_photo_api_record(null));
}

/**
 * Openverse is asked itself only while the address is away.
 */
function test_photo_route_source_itself()
{
	$asked = array();
	$get = function ($url) use (&$asked) {
		$asked[] = $url;

		return array('status' => 200, 'capped' => false, 'body' => json_encode(array('page' => 1, 'page_count' => 2, 'results' => array(array('id' => '99e0e9b0-ab76-40bb-9683-0f0cc3e46760', 'license' => 'pdm')))));
	};
	$answer = function ($result, $body = array()) {
		return function () use ($result, $body) {
			return array('result' => $result, 'wait' => 0, 'body' => $body);
		};
	};
	$photos = array(photo_route_test_photo(array('keep' => 'link')), photo_route_test_photo());

	$found = ws_canvas_photo_openverse_search('control room', 1, $answer('ok', array('photos' => $photos, 'more' => true)), $get);
	pg_assert_same(array('', 1, true), array($found['error'], count($found['photos']), $found['more']));

	foreach (array('busy' => 'busy', 'down' => 'down') as $result => $error) {
		pg_assert_same(array('error' => $error, 'photos' => array(), 'more' => false), ws_canvas_photo_openverse_search('control room', 1, $answer($result), $get));
	}

	pg_assert_same(false, ws_canvas_photo_openverse_search('x', 1, $answer('ok', array('photos' => array(), 'more' => true)), $get)['more'], 'no photos: fewer words, not the next page');
	pg_assert_same(false, ws_canvas_photo_openverse_search('x', 25, $answer('ok', array('photos' => $photos, 'more' => true)), $get)['more'], 'the last page');
	pg_assert_same(array('error' => '', 'photos' => array(), 'more' => false), ws_canvas_photo_openverse_search('x', 26, $answer('away'), $get), 'past it an empty page, nothing asked');
	pg_assert_same(array(), $asked, 'Openverse was not asked');

	$found = ws_canvas_photo_openverse_search('control room', 1, $answer('away'), $get);
	pg_assert_same(array('', 1, true), array($found['error'], count($found['photos']), $found['more']));
	pg_assert_same(array(ws_canvas_photo_openverse_search_url('control room', 1)), $asked);
}

/**
 * A photo read again to be placed, the way it was found: "source:id" from
 * the address alone, an Openverse id alone from Openverse itself.
 */
function test_photo_route_one_photo()
{
	$id = '43db44dd-1890-460e-8d92-89958980d8da';
	$asked = array();
	$get = function ($url) use (&$asked, $id) {
		$asked[] = $url;

		return array('status' => 200, 'capped' => false, 'body' => json_encode(array('id' => $id, 'license' => 'cc0', 'title' => 'Its own')));
	};
	$named = array();
	$answer = function ($result, $body = array()) use (&$named) {
		return function ($source, $id) use ($result, $body, &$named) {
			$named = array($source, $id);

			return array('result' => $result, 'wait' => 0, 'body' => $body);
		};
	};

	$found = ws_canvas_photo_openverse_find('openverse:' . $id, $answer('ok', array('photo' => photo_route_test_photo())), $get);
	pg_assert_same(array('', 'Control room desk', array('openverse', $id)), array($found['error'], $found['record']['title'], $named));
	$found = ws_canvas_photo_openverse_find('pixabay:195893', $answer('ok', array('photo' => photo_route_test_pixabay())), $get);
	pg_assert_same(array('', 'pixabay:195893', array('pixabay', '195893')), array($found['error'], $found['record']['id'], $named));

	pg_assert_same('missing', ws_canvas_photo_openverse_find('pixabay:7', $answer('ok', array('photo' => photo_route_test_pixabay())), $get)['error'], 'another photo than the one asked');
	pg_assert_same('missing', ws_canvas_photo_openverse_find('pixabay:195893', $answer('ok', array('photo' => photo_route_test_pixabay(array('keep' => 'link')))), $get)['error'], 'one the site may not keep a copy of');

	foreach (array('busy' => 'busy', 'down' => 'down', 'away' => 'down', 'missing' => 'missing') as $result => $error) {
		pg_assert_same($error, ws_canvas_photo_openverse_find('openverse:' . $id, $answer($result), $get)['error'], $result);
	}

	pg_assert_same(array(), $asked, 'Openverse itself was not asked');

	$named = array();
	pg_assert_same('Its own', ws_canvas_photo_openverse_find($id, $answer('ok', array('photo' => photo_route_test_photo())), $get)['record']['title']);
	pg_assert_same(array(array(), array('https://api.openverse.org/v1/images/' . $id . '/')), array($named, $asked), 'an id alone: Openverse only');
	pg_assert_same('missing', ws_canvas_photo_openverse_find($id, $answer('ok'), function () {
		return array('status' => 404, 'capped' => false, 'body' => '');
	})['error']);
	pg_assert_same('missing', ws_canvas_photo_find('openverse', 'pixabay', '')['error'], 'no id: nothing is asked');
}

/**
 * A photo's picture: the full size of the search just made without asking
 * for the photo again; its addresses are read anew when that fails, once.
 */
function test_photo_route_picture()
{
	$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
	$run = function ($record, $good, $photo) use ($png) {
		$got = array();
		$uses = 0;
		$picture = ws_canvas_photo_bytes($record, 1000000, function () use (&$uses, $photo) {
			$uses++;

			return $photo ? array('result' => 'ok', 'wait' => 0, 'body' => array('photo' => $photo)) : array('result' => 'missing', 'wait' => 0, 'body' => array());
		}, function ($url) use (&$got, $good, $png) {
			$got[] = basename($url);

			return in_array(basename($url), $good, true) ? array('status' => 200, 'capped' => false, 'body' => $png) : array('status' => 404, 'capped' => false, 'body' => '');
		});

		return array($picture !== null, $uses, $got);
	};
	$photo = photo_route_test_pixabay(array('full' => 'https://pixabay.com/get/old.jpg', 'thumb' => 'https://cdn.pixabay.com/small.jpg'));
	$new = array('full' => 'https://pixabay.com/get/new.jpg') + $photo;
	$record = ws_canvas_photo_api_record($photo);

	pg_assert_same(array(true, 0, array('old.jpg')), $run($record, array('old.jpg'), $new), 'as it came');
	pg_assert_same(array(true, 1, array('old.jpg', 'new.jpg')), $run($record, array('new.jpg'), $new), 'its address had passed');
	pg_assert_same(array(true, 1, array('old.jpg', 'new.jpg', 'small.jpg')), $run($record, array('small.jpg'), $new), 'the small one last');
	pg_assert_same(array(false, 1, array('old.jpg', 'small.jpg')), $run($record, array(), null), 'no longer offered');

	$again = ws_canvas_photo_openverse_find('pixabay:195893', function () use ($new) {
		return array('result' => 'ok', 'wait' => 0, 'body' => array('photo' => $new));
	})['record'];
	pg_assert_same(array(true, 0, array('new.jpg', 'small.jpg')), $run($again, array('small.jpg'), $new), 'just read again: not asked twice');

	$own = ws_canvas_photo_openverse_record(array('id' => '43db44dd-1890-460e-8d92-89958980d8da', 'license' => 'cc0'));
	pg_assert_same(array(false, 0), array_slice($run($own, array(), $new), 0, 2), 'a photo Openverse itself gave');
	pg_assert_contains('ws_canvas_photo_bytes($record, ws_canvas_photo_cap()', pg_test_function_source('ws_canvas_photo_keep'));
}

/**
 * Both ways of the source go through it, and the Privacy centre lists it.
 */
function test_photo_route_wiring()
{
	pg_assert_contains('ws_canvas_photo_openverse_search($q, $page)', pg_test_function_source('ws_canvas_photo_search'));
	pg_assert_contains('ws_canvas_photo_openverse_find($id)', pg_test_function_source('ws_canvas_photo_find'));

	$row = pg_photo_route_transfer();
	pg_assert_same(array('TR', array(), false, true), array($row['country'], $row['data'], $row['personal'], $row['listed']));
	pg_assert_contains("\$transfers['photo_route'] = pg_photo_route_transfer();", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_inventory.php'));
}

/**
 * The sources the last answer listed are kept and named in the assistants'
 * tools; one the site takes no photo of is left out.
 */
function test_photo_route_sources_named()
{
	$calls = array();
	$answer = function ($sources) {
		return array('status' => 200, 'body' => json_encode(array('photos' => array(), 'sources' => $sources)));
	};
	$context = photo_route_test_context(array($answer(array('openverse', 'unsplash', 'pixabay')), $answer(array('pixabay')), array('status' => 200, 'body' => '{"photos":[]}')), $calls);
	pg_assert_same('Openverse and Pixabay', pg_photo_route_source_names($context['path']), 'before the first answer: every source the site takes photos of');

	pg_photo_route_search('a', 1, $context);
	pg_assert_same('Openverse and Pixabay', pg_photo_route_source_names($context['path']), 'Unsplash is left out');
	pg_photo_route_search('b', 1, $context);
	pg_assert_same('Pixabay', pg_photo_route_source_names($context['path']), 'one closed since is not named');
	pg_photo_route_search('c', 1, $context);
	pg_assert_same('Pixabay', pg_photo_route_source_names($context['path']), 'an answer without the list changes nothing');

	pg_assert_same(array('a', 'b'), pg_problem_report_state_normalize(array('photos_sources' => array('a', 5, 'b', '<b>', array())))['photos_sources']);
	pg_assert_same(array(), pg_problem_report_state_normalize(array('photos_sources' => 'x'))['photos_sources']);
}

/**
 * The route's own reason reaches a "Describe it" run: held back or refused,
 * its answer says the searching stopped; words that found nothing do not.
 */
function test_photo_route_reason_reaches_the_run()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php');
	$find = function ($context) {
		return pg_site_photos_find(array(array('q' => 'olive grove', 'n' => 1), array('q' => 'bakery', 'n' => 1)), array(), 0, function ($words) use ($context) {
			return pg_site_photos_shown(ws_canvas_photo_openverse_search($words, 1, function ($q, $page) use ($context) {
				return pg_photo_route_search($q, $page, $context);
			}, function () {
				throw new Exception('Openverse itself was asked');
			}));
		}, function () {
			return null;
		});
	};

	foreach (array('busy' => array('status' => 429, 'headers' => "Retry-After: 600\r\n"), 'down' => array('status' => 403)) as $reason => $answer) {
		$calls = array();
		$context = photo_route_test_context(array($answer), $calls);
		pg_assert_same(array('photos' => array(array(), array()), 'stopped' => $reason), $find($context));
		pg_assert_same(1, count($calls), $reason . ': one call ends the searching');

		if ($reason === 'busy') {
			pg_assert_same('busy', $find($context)['stopped'], 'held back: the next page is told the same');
			pg_assert_same(1, count($calls), 'without a call');
		}
	}

	$calls = array();
	pg_assert_same('', $find(photo_route_test_context(array(array('status' => 200, 'body' => '{"photos":[]}')), $calls))['stopped'], 'none found is no reason to stop');
}

// A photo shown from its own address, as the API answers one.
function photo_route_test_link($over = array())
{
	return $over + array('source' => 'unsplash', 'id' => 'Ab_9-x', 'source_name' => 'Unsplash', 'license_name' => 'Unsplash License', 'title' => 'Pines', 'creator' => 'Grace',
		'creator_url' => 'https://unsplash.com/@grace?utm_source=pinegrap&utm_medium=referral', 'license' => 'unsplash', 'license_url' => 'https://unsplash.com/license',
		'page' => 'https://unsplash.com/photos/Ab_9-x?utm_source=pinegrap&utm_medium=referral', 'thumb' => 'https://images.unsplash.com/photo-1?w=400',
		'full' => 'https://images.unsplash.com/photo-1?w=1080', 'width' => 3000, 'height' => 2000, 'keep' => 'link', 'credit_required' => true);
}

/**
 * A person's search says so to the route, keeps the order and the number of
 * its photos, and takes the ones shown from their own address; an
 * assistant's search and a photo it places leave those out.
 */
function test_photo_route_person()
{
	$calls = array();
	$context = photo_route_test_context(array(array('status' => 200, 'body' => '{"photos":[]}'), array('status' => 200, 'body' => '{"photos":[]}')), $calls);
	pg_photo_route_search('a', 1, $context, 'person');
	pg_photo_route_search('a', 1, $context);
	pg_assert_same(array('person', 'assistant'), array_map(function ($call) {
		return json_decode($call['options']['body'], true)['chooser'];
	}, $calls));

	$photos = array();

	for ($i = 0; $i < 40; $i++) {
		$photos[] = ($i % 2) ? photo_route_test_link(array('id' => 'p' . $i)) : photo_route_test_pixabay(array('id' => 'p' . $i));
	}

	$asked = array();
	$ask = function ($q, $page, $context, $chooser) use (&$asked, $photos) {
		$asked[] = $chooser;

		return array('result' => 'ok', 'wait' => 0, 'body' => array('photos' => $photos, 'more' => true));
	};
	$found = ws_canvas_photo_openverse_search('pines', 1, $ask, null, 'person');
	pg_assert_same(array(40, 'pixabay:p0', 'unsplash:p1', 'unsplash:p39', true), array(count($found['photos']), $found['photos'][0]['id'], $found['photos'][1]['id'], $found['photos'][39]['id'], $found['more']));
	pg_assert_same(array('copy', 'link'), array($found['photos'][0]['keep'], $found['photos'][1]['keep']));
	pg_assert_same(20, count(ws_canvas_photo_openverse_search('pines', 1, $ask)['photos']), 'an assistant gets none it cannot keep');
	pg_assert_same(array('person', 'assistant'), $asked);

	pg_assert_same(null, ws_canvas_photo_api_record(photo_route_test_link(array('full' => 'https://cdn.pixabay.com/a.jpg')), true), 'a host the canvas reads no picture from');
	pg_assert_same(null, ws_canvas_photo_api_record(photo_route_test_link(array('keep' => 'later')), true));

	$use = function () {
		return array('result' => 'ok', 'wait' => 0, 'body' => array('photo' => photo_route_test_link()));
	};
	pg_assert_same('link', ws_canvas_photo_openverse_find('unsplash:Ab_9-x', $use, null, true)['record']['keep']);
	pg_assert_same('missing', ws_canvas_photo_openverse_find('unsplash:Ab_9-x', $use)['error']);
}

/**
 * No picture came: why the photo could not be read again is told, and only
 * then.
 */
function test_photo_route_picture_refused()
{
	$run = function ($result, $status) {
		$error = 'stale';
		ws_canvas_photo_bytes(ws_canvas_photo_api_record(photo_route_test_pixabay()), 1000000, function () use ($result) {
			return array('result' => $result, 'wait' => 0, 'body' => array());
		}, function () use ($status) {
			return array('status' => $status, 'capped' => false, 'body' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
		}, $error);

		return $error;
	};
	pg_assert_same(array('busy', 'down', 'down', '', ''), array($run('busy', 404), $run('down', 404), $run('away', 404), $run('missing', 404), $run('busy', 200)));
}
