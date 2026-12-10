<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scheduled job of the workspace's repeating tasks
 * (workspace_recurring_job.php): the people a copy is handed to
 * (ws_recurrence_copy_assignees() in includes/workspace/recurrence.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');

// A person who left the team stays on the newest copy; the next copy goes
// to the others instead of stopping the whole repeat.
function test_recurring_job_copy_leaves_out_people_who_left()
{
	pg_assert_same(array(4, 9), ws_recurrence_copy_assignees(array(4, 7, 9), array(1, 4, 9), 1, true, array()));
	pg_assert_same(array(), ws_recurrence_copy_assignees(array(7), array(1, 4), 1, true, array()), 'nobody left: a copy with nobody on it');
	pg_assert_same(array(4), ws_recurrence_copy_assignees(array('4', 0, -2, 4), array(4), 1, true, array()), 'ids read as numbers, once');
}

// The person who set the repeat hands the copy out: someone they may no
// longer give work to (they lead the department no more) is left out.
function test_recurring_job_copy_keeps_whom_the_setter_may_assign()
{
	pg_assert_same(array(1, 4), ws_recurrence_copy_assignees(array(1, 4, 9), array(1, 4, 9), 1, false, array(4)));
	pg_assert_same(array(1), ws_recurrence_copy_assignees(array(1, 9), array(1, 9), 1, false, array()), 'themselves always');
	pg_assert_same(array(9), ws_recurrence_copy_assignees(array(9), array(1, 9), 1, true, array()), 'the right to assign anybody');
}
