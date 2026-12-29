<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for If-Match on an update (includes/api/preconditions.php): the tag
 * comparison, which updates read the header, and the router's decision.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/preconditions.php');

// A strong or a weak tag matches the current one, W/ ignored on either side.
function test_api_if_match_strong_and_weak_tags()
{
	$current = 'W/"abc123"';

	pg_assert_true(api_if_match_holds('W/"abc123"', $current), 'weak against weak');
	pg_assert_true(api_if_match_holds('"abc123"', $current), 'strong against weak');
	pg_assert_true(api_if_match_holds('W/"abc123"', '"abc123"'), 'weak against strong');
	pg_assert_true(api_if_match_holds('  "abc123"  ', $current), 'spaces around');
	pg_assert_true(!api_if_match_holds('"abc124"', $current), 'another tag');
	pg_assert_true(!api_if_match_holds('abc123', $current), 'unquoted is another tag');
}

// * matches any record that exists.
function test_api_if_match_star()
{
	pg_assert_true(api_if_match_holds('*', 'W/"abc123"'), 'star on a record');
	pg_assert_true(api_if_match_holds(' * ', 'W/"abc123"'), 'star with spaces');
}

// One tag of a list is enough.
function test_api_if_match_several_tags()
{
	pg_assert_true(api_if_match_holds('"old1", W/"abc123", "old2"', 'W/"abc123"'), 'middle of a list');
	pg_assert_true(api_if_match_holds('"old1","abc123"', 'W/"abc123"'), 'no space after the comma');
	pg_assert_true(!api_if_match_holds('"old1", "old2"', 'W/"abc123"'), 'none of the list');
	pg_assert_true(!api_if_match_holds('"old1", , ', 'W/"abc123"'), 'empty members');
}

// No record: nothing matches, * included.
function test_api_if_match_missing_record()
{
	pg_assert_true(!api_if_match_holds('*', null), 'star without a record');
	pg_assert_true(!api_if_match_holds('W/"abc123"', null), 'tag without a record');
	pg_assert_true(!api_if_match_holds('W/"abc123"', ''), 'empty current tag');
}

// The routes of one resource: an update with a GET twin, an update without
// one, a create and a delete twin.
function api_if_match_test_routes()
{
	return array(
		array('id' => 'things.get', 'method' => 'GET', 'path' => '/things/{id}', 'params' => array()),
		array('id' => 'things.update', 'method' => 'POST', 'also_accepts' => array('PATCH'), 'path' => '/things/{id}', 'params' => array()),
		array('id' => 'things.replace', 'method' => 'PUT', 'path' => '/things/{id}', 'params' => array()),
		array('id' => 'items.update', 'method' => 'POST', 'also_accepts' => array('PATCH'), 'path' => '/things/{id}/items/{item_id}', 'params' => array()),
		array('id' => 'things.create', 'method' => 'POST', 'path' => '/things', 'params' => array()),
		array('id' => 'things.delete_post', 'method' => 'POST', 'path' => '/things/{id}/delete', 'params' => array()),
	);
}

