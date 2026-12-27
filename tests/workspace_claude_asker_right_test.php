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
			. 'function api_has_scope($granted, $needed) { return in_array($needed, $granted, true); }'
			. 'function api_route_scope($route, $scopes) { return $route["scope"]; }'
			. 'function ws_api_claude_read_place($id, $owner, $claimed = false) { $GLOBALS["wcar"]["asked"][] = array($id, $claimed); return array("asker" => $GLOBALS["wcar"]["asker"]); }'
			. 'const WS_ASSIST_API_PROPOSE_ROUTE = "workspace.assist_jobs.changes.propose"; const WS_ASSIST_API_GET_ROUTE = "workspace.assist_jobs.get";'
			. 'function ws_api_asked_key() { return $GLOBALS["wcar"]["key"] ?? ($GLOBALS["wcar"]["claude"] ? "claude" : ""); }'
			. 'function ws_api_asked_agent() { return array("id" => 9); }'
			. 'function ws_api_asked_run_place($agent, $route, $params, $named) {}'
			. 'function ws_api_asked_records_stop($route, $named) {}'
			. 'function ws_api_asked_reader($owner, $asker) { return $owner; }'
			. 'function ws_api_claude_key_narrow() { return $GLOBALS["wcar"]["narrow"] ?? true; }'
			. 'function ws_api_claude_unnamed_place() { return ws_api_claude_key_narrow() ? array() : null; }'
			. 'function ws_ai_agent_where($agent) { return " AND agent = \'" . $agent . "\'"; }'
			. 'function ws_api_claude_request_text() { return "no request"; }'
			. 'function db_item($sql) { $GLOBALS["wcar"]["sql"] = $sql; $job = $GLOBALS["wcar"]["job"] ?? 0; return $job ? array("assist_job_id" => $job, "note_text" => $GLOBALS["wcar"]["review"] ?? "") : false; }'
			. 'function db_value($sql) { return $GLOBALS["wcar"]["open"] ?? 0; }'
			. 'function ws_assist_api_job() { return $GLOBALS["wcar"]["token"] ?? null; }'
			. 'function ws_assist_job($id) { return array("id" => $id, "actor_id" => 5, "status" => $GLOBALS["wcar"]["status"] ?? "running"); }'
			. 'function ws_assist_job_token_open($status) { return $status !== "done"; }'
			. 'function ws_assist_second_is($row) { return $row["note_text"] !== ""; }'
			. 'function ws_assist_gate($job, $type, $action, $id) { return in_array($type, array("product", "task"), true) ? "read" : "off"; }'
			// Who else is asked: workspace_assist_job_person_test.php.
			. 'function ws_assist_api_as_person($job, $route, $record) { return true; }'
			. 'function ws_ai_viewer($id) { return array("id" => $id); }'
			. 'function ws_assist_record_ref($viewer, $type, $id) { return array("label" => "a record"); }'
			. 'function ws_assist_item($job, $type, $id, $title) { $GLOBALS["wcar"]["items"][] = array($type, $id); return 1; }'
			. 'function ws_assist_log($job, $kind, $line, $item = 0) { $GLOBALS["wcar"]["log"][] = $kind; }'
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

		foreach (array('ws_api_asked_own_route', 'ws_api_claude_request_named', 'ws_api_claude_asker_stop', 'ws_api_claude_asker_reads', 'ws_api_claude_right_stop', 'ws_api_claude_rehearsed', 'ws_api_claude_job_stop', 'ws_api_claude_proposal_stop', 'ws_api_claude_site_work',
			'ws_assist_api_gate', 'ws_assist_api_refuse', 'ws_assist_api_record', 'ws_assist_api_record_routes') as $function) {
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

	// A job's changes are asked of the job's gate, for its person.
	pg_assert_true(isset($routes['workspace.assist_jobs.changes.propose']));
	unset($routes['workspace.assist_jobs.changes.propose']);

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

// A read of the site's records for a request: the key's permissions capped
// by the asker's rights, and run as them. Without a number, for another
// application, and the Workspace's own reads: as before.
function test_workspace_claude_asker_right_reads()
{
	$orders = array('id' => 'orders.list', 'method' => 'GET', 'path' => '/orders', 'scope' => 'orders:write', 'params' => array());
	$tasks = array('id' => 'tasks.list', 'path' => '/things', 'scope' => 'tasks:write') + $orders;
	$run = function ($route, $over = array()) {
		workspace_claude_asker_right_run($route + array('params' => array()), array(1 => array(200, ''), 5 => array(200, '')), array('claude' => false));
		$GLOBALS['wcar'] = $over + array('request' => 11, 'claude' => true, 'asker' => 5, 'answers' => array(1 => 1, 5 => 1), 'as' => array(), 'asked' => array(), 'said' => '');

		try {
			wcar_test\ws_api_claude_asker_stop($route, array());

			return array(wcar_test\api_current_app()['owner']['id'], wcar_test\api_current_scopes());
		} catch (RuntimeException $error) {
			return $error->getMessage();
		} finally {
			wcar_test\api_current_app(array('id' => 7, 'owner' => array('id' => 1)));
			wcar_test\api_current_scopes(array('tasks:write', 'orders:write'));
		}
	};
	$own = array(1, array('tasks:write', 'orders:write'));

	pg_assert_same('403 asker_may_not', $run($orders), 'a permission their rights do not give');
	pg_assert_same(array(5, array('tasks:write')), $run($tasks), 'read as them, with their permissions alone');
	pg_assert_same('403 asker_may_not', $run($tasks, array('answers' => array(1 => 1))), 'an account that is gone or switched off');
	pg_assert_same($own, $run($orders, array('request' => 0, 'narrow' => false)), 'no number, a key as before the update: its permissions');
	pg_assert_same('404 not_found', $run($orders, array('request' => 0)), 'no number');
	pg_assert_same($own, $run(array('path' => '/meta') + $orders, array('request' => 0)), 'what the site is');
	pg_assert_same($own, $run(array('path' => '/translations/jobs/{id}/items') + $orders, array('request' => 0)), 'the work the site hands it');
	pg_assert_same($own, $run($orders, array('claude' => false)), 'another application');
	pg_assert_same($own, $run($orders, array('asker' => 1)), 'the owner asked');
	pg_assert_same($own, $run(array('path' => '/workspace/tasks') + $orders), 'the Workspace narrows its own by the place');
	pg_assert_same($own, $run(array('params' => array(array('name' => 'request'))) + $orders), 'a route with a request of its own');
	pg_assert_contains('ws_api_claude_asker_stop($route, $values)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/batch.php'), 'an entry of a batch');
	pg_assert_contains("(\$name === 'request') && !isset(\$where['request'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php'), 'an MCP tool takes it unlisted');
}

// Every write route outside the Workspace, by Claude's key: refused and sent
// to the proposal, but the work the site hands it; another application's key
// is not touched.
function test_workspace_claude_asker_right_records_by_proposal()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$open = array();
	$refused = 0;

	foreach (api_schema() as $route) {
		if (($route['method'] === 'GET') || (strpos($route['path'], '/workspace/') === 0) || ((string) $route['scope'] === '')) {
			continue;
		}

		$asked = array('params' => array()) + $route;
		pg_assert_same('done', workspace_claude_asker_right_run($asked, array(), array('claude' => false)), $route['id'] . ', another application');
		pg_assert_same('done', workspace_claude_asker_right_run($asked, array(), array('narrow' => false)), $route['id'] . ', a key as before the update');
		$answer = workspace_claude_asker_right_run($asked, array());

		if ($answer === 'done') {
			$open[$route['path']] = true;
		} else {
			pg_assert_same('403 proposal_only', $answer, $route['id']);
			$refused++;
		}
	}

	ksort($open);
	pg_assert_same(array('/design/pages/{id}/proposals', '/files/drawings', '/files/drawings/3d-drafts'), array_keys($open), 'the work the site hands it');

	foreach (array('/translations/jobs/{id}/claim' => 'done', '/translations/jobs/{id}/results' => 'done', '/translations/glossary' => '403 proposal_only', '/erp/invoices' => '403 proposal_only') as $path => $answer) {
		pg_assert_same($answer, workspace_claude_asker_right_run(array('id' => $path, 'method' => 'POST', 'path' => $path, 'scope' => 'translations:write', 'params' => array()), array()), $path . ', a module\'s route');
	}
	pg_assert_true($refused > 180, 'the records of the site');
}

