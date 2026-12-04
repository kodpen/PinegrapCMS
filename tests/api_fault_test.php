<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer to a fault that escapes an external API handler
 * (includes/api/fault.php): when the shutdown function answers, and that the
 * answer is the envelope with the request id and never PHP's message.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/fault.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/manners.php');

// Only an error that ended the request is a fault; the last warning is not.
function test_api_fault_is_fatal_tells_fatal_errors()
{
	foreach (array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR) as $type) {
		pg_assert_true(api_fault_is_fatal(array('type' => $type, 'message' => 'x')), 'type ' . $type);
	}

	foreach (array(E_WARNING, E_NOTICE, E_DEPRECATED, E_USER_WARNING, E_USER_NOTICE) as $type) {
		pg_assert_false(api_fault_is_fatal(array('type' => $type, 'message' => 'x')), 'type ' . $type);
	}

	pg_assert_false(api_fault_is_fatal(null), 'no error at all');
	pg_assert_false(api_fault_is_fatal(array()), 'no type');
}

// The shutdown function answers a fatal error only while nothing has gone out.
function test_api_fault_can_answer_only_before_headers()
{
	$fatal = array('type' => E_ERROR, 'message' => 'Allowed memory size exhausted');

	pg_assert_true(api_fault_can_answer($fatal, false), 'fatal, nothing sent');
	pg_assert_false(api_fault_can_answer($fatal, true), 'fatal, headers already sent');
	pg_assert_false(api_fault_can_answer(array('type' => E_WARNING, 'message' => 'x'), false), 'a warning is not answered');
	pg_assert_false(api_fault_can_answer(null, false), 'a request that ended well');
}

// The REST answer is the envelope of every other failure: code, sentence,
// request id; nothing else, so no file, line or PHP text can ride along.
function test_api_fault_body_is_the_envelope()
{
	$body = api_fault_body('abc123', 'A system error occurred.');

	pg_assert_same(array('error' => array(
		'code'       => 'server_error',
		'message'    => 'A system error occurred.',
		'request_id' => 'abc123'
	)), $body, 'envelope');
}

// The message is the generic sentence: whatever PHP said stays out.
function test_api_fault_message_is_generic()
{
	$message = api_fault_message();

	pg_assert_true($message !== '', 'a sentence');
	pg_assert_false(strpos($message, 'Call to undefined function'), 'no PHP text');

	$json = json_encode(api_fault_body('r1', $message));

	pg_assert_false(strpos($json, '.php'), 'no file name');
}

// The MCP answer outside a route is a JSON-RPC internal error with the
// request id in its data.
function test_api_fault_mcp_body_is_an_internal_error()
{
	pg_assert_same(array(
		'jsonrpc' => '2.0',
		'id'      => null,
		'error'   => array(
			'code'    => -32603,
			'message' => 'Internal error',
			'data'    => array('request_id' => 'r9')
		)
	), api_fault_mcp_body('r9'), 'JSON-RPC error');
}

// A failed query of an API request leaves an error log line under the
// request's id: the answer is the generic sentence outside DEBUG, so the
// line is where the operator reads what the database said.
function test_api_fault_query_failure_is_logged()
{
	$entry = api_fault_query_entry("Unknown column 'stock' in 'field list'");

	pg_assert_same('error', $entry['level'], 'level');
	pg_assert_same('Database', $entry['type'], 'type');
	pg_assert_same("API: a query failed: Unknown column 'stock' in 'field list'", $entry['message'], 'message');
	pg_assert_same(pg_error_request_id(), $entry['request_id'], 'request id');

	$entry = api_fault_query_entry('');

	pg_assert_same('API: a query failed.', $entry['message'], 'no detail');

	// db.php writes it on every failed statement, before answering.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/db.php');

	pg_assert_contains('api_fault_query_record(', $source);
}

// A fatal error's 500 keeps the cross-origin headers the request collected:
// without them a page on a listed origin reads a network error instead of the
// envelope with its request id. The entry's other headers stay out.
function test_api_fault_answer_keeps_cors_headers()
{
	$headers = api_fault_cors_headers(array(
		'X-RateLimit-Limit'           => '120',
		'Retry-After'                 => '5',
		'Access-Control-Allow-Origin' => 'https://app.example.com',
		'Vary'                        => 'Origin'
	));

	pg_assert_same('https://app.example.com', $headers['Access-Control-Allow-Origin'], 'origin');
	pg_assert_same('Origin', $headers['Vary'], 'vary');
	pg_assert_contains('X-Request-Id', $headers['Access-Control-Expose-Headers'], 'request id readable');
	pg_assert_false(isset($headers['X-RateLimit-Limit']), 'rate limit not repeated');
	pg_assert_false(isset($headers['Retry-After']), 'retry-after not repeated');

	pg_assert_same(array(), api_fault_cors_headers(array('X-RateLimit-Limit' => '120')), 'no origin listed');

	// api_fault_write() sends them.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/fault.php');

	pg_assert_contains('api_fault_cors_headers(api_extra_headers())', $source);
}
