<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a job of the "Complete with an assistant" flow box read on the
 * external API (includes/workspace/api_assist_jobs.php): the job's answer
 * from its row, items, changes and reader, its questions, the job named on
 * a run's step, the job_id of a proposed change and its filter, and the
 * route rows. The parts that run queries are read from the source.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_assist_jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A one-record job waiting on a question, with a proposal applied.
function workspace_assist_job_read_test_job($fields = array())
{
	$lines = array(
		array('t' => 1000, 'kind' => 'started', 'values' => array('assistant' => 'ai', 'mode' => 'single'), 'tokens' => 0, 'item' => 0),
		array('t' => 1001, 'kind' => 'record_read', 'values' => array('record_type' => 'page', 'record_id' => 4, 'title' => 'About us'), 'tokens' => 300, 'item' => 1),
		array('t' => 1002, 'kind' => 'question', 'values' => array('record_type' => 'page', 'record_id' => 4), 'tokens' => 0, 'item' => 1),
	);

	return $fields + array(
		'id' => 12, 'flow_id' => 3, 'run_id' => 40, 'node_id' => 'job', 'assistant' => 'ai', 'mode' => 'single', 'trial' => 0,
		'status' => 'waiting', 'outcome' => '', 'error' => 'The key was refused.', 'channel_id' => 2, 'message_id' => 70,
		'config' => json_encode(array('box_title' => 'Tidy texts', 'flow_name' => 'Weekly tidy')),
		'log' => implode('', array_map('ws_assist_log_line', $lines)), 'summary' => '', 'decide_until' => 5000,
		'created_at' => 999, 'started_at' => 1000, 'finished_at' => 0, 'updated_at' => 1002, 'tokens_in' => 300, 'tokens_out' => 20,
	);
}

function workspace_assist_job_read_test_items()
{
	return array(
		array('id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 4, 'title' => 'About us', 'status' => 'question', 'tokens' => 320,
			'question' => json_encode(array('text' => 'Keep the old address?', 'choices' => array('Yes', 'No'))), 'answer' => ''),
	);
}

function workspace_assist_job_read_test_reader($fields = array())
{
	return $fields + array('sees' => array('page' => true), 'assistant' => 'Pinegrap AI', 'memory' => array(), 'names' => array(), 'errors' => true, 'card_url' => '');
}

function workspace_assist_job_read_test_time($unix)
{
	return 'T' . $unix;
}

// The job's state, progress, log, questions and tokens, as the run record
// says them.
function test_workspace_assist_job_read_present()
{
	$changes = array(array('id' => 51, 'record_type' => 'page', 'record_id' => 4, 'status' => 'applied'), array('id' => 52, 'record_type' => 'page', 'record_id' => 4, 'status' => 'pending'));
	$out = ws_assist_api_job_present(workspace_assist_job_read_test_job(), workspace_assist_job_read_test_items(), $changes,
		workspace_assist_job_read_test_reader(array('tokens' => 900)), 2000, 'workspace_assist_job_read_test_time');

	pg_assert_same(array_keys(ws_assist_api_job_schema()), array_keys($out), 'every field the schema names, in its order');
	pg_assert_same(array(12, 40, 'Tidy texts', 'Weekly tidy', 'ai', 'Pinegrap AI', 'waiting', 'waiting', null, 70),
		array($out['id'], $out['run_id'], $out['box'], $out['flow_name'], $out['assistant'], $out['assistant_name'], $out['status'], $out['state'], $out['outcome'], $out['card_message_id']));
	pg_assert_same(array('total' => 1, 'looked' => 1, 'skipped' => 0, 'left' => 0, 'questions' => 1, 'proposed' => 2, 'applied' => 1, 'rejected' => 0, 'pending' => 1, 'undone' => 0), $out['progress']);
	pg_assert_same(array('input' => 300, 'output' => 20, 'total' => 900, 'advisor' => 0), $out['tokens'], 'an open job counts its requests as they stand');
	pg_assert_same(array('started', 'record_read', 'question'), array_column($out['log'], 'kind'));
	pg_assert_same(array('T1000', 'Job started'), array($out['log'][0]['at'], $out['log'][0]['text']));
	pg_assert_same('', $out['log_empty']);
	pg_assert_same(array('T5000', 'T999', 'T1000', null), array($out['decide_until'], $out['created_at'], $out['started_at'], $out['finished_at']));
	pg_assert_same('The key was refused.', $out['error'], 'an editor reads the error');
	pg_assert_same(array(array('item_id' => 1, 'position' => 1, 'record' => array('type' => 'page', 'id' => 4, 'name' => 'About us'),
		'question' => 'Keep the old address?', 'choices' => array('Yes', 'No'), 'answer' => '', 'open' => true)), $out['questions']);

	$ended = ws_assist_api_job_present(workspace_assist_job_read_test_job(array('status' => 'done', 'outcome' => 'changed', 'finished_at' => 1500)),
		workspace_assist_job_read_test_items(), $changes, workspace_assist_job_read_test_reader(array('errors' => false)), 2000, 'workspace_assist_job_read_test_time');

	pg_assert_same(array('changed', 'done', 'T1500', ''), array($ended['outcome'], $ended['state'], $ended['finished_at'], $ended['error']), 'a reader who does not edit reads no error');
	pg_assert_same(320, $ended['tokens']['total'], 'an ended job counts its own sum');
}

