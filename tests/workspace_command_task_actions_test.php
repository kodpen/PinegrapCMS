<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel commands that act on a task that is there
 * (includes/workspace/commands.php): what /done says about a task already
 * done, whom /assign names and how it reads a typed @username, the day
 * /postpone reads and what /timer answers on the task its timer already
 * runs on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

// /done on a task already done changes nothing, so it posts no second
// "completed" line; a task of another channel gets its line here, one of
// this channel gets it from ws_task_set_status() alone.
function test_workspace_command_done_answer()
{
	pg_assert_same('already', ws_command_done_answer(array('status' => 'done', 'channel_id' => 7), 3), 'done elsewhere');
	pg_assert_same('already', ws_command_done_answer(array('status' => 'done', 'channel_id' => 3), 3), 'done here');
	pg_assert_same('line', ws_command_done_answer(array('status' => 'doing', 'channel_id' => 7), 3), 'open, another channel');
	pg_assert_same('line', ws_command_done_answer(array('status' => 'todo', 'channel_id' => 0), 3), 'open, no channel');
	pg_assert_same('none', ws_command_done_answer(array('status' => 'waiting', 'channel_id' => 3), 3), 'open, this channel');
}

// /assign names in its line only the people it added: somebody already on
// the task was not given it now, and with nobody new no line is posted.
function test_workspace_command_assign_line_names_the_added_only()
{
	pg_assert_same('', ws_command_assign_line(4, 42, array()), 'nobody new');

	$line = ws_command_assign_line(4, 42, array(9));

	pg_assert_contains('<@user:4>', $line, 'the writer');
	pg_assert_contains('<#task:42>', $line, 'the task');
	pg_assert_contains('<@user:9>', $line, 'the person added');
	pg_assert_false(strpos($line, '<@user:5>') !== false, 'one already on it is not named');
}

