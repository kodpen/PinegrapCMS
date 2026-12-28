<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail a visitor's message sends the operator while nobody is
 * online (pg_chat_site_offline_alert() in chat.php) leads to that conversation on
 * the chat page, as the push banners do, not to the dashboard. The mail is
 * built inside the send, so the source is pinned.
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

function chat_offline_mail_send_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');
	$start = strpos($source, "\nfunction pg_chat_site_offline_alert(");
	$end = strpos($source, "\nfunction ", $start + 1);

	return ($start === false) ? '' : substr($source, $start, $end - $start);
}

function test_chat_offline_mail_links_the_conversation()
{
	$send = chat_offline_mail_send_source();

	pg_assert_true($send !== '', 'pg_chat_site_offline_alert() is found in chat.php');
	pg_assert_contains("'/conversations.php?chat=' . (int) \$conversation['id']", $send, 'the mail leads to the conversation on the chat page');
	pg_assert_true(strpos($send, "'/welcome.php'") === false, 'the mail no longer leads to the dashboard');
}