// The card of such a proposal: pressed by the person who asked alone, who
// needs the right for the record.
function test_workspace_claude_asker_right_the_press()
{
	$check = pg_test_function_source('ws_change_apply_check');
	pg_assert_contains("if ((int) \$change['requested_by'] !== (int) \$viewer['id'])", $check, 'the one who asked');
	pg_assert_contains("!ws_change_allowed(\$viewer, \$type, (int) \$change['record_id'])", $check, 'with the right');

	$member = array('id' => 5, 'role' => 3, 'member' => true, 'ecommerce' => false, 'contacts' => false, 'erp' => false, 'forms' => false);

	foreach (array('product', 'stock', 'order', 'contact') as $type) {
		pg_assert_false(ws_change_allowed($member, $type, 0), $type . ', a member without the right');
		pg_assert_true(ws_change_allowed(array('role' => 1, 'ecommerce' => true, 'contacts' => true) + $member, $type, 0), $type . ', with it');
	}
}

// A read that names no request is refused; a flow job's
// token names one, whether its request is still open or not.
function test_workspace_claude_asker_right_a_token_counts_as_a_number()
{
	$products = array('id' => 'products.list', 'path' => '/products');
	$as = array(5, array('tasks:write'));

	pg_assert_same('404 not_found', workspace_claude_asker_right_job_read($products, array()), 'neither');
	pg_assert_same($as, workspace_claude_asker_right_job_read($products, array('token' => array('id' => 43, 'actor_id' => 5))), 'the token');
	pg_assert_same($as, workspace_claude_asker_right_job_read($products, array('request' => 11)), 'the number');
}

