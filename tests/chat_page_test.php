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

require_once(__DIR__ . '/helpers/source_reader.php');

function chat_page_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path));
}

function test_chat_launcher_is_printed_nowhere()
{
	// The launcher is printed nowhere.
	pg_assert_false(strpos(chat_page_source('includes/fn/output.php'), 'pg_chat_launcher_html') !== false, 'the panel foot prints no chat launcher');
	pg_assert_false(strpos(chat_page_source('includes/designer_screen.php'), 'pg_chat_launcher_html') !== false, 'the visual designer prints no chat launcher');
	pg_assert_false(strpos(chat_page_source('chat.php'), 'pg-chat-launcher') !== false, 'the chat module draws no launcher');
	pg_assert_false(strpos(chat_page_source('assets/js/chat_backend.src.js'), 'pg-chat-launcher') !== false, 'the chat script draws no launcher');
	pg_assert_false(strpos(pg_test_css_bundle_text('assets/css/backend.min.css'), '--pg-chat-clearance') !== false, 'no rule keeps clear of a launcher');
	pg_assert_false(strpos(pg_test_css_bundle_text('assets/css/backend.min.css'), '#pg-chat-root') !== false, 'the panel stylesheet names no floating chat root');
}

function test_chat_page_screen()
{
	// The page.
	$chat_page = chat_page_source('conversations.php');
	pg_assert_contains("require_once(dirname(__FILE__) . '/chat.php');", $chat_page, 'the page loads the chat functions');
	pg_assert_contains('$user = validate_user();', $chat_page, 'the page asks for a signed-in account');
	pg_assert_contains("if (!pg_chat_enabled()) {\n    output_error(lang('Chat is not available right now.'));", $chat_page, 'with Chat off the page says what the actions say');
	pg_assert_contains('pg_chat_render_page()', $chat_page, 'the page draws the chat');

	$chat_render = substr(chat_page_source('chat.php'), (int) strpos(chat_page_source('chat.php'), 'function pg_chat_render_page()'));
	pg_assert_contains('<div id="pg-chat-root" class="ws-app pg-chat-page', $chat_render, 'the page is drawn in the Workspace frame box');
	pg_assert_contains("'direct_messages' => lang('Direct messages')", chat_page_source('chat.php'), 'the list names its direct messages');
	pg_assert_contains("'site_visitors' => lang('Site visitors')", chat_page_source('chat.php'), 'the list names its site visitors');
}

function test_chat_page_list_and_talk()
{
	// The list column and the talk.
	$chat_js = chat_page_source('assets/js/chat_backend.src.js');
	pg_assert_contains("var listPane = frame ? root : el('aside', 'pg-chat-list');", $chat_js, 'the list column is drawn');
	pg_assert_contains("var panel = frame ? root : el('section', 'pg-chat-talk');", $chat_js, 'the talk is drawn beside it');
	pg_assert_contains("sections[conversation.channel === 'site' ? 'site' : 'backend'].appendChild(row);", $chat_js, 'conversations are grouped by their channel');
	pg_assert_contains("root.classList.add('pg-chat-talking');", $chat_js, 'an open talk fills a phone screen');
	pg_assert_contains("/[?&]with=(\\d+)/", $chat_js, 'the page opens the talk ?with names');
	pg_assert_contains("/[?&]chat=(\\d+)/", $chat_js, 'the page opens the conversation ?chat names');
}

function test_chat_menu_row_gate_place_count()
{
	// The menu row: its gate, place and count.
	$chat_row = pg_test_function_source('pg_chat_menu_row');
	pg_assert_contains("if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) return null;", $chat_row, 'the row needs a signed-in account');
	pg_assert_contains("if (!defined('CHAT_ENABLED') || !CHAT_ENABLED)     return null;", $chat_row, 'the row needs the Chat switch');
	pg_assert_contains("if (!function_exists('pg_chat_enabled') || !pg_chat_enabled()) return null;", $chat_row, 'the row needs the chat tables');
	pg_assert_contains("'href' => 'conversations.php'", $chat_row, 'the row opens the page');
	pg_assert_contains('$unread = pg_chat_unread_total();', $chat_row, 'the row counts the conversations not yet read');
	pg_assert_contains("'badge' => \$unread", $chat_row, 'the count is drawn on the row');
	$chat_categories = pg_menu_categories();
	pg_assert_same(array(0, 26, 31, 23, 30, 24, 27, 28), $chat_categories['']['slots'], 'the row stands right under the Workspace');
	pg_assert_contains("case 'conversations.php':\n            \$active_menu = 30;", pg_test_function_source('output_menu'), 'the row is lit on the page');
}

function test_chat_doors_lead_to_the_page()
{
	// The doors and the count on every other page.
	$backend_js = chat_page_source('assets/js/backend.src.js');
	pg_assert_contains("pg_chat_go('with=' + userId);", $backend_js, 'pgChatOpenWith leads to the page with ?with');
	pg_assert_contains("pg_chat_go('chat=' + conversationId);", $backend_js, 'pgChatOpenConversation leads to the page with ?chat');
	pg_assert_contains("window.open(url, '_blank', 'noopener');", $backend_js, 'the designer and the canvas open the page in a new tab');
	pg_assert_contains("window.location.replace(pg_chat_page_url('chat=' + requested));", $backend_js, '?chat on another page goes to the page');
	pg_assert_contains("pg_push_send('chat_unread_check', {})", $backend_js, 'the count is asked again');
	pg_assert_contains('}, 60000);', $backend_js, 'every 60 seconds');
	pg_assert_contains("toggle.classList.toggle('pg-chat-unread', count > 0);", $backend_js, 'a phone menu button carries a dot while the count is above zero');
	pg_assert_contains("'url'       => 'conversations.php?chat=' . (int) \$row['id'],", chat_page_source('chat.php'), 'a chat banner leads to the page');
}
