<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a job's scope on the external API and the MCP server
 * (includes/workspace/api_assist_jobs.php): the job token made, checked and
 * ended with the job, the record a route reads, a write at each answer of
 * the gate, and the seams the router and the MCP runner call.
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
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// a job token is made from the job, the application and the secret
function test_workspace_assist_job_token_made()
{
	$token = ws_assist_job_token_make(42, 7, 'secret');

	pg_assert_true(strpos($token, 'pgj_42_') === 0, 'the token names its job');
	pg_assert_same($token, ws_assist_job_token_make(42, 7, 'secret'), 'the same job and application give the same token');
	pg_assert_true($token !== ws_assist_job_token_make(42, 8, 'secret'), 'another application gets another token');
	pg_assert_true($token !== ws_assist_job_token_make(43, 7, 'secret'), 'another job gets another token');
	pg_assert_true($token !== ws_assist_job_token_make(42, 7, 'other'), 'another site gets another token');
	pg_assert_same('', ws_assist_job_token_make(42, 7, ''), 'no secret, no token');
	pg_assert_same('', ws_assist_job_token_make(0, 7, 'secret'), 'no job, no token');
	pg_assert_same('', ws_assist_job_token_make(42, 0, 'secret'), 'no application, no token');
}

// a job token is checked against its job and the calling application
function test_workspace_assist_job_token_checked()
{
	$token = ws_assist_job_token_make(42, 7, 'secret');

	pg_assert_same(42, ws_assist_job_token_job_id($token));
	pg_assert_same(0, ws_assist_job_token_job_id('pgj_x_abc'));
	pg_assert_same(0, ws_assist_job_token_job_id('garbage'));
	pg_assert_same(0, ws_assist_job_token_job_id(array('pgj_42_a')));

	pg_assert_true(ws_assist_job_token_matches($token, 42, 7, 'secret'));
	pg_assert_false(ws_assist_job_token_matches($token, 42, 8, 'secret'), 'another application cannot use it');
	pg_assert_false(ws_assist_job_token_matches($token, 41, 7, 'secret'));
	pg_assert_false(ws_assist_job_token_matches(substr($token, 0, -1) . 'x', 42, 7, 'secret'), 'a changed token fails');
	pg_assert_false(ws_assist_job_token_matches($token, 42, 7, ''), 'no secret, nothing matches');
}

// a job token holds while the job is queued, running or waiting, and ends with it
function test_workspace_assist_job_token_ends_with_job()
{
	foreach (array('queued', 'running', 'waiting') as $status) {
		pg_assert_true(ws_assist_job_token_open($status), $status);
	}

	foreach (array('done', 'failed', 'stopped', 'ended', '') as $status) {
		pg_assert_false(ws_assist_job_token_open($status), $status);
	}
}

// the record a route reads is its resource and the id in its path
function test_workspace_assist_api_record()
{
	pg_assert_same(array('product', 12), ws_assist_api_record('products.get', array('id' => '12')));
	pg_assert_same(array('product', 12), ws_assist_api_record('products.price_history', array('id' => '12')));
	pg_assert_same(array('product', 0), ws_assist_api_record('products.list', array()));
	pg_assert_same(array('product_group', 3), ws_assist_api_record('product_groups.get', array('id' => '3')));
	pg_assert_same(array('order', 5), ws_assist_api_record('orders.get', array('id' => '5')));
	pg_assert_same(array('contact', 9), ws_assist_api_record('customers.get', array('id' => '9')));
	pg_assert_same(array('page', 4), ws_assist_api_record('pages.get', array('id' => '4')));
	pg_assert_same(array('calendar_event', 6), ws_assist_api_record('calendars.event_get', array('id' => '6')));
	pg_assert_same(array('form', 0), ws_assist_api_record('forms.get', array('id' => '2')), 'a form is read as its kind, its answers by submission');
	pg_assert_same(array('form', 15), ws_assist_api_record('forms.submission_get', array('id' => '2', 'submission_id' => '15')));
	pg_assert_same(null, ws_assist_api_record('webhooks.get', array('id' => '1')), 'a route of no record kind is outside every job');
	pg_assert_same(null, ws_assist_api_record('users.get', array('id' => '1')));
}

