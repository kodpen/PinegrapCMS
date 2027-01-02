<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Makes the calls of a model assistant (ws_model_http(), model_agents.php)
 * against a stand-in for its provider: pg_curl_run() is replaced by one that
 * notes what it is sent and gives the answers of the input in turn. Between
 * two calls the answer goes into the conversation as ws_ai_step() keeps it.
 * A process of its own, because the test runner has the real pg_curl_run().
 * Usage: php model_call_run.php < json: agent, calls (payloads; a call's
 * "say" is a list of messages added before it), answers (status, body),
 * think (true: the question asks for deep thought)
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_mr_input = json_decode((string) stream_get_contents(STDIN), true);
$pg_mr_sent = array();

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function pg_command_line() { return true; }

function pg_curl_run($method, $url, $options)
{
	global $pg_mr_input, $pg_mr_sent;

	$pg_mr_sent[] = array('method' => $method, 'url' => $url, 'raw' => $options['body'] ?? '');
	$answer = array_shift($pg_mr_input['answers']);

	return array('status' => $answer['status'], 'errno' => 0, 'error' => '', 'headers' => '', 'body' => is_string($answer['body']) ? $answer['body'] : (string) json_encode($answer['body']));
}

$pg_mr_think = !empty($pg_mr_input['think']);
$pg_mr_dropped = 0;

function ws_ai_thinking($set = null)
{
	global $pg_mr_think;

	$pg_mr_think = ($set === null) ? $pg_mr_think : (bool) $set;

	return $pg_mr_think;
}

function ws_ai_usage_request()
{
	return 12;
}

function ws_talk_think_drop($request)
{
	global $pg_mr_dropped;

	$pg_mr_dropped++;
}

require(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');

$agent = $pg_mr_input['agent'];
$loaded = array(in_array('model_responses.php', array_map('basename', get_included_files()), true));
$messages = array();
$answers = array();
$errors = array();

foreach ($pg_mr_input['calls'] as $call) {
	$agent = array_merge($agent, $call['agent'] ?? array());
	$messages = array_merge($messages, $call['say'] ?? array());
	unset($call['agent'], $call['say']);

	$out = ws_model_http($agent, 'POST', '/chat/completions', array('messages' => $messages) + $call);
	$message = $out['json']['choices'][0]['message'] ?? null;
	$errors[] = is_array($message) ? '' : ws_model_http_error($agent, $out);
	$answers[] = $out['json'];

	if (is_array($message)) {
		if (!empty($out['items'])) {
			$message['model_items'] = $out['items'];
		}

		// The state is kept as JSON between two steps.
		$messages[] = json_decode((string) json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
	}
}

$loaded[] = in_array('model_responses.php', array_map('basename', get_included_files()), true);

echo json_encode(array('sent' => $pg_mr_sent, 'answers' => $answers, 'errors' => $errors, 'loaded' => $loaded, 'think' => $pg_mr_think, 'dropped' => $pg_mr_dropped));
