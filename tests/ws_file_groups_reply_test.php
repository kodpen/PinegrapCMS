<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for files sent together as an answer to a message
 * (includes/fn/ws_file_groups.php): a file answering another message than
 * the group's head is posted alone, and a copy from the file manager keeps
 * the message it answers, as a file from the disk does.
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

function ws_file_groups_reply_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function ws_file_groups_reply_test_head($changes = array())
{
	return array_merge(array(
		'id' => 40, 'channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 7, 'file_id' => 90,
		'deleted_at' => 0, 'created_at' => 9900, 'file_group' => 0, 'parent_id' => 0,
	), $changes);
}

// A member is drawn inside its head: a file answering another message
// than the head did had its answer hidden there.
function test_ws_file_group_check_refuses_a_file_answering_another_message()
{
	$sender = array('channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 7);

	pg_assert_true(ws_file_group_check(ws_file_groups_reply_test_head(), $sender, 1, 10000), 'neither answers');
	pg_assert_true(ws_file_group_check(ws_file_groups_reply_test_head(array('parent_id' => 12)), $sender + array('parent_id' => 12), 1, 10000), 'both answer the same message');
	pg_assert_false(ws_file_group_check(ws_file_groups_reply_test_head(array('parent_id' => 12)), $sender + array('parent_id' => 13), 1, 10000), 'another message');
	pg_assert_false(ws_file_group_check(ws_file_groups_reply_test_head(array('parent_id' => 12)), $sender, 1, 10000), 'the head answers, the file not');
	pg_assert_false(ws_file_group_check(ws_file_groups_reply_test_head(), $sender + array('parent_id' => 12), 1, 10000), 'the file answers, the head not');
}

function test_ws_file_group_head_and_callers_pass_the_parent()
{
	$groups = ws_file_groups_reply_test_source('includes/fn/ws_file_groups.php');
	$files = ws_file_groups_reply_test_source('includes/workspace/files.php');
	$api = ws_file_groups_reply_test_source('includes/workspace/api_resources.php');

	pg_assert_true(strpos($groups, 'SELECT id, channel_id, parent_id, sender_kind') !== false, 'the head is read with its parent');
	pg_assert_true(strpos($files, "'parent_id'   => (int) (\$options['parent_id'] ?? 0),") !== false, 'the panel names the parent');
	pg_assert_true(strpos($api, "\$sender['parent_id'] = \$parent_id;") !== false, 'the API names the parent');
}

// A reply with a file manager copy lost the message it answered: the
// screen sent no parent_id and ws_library_attach took none.
function test_ws_library_attach_keeps_the_message_it_answers()
{
	$actions = ws_file_groups_reply_test_source('includes/workspace/actions.php');
	$start = strpos($actions, "case 'ws_library_attach':");
	$end = strpos($actions, "case 'ws_file_group_done':");
	$branch = substr($actions, $start, $end - $start);
	$screen = ws_file_groups_reply_test_source('assets/js/workspace.js');

	pg_assert_true(strpos($branch, 'ws_message_parent_check($channel, $parent_id)') !== false, 'the parent is checked');
	pg_assert_true(strpos($branch, "'parent_id'  => \$parent_id,") !== false, 'the parent is sent');
	pg_assert_true(strpos($screen, "api('ws_library_attach', { channel_id: channel.id, file_id: file.library, body: body, group: head, follow: follow, parent_id: settings.parent_id || 0 })") !== false, 'the screen names it');
}
