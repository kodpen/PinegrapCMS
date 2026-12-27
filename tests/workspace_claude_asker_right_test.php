<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two rights a write of Claude's needs, the application
 * owner's and that of the person who asked (ws_api_claude_asker_stop(),
 * includes/workspace/api_claude.php), over every write route that names a
 * request.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What a write answers. The owner is person 1, the one who asked person 5;
// $answers holds the status and words each gets from a rehearsal, person id
// => array(status, words). Returns 'done' when the write goes on to run with
// the owner's right, else the status and code it ends with.
function workspace_claude_asker_right_run($route, $answers, $over = array())
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$source = "namespace wcar_test;\n"
			. 'class ApiAnswerCaptured extends \Exception { public $status; public $body; }'
			. 'function lang($text) { return $text; }'
			. 'function api_request_input() { return array("request" => $GLOBALS["wcar"]["request"]); }'
			. 'function ws_api_is_claude() { return $GLOBALS["wcar"]["claude"]; }'
			. 'function ws_api_claude_read_place($id, $owner, $claimed) { $GLOBALS["wcar"]["asked"][] = array($id, $claimed); return array("asker" => $GLOBALS["wcar"]["asker"]); }'
			. 'function ws_api_claude_wider_stop($route, $params, $place) { $GLOBALS["wcar"]["wider"] = $place["asker"]; }'
			. 'function api_load_owner($id) { return isset($GLOBALS["wcar"]["answers"][$id]) ? array("id" => $id) : null; }'
			. 'function api_current_app($set = null) { static $app = array("id" => 7, "owner" => array("id" => 1)); if ($set !== null) { $app = $set; } return $app; }'
			. 'function api_dry_run_requested($set = null) { static $on = false; if ($set !== null) { $on = $set; } return $on; }'
			. 'function api_send_capture($set = null) { static $on = false; if ($set !== null) { $on = $set; } return $on; }'
			. 'function api_extra_headers($set = null) { return array(); }'
			. 'function api_current_scopes($set = null) { static $on = array("tasks:write", "orders:write"); if ($set !== null) { $on = $set; } return $on; }'
			. 'function api_effective_scopes($granted, $person) { return ($person["id"] === 1) ? $granted : array("tasks:write"); }'
			. 'function api_require_route($route) { $GLOBALS["wcar"]["scopes"][] = api_current_scopes(); }'
			. 'function api_fail_server() { throw new \RuntimeException("500 server"); }'
			. 'function api_send($status, $body, $code) { throw new \RuntimeException($status . " " . $code); }'
			. 'function api_fail($status, $code, $message) { $GLOBALS["wcar"]["said"] = $message; throw new \RuntimeException($status . " " . $code); }'
			. 'function handler($params) { if (!api_dry_run_requested() || !api_send_capture()) { throw new \LogicException("a real write"); }'
			. ' $given = $GLOBALS["wcar"]["answers"][api_current_app()["owner"]["id"]]; $GLOBALS["wcar"]["as"][] = api_current_app()["owner"]["id"];'
			. ' $answer = new ApiAnswerCaptured(); $answer->status = $given[0]; $answer->body = ($given[0] < 400) ? array("dry_run" => true) : array("error" => array("code" => "c" . $given[0], "message" => $given[1])); throw $answer; }';

		foreach (array('ws_api_claude_request_named', 'ws_api_claude_asker_stop', 'ws_api_claude_right_stop', 'ws_api_claude_rehearsed') as $function) {
			$source .= "\n" . pg_test_function_source($function);
		}

		eval($source);
	}

	$GLOBALS['wcar'] = $over + array('request' => 11, 'claude' => true, 'asker' => 5, 'answers' => $answers, 'as' => array(), 'asked' => array(), 'said' => '');
	$route['handler'] = 'wcar_test\handler';

	try {
		wcar_test\ws_api_claude_asker_stop($route, array());
	} catch (RuntimeException $error) {
		return $error->getMessage();
	}

	pg_assert_same(array(array('id' => 7, 'owner' => array('id' => 1)), false, false), array(wcar_test\api_current_app(), wcar_test\api_dry_run_requested(), wcar_test\api_send_capture()), $route['id'] . ' runs with the owner\'s right, for real');

	return 'done';
}

// The write routes that take a request, by id.
function workspace_claude_asker_right_routes()
{
	$out = array();

	foreach (ws_api_routes() as $route) {
		if (($route['method'] !== 'GET') && in_array('request', array_column($route['params'], 'name'), true)) {
			$out[$route['id']] = $route;
		}
	}

	return $out;
}