// One read of Claude's in a flow job, of the person 5: the reader and the
// permissions it runs with, or the refusal.
function workspace_claude_asker_right_job_read($route, $over)
{
	$route += array('method' => 'GET', 'scope' => 'tasks:write', 'params' => array(), 'path_values' => array());
	workspace_claude_asker_right_run(array('id' => 'x', 'path' => '/x') + $route, array(1 => array(200, ''), 5 => array(200, '')), array('claude' => false));
	$GLOBALS['wcar'] = $over + array('request' => 0, 'claude' => true, 'asker' => 5, 'answers' => array(1 => 1, 5 => 1), 'as' => array(), 'asked' => array(), 'said' => '', 'log' => array(), 'items' => array());

	try {
		wcar_test\ws_api_claude_asker_stop($route, $route['path_values']);

		return array(wcar_test\api_current_app()['owner']['id'], wcar_test\api_current_scopes());
	} catch (RuntimeException $error) {
		return $error->getMessage();
	} finally {
		wcar_test\api_current_app(array('id' => 7, 'owner' => array('id' => 1)));
		wcar_test\api_current_scopes(array('tasks:write', 'orders:write'));
	}
}

// An application whose owner sees fewer rows than the person who asked: the
// owner's rows, with no permission the person does not have.
function test_workspace_claude_asker_right_an_agent_has_both_limits()
{
	$agent = array('key' => 'agent:9', 'request' => 11);
	$as = array(1, array('tasks:write'));

	pg_assert_same($as, workspace_claude_asker_right_job_read(array('id' => 'products.list', 'path' => '/products'), $agent), 'the owner\'s rows, the permissions of both');
	pg_assert_same('403 asker_may_not', workspace_claude_asker_right_job_read(array('id' => 'orders.list', 'path' => '/orders', 'scope' => 'orders:write'), $agent), 'one the person does not have');
}

