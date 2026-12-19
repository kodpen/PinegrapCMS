<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a read of Workspace follow-ups found
 * (includes/workspace/followups.php): each one fails on the code as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The body of a function with its comment lines left out.
function workspace_followup_hunt_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// One open follow-up per record is a look-up followed by an insert: two
// requests at once ("Make a task" pressed twice, two runs of a job) both
// found none and both opened a task. The look-up and the insert now run
// under a lock named after the record and the database.
function test_ws_followup_task_lock_sql()
{
	pg_assert_true(function_exists('ws_followup_task_lock_sql'), 'a lock name for a record');

	if (!function_exists('ws_followup_task_lock_sql')) {
		return;
	}

	pg_assert_same('', ws_followup_task_lock_sql(''), 'no record, no lock');
	pg_assert_same('', ws_followup_task_lock_sql('<#contact:0>'), 'a tag without an id, no lock');

	$quote = ws_followup_task_lock_sql('<#erp_quote:5>');

	pg_assert_contains('GET_LOCK', 'SELECT GET_LOCK(' . $quote . ', 10)', 'an expression GET_LOCK takes');
	pg_assert_contains("'erp_quote:5'", $quote, 'named after the record');
	pg_assert_contains('DATABASE()', $quote, 'and the database, as lock names are server-wide');
	pg_assert_true($quote !== ws_followup_task_lock_sql('<#erp_quote:6>'), 'another record, another lock');
	pg_assert_same($quote, ws_followup_task_lock_sql('<#erp_quote:5> <#contact:3>'), 'the first record names it');
}

function test_ws_followup_task_open_once_under_a_lock()
{
	$source = workspace_followup_hunt_test_source('ws_followup_task_open');
	$lock = strpos($source, 'GET_LOCK(');
	$find = strpos($source, 'ws_followup_task_find(');
	$create = strpos($source, 'ws_task_create($viewer, $data)');
	$release = strrpos($source, 'RELEASE_LOCK(');

	pg_assert_true($lock !== false, 'the lock is taken');
	pg_assert_true(($lock !== false) && ($find !== false) && ($lock < $find), 'before the look-up');
	pg_assert_true(($release !== false) && ($create !== false) && ($release > $create), 'released after the insert');
	pg_assert_contains('ws_followup_task_lock_sql(', $source, 'named after the record');
}
