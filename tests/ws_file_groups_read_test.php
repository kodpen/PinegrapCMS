<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for reading a Workspace channel's file groups as one message
 * (includes/fn/ws_file_groups.php): the head a file stands under, a page
 * made whole, counting a group once and a forward taking the group.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_file_groups.php');

function test_ws_file_group_target_id_lands_on_the_head()
{
	pg_assert_same(41, ws_file_group_target_id(array('id' => 41, 'file_group' => 0)), 'alone');
	pg_assert_same(40, ws_file_group_target_id(array('id' => 40, 'file_group' => 40)), 'the head');
	pg_assert_same(40, ws_file_group_target_id(array('id' => 43, 'file_group' => 40)), 'a member');
}

function test_ws_file_group_is_member_leaves_the_head_out()
{
	pg_assert_false(ws_file_group_is_member(array('id' => 41, 'file_group' => 0)), 'alone');
	pg_assert_false(ws_file_group_is_member(array('id' => 40, 'file_group' => 40)), 'the head');
	pg_assert_true(ws_file_group_is_member(array('id' => 43, 'file_group' => 40)), 'a member');
	pg_assert_false(ws_file_group_is_member(array('id' => 43)), 'a row from before the column');
}

function test_ws_file_group_heads_of_lists_each_group_once()
{
	pg_assert_same(array(40, 50), ws_file_group_heads_of(array(
		array('id' => 39, 'file_group' => 0),
		array('id' => 41, 'file_group' => 40),
		array('id' => 42, 'file_group' => 40),
		array('id' => 50, 'file_group' => 50),
		array('id' => 51),
	)));
}

function test_ws_file_group_merge_adds_the_cut_rows_in_order()
{
	$page = array(array('id' => 42, 'file_group' => 40), array('id' => 44, 'file_group' => 0));
	$extra = array(array('id' => 40, 'file_group' => 40), array('id' => 41, 'file_group' => 40), array('id' => 42, 'file_group' => 40), array('id' => 43, 'file_group' => 40));
	$ids = array_map(function ($row) {
		return $row['id'];
	}, ws_file_group_merge($page, $extra));

	pg_assert_same(array(40, 41, 42, 43, 44), $ids);
}

function test_ws_file_group_rows_sql_reads_the_groups_under_the_callers_filter()
{
	pg_assert_same('', ws_file_group_rows_sql(array()), 'no group, no query');
	pg_assert_same("SELECT * FROM ws_messages WHERE file_group IN (40,50) ORDER BY id ASC", ws_file_group_rows_sql(array(40, '50')), 'the staff read every row');
	pg_assert_same("SELECT id, file_group FROM ws_messages WHERE file_group IN (40) AND deleted_at = 0 ORDER BY id ASC",
		ws_file_group_rows_sql(array(40), 'id, file_group', 'deleted_at = 0'), 'the guest page reads its own columns and lines');
}

function test_ws_file_group_expand_ids_takes_the_whole_group()
{
	$groups = array(40 => array(40, 41, 42));
	$heads = array(40 => 40, 41 => 40, 42 => 40);

	pg_assert_same(array(40, 41, 42, 45), ws_file_group_expand_ids(array(40, 45), $groups, $heads, 20), 'the head chosen');
	pg_assert_same(array(30, 40, 41, 42), ws_file_group_expand_ids(array(30, 41, 42), $groups, $heads, 20), 'members chosen, each once');
	pg_assert_same(array(30, 40), ws_file_group_expand_ids(array(30, 41), $groups, $heads, 2), 'bounded');
	pg_assert_same(array(45), ws_file_group_expand_ids(array(45), $groups, array(), 20), 'alone');
}

function test_ws_file_group_counted_sql_is_empty_before_the_column()
{
	// The test runner has no database, so the column reads as missing.
	pg_assert_same('', ws_file_group_counted_sql('msg'));
}

// The places that must read a group as one message call its helpers.
function test_ws_file_group_rules_are_wired()
{
	$read = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	};
	$messages = $read('messages.php');

	pg_assert_same(3, substr_count($messages, 'return ws_file_group_whole('), 'the page, around and since are read whole');
	pg_assert_true(strpos($messages, "'file_group'  => (int) (\$row['file_group'] ?? 0)") !== false, 'the payload carries file_group');
	pg_assert_true(strpos($messages, 'if ($group === 0) {' . "\n" . '        $everyone_rung = ws_message_notify_mentions(') !== false, 'a member sends no mention notice');
	pg_assert_true(strpos($messages, 'ws_file_group_message_deleted($message);') !== false, 'a deleted head takes its files');
	pg_assert_true(strpos($read('files.php'), "'file_group' => \$group_head,") !== false, 'the member is written into its group');
	pg_assert_true(strpos($read('channels.php'), "ws_file_group_counted_sql('msg')") !== false, 'channel unread counts a group once');
	// ws_threads_counts() builds the reply count and the unread count on one condition.
	pg_assert_same(2, substr_count($read('threads.php'), 'ws_file_group_counted_sql()'), 'the unread count of the list, and the counts of a discussion, count a group once');
	pg_assert_same(2, substr_count($read('briefing.php'), 'ws_file_group_counted_sql()'), 'the briefing and its recap count a group once');
	pg_assert_true(strpos($read('home.php'), 'ws_file_group_counted_sql()') !== false, 'the last line is the head');
	pg_assert_contains('ws_file_group_counted_sql()', pg_test_function_source('ws_messages_typed_lately'), 'the message rate limit counts a group once');
	pg_assert_true(strpos($read('forward.php'), '$ids = ws_forward_pick_groups($ids);') !== false, 'a forward takes the group');
	pg_assert_true(strpos($read('pins.php'), 'ws_file_group_is_member($message)') !== false, 'a pin takes the group');
	$actions = $read('actions.php');
	pg_assert_true(strpos($actions, '$around = is_array($around_row) ? ws_file_group_target_id($around_row) : $around;') !== false, 'a jump lands on the head');
	pg_assert_true(strpos($actions, 'ws_file_group_take_out($viewer, $message)') !== false, 'one file is taken out alone');
	pg_assert_true(strpos($read('guests.php'), '$rows = ws_file_group_whole($rows, max((int) $after, $floor), $columns, $where);') !== false, 'the guest page reads a cut group whole');
}

function test_ws_file_group_face_counts_files_and_finds_the_first_picture()
{
	$is_picture = function ($name) {
		return (bool) preg_match('/\.(png|jpe?g)$/i', $name);
	};

	pg_assert_same(array('files' => 3, 'picture' => 12, 'name' => 'offer.pdf'), ws_file_group_face(array(
		array('file_id' => 0, 'file_name' => ''),
		array('file_id' => 11, 'file_name' => 'offer.pdf'),
		array('file_id' => 12, 'file_name' => 'one.PNG'),
		array('file_id' => 13, 'file_name' => 'two.jpg'),
	), $is_picture), 'a head that gave up its file is not counted; the first picture, not the first file');
	pg_assert_same(array('files' => 2, 'picture' => 0, 'name' => 'a.pdf'), ws_file_group_face(array(
		array('file_id' => 11, 'file_name' => 'a.pdf'),
		array('file_id' => 14, 'file_name' => 'b.zip'),
	), $is_picture), 'no picture');
	pg_assert_same(array('files' => 0, 'picture' => 0, 'name' => ''), ws_file_group_face(array(), $is_picture), 'none left');
}
