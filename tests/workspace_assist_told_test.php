<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who is told what an assistant's job wrote in its own words
 * (includes/workspace/assist_told.php): what a job keeps of what it was given
 * to read, who may read all of it, and what everybody else reads instead.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
require_once(__DIR__ . '/helpers/function_text.php');

function _assist_told_job($read, $assistant = 'ai')
{
	return array('id' => 1, 'assistant' => $assistant, 'config' => json_encode(($read === null) ? array() : array('read' => $read)));
}

function _assist_told_opens($ids)
{
	return function ($rows) use ($ids) {
		return !array_diff(array_column($rows, 'record_id'), $ids);
	};
}

function test_workspace_assist_told_reads()
{
	pg_assert_same(array('product:35'), ws_assist_told_reads('read_record', array('type' => 'product', 'id' => 35), array()));
	pg_assert_same(array('customers:read'), ws_assist_told_reads('search_records', array('type' => 'contact'), array()));
	pg_assert_same(array('orders:read', 'pages:read'), ws_assist_told_reads('search_records', array('type' => 'all'), array('order', 'label', 'page')));
	pg_assert_same(array('orders:read'), ws_assist_told_reads('read_report', array('report' => 'customer_value'), array()));
	pg_assert_same(array('erp:read'), ws_assist_told_reads('read_module', array('kind' => 'invoices'), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('read_report', array('report' => 'no-such'), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('list_mail', array(), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('a_tool_added_later', array(), array()), 'a tool nobody placed is not known');
	pg_assert_same(array(), ws_assist_told_reads('propose_change', array('type' => 'product', 'id' => 3), array()));
}

function test_workspace_assist_told_start()
{
	$run = array('subject_type' => 'order', 'subject_id' => 7);

	pg_assert_same(array(), ws_assist_told_start(array(), 'Look.', array('kind' => 'none'), array()));
	pg_assert_same(array('order:7'), ws_assist_told_start($run, 'Look.', array('kind' => 'none'), array()));
	pg_assert_same(array('other'), ws_assist_told_start(array(), 'Read {{trigger.comment}}', array('kind' => 'none'), array()));
	pg_assert_same(array('other'), ws_assist_told_start(array(), 'Look.', array('kind' => 'one'), array()));
	pg_assert_same(array('orders:read'), ws_assist_told_start(array(), 'Look.', array(), array('read' => array('orders:read'))), 'a second try knows what the first read');
	pg_assert_same(array('other'), ws_assist_told_start(array(), 'Look.', array(), array('mode' => 'single')), 'of an older try nothing is known');
}

function test_workspace_assist_told_open()
{
	$store = array('id' => 4, 'role' => 3, 'ecommerce' => true, 'contacts' => false);
	$both = array('contacts' => true) + $store;
	$none = _assist_told_opens(array());

	pg_assert_true(ws_assist_told_open($store, _assist_told_job(array()), $none), 'a job that read nothing');
	pg_assert_true(ws_assist_told_open($store, _assist_told_job(array('orders:read', 'products:read')), $none));
	pg_assert_false(ws_assist_told_open($store, _assist_told_job(array('orders:read', 'customers:read')), $none), 'all of it, not some');
	pg_assert_false(ws_assist_told_open($both, _assist_told_job(array('customers:read')), $none), 'contacts of a user role go by their group');
	pg_assert_true(ws_assist_told_open(array('role' => 2) + $both, _assist_told_job(array('customers:read')), $none));

	// A right that says nothing of a single record, and what is not known.
	foreach (array('pages:read', 'files:read', 'tasks:read', 'workspace:read', 'visitors:read', 'gift_cards:read', 'other') as $key) {
		pg_assert_false(ws_assist_told_open(array('role' => 0) + $both, _assist_told_job(array($key)), $none), $key);
	}

	pg_assert_true(ws_assist_told_open($store, _assist_told_job(array('page:5')), _assist_told_opens(array(5))));
	pg_assert_false(ws_assist_told_open($store, _assist_told_job(array('page:5', 'task:6')), _assist_told_opens(array(5))));
	pg_assert_false(ws_assist_told_open($both, _assist_told_job(null), $none), 'a job from before kept nothing');
	pg_assert_false(ws_assist_told_open($both, _assist_told_job(array(), 'claude'), $none), 'its reads are not seen here');
}

// The run's readers and the job's deciders are told whatever it read, and a
// message is written in the job's words only where the whole channel is.
function test_workspace_assist_told_by_run_and_channel()
{
	if (!function_exists('PgTestAssistTold\\ws_assist_told')) {
		$own = '
			class S { public static $run = "", $decides = 0, $outsider = false; }
			function ws_flow_run($id) { return array("id" => $id); }
			function ws_flow($id) { return array("id" => $id); }
			function ws_flow_run_access($viewer) { return ($viewer["id"] === 9) ? S::$run : ""; }
			function ws_assist_reply_may($viewer) { return $viewer["id"] === S::$decides; }
			function ws_channel($id) { return array("id" => $id); }
			function ws_change_channel_outsider() { return S::$outsider; }
			function ws_team_ids() { return array(1, 4, 9); }
			function ws_ai_viewers($ids) { return array(1 => array("id" => 1, "role" => 0, "ecommerce" => true), 4 => array("id" => 4, "role" => 3, "ecommerce" => true), 9 => array("id" => 9, "role" => 3, "reads" => false)); }
			function ws_can_read_channel($person) { return $person["reads"] ?? true; }
			function ws_assist_rows_reach($viewer, $rows) { return array(); }
		';
		eval('namespace PgTestAssistTold;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_told', 'ws_assist_told_channel'), $own)));
	}

	$job = array('run_id' => 3, 'flow_id' => 2, 'channel_id' => 5, 'actor_id' => 1);
	$orders = _assist_told_job(array('orders:read')) + $job;
	$other = _assist_told_job(array('other')) + $job;
	$nine = array('id' => 9, 'role' => 3);

	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, $orders));
	pg_assert_false(\PgTestAssistTold\ws_assist_told(null, $orders));
	pg_assert_true(\PgTestAssistTold\ws_assist_told(array('id' => 1), $other), 'it read with this person\'s rights');
	\PgTestAssistTold\S::$run = 'read';
	pg_assert_true(\PgTestAssistTold\ws_assist_told($nine, $other), 'who may open the run');
	\PgTestAssistTold\S::$run = '';
	\PgTestAssistTold\S::$decides = 9;
	pg_assert_true(\PgTestAssistTold\ws_assist_told($nine, $other), 'who decides on the job');
	\PgTestAssistTold\S::$decides = 0;

	pg_assert_true(\PgTestAssistTold\ws_assist_told_channel($orders), 'the one without the right does not read the channel');
	pg_assert_false(\PgTestAssistTold\ws_assist_told_channel($other));
	\PgTestAssistTold\S::$outsider = true;
	pg_assert_false(\PgTestAssistTold\ws_assist_told_channel($orders), 'a guest reads there too');
	\PgTestAssistTold\S::$outsider = false;
}

