<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tools of a flow's assistant job an assistant outside the site
 * runs with the job's token (includes/workspace/assist_tools_api.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_tools_api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The site's own tools ask the application that calls for its scopes, and
// only while its call runs.
function test_workspace_assist_tools_api_as_the_caller()
{
	$app = array('id' => 9, 'scopes' => array('workspace:read'));
	$by = array('id' => 4, 'kind' => 'claude', 'handle' => 'claude');
	$seen = ws_assist_tools_api_as(array('id' => 1), $app, $by, function () {
		return array(ws_ai_app(), ws_ai_tool_app(), ws_canvas_ai_by(null));
	});

	pg_assert_same(array($app, $app, $by), $seen);
	pg_assert_same(null, ws_ai_tool_caller());
	pg_assert_same('ai', ws_canvas_ai_by(null)['kind']);

	try {
		ws_assist_tools_api_as(array('id' => 1), $app, $by, function () {
			throw new RuntimeException('stopped');
		});
	} catch (RuntimeException $stopped) {
		pg_assert_same(null, ws_ai_tool_caller(), 'given back though the call broke');
	}
}

// What the calls of a request hold is what its answer brings, and it counts.
function test_workspace_assist_tools_api_held()
{
	$row = array('ai_state' => json_encode(array('proposals' => array('changes' => array('task:create:1' => array('type' => 'task'), 'bulk:1' => array('count' => 4)), 'scheduled' => array(array('type' => 'flow'))), 'progress' => 'x')));

	pg_assert_same(array('changes', 'pages', 'scheduled'), array_keys(ws_assist_tools_api_held($row)));
	pg_assert_same(6, ws_assist_tools_api_count($row));

	foreach (array(null, '', 'broken', '{"progress":"x"}') as $none) {
		pg_assert_same(0, ws_assist_tools_api_count(array('ai_state' => $none)));
	}

	pg_assert_contains('$proposed + $held', pg_test_function_source('ws_assist_api_changes_propose'), 'the other route counts it too');
}

// Listed and run with the token alone, each past the job's own runner.
function test_workspace_assist_tools_api_routes()
{
	$routes = array_column(ws_assist_api_routes(), null, 'id');

	foreach (array('list' => 'GET', 'run' => 'POST') as $name => $method) {
		$route = $routes['workspace.assist_jobs.tools.' . $name];
		pg_assert_same(array($method, 'workspace/assist_tools_api.php'), array($route['method'], $route['file']));
		pg_assert_contains('ws_assist_tools_api_open($params)', pg_test_function_source($route['handler']));
	}

	$run = pg_test_function_source('ws_assist_tools_api_run');
	pg_assert_true(strpos($run, '$offered, true)') < strpos($run, 'ws_assist_tool_run('), 'only a tool the job is offered');
	pg_assert_true(strpos($run, 'api_dry_run_requested()') < strpos($run, 'ws_assist_tool_run('), 'a rehearsal runs no tool');
	pg_assert_true(strpos($run, '$offered, true)') < strpos($run, 'api_dry_run_requested()'), 'but says what is not offered');
	pg_assert_contains('ws_contact_values_read($row, $name, ws_assist_tool_run(', $run, 'a guest\'s answer holds no contact value');
	pg_assert_true(strpos($run, 'ws_assist_tool_run(') < strpos($run, 'if (!ws_content_rules_job_mark('), 'a private read is given only once the job is marked');
	pg_assert_true(strpos($run, 'RELEASE_LOCK') < strpos($run, 'api_dry_run_stop('), 'and keeps no lock');
	pg_assert_contains('ws_assist_tools_api_left_out(', pg_test_function_source('ws_assist_tools_api_list'));
	pg_assert_contains("(int) \$job['id'] !== (int) \$params['id']", pg_test_function_source('ws_assist_tools_api_open'), 'its own job alone');
}

// The hand-over names them only where there are any.
function test_workspace_assist_tools_api_handover()
{
	$parts = array('brief' => 'Do it.', 'record' => '', 'job_id' => 7, 'request_id' => 8, 'token' => 'pgj_7_x', 'kinds' => array('page' => 'Page'), 'changes' => array(), 'changes_max' => 5);
	$without = ws_assist_claude_handover_text($parts);
	pg_assert_same(false, strpos($without, '/tools'));
	$with = ws_assist_claude_handover_text($parts + array('tools' => array('draw_picture', 'propose_task')));
	pg_assert_contains('draw_picture, propose_task. GET /workspace/assist-jobs/7/tools', $with);
	pg_assert_same(1, substr_count($with, "\n") - substr_count($without, "\n"));
}

// Every tool in a line, and whole only those asked for.
function test_workspace_assist_tools_api_told()
{
	$tools = array(array('name' => 'draw', 'description' => 'Draw it. Long guide.', 'parameters' => array('a' => 1)), array('name' => 'write', 'description' => 'Write it', 'parameters' => array('b' => 1)));

	pg_assert_same(array(array('name' => 'draw', 'description' => 'Draw it.', 'parameters' => null), array('name' => 'write', 'description' => 'Write it', 'parameters' => null)), ws_assist_tools_api_told($tools, ''));
	pg_assert_same(array($tools[1]), ws_assist_tools_api_told($tools, 'write, other'));
}

