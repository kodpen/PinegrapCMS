<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the chat attachment gate: a file a chat message
 * carries opens only for a side of that conversation or a role-0
 * administrator (pg_chat_attachment_access_verdict() in
 * includes/authentication.php), and get_file.php asks it before the folder
 * and serves the file private, no-store.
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

function test_chat_attachment_access_verdict()
{
	$conversations = array(array('initiator_user_id' => '4', 'target_user_id' => '9'));

	pg_assert_true(pg_chat_attachment_access_verdict(4, 2, $conversations), 'the initiator');
	pg_assert_true(pg_chat_attachment_access_verdict(9, 1, $conversations), 'the target');
	pg_assert_true(pg_chat_attachment_access_verdict(7, 0, $conversations), 'an administrator');
	pg_assert_false(pg_chat_attachment_access_verdict(7, 1, $conversations), 'another designer');
	pg_assert_false(pg_chat_attachment_access_verdict(7, 2, $conversations), 'another manager');
	pg_assert_false(pg_chat_attachment_access_verdict(0, 0, $conversations), 'nobody signed in');
	pg_assert_true(pg_chat_attachment_access_verdict(7, 2, array_merge($conversations, array(array('initiator_user_id' => 7, 'target_user_id' => 4)))), 'a side of another conversation carrying the same file');
}

function test_get_file_gates_chat_attachments()
{
	$answer = pg_test_function_source('pg_file_open_answer');
	$gate = strpos($answer, 'pg_chat_attachment_access_verdict(');

	pg_assert_true($gate !== false, 'the gate is asked');
	pg_assert_true($gate < strpos($answer, 'pg_file_open_folder_refusal('), 'before the folder decides');
	pg_assert_contains("\$viewer['session'] ? (int) (\$_SESSION['chat']['site_conversation_id'] ?? 0) : 0", $answer, 'the session counts for the request\'s own person only');
	pg_assert_true(strpos(pg_test_function_source('pg_file_open_facts'), "c.channel = 'backend'") === false, 'the conversations of every channel');
	pg_assert_contains("(\$erp_document || \$chat_attachment || \$volunteer_document) ? 'private, no-store'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php'), 'kept by no cache');
}

// A file sent in a chat opens for the two sides of that chat.
function test_site_chat_attachment_opens_for_its_two_sides()
{
	$guest = array(array('id' => '31', 'channel' => 'site', 'initiator_user_id' => '0', 'target_user_id' => '9'));
	$member = array(array('id' => '32', 'channel' => 'site', 'initiator_user_id' => '50', 'target_user_id' => '9'));

	pg_assert_true(pg_chat_attachment_access_verdict(0, 3, $guest, 31), 'the visitor whose session holds the chat');
	pg_assert_true(pg_chat_attachment_access_verdict(50, 3, $guest, 31), 'the same visitor, just signed in');
	pg_assert_true(pg_chat_attachment_access_verdict(9, 2, $guest), 'who answers it');
	pg_assert_true(pg_chat_attachment_access_verdict(7, 0, $guest), 'an administrator');
	pg_assert_true(pg_chat_attachment_access_verdict(50, 3, $member), 'the member who wrote it');

	pg_assert_false(pg_chat_attachment_access_verdict(0, 3, $guest), 'a visitor with no chat');
	pg_assert_false(pg_chat_attachment_access_verdict(0, 3, $guest, 30), 'a visitor with another chat');
	pg_assert_false(pg_chat_attachment_access_verdict(7, 1, $guest), 'a designer who does not answer it');
	pg_assert_false(pg_chat_attachment_access_verdict(51, 3, $member), 'another member');
	pg_assert_false(pg_chat_attachment_access_verdict(0, 3, $member, 32), 'a session is no key to a member\'s chat');
	pg_assert_false(pg_chat_attachment_access_verdict(0, 3, array(array('id' => '33', 'channel' => 'backend', 'initiator_user_id' => '0', 'target_user_id' => '9')), 33), 'nor to a team chat');
}

function test_every_list_of_open_files_leaves_out_chat_attachments()
{
	pg_assert_true(strpos(pg_test_function_source('pg_files_not_chat_sql'), "'backend'") === false, 'the public files');
	pg_assert_contains('pg_files_not_chat_sql(', pg_test_function_source('pg_file_open_to_everyone'), 'a file\'s address given to everyone');
}

function test_chat_attachment_stored_name()
{
	// chat.php is a URL-called file: the function is read out of its source.
	$chat = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');

	pg_assert_same(1, preg_match('/^function pg_chat_stored_name\(.*?^\}/ms', $chat, $match));
	eval(str_replace('function pg_chat_stored_name(', 'function pg_chat_stored_name_read(', $match[0]));

	$name = pg_chat_stored_name_read('pdf');

	pg_assert_same(1, preg_match('/^chat-[0-9]+-[0-9a-f]{32}\.pdf$/', $name), $name);
	pg_assert_true($name !== pg_chat_stored_name_read('pdf'), 'no two alike');
	pg_assert_contains("'name' => pg_chat_stored_name(\$extension)", $chat);
}
