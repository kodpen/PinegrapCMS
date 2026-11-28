<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for files sent together as the API, the webhook and the agents see
 * them (includes/fn/ws_file_groups.php): file_group on a message, group and
 * follow on the file routes, the files a request's brief lists, and the
 * head's requests held while files of the send still follow.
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

function ws_file_groups_api_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_ws_file_group_files_lists_a_heads_group()
{
	$head = array('id' => 40, 'file_id' => 90, 'file_name' => 'a.jpg', 'file_group' => 40, 'deleted_at' => 0);
	$group = array(
		$head,
		array('id' => 41, 'file_id' => 91, 'file_name' => 'b.pdf', 'file_group' => 40, 'deleted_at' => 0),
		array('id' => 42, 'file_id' => 0, 'file_name' => '', 'file_group' => 40, 'deleted_at' => 0),
	);
	$files = ws_file_group_files($head, $group);

	pg_assert_same(array(40, 41), array_column($files, 'message_id'), 'every file of the group, in order, none without a file');
	pg_assert_same(array(90, 91), array_column($files, 'file_id'));
	pg_assert_same('b.pdf', $files[1]['name']);
}

function test_ws_file_group_files_of_a_message_alone()
{
	$alone = array('id' => 50, 'file_id' => 95, 'file_name' => 'c.png', 'file_group' => 0, 'deleted_at' => 0);

	pg_assert_same(array(50), array_column(ws_file_group_files($alone, array()), 'message_id'), 'its own file');
	pg_assert_same(array(), ws_file_group_files(array('id' => 51, 'file_id' => 0, 'file_group' => 0), array()), 'no file');

	// A head whose group could not be read gives its own file.
	pg_assert_same(array(40), array_column(ws_file_group_files(array('id' => 40, 'file_id' => 90, 'file_name' => 'a.jpg', 'file_group' => 40), array()), 'message_id'));
}

function test_ws_file_group_brief_lines()
{
	pg_assert_same(array(), ws_file_group_brief_lines(array()), 'no file, no line');

	$one = ws_file_group_brief_lines(array(array('message_id' => 50, 'file_id' => 95, 'name' => 'c.png', 'kind' => 'image')));
	pg_assert_same('The request carries a file:', $one[0]);
	pg_assert_true(strpos($one[1], 'GET /workspace/messages/50/file') !== false, 'the call that reads it');

	$two = ws_file_group_brief_lines(array(
		array('message_id' => 40, 'file_id' => 90, 'name' => "a\nb.jpg", 'kind' => 'image'),
		array('message_id' => 41, 'file_id' => 91, 'name' => 'b.pdf', 'kind' => 'pdf'),
	));
	pg_assert_same(3, count($two));
	pg_assert_same('The request carries 2 files, sent together:', $two[0]);
	pg_assert_true(strpos($two[1], "\n") === false, 'a name stays on its line');
}

function test_ws_file_group_follow_plan()
{
	// The first file of a send of three: its own requests held.
	pg_assert_same(array('hold' => 60, 'start' => true, 'release' => array()), ws_file_group_follow_plan(60, 0, 0, 2));
	// A file in the middle: the head's hold renewed.
	pg_assert_same(array('hold' => 60, 'start' => false, 'release' => array()), ws_file_group_follow_plan(61, 60, 60, 1));
	// The last file: the head released.
	pg_assert_same(array('hold' => 0, 'start' => false, 'release' => array(60)), ws_file_group_follow_plan(62, 60, 60, 0));
	// A file alone: nothing.
	pg_assert_same(array('hold' => 0, 'start' => false, 'release' => array()), ws_file_group_follow_plan(70, 0, 0, 0));
	// The eleventh, more to come: the full group released, a new head held.
	pg_assert_same(array('hold' => 71, 'start' => true, 'release' => array(60)), ws_file_group_follow_plan(71, 0, 60, 3));
	// A send cut short (ws_file_group_done): the head released.
	pg_assert_same(array('hold' => 0, 'start' => false, 'release' => array(60)), ws_file_group_follow_plan(0, 0, 60, 0));
}

function test_ws_file_group_follow_count_and_sender()
{
	pg_assert_same(0, ws_file_group_follow_count(-3));
	pg_assert_same(4, ws_file_group_follow_count('4'));
	pg_assert_same(100, ws_file_group_follow_count(5000));
	pg_assert_same(array('channel_id' => 3, 'sender_kind' => 'app', 'sender_id' => 9), ws_file_group_sender_for(array('id' => 3), array('id' => 7), 9));
	pg_assert_same(array('channel_id' => 3, 'sender_kind' => 'user', 'sender_id' => 7), ws_file_group_sender_for(array('id' => 3), array('id' => 7), 0));
}

