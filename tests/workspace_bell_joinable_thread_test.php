<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell's line of a discussion the reader is not in but may
 * join (includes/workspace/notice_places.php, notify.php): the bell shows it
 * on the same condition the main menu's Workspace list draws the
 * discussion's own row (staff, open, its parent a channel row), never marks
 * it read as out of reach, and its click joins the discussion first through
 * the join threadGo() uses.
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

function workspace_bell_joinable_thread_test_viewer($role = 2, $member = true)
{
	return array('id' => 5, 'role' => $role, 'member' => $member);
}

function workspace_bell_joinable_thread_test_thread($archived = 0)
{
	return array('id' => 21, 'kind' => 'thread', 'archived_at' => $archived);
}

function workspace_bell_joinable_thread_test_parent($kind = 'public', $archived = 0)
{
	return array('id' => 3, 'kind' => $kind, 'archived_at' => $archived);
}

// The one condition of a discussion being a place: open, with a parent, and
// the reader in it or staff.
function test_workspace_notice_thread_is_place()
{
	$row = array('channel_id' => 21, 'parent_channel_id' => 3, 'archived_at' => 0, 'joined' => 0);

	pg_assert_true(ws_notice_thread_is_place($row, true), 'staff may join it');
	pg_assert_false(ws_notice_thread_is_place($row, false), 'nobody else who is not in it');
	pg_assert_true(ws_notice_thread_is_place(array('joined' => 1) + $row, false), 'one the reader is in');
	pg_assert_false(ws_notice_thread_is_place(array('archived_at' => 900) + $row, true), 'not a concluded one');
	pg_assert_false(ws_notice_thread_is_place(array('parent_channel_id' => 0) + $row, true), 'not without a parent');
	pg_assert_false(ws_notice_thread_is_place(array('channel_id' => 0) + $row, true));
}

// A parent is a channel row as ws_channels_for() gives them.
function test_workspace_notice_parent_is_row()
{
	pg_assert_true(ws_notice_parent_is_row(workspace_bell_joinable_thread_test_parent(), false), 'a public channel');
	pg_assert_true(ws_notice_parent_is_row(workspace_bell_joinable_thread_test_parent('private'), true), 'a private one the reader is in');
	pg_assert_false(ws_notice_parent_is_row(workspace_bell_joinable_thread_test_parent('private'), false), 'not a private one without them');
	pg_assert_false(ws_notice_parent_is_row(workspace_bell_joinable_thread_test_parent('public', 900), true), 'not an archived one');

	foreach (array('mailbox', 'direct', 'assistant', 'thread') as $kind) {
		pg_assert_false(ws_notice_parent_is_row(workspace_bell_joinable_thread_test_parent($kind), true), $kind);
	}
}

// The bell's line of a discussion the reader is not in: shown to staff
// while the list would draw its row, never to anybody who could not join.
function test_workspace_notice_thread_join_line()
{
	$thread = workspace_bell_joinable_thread_test_thread();
	$parent = workspace_bell_joinable_thread_test_parent();

	pg_assert_true(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), $thread, $parent, false, false), 'a manager');
	pg_assert_true(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(1), $thread, $parent, false, false), 'a designer');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(3), $thread, $parent, false, false), 'not a user of role 3');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2, false), $thread, $parent, false, false), 'not a site member');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), $thread, $parent, true, false), 'one already in it reads it as a member');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), workspace_bell_joinable_thread_test_thread(900), $parent, false, false), 'not a concluded one');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), $thread, null, false, false), 'not without its parent');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), $thread, workspace_bell_joinable_thread_test_parent('private'), false, false), 'not under a private channel without them');
	pg_assert_true(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), $thread, workspace_bell_joinable_thread_test_parent('private'), false, true), 'under a private channel they are in');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), $thread, workspace_bell_joinable_thread_test_parent('public', 900), false, false), 'not under an archived channel');
	pg_assert_false(ws_notice_thread_join_line(workspace_bell_joinable_thread_test_viewer(2), workspace_bell_joinable_thread_test_parent(), $parent, false, false), 'not a channel that is no discussion');
}

// The list's rows and parents and the bell read that one condition.
function test_workspace_notice_thread_places_share_one_condition()
{
	pg_assert_contains('ws_notice_thread_is_place(', pg_test_function_source('ws_notice_thread_rows'));
	pg_assert_contains('ws_notice_thread_is_place(', pg_test_function_source('ws_notice_thread_parents'));
	pg_assert_contains('ws_notice_thread_is_place(', pg_test_function_source('ws_notice_thread_join_line'));
	pg_assert_contains('ws_notice_parent_is_row(', pg_test_function_source('ws_notice_thread_join_line'));
	pg_assert_contains('ws_notice_thread_join_line(', pg_test_function_source('ws_notice_thread_joinable'));
}

// ws_inbox_row_visible() shows such a line, so ws_inbox_visible_rows() no
// longer marks it read unseen; its address joins first.
function test_workspace_inbox_row_visible_shows_a_joinable_discussion()
{
	$visible = pg_test_function_source('ws_inbox_row_visible');

	pg_assert_contains('ws_notice_thread_joinable($viewer, $channel)', $visible);
	pg_assert_contains('ws_inbox_row_visible($viewer, $row)', pg_test_function_source('ws_inbox_visible_rows'), 'the read-on-open follows it');

	pg_assert_contains('ws_inbox_join_url($viewer, $row,', pg_test_function_source('ws_bell_describe'));
	pg_assert_contains('ws_inbox_join_url($viewer, $row,', pg_test_function_source('ws_push_pending'), 'a push banner too');
	pg_assert_contains('ws_notice_thread_join_url(', pg_test_function_source('ws_inbox_join_url'));
	pg_assert_same('/p/workspace.php?channel=3&thread=21&join=1', ws_notice_thread_join_url('/p/', 3, 21));
}

// The address's join goes through threadGo(), whose ws_thread_join asks the
// server's rights; a discussion the reader is already in is opened.
function test_workspace_bell_join_address_goes_through_thread_go()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("join: query.join === '1'", $source, 'the address asks for the join');
	pg_assert_contains('if (!listed && asked.join && !joined) {', $source);
	pg_assert_contains("api('ws_thread_join', { thread_id: thread.id })", $source, 'the one join');
}
