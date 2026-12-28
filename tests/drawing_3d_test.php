<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 3D drawings of the Kodpen API (includes/fn/drawing_3d.php):
 * what a call carries and what it leaves out, a drawing's id, what each
 * kept answer means, the waits, the second try of a failed drawing, a file
 * with other bytes, the catalogue and when 3D is offered. No address is
 * called: a transport answers, for some tests the one of the stand-in for
 * sandboxes (tools/drawing_3d_stand_in.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');
require_once(dirname(__DIR__) . '/tools/drawing_3d_stand_in.php');

const DRAWING_3D_TEST_NOW = 1798100000;

// The kept answers of the address.
function drawing_3d_test_answers()
{
	return json_decode((string) file_get_contents(__DIR__ . '/fixtures/drawing_3d/answers.json'));
}

// A kept answer as pg_curl_run() gives it.
function drawing_3d_test_answer($name)
{
	$answer = drawing_3d_test_answers()->answers->{$name};

	return array(
		'status'       => $answer->status,
		'body'         => (string) json_encode($answer->body),
		'headers'      => 'HTTP/1.1 ' . $answer->status . "\r\n" . (isset($answer->retry_after) ? 'Retry-After: ' . $answer->retry_after . "\r\n" : ''),
		'content_type' => $answer->type,
	);
}

function drawing_3d_test_json(array $body, $status = 200)
{
	return array('status' => $status, 'body' => (string) json_encode($body), 'content_type' => 'application/json');
}

function drawing_3d_test_remove($path)
{
	foreach (is_dir($path) ? array_diff((array) scandir($path), array('.', '..')) : array() as $name) {
		is_dir($path . '/' . $name) ? drawing_3d_test_remove($path . '/' . $name) : unlink($path . '/' . $name);
	}

	@rmdir($path);
}

// A context with a folder of its own, a licence with 3D and a transport that
// gives $answers in turn (the last one again) and records each call.
function drawing_3d_test_context(array $answers, &$calls, &$slept = array(), &$log = array())
{
	$calls = array();
	$path = sys_get_temp_dir() . '/pg_drawing_3d_test_' . bin2hex(random_bytes(6));
	register_shutdown_function('drawing_3d_test_remove', $path);
	$context = array(
		'now'       => DRAWING_3D_TEST_NOW,
		'path'      => $path,
		'url'       => 'https://api.example.test/v1',
		'version'   => '2026.11.0',
		'key'       => str_repeat('0', 16),
		'mark'      => str_repeat('e', 32),
		'demo'      => false,
		'on'        => true,
		'sleep'     => function ($seconds) use (&$slept) {
			$slept[] = $seconds;
		},
		'log'       => function ($fault) use (&$log) {
			$log[] = $fault;
		},
		'transport' => function ($method, $url, $options) use ($answers, &$calls) {
			$answer = $answers[min(count($calls), count($answers) - 1)];
			$calls[] = array('method' => $method, 'path' => substr($url, strlen('https://api.example.test/v1')), 'options' => $options);

			return $answer + array('status' => 0, 'body' => '', 'headers' => '', 'content_type' => '', 'errno' => 0, 'request_size' => 0);
		},
	);
	pg_drawing_3d_state_set(array('enabled' => true, 'available' => true, 'asked' => DRAWING_3D_TEST_NOW, 'tried' => DRAWING_3D_TEST_NOW, 'version' => '0.4.2'), $context);

	return $context;
}

// A transport that asks the stand-in, its clock going on a second a call.
function drawing_3d_test_stand_in(array $context, array $options = array(), $spoil = null)
{
	$server = drawing_3d_stand_in_new($options);
	$now = DRAWING_3D_TEST_NOW;
	$context['transport'] = function ($method, $url, $options) use (&$server, &$now, $spoil) {
		$headers = array();

		foreach ($options['headers'] as $line) {
			list($name, $value) = explode(': ', $line, 2);
			$headers[strtolower($name)] = $value;
		}

		$answer = drawing_3d_stand_in_answer($server, $method, substr($url, strlen('https://api.example.test/v1')), $headers, (string) ($options['body'] ?? ''), $now++);

		if ($spoil !== null) {
			$answer['body'] = call_user_func($spoil, $answer);
		}

		return array('headers' => implode("\r\n", $answer['headers']) . "\r\n") + $answer;
	};

	return $context;
}

function test_drawing_3d_ids()
{
	$seen = 0;

	foreach (drawing_3d_test_answers()->answers as $name => $answer) {
		if (isset($answer->sent)) {
			$order = json_decode($answer->sent);
			$more = array_diff_key(get_object_vars($order), array('kind' => 1, 'scene' => 1));
			$body = pg_drawing_3d_body($order->kind, $order->scene, $more);
			pg_assert_same($answer->sent, $body, $name . ': the body as the address was sent it');
			pg_assert_contains('/' . pg_drawing_3d_id($body), $answer->call, $name);
			$seen++;
		}
	}

	pg_assert_same(6, $seen);
	pg_assert_same('{"kind":"draft","scene":{"items":[{"colors":{}}]},"change":{"items":{"a":null}}}', pg_drawing_3d_body('draft', '{"items":[{"colors":{}}]}', array('change' => '{"items":{"a":null}}')), 'an empty object stays one');
	pg_assert_same('', pg_drawing_3d_body('draft', '[1]'), 'a list is no recipe');
	pg_assert_same('', pg_drawing_3d_body('draft', '{', array()));
}

function test_drawing_3d_call_names_neither_site_nor_person()
{
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('draft, being drawn')), $calls);
	$read = pg_drawing_3d_order('draft', '{"items":[]}', array(), 5, $context);
	$options = $calls[0]['options'];
	pg_assert_same('running', $read['result']);
	pg_assert_same('POST', $calls[0]['method']);
	pg_assert_same('/3d/drawings/' . $read['id'] . '?wait=5', $calls[0]['path']);
	pg_assert_same(array('Accept: */*', 'Authorization: Bearer ' . $context['key'], 'X-Pinegrap-Install: ' . $context['mark'], 'Content-Type: application/json'), $options['headers'], 'nothing else goes with it');
	pg_assert_same('Pinegrap/2026.11.0', $options['user_agent']);
	pg_assert_same('{"kind":"draft","scene":{"items":[]}}', $options['body']);
	pg_assert_same(array(4, 13, 0), array($options['connect_timeout'], $options['timeout'], $options['follow']));

	pg_drawing_3d_read($read['id'], 5, $context);
	pg_assert_same(array('Accept: */*', 'Authorization: Bearer ' . $context['key'], 'X-Pinegrap-Install: ' . $context['mark']), $calls[1]['options']['headers']);
	pg_assert_true(!isset($calls[1]['options']['body']));
}