function test_ws_file_group_waits_says_files_arrive()
{
	$now = 100000;

	pg_assert_true(ws_file_group_waits(array('file_id' => 9, 'edited_at' => 0, 'created_at' => $now - 30), $now), 'a fresh file');
	pg_assert_false(ws_file_group_waits(array('file_id' => 9, 'edited_at' => $now - 5, 'created_at' => $now - 30), $now), 'edited: the edit box holds it');
	pg_assert_false(ws_file_group_waits(array('file_id' => 0, 'edited_at' => 0, 'created_at' => $now - 30), $now), 'words alone');
	pg_assert_false(ws_file_group_waits(array('file_id' => 9, 'edited_at' => 0, 'created_at' => $now - WS_FILE_GROUP_SECONDS), $now), 'too old');
	pg_assert_false(ws_file_group_waits(null, $now), 'not known');
}

function test_ws_file_group_api_routes_and_payloads()
{
	$api = ws_file_groups_api_test_source('includes/workspace/api.php');
	$resources = ws_file_groups_api_test_source('includes/workspace/api_resources.php');
	$claude = ws_file_groups_api_test_source('includes/workspace/api_claude.php');
	$hooks = ws_file_groups_api_test_source('includes/workspace/webhook_payloads.php');
	$messages = ws_file_groups_api_test_source('includes/workspace/messages.php');

	pg_assert_true(strpos($resources, "'file_group'  => 'integer?'") !== false, 'the message object names its group');
	pg_assert_true(preg_match("/'name' => 'group', 'in' => 'body'/", $api) === 1, 'files.create takes group');
	pg_assert_true(preg_match("/'name' => 'follow', 'in' => 'body'/", $api) === 1, 'files.create takes follow');
	pg_assert_true(strpos($resources, 'ws_file_group_follow_after($sender') !== false, 'files.create holds and releases');
	pg_assert_true(strpos($claude, "'files'               => ws_api_request_files(\$message)") !== false, 'a request lists its files');
	pg_assert_true(strpos($hooks, "'file_group' => array('integer'") !== false, 'the webhook field');
	pg_assert_true(strpos($messages, "'file_group'  => \$group,") !== false, 'the webhook payload');
}

function test_ws_file_group_hold_in_the_panel_and_briefs()
{
	$actions = ws_file_groups_api_test_source('includes/workspace/actions.php');
	$queue = ws_file_groups_api_test_source('includes/workspace/agent_queue.php');
	$ai = ws_file_groups_api_test_source('includes/workspace/ai.php');
	$js = ws_file_groups_api_test_source('assets/js/workspace.js');

	pg_assert_same(2, substr_count($actions, 'ws_file_group_sending($follow > 0);'), 'ws_attach and ws_library_attach defer the knocks');
	pg_assert_true(strpos($actions, "case 'ws_file_group_done':") !== false, 'a send cut short');
	pg_assert_true(strpos($queue, 'ws_file_group_sending()') !== false, 'the push door waits');
	pg_assert_true(strpos($queue, 'ws_file_group_brief_lines(') !== false, "an app agent's brief");
	pg_assert_true(strpos($ai, 'ws_file_group_brief_lines(') !== false, "Pinegrap AI's and Claude's brief");
	pg_assert_true(strpos($js, "follow: follow") !== false, 'the screen sends follow');
	pg_assert_true(strpos($js, "api('ws_file_group_done'") !== false, 'the screen ends a send cut short');
}

function test_ws_file_group_held_line_says_files_arrive()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/edit_hold.php');

	$state = array('id' => 4, 'status' => 'queued', 'label' => 'Waiting for @x', 'icon' => 'bi-hourglass-split', 'session_url' => '');
	$row = array('id' => 4, 'status' => 'queued', 'agent' => 'other', 'held_until' => 1100);
	$sent = ws_edit_hold_state($state, $row, 1000, array('file_id' => 9, 'edited_at' => 0, 'created_at' => 990));

	pg_assert_same('Files are still arriving, The agent is waiting', $sent['label']);
	pg_assert_same('bi-paperclip', $sent['icon']);
	pg_assert_true($sent['held']);
	pg_assert_same('bi-pencil', ws_edit_hold_state($state, $row, 1000, array('file_id' => 0, 'edited_at' => 0, 'created_at' => 990))['icon'], 'words alone: being edited');
}
