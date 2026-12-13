<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for asking an assistant from the panel: the chat module
 * assets/js/pg_ask_talk.js and the top bar's drawer assets/js/pg_ask_drawer.js
 * in their bundle pg_ask.min.js, loaded by the dashboard before
 * pg_dash.min.js and by the top bar wherever its button is drawn; the
 * functions of includes/fn/panel_ask.php; the button, the drawer and the
 * api.php action ask_assistant_open.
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
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

function test_panel_ask_bundles()
{
	$bundles = pg_js_bundles();

	pg_assert_same(array('assets/js/pg_ask_talk.js', 'assets/js/pg_ask_drawer.js'), $bundles['assets/js/pg_ask.min.js'] ?? null, 'the chat module and the drawer are a bundle of their own, the module first');
	pg_assert_false(in_array('assets/js/pg_ask_talk.js', $bundles['assets/js/pg_dash.min.js'], true), 'the dashboard bundle does not carry it twice');
	pg_assert_true(in_array('assets/js/pg_dash_cards_assistant.js', $bundles['assets/js/pg_dash.min.js'], true), 'the card stays in the dashboard bundle');

	$page = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page.php');
	pg_assert_contains("pg_js_bundle_tags_once('assets/js/pg_ask.min.js') . pg_js_bundle_tags('assets/js/pg_dash.min.js')", $page, 'the dashboard loads the chat module first, unless the top bar already did');
}

function test_panel_ask_module_stands_alone()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	pg_assert_same(0, preg_match('/\bpgDash\b/', $source), 'the chat module runs on a screen without the dashboard');
	pg_assert_contains('window.pgAskTalk = {', $source, 'it publishes window.pgAskTalk');

	foreach (array('pg-dash-ai-talk', 'pg-dash-ai-talk-head', 'pg-dash-ai-chat-form', 'pg-dash-ai-status', 'pg-dash-ai-new', 'pg_dash_ai_chat') as $name) {
		pg_assert_same(1, preg_match('/[" ]' . preg_quote($name, '/') . '[" ]/', $source), $name . ' keeps its name');
	}

	// The card's ids are the default prefix; the drawer gives its own.
	pg_assert_contains('var ids = opts.id || "pg_dash_ai_chat";', $source, 'the card keeps #pg_dash_ai_chat');
	pg_assert_contains('title.id = ids + "_title";', $source, 'and #pg_dash_ai_chat_title');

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

function test_panel_ask_shown_when_an_assistant_is_on()
{
	$member = array('member' => true);
	$ai = array('ws_ai_enabled' => '1', 'ws_ai_app_id' => '4');
	$claude = array('ws_claude_enabled' => 1, 'ws_claude_app_id' => 9);

	pg_assert_true(pg_panel_ask_shown($member, $ai, false), 'Pinegrap AI on');
	pg_assert_true(pg_panel_ask_shown($member, $claude, false), 'Claude on');
	pg_assert_true(pg_panel_ask_shown($member, array(), true), 'a registered agent');
	pg_assert_false(pg_panel_ask_shown($member, array('ws_ai_enabled' => 1, 'ws_ai_app_id' => 0, 'ws_claude_enabled' => 0, 'ws_claude_app_id' => 3), false), 'on without its application, or an application switched off');
	pg_assert_false(pg_panel_ask_shown($member, null, false), 'no assistant');
	pg_assert_false(pg_panel_ask_shown(array('member' => false), $ai, true), 'not a member of the team');
	pg_assert_false(pg_panel_ask_shown(null, $ai, true), 'no Workspace');
}

function test_panel_ask_header_draws_it()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');

	// Not in the toolbar over a site page nor in the Page Design Studio,
	// whose bar stands in the menu's drawer.
	pg_assert_contains("if ((\$toolbar != true) && !\$bar_in_drawer && \$output_workspace_rights && !empty(\$output_workspace_rights['member'])) {", $source, 'the gate of the button');
	pg_assert_contains("pg_panel_ask_shown(\$output_workspace_rights, \$output_ask_config, false)\n            || pg_panel_ask_agents();", $source, 'the config row first, the agents only when it says no');

	// Just before the bell in the bar; never in the drawer's tools.
	pg_assert_contains("' . \$output_ask_button . '\n                ' . \$output_bell_button . '", $source, 'the button before the bell');
	pg_assert_same(1, substr_count($source, '$output_ask_button . '), 'drawn in the bar only');
	pg_assert_false(strpos($source, "'tools' => array(\$output_search_button, \$output_quick_note, \$output_help_button, \$output_settings_button, \$output_bell_button),") === false, 'the menu drawer\'s tools are unchanged');

	// The drawer with the bell's, after the header, not inside .navbar.
	pg_assert_contains("' . \$output_bell_drawer . \$output_software_sidebar . \$output_settings_modal . \$output_ask_drawer . '", $source, 'the drawer beside the bell\'s');
	pg_assert_contains("\$output_ask_script = pg_js_bundle_tags_once('assets/js/pg_ask.min.js');", $source, 'the bundle once, deferred');
	pg_assert_contains("'ask' => \$output_ask_shown,", $source, 'the account menu is told');
}