function test_drawing_3d_answers()
{
	$expected = array(
		'status'                                  => array('ok', 0, ''),
		'status, without the site\'s share'       => array('ok', 0, ''),
		'draft, being drawn'                      => array('running', 0, ''),
		'draft of a change, waiting'              => array('running', 0, ''),
		'draft, done'                             => array('done', 0, ''),
		'refused, a price in the recipe'          => array('refused', 0, ''),
		'refused, an unknown thing'               => array('refused', 0, ''),
		'final, done'                             => array('done', 0, ''),
		'turn, on its way'                        => array('running', 0, ''),
		'turn, done'                              => array('done', 0, ''),
		'loop without the ground, done'           => array('done', 0, ''),
		'failed, too long'                        => array('failed', 0, ''),
		'stopped'                                 => array('stopped', 0, ''),
		'taken away'                              => array('stopped', 0, ''),
		'being stopped'                           => array('stopped', 0, ''),
		'no 3D drawings in the licence'           => array('off', 0, ''),
		'no such picture'                         => array('missing', 0, ''),
		'no site mark'                            => array('down', 0, '422 install'),
		'no such drawing'                         => array('missing', 0, ''),
		'the id has other bytes'                  => array('down', 0, '409 id_taken'),
		'a field nobody knows'                    => array('down', 0, '400 field'),
		'too large'                               => array('down', 0, '413 large'),
		"today's drawings are used up"            => array('used', 21600, ''),
		"this site's share is used up"            => array('used', 21600, ''),
		'too many wait'                           => array('busy', 8, ''),
		'nobody draws'                            => array('away', 60, ''),
		'status, nobody draws'                    => array('ok', 0, ''),
		'status, not included'                    => array('ok', 0, ''),
	);

	foreach (drawing_3d_test_answers()->answers as $name => $answer) {
		$read = pg_drawing_3d_answer(drawing_3d_test_answer($name), DRAWING_3D_TEST_NOW, true);
		pg_assert_same($expected[$name] ?? null, array($read['result'], $read['wait'], $read['fault']), $name);
	}

	$others = array(
		'no answer'            => array(array('status' => 0), 'away', 60),
		'too large an answer'  => array(array('status' => 0, 'errno' => 63), 'down', 0),
		'a page, not JSON'     => array(array('status' => 200, 'body' => '<html>'), 'down', 0),
		'an unknown state'     => array(drawing_3d_test_json(array('state' => 'odd')), 'down', 0),
		'403 of a proxy'       => array(array('status' => 403, 'content_type' => 'text/html'), 'down', 0),
		'no such address'      => array(array('status' => 404), 'away', 60),
		'an hour at most'      => array(array('status' => 503, 'headers' => "Retry-After: 90000\r\n"), 'away', 3600),
		'no wait named'        => array(array('status' => 429), 'busy', 60),
		'kept one still holds' => array(array('status' => 304), 'same', 0),
		'a redirect'           => array(array('status' => 302, 'headers' => "Location: https://other.example.test/\r\n"), 'down', 0),
		'a 422 of no problem'  => array(array('status' => 422), 'down', 0),
		'a broken server'      => array(array('status' => 500), 'down', 0),
	);

	foreach ($others as $name => $case) {
		$read = pg_drawing_3d_answer($case[0], DRAWING_3D_TEST_NOW, true);
		pg_assert_same(array($case[1], $case[2]), array($read['result'], $read['wait']), $name);
	}

	pg_assert_same('away', pg_drawing_3d_answer(drawing_3d_test_answer('no such drawing'), 0)['result'], 'an order or the status answered 404: the address is not there');
	pg_assert_true(pg_drawing_3d_answer(drawing_3d_test_json(array('scene' => new stdClass())), 0)['body']->scene instanceof stdClass);
}

