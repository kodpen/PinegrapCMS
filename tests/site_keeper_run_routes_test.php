<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the routes of an application agent that is the Site keeper
 * (includes/workspace/api_site_keeper_run.php): its duties, the notebook of
 * the duty at work and one single wake; that each passes the check of every
 * call first, that a trial keeps nothing, and what a refusal answers.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_site_keeper_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * A handler as it stands in the source, with the site and the functions of
 * the notebook and the wakes answered by $world: job, outside, stop, done. Gives what was answered and what was asked, in order.
 */
function site_keeper_run_routes_test_call($handler, $params, $world = array())
{
	if (!class_exists('PgKeeperRoutesTest\S', false)) {
		$source = '';

		foreach (array('ws_api_keeper_run_job', 'ws_api_keeper_notebook', 'ws_api_keeper_said', 'ws_api_keeper_note', 'ws_api_keeper_wake', 'ws_api_keeper_trial_stop') as $name) {
			$source .= preg_replace('/^\s*require_once\([^\n]*\n/m', '', pg_test_function_source($name)) . "\n";
		}

		eval('namespace PgKeeperRoutesTest; class S { public static $w; public static $asked; } class Answer extends \Exception {} ' . $source . '
			function answer($what) { throw new Answer(json_encode($what)); }
			function lang($text) { return $text; }
			function ws_keeper_outside_words($text) { return \ws_keeper_outside_words($text); }
			function api_ok($data) { answer(array(200, $data)); }
			function api_fail($status, $code, $text) { answer(array($status, $code)); }
			function api_fail_validation($text, $field) { answer(array(422, $field, $text)); }
			function api_dry_run_requested() { return S::$w["dry"]; }
			function api_dry_run_stop($would) { if (S::$w["dry"]) { answer(array(200, "would be " . $would)); } }
			function ws_api_agent_caller() { return array("id" => 4); }
			function ws_assist_api_job() { return S::$w["job"]; }
			function ws_assist_job($id) { return S::$w["job"]; }
			function ws_keeper_outside_is($job) { return S::$w["outside"]; }
			function ws_keeper_outside_call($job, $tool, $args) { S::$asked[] = $tool; if (S::$w["stop"]) { api_fail(409, "closed", ""); } }
			function ws_keeper_notebook_given($job) { S::$asked[] = "given"; return array("page" => "#1 a", "common" => "", "size" => "Full"); }
			function ws_keeper_note_run($job, $args, $now, $keep) { S::$asked[] = $args; S::$asked[] = $keep; return S::$w["done"]; }
			function ws_site_keeper_wake_run($job, $args, $now, $keep) { S::$asked[] = $args; S::$asked[] = $keep; return S::$w["done"]; }');
	}

	\PgKeeperRoutesTest\S::$w = $world + array('job' => array('id' => 9, 'trial' => 0), 'outside' => true, 'stop' => false, 'dry' => false, 'done' => array('ok' => true, 'note' => 'Kept.'));
	\PgKeeperRoutesTest\S::$asked = array();

	try {
		call_user_func('PgKeeperRoutesTest\\' . $handler, $params);
	} catch (\PgKeeperRoutesTest\Answer $answer) {
		return array(json_decode($answer->getMessage(), true), \PgKeeperRoutesTest\S::$asked);
	}

	return null;
}

function test_site_keeper_run_routes_need_the_runs_token()
{
	foreach (array('ws_api_keeper_notebook', 'ws_api_keeper_note', 'ws_api_keeper_wake') as $handler) {
		pg_assert_same(array(array(403, 'job_token_invalid'), array()), site_keeper_run_routes_test_call($handler, array(), array('job' => null)), $handler);
		pg_assert_same(array(array(403, 'job_token_invalid'), array()), site_keeper_run_routes_test_call($handler, array(), array('outside' => false)), $handler . ': another job');
		pg_assert_same(array(409, 'closed'), site_keeper_run_routes_test_call($handler, array(), array('stop' => true))[0], $handler . ': paused or late');
		pg_assert_same(1, count(site_keeper_run_routes_test_call($handler, array(), array('stop' => true))[1]), $handler . ': nothing after the check');
	}
}

function test_site_keeper_run_routes_the_notebook()
{
	pg_assert_same(array(array(200, array('page' => '#1 a', 'common' => '', 'size' => 'Full')), array('keeper_notebook', 'given')), site_keeper_run_routes_test_call('ws_api_keeper_notebook', array()));

	$kept = site_keeper_run_routes_test_call('ws_api_keeper_note', array('text' => 'x', 'kind' => 'waits', 'common' => true, 'job' => 5));
	pg_assert_same(array(200, array('note' => 'Kept.')), $kept[0]);
	pg_assert_same(array('keeper_note', array('text' => 'x', 'kind' => 'waits'), true), $kept[1], 'never the page every duty reads');

	pg_assert_same(array(200, array('note' => 'Full: with POST /workspace/agent-keeper/notes, drop one.')), site_keeper_run_routes_test_call('ws_api_keeper_note', array('text' => 'x'), array('done' => array('note' => 'Full: with keeper_note, drop one.')))[0], 'no tool an agent lacks');
	pg_assert_same(array(422, 'text', 'Too long.'), site_keeper_run_routes_test_call('ws_api_keeper_note', array('text' => 'x'), array('done' => array('error' => 'Too long.')))[0]);
}

function test_site_keeper_run_routes_one_single_wake()
{
	$args = array('at' => '2026-12-28 09:00', 'matter' => 'order 7', 'note' => 'Paid?');
	$set = site_keeper_run_routes_test_call('ws_api_keeper_wake', $args + array('duty' => 'another'));

	pg_assert_same(array(200, array('note' => 'Kept.')), $set[0]);
	pg_assert_same(array('set_wake', $args, true), $set[1], 'by the door of the site\'s own runner, which names the duty itself');
	pg_assert_same(array(422, 'at', 'Waits already.'), site_keeper_run_routes_test_call('ws_api_keeper_wake', $args, array('done' => array('error' => 'Waits already.')))[0]);
	pg_assert_same(array(422, 'note', 'No.'), site_keeper_run_routes_test_call('ws_api_keeper_wake', $args, array('done' => array('error' => 'No.', 'field' => 'note')))[0], 'the field it is about');
}

function test_site_keeper_run_routes_a_trial_keeps_nothing()
{
	foreach (array('ws_api_keeper_note' => 'keeper_note', 'ws_api_keeper_wake' => 'set_wake') as $handler => $tool) {
		$done = site_keeper_run_routes_test_call($handler, array('text' => 'x'), array('job' => array('id' => 9, 'trial' => 1)));
		pg_assert_same(200, $done[0][0]);
		pg_assert_same(array($tool), $done[1], $handler);
	}
}

function test_site_keeper_run_routes_the_duties()
{
	$duties = array(
		array('key' => 'a1', 'name' => 'Orders', 'text' => 'Watch the orders.', 'can' => true, 'reads' => array('order'), 'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'every' => 1, 'time' => '09:00'))),
		array('key' => 'b2', 'name' => 'Tasks', 'text' => 'Do the tasks.', 'can' => false),
	);
	$keeper = array('living' => true, 'state' => 'set_up', 'assistant' => 'agent:4', 'allowed_by' => 1, 'allowed_at' => 5, 'permission' => array('v' => WS_KEEPER_PERMISSION_VERSION, 'allowed' => array('v' => 1, 'assistant' => 'agent:4', 'duties' => $duties)));
	$told = ws_api_keeper_duties_present($keeper, array('a1' => 7), array('id' => 1));

	pg_assert_same(array('set_up', 1), array($told['state'], count($told['duties'])), 'one that cannot be done is none');
	pg_assert_same(array('a1', 'Watch the orders.', true), array($told['duties'][0]['key'], $told['duties'][0]['text'], $told['duties'][0]['paused']));
	pg_assert_same(array(lang(array('string' => 'Every day at {var:1}', 'vars' => '09:00'))), $told['duties'][0]['wakes']);
	pg_assert_same(array('state' => 'paused', 'duties' => array()), ws_api_keeper_duties_present(array('state' => 'paused') + $keeper, array(), array('id' => 1)), 'a paused keeper is given none');
}

// Its own routes alone: tools for an agent's key, and no way for a job of
// anybody else.
function test_site_keeper_run_routes_are_the_agents_own()
{
	foreach (ws_keeper_run_api_routes() as $route) {
		pg_assert_same('agent', $route['mcp'], $route['id']);
		pg_assert_same(0, strpos($route['id'], 'workspace.agent_keeper.'), $route['id']);
		pg_assert_same(true, ws_api_asked_own_route($route['path']), $route['id']);
	}

	pg_assert_contains('if ($keeper && (strpos($route_id, \'workspace.agent_keeper.\') === 0))', pg_test_function_source('ws_assist_api_gate'));
}

// A rehearsal is judged as the call is and keeps nothing.
function test_site_keeper_run_routes_a_rehearsal_is_judged()
{
	foreach (array('ws_api_keeper_note' => 'noted', 'ws_api_keeper_wake' => 'set') as $handler => $would) {
		$done = site_keeper_run_routes_test_call($handler, array('text' => 'x'), array('dry' => true));
		pg_assert_same(array(200, 'would be ' . $would), $done[0]);
		pg_assert_same(false, end($done[1]), $handler);
		pg_assert_same(422, site_keeper_run_routes_test_call($handler, array('text' => 'x'), array('dry' => true, 'done' => array('error' => 'No.')))[0][0]);
	}
}
