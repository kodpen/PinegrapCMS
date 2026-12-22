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
		'page' => 'https://example.com/photo', 'thumb' => 'https://elsewhere.example/t.jpg', 'full' => 'https://elsewhere.example/f.jpg',
		'width' => 1600, 'height' => 900, 'keep' => 'copy', 'credit_required' => false,
	);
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
 * A photo of the answer as the search's record: only Openverse's, which the
 * site keeps a copy of without a credit; its picture is read from Openverse's
 * own address, never from one the answer names.
 */
function test_photo_route_record()
{
	$record = ws_canvas_photo_api_record(photo_route_test_photo());
	pg_assert_same('43db44dd-1890-460e-8d92-89958980d8da', $record['id']);
	pg_assert_same('https://api.openverse.org/v1/images/43db44dd-1890-460e-8d92-89958980d8da/thumb/?full_size=true', $record['full']);
	pg_assert_same(array('Control room desk', 'Ada', 'https://example.com/ada', 'cc0', 'https://example.com/photo', 1600, 900),
		array($record['title'], $record['creator'], $record['creatorUrl'], $record['license'], $record['page'], $record['width'], $record['height']));

	foreach (array(array('source' => 'elsewhere'), array('keep' => 'link'), array('keep' => 'later'), array('credit_required' => true), array('license' => 'by'), array('id' => '12')) as $over) {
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
	$photos = array(photo_route_test_photo(array('source' => 'elsewhere')), photo_route_test_photo());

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
 * A photo read again to be placed: from the address, and from Openverse
 * itself while it is away or does not know the photo.
 */
function test_photo_route_one_photo()
{
	$id = '43db44dd-1890-460e-8d92-89958980d8da';
	$asked = 0;
	$get = function ($url) use (&$asked, $id) {
		$asked++;
		pg_assert_same('https://api.openverse.org/v1/images/' . $id . '/', $url);

		return array('status' => 200, 'capped' => false, 'body' => json_encode(array('id' => $id, 'license' => 'cc0', 'title' => 'Its own')));
	};
	$answer = function ($result, $body = array()) {
		return function ($source) use ($result, $body) {
			pg_assert_same('openverse', $source);

			return array('result' => $result, 'wait' => 0, 'body' => $body);
		};
	};

	$found = ws_canvas_photo_openverse_find($id, $answer('ok', array('photo' => photo_route_test_photo())), $get);
	pg_assert_same(array('', 'Control room desk'), array($found['error'], $found['record']['title']));
	pg_assert_same('missing', ws_canvas_photo_openverse_find($id, $answer('ok', array('photo' => photo_route_test_photo(array('id' => '99e0e9b0-ab76-40bb-9683-0f0cc3e46760')))), $get)['error'], 'another photo than the one asked');
	pg_assert_same('busy', ws_canvas_photo_openverse_find($id, $answer('busy'), $get)['error']);
	pg_assert_same('down', ws_canvas_photo_openverse_find($id, $answer('down'), $get)['error']);
	pg_assert_same(0, $asked);

	foreach (array('away', 'missing') as $result) {
		pg_assert_same('Its own', ws_canvas_photo_openverse_find($id, $answer($result), $get)['record']['title'], $result);
	}

	pg_assert_same(2, $asked);
	pg_assert_same('missing', ws_canvas_photo_openverse_find($id, $answer('missing'), function () {
		return array('status' => 404, 'capped' => false, 'body' => '');
	})['error'], 'neither knows it');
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