function test_drawing_3d_offered()
{
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('draft, being drawn')), $calls);
	pg_assert_true(pg_drawing_3d_offered($context));

	foreach (array('no key' => array('key' => ''), 'a demo site' => array('demo' => true), 'switched off' => array('on' => false), 'another key' => array('key' => str_repeat('1', 16))) as $name => $over) {
		$off = $over + $context;
		pg_assert_false(pg_drawing_3d_offered($off), $name);
		pg_assert_same('off', pg_drawing_3d_order('draft', '{}', array(), 0, $off)['result'], $name);
		pg_assert_same('off', pg_drawing_3d_read(str_repeat('a', 32), 0, $off)['result'], $name);
		pg_assert_same('off', pg_drawing_3d_stop(str_repeat('a', 32), $off)['result'], $name);
		pg_assert_same('off', pg_drawing_3d_catalogue($off)['result'], $name);
		pg_assert_same('off', pg_drawing_3d_thing('phone', 'things', $off)['result'], $name);
		pg_assert_same('off', pg_drawing_3d_file(str_repeat('a', 32), (object) array('name' => 'look.jpg'), $off)['result'], $name);

		if ($name !== 'another key') {
			pg_drawing_3d_status(0, $off);
			pg_drawing_3d_daily(array('now' => DRAWING_3D_TEST_NOW + 90000) + $off);
		}
	}

	pg_assert_same(array(), $calls, 'nothing is asked');
	pg_assert_true(strpos((string) file_get_contents($context['path'] . '/state.json'), $context['key']) === false, 'the key is not kept');
}

function test_drawing_3d_refusal_turns_the_offer_off()
{
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('no 3D drawings in the licence')), $calls);
	pg_assert_same('off', pg_drawing_3d_order('draft', '{}', array(), 0, $context)['result']);
	pg_assert_false(pg_drawing_3d_offered($context));
	pg_drawing_3d_order('draft', '{"a":1}', array(), 0, $context);
	pg_assert_same(1, count($calls));
}

function test_drawing_3d_status()
{
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('status'), drawing_3d_test_answer('status, not included'), array('status' => 404)), $calls);
	pg_drawing_3d_status(600, array('now' => DRAWING_3D_TEST_NOW + 599) + $context);
	pg_assert_same(0, count($calls), 'a fresh answer is not asked for again');

	$state = pg_drawing_3d_status(600, array('now' => DRAWING_3D_TEST_NOW + 601) + $context);
	pg_assert_same('/3d/status', $calls[0]['path']);
	pg_assert_same(array('used' => 12, 'most' => 100, 'site_used' => 8, 'site_most' => 50), $state['daily']['draft']);
	pg_assert_same(strtotime('2026-12-25T00:00:00+03:00'), $state['resets_at']);

	pg_assert_false(pg_drawing_3d_status(0, $context)['enabled'], 'asked at once');
	pg_drawing_3d_state_set(array('enabled' => true), $context);
	pg_assert_true(pg_drawing_3d_status(0, $context)['enabled'], 'no answer changes nothing');
	pg_assert_same(3, count($calls));

	// The daily pass: once a day, whether it answered or not.
	pg_drawing_3d_daily(array('now' => DRAWING_3D_TEST_NOW + 86399) + $context);
	pg_assert_same(3, count($calls));
	$old = $context['path'] . '/' . str_repeat('a', 32) . '.json';
	$young = $context['path'] . '/' . str_repeat('b', 32) . '.json';
	touch($old, DRAWING_3D_TEST_NOW - 172800);
	touch($young, DRAWING_3D_TEST_NOW);
	touch($context['path'] . '/state.json', DRAWING_3D_TEST_NOW - 1728000);
	pg_drawing_3d_daily(array('now' => DRAWING_3D_TEST_NOW + 86401) + $context);
	pg_drawing_3d_daily(array('now' => DRAWING_3D_TEST_NOW + 86402) + $context);
	pg_assert_same(4, count($calls));
	pg_assert_same(array(false, true, true), array(is_file($old), is_file($young), is_file($context['path'] . '/state.json')));

	// Where nothing can be kept nothing is asked, or every tick would.
	file_put_contents($context['path'] . '/file', '');
	pg_drawing_3d_daily(array('path' => $context['path'] . '/file/below') + $context);
	pg_assert_same(4, count($calls));
}