// a write of a job is applied, proposed or refused by the gate
function test_workspace_assist_api_write_answer()
{
	pg_assert_same('applied', ws_assist_api_write_answer('apply'));
	pg_assert_same('proposed', ws_assist_api_write_answer('propose'));
	pg_assert_same('refused', ws_assist_api_write_answer('read'));
	pg_assert_same('refused', ws_assist_api_write_answer('off'));
	pg_assert_same('refused', ws_assist_api_write_answer(''));
}

// the MCP argument job travels as the header, never to the route
function test_workspace_assist_mcp_job_argument()
{
	$route = array('id' => 'products.get', 'method' => 'GET', 'path' => '/products/{id}', 'params' => array(array('name' => 'id', 'in' => 'path', 'type' => 'int')));
	$split = pg_mcp_arguments($route, array('id' => 12, 'job' => 'pgj_42_abc'));

	pg_assert_same('pgj_42_abc', $split['job']);
	pg_assert_false(isset($split['input']['job']), 'job is no body key');
	pg_assert_same('', pg_mcp_arguments($route, array('id' => 12))['job']);
}

// the router and the MCP runner narrow a call to its job before the handler
function test_workspace_assist_api_seams()
{
	// bootstrap.php is read, not loaded: other tests stand in for its helpers.
	$bootstrap = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
	$router = substr($bootstrap, (int) strpos($bootstrap, 'function api_run()'));
	$mcp = pg_test_function_source('pg_mcp_route_run');

	pg_assert_true(strpos($router, 'api_job_scope(') !== false, 'api_run');
	pg_assert_true(strpos($router, 'api_job_scope(') < strpos($router, "call_user_func(\$route['handler'], \$params)"));
	pg_assert_true(strpos($mcp, 'X-Pinegrap-Job') !== false, 'MCP sets the header');
	pg_assert_true(strpos($mcp, 'api_job_scope(') < strpos($mcp, "call_user_func(\$route['handler'], \$values)"));
}

// a trial job's changes written through the job's route are kept as trial
// proposals, never stored pending or applied
function test_workspace_assist_api_trial_writes_nothing()
{
	$propose = pg_test_function_source('ws_assist_api_changes_propose');
	$keep = pg_test_function_source('ws_assist_api_trial_keep');
	// The last asking: the one that keeps the changes apart. An earlier one
	// refuses a chain in a trial, before a dry run as every refusal is.
	$trial = strrpos($propose, "!empty(\$job['trial'])");

	pg_assert_true($trial !== false, 'the route asks whether the job is a trial');
	pg_assert_true($trial > strpos($propose, 'api_dry_run_stop('), 'after the dry run stops');
	pg_assert_true($trial < strpos($propose, 'ws_changes_store('), 'before anything is stored pending');
	pg_assert_true(strpos($propose, 'ws_assist_api_trial_keep(') !== false, 'a trial keeps its changes apart');
	pg_assert_true(strpos($keep, "'stale'") !== false, 'kept stale, as the trial guard keeps them');
	pg_assert_true(strpos($keep, 'ws_assist_apply_at_once') === false, 'nothing is applied');
	pg_assert_true(strpos($keep, 'ws_changes_store') === false, 'nothing is stored pending');
}

// the job's route counts every change it keeps against the changes left,
// a record already changed included: the box's and the site's day's limit
// hold however often the same change is sent
function test_workspace_assist_api_changes_left()
{
	pg_assert_same(3, ws_assist_api_changes_left(10, 7, 0), 'the box\'s limit less what the job made');
	pg_assert_same(0, ws_assist_api_changes_left(7, 7, 0), 'nothing is left at the limit');
	pg_assert_same(0, ws_assist_api_changes_left(5, 7, 0), 'a day used up leaves nothing');
	pg_assert_same(2, ws_assist_api_changes_left(7, 7, 2), 'a further request may replace what waits, as its brief says');
	pg_assert_same(4, ws_assist_api_changes_left(10, 6, 2));

	$propose = pg_test_function_source('ws_assist_api_changes_propose');

	pg_assert_true(strpos($propose, 'ws_assist_api_changes_left(') !== false, 'the route counts what is left');
	pg_assert_true(strpos($propose, 'ws_assist_change_refusal(') === false, 'no change passes the limit for a record already held');
}
