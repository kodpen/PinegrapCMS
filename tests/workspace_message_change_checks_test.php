<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the checks of a Workspace message's edit and delete
 * (messages.php): they refuse what the message's menu leaves out, so the
 * panel's actions, the API and the file groups meet the same refusals - a
 * message in an earlier version of the conversation, a message deleted
 * already, a copy that follows its original in a discussion.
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

// The body of one function of messages.php, or ''.
function workspace_message_change_checks_test_body($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

	if (!preg_match('/\nfunction ' . preg_quote($name, '/') . '\([^)]*\)\n\{\n(.*?)\n\}\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_message_edit_check_refuses_what_the_menu_leaves_out()
{
	$body = workspace_message_change_checks_test_body('ws_message_edit_check');

	pg_assert_true($body !== '', 'ws_message_edit_check() is found');
	pg_assert_true(strpos($body, 'ws_message_in_past($message)') !== false, 'a message of an earlier version is kept as it was');
	pg_assert_true(strpos($body, 'ws_thread_copies_map(array((int) $message[\'id\']))') !== false, 'a copy of a discussion\'s decision follows its original');
}

function test_workspace_message_delete_check_refuses_what_the_menu_leaves_out()
{
	$body = workspace_message_change_checks_test_body('ws_message_delete_check');

	pg_assert_true($body !== '', 'ws_message_delete_check() is found');
	pg_assert_true(strpos($body, 'ws_message_in_past($message)') !== false, 'a message of an earlier version is kept as it was');
	pg_assert_true(strpos($body, "((int) \$message['deleted_at'] > 0)") !== false, 'a message deleted already is not deleted again');
}