function api_if_match_test_route($id)
{
	foreach (api_if_match_test_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// Only an update whose path a GET reads has a twin.
function test_api_if_match_get_twin()
{
	$routes = api_if_match_test_routes();

	pg_assert_true(api_route_is_update(api_if_match_test_route('things.update')), 'POST with PATCH is an update');
	pg_assert_true(api_route_is_update(api_if_match_test_route('things.replace')), 'PUT is an update');
	pg_assert_true(!api_route_is_update(api_if_match_test_route('things.create')), 'a create is not');

	$twin = api_update_get_twin(api_if_match_test_route('things.update'), $routes);
	pg_assert_same('things.get', $twin['id'], 'the GET of the same path');
	pg_assert_same(null, api_update_get_twin(api_if_match_test_route('items.update'), $routes), 'no GET of that path');
	pg_assert_same(null, api_update_get_twin(api_if_match_test_route('things.create'), $routes), 'a create');
	pg_assert_same(null, api_update_get_twin(api_if_match_test_route('things.delete_post'), $routes), 'a delete twin');
}

// A file download is no twin: its tag is not the JSON tag, and running it
// inside the update would send the file as the update's answer.
function test_api_if_match_binary_get_is_no_twin()
{
	$routes = api_if_match_test_routes();
	$routes[0]['binary'] = true;

	pg_assert_same(null, api_update_get_twin(api_if_match_test_route('things.update'), $routes), 'a binary GET of the same path');
}

// The router's decision: write as today, write, or 412 with its code.
function test_api_if_match_router_decision()
{
	$routes = api_if_match_test_routes();
	$update = api_if_match_test_route('things.update');
	$reads = 0;
	$reader = function ($get_route) use (&$reads) {
		$reads++;
		return ($get_route['id'] === 'things.get')
			? array('status' => 200, 'body' => array('id' => 7), 'tag' => 'W/"current"')
			: array('status' => 404, 'body' => array(), 'tag' => null);
	};

	pg_assert_same(null, api_if_match_refusal($update, $routes, '', $reader), 'no header: write');
	pg_assert_same(0, $reads, 'no header: the record is not read');

	pg_assert_same(null, api_if_match_refusal($update, $routes, 'W/"current"', $reader), 'matching tag: write');
	pg_assert_same(null, api_if_match_refusal($update, $routes, '*', $reader), 'star on a record: write');

	$refusal = api_if_match_refusal($update, $routes, 'W/"before"', $reader);
	pg_assert_same(412, $refusal[0], 'changed: 412');
	pg_assert_same('precondition_failed', $refusal[1], 'changed: its code');
	pg_assert_true(is_string($refusal[2]) && $refusal[2] !== '', 'changed: a message');

	$gone = function ($get_route) {
		return array('status' => 404, 'body' => array('error' => array('code' => 'not_found')), 'tag' => null);
	};
	$refusal = api_if_match_refusal($update, $routes, '*', $gone);
	pg_assert_same(412, $refusal[0], 'no record: 412 even for *');

	$reads = 0;
	pg_assert_same(null, api_if_match_refusal(api_if_match_test_route('items.update'), $routes, 'W/"before"', $reader), 'no GET twin: header ignored');
	pg_assert_same(null, api_if_match_refusal(api_if_match_test_route('things.create'), $routes, 'W/"before"', $reader), 'a create: header ignored');
	pg_assert_same(0, $reads, 'ignored: the record is not read');
}

// The decision on an inner read and the If-Match header: 0 writes, 412 when
// the record changed or is gone, and an inner read that failed on the server
// side gives its own status, since it says nothing about the record.
function test_api_if_match_status_decision()
{
	$read = function ($status, $tag = null) {
		return array('status' => $status, 'body' => array(), 'tag' => $tag);
	};

	pg_assert_same(0, api_if_match_status('W/"a"', $read(200, 'W/"a"')), 'same tag: write');
	pg_assert_same(0, api_if_match_status('*', $read(200, 'W/"a"')), 'star on a record: write');
	pg_assert_same(412, api_if_match_status('W/"b"', $read(200, 'W/"a"')), 'other tag: 412');
	pg_assert_same(412, api_if_match_status('*', $read(404)), 'no record: 412');
	pg_assert_same(412, api_if_match_status('*', $read(403)), 'a refused read: 412');
	pg_assert_same(412, api_if_match_status('*', $read(0)), 'no answer: 412');
	pg_assert_same(500, api_if_match_status('W/"a"', $read(500)), 'server error: its status');
	pg_assert_same(503, api_if_match_status('*', $read(503)), 'unavailable: its status');
}

// An inner read that answered 5xx is passed through with its error object.
function test_api_if_match_inner_server_error_passes_through()
{
	$routes = api_if_match_test_routes();
	$update = api_if_match_test_route('things.update');
	$body = array('error' => array('code' => 'server_error', 'message' => 'Failed.', 'request_id' => 'r1'));
	$broken = function ($get_route) use ($body) {
		return array('status' => 500, 'body' => $body, 'tag' => null);
	};

	$refusal = api_if_match_refusal($update, $routes, 'W/"before"', $broken);
	pg_assert_same(500, $refusal[0], 'its status');
	pg_assert_same('server_error', $refusal[1], 'its code');
	pg_assert_same($body, isset($refusal[3]) ? $refusal[3] : null, 'its error object as sent');
}

// The 412 answer is the usual envelope with a code the catalogue explains.
function test_api_if_match_code_is_catalogued()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	$catalogue = api_error_catalogue();

	pg_assert_true(isset($catalogue['precondition_failed']), 'precondition_failed is catalogued');
	pg_assert_same(412, isset($catalogue['precondition_failed']) ? (int) $catalogue['precondition_failed'][0] : 0, 'with 412');
}

// The helper's outcomes, run once.
function api_if_match_test_run_result()
{
	static $result = null;

	if ($result !== null) {
		return $result;
	}

	$output = '';

	if (function_exists('shell_exec')) {
		$command = escapeshellarg(PHP_BINARY) . ' '
			. escapeshellarg(__DIR__ . '/helpers/api_if_match_run.php') . ' 2>&1';

		$output = (string) shell_exec($command);
	}

	$marker = strrpos($output, '@@RESULT@@');
	$decoded = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

	$result = is_array($decoded) ? $decoded : array('error' => substr($output, 0, 2000));

	return $result;
}

// The GET handler runs inside the update and its answer gives the tag GET
// sends; the request is left as it was.
function test_api_if_match_reads_the_get_tag()
{
	$result = api_if_match_test_run_result();

	pg_assert_false(isset($result['error']), 'the helper answered: ' . (isset($result['error']) ? $result['error'] : ''));
	pg_assert_same(true, isset($result['tag_read']) ? $result['tag_read'] : null, 'the tag of the full GET answer');
	pg_assert_same(null, array_key_exists('tag_missing', $result) ? $result['tag_missing'] : 'unset', 'a 404 gives no tag');
	pg_assert_same('POST', isset($result['method_restored']) ? $result['method_restored'] : null, 'method restored');
	pg_assert_same(array('name' => 'Pencil'), isset($result['input_restored']) ? $result['input_restored'] : null, 'input restored');
	pg_assert_same('things.update', isset($result['route_restored']) ? $result['route_restored'] : null, 'route restored');
	pg_assert_same(false, isset($result['capture_off']) ? $result['capture_off'] : null, 'capture switched off');
}

// The headers the GET handler adds are dropped and the update's own kept; a
// capture that was on before the read stays on.
function test_api_if_match_read_restores_headers_and_capture()
{
	$result = api_if_match_test_run_result();

	pg_assert_same(array('X-RateLimit-Remaining' => '59'), isset($result['headers_restored']) ? $result['headers_restored'] : null, 'headers restored');
	pg_assert_same(true, isset($result['capture_kept']) ? $result['capture_kept'] : null, 'capture kept on');
}

// Through api_send(): absent, matching and * write; a changed or missing
// record is the 412 envelope.
function test_api_if_match_answers_through_api_send()
{
	$result = api_if_match_test_run_result();

	foreach (array('absent', 'matching', 'star') as $case) {
		pg_assert_same('write', isset($result[$case]) ? $result[$case] : null, $case . ': write');
	}

	$refused = array('status' => 412, 'code' => 'precondition_failed', 'message' => true, 'request_id' => true);

	pg_assert_same($refused, isset($result['changed']) ? $result['changed'] : null, 'changed: 412 envelope');
	pg_assert_same($refused, isset($result['missing']) ? $result['missing'] : null, 'missing: 412 envelope');

	$failed = array('status' => 500, 'code' => 'twin_broke', 'message' => true, 'request_id' => true);

	pg_assert_same($failed, isset($result['inner_error']) ? $result['inner_error'] : null, 'inner 5xx: that error, not 412');
}

// Two updates of one record wait for each other: the lock is named by the
// path and the values in it, and no update without a record in its path
// (a customer's own record, a new record) makes callers wait for each other.
function test_api_update_lock_names_the_record()
{
	$update = array('method' => 'POST', 'also_accepts' => array('PATCH'), 'path' => '/things/{id}');

	pg_assert_same('/things/7', api_update_lock_key($update, array('id' => 7, 'name' => 'Pen')));
	pg_assert_true(api_update_lock_key($update, array('id' => 7)) !== api_update_lock_key($update, array('id' => 8)), 'another record');
	pg_assert_same('/things/a%2Fb/parts/3', api_update_lock_key(array('method' => 'PATCH', 'path' => '/things/{code}/parts/{id}'), array('code' => 'a/b', 'id' => 3)));
	pg_assert_same('', api_update_lock_key(array('method' => 'PATCH', 'path' => '/storefront/customer'), array()), 'no record in the path');
	pg_assert_same('', api_update_lock_key(array('method' => 'GET', 'path' => '/things/{id}'), array('id' => 7)), 'a read');
	pg_assert_same('', api_update_lock_key(array('method' => 'POST', 'path' => '/things/{id}/send'), array('id' => 7)), 'an action');
}

// The REST router and the MCP server take it before the record is read: before
// the If-Match check and the handler.
function test_api_update_lock_before_the_record_is_read()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
	$lock = strpos($router, 'api_update_lock($route, $params);');
	pg_assert_true(($lock !== false) && ($lock < strpos($router, 'api_if_match_check($route);')), 'the router');

	$mcp = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
	$lock = strpos($mcp, 'api_update_lock($route, $values);');
	pg_assert_true(($lock !== false) && ($lock < strpos($mcp, "call_user_func(\$route['handler'], \$values);")), 'the MCP server');
}
