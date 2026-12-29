<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's plan asked of an application agent
 * (includes/workspace/site_keeper_plan_queue.php): which request is such a
 * question, how long it waits, what a person is told, what the agent is
 * offered and what it cannot do, and that a replaced question writes nothing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_plan_queue_test_row($set = array())
{
	return $set + array('id' => 5, 'agent' => 'agent:4', 'message_id' => 0, 'status' => 'queued', 'error' => '', 'claimed_at' => 0, 'created_at' => 1000,
		'ai_state' => '{"keeper_plan":{"duties":[{"key":"a1","text":"Watch","ready":""}],"report_to":["a@b.example"],"channel":3}}');
}

function test_site_keeper_plan_queue_which_request_is_a_question()
{
	$asked = ws_keeper_question_of(site_keeper_plan_queue_test_row());

	pg_assert_same(array('a1', 3), array($asked['duties'][0]['key'], $asked['channel']));
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('message_id' => 8))), 'a message\'s request');
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('agent' => 'ai'))));
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('ai_state' => '{"wake":{"note":"keeper_plan"}}'))), 'a wake');
	pg_assert_same(null, ws_keeper_question_of(site_keeper_plan_queue_test_row(array('ai_state' => null))), 'replaced');
	pg_assert_same(null, ws_keeper_question_of(null));
}

function test_site_keeper_plan_queue_a_question_waits_a_day()
{
	$row = site_keeper_plan_queue_test_row();

	pg_assert_same(true, ws_keeper_question_waits($row, 1000 + 86399));
	pg_assert_same(false, ws_keeper_question_waits($row, 1000 + 86400));
	pg_assert_same(true, ws_keeper_question_waits(array('status' => 'running') + $row, 2000));
	pg_assert_same(false, ws_keeper_question_waits(array('status' => 'cancelled') + $row, 2000));
	pg_assert_same(false, ws_keeper_question_waits(null, 2000));

	pg_assert_same('', ws_keeper_question_ended_said($row, 2000), 'it waits');
	pg_assert_same('', ws_keeper_question_ended_said(array('status' => 'answered') + $row, 2000), 'it gave a plan');
	pg_assert_contains('No time', ws_keeper_question_ended_said(array('status' => 'failed', 'error' => 'No time') + $row, 2000));
	pg_assert_true(ws_keeper_question_ended_said($row, 1000 + 86400) !== '', 'nobody came');
	pg_assert_same('', ws_keeper_question_ended_said($row, 1000 + 2 * 86400), 'an old one is told no more');
}

function test_site_keeper_plan_queue_the_screen_waits()
{
	$all = array('ready' => true, 'open' => true, 'offered' => true);
	$view = function ($asked, $step) use ($all) {
		return ws_keeper_screen_view($all + (($asked === null) ? array() : array('asked' => $asked)), null, $step);
	};

	pg_assert_same(array('waiting', 'waiting', '1', '2'), array($view(true, ''), $view(true, '3'), $view(true, '1'), $view(true, '2')));
	pg_assert_same(array('2', '2', '1', 'empty'), array($view(false, '3'), $view(false, '2'), $view(false, '1'), $view(false, '')), 'it gave none');
	pg_assert_same(array('1', 'empty'), array($view(null, '3'), $view(null, '')));
}

// What an agent cannot do is said before it is chosen: every ready duty is
// placed, and none it is offered needs what no route gives.
function test_site_keeper_plan_queue_what_an_agent_cannot_do()
{
	$all = array_keys(ws_keeper_ready_duties());

	pg_assert_same(array(), array_diff($all, ws_keeper_outside_ready_not(array())), 'a new ready duty is placed in ws_keeper_outside_ready_not()');
	pg_assert_same(array('watch_site', 'watch_security', 'comments', 'mend_pages', 'news'), ws_keeper_outside_ready_not(array('order', 'form', 'page', 'product', 'task')));
	pg_assert_true(in_array('orders', ws_keeper_outside_ready_not(array('product')), true), 'its key reads no order');

	$types = array('page' => array('tag' => 'page'), 'task' => array('tag' => 'task'), 'note' => array('tag' => ''), 'calendar_event' => array('tag' => 'calendar_event'), 'comment' => array('tag' => ''));
	$row = function ($kinds) {
		return array('kinds' => array_fill_keys($kinds, array('update')));
	};
	pg_assert_same(true, ws_keeper_outside_area('page_info', $row(array('page')), $types, array('page' => '')));
	pg_assert_same(false, ws_keeper_outside_area('page_info', $row(array('page')), $types, array('order' => '')));
	pg_assert_same(false, ws_keeper_outside_area('comments', $row(array('comment')), $types, array('page' => '')), 'no route gives one');
	pg_assert_same(false, ws_keeper_outside_area('workspace', $row(array('task', 'note', 'calendar_event')), $types, array('calendar_event' => '')));
	pg_assert_same(false, isset(ws_keeper_outside_given()['task']));
}