// A person and an application's owner, as api_load_owner() gives them.
function workspace_assist_tools_api_person($id, $role, $given = array())
{
	return $given + array('id' => $id, 'role' => $role, 'username' => 'u' . $id, 'manage_ecommerce' => false, 'manage_contacts' => false, 'manage_forms' => false);
}

// The tools read as the person the flow runs for, so they are given only
// where the application's owner may reach all that person may.
function test_workspace_assist_tools_api_covers()
{
	$person = 'workspace_assist_tools_api_person';
	$contacts = array('manage_contacts' => true);

	pg_assert_same(false, ws_assist_tools_api_covers($person(1, 3), $person(2, 3, $contacts)), 'an owner without the contacts, a person who holds them');
	pg_assert_same(false, ws_assist_tools_api_covers($person(1, 3, $contacts), $person(2, 3, $contacts)), 'two users: neither is known to see fewer');
	pg_assert_same(false, ws_assist_tools_api_covers($person(1, 3, $contacts), $person(2, 0)), 'a user\'s application, an administrator\'s flow');
	pg_assert_same(false, ws_assist_tools_api_covers(null, $person(2, 0)));
	pg_assert_same(true, ws_assist_tools_api_covers($person(1, 0), $person(2, 3, $contacts)), 'an administrator\'s application');
	pg_assert_same(true, ws_assist_tools_api_covers($person(2, 3, $contacts), $person(2, 3, $contacts)), 'their own application');
}

// Staff read no private channel, task, note or mail of another: where the two
// differ, the area Workspace and the files of messages stay shut.
function test_workspace_assist_tools_api_apart()
{
	$as = function ($apart) {
		return ws_assist_tools_api_as(array('id' => 2), array('id' => 9, 'scopes' => array()), array(), function () {
			return array(ws_assist_tools_api_shut('', 'workspace'), ws_assist_tools_api_shut('task', null), ws_assist_tools_api_shut('calendar_event', null), ws_assist_tools_api_shut('page', null), ws_assist_tools_api_shut('', 'files'));
		}, $apart);
	};

	pg_assert_same(array(true, true, true, false, false), $as(true));
	pg_assert_same(array(false, false, false, false, false), $as(false), 'one person');
	pg_assert_same(false, ws_assist_tools_api_shut('task', null), 'the site\'s own assistant');

	$gate = pg_test_function_source('ws_assist_gate');
	pg_assert_true((strpos($gate, 'ws_assist_tools_api_shut(') !== false) && (strpos($gate, 'ws_assist_tools_api_shut(') < strpos($gate, '$facts = array(')), 'the gate asks it for a reading and a change alike');
	pg_assert_true(in_array('read_file', ws_assist_tools_api_left_out(true), true) && !in_array('read_file', ws_assist_tools_api_left_out(), true));

	$why = pg_test_function_source('ws_assist_tools_api_why');
	pg_assert_true((strpos($why, 'ws_assist_tools_api_covers(') !== false) && (strpos($why, 'ws_can_post_channel(') !== false), 'both people, and the channel it reports in');
	pg_assert_contains('ws_assist_tools_api_why(', pg_test_function_source('ws_assist_tools_api_both'));
	// A job of the Site keeper is no person's: none is given, before anybody is read.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
	pg_assert_same(null, ws_assist_tools_api_both(array('id' => 1, 'role' => 0), array('actor_id' => PG_SITE_KEEPER_ID, 'channel_id' => 1)));
	$open = pg_test_function_source('ws_assist_tools_api_open');
	pg_assert_contains('ws_assist_tools_api_both(', $open);
	pg_assert_contains('ws_assist_tools_api_both(', pg_test_function_source('ws_assist_claude_brief'), 'the hand-over names no tool the route refuses');
	pg_assert_contains('api_effective_scopes(', $open, 'and the person\'s own cap on the scopes');
}

// A box whose assistant gets no tools says so on the canvas, and why.
function test_workspace_assist_tools_api_said()
{
	$person = 'workspace_assist_tools_api_person';

	pg_assert_same('less', ws_assist_tools_api_why($person(1, 3), $person(2, 0), 1));
	pg_assert_same('', ws_assist_tools_api_why($person(2, 3), $person(2, 3), 0), 'their own application asks no channel');
	pg_assert_true(ws_assist_tools_api_warning('less') !== ws_assist_tools_api_warning('channel'));

	$graph = array('nodes' => array(array('id' => 'n1', 'kind' => 'assist', 'config' => array('assistant' => 'ai')), array('id' => 'n2', 'kind' => 'assist', 'config' => array('assistant' => 'mcp:4')), array('id' => 'n3', 'kind' => 'manual')));
	pg_assert_same(array(), ws_assist_tools_api_warnings(2, $graph), 'the site\'s own assistant, and one without a token');

	foreach (array('ws_flow_draft_checks', 'ws_flow_save_check') as $function) {
		pg_assert_contains('ws_assist_tools_api_warnings(', pg_test_function_source($function), $function);
	}
}
