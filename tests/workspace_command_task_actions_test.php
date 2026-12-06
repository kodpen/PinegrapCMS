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

// /assign reads a username typed after @ as /task does: one team member's
// username, in any case and with or without the Turkish letters, is that
// person; a name nobody or several have is given back to be named.
function test_workspace_command_assign_people_reads_typed_usernames()
{
	$team = array(
		array('id' => 5, 'username' => 'ayse'),
		array('id' => 9, 'username' => 'Mehmet'),
		array('id' => 11, 'username' => 'can'),
		array('id' => 12, 'username' => 'CAN'),
	);

	pg_assert_same(array('ids' => array(5), 'unknown' => array()), ws_command_assign_people('<@user:5>', $team), 'a tag');
	pg_assert_same(array('ids' => array(9), 'unknown' => array()), ws_command_assign_people('@mehmet', $team), 'a typed username');
	pg_assert_same(array('ids' => array(5, 9), 'unknown' => array()), ws_command_assign_people('@Ayşe, @MEHMET', $team), 'folded, in any case, with a comma');
	pg_assert_same(array('ids' => array(5), 'unknown' => array()), ws_command_assign_people('<@user:5> @ayse', $team), 'the same person twice');
	pg_assert_same(array('ids' => array(5), 'unknown' => array('nobody')), ws_command_assign_people('<@user:5> @nobody', $team), 'a username nobody has');
	pg_assert_same(array('ids' => array(), 'unknown' => array('can')), ws_command_assign_people('@can', $team), 'a username two people share');
	pg_assert_same(array('ids' => array(), 'unknown' => array()), ws_command_assign_people('', $team), 'nobody named');
}

// /postpone reads the day as /task does: "+2d" from the old due date, a day
// word from today, and "next week" / "gelecek hafta" / "önümüzdeki hafta"
// as seven days on, which it refused before.
function test_workspace_command_postpone_due()
{
	$today = '2026-12-05';

	pg_assert_same('2026-12-12', ws_command_postpone_due('+2g', '2026-12-10', $today), '+2g from the due date');
	pg_assert_same('2026-12-07', ws_command_postpone_due('+2d', '', $today), '+2d from today without a due date');
	pg_assert_same('2026-12-11', ws_command_postpone_due('cuma', '2027-01-20', $today), 'a weekday from today');
	pg_assert_same('2026-12-06', ws_command_postpone_due('to tomorrow', '2026-12-01', $today), 'a word before the day');
	pg_assert_same('2026-12-12', ws_command_postpone_due('next week', '2026-12-08', $today), 'next week');
	pg_assert_same('2026-12-12', ws_command_postpone_due('gelecek hafta', '', $today), 'gelecek hafta');
	pg_assert_same('2026-12-12', ws_command_postpone_due('Önümüzdeki hafta.', '', $today), 'önümüzdeki hafta');
	pg_assert_same('', ws_command_postpone_due('later', '', $today), 'no day');
	pg_assert_same('', ws_command_postpone_due('', '', $today), 'nothing');
}

// /timer on the task the writer's timer already runs on starts nothing
// (ws_task_time_start() keeps it running): the answer and the live line
// say it runs, not "Timer started".
function test_workspace_command_timer_runs_on()
{
	pg_assert_true(ws_command_timer_runs_on(array('task_id' => '42', 'started_at' => 100), 42), 'the same task');
	pg_assert_false(ws_command_timer_runs_on(array('task_id' => '41', 'started_at' => 100), 42), 'another task');
	pg_assert_false(ws_command_timer_runs_on(null, 42), 'no timer runs');
	pg_assert_false(ws_command_timer_runs_on(array('task_id' => 0), 0), 'no task');
}
