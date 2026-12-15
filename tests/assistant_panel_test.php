<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's Assistant column (includes/fn/assistant_panel.php,
 * includes/panel/assistant.php, includes/workspace/assistant_talk_view.php,
 * assets/js/pg_assistant_talk.js and pg_assistant_panel.js): when it is
 * drawn, the open state the header prints, each api.php action's gate, the
 * place a line carries built on the server, and the talk's lines as the
 * column draws them. Reading and writing the talk needs the database and is
 * held in source here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_assistant_panel_shown_for_whom()
{
	pg_assert_true(pg_assistant_panel_shown(true, 1), 'the button is drawn and the person may use the assistants');
	pg_assert_false(pg_assistant_panel_shown(true, 0), '"May use assistants" off');
	pg_assert_false(pg_assistant_panel_shown(true, null), 'before the talk\'s schema step');
	pg_assert_false(pg_assistant_panel_shown(false, 1), 'where the top bar draws no button');

	// The right comes off the row validate_user() read: no query on a screen load.
	$user = pg_test_function_source('validate_user');
	pg_assert_contains("'use_assistants' => ((is_array(\$row) && array_key_exists('use_assistants', \$row)) ? (int) \$row['use_assistants'] : null)", $user, 'the user row carries it');
	pg_assert_false(strpos(pg_test_function_source('output_header'), 'ws_user_may_use_assistants(') !== false, 'the header asks no query for it');
}

function test_assistant_panel_header_prints_the_state()
{
	$header = pg_test_function_source('output_header');

	pg_assert_contains('$output_assistant_open = pg_assistant_panel_is_open();', $header, 'the session\'s state');
	pg_assert_contains('$output_body_class .= pg_assistant_panel_body_class($output_assistant_open);', $header, 'the body\'s class printed with it, so no jump');
	pg_assert_same(' pg-assistant-open', pg_assistant_panel_body_class(true));
	pg_assert_same('', pg_assistant_panel_body_class(false));

	$open = pg_assistant_panel_column(true, 'view_orders.php');
	$shut = pg_assistant_panel_column(false, 'view_orders.php');

	pg_assert_contains('<aside class="pg-assistant pg-print-none" id="assistant_panel" aria-labelledby="pg_assistant_title" data-pg-assistant-screen="view_orders.php"', $open, 'the column and its screen');
	pg_assert_contains('data-pg-assistant-failed="An error occurred.">', $open, 'printed open');
	pg_assert_contains('data-pg-assistant-failed="An error occurred." hidden>', $shut, 'printed shut');
	pg_assert_contains('<h2 class="pg-title-status pg-assistant-title" id="pg_assistant_title">Assistant</h2>', $open, 'its title');
	pg_assert_contains('aria-label="Open in Workspace"', $open, 'Open in Workspace');
	pg_assert_contains('<span class="pg-assistant-more"></span>', $open, 'the place of More');
	pg_assert_contains('pg-assistant-close', $open, 'Close');
	pg_assert_contains('pg-assistant-back', $open, 'the phone\'s back arrow');
	pg_assert_contains('role="status"', $open, 'the reading line until the talk is read');

	pg_assistant_panel_keep(true);
	pg_assert_true(pg_assistant_panel_is_open(), 'kept open');
	pg_assistant_panel_keep(false);
	pg_assert_false(pg_assistant_panel_is_open(), 'kept shut');
}

function test_assistant_panel_actions_gate()
{
	$actions = pg_panel_actions();
	$expected = array(
		'assistant_panel_state' => array('pg_panel_assistant_panel_state', false),
		'assistant_talk_open'   => array('pg_panel_assistant_talk_open', false),
		'assistant_talk_send'   => array('pg_panel_assistant_talk_send', true),
		'assistant_talk_sync'   => array('pg_panel_assistant_talk_sync', false),
		'assistant_talk_stop'   => array('pg_panel_assistant_talk_stop', true),
	);

	foreach ($expected as $name => $row) {
		$entry = $actions[$name] ?? null;
		pg_assert_true(is_array($entry), 'api.php answers ' . $name);
		pg_assert_same(array('assistant.php', $row[0], true, true, $row[1]), array($entry['file'], $entry['handler'], $entry['exempt'], $entry['token'], $entry['write']), $name . ': every role past the general gate, the token checked');
	}

	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/assistant.php');

	foreach (array('pg_panel_assistant_panel_state', 'pg_panel_assistant_talk_open', 'pg_panel_assistant_talk_send', 'pg_panel_assistant_talk_sync', 'pg_panel_assistant_talk_stop') as $handler) {
		$body = pg_test_function_source($handler);
		pg_assert_true(strpos($body, 'pg_panel_assistant_session();') < strpos($body, 'validate_token();'), $handler . ': the session, then the token');
		pg_assert_true(strpos($body, 'validate_token();') < strpos($body, 'pg_panel_assistant_gate('), $handler . ': the token before anything is read');
	}

	pg_assert_contains('respond(panel_login_refusal());', pg_test_function_source('pg_panel_assistant_session'));
	pg_assert_contains('pg_dashboard_workspace_rights($user) === null', pg_test_function_source('pg_panel_assistant_gate'), 'the Workspace\'s gate');

	// The talk is read only through its module, behind its gates.
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', pg_test_function_source('ws_talk_find'), 'only its person reads it');
	pg_assert_contains("AND requested_by = '\" . (int) \$viewer['id'] . \"'", pg_test_function_source('ws_talk_open_requests'), 'only the person\'s own requests are stopped');
	pg_assert_contains('ws_talk_find($viewer, $key)', pg_test_function_source('pg_assistant_talk_sync'));
	pg_assert_contains('ws_talk_find($viewer, $key)', pg_test_function_source('pg_assistant_talk_stop'));
	pg_assert_false(strpos(pg_test_function_source('pg_assistant_talk_open'), 'ws_talk_open(') !== false, 'opening the column makes no talk');
}

