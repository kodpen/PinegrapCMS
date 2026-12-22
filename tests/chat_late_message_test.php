<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for a message written by the other side between a poll
 * and a send, in the panel's chat page (assets/js/chat_backend.src.js) and
 * the site bubble (chat_site.src.js and its hand-kept chat_site.min.js).
 * The answer of a send must not move the poll's cursor past it, or it is
 * never fetched while the sender sees it as read. A unit test cannot run
 * the two browsers, so these pin the source.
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

function chat_late_message_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The body of one function, from its declaration to the next function
// declared at the same indent.
function chat_late_message_function($file, $name)
{
	$source = chat_late_message_source($file);
	$start = strpos($source, "\n    function " . $name . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n    function ", $start + 1);

	return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_chat_panel_send_leaves_the_poll_cursor()
{
	$file = 'assets/js/chat_backend.src.js';
	$append = chat_late_message_function($file, 'appendMessages');

	pg_assert_contains('function appendMessages(body, messages, own)', $append, 'the panel draws a send answer as its own');
	pg_assert_contains('if (!own && message.id > state.conversation.sinceId)', $append, 'a send answer does not move the poll cursor');
	pg_assert_contains("body.querySelector('[data-pg-chat-id=\"' + message.id + '\"]')", $append, 'a line already drawn is skipped');
	pg_assert_contains('lineAfter(body, message.id)', $append, 'a late line is drawn in the order it was written');

	$source = chat_late_message_source($file);
	pg_assert_true(substr_count($source, 'appendMessages(body, [response.data], true);') === 2, 'the send and the upload answers pass own');
	pg_assert_true(strpos($source, "appendMessages(body, [{ id: 0, sender_kind: 'system'") !== false, 'the gone note has no id, so it is not taken for a drawn line');
}

function test_chat_site_send_leaves_the_poll_cursor()
{
	$file = 'chat_site.src.js';
	$append = chat_late_message_function($file, 'appendMessages');

	pg_assert_contains('function appendMessages(list, own)', $append, 'the bubble draws a send answer as its own');
	pg_assert_contains('if (!own && message.id > state.sinceId)', $append, 'a send answer does not move the poll cursor');
	pg_assert_contains('drawnLine(message.id)', $append, 'a line already drawn is skipped');
	pg_assert_contains('lineAfter(message.id)', $append, 'a late line is drawn in the order it was written');

	$source = chat_late_message_source($file);
	pg_assert_true(substr_count($source, 'appendMessages([response.data], true);') === 2, 'the member send and the upload answers pass own');
	pg_assert_true(strpos($source, 'appendMessages(response.data.messages || [], true);') !== false, 'the visitor send answer passes own');
}

function test_chat_site_min_twin_leaves_the_poll_cursor()
{
	$min = chat_late_message_source('chat_site.min.js');

	// strpos, not pg_assert_contains: a failure would print the whole file.
	pg_assert_true(strpos($min, 'if(!u&&a.id>o.sinceId&&(o.sinceId=a.id)') !== false, 'chat_site.min.js keeps the cursor on a send answer');
	pg_assert_true(strpos($min, 'data-pg-chat-id') !== false, 'chat_site.min.js skips a drawn line');
	pg_assert_true(substr_count($min, 'Se([e.data],!0)') === 2, 'chat_site.min.js passes own from the member send and the upload');
	pg_assert_true(strpos($min, 'Se(t.data.messages||[],!0)') !== false, 'chat_site.min.js passes own from the visitor send');
}
