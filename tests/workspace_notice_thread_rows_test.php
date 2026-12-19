<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the discussion rows "My discussions" draws for an unread
 * notification (includes/workspace/notice_places.php): a discussion the
 * reader's list does not hold (closed, past the newest 50, or one they are
 * no member of) gets its own row while a notice of it stands, when its
 * parent channel is listed; the count stays on that row, not the parent's,
 * and the list's sum does not change.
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

// A discussion as ws_notice_apply() reads it for a line in neither list.
function workspace_notice_thread_rows_test_found($id, $parent, $at = 100, $joined = 1, $archived = 0)
{
	return array('channel_id' => $id, 'parent_channel_id' => $parent, 'message_id' => $id * 10, 'name' => 'talk ' . $id, 'last_message_at' => $at, 'archived_at' => $archived, 'joined' => $joined);
}

function workspace_notice_thread_rows_test_channels()
{
	return array(array('id' => 3, 'name' => 'sales'), array('id' => 4, 'name' => 'support'));
}

// The row carries the fields of ws_threads_for(), with the listed parent's name.
function test_workspace_notice_thread_rows_take_the_list_format()
{
	$rows = ws_notice_thread_rows(array(workspace_notice_thread_rows_test_found(21, 3, 500)), workspace_notice_thread_rows_test_channels(), array());

	pg_assert_same(array(array(
		'id'              => 21,
		'title'           => 'talk 21',
		'channel_id'      => 3,
		'channel'         => 'sales',
		'message_id'      => 210,
		'unread'          => 0,
		'last_message_at' => 500,
		'mine'            => true,
		'can_join'        => false,
	)), $rows);
}

// One the reader is not in: drawn for staff, who join it on opening, never
// for anybody who could not open it; an archived one is not drawn.
function test_workspace_notice_thread_rows_of_a_discussion_the_reader_is_not_in()
{
	$found = array(
		workspace_notice_thread_rows_test_found(21, 3, 100, 0),
		workspace_notice_thread_rows_test_found(22, 3, 100, 1, 900),
	);
	$rows = ws_notice_thread_rows($found, workspace_notice_thread_rows_test_channels(), array(), true);

	pg_assert_same(array(21), array_column($rows, 'id'));
	pg_assert_same(false, $rows[0]['mine']);
	pg_assert_same(true, $rows[0]['can_join'], 'opening it joins first');
	pg_assert_same(array(), ws_notice_thread_rows($found, workspace_notice_thread_rows_test_channels(), array(), false), 'not for one who cannot join');
}

// A parent the list does not draw (archived, a mailbox room, a private
// channel the reader is not in) gives no row; one already listed is not
// drawn twice.
function test_workspace_notice_thread_rows_need_a_listed_parent()
{
	$rows = ws_notice_thread_rows(
		array(
			workspace_notice_thread_rows_test_found(21, 3),
			workspace_notice_thread_rows_test_found(22, 8),
			workspace_notice_thread_rows_test_found(20, 4),
			array('channel_id' => '23', 'parent_channel_id' => '4', 'message_id' => '5', 'name' => 'x', 'last_message_at' => '7', 'archived_at' => '0', 'joined' => '1'),
		),
		workspace_notice_thread_rows_test_channels(),
		array(array('id' => 20))
	);

	pg_assert_same(array(21, 23), array_column($rows, 'id'));
	pg_assert_same(4, $rows[1]['channel_id'], 'ids given as strings are read');
}

function test_workspace_notice_thread_rows_take_an_empty_input()
{
	pg_assert_same(array(), ws_notice_thread_rows(array(), workspace_notice_thread_rows_test_channels(), array()));
	pg_assert_same(array(), ws_notice_thread_rows(array(workspace_notice_thread_rows_test_found(21, 3)), array(), array()));
}

// Placed with those rows, the discussion's lines count on its own row and the
// parent keeps only its own; the sum is what it was with the parent holding
// them, so ws_notice_count() stays the same total.
function test_workspace_notice_thread_rows_move_the_count_off_the_parent()
{
	$lines = array(3 => 1, 21 => 2);
	$channels = workspace_notice_thread_rows_test_channels();
	$before = ws_notice_places($lines, $channels, array(), array(21 => 3));
	$threads = ws_notice_thread_rows(array(workspace_notice_thread_rows_test_found(21, 3)), $channels, array());
	$after = ws_notice_places($lines, $channels, $threads, array());

	pg_assert_same(array(3 => 1), $after['channels'], 'the parent counts its own line');
	pg_assert_same(array(21 => 2), $after['threads'], 'the discussion counts its own');
	pg_assert_same($before['sum'], $after['sum'], 'the sum does not change');
}