// The token alone names the request: the job's own open one.
function test_workspace_claude_job_token_names_its_request()
{
	workspace_claude_asker_right_job_read(array('id' => 'products.list', 'path' => '/products'), array());
	$named = function ($over) {
		$GLOBALS['wcar'] = $over + array('request' => 0, 'claude' => true);

		return wcar_test\ws_api_claude_request_named();
	};
	$token = array('id' => 40, 'actor_id' => 5);

	pg_assert_same(77, $named(array('token' => $token, 'open' => 77)), 'the job\'s open request');
	pg_assert_same(11, $named(array('token' => $token, 'open' => 77, 'request' => 11)), 'a number sent is the one named');
	pg_assert_same(0, $named(array('token' => array('id' => 41) + $token, 'open' => 77, 'claude' => false)), 'another application\'s job');
	pg_assert_same(0, $named(array('open' => 77)), 'no token, no number');
}

// A read with the token runs as the person the job is for, a list too.
function test_workspace_claude_job_token_reads_as_the_jobs_person()
{
	$token = array('token' => array('id' => 42, 'actor_id' => 5));
	$as = array(5, array('tasks:write'));

	pg_assert_same($as, workspace_claude_asker_right_job_read(array('id' => 'products.list', 'path' => '/products'), $token), 'a list');
	pg_assert_same($as, workspace_claude_asker_right_job_read(array('id' => 'products.get', 'path' => '/products/{id}', 'path_values' => array('id' => 3)), $token), 'one record');
	pg_assert_same('403 asker_may_not', workspace_claude_asker_right_job_read(array('id' => 'orders.list', 'path' => '/orders', 'scope' => 'orders:write'), $token), 'a permission they do not have');
	pg_assert_same(array(1, array('tasks:write', 'orders:write')), workspace_claude_asker_right_job_read(array('id' => 'products.list', 'path' => '/products'), array('claude' => false) + $token), 'another application keeps its owner');
}

// The number of a flow job's request without the token passes the job's gate.
function test_workspace_claude_job_number_asks_the_jobs_gate()
{
	$read = function ($id, $path, $over = array(), $more = array()) {
		$answer = workspace_claude_asker_right_job_read(array('id' => $id, 'path' => $path) + $more, $over + array('request' => 11, 'job' => 40));

		return is_array($answer) ? $answer[0] : $answer;
	};

	pg_assert_same(5, $read('products.list', '/products'), 'a kind the box reads');
	pg_assert_same('403 outside_permission', $read('customers.list', '/customers'), 'a kind it has switched off');
	pg_assert_same(array('refused'), $GLOBALS['wcar']['log'], 'kept in the job\'s log');
	pg_assert_same('403 outside_permission', $read('users.list', '/users'), 'of no kind a job reads');
	pg_assert_same(1, $read('workspace.tasks.list', '/workspace/tasks'), 'the Workspace\'s own are narrowed by the place');
	pg_assert_same('403 outside_permission', $read('workspace.tasks.update', '/workspace/tasks/{id}', array(), array('method' => 'POST')), 'a write but the job\'s own');
	pg_assert_same('403 job_ended', $read('products.list', '/products', array('status' => 'done')));
	pg_assert_same(1, $read('workspace.claude.requests.brief', '/workspace/claude/requests/{id}/brief'), 'the request\'s own routes');
	pg_assert_same(5, $read('customers.list', '/customers', array('job' => 0)), 'a request that is no job\'s');

	$one = array('path_values' => array('id' => 3));
	$read('products.get', '/products/{id}', array(), $one);
	pg_assert_same(array(array('product', 3)), $GLOBALS['wcar']['items'], 'a record read is an item of the job');
	$read('products.get', '/products/{id}', array('review' => 'review'), $one);
	pg_assert_same(array(), $GLOBALS['wcar']['items'], 'not in a review of its changes');
}
