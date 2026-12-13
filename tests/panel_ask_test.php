<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assistant chat as a module of its own: the script
 * assets/js/pg_ask_talk.js in its bundle pg_ask.min.js, loaded by the
 * dashboard before pg_dash.min.js, and the functions of
 * includes/fn/panel_ask.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');

function test_panel_ask_bundles()
{
	$bundles = pg_js_bundles();

	pg_assert_same(array('assets/js/pg_ask_talk.js'), $bundles['assets/js/pg_ask.min.js'] ?? null, 'the chat module is a bundle of its own');
	pg_assert_false(in_array('assets/js/pg_ask_talk.js', $bundles['assets/js/pg_dash.min.js'], true), 'the dashboard bundle does not carry it twice');
	pg_assert_true(in_array('assets/js/pg_dash_cards_assistant.js', $bundles['assets/js/pg_dash.min.js'], true), 'the card stays in the dashboard bundle');

	$page = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page.php');
	pg_assert_contains("pg_js_bundle_tags('assets/js/pg_ask.min.js') . pg_js_bundle_tags('assets/js/pg_dash.min.js')", $page, 'the dashboard loads the chat module first');
}

function test_panel_ask_module_stands_alone()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_same(0, preg_match('/\bpgDash\b/', $source), 'the chat module runs on a screen without the dashboard');
	pg_assert_contains('window.pgAskTalk = {', $source, 'it publishes window.pgAskTalk');

	foreach (array('pg-dash-ai-talk', 'pg-dash-ai-talk-head', 'pg-dash-ai-chat-form', 'pg-dash-ai-status', 'pg-dash-ai-new', 'pg_dash_ai_chat_title', 'pg_dash_ai_chat') as $name) {
		pg_assert_same(1, preg_match('/[" ]' . preg_quote($name, '/') . '[" ]/', $source), $name . ' keeps its name');
	}

	$card = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js');
	pg_assert_same(0, preg_match('/function (chat|send|box|talkPack|storeRead)\(/', $card), 'the card holds no second copy of the chat');
}

function test_panel_ask_functions_moved()
{
	foreach (array('pg_dashboard_v2_ai_channels', 'pg_dashboard_v2_ai_chat_max', 'pg_dashboard_v2_ai_chat_options',
		'pg_dashboard_v2_ai_chat', 'pg_dashboard_v2_ai_chat_store', 'pg_dashboard_v2_ai_chat_askable') as $name) {
		$function = new ReflectionFunction($name);
		pg_assert_same('panel_ask.php', basename($function->getFileName()), $name . ' lives in the module');
	}

	// The kept talk survives the move: the same key for the same site and person.
	pg_assert_same('pg_dash_ai_chat_' . substr(sha1('/|7'), 0, 16), pg_dashboard_v2_ai_chat_store('/', 7), 'the browser key is unchanged');
}
