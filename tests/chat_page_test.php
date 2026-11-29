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