// The answer is judged before the request is closed, and the request is
// closed before anything is kept.
function test_site_keeper_plan_queue_a_replaced_question_writes_nothing()
{
	$answer = pg_test_function_source('ws_keeper_question_answer');
	$facts = pg_test_function_source('ws_keeper_question_facts');
	$at = array_map(function ($call) use ($answer) {
		return strpos($answer, $call);
	}, array('ws_keeper_question_facts(', 'ws_keeper_ask_parse(', 'ws_keeper_plan_cut_new(', 'api_dry_run_stop(', 'ws_keeper_question_close(', 'ws_site_keeper_create(', 'ws_keeper_propose('));
	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true));
	pg_assert_same($sorted, $at);
	pg_assert_contains("((int) \$last['id'] !== (int) \$row['id'])", $facts, 'the newest alone');
	pg_assert_contains('ws_site_keeper_may($viewer)', $facts);
	pg_assert_contains('ws_site_keeper_assistant_refusal(', $facts);
	pg_assert_false(strpos($answer, 'ws_keeper_allow('), 'nothing is allowed by it');
}

/**
 * ws_site_keeper_agent_refusal() as it stands in the source, with the site
 * answered by $world: agent, marked, owner (role, disabled), passed.
 */
function site_keeper_plan_queue_test_refusal($world)
{
	if (!function_exists('PgKeeperAgentTest\ws_site_keeper_agent_refusal')) {
		eval('namespace PgKeeperAgentTest; class S { public static $w; } ' . pg_test_function_source('ws_site_keeper_agent_refusal') . '
			function lang($text) { return $text; }
			function ws_assist_agent_row($key) { return S::$w["agent"] ? array("id" => 4, "app_id" => 3) : null; }
			function ws_agent_asked_only($id) { return S::$w["marked"]; }
			function ws_claude_app($id) { return array("owner_user_id" => 7); }
			function ws_change_viewer_for_id($id) { return S::$w["owner"] ? array("id" => 7, "role" => S::$w["owner"][0]) : null; }
			function pg_user_id_is_disabled($id) { return S::$w["owner"][1]; }
			function ws_agent_test_passed($agent) { return S::$w["passed"]; }');
	}

	\PgKeeperAgentTest\S::$w = $world + array('agent' => true, 'marked' => true, 'owner' => array(0, false), 'passed' => true);

	return \PgKeeperAgentTest\ws_site_keeper_agent_refusal('agent:4');
}

function test_site_keeper_plan_queue_which_agent_can_be_the_keeper()
{
	pg_assert_same('', site_keeper_plan_queue_test_refusal(array()));
	pg_assert_same('', site_keeper_plan_queue_test_refusal(array('owner' => array(2, false))));
	pg_assert_contains('not active', site_keeper_plan_queue_test_refusal(array('agent' => false)));
	pg_assert_contains('Works only on what it is asked', site_keeper_plan_queue_test_refusal(array('marked' => false)));
	pg_assert_contains('not on the staff', site_keeper_plan_queue_test_refusal(array('owner' => array(3, false))));
	pg_assert_contains('not on the staff', site_keeper_plan_queue_test_refusal(array('owner' => array(0, true))));
	pg_assert_contains('not on the staff', site_keeper_plan_queue_test_refusal(array('owner' => null)));
	pg_assert_contains('security test', site_keeper_plan_queue_test_refusal(array('passed' => false)));
}
