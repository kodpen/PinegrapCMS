<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the panel's chat offers no vendor-hosted AI chat: its settings
 * carry none for any role, the two lists draw no row of it, an address that
 * names it opens the screen as if it named no talk, and no panel file or
 * style names the vendor's host. The three constants a config.php may still
 * define are read by nothing, and the removed chat's talks kept in the
 * browser are cleared.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/chat.php');

function chat_ai_gone_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The settings are built the same for every role: staff (0, 1, 2) had the
// "ai" part, so nothing in them may ask the role for more than "me".
function test_chat_ai_gone_from_the_settings()
{
	$config = pg_test_function_source('pg_chat_page_config');

	pg_assert_true($config !== '', 'pg_chat_page_config() is found');
	pg_assert_false(strpos($config, "'ai'") !== false, 'the settings carry no "ai"');
	pg_assert_same(1, substr_count($config, 'USER_ROLE'), 'the role is read for the person alone, so 0, 1 and 2 get what 3 gets');
}

// Neither list draws the row, and nothing opens its window.
function test_chat_ai_gone_from_the_lists()
{
	$chat = chat_ai_gone_source('assets/js/chat_backend.src.js');
	$side = chat_ai_gone_source('assets/js/workspace_side.js');

	foreach (array('config.ai', 'frame.ai', 'aiRow', 'openAiView', 'chat-page-snippet', 'pg-chat-ai') as $name) {
		pg_assert_false(strpos($chat, $name) !== false, 'the chat script has no ' . $name);
	}

	foreach (array('config.ai', 'aiOpen', 'chatAi', 'ws-side-ai-chat', 'a:chat-ai') as $name) {
		pg_assert_false(strpos($side, $name) !== false, 'the Workspace list has no ' . $name);
	}

	pg_assert_contains("match(/[?&]chat=(\\d+)(?:&|$)/)", $side, 'the open talk is a conversation\'s number alone');
}

// An old address of it names no talk: the screen opens with nothing chosen.
function test_chat_ai_gone_old_address()
{
	pg_assert_same(null, ws_chat_talk_asked(array('chat' => 'ai'), true), 'workspace.php?chat=ai');
	pg_assert_same(array('chat' => 0, 'with' => 9), ws_chat_talk_asked(array('chat' => 'ai', 'chat_with' => '9'), true), 'an account named beside it is still opened');
	pg_assert_true(ws_talks_address_allowed(array('chat' => 'ai')), 'with the Workspace off it is no refused address');
	pg_assert_same('/pinegrap/workspace.php', pg_chat_frame_url('/pinegrap/workspace.php', array('chat' => 'ai')), 'conversations.php?chat=ai');
}

// No file of the panel names the vendor's host, its element or the three
// constants. The built-in policy still allows the vendor's shared address, for
// a site's own pages.
function test_chat_ai_gone_vendor_is_not_asked()
{
	$files = array('chat.php', 'workspace.php', 'data/config(default).php', 'includes/fn/output.php', 'includes/workspace/nav.php',
		'includes/workspace/direct.php', 'assets/js/chat_backend.src.js', 'assets/js/workspace_side.js', 'assets/js/workspace.js', 'assets/css/backend.src.css');

	foreach ($files as $file) {
		$source = chat_ai_gone_source($file);

		pg_assert_true($source !== '', $file . ' is read');

		foreach (array('search.ai.cloudflare.com', 'search-snippet', 'CHAT_AI_', 'ws-side-ai-chat') as $name) {
			pg_assert_false(strpos($source, $name) !== false, $file . ' does not name ' . $name);
		}
	}
}

// The removed chat's talks kept in the browser are cleared by the head every
// panel screen carries: that one key, and a browser that refuses storage
// stops nothing.
function test_chat_ai_gone_kept_talks_are_cleared()
{
	$head = pg_test_function_source('output_control_panel_header_includes');

	pg_assert_contains('try { localStorage.removeItem("chat-page-sessions"); } catch (e) {}', $head, 'the key goes, inside a try');
	pg_assert_same(1, substr_count($head, 'removeItem('), 'no other key goes');
	pg_assert_false(strpos($head, 'localStorage.clear') !== false, 'the panel\'s own keys stay');
}
