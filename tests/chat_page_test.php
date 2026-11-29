<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel chat lives on its own page (conversations.php): no launcher or
 * floating window is printed on other panel pages or in the visual
 * designer, the main menu carries a "Chat" row with the unread count, and
 * the chat's doors lead to the page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function chat_page_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path));
}

// The launcher is printed nowhere.
pg_assert_false(strpos(chat_page_source('includes/fn/output.php'), 'pg_chat_launcher_html') !== false, 'the panel foot prints no chat launcher');
pg_assert_false(strpos(chat_page_source('includes/designer_screen.php'), 'pg_chat_launcher_html') !== false, 'the visual designer prints no chat launcher');
pg_assert_false(strpos(chat_page_source('chat.php'), 'pg-chat-launcher') !== false, 'the chat module draws no launcher');
pg_assert_false(strpos(chat_page_source('assets/js/chat_backend.src.js'), 'pg-chat-launcher') !== false, 'the chat script draws no launcher');
pg_assert_false(strpos(chat_page_source('assets/css/backend.src.css'), '--pg-chat-clearance') !== false, 'no rule keeps clear of a launcher');
pg_assert_false(strpos(chat_page_source('assets/css/backend.src.css'), '#pg-chat-root') !== false, 'the panel stylesheet names no floating chat root');

// The page.
$chat_page = chat_page_source('conversations.php');
pg_assert_contains("require_once(dirname(__FILE__) . '/chat.php');", $chat_page, 'the page loads the chat functions');
pg_assert_contains('validate_user();', $chat_page, 'the page asks for a signed-in account');
pg_assert_contains('pg_chat_enabled()', $chat_page, 'the page is gated by the Chat switch');
pg_assert_contains('pg_chat_render_page()', $chat_page, 'the page draws the chat');
