<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a flow whose owner's account is disabled runs on no start path:
 * the starts its hidden scheduled row makes (a time, an event, a form, a
 * mention, a table row, a join, customers who stopped ordering), a start by
 * hand or through the API, another flow's start-a-flow box, a box of a run
 * already open (a wait or a delay ending in the hourly look), and a trial
 * of the flow from the canvas. Read from the source, as the database is
 * needed to disable an account.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// No owner is no disabled owner: the question needs an account.
function test_workspace_flow_disabled_owner_helper()
{
	pg_assert_true(function_exists('ws_flow_owner_disabled'));
	pg_assert_false(ws_flow_owner_disabled(0));
	pg_assert_false(ws_flow_owner_disabled(-4));
	pg_assert_contains('pg_user_id_is_disabled(', pg_test_function_source('ws_flow_owner_disabled'));
}

// Every start asks the owner's account before a run is written.
function test_workspace_flow_disabled_owner_starts()
{
	foreach (array('ws_flow_anchor_start', 'ws_flow_run_start_check', 'ws_flow_chain_start', 'ws_flow_web_start') as $function) {
		$source = pg_test_function_source($function);
		$asked = (strpos($source, 'ws_flow_owner_disabled(') !== false) || (strpos($source, 'pg_user_id_is_disabled(') !== false);

		pg_assert_true($asked, $function . ' asks whether the owner\'s account is disabled');
	}

	// Asked before the run row, so a disabled owner's start writes nothing.
	$anchor = pg_test_function_source('ws_flow_anchor_start');
	pg_assert_true(strpos($anchor, 'ws_flow_owner_disabled(') < strpos($anchor, 'ws_flow_no_order_scan('), 'customers who stopped ordering are behind the check too');
	pg_assert_true(strpos($anchor, 'ws_flow_owner_disabled(') < strpos($anchor, 'INSERT INTO ws_flow_runs'));

	// The start-a-flow box asks the started flow's owner.
	pg_assert_contains('ws_flow_owner_disabled($flow[\'owner_id\'])', pg_test_function_source('ws_flow_chain_start'));
}

// A run already open stops at its next box while the account is disabled:
// the box fails with the owner-who-left line, and Try again on it carries
// the run on once the account is enabled again.
function test_workspace_flow_disabled_owner_open_run()
{
	$source = pg_test_function_source('ws_flow_step_run');

	pg_assert_contains('ws_flow_owner_disabled($run[\'actor_id\'])', $source);
	pg_assert_true(strpos($source, 'ws_flow_owner_disabled(') < strpos($source, 'switch ($node[\'kind\'])'), 'asked before any box acts');
	pg_assert_same('', ws_flow_step_mend_refusal('failed', 'failed'), 'the failed box of a failed run may be tried again');
}

// A trial from the canvas acts as the owner too.
function test_workspace_flow_disabled_owner_trials()
{
	foreach (array('ws_flow_trial', 'ws_assist_trial_box') as $function) {
		pg_assert_contains('ws_flow_owner_disabled(', pg_test_function_source($function), $function);
	}
}
