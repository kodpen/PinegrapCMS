<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the write that ends a run of a scheduled action
 * (ws_scheduled_finish_sql() in includes/workspace/scheduled.php). The run
 * works out the action's next state from the row it read when it began; a
 * Pause or Cancel pressed while it ran, a flow switched off or published
 * again in that time, writes the row too. The end of the run keeps that
 * write: it sets its own state and next time only while the row still has
 * the status and change time it read.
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

function test_workspace_scheduled_finish_keeps_a_change_made_during_the_run()
{
	pg_assert_true(function_exists('ws_scheduled_finish_sql'), 'the finishing write is built by a function');

	$row = array('id' => 42, 'status' => 'active', 'updated_at' => 1764500000);
	$sql = preg_replace('/\s+/', ' ', ws_scheduled_finish_sql($row, 'done', 1764590000, 1764580000));
	$unchanged = "(status = 'active' AND updated_at = '1764500000')";

	pg_assert_true(strpos($sql, 'UPDATE ws_scheduled_actions SET') === 0, 'it updates the action');
	pg_assert_true(strpos($sql, "status = IF(" . $unchanged . ", 'done', status)") !== false, 'the status is the run\'s only on a row nobody changed');
	pg_assert_true(strpos($sql, "next_run_at = IF(" . $unchanged . ", '1764590000', next_run_at)") !== false, 'the next time too');
	pg_assert_true(strpos($sql, "last_run_at = '1764580000'") !== false, 'the run is counted whatever happened');
	pg_assert_true(strpos($sql, 'run_count = run_count + 1') !== false, 'run count goes up');
	pg_assert_true(strpos($sql, 'running_at = 0') !== false, 'the claim is let go');
	pg_assert_true(strpos($sql, "WHERE id = '42'") !== false, 'it names the action');
	pg_assert_true(strpos($sql, 'next_run_at = IF') < strpos($sql, ' status = IF'), 'MySQL sets columns left to right: the next time is compared before the status is written');
}

function test_workspace_scheduled_finish_refuses_unknown_values()
{
	$sql = ws_scheduled_finish_sql(array('id' => '7 OR 1=1', 'status' => "x' OR '1", 'updated_at' => 'y'), "z' OR '1", -5, 100);

	pg_assert_true(strpos($sql, "WHERE id = '7'") !== false, 'the id is an integer');
	pg_assert_true(strpos($sql, "' OR '1") === false, 'a status that is no status is not written');
	pg_assert_true(strpos($sql, "updated_at = '0'") !== false, 'the change time is an integer');
	pg_assert_true(strpos($sql, "'0', next_run_at)") !== false, 'a negative next time is none');
}

function test_workspace_scheduled_execute_ends_with_the_guarded_write()
{
	$source = pg_test_function_source('ws_scheduled_execute');

	pg_assert_true(strpos($source, 'ws_scheduled_finish_sql(') !== false, 'a run ends with the guarded write');
	pg_assert_true(strpos($source, "SET status = '\" . e(\$new_status)") === false, 'no write that sets the status unguarded');
}
