<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the people a Workspace message mentions as an edit weighs them
 * (messages.php): somebody an edit no longer mentions loses their unread
 * mention line; somebody still mentioned another way keeps it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

function test_workspace_message_edit_mentions_people_of_each_tag()
{
	$tokens = array(
		array('type' => 'user', 'id' => 3),
		array('type' => 'dept', 'id' => 8),
		array('type' => 'channel', 'id' => 4),
		array('type' => 'user', 'id' => 3),
	);

	pg_assert_same(array(3, 5, 6), ws_message_mention_people($tokens, false, array(8 => array(5, 6)), array(3, 5, 6, 9)), 'a person, a department\'s people, each once');
	pg_assert_same(array(3, 5, 6, 9), ws_message_mention_people($tokens, true, array(8 => array(5, 6)), array(9, 3)), '@herkes adds the room\'s members');
	pg_assert_same(array(), ws_message_mention_people(array(), false, array(), array(3, 9)), 'no tag mentions nobody');
}

function test_workspace_message_edit_mentions_dropped()
{
	pg_assert_same(array(3), ws_message_mentions_dropped(array(3, 5), array(5, 7)), 'the person the edit no longer mentions');
	pg_assert_same(array(), ws_message_mentions_dropped(array(3), array(3)), 'still mentioned: nothing dropped');
	pg_assert_same(array(), ws_message_mentions_dropped(array(), array(3)), 'a new mention drops nothing');
}

function test_workspace_message_edit_takes_the_dropped_lines()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

	pg_assert_true(strpos($source, "ws_inbox_delete(\"message_id = '\" . (int) \$message['id'] . \"' AND kind = 'mention' AND read_at = 0 AND user_id IN (\"") !== false, 'the edit takes the unread mention lines of the people it dropped');
}

function workspace_message_edit_mentions_source()
{
	$reflection = new ReflectionFunction('ws_message_edit');
	$lines = file($reflection->getFileName());

	// The calls, not the comments that name them.
	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

function test_workspace_message_edit_direct_keeps_the_other_persons_line()
{
	// A line of a direct message tells the other person whatever it says
	// (ws_direct_notice_tokens()): taking their tag out of it drops nobody.
	$before = ws_message_mention_people(ws_direct_notice_tokens(array(array('sigil' => '@', 'type' => 'user', 'id' => 7)), 7), false, array(), array());
	$after = ws_message_mention_people(ws_direct_notice_tokens(array(), 7), false, array(), array());

	pg_assert_same(array(), ws_message_mentions_dropped($before, $after), 'the other person of a direct message is still told');

	$source = workspace_message_edit_mentions_source();

	pg_assert_true(substr_count($source, 'ws_direct_notice_tokens(') >= 2, 'the edit weighs the old and the new text of a direct message as its send does');
}

function test_workspace_message_edit_by_an_agent_rings_as_its_send()
{
	// An agent's edit is the application's words, as its message was: the
	// people it newly mentions are told with no person as the writer, its
	// owner among them.
	$source = workspace_message_edit_mentions_source();

	pg_assert_true(preg_match('~ws_message_notify_mentions\(\$viewer, \$channel, \$message\[\'id\'\], \$new, \(int\) \$as_app,~', $source) === 1, 'the edit rings by the application that wrote it');
}
