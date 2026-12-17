<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for files sent together in a Workspace channel
 * (includes/fn/ws_file_groups.php): a head from before a clear takes no
 * file, a deleted head's files leave no inbox line, link or search entry
 * behind, a file joining a head its reader deleted for themselves is hidden
 * for them too, and an assistant talk's unread count counts a group once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_file_groups.php');

function ws_file_groups_hunt_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function ws_file_groups_hunt_test_head($changes = array())
{
	return array_merge(array(
		'id' => 40, 'channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 7, 'file_id' => 90,
		'deleted_at' => 0, 'created_at' => 9900, 'file_group' => 0,
	), $changes);
}

// A clear between the head and the next file put the head in the earlier
// version and the file in the current one: the screen read the head back
// above the clear's line, the version's counts missed the file.
function test_ws_file_group_check_refuses_a_head_before_the_clear()
{
	$sender = array('channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 7);

	pg_assert_true(ws_file_group_check(ws_file_groups_hunt_test_head(), $sender + array('floor' => 39), 1, 10000), 'a head after the floor');
	pg_assert_false(ws_file_group_check(ws_file_groups_hunt_test_head(), $sender + array('floor' => 40), 1, 10000), 'the head is the floor');
	pg_assert_false(ws_file_group_check(ws_file_groups_hunt_test_head(), $sender + array('floor' => 55), 1, 10000), 'the head before the floor');
	pg_assert_true(ws_file_group_check(ws_file_groups_hunt_test_head(), $sender, 1, 10000), 'no floor given');

	$groups = ws_file_groups_hunt_test_source('includes/fn/ws_file_groups.php');
	pg_assert_true(strpos($groups, "\$sender['floor'] = ws_channel_floor(") !== false, 'ws_file_group_head() reads the floor');
}

// A deleted head emptied its files with a bare update: their inbox lines,
// links, link previews, highlights and search entries stayed, and an
// application's inbox sync never heard they went.
function test_ws_file_group_deleted_files_take_their_traces()
{
	$groups = ws_file_groups_hunt_test_source('includes/fn/ws_file_groups.php');
	$start = strpos($groups, 'function ws_file_group_traces_clear(');
	pg_assert_true($start !== false, 'the traces are cleared by one function');

	$body = substr($groups, $start, 1600);

	foreach (array('ws_refs', 'ws_link_preview_message_deleted', 'ws_blocks_index', 'ws_inbox_delete(ws_message_deleted_inbox_where(',
		'ws_highlights_message_deleted', 'ws_wtable_card_message_deleted', 'ws_message_touch') as $call) {
		pg_assert_true(strpos($body, $call) !== false, 'clears ' . $call);
	}

	$from = strpos($groups, 'function ws_file_group_message_deleted(');
	$deleted = substr($groups, $from, strpos($groups, '/**', $from) - $from);
	pg_assert_same(2, substr_count($deleted, 'ws_file_group_traces_clear('), 'a member and an emptied head clear their traces');
}

// A reader who deleted the head for themselves saw the files arriving
// after it, alone in the conversation.
function test_ws_file_group_mark_hides_a_file_its_head_hides()
{
	$groups = ws_file_groups_hunt_test_source('includes/fn/ws_file_groups.php');
	$mark = substr($groups, strpos($groups, 'function ws_file_group_mark('), 1600);

	pg_assert_true(strpos($mark, 'INSERT IGNORE INTO ws_message_hides') !== false, 'the head\'s hides are copied');
	pg_assert_true(strpos($mark, 'ws_message_hides_ready()') !== false, 'only where the table is');
}

// An assistant talk's unread count counted each file of a group.
function test_ws_talk_side_counts_a_group_once()
{
	$side = ws_file_groups_hunt_test_source('includes/workspace/assistant_talk_side.php');

	pg_assert_true(strpos($side, "ws_file_group_counted_sql('msg')") !== false, 'the talk\'s unread count');
}