// ws_notice_apply() reads those discussions in its one query and adds their
// rows to the list's, newest first as ws_threads_for() orders them.
function test_workspace_notice_apply_adds_the_rows_in_its_one_read()
{
	$apply = pg_test_function_source('ws_notice_apply');

	pg_assert_same(1, substr_count($apply, 'db_items('), 'still one read');
	pg_assert_contains('ws_notice_thread_rows(', $apply);
	pg_assert_contains('ws_notice_thread_order(', $apply);

	$ordered = ws_notice_thread_order(array(
		array('id' => 5, 'last_message_at' => 100),
		array('id' => 21, 'last_message_at' => 300),
		array('id' => 6, 'last_message_at' => 100),
	));

	pg_assert_same(array(21, 6, 5), array_column($ordered, 'id'));
}

// Opening a channel reads only its own notifications, so the screen lowers
// only that row's count and the sum by it; opening a discussion lowers the
// discussion's row the same way.
function test_workspace_notice_reset_on_opening_stays_on_the_opened_row()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("(BOOT.channels || []).forEach(function (item) {
                    if (item.id === channelId && !self.era && !keepUnread) {
                        item.unread = 0;
                        item.mentions = 0;
                        BOOT.notices = Math.max(0, (BOOT.notices || 0) - (parseInt(item.notices, 10) || 0));
                        item.notices = 0;", $source, 'a channel lowers its own row');
	pg_assert_contains("(BOOT.threads || []).forEach(function (item) {
                    if (item.id === threadId) {
                        item.unread = 0;
                        BOOT.notices = Math.max(0, (BOOT.notices || 0) - (parseInt(item.notices, 10) || 0));
                        item.notices = 0;", $source, 'a discussion lowers its own row');

	// A row the list adds for a discussion the reader is not in joins it
	// first, from the list and from the address.
	pg_assert_contains('mine: thread.mine !== false, can_join: !!thread.can_join', $source, 'the list\'s row');
	pg_assert_contains('return (item.id === asked.id) && (item.mine === false) && item.can_join;', $source, 'the address');
	pg_assert_contains('self.threadGo(listed);', $source);

	// The server reads only the opened place's own lines.
	pg_assert_contains('channel_id = " . $channel_id . " AND read_at = 0', pg_test_function_source('ws_channel_notices_condition'));
}

// A discussion that gets no row of its own (concluded, so archived, or one
// the reader is not in and may not join) is no place: its lines are not
// counted on the parent's row either, where opening the parent never read
// them and the count stood for good.
function test_workspace_notice_apply_leaves_a_rowless_discussion_off_its_parent()
{
	$channels = workspace_notice_thread_rows_test_channels();
	$found = array(
		workspace_notice_thread_rows_test_found(21, 3, 100, 1, 900),
		workspace_notice_thread_rows_test_found(22, 3, 100, 0),
	);
	$lines = array(3 => 1, 21 => 2, 22 => 4);
	$threads = ws_notice_thread_rows($found, $channels, array(), false);
	$places = ws_notice_places($lines, $channels, $threads, ws_notice_thread_parents($found, false));

	pg_assert_same(array(3 => 1), $places['channels'], 'the parent counts only its own line');
	pg_assert_same(array(), $places['threads']);
	pg_assert_same(1, $places['sum'], 'nor does the menu\'s sum');

	// Staff may join the one they are not in: it gets its row, and a parent
	// is still known for it.
	pg_assert_same(array(22 => 3), ws_notice_thread_parents($found, true));
	pg_assert_contains('ws_notice_thread_parents($found,', pg_test_function_source('ws_notice_apply'));
}

// The menu's count for a page without the list follows the same rule: a
// discussion's lines count only while it is open, and for one the reader is
// not in, only for staff.
function test_workspace_notice_count_leaves_a_rowless_discussion_out()
{
	$member = ws_notice_channel_count_sql(5, true, false);

	pg_assert_contains('c.archived_at = 0', $member, 'not a concluded discussion');
	pg_assert_contains("(c.kind <> 'thread' OR mt.user_id IS NOT NULL)", $member, 'only one the reader is in');
	pg_assert_contains("LEFT JOIN ws_channel_members mt ON mt.channel_id = c.id AND mt.user_id = '5'", $member);
	pg_assert_false(strpos(ws_notice_channel_count_sql(5, true, true), 'mt.user_id IS NOT NULL') !== false, 'staff may join any');
	pg_assert_false(strpos(ws_notice_channel_count_sql(5, false, false), 'c.archived_at') !== false, 'no discussions, no such join');
	pg_assert_contains('ws_notice_channel_count_sql(', pg_test_function_source('ws_notice_count'));
}
