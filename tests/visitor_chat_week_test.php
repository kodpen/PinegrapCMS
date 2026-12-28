<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A shop's visitor chat over a week (chat.php, chat_site.src.js and its
 * hand-kept chat_site.min.js, chat_backend.src.js): whose name an answer
 * carries, an answer closed before the visitor saw it, when the operator is
 * told of a message, the language of the chat's own lines, the closing line
 * drawn once, and the bell line that goes with an erased chat.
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
require_once(PG_FUNCTIONS_DIR . '/chat.php');

// One function of a file, from its declaration to the next one at its indent.
function visitor_chat_week_function($file, $name, $indent = '')
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, "\n" . $indent . 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n" . $indent . 'function ', $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// A colleague's answer carries their name on the staff side alone.
function test_visitor_chat_week_line_of_a_colleague()
{
	$chat = array('channel' => 'site', 'initiator_user_id' => 0);
	$line = array('sender_kind' => 'user', 'sender_user_id' => 1);

	pg_assert_true(pg_chat_line_of_colleague($line, $chat, 'target', 7), 'an administrator answered in the operator\'s place');
	pg_assert_false(pg_chat_line_of_colleague($line, $chat, 'target', 1), 'the viewer\'s own');
	pg_assert_false(pg_chat_line_of_colleague(array('sender_kind' => 'visitor', 'sender_user_id' => 0), $chat, 'target', 7), 'the visitor\'s');
	pg_assert_false(pg_chat_line_of_colleague(array('sender_kind' => 'system', 'sender_user_id' => 0), $chat, 'target', 7), 'the chat\'s own');

	$member = array('channel' => 'site', 'initiator_user_id' => 40);
	pg_assert_false(pg_chat_line_of_colleague(array('sender_kind' => 'user', 'sender_user_id' => 40), $member, 'target', 7), 'the customer\'s, signed in');
	pg_assert_false(pg_chat_line_of_colleague($line, $member, 'initiator', 40), 'the customer is told no names');
	pg_assert_false(pg_chat_line_of_colleague($line, array('channel' => 'backend', 'initiator_user_id' => 1), 'target', 7), 'a talk of two people');

	$author = visitor_chat_week_function('assets/js/chat_backend.src.js', 'lineAuthor', '    ');
	pg_assert_contains("name: message.sender_name, person: null", $author);
	pg_assert_true(strpos($author, 'if (message.sender_name) {') < strpos($author, 'operator || talk.title'), 'before the visitor\'s name');
}

// The operator is told of the first line, and of a later one once all before
// it was read.
function test_visitor_chat_week_alert_due()
{
	pg_assert_true(pg_chat_site_alert_due(array('last_message_id' => 0, 'target_last_read_id' => 0), true), 'the first line');
	pg_assert_true(pg_chat_site_alert_due(array('last_message_id' => 12, 'target_last_read_id' => 12), false), 'back the next day, everything read');
	pg_assert_false(pg_chat_site_alert_due(array('last_message_id' => 12, 'target_last_read_id' => 9), false), 'the operator has been told already');
	pg_assert_false(pg_chat_site_alert_due(array('last_message_id' => 2, 'target_last_read_id' => 0), false), 'the second line of a new chat');

	foreach (array('pg_chat_site_send', 'pg_chat_site_attach') as $name) {
		pg_assert_contains('pg_chat_site_offline_alert($conversation, ', visitor_chat_week_function('chat.php', $name), $name);
	}
}

// The chat's own two lines are stored in English and read in the reader's
// language; what a person wrote is never translated.
function test_visitor_chat_week_own_lines()
{
	foreach (array('Conversation closed.', 'We are offline right now. Leave a message and we will get back to you.') as $line) {
		pg_assert_same(lang($line), pg_chat_line_text(array('sender_kind' => 'system', 'body' => $line)));
	}

	pg_assert_same('Conversation closed.', pg_chat_line_text(array('sender_kind' => 'visitor', 'body' => 'Conversation closed.')), 'a visitor\'s words');
	pg_assert_same('Konuşma kapatıldı.', pg_chat_line_text(array('sender_kind' => 'system', 'body' => 'Konuşma kapatıldı.')), 'a line stored before');

	pg_assert_contains("'system', '0', 'Conversation closed.',", visitor_chat_week_function('chat.php', 'pg_chat_close'));
	pg_assert_contains("'body' => pg_chat_line_text(\$row)", visitor_chat_week_function('chat.php', 'pg_chat_site_message_payload'));
	pg_assert_contains("'body' => pg_chat_line_text(\$row)", visitor_chat_week_function('chat.php', 'pg_chat_message_payload'));
}

