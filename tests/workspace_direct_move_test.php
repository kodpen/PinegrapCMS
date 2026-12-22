<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for moving the team's chat talks into direct messages
 * (includes/workspace/direct_move.php, upgrade step 11.0.297): which talk
 * moves, how a chat line becomes a message, the read cursor, the line
 * "Earlier talk, moved from the chat.", and the chat refusing two people of
 * the team. Writing the rows needs the database and is not run here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/direct_move.php');

function workspace_direct_move_test_rights($id, $member)
{
	return array('id' => $id, 'role' => 3, 'member' => $member);
}

function test_workspace_direct_move_takes_only_the_teams_panel_talks()
{
	$talk = array('channel' => 'backend', 'initiator_user_id' => 4, 'target_user_id' => 9);
	$a = workspace_direct_move_test_rights(4, true);
	$b = workspace_direct_move_test_rights(9, true);

	pg_assert_true(ws_direct_move_takes($talk, $a, $b), 'two people of the team');
	pg_assert_false(ws_direct_move_takes($talk, $a, workspace_direct_move_test_rights(9, false)), 'an account outside the team stays');
	pg_assert_false(ws_direct_move_takes($talk, $a, workspace_direct_move_test_rights(0, false)), 'a side that is gone stays');
	pg_assert_false(ws_direct_move_takes(array_merge($talk, array('channel' => 'site')), $a, $b), 'a site talk stays');
	pg_assert_false(ws_direct_move_takes($talk, $b, $a), 'rights of the wrong side');
	pg_assert_false(ws_direct_move_takes(array_merge($talk, array('target_user_id' => 4)), $a, workspace_direct_move_test_rights(4, true)), 'a talk with oneself');
}

function test_workspace_direct_move_line_text_is_plain()
{
	$line = array('id' => 1, 'sender_kind' => 'user', 'sender_user_id' => 4, 'body' => "  hi <@user:3> and <#task:7>\n- [ ] not a check\n::: Title\n| a | b |\n```  ", 'attachment_kind' => 'none', 'attachment_file_id' => 0, 'attachment_name' => '', 'created_at' => 1700000000);
	$message = ws_direct_from_chat_line($line, false);

	pg_assert_same(4, $message['sender_id']);
	pg_assert_same(1700000000, $message['created_at'], 'the time is kept');
	pg_assert_same(0, $message['file_id']);
	pg_assert_same(0, preg_match('/<[@#]/', $message['body']), 'no tag is read');
	pg_assert_same(0, preg_match('/^\s*(\||[-*]\s\[[ xX]\]\s|```|:::\s)/m', $message['body']), 'no block is read');
	pg_assert_same("hi <@user:3> and <#task:7>\n- [ ] not a check\n::: Title\n| a | b |\n```", str_replace(WS_DIRECT_MOVE_BREAK, '', $message['body']), 'the text reads as typed');
}

function test_workspace_direct_move_line_attachment()
{
	$line = array('id' => 2, 'sender_kind' => 'user', 'sender_user_id' => 9, 'body' => '', 'attachment_kind' => 'image', 'attachment_file_id' => 55, 'attachment_name' => 'photo.png', 'created_at' => 5);
	$message = ws_direct_from_chat_line($line, true);

	pg_assert_same(55, $message['file_id']);
	pg_assert_same('photo.png', $message['file_name']);
	pg_assert_same('', $message['body']);

	$voice = ws_direct_from_chat_line(array_merge($line, array('attachment_kind' => 'audio', 'attachment_name' => 'voice.webm')), true);
	pg_assert_same('voice.webm', $voice['file_name'], 'a recording is the message file');

	$gone = ws_direct_from_chat_line($line, false);
	pg_assert_same(0, $gone['file_id'], 'a file that is gone');
	pg_assert_same('photo.png', $gone['body'], 'keeps its name as the text');
}