function test_panel_ask_button_markup()
{
	$button = pg_panel_ask_button();

	pg_assert_contains('<ul class="navbar-nav pg-ask-nav">', $button, 'its list carries the class the phone rule hides');
	pg_assert_contains('<button type="button" id="ask_toggle" class="nav-link nav-link-sm no-popover" data-bs-toggle="drawer" data-bs-target="#ask_assistant"', $button, 'it opens the drawer');
	pg_assert_contains('<span class="bi bi-stars" aria-hidden="true"></span>', $button, 'the Assistant card\'s icon');
	pg_assert_contains('<span class="visually-hidden">Ask the assistant</span>', $button, 'a hidden label');
	pg_assert_contains('title="Ask the assistant"', $button, 'a title');

	$row = pg_panel_ask_menu_row();

	pg_assert_contains('<li class="sm:d-none pg-ask-menu-row">', $row, 'the account menu\'s item shows below 576 px only');
	pg_assert_contains('data-pg-ask-open', $row, 'the drawer script answers it');
	pg_assert_contains('Ask the assistant', $row, 'its label');
}

function test_panel_ask_drawer_markup()
{
	$drawer = pg_panel_ask_drawer();

	pg_assert_contains('<dialog class="drawer drawer-end pg-ask-drawer pg-print-none" id="ask_assistant" aria-labelledby="pg_ask_title"', $drawer, 'a drawer at the right edge, not printed');
	pg_assert_contains('<h2 class="drawer-title pg-title-section" id="pg_ask_title">Ask the assistant</h2>', $drawer, 'the title');
	pg_assert_contains('<span class="pg-ask-tools"></span>', $drawer, 'the place of "New chat"');
	pg_assert_contains('class="pg-icon-button pg-ask-close no-popover" data-bs-dismiss="drawer" aria-label="Close"', $drawer, 'the Close icon button');
	pg_assert_contains('<p class="pg-text-meta pg-ask-loading" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>Loading...</span></p>', $drawer, 'the reading line until the action answers');
	pg_assert_contains('<div class="drawer-footer pg-ask-foot" hidden></div>', $drawer, 'the foot waits for the field');
	pg_assert_false(strpos($drawer, 'data-bs-backdrop') !== false || strpos($drawer, 'data-bs-keyboard') !== false, 'Escape and a click outside close it');
}

function test_panel_ask_action_gate()
{
	$actions = pg_panel_actions();
	$row = $actions['ask_assistant_open'] ?? null;

	pg_assert_true(is_array($row), 'api.php answers ask_assistant_open');
	pg_assert_same(array('dashboard.php', 'pg_panel_ask_assistant_open', true, true, false), array($row['file'], $row['handler'], $row['exempt'], $row['token'], $row['write']), 'every role past the general gate, the token checked, nothing written');

	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/' . $row['file']);
	$handler = new ReflectionFunction('pg_panel_ask_assistant_open');
	$lines = file($handler->getFileName());
	$body = implode('', array_slice($lines, $handler->getStartLine() - 1, $handler->getEndLine() - $handler->getStartLine() + 1));

	pg_assert_true(strpos($body, 'respond(panel_login_refusal());') < strpos($body, 'validate_token();'), 'the session, then the token');
	pg_assert_true(strpos($body, 'validate_token();') < strpos($body, 'pg_panel_ask_open($user)'), 'the token before anything is read');

	$open = new ReflectionFunction('pg_panel_ask_open');
	$lines = file($open->getFileName());
	$body = implode('', array_slice($lines, $open->getStartLine() - 1, $open->getEndLine() - $open->getStartLine() + 1));

	pg_assert_contains("if (pg_dashboard_workspace_rights(\$user) === null) {\n        return array('status' => 'error'", $body, 'the Assistant card\'s gate');
	pg_assert_contains('pg_dashboard_v2_ai_chat(', $body, 'what the card gets');
}

function test_panel_ask_bundle_tags_once()
{
	$first = pg_js_bundle_tags_once('assets/js/pg_ask.min.js');

	pg_assert_contains('pg_ask', $first, 'the first call prints the bundle');
	pg_assert_contains(' defer>', $first, 'deferred');
	pg_assert_same('', pg_js_bundle_tags_once('assets/js/pg_ask.min.js'), 'a second call prints nothing');
}

function test_panel_ask_drawer_script()
{
	$drawer = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_drawer.js');
	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ask_talk.js');

	// Asked on the first show only; polled only while open.
	pg_assert_contains('pgAskTalk.send({action: "ask_assistant_open"})', $drawer, 'one action');
	pg_assert_contains('if (state === null || state === "failed") {', $drawer, 'only before it is drawn');
	pg_assert_contains("pgUI.drawer.on(drawer, \"hidden\", function () {\n            if (talk) {\n                talk.pause();", $drawer, 'closing stops the timer');
	pg_assert_contains("} else if (talk) {\n                talk.resume();", $drawer, 'opening reads the talk again');
	pg_assert_contains('pgUI.drawer.on(drawer, "shown", focusField);', $drawer, 'shown puts the focus in the field');
	pg_assert_contains('back.focus();', $drawer, 'closing gives the focus back');
	pg_assert_contains('{id: "pg_ask_chat", head: tools, foot: foot, lines: LINES, look: true}', $drawer, 'its own ids, head, foot and look');
	pg_assert_contains('var LINES = 20;', $drawer, 'the last 20 lines');

	pg_assert_contains("if (!live) {\n                return;\n            }", $talk, 'a paused box polls nothing');
	pg_assert_contains('if ((talk === asked) && !timer && live) {', $talk, 'nor sets its timer again');
}
