<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scheduled job of the workspace's repeating tasks
 * (workspace_recurring_job.php): the people a copy is handed to
 * (ws_recurrence_copy_assignees() in includes/workspace/recurrence.php) and
 * the days a holiday calendar address keeps when two reads of it overlapped
 * (ws_holiday_feed_existing() in includes/workspace/workdays.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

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

// Two reads of one calendar at the same moment both inserted its days: the
// next read keeps one row a day and deletes the other, which no read would
// otherwise touch again (it stayed a day off after the calendar dropped it).
function test_recurring_job_holiday_read_drops_twin_rows()
{
	$rows = array(
		array('id' => '10', 'feed_uid' => 'a@x'),
		array('id' => '11', 'feed_uid' => 'b@x'),
		array('id' => '12', 'feed_uid' => 'a@x'),
		array('id' => '13', 'feed_uid' => 'a@x'),
	);

	$existing = ws_holiday_feed_existing($rows);

	pg_assert_same(array('a@x' => 10, 'b@x' => 11), $existing['keep']);
	pg_assert_same(array(12, 13), $existing['twins']);

	$clean = ws_holiday_feed_existing(array(array('id' => 5, 'feed_uid' => 'c@x')));

	pg_assert_same(array('c@x' => 5), $clean['keep']);
	pg_assert_same(array(), $clean['twins']);
}

// The copy is made as the person who set the repeat while they are on the
// team; once they left, as the newest copy's first assignee still on it;
// with nobody left, as nobody, and the series stops (#14887).
function test_recurring_job_actor_after_the_setter_left()
{
	pg_assert_same(1, ws_recurrence_actor_id(1, array(4, 9), array(1, 4, 9)), 'the setter while on the team');
	pg_assert_same(4, ws_recurrence_actor_id(1, array(4, 9), array(4, 9)), 'the first assignee still on the team');
	pg_assert_same(9, ws_recurrence_actor_id(1, array(7, '9', 4), array(4, 9)), 'in the order of the assignees, ids read as numbers');
	pg_assert_same(0, ws_recurrence_actor_id(1, array(7), array(4, 9)), 'nobody left on the team');
	pg_assert_same(0, ws_recurrence_actor_id(0, array(), array(4)), 'no setter, nobody assigned');
}

// A repeated task stays in its channel: the copy is made as somebody who may
// write there, or not at all.
function test_recurring_job_actor_writes_in_the_channel()
{
	pg_assert_same(1, ws_recurrence_actor_id(1, array(4, 9), array(1, 4, 9), array(1, 9)), 'the setter while they write in it');
	pg_assert_same(9, ws_recurrence_actor_id(1, array(4, 9), array(1, 4, 9), array('9')), 'the first assignee who does');
	pg_assert_same(0, ws_recurrence_actor_id(1, array(4), array(1, 4), array()), 'nobody: the series stops');
	pg_assert_same(0, ws_recurrence_actor_id(1, array(4), array(1), array(4)), 'in the channel, out of the team');
	pg_assert_same(1, ws_recurrence_actor_id(1, array(4), array(1, 4), null), 'a task with no channel asks for none');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');
	$spawn = (string) substr($source, (int) strpos($source, 'function ws_recurrence_spawn('));
	$spawn = substr($spawn, 0, (int) strpos($spawn, "\n}"));
	pg_assert_same(false, strpos($spawn, '$channel_id = 0'), 'no copy without the channel');
}

// Every copy came out without the labels, the channel's field values and
// the cover the task was given.
function test_recurring_job_copy_takes_labels_fields_and_cover()
{
	$template = array('id' => 40, 'channel_id' => 7, 'cover_file_id' => 12);
	$labels = array(
		array('id' => 1, 'channel_id' => null, 'archived' => false),
		array('id' => 2, 'channel_id' => 7, 'archived' => false),
		array('id' => 3, 'channel_id' => null, 'archived' => true),
	);

	pg_assert_same(
		array('labels' => array(1, 2), 'fields' => array('5' => 'North'), 'cover' => 12),
		ws_recurrence_copy_parts($template, $labels, array('5' => 'North'), 'See <#file:12>', 7),
		'all but the archived label'
	);

	pg_assert_same(
		array('labels' => array(1), 'fields' => array(), 'cover' => 0),
		ws_recurrence_copy_parts($template, $labels, array('5' => 'North'), 'No picture', 0),
		'without the channel its own labels and fields stay behind, and a cover the text no longer tags'
	);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');
	$spawn = (string) substr($source, (int) strpos($source, 'function ws_recurrence_spawn('));
	$write = strpos($spawn, 'ws_task_made_write(');
	pg_assert_true(($write !== false) && ($write < strpos($spawn, 'ws_message_send(')), 'written before the card is posted');
}

function test_workspace_recurring_job_copy_leaves_the_files_of_notes()
{
	$refs = array(
		array('ref_type' => 'file', 'ref_id' => '11'),
		array('ref_type' => 'file', 'ref_id' => '12'),
		array('ref_type' => 'file', 'ref_id' => '13'),
		array('ref_type' => 'product', 'ref_id' => '4'),
		array('ref_type' => 'user', 'ref_id' => '2'),
		array('ref_type' => 'dept', 'ref_id' => '3'),
	);

	pg_assert_same(
		array('<#file:11>', '<#file:13>', '<#product:4>'),
		ws_recurrence_copy_refs($refs, 'The plan <#file:11>', array('After the work <#file:12> <#product:4>', 'As in the plan <#file:11>')),
		'a photo put into a note stays with its own copy; the text\'s files, a file tagged by itself and the records go along'
	);
	pg_assert_same(array('<#file:12>'), ws_recurrence_copy_refs(array(array('ref_type' => 'file', 'ref_id' => 12)), '', array('<#file:123>')), 'another file\'s number is not this one');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');
	$spawn = (string) substr($source, (int) strpos($source, 'function ws_recurrence_spawn('), 3000);
	pg_assert_contains('ws_recurrence_copy_refs(', $spawn, 'the run asks it');
	pg_assert_contains('nt.recurrence_id', $spawn, 'the notes of every copy, so a photo carried earlier goes no further');
}