function test_workspace_direct_move_line_not_moved()
{
	$base = array('id' => 3, 'sender_kind' => 'user', 'sender_user_id' => 4, 'body' => 'x', 'attachment_kind' => 'none', 'attachment_file_id' => 0, 'attachment_name' => '', 'created_at' => 1);

	pg_assert_same(null, ws_direct_from_chat_line(array_merge($base, array('sender_kind' => 'system', 'sender_user_id' => 0)), false), 'a closing note');
	pg_assert_same(null, ws_direct_from_chat_line(array_merge($base, array('sender_user_id' => 0)), false), 'no sender');
	pg_assert_same(null, ws_direct_from_chat_line(array_merge($base, array('body' => '   ')), false), 'nothing to say');
}

function test_workspace_direct_move_cursor()
{
	$map = array(10 => 100, 11 => 101, 13 => 102);

	pg_assert_same(101, ws_direct_moved_cursor(11, $map, 0, 0), 'read up to a moved line');
	pg_assert_same(101, ws_direct_moved_cursor(12, $map, 0, 0), 'read up to a line not moved');
	pg_assert_same(102, ws_direct_moved_cursor(13, $map, 0, 0), 'read everything');
	pg_assert_same(0, ws_direct_moved_cursor(0, $map, 0, 0), 'read nothing');
	pg_assert_same(0, ws_direct_moved_cursor(9, $map, 0, 0), 'read before the first line');
	pg_assert_same(40, ws_direct_moved_cursor(13, $map, 40, 50), 'an unread line in the direct message stays unread');
	pg_assert_same(102, ws_direct_moved_cursor(13, $map, 50, 50), 'all read there and here');
	pg_assert_same(50, ws_direct_moved_cursor(0, $map, 50, 50), 'all read there, nothing here');
}

function test_workspace_direct_move_separator()
{
	pg_assert_false(ws_direct_move_separated(0, 0, 100), 'an empty direct message');
	pg_assert_true(ws_direct_move_separated(5, 200, 100), 'a direct message with newer lines');
	pg_assert_false(ws_direct_move_separated(5, 90, 100), 'a pair\'s second talk follows its first');
}

function test_workspace_direct_move_messages_of_a_talk()
{
	$line = array('sender_kind' => 'user', 'sender_user_id' => 4, 'body' => 'hi', 'attachment_kind' => 'none', 'attachment_file_id' => 0, 'attachment_name' => '');
	$closed = array('id' => 9, 'sender_kind' => 'system', 'sender_user_id' => 0, 'body' => 'Conversation closed.', 'attachment_kind' => 'none', 'attachment_file_id' => 0, 'attachment_name' => '', 'created_at' => 300);

	pg_assert_same(array(), ws_direct_move_messages(array($closed), array()), 'a talk closed with nothing said moves nothing, so no separator is written');
	pg_assert_same(array(), ws_direct_move_messages(array(), array()), 'an empty talk');

	$opened = array_merge($closed, array('id' => 1, 'body' => 'Opened.', 'created_at' => 100));
	$moved = ws_direct_move_messages(array($opened, array_merge($line, array('id' => 2, 'created_at' => 200)), array_merge($line, array('id' => 3, 'created_at' => 250)), $closed), array());

	pg_assert_same(array(2, 3), array_keys($moved), 'old line ids in order, system lines left out');
	pg_assert_same(200, reset($moved)['created_at'], 'the first moved line gives the separator its time');

	$file = array_merge($line, array('id' => 4, 'body' => '', 'attachment_kind' => 'image', 'attachment_file_id' => 55, 'attachment_name' => 'a.png', 'created_at' => 1));
	$with = ws_direct_move_messages(array($file), array(55));
	$gone = ws_direct_move_messages(array($file), array(56));

	pg_assert_same(55, $with[4]['file_id'], 'a stored file');
	pg_assert_same('a.png', $gone[4]['body'], 'a file that is gone');
}

function test_workspace_direct_move_chat_refuses_the_team()
{
	$chat = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');
	$start = (int) strpos($chat, 'function pg_chat_can_pair(');
	$source = substr($chat, $start, (int) strpos($chat, "\n}\n", $start) - $start);

	pg_assert_contains('pg_chat_pair_is_direct($user_a, $user_b)', $source, 'the chat refuses two people of the team');

	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_contains('upgrade_2026_11_0_ws_direct_chat_move();', $step, 'the step is called');
}
