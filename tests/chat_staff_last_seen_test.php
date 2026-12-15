<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who is given a person's last seen time in the chat
 * (pg_chat_last_seen_shown() in chat.php): a signed-in member (role 3) is
 * not given a staff member's, and the user briefs and the conversation list
 * of chat.php pass through it. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function chat_staff_last_seen_load()
{
	if (function_exists('chat_last_seen_shown_under_test')) {
		return true;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/chat.php');

	if (!preg_match('/^function pg_chat_last_seen_shown\(.*?^\}/ms', $source, $match)) {
		return false;
	}

	eval(str_replace('function pg_chat_last_seen_shown(', 'function chat_last_seen_shown_under_test(', $match[0]));

	return true;
}

function test_chat_last_seen_hidden_from_member_for_staff()
{
	pg_assert_true(chat_staff_last_seen_load(), 'pg_chat_last_seen_shown() exists in chat.php');

	if (!function_exists('chat_last_seen_shown_under_test')) {
		return;
	}

	pg_assert_false(chat_last_seen_shown_under_test(3, 0), 'a member is not given an administrator\'s');
	pg_assert_false(chat_last_seen_shown_under_test(3, 1), 'a member is not given a designer\'s');
	pg_assert_false(chat_last_seen_shown_under_test(3, 2), 'a member is not given a manager\'s');
	pg_assert_true(chat_last_seen_shown_under_test(3, 3), 'a member is given another member\'s');
	pg_assert_true(chat_last_seen_shown_under_test(2, 0), 'a manager is given an administrator\'s');
	pg_assert_true(chat_last_seen_shown_under_test(0, 3), 'an administrator is given a member\'s');
	pg_assert_true(chat_last_seen_shown_under_test(1, 2), 'a designer is given a manager\'s');
}

function test_chat_last_seen_every_peer_goes_through_the_gate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/chat.php');

	pg_assert_same(0, preg_match("/'last_seen(_exact)?' => pg_chat_last_seen_(label|exact)\(/", $source), 'no last seen is handed out without the gate');
	pg_assert_true(substr_count($source, 'pg_chat_last_seen_shown(') >= 3, 'the user brief and the conversation list ask the gate');
}