function test_drawing_3d_waits()
{
	$body = '{"items":[]}';
	$done = drawing_3d_test_answer('draft, done');

	// Nobody draws: orders and reads wait, the catalogue does not.
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('nobody draws'), drawing_3d_test_json(array('things' => new stdClass()))), $calls);
	pg_assert_same('away', pg_drawing_3d_order('draft', $body, array(), 0, $context)['result']);
	$again = pg_drawing_3d_order('final', $body, array(), 0, array('now' => DRAWING_3D_TEST_NOW + 20) + $context);
	pg_assert_same(array('away', 40), array($again['result'], $again['wait']));
	pg_assert_same('away', pg_drawing_3d_read($again['id'], 0, $context)['result']);
	pg_assert_same(1, count($calls), 'a held address is not asked');
	pg_assert_same('ok', pg_drawing_3d_catalogue($context)['result']);

	// The address does not answer: nothing is asked for a minute.
	$context = drawing_3d_test_context(array(array(), $done), $calls);
	pg_drawing_3d_order('draft', $body, array(), 0, $context);
	pg_assert_same('away', pg_drawing_3d_catalogue($context)['result']);
	pg_assert_same(1, count($calls));
	pg_assert_same('done', pg_drawing_3d_order('draft', $body, array(), 0, array('now' => DRAWING_3D_TEST_NOW + 60) + $context)['result']);

	// The day's number of one kind is used up: the others go on.
	$context = drawing_3d_test_context(array(drawing_3d_test_answer("today's drawings are used up"), $done), $calls);
	pg_assert_same('used', pg_drawing_3d_order('final', $body, array(), 0, $context)['result']);
	pg_assert_same(array('used', 21600), array_values(array_intersect_key(pg_drawing_3d_order('final', $body, array(), 0, $context), array('result' => 1, 'wait' => 1))));
	pg_assert_same(1, count($calls));
	pg_assert_same('done', pg_drawing_3d_order('draft', $body, array(), 0, $context)['result']);

	// Busy: a short wait is waited out once, never for a turn or a loop.
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('too many wait'), $done), $calls, $slept);
	pg_assert_same('done', pg_drawing_3d_order('draft', $body, array(), 0, $context)['result']);
	pg_assert_same(array(8), $slept);

	foreach (array('turn', 'loop') as $kind) {
		$slept = array();
		$context = drawing_3d_test_context(array(drawing_3d_test_answer('too many wait')), $calls, $slept);
		$read = pg_drawing_3d_order($kind, $body, array('only' => 'a'), 10, $context);
		pg_assert_same(array('busy', array(), 1), array($read['result'], $slept, count($calls)), $kind);
		pg_assert_contains('?wait=0', $calls[0]['path'], $kind);
		pg_drawing_3d_read($read['id'], 10, $context);
		pg_assert_contains('?wait=0', $calls[1]['path'], $kind);
	}

	$context = drawing_3d_test_context(array(array('status' => 429, 'headers' => "Retry-After: 30\r\n")), $calls);
	pg_drawing_3d_order('draft', $body, array(), 0, $context);
	pg_assert_same('busy', pg_drawing_3d_order('draft', $body, array(), 0, $context)['result']);
	pg_assert_same(1, count($calls));
}

function test_drawing_3d_cut_call()
{
	$context = drawing_3d_test_context(array(array('request_size' => 400, 'errno' => 28), drawing_3d_test_answer('draft, being drawn')), $calls);
	$read = pg_drawing_3d_order('draft', '{"items":[]}', array(), 5, $context);
	pg_assert_same('running', $read['result']);
	pg_assert_same(array('/3d/drawings/' . $read['id'] . '?wait=5', '/3d/drawings/' . $read['id'] . '?wait=0'), array_column($calls, 'path'), 'the same id again');
	pg_assert_same($calls[0]['options']['body'], $calls[1]['options']['body']);
	pg_assert_same(0, pg_drawing_3d_state($context)['away_until']);

	$context = drawing_3d_test_context(array(array('request_size' => 400)), $calls);
	pg_assert_same('away', pg_drawing_3d_order('draft', '{}', array(), 5, $context)['result']);
	pg_assert_same(2, count($calls), 'once');
}

function test_drawing_3d_failed_is_drawn_once_more()
{
	$failed = drawing_3d_test_json(array('state' => 'failed', 'code' => 'trouble'));
	$context = drawing_3d_test_context(array($failed, drawing_3d_test_answer('taken away'), drawing_3d_test_answer('draft, being drawn'), $failed), $calls);
	$read = pg_drawing_3d_order('draft', '{}', array(), 0, $context);
	pg_assert_same('running', $read['result']);
	pg_assert_same('failed', pg_drawing_3d_read($read['id'], 0, $context)['result'], 'then it is told');
	$at = '/3d/drawings/' . $read['id'];
	pg_assert_same(array($at . '?wait=0', $at . '/delete', $at . '?wait=0', $at . '?wait=0'), array_column($calls, 'path'));

	// Whatever the address says of the stop, and never a third time.
	$stops = array('other field, 200' => drawing_3d_test_json(array('result' => 'gone')), 'other field, 202' => drawing_3d_test_json(array('result' => 'stopping'), 202));
	$stops += array('no word, 200' => drawing_3d_test_json(array()), 'no word, 202' => array('status' => 202), 'an unknown word' => drawing_3d_test_json(array('state' => 'odd')));

	foreach (array('taken away', 'being stopped', 'stopped', 'no such drawing') as $name) {
		$stops[$name] = drawing_3d_test_answer($name);
	}

	foreach ($stops as $gone => $stop) {
		$context = drawing_3d_test_context(array($failed, $stop, $failed), $calls);
		$read = pg_drawing_3d_order('draft', '{}', array(), 0, $context);
		pg_assert_same(array('failed', 3), array($read['result'], count($calls)), $gone);
		pg_drawing_3d_read($read['id'], 0, $context);
		pg_drawing_3d_read($read['id'], 0, $context);
		pg_assert_same(5, count($calls), $gone . ': a question only asks');
	}

	// A no: the failed drawing is told, not sent again.
	$context = drawing_3d_test_context(array($failed, array('status' => 500)), $calls);
	pg_assert_same(array('failed', 2), array(pg_drawing_3d_order('draft', '{}', array(), 0, $context)['result'], count($calls)));

	// Older than a day at the address: sent again with the same bytes.
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('draft, being drawn'), drawing_3d_test_answer('no such drawing'), drawing_3d_test_answer('draft, done')), $calls);
	$read = pg_drawing_3d_order('draft', '{}', array(), 0, $context);
	pg_assert_same('done', pg_drawing_3d_read($read['id'], 0, $context)['result']);
	pg_assert_same($calls[0]['options']['body'], $calls[2]['options']['body']);
	pg_assert_same(960, pg_drawing_3d_kept($read['id'], $context)->answer->result->width);

	// One a person stopped is not drawn anew by a question.
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('draft, being drawn'), drawing_3d_test_answer('being stopped'), drawing_3d_test_answer('no such drawing')), $calls);
	$read = pg_drawing_3d_order('draft', '{}', array(), 0, $context);
	pg_assert_same('stopped', pg_drawing_3d_stop($read['id'], $context)['result']);
	pg_assert_same('missing', pg_drawing_3d_read($read['id'], 0, $context)['result']);
	pg_assert_same('missing', pg_drawing_3d_read('../state', 0, $context)['result']);
	pg_assert_same(3, count($calls));
}

