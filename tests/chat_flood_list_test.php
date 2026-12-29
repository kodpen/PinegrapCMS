<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The staff's chat list on a day junk chats pour in: a visitor who waits
 * stays listed however many newer chats there are, and a deleted
 * chat takes its bell line with it (chat.php).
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

function chat_flood_list_test_function($name)
{
	preg_match('/^function ' . preg_quote($name, '/') . '\(.*?^\}/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php'), $match);

	return isset($match[0]) ? $match[0] : '';
}

// The list held the fifty newest chats and nothing else, so fifty junk chats
// took a waiting customer off it while the badge still counted them.
function test_chat_flood_list_keeps_who_waits()
{
	$list = chat_flood_list_test_function('pg_chat_conversation_list');

	pg_assert_contains('LIMIT 50', $list);
	pg_assert_contains("(c.status = 'open') AND (c.last_message_id > IF(c.initiator_user_id = '\" . e(\$me) . \"', c.initiator_last_read_id, c.target_last_read_id))", $list);
	pg_assert_contains('LIMIT 500', $list);
}

// The bell line of a chat names it, and the chat's delete removes it.
function test_chat_flood_delete_takes_the_bell_line()
{
	$send = chat_flood_list_test_function('pg_chat_site_offline_alert');
	$delete = chat_flood_list_test_function('pg_chat_delete');

	pg_assert_contains("'send_to' => pg_chat_bell_mark(", $send);
	pg_assert_contains("(action = 'custom') AND (send_to = '\" . e(pg_chat_bell_mark(\$conversation['id'])) . \"')", $delete);
	pg_assert_contains('pg_notification_delete(', $delete);
	pg_assert_true(strpos($delete, 'DELETE FROM chat_conversations') < strpos($delete, 'pg_notification_delete('), 'the bell line goes after the chat');
}
