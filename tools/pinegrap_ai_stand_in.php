<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A stand-in for the model Pinegrap AI asks, for a sandbox on the
 * developer's own machine: a small HTTPS server on 127.0.0.1 that plays
 * one part alone, a person's request for a 3D drawing on the open canvas
 * (tools/drawing_3d_trial.php). It reads the guide, draws, places the drawing
 * with a line of text and answers. It thinks nothing: what it does next is
 * read from the conversation it is sent.
 *
 * Usage:  php tools/pinegrap_ai_stand_in.php [--port=8444] [--drafts=<n>]
 *             [--wrong=<numbers>] [--gives-up=<numbers>] [--fails=<numbers>]
 *             [--used-after=<calls>] [--away]
 *
 *   --drafts      drafts of each drawing (without it 1)
 *   --wrong       the trial's requests whose first recipe names a thing that
 *                 does not exist, such as 2,5; the next recipe is right
 *   --gives-up    those whose every recipe does, and which end with an answer
 *                 that says so
 *   --fails       those that end with the tool fail
 *   --used-after  the licence's tokens of the day are used up after so many
 *                 calls
 *   --away        every call of the model gets a 503
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

require_once __DIR__ . '/drawing_3d_trial.php';
// Its certificate is this one's too.
require_once __DIR__ . '/drawing_3d_stand_in.php';

/**
 * Which of the trial's requests a conversation is about: the one asked last,
 * as a person's talk keeps the earlier ones.
 *
 * @param array $messages
 * @return int 0 for none
 */
