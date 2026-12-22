<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the inbox lines a Workspace message deleted for everyone takes
 * with it (messages.php): every line about it, as the inbox hides them all,
 * so the menu's count and an application's inbox sync drop them too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

function test_workspace_message_delete_takes_every_inbox_line_of_it()
{
	pg_assert_same("message_id = '12' AND kind <> 'mail_held'", ws_message_deleted_inbox_where(12), 'every line about the message goes but a held mail\'s, which the inbox keeps');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

	pg_assert_true(strpos($source, "ws_inbox_delete(ws_message_deleted_inbox_where(\$message['id']));") !== false, 'the delete takes them');
	pg_assert_false(strpos($source, "ws_inbox_delete(\"message_id = '\" . (int) \$message['id'] . \"' AND kind = 'mention'\");") !== false, 'not the mention lines alone');
}

function test_workspace_inbox_delete_takes_the_bell_copies()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');

	pg_assert_true((bool) preg_match('/function ws_inbox_delete\(\$where\)\n\{\n(.*?)\n\}\n/s', $source, $match), 'ws_inbox_delete() is found');
	pg_assert_true(strpos($match[1], "SELECT id FROM notifications WHERE action = 'workspace' AND reference_id IN (SELECT id FROM ws_inbox WHERE \" . \$where . \")") !== false, 'the bell rows of the lines are read before the lines go');
	pg_assert_true(strpos($match[1], 'pg_notification_delete($bell)') !== false, 'and deleted with their reads');
}