// Only a closed, signed-out visitor's chat with something unread is asked for.
function test_visitor_chat_week_answers_unread_asks_only_for_a_closed_chat()
{
	$chat = array('id' => 5, 'channel' => 'site', 'status' => 'closed', 'initiator_user_id' => 0, 'last_message_id' => 9, 'initiator_last_read_id' => 9);

	pg_assert_same(0, pg_chat_site_answers_unread(null), 'deleted');
	pg_assert_same(0, pg_chat_site_answers_unread($chat), 'all read');
	pg_assert_same(0, pg_chat_site_answers_unread(array('status' => 'open', 'initiator_last_read_id' => 1) + $chat), 'open');
	pg_assert_same(0, pg_chat_site_answers_unread(array('initiator_user_id' => 40, 'initiator_last_read_id' => 1) + $chat), 'an account\'s');
	pg_assert_same(0, pg_chat_site_answers_unread(array('channel' => 'backend', 'initiator_last_read_id' => 1) + $chat), 'not a site chat');
}

// The chat stays the visitor's until its answer is seen, on every road.
function test_visitor_chat_week_closed_answer_is_kept()
{
	pg_assert_contains('if (!pg_chat_site_answers_unread($conversation)) {', visitor_chat_week_function('chat.php', 'pg_chat_site_conversation'));

	foreach (array('pg_chat_handle_site_action', 'pg_chat_render_site_widget') as $name) {
		pg_assert_contains('pg_chat_site_conversation() ?: pg_chat_site_closed_answer();', visitor_chat_week_function('chat.php', $name), $name);
	}

	pg_assert_contains('pg_chat_site_closed_answer()', visitor_chat_week_function('chat.php', 'pg_chat_site_continues'));

	$poll = visitor_chat_week_function('chat_site.src.js', 'bgPoll', '    ');
	pg_assert_contains('if (!unread) {', $poll, 'the count is kept when an answer waits');
	pg_assert_contains("response.data.conversation.status === 'closed'", visitor_chat_week_function('chat_site.src.js', 'bootstrap', '    '));

	$min = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.min.js');
	pg_assert_true(strpos($min, 'if("closed"===e.data.status&&!t)Ve();else') !== false, 'the .min keeps the count');
	pg_assert_true(strpos($min, '"closed"===e.data.conversation.status?Ve(!0):') !== false, 'the .min opens a closed chat');
}

// A signed-in member reads the closing once, and an answer for one talk is
// not drawn into the next.
function test_visitor_chat_week_member_talk()
{
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.src.js'), 'STR.conversation_closed') === false, 'no second closing note');
	pg_assert_contains('if (state.conversationId !== asked) {', visitor_chat_week_function('chat_site.src.js', 'memberPoll', '    '));

	$min = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat_site.min.js');
	pg_assert_true(strpos($min, 'i.conversation_closed') === false, 'the .min draws no second note');
	pg_assert_true(strpos($min, 'if(o.conversationId!==n)return;') !== false, 'the .min drops a late answer');
}

// The dashboard's card reads the last line a person wrote, and an erased chat
// takes its bell line with it.
function test_visitor_chat_week_card_and_erasure()
{
	pg_assert_contains("(l.sender_kind <> 'system')", visitor_chat_week_function('includes/dashboard/v2/cards/chats.php', 'pg_dashboard_v2_chat_lasts'));

	$erase = visitor_chat_week_function('includes/fn/privacy.php', '_pg_privacy_erase_apply_chat_conversations');
	pg_assert_contains("array_map('pg_chat_bell_mark', \$chunk)", $erase);
	pg_assert_true(strpos($erase, 'pg_notification_delete(') < strpos($erase, "_pg_privacy_erase_write('chat_conversations'"), 'found while the chat is there');
}