function pinegrap_ai_stand_in_request(array $messages)
{
	$text = (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
	$found = 0;
	$last = -1;

	foreach (drawing_3d_trial_requests() as $number => $request) {
		foreach (array($request['tr'], $request['en']) as $words) {
			$at = strrpos($text, trim((string) json_encode($words, JSON_UNESCAPED_UNICODE), '"'));

			if (($at !== false) && ($at > $last)) {
				$last = $at;
				$found = $number;
			}
		}
	}

	return $found;
}

/**
 * The next tool call of a conversation.
 *
 * @param array $messages
 * @param array $options  drafts; wrong, gives-up, fails (lists of numbers)
 * @return array tool, arguments
 */
function pinegrap_ai_stand_in_next(array $messages, array $options)
{
	$number = pinegrap_ai_stand_in_request($messages);
	$is = function ($name) use ($options, $number) {
		return in_array($number, $options[$name] ?? array(), true);
	};
	$names = array();
	$drawn = 0;
	$refused = 0;
	$placed = false;

	foreach ($messages as $message) {
		foreach ((array) ($message['tool_calls'] ?? array()) as $call) {
			$names[$call['id'] ?? ''] = $call['function']['name'] ?? '';
		}

		if (($message['role'] ?? '') === 'tool') {
			$tool = $names[$message['tool_call_id'] ?? ''] ?? '';
			$result = json_decode((string) preg_replace('/^<<<[^>]*>>>|<<<[^>]*>>>$/', '', trim((string) ($message['content'] ?? ''))), true);
			$good = is_array($result) && !isset($result['error']);
			$drawn += (($tool === 'draw_3d') && $good) ? 1 : 0;
			$refused += (($tool === 'draw_3d') && !$good) ? 1 : 0;
			$placed = $placed || (($tool === 'change_canvas') && $good);
		}
	}

	if ($number === 0) {
		return array('answer', array('text' => 'The stand-in knows the trial\'s requests alone.'));
	}

	if (!in_array('read_3d_guide', $names, true)) {
		return array('read_3d_guide', new stdClass());
	}

	if ($is('fails')) {
		return array('fail', array('reason' => 'The stand-in was told to fail.'));
	}

	if ($placed) {
		return array('answer', array('text' => 'Çizim tuvalde.'));
	}

	if ($refused >= 2) {
		return array('answer', array('text' => 'Çizim yapılamadı: istenen nesne kütüphanede yok.'));
	}

	if ($drawn < max(1, (int) ($options['drafts'] ?? 1))) {
		if ($drawn > 0) {
			return array('draw_3d', array('from' => 'd' . $drawn, 'change' => json_encode(array('items' => array('thing' => array('turn' => 5 * $drawn))))));
		}

		$things = array(1 => 'parcel', 'sneaker', 'padlock', 'heart', 'teapot', 'shopping-bag', 'plate', 'umbrella', 'target', 'laptop', 'web-page', 'star');
		$bad = $is('gives-up') || ($is('wrong') && ($refused === 0));
		$scene = array('items' => array(
			array('id' => 'thing', 'object' => $bad ? 'no-such-thing' : $things[$number], 'height' => 1.6 + $number / 100),
			array('id' => 'tag', 'object' => 'price-tag', 'at' => array(1.4, 0), 'height' => 1, 'blank' => true),
		));

		if ($number === 6) {
			unset($scene['items'][1]);
		}

		return array('draw_3d', array('as' => ($number === 6) ? 'thing' : 'ground', 'scene' => json_encode($scene)));
	}

	$operations = ($number === 6)
		? array(array('op' => 'add', 'type' => 'drawing3d', 'drawing' => 'd1', 'x' => 100, 'y' => 100, 'w' => 800))
		: array(
			array('op' => 'add', 'type' => 'drawing3d', 'drawing' => 'd' . $drawn, 'cover' => true),
			array('op' => 'add', 'type' => 'text', 'text' => '%50', 'on' => array('drawing' => 'd' . $drawn, 'item' => 'tag')),
		);

	return array('change_canvas', array('operations' => json_encode($operations)));
}

/**
 * One call's answer.
 *
 * @param string $path    below /v1
 * @param array  $asked   the call's body
 * @param array  $options pinegrap_ai_stand_in_next()'s, used-after, away
 * @param int    $calls   model calls answered so far, raised by one
 * @return array status, headers, body
 */
function pinegrap_ai_stand_in_answer($path, array $asked, array $options, &$calls)
{
	if ($path === '/license') {
		return array(200, array(), array('valid' => true, 'expires_at' => time() + 86400 * 30, 'ai' => array('vision' => true)));
	}

	if ($path === '/models') {
		return array(200, array(), array('data' => array(array('id' => 'stand-in'))));
	}

	if ($path !== '/chat/completions') {
		return array(404, array(), array('error' => array('code' => 'not_found')));
	}

	if (!empty($options['away'])) {
		return array(503, array(), array('error' => array('code' => 'unavailable')));
	}

	if (isset($options['used-after']) && ($calls >= $options['used-after'])) {
		return array(429, array('Retry-After: 7200'), array('error' => array('code' => 'quota_exceeded', 'reason' => 'daily_tokens_used')));
	}

	$calls++;
	list($tool, $arguments) = pinegrap_ai_stand_in_next((array) ($asked['messages'] ?? array()), $options);
	$call = array('id' => 'call_' . $calls, 'type' => 'function', 'function' => array('name' => $tool, 'arguments' => (string) json_encode($arguments, JSON_UNESCAPED_UNICODE)));

	return array(200, array(), array(
		'model'   => 'stand-in',
		'choices' => array(array('index' => 0, 'finish_reason' => 'tool_calls', 'message' => array('role' => 'assistant', 'content' => '', 'tool_calls' => array($call)))),
		'usage'   => array('prompt_tokens' => 1000, 'completion_tokens' => 50, 'total_tokens' => 1050),
	));
}

/**
 * Serves until it is stopped, one call after another.
 *
 * @param int   $port
 * @param array $options
 * @return void
 */
function pinegrap_ai_stand_in_serve($port, array $options)
{
	list($file, $trust) = drawing_3d_stand_in_certificate();
	$context = stream_context_create(array('ssl' => array('local_cert' => $file)));
	$listener = stream_socket_server('ssl://127.0.0.1:' . $port, $number, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

	if (!$listener) {
		fwrite(STDERR, "Port $port cannot be used: $error\n");
		exit(1);
	}

	echo "The stand-in answers on https://127.0.0.1:$port/v1 . Put into data/config.php of the sandbox, above a closing ?>:\n\n";
	echo "define('WS_AI_ENDPOINT', 'https://127.0.0.1:$port/v1');\n";
	echo "define('CURL_CA_BUNDLE', " . var_export($trust, true) . ");\n\n";
	$calls = 0;

	while (true) {
		$client = @stream_socket_accept($listener, 3600);

		if (!$client) {
			continue;
		}

		stream_set_timeout($client, 10);
		$first = explode(' ', trim((string) fgets($client)));
		$length = 0;
		$waits = false;

		while ((($line = fgets($client)) !== false) && (trim($line) !== '')) {
			$length = (stripos($line, 'content-length:') === 0) ? min(20000000, (int) trim(substr($line, 15))) : $length;
			$waits = $waits || (stripos($line, 'expect: 100-continue') === 0);
		}

		if ($waits) {
			fwrite($client, "HTTP/1.1 100 Continue\r\n\r\n");
		}

		$asked = json_decode(($length > 0) ? (string) stream_get_contents($client, $length) : '', true);
		$path = preg_replace('~^/v1(?=/)~', '', (string) ($first[1] ?? ''));
		list($status, $headers, $body) = pinegrap_ai_stand_in_answer($path, is_array($asked) ? $asked : array(), $options, $calls);
		$body = (string) json_encode($body, JSON_UNESCAPED_UNICODE);
		// The key is in a header and is not printed.
		echo date('H:i:s') . ' ' . $path . ' ' . $status . "\n";
		$lines = array_merge(array('HTTP/1.1 ' . $status . ' -', 'Content-Type: application/json', 'Content-Length: ' . strlen($body), 'Connection: close'), $headers);
		fwrite($client, implode("\r\n", $lines) . "\r\n\r\n" . $body);
		fclose($client);
	}
}

if (isset($argv[0]) && (realpath($argv[0]) === __FILE__)) {
	$given = getopt('', array('port:', 'drafts:', 'wrong:', 'gives-up:', 'fails:', 'used-after:', 'away'));
	$options = array('drafts' => max(1, min(6, (int) ($given['drafts'] ?? 1))), 'away' => isset($given['away']));

	foreach (array('wrong', 'gives-up', 'fails') as $name) {
		$options[$name] = array_map('intval', explode(',', (string) ($given[$name] ?? '')));
	}

	if (isset($given['used-after'])) {
		$options['used-after'] = max(0, (int) $given['used-after']);
	}

	pinegrap_ai_stand_in_serve(max(1, min(65535, (int) ($given['port'] ?? 8444))), $options);
}