// Every route: without the asker's right refused, whichever way it is told,
// with it done; and every one of them can be rehearsed.
function test_workspace_claude_asker_right_every_write()
{
	$routes = workspace_claude_asker_right_routes();
	$owner = array(200, '');

	foreach ($routes as $id => $route) {
		pg_assert_true(!empty($route['dry_run']), $id . ' can be rehearsed');
		pg_assert_same('403 asker_may_not', workspace_claude_asker_right_run($route, array(1 => $owner, 5 => array(403, 'Only staff.'))), $id . ', no right');
		pg_assert_same('403 asker_may_not', workspace_claude_asker_right_run($route, array(1 => $owner, 5 => array(404, 'Not found.'))), $id . ', not theirs to see');
		pg_assert_same('done', workspace_claude_asker_right_run($route, array(1 => $owner, 5 => array(200, ''))), $id . ', with the right');
	}

	pg_assert_true(count($routes) > 200, 'every write that names a request');

	foreach (array('workspace.channels.members.remove', 'workspace.channels.owner', 'workspace.flows.delete') as $id) {
		pg_assert_true(isset($routes[$id]), $id . ' is among them');
	}
}

function test_workspace_claude_asker_right_what_is_told()
{
	$route = workspace_claude_asker_right_routes()['workspace.flows.delete'];
	$owner = array(200, '');

	workspace_claude_asker_right_run($route, array(1 => $owner, 5 => array(404, 'Flow not found.')));
	$unseen = $GLOBALS['wcar']['said'];
	workspace_claude_asker_right_run($route, array(1 => array(404, 'Flow not found.'), 5 => array(404, 'Flow not found.')));
	pg_assert_same($unseen, $GLOBALS['wcar']['said'], 'the same whether the thing is there or not');
	pg_assert_contains('The person who asked may not do this', $unseen);

	pg_assert_same('422 c422', workspace_claude_asker_right_run($route, array(1 => $owner, 5 => array(422, 'Give it to yourself.'))), 'a value that does not fit them: their own answer');
	pg_assert_same('done', workspace_claude_asker_right_run($route, array(1 => array(403, 'No application may.'), 5 => array(403, 'No application may.'))), 'refused to everybody in the same words: the write says it itself');
	pg_assert_same('403 asker_may_not', workspace_claude_asker_right_run($route, array(1 => $owner)), 'an account that is gone or switched off');
}

function test_workspace_claude_asker_right_whom_it_asks()
{
	$route = workspace_claude_asker_right_routes()['workspace.flows.delete'];
	$no = array(1 => array(200, ''), 5 => array(403, 'No.'));

	workspace_claude_asker_right_run($route, array(1 => array(200, ''), 5 => array(200, '')));
	pg_assert_same(array(array(11, true)), $GLOBALS['wcar']['asked'], 'the person is read from the claimed request\'s row');
	pg_assert_same(array(5), $GLOBALS['wcar']['as'], 'rehearsed as them');
	pg_assert_same(array(array('tasks:write')), $GLOBALS['wcar']['scopes'], 'with the permissions their rights allow');
	pg_assert_same(array('tasks:write', 'orders:write'), wcar_test\api_current_scopes(), 'the key keeps its own');

	pg_assert_same('done', workspace_claude_asker_right_run($route, $no, array('claude' => false)), 'another application');
	pg_assert_same('done', workspace_claude_asker_right_run($route, $no, array('request' => 0)), 'no request: the public channels, by ws_api_claude_reader()');
	pg_assert_same('done', workspace_claude_asker_right_run($route, $no, array('asker' => 1)), 'the owner asked');
	pg_assert_same('done', workspace_claude_asker_right_run($route, $no, array('asker' => 0)), 'nobody asked');
	pg_assert_same('done', workspace_claude_asker_right_run(array('method' => 'GET') + $route, $no), 'a read');
	pg_assert_contains("'asker' => (int) \$row['requested_by']", pg_test_function_source('ws_api_claude_read_place'));
}

// The router and the MCP tools ask alike, before the handler runs.
function test_workspace_claude_asker_right_both_doors()
{
	foreach (array('api/bootstrap.php', 'mcp/tools.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file);
		$stop = strpos($source, 'ws_api_claude_asker_stop($route, ');
		pg_assert_true(($stop !== false) && ($stop < strpos($source, "call_user_func(\$route['handler'], ", $stop)), $file);
	}
}