// The advisor's tokens: the job's sum beside its tokens, in none of them,
// and a line's own on the line.
function test_workspace_assist_job_read_advisor()
{
	$job = workspace_assist_job_read_test_job();
	$job['log'] = implode('', array_map('ws_assist_log_line', ws_assist_advisor_on_line(ws_assist_log_lines($job['log']), 1, 24000)));
	$job['config'] = json_encode(ws_assist_advisor_added(ws_assist_advisor_added(json_decode($job['config'], true), 31, 24000), 32, 17000));
	$out = ws_assist_api_job_present($job, workspace_assist_job_read_test_items(), array(), workspace_assist_job_read_test_reader(array('tokens' => 900)), 2000, 'workspace_assist_job_read_test_time');

	pg_assert_same(array('input' => 300, 'output' => 20, 'total' => 900, 'advisor' => 41000), $out['tokens']);
	pg_assert_same(array(0, 24000, 0), array_column($out['log'], 'advisor'));
	pg_assert_same(array(0, 300, 0), array_column($out['log'], 'tokens'));
}

// A job that never started says why in log_empty; a question about a
// record the reader may not read names "A record"; one answered is closed.
function test_workspace_assist_job_read_empty_and_hidden()
{
	$out = ws_assist_api_job_present(workspace_assist_job_read_test_job(array('log' => '', 'status' => 'failed', 'outcome' => 'failed')), array(), array(),
		workspace_assist_job_read_test_reader(), 2000, 'workspace_assist_job_read_test_time');

	pg_assert_same(array(), $out['log']);
	pg_assert_same('The key was refused.', $out['log_empty']);

	$items = workspace_assist_job_read_test_items();
	$items[0]['status'] = 'proposed';
	$items[0]['answer'] = 'Yes';
	$items[] = array('id' => 2, 'position' => 2, 'record_type' => 'page', 'record_id' => 5, 'title' => 'Plain', 'status' => 'nothing', 'question' => null, 'answer' => '');
	$questions = ws_assist_api_job_questions($items, array());

	pg_assert_same(1, count($questions), 'an item that asked nothing is no question');
	pg_assert_same(array('A record', '', '', array(), false),
		array($questions[0]['record']['name'], $questions[0]['question'], $questions[0]['answer'], $questions[0]['choices'], $questions[0]['open']));

	$sees = array('sees' => array('page' => true));
	pg_assert_same('Yes', ws_assist_api_job_questions($items, $sees)[0]['answer']);
	pg_assert_same('', ws_assist_api_job_questions($items, $sees + array('closed' => array('page' => array((int) $items[0]['record_id']))))[0]['answer'], 'a page the reader may not open');
}