function test_drawing_3d_faults()
{
	$log = array();
	$slept = array();
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('a field nobody knows')), $calls, $slept, $log);
	pg_assert_same('down', pg_drawing_3d_order('draft', '{}', array(), 0, $context)['result']);
	pg_assert_same(array('400 field'), $log, 'the status and the code, no key, no address');
	pg_assert_same('refused', pg_drawing_3d_order('draft', 'a phone', array(), 0, $context)['result'], 'a recipe that is no JSON is not sent');
	pg_assert_same(1, count($calls));
	pg_assert_contains('log_activity(', pg_test_function_source('pg_drawing_3d_log'));
}

// A call the address refuses for the mark is the software's fault: told in
// the log once, without the key and the mark, and never taken for an address
// that is away.
function test_drawing_3d_refused_mark()
{
	$log = array();
	$slept = array();
	$context = drawing_3d_test_context(array(drawing_3d_test_answer('no site mark')), $calls, $slept, $log);

	for ($n = 0; $n < 3; $n++) {
		pg_drawing_3d_status(0, $context);
		pg_assert_same('down', pg_drawing_3d_order('draft', '{}', array(), 0, $context)['result']);
	}

	$state = pg_drawing_3d_state($context);
	pg_assert_same(6, count($calls), 'one call each time it is asked');
	pg_assert_same(array(0, 0, true), array($state['away_until'], $state['draw_until'], $state['enabled']));
	pg_assert_same(array('422 install'), $log);

	$later = array('now' => DRAWING_3D_TEST_NOW + 86401) + $context;
	pg_drawing_3d_status(0, $later);
	pg_assert_same(2, count($log), 'said again a day later');

	// Whatever its code, and without one: a fault, and Connections says it.
	foreach (array('422 quite_unknown' => array('code' => 'quite_unknown'), '422' => array('title' => 'No code.')) as $fault => $body) {
		$log = array();
		$refused = array('content_type' => 'application/problem+json') + drawing_3d_test_json($body, 422);
		$context = drawing_3d_test_context(array($refused, $refused, drawing_3d_test_answer('status')), $calls, $slept, $log);
		pg_assert_same('down', pg_drawing_3d_order('draft', '{}', array(), 0, $context)['result'], $fault);
		$state = pg_drawing_3d_status(0, $context);
		pg_assert_same(array((string) $fault, 0), array($state['refused'], $state['away_until']), $fault);
		pg_assert_same(array((string) $fault), $log);
		pg_assert_same('', pg_drawing_3d_status(0, $context)['refused'], 'an answer ends it');
	}

	// A code that is the mark itself is not written.
	$log = array();
	$echo = array('status' => 422, 'content_type' => 'application/problem+json', 'body' => json_encode(array('code' => str_repeat('e', 32))));
	$context = drawing_3d_test_context(array($echo), $calls, $slept, $log);
	pg_drawing_3d_status(0, $context);
	pg_assert_same(array('422'), $log);

	// A site that cannot keep a mark has none to send: nothing is asked.
	$context = array('mark' => '') + drawing_3d_test_context(array(drawing_3d_test_answer('status')), $calls);
	pg_drawing_3d_status(0, $context);
	pg_assert_same('away', pg_drawing_3d_order('draft', '{}', array(), 0, $context)['result']);
	pg_assert_same(0, count($calls));
}