function test_workspace_assist_told_card_and_reason()
{
	$job = array('id' => 1, 'status' => 'failed', 'outcome' => 'failed', 'mode' => 'single', 'error' => 'Words of a record.', 'summary' => 'Words of a record.', 'config' => '{"failed_by":"limit"}', 'log' => '');
	$line = function ($job, $told) {
		return ws_assist_card_data($job, array(), array(), array(), array('told' => $told, 'sees' => array(), 'may_stop' => false, 'run_url' => '', 'actor' => '', 'stopped_by' => ''), 1000)['line'];
	};
	$done = array('status' => 'done', 'outcome' => 'changed', 'applied' => 1) + $job;

	pg_assert_same('Words of a record.', $line($job, true));
	pg_assert_same('The job reached a limit.', $line($job, false));
	pg_assert_same('Words of a record.', $line($done, true));
	pg_assert_same('It read records you may not open, so what it wrote is not shown.', $line($done, false));

	pg_assert_same('limit', ws_assist_told_kind('x', true, array('x'), array()));
	pg_assert_same('provider', ws_assist_told_kind('x', false, array('x'), array('y')));
	pg_assert_same('right', ws_assist_told_kind('y', false, array('x'), array('y')));
	pg_assert_same('', ws_assist_told_kind('Words of a record.', false, array('x'), array('y')), 'the assistant\'s own words have no kind');
	pg_assert_same('The assistant could not do the job.', ws_assist_told_reason(array('config' => '{}')));
}