// A run's assist step names its job; another kind of step none.
function test_workspace_assist_job_read_step()
{
	pg_assert_same(array('job_id' => 12, 'status' => 'running', 'outcome' => null), ws_assist_api_step_job(array('id' => 12, 'status' => 'running', 'outcome' => 'changed')));
	pg_assert_same(array('job_id' => 12, 'status' => 'done', 'outcome' => 'nothing'), ws_assist_api_step_job(array('id' => 12, 'status' => 'done', 'outcome' => 'nothing')));
	pg_assert_same(null, ws_assist_api_step_job(null));
	pg_assert_same(array_keys(ws_assist_api_step_job_schema()), array_keys(ws_assist_api_step_job(array('id' => 1, 'status' => 'done', 'outcome' => ''))));

	$graph = array('nodes' => array(array('id' => 'job', 'kind' => 'assist', 'config' => array()), array('id' => 'post', 'kind' => 'post', 'config' => array())), 'edges' => array());
	$step = array('id' => 77, 'node_id' => 'job', 'pass' => 0, 'status' => 'waiting', 'outcome' => '', 'effect' => '', 'attempt' => 1, 'ready_at' => 0, 'claimed_at' => 0, 'finished_at' => 0, 'result' => '');
	$jobs = array(77 => array('id' => 12, 'step_id' => 77, 'status' => 'waiting', 'outcome' => ''));

	pg_assert_same(12, ws_api_flow_run_step_present($step, $graph, false, null, $jobs)['assist']['job_id']);
	pg_assert_same(null, ws_api_flow_run_step_present($step, $graph, false, null, array())['assist'], 'a box that started no job');
	pg_assert_same(null, ws_api_flow_run_step_present(array('node_id' => 'post') + $step, $graph, false, null, $jobs)['assist'], 'another kind of box');
	pg_assert_same('WorkspaceFlowRunAssistJob?', ws_api_flow_run_step_schema()['assist']);
}

// A proposed change names its job; the list is filtered by it.
function test_workspace_assist_job_read_change_job_id()
{
	pg_assert_same('integer?', ws_api_change_schema()['job_id']);
	pg_assert_contains("'job_id'              => ((int) (\$row['assist_job_id'] ?? 0) > 0)", pg_test_function_source('ws_api_change_present'));
	pg_assert_contains("c.assist_job_id = '\" . (int) \$params['job_id']", pg_test_function_source('ws_api_changes_list'));

	$names = array();

	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.changes.list') {
			$names = array_column($route['params'], 'name');
		}
	}

	pg_assert_true(in_array('job_id', $names, true), 'the changes list takes job_id');
}

// The read route, who reaches a job, and the job reading itself with its
// token while any other job stays refused.
function test_workspace_assist_job_read_route()
{
	$route = ws_assist_api_routes()[0];

	pg_assert_same(array('workspace.assist_jobs.get', 'GET', '/workspace/assist-jobs/{id}', 'workspace:read', 'WorkspaceAssistJob'),
		array($route['id'], $route['method'], $route['path'], $route['scope'], $route['returns']));

	$access = pg_test_function_source('ws_assist_api_job_access');
	pg_assert_contains('ws_flow_run_for($viewer', $access);
	pg_assert_contains('ws_api_flow_run_reachable(', $access);
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $access);
	pg_assert_contains('ws_claude_channel_allowed($channel)', $access);
	pg_assert_contains("api_fail_not_found(lang('Job'))", pg_test_function_source('ws_assist_api_job_or_404'));
	pg_assert_contains('ws_assist_api_job_answer(', pg_test_function_source('ws_assist_api_job_get'));
	pg_assert_contains("(\$route_id === WS_ASSIST_API_GET_ROUTE) && ((int) (\$path['id'] ?? 0) === (int) \$job['id'])", pg_test_function_source('ws_assist_api_gate'));
	pg_assert_same(null, ws_assist_api_record(WS_ASSIST_API_GET_ROUTE, array('id' => 9)), 'another job is a read of no kind, refused');
}