function test_assistant_panel_place_built_on_the_server()
{
	pg_assert_same('view_orders.php', pg_assistant_panel_screen('/pinegrap/view_orders.php'));
	pg_assert_same('', pg_assistant_panel_screen('/pinegrap/x.php?a=<b>'), 'not a screen\'s file');

	$send = pg_test_function_source('pg_assistant_talk_send');
	pg_assert_contains("'place'        => pg_assistant_panel_place(\$request['place'] ?? ''),", $send, 'the place\'s origin is the server\'s');
	pg_assert_same('panel', pg_assistant_panel_place('panel:view_orders.php'), 'a text the browser sends is no place: the panel');
	pg_assert_same('dashboard', pg_assistant_panel_place('dashboard'), 'the dashboard\'s card names its own');
	pg_assert_same('workspace', pg_assistant_panel_place('workspace'), 'the Workspace\'s talk names its own');
	pg_assert_false(strpos($send, 'asked_place') !== false, 'no tag from the browser');

	// ws_send builds the tag from the parts, and keeps only what it knows.
	pg_assert_contains("'asked_place' => ws_channel_is_assistant_talk(\$channel) ? ws_talk_place_for(\$viewer, \$request) : '',", file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	$screens = array('view_orders.php' => 'Orders');
	pg_assert_same('panel:view_orders.php', ws_talk_place_tag('panel', 'view_orders.php', null, $screens));
	pg_assert_same('panel', ws_talk_place_tag('panel', 'evil.php', null, $screens), 'a screen the server does not know is left out');
	pg_assert_true(isset(ws_talk_place_screens()['view_orders.php']), 'the Orders list is a known screen');
	pg_assert_same('Orders', ws_talk_place_words(ws_talk_place_parse('panel:view_orders.php'), lang((string) ws_talk_place_screens()['view_orders.php']), '', ''), 'its place line reads Orders');
}

function test_assistant_panel_pick_and_assistants()
{
	$list = pg_assistant_panel_assistants(array(
		'claude' => array('key' => 'claude', 'avatar' => '/c.svg'),
		'mcp:3'  => array('key' => 'mcp:3', 'avatar' => '/m.svg'),
		'ai'     => array('key' => 'ai', 'avatar' => '/a.svg'),
	));

	pg_assert_same(array('ai', 'claude'), array_column($list, 'key'), 'Pinegrap AI and Claude only, in that order');
	pg_assert_same('claude', pg_assistant_panel_pick($list, 'claude'));
	pg_assert_same('ai', pg_assistant_panel_pick($list, 'mcp:3'), 'another tag is the first assistant');
	pg_assert_same('', pg_assistant_panel_pick(array(), 'ai'), 'nobody to ask');
}

function test_assistant_panel_talk_lines()
{
	$now = mktime(12, 0, 0, 12, 15, 2026);

	pg_assert_same('Today', ws_talk_day_label($now - 3600, $now));
	pg_assert_same('Yesterday', ws_talk_day_label($now - 86400, $now));
	pg_assert_same(ws_day_label('2026-12-01'), ws_talk_day_label(mktime(9, 0, 0, 12, 1, 2026), $now));

	$line = ws_talk_line(array('id' => 9, 'mine' => true, 'kind' => 'message', 'html' => '<p>Hi</p>', 'time' => '11:00', 'timestamp' => $now - 3600), 'Orders', $now);
	pg_assert_same(array('id' => 9, 'mine' => true, 'quiet' => false, 'html' => '<p>Hi</p>', 'time' => '11:00', 'day' => '2026-12-15', 'day_label' => 'Today', 'place' => 'Orders'), $line);
	pg_assert_true(ws_talk_line(array('id' => 10, 'kind' => 'system', 'html' => 'x', 'timestamp' => $now), '', $now)['quiet'], 'a refusal is a quiet line');
}

function test_assistant_panel_script()
{
	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/pg_assistant_talk.js', 'assets/js/pg_assistant_panel.js'), $bundles['assets/js/pg_assistant.min.js'] ?? null, 'one bundle, the talk first');

	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');
	$talk = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// A closed column asks nothing; an open one reads only while a request runs.
	pg_assert_contains("if (isOpen()) {\n            load();\n        }", $panel, 'printed open, it reads the talk');
	pg_assert_contains("if (live && running) {", $talk, 'polled only while a request runs');
	pg_assert_contains('talk.pause();', $panel, 'shut, it stops');

	// Focus: in the field on opening, back to the button on closing;
	// Escape only where the column lies over the page or covers it.
	pg_assert_contains('talk.focus();', $panel);
	pg_assert_contains('back.focus();', $panel);
	pg_assert_contains('window.matchMedia("(max-width: 1199.98px)")', $panel);
	pg_assert_contains('!covering || !covering.matches', $panel, 'never the docked column');

	// The talk is a log; a new answer is said once.
	pg_assert_contains('log.setAttribute("role", "log");', $talk);
	pg_assert_contains('say.setAttribute("aria-live", "polite");', $talk);
}