function test_drawing_3d_which_share_is_used()
{
	$now = DRAWING_3D_TEST_NOW;
	$group = array('used' => 12, 'most' => 100, 'site_used' => 8, 'site_most' => 50);
	$by = function (array $more, array $state = array()) use ($now, $group) {
		$context = drawing_3d_test_context(array(array()), $calls);
		pg_drawing_3d_state_set($state + array('daily' => array('draft' => $more + $group), 'resets_at' => $now + 3600), $context);

		return pg_drawing_3d_used_by(pg_drawing_3d_state($context), 'draft', $now);
	};

	pg_assert_same('', $by(array()));
	pg_assert_same('site', $by(array('site_used' => 50)));
	pg_assert_same('licence', $by(array('used' => 100)));
	pg_assert_same('licence', $by(array('used' => 100, 'site_used' => 50)), 'both: no site of the licence can draw');
	pg_assert_same('', $by(array('used' => 100, 'site_used' => 50), array('resets_at' => $now)), 'a day that has ended');
	pg_assert_same('site', $by(array(), array('used_until' => array('draft' => $now + 60), 'used_site' => array('draft' => true))), 'as the address said');
	pg_assert_same('licence', $by(array(), array('used_until' => array('draft' => $now + 60))));
	pg_assert_same('licence', $by(array('used' => 100), array('used_until' => array('draft' => $now + 60), 'used_site' => array('draft' => true))));
	pg_assert_same('', $by(array(), array('used_until' => array('draft' => $now), 'used_site' => array('draft' => true))));

	// The refusal and each held order after it say the same.
	foreach (array("this site's share is used up" => 'daily_site_drawings_used', "today's drawings are used up" => 'daily_drawings_used') as $name => $reason) {
		$context = drawing_3d_test_context(array(drawing_3d_test_answer($name)), $calls);

		foreach (array('asked', 'held') as $which) {
			$read = pg_drawing_3d_order('draft', '{}', array(), 0, $context);
			pg_assert_same(array('used', $reason), array($read['result'], $read['body']->reason), $name . ': ' . $which);
		}

		pg_assert_same(1, count($calls));
	}

	// The licence's number is free, the site's share is not: the wait stays.
	$full = json_decode(drawing_3d_test_answer('status')['body'], true);
	$full['daily']['draft'] = array('used' => 50, 'most' => 100, 'site_used' => 50, 'site_most' => 50);
	$context = drawing_3d_test_context(array(drawing_3d_test_answer("this site's share is used up"), drawing_3d_test_json($full), drawing_3d_test_answer('status')), $calls);
	pg_drawing_3d_order('draft', '{}', array(), 0, $context);
	pg_assert_true(pg_drawing_3d_status(0, $context)['used_until']['draft'] > $now);
	pg_assert_same(0, pg_drawing_3d_status(0, $context)['used_until']['draft'], 'a share raised meanwhile ends it');

	// An older answer names no share: none is known, not 0.
	$context = drawing_3d_test_context(array(drawing_3d_test_answer("status, without the site's share")), $calls);
	pg_assert_same(array('used' => 12, 'most' => 100), pg_drawing_3d_status(0, $context)['daily']['draft']);

	pg_assert_true(pg_drawing_3d_used_text('site') !== pg_drawing_3d_used_text('licence'));
	pg_assert_contains(pg_drawing_3d_used_text('site'), pg_drawing_3d_used_text('site', '03:00'));
	pg_assert_contains('03:00', pg_drawing_3d_used_text('site', '03:00'));

	// One place writes the sentences.
	foreach (array('drawing_3d_layer.php', 'drawing_3d_page.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_contains('pg_drawing_3d_used_text(', $source, $file);
		pg_assert_same(0, preg_match('/lang\([^\n]*used up/', $source), $file);
	}
}

// An example's picture is the one the catalogue names, under this address
// alone.
function test_drawing_3d_example_picture()
{
	$webp = 'RIFF' . "\0\0\0\0" . 'WEBP';
	$asked = function ($picture) use ($webp) {
		$catalogue = array('things' => new stdClass(), 'examples' => array('list' => array(array('name' => 'other'), array('name' => 'return-cover', 'picture' => $picture))));
		$context = drawing_3d_test_context(array(drawing_3d_test_json($catalogue), array('status' => 200, 'body' => $webp)), $calls);
		$read = pg_drawing_3d_thing('return-cover', 'examples', $context);
		pg_drawing_3d_thing('return-cover', 'examples', $context);

		return array($read['result'], array_column(array_slice($calls, 1), 'path'));
	};

	pg_assert_same(array('ok', array('/3d/examples/1-return-cover.webp')), $asked('/v1/3d/examples/1-return-cover.webp'), 'fetched once, then kept');

	foreach (array(
		'https://other.example.test/v1/3d/examples/1-return-cover.webp',
		'https://api.example.test/v1/3d/examples/1-return-cover.webp',
		'//other.example.test/v1/3d/examples/1-return-cover.webp',
		'/v1/3d/examples/../status.webp',
		'/v1/3d/examples/..',
		'/v1/3d/examples/1-return-cover.webp?x=1',
		'/v1/3d/examples/1-return-cover.webp#x',
		'/v1/3d/examples\\1-return-cover.webp',
		'/v1/3d/examples/a%2f1-return-cover.webp',
		'/v1/3d/examples/a/1-return-cover.webp',
		'/v1/3d/examples/1-return-cover.png',
		"/v1/3d/examples/1-return-cover.webp\n",
		'/v1/licenses/1-return-cover.webp',
		'@other.example.test/v1/3d/examples/1.webp',
		'',
		null,
		12,
		array('/v1/3d/examples/1-return-cover.webp'),
	) as $picture) {
		pg_assert_same(array('missing', array()), $asked($picture), json_encode($picture));
	}

	// Not in the catalogue; a catalogue without examples; no catalogue.
	$context = drawing_3d_test_context(array(drawing_3d_test_json(array('things' => new stdClass()))), $calls);
	pg_assert_same('missing', pg_drawing_3d_thing('return-cover', 'examples', $context)['result']);
	pg_assert_same(1, count($calls));
	$context = drawing_3d_test_context(array(array()), $calls);
	pg_assert_same('away', pg_drawing_3d_thing('return-cover', 'examples', $context)['result']);

	// A redirect is not followed.
	$context = drawing_3d_test_context(array(array('status' => 302, 'headers' => "Location: https://other.example.test/a.webp\r\n")), $calls);
	pg_assert_same('down', pg_drawing_3d_thing('phone', 'things', $context)['result']);
	pg_assert_same(array(1, 0), array(count($calls), $calls[0]['options']['follow']));
}

// A drawing that was ordered before is told as it is, also once the day's
// number is used up; an order that is held takes nothing from what is kept.
function test_drawing_3d_ordered_before_the_number_ran_out()
{
	if (!function_exists('imagewebp')) {
		return;
	}

	$context = drawing_3d_test_stand_in(drawing_3d_test_context(array(array()), $calls), array('slow' => 0));
	$scene = '{"items":[{"id":"a","object":"sneaker","at":{}}]}';
	$done = pg_drawing_3d_order('final', $scene, array(), 0, $context);
	pg_assert_same('done', $done['result']);
	$kept = pg_drawing_3d_kept($done['id'], $context);
	pg_drawing_3d_state_set(array('used_until' => array('final' => DRAWING_3D_TEST_NOW + 3600)), $context);

	pg_assert_same('done', pg_drawing_3d_order('final', $scene, array(), 0, $context)['result'], 'drawn before the number ran out');
	pg_assert_same('used', pg_drawing_3d_order('final', '{"items":[{"id":"b","object":"sneaker"}]}', array(), 0, $context)['result'], 'a new one is held');

	// The address has let it go: a new drawing, held as any other.
	$fresh = drawing_3d_test_stand_in($context, array('slow' => 0));
	pg_assert_same('used', pg_drawing_3d_order('final', $scene, array(), 0, $fresh)['result']);
	pg_assert_same(json_encode($kept), json_encode(pg_drawing_3d_kept($done['id'], $context)), 'its answer stays');

	// The address away: the same.
	$away = array('transport' => function () {
		return array();
	}) + $context;
	pg_assert_same('away', pg_drawing_3d_order('final', $scene, array(), 0, $away)['result']);
	pg_assert_same(json_encode($kept), json_encode(pg_drawing_3d_kept($done['id'], $context)));
}

function test_drawing_3d_with_the_stand_in()
{
	if (!function_exists('imagewebp')) {
		return;
	}

	$context = drawing_3d_test_stand_in(drawing_3d_test_context(array(array()), $calls));
	$scene = '{"size":[1200,600],"items":[{"id":"tag","object":"price-tag","blank":true},{"id":"shoe","object":"sneaker"}]}';
	$read = pg_drawing_3d_order('final', $scene, array('change' => '{"items":{"shoe":null}}'), 0, $context);
	pg_assert_same('running', $read['result']);

	for ($n = 0; ($n < 5) && ($read['result'] === 'running'); $n++) {
		$read = pg_drawing_3d_read($read['id'], 0, $context);
	}

	pg_assert_same(array('done', 1200, 600), array($read['result'], $read['body']->result->width, $read['body']->result->height));
	pg_assert_same(array('tag'), array_keys(get_object_vars($read['body']->result->items)));
	pg_assert_same(array('look', 'picture', 'original'), array_column($read['body']->result->files, 'what'));

	foreach ($read['body']->result->files as $file) {
		$got = pg_drawing_3d_file($read['id'], $file, $context);
		pg_assert_same(array('ok', $file->bytes), array($got['result'], strlen($got['bytes'])), $file->name);
	}

	$look = $read['body']->result->files[0];
	$none = array('transport' => function () {
		return array();
	}) + $context;
	pg_assert_same('ok', pg_drawing_3d_file($read['id'], $look, $none)['result'], 'the look is kept');
	pg_assert_same('away', pg_drawing_3d_file($read['id'], $read['body']->result->files[1], $none)['result']);

	// Every kind's files begin as their type does.
	foreach (array('turn' => array('only' => 'a', 'frames' => 8, 'side' => 160), 'loop' => array('seconds' => 1)) as $kind => $more) {
		$context = drawing_3d_test_stand_in(drawing_3d_test_context(array(array()), $calls), array('slow' => 0));
		$read = pg_drawing_3d_order($kind, '{"items":[{"id":"a","object":"sneaker"}]}', $more, 0, $context);
		pg_assert_same('done', $read['result'], $kind);

		foreach ($read['body']->result->files as $file) {
			pg_assert_same('ok', pg_drawing_3d_file($read['id'], $file, $context)['result'], $kind . ': ' . $file->name);
		}
	}

	$read = pg_drawing_3d_order('draft', '{"items":[{"id":"a","object":"sneakers"}]}', array(), 0, $context);
	pg_assert_same('refused', $read['result']);
	pg_assert_contains('sneakers', $read['body']->reason);

	foreach (array('away' => 'away', 'off' => 'off', 'used' => 'used', 'site-used' => 'used', 'refuse' => 'refused') as $option => $result) {
		$context = drawing_3d_test_stand_in(drawing_3d_test_context(array(array()), $calls), array($option => true, 'slow' => 0));
		pg_assert_same($result, pg_drawing_3d_order('draft', '{"items":[]}', array(), 0, $context)['result'], $option);
		pg_assert_same($option !== 'off', pg_drawing_3d_status(0, $context)['enabled'], $option);
		pg_assert_same($option !== 'away', pg_drawing_3d_state($context)['available'], $option);
		pg_assert_same(array('used' => 'licence', 'site-used' => 'site')[$option] ?? '', pg_drawing_3d_used_by(pg_drawing_3d_state($context), 'draft', DRAWING_3D_TEST_NOW), $option);
	}
}

function test_drawing_3d_file_with_other_bytes()
{
	$jpeg = "\xff\xd8\xff" . 'a picture';
	$file = (object) array('name' => 'look.jpg', 'what' => 'look', 'type' => 'image/jpeg', 'bytes' => strlen($jpeg), 'sha256' => hash('sha256', $jpeg));
	$id = str_repeat('a', 32);
	$good = array('status' => 200, 'body' => $jpeg);
	$bad = array('status' => 200, 'body' => "\xff\xd8\xff" . 'a pictura');

	$context = drawing_3d_test_context(array($bad, $good), $calls);
	pg_assert_same(array('ok', $jpeg), array_values(array_intersect_key(pg_drawing_3d_file($id, $file, $context), array('result' => 1, 'bytes' => 1))), 'asked for once more');
	pg_assert_same(60, $calls[0]['options']['timeout']);

	$context = drawing_3d_test_context(array($bad), $calls);
	$read = pg_drawing_3d_file($id, $file, $context);
	pg_assert_same(array('failed', '', 2), array($read['result'], $read['bytes'], count($calls)));
	pg_assert_false(is_file($context['path'] . '/' . $id . '.jpg'));

	// The right sum of a file that is not what the answer calls it.
	$context = drawing_3d_test_context(array($good), $calls);
	pg_assert_same('failed', pg_drawing_3d_file($id, (object) (array('type' => 'image/png') + (array) $file), $context)['result']);
	pg_assert_same('failed', pg_drawing_3d_file($id, (object) (array('type' => 'text/html') + (array) $file), $context)['result']);

	foreach (array('../look.jpg', 'a/b.jpg', '.htaccess', "look.jpg\n", '') as $name) {
		pg_assert_same('missing', pg_drawing_3d_file($id, (object) (array('name' => $name) + (array) $file), $context)['result'], $name);
	}
}

function test_drawing_3d_catalogue_and_things()
{
	if (!function_exists('imagewebp')) {
		return;
	}

	$asked = 0;
	$context = drawing_3d_test_stand_in(drawing_3d_test_context(array(array()), $calls), array(), function ($answer) use (&$asked) {
		$asked++;

		return $answer['body'];
	});
	$read = pg_drawing_3d_catalogue($context);
	pg_assert_same(array('ok', 'Laptop'), array($read['result'], $read['body']->things->laptop->en));
	pg_drawing_3d_catalogue($context);
	pg_assert_same(1, $asked, 'kept for a day');

	$later = array('now' => DRAWING_3D_TEST_NOW + 86401) + $context;
	$kept = json_decode((string) file_get_contents($context['path'] . '/catalogue.json'));
	pg_assert_same('"stand-in-0.4.2"', $kept->etag);
	pg_assert_same('Laptop', pg_drawing_3d_catalogue($later)['body']->things->laptop->en, 'a 304 keeps it');
	pg_drawing_3d_catalogue($later);
	pg_assert_same(2, $asked);

	pg_drawing_3d_state_set(array('version' => '0.5.0'), $context);
	pg_drawing_3d_catalogue(array('now' => DRAWING_3D_TEST_NOW + 87002) + $context);
	pg_assert_same(3, $asked, 'another version of the service');

	$first = pg_drawing_3d_thing('phone', 'things', $context);
	pg_assert_true(pg_drawing_3d_file_fits($first['bytes'], 'image/webp'));
	pg_assert_same('missing', pg_drawing_3d_thing('no-such', 'things', $context)['result']);
	pg_assert_same('missing', pg_drawing_3d_thing('../state', 'things', $context)['result']);
	pg_assert_same('ok', pg_drawing_3d_thing('shop-cover', 'examples', $context)['result'], 'an example by the picture the catalogue names');
	pg_assert_same('missing', pg_drawing_3d_thing('phone', '..', $context)['result']);

	$none = array('now' => DRAWING_3D_TEST_NOW + 200000, 'transport' => function () {
		return array();
	}) + $context;
	pg_assert_same('ok', pg_drawing_3d_catalogue($none)['result'], 'the kept one while no other can be had');
	pg_assert_same($first['bytes'], pg_drawing_3d_thing('phone', 'things', $none)['bytes'], 'kept');
}

function test_drawing_3d_where_it_is_joined()
{
	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_contains("pg_job_part('drawing_3d');\ntry {", $job);
	pg_assert_contains('pg_drawing_3d_daily();', $job);
	pg_assert_contains("if (pg_drawing_3d_offered()) {\n        \$transfers['drawing_3d'] = pg_drawing_3d_transfer();", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_inventory.php'), 'no row while 3D is not offered');

	$row = pg_drawing_3d_transfer();
	pg_assert_same(array('Pinegrap 3D drawings', false), array($row['name'], $row['personal']));
	pg_assert_contains('a random installation id', $row['note'], 'the mark is named among what is sent');
	pg_assert_same(pg_connections_registry()['drawing_3d']['uses'], $row['uses'], 'said as on Connections');

	// The mark is made from nothing but chance.
	pg_assert_contains('bin2hex(random_bytes(16))', pg_test_function_source('pg_drawing_3d_site_mark'));
	pg_assert_contains("'ssl://127.0.0.1:'", pg_test_read_source(dirname(__DIR__) . '/tools/drawing_3d_stand_in.php'));
}
