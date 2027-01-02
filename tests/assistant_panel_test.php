<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's Assistant column (includes/fn/assistant_panel.php,
 * includes/panel/assistant.php, includes/workspace/assistant_talk_view.php,
 * assets/js/pg_assistant_talk.js and pg_assistant_panel.js): when it is
 * drawn, the open state the header prints and the stamp the answer's writer
 * reads, each api.php action's gate, the place a line or a file carries
 * built on the server, the talk's lines as the column draws them with the
 * folded runs, and the bell's line of an answer that came while it was
 * shut. Reading and writing the talk needs the database and is held in
 * source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_assistant_panel_shown_for_whom()
{
	$person = array('id' => 7, 'use_assistants' => 1);

	// Before the talk's schema step (no database here: ws_talk_ready() is
	// false) the column stays hidden, whatever the row says.
	pg_assert_false(ws_talk_ready(), 'no talk before the migration');
	pg_assert_false(pg_assistant_panel_shown(true, $person), 'before the talk\'s schema step');
	pg_assert_false(pg_assistant_panel_shown(false, $person), 'where the top bar draws no button');
	pg_assert_false(pg_assistant_panel_shown(true, null), 'nobody signed in');

	// The right is the one answer every place asks, and asked only once
	// the step has run.
	$shown = pg_test_function_source('pg_assistant_panel_shown');
	pg_assert_contains('$button && is_array($user) && ws_talk_ready() && ws_user_may_use_assistants($user);', $shown, 'the button, the schema step, then "May use assistants" off the row');
	pg_assert_contains('pg_assistant_panel_shown(true, $user)', pg_test_function_source('output_header'), 'asked before the button\'s own question');
	pg_assert_false(strpos(pg_test_function_source('output_header'), 'ws_user_may_use_assistants(') !== false, 'the header asks it only through the gate');
}

function test_assistant_panel_right_costs_no_query_on_a_screen()
{
	// The row validate_user() loaded carries use_assistants: the answer
	// comes off it. No database here, so a query would answer "everybody
	// may" (the column unknown); the row's 0 must win.
	$id = 990000007;
	pg_assert_false(ws_user_may_use_assistants(array('id' => $id, 'use_assistants' => 0)), 'switched off, read off the row');

	// Kept: the top bar's own question by the id (pg_assistant_panel_offered())
	// finds the answer and asks nothing.
	pg_assert_false(ws_user_may_use_assistants($id), 'the id alone gets the kept answer, not a query');
	pg_assert_contains('ws_user_may_use_assistants((int) $rights[\'id\'])', pg_test_function_source('pg_assistant_panel_offered'), 'the button asks by the id after the gate has kept the row\'s answer');

	// The header's user row carries it.
	pg_assert_contains("'use_assistants' => ((is_array(\$row) && array_key_exists('use_assistants', \$row)) ? (int) \$row['use_assistants'] : null)", pg_test_function_source('validate_user'), 'validate_user() reads it with the row');
}

function test_assistant_panel_open_stamp_for_the_answer_writer()
{
	$now = 1800000000;

	pg_assert_true(pg_assistant_panel_fresh($now, $now), 'just written');
	pg_assert_true(pg_assistant_panel_fresh($now - PG_ASSISTANT_PANEL_OPEN_TTL, $now), 'refreshed within the time');
	pg_assert_false(pg_assistant_panel_fresh($now - PG_ASSISTANT_PANEL_OPEN_TTL - 1, $now), 'not refreshed lately: shut');
	pg_assert_false(pg_assistant_panel_fresh(0, $now), 'never written: shut');
	pg_assert_false(pg_assistant_panel_fresh($now + 600, $now), 'a stamp from the future is not trusted');
	pg_assert_true(PG_ASSISTANT_PANEL_OPEN_TTL >= 20, 'longer than the slowest reading of a running request (10 s)');

	pg_assert_same('', pg_assistant_panel_store(0), 'nobody');
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/assistant_open_42', pg_assistant_panel_store(42), 'one file a person in data/temp: no table or column');

	// Written open and shut, read back with no query.
	if (is_dir(PG_FUNCTIONS_DIR . '/data/temp') && is_writable(PG_FUNCTIONS_DIR . '/data/temp')) {
		$id = 990000001;
		pg_assistant_panel_mark($id, true);
		pg_assert_true(pg_assistant_panel_open_for($id), 'marked open');
		pg_assistant_panel_mark($id, false);
		pg_assert_false(pg_assistant_panel_open_for($id), 'marked shut');
		pg_assert_false(is_file(pg_assistant_panel_store($id)), 'shut takes the stamp away');
	}

	// assistant_panel_state writes it beside the session; every reading of
	// an open column refreshes it.
	pg_assert_contains('pg_assistant_panel_mark((int) $user[\'id\'], !empty($request[\'open\']));', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/assistant.php'));
	foreach (array('pg_assistant_talk_open', 'pg_assistant_talk_send', 'pg_assistant_talk_attach', 'pg_assistant_talk_sync') as $function) {
		pg_assert_contains('pg_assistant_panel_mark((int) $viewer[\'id\'], true);', pg_test_function_source($function), $function . ' refreshes it');
	}
	pg_assert_contains("if (ws_talk_screen_place(pg_assistant_panel_place(\$request['place'] ?? ''))) {\n        pg_assistant_panel_mark(", pg_test_function_source('pg_assistant_talk_send'), 'the dashboard card\'s line does not: the card opens the column itself');
}

function test_assistant_panel_studio_tab_keeps_the_stamp()
{
	// The Page Design Studio's Assistant tab: 1 while it is in sight, 0 when
	// it leaves sight, nothing else touches the stamp.
	pg_assert_true(pg_assistant_panel_studio_says(array('assistant_open' => '1')), 'in sight: refreshed');
	pg_assert_true(pg_assistant_panel_studio_says(array('assistant_open' => 1)), 'a number as well');
	pg_assert_false(pg_assistant_panel_studio_says(array('assistant_open' => '0')), 'left sight: taken away');
	pg_assert_same(null, pg_assistant_panel_studio_says(array()), 'not said: untouched');
	pg_assert_same(null, pg_assistant_panel_studio_says(array('assistant_open' => 'yes')), 'anything else: untouched');
	pg_assert_same(null, pg_assistant_panel_studio_says(array('assistant_open' => array(1))), 'an array: untouched');
	pg_assert_same(null, pg_assistant_panel_studio_says(null), 'no request');

	// The same stamp and time as the column: a fresh one keeps the bell
	// and the push quiet for the talk's answer.
	if (is_dir(PG_FUNCTIONS_DIR . '/data/temp') && is_writable(PG_FUNCTIONS_DIR . '/data/temp')) {
		$id = 990000002;
		pg_assistant_panel_studio_keep($id, array('assistant_open' => '1'));
		pg_assert_true(pg_assistant_panel_open_for($id), 'the tab in sight counts as open');
		pg_assert_false(ws_talk_answer_rings($id, $id, pg_assistant_panel_open_for($id)), 'no bell line, no push');
		pg_assistant_panel_studio_keep($id, array());
		pg_assert_true(pg_assistant_panel_open_for($id), 'a call that says nothing leaves it');
		pg_assistant_panel_studio_keep($id, array('assistant_open' => '0'));
		pg_assert_false(pg_assistant_panel_open_for($id), 'the tab left sight: shut');
		pg_assert_true(ws_talk_answer_rings($id, $id, pg_assistant_panel_open_for($id)), 'the next answer rings again');
	}
	pg_assert_contains('pg_assistant_panel_mark((int) $user_id, $open);', pg_test_function_source('pg_assistant_panel_studio_keep'), 'one writer: the column\'s');

	// Every call of the tab goes through the stamp, after the gate.
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	$panel = pg_test_function_source('pg_design_ai_panel');
	$gate = strpos($panel, 'if (!pg_design_ai_user_may($user)) {');
	$keep = strpos($panel, 'pg_assistant_panel_studio_keep((int) $user[\'id\'], $request);');
	pg_assert_true(($gate !== false) && ($keep !== false) && ($keep > $gate), 'kept after the designer\'s gate');
	pg_assert_contains("case 'ai_tab_open':", $panel, 'the tab coming into or leaving sight has its call');
	pg_assert_contains("'ai_tab_open'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php'), 'routed');

	// The script says it with every call while the tab is in sight, and
	// once when the tab leaves sight.
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	pg_assert_contains('extra.assistant_open = 1;', $js, 'every call while in sight');
	pg_assert_contains("post('ai_tab_open', { assistant_open: 0 })", $js, 'leaving sight takes the stamp away');
	pg_assert_contains("if (!wasOpen) {\n                post('ai_tab_open').catch(", $js, 'coming into sight with the tab read already writes it at once');
}

function test_assistant_panel_answer_rings_the_bell_only_while_shut()
{
	pg_assert_true(ws_talk_answer_rings(5, 5, false), 'shut: the bell\'s line');
	pg_assert_false(ws_talk_answer_rings(5, 5, true), 'open: no inbox line, bell or push');
	pg_assert_false(ws_talk_answer_rings(6, 5, false), 'only the talk\'s own person');
	pg_assert_false(ws_talk_answer_rings(0, 0, false), 'nobody asked');

	// Raised once: one unread line for the talk, as ws_notify() keeps one.
	$notice = pg_test_function_source('ws_talk_answer_notice');
	pg_assert_contains("ws_notify((int) \$asker_id, 'agent_answer', array('channel_id' => (int) \$channel['id'], 'message_id' => 0, 'actor_id' => 0));", $notice);
	pg_assert_contains('pg_assistant_panel_open_for($asker_id)', $notice, 'read from the stamp, never the session');
	pg_assert_contains("ws_talk_answer_notice((int) (\$row['requested_by'] ?? 0), \$channel);", pg_test_function_source('ws_talk_answer_send'), 'every answer written into a talk');

	// Its words: who answered, the place "Assistant", the column opened.
	$place = ws_inbox_place(array('kind' => 'assistant', 'name' => ''), null);
	pg_assert_same('Assistant', $place['name']);
	pg_assert_same(array('title' => 'Pinegrap AI answered you', 'place' => 'Assistant'), ws_bell_title('agent_answer', 'Pinegrap AI', $place));

	$line = ws_talk_inbox_describe(array('id' => 3, 'kind' => 'assistant', 'assistant' => 'claude'), 'Assistant', '/pinegrap/');
	pg_assert_same('Claude answered you in Assistant', $line['title']);
	pg_assert_same('', $line['body'], 'no word of the answer');
	pg_assert_same('/pinegrap/welcome.php#assistant', $line['url'], 'opens the column');
	pg_assert_same('Claude', $line['who']);
	pg_assert_contains('ws_talk_inbox_describe($channel, $channel_name, $base)', pg_test_function_source('ws_inbox_describe'));

	// Reading the talk in the column reads the line.
	pg_assert_contains('ws_channel_mark_read((int) $talk[\'id\'], (int) $viewer[\'id\'], $newest);', pg_test_function_source('pg_assistant_talk_open'));
	pg_assert_contains('window.location.hash !== "#assistant"', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js'));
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
	pg_assert_false(strpos($open, 'Open in Workspace') !== false, 'no way out to a talk of the Workspace\'s own');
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
		'assistant_talk_attach' => array('pg_panel_assistant_talk_attach', true),
		'assistant_talk_sync'   => array('pg_panel_assistant_talk_sync', false),
		'assistant_talk_stop'   => array('pg_panel_assistant_talk_stop', true),
		'assistant_talk_short'  => array('pg_panel_assistant_talk_short', true),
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

	foreach (array('pg_panel_assistant_panel_state', 'pg_panel_assistant_talk_open', 'pg_panel_assistant_talk_send', 'pg_panel_assistant_talk_attach', 'pg_panel_assistant_talk_sync', 'pg_panel_assistant_talk_stop', 'pg_panel_assistant_talk_short') as $handler) {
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
	pg_assert_contains("'asked_place' => ws_channel_is_assistant_talk(\$channel) ? ws_talk_place_for(\$viewer, \$request) : '',", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	$screens = array('view_orders.php' => 'Orders');
	pg_assert_same('panel:view_orders.php', ws_talk_place_tag('panel', 'view_orders.php', null, $screens));
	pg_assert_same('panel', ws_talk_place_tag('panel', 'evil.php', null, $screens), 'a screen the server does not know is left out');
	pg_assert_true(isset(ws_talk_place_screens()['view_orders.php']), 'the Orders list is a known screen');
	pg_assert_same('Orders', ws_talk_place_words(ws_talk_place_parse('panel:view_orders.php'), lang((string) ws_talk_place_screens()['view_orders.php']), '', ''), 'its place line reads Orders');

	// "+": the file goes as the Workspace sends one, with the place built
	// the same way.
	$attach = pg_test_function_source('pg_assistant_talk_attach');
	pg_assert_contains("ws_handle_action(\$way['action'], array(", $attach, 'the Workspace\'s upload or its copy of a file of the file manager');
	pg_assert_contains("\$place = pg_assistant_panel_place(\$request['place'] ?? '');", $attach, 'the Workspace\'s talk names its own place for a file too');
	pg_assert_contains("'place'        => \$place,", $attach);
	pg_assert_false(strpos($attach, 'asked_place') !== false, 'no tag from the browser');
	pg_assert_same(3, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), "'asked_place' => ws_channel_is_assistant_talk(\$channel) ? ws_talk_place_for(\$viewer, \$request) : '',"), 'a line, a file of this device and a file of the file manager');
}

function test_assistant_panel_attach_from_the_file_manager()
{
	// No id: the upload's form part, as before.
	pg_assert_same(array('action' => 'ws_attach', 'file_id' => 0, 'error' => ''), pg_assistant_talk_attach_way(array()));
	pg_assert_same('ws_attach', pg_assistant_talk_attach_way(array('file_id' => ''))['action'], 'an empty id is no id');

	// An id the picker gave: the copy, by the paperclip's own path.
	pg_assert_same(array('action' => 'ws_library_attach', 'file_id' => 42, 'error' => ''), pg_assistant_talk_attach_way(array('file_id' => '42')));
	pg_assert_same(7, pg_assistant_talk_attach_way(array('file_id' => 7))['file_id'], 'a number as JSON sends it');

	// Refused before anything is opened: an id that is no positive whole number.
	foreach (array('-3', '4.5', '1e3', ' 9', '9 ', 'abc', '0x10', '99999999999', array(5), true, 2.0) as $asked) {
		$way = pg_assistant_talk_attach_way(array('file_id' => $asked));
		pg_assert_same('', $way['action'], 'refused: ' . var_export($asked, true));
		pg_assert_same('Sorry, we could not find the file.', $way['error'], 'the file manager\'s own sentence: ' . var_export($asked, true));
	}

	// The refusal is answered before the talk is opened or made.
	$attach = pg_test_function_source('pg_assistant_talk_attach');
	pg_assert_true(strpos($attach, "\$way['error']") < strpos($attach, 'ws_talk_open('), 'refused before the talk is made');

	// The copy goes through ws_library_send(): the picker's file checked
	// again for this person, the same refusals and ceiling.
	$library = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = substr($library, strpos($library, "case 'ws_library_attach':"), 2000);
	pg_assert_contains("ws_library_send(\$viewer, \$channel, (int) (\$request['file_id'] ?? 0)", $case);
	pg_assert_contains("'asked_place' => ws_channel_is_assistant_talk(\$channel) ? ws_talk_place_for(\$viewer, \$request) : '',", $case, 'its line carries where it was sent from');

	// "+" offers the file manager only where the picker's channel kind is
	// open to the person (no Workspace here: closed).
	pg_assert_false(pg_assistant_panel_library(array('id' => 7, 'role' => 3)), 'the Workspace off: the upload alone');
	pg_assert_contains("pg_picker_kind_open('channel_file', \$user)", pg_test_function_source('pg_assistant_panel_library'));
	pg_assert_contains("\$data['library'] = pg_assistant_panel_library(\$user);", pg_test_function_source('pg_assistant_talk_open'));

	$words = pg_assistant_panel_words();
	pg_assert_same('From this device', $words['from_device']);
	pg_assert_same('From the file manager', $words['from_manager']);

	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	pg_assert_contains('var library = !!data.library && !!(window.pgPicker && window.pgPicker.open);', $talk, 'where the screen printed the picker');
	pg_assert_contains('window.pgPicker.open({kind: "channel_file", title: words.from_manager})', $talk);
	pg_assert_contains('request.file_id = file.library;', $talk);
	pg_assert_contains('(file && !file.library) ? function (asked) { return sendFile(asked, file); } : send;', $talk, 'a copy goes by its id, not as a form part');
}

function test_assistant_panel_ring_and_picker_list()
{
	// The ring's hole is see-through: no ground laid over a pie.
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend_assistant_context.src.css');
	$after = substr($css, strpos($css, '.pg-assistant-ring::after {'), 600);
	pg_assert_contains('mask: radial-gradient(farthest-side, transparent', $after);
	pg_assert_false(strpos($after, 'var(--pg-field-bg)') !== false, 'no hole painted over the fill');

	// The picker's list shares the popover's floating surface, blur included.
	pg_assert_contains(".pg-assistant-pop,\n.pg-assistant-commands,\n.pg-assistant-pick-list {", $css);
	$backend = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$list = substr($backend, strpos($backend, '.pg-assistant-pick-list {'), 300);
	pg_assert_false(strpos(substr($list, 0, strpos($list, '}')), 'surface-float') !== false, 'no second rule of the surface');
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
	pg_assert_same(array('id' => 9, 'mine' => true, 'quiet' => false, 'html' => '<p>Hi</p>', 'time' => '11:00', 'day' => '2026-12-15', 'day_label' => 'Today', 'place' => 'Orders', 'origin' => '', 'file' => null,
		'parent' => null, 'reactions' => array(), 'can_react' => false, 'can_edit' => false, 'raw' => '', 'edited' => false, 'edited_time' => '', 'file_gone' => ''), $line);
	pg_assert_same('studio', ws_talk_line(array('id' => 11, 'html' => 'x', 'timestamp' => $now), 'Studio · Home page', $now, 'studio')['origin'], 'where it was asked, for the fold');
	pg_assert_contains("ws_talk_place_parse(\$tag)", pg_test_function_source('ws_talk_view_lines'));
	pg_assert_true(ws_talk_line(array('id' => 10, 'kind' => 'system', 'html' => 'x', 'timestamp' => $now), '', $now)['quiet'], 'a refusal is a quiet line');

	// A file the line carries is named with its address; a line with a
	// file and no words is kept.
	$file = ws_talk_line(array('id' => 12, 'mine' => true, 'html' => '', 'timestamp' => $now, 'file' => array('id' => 3, 'name' => 'report.pdf', 'url' => '/files/report.pdf', 'thumb' => '')), 'Workspace', $now);
	pg_assert_same(array('name' => 'report.pdf', 'url' => '/files/report.pdf'), $file['file']);
	pg_assert_contains("&& empty(\$payload['file']['name'])", pg_test_function_source('ws_talk_view_lines'), 'a file alone is a line');
	pg_assert_contains('if (item.file && item.file.name) {', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'));
}

function test_assistant_panel_script()
{
	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/workspace_send_key.js', 'assets/js/pg_assistant_ask.js', 'assets/js/pg_assistant_context.js', 'assets/js/pg_assistant_plans.js', 'assets/js/pg_assistant_memory.js', 'assets/js/pg_assistant_feedback.js', 'assets/js/pg_assistant_permission.js', 'assets/js/pg_assistant_setup.js', 'assets/js/pg_assistant_conversations.js', 'assets/js/pg_assistant_pieces.js', 'assets/js/pg_assistant_talk.js', 'assets/js/pg_assistant_chain.js', 'assets/js/pg_assistant_cards.js', 'assets/js/pg_assistant_watch.js', 'assets/js/pg_assistant_watch_switch.js', 'assets/js/pg_assistant_fill.js', 'assets/js/pg_assistant_panel.js'), $bundles['assets/js/pg_assistant.min.js'] ?? null, 'one bundle: the Context, the background pieces, the talk, its cards, the screen\'s text and fields, then the column');

	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// A closed column asks nothing; an open one reads only while a request runs.
	pg_assert_contains("if (isOpen()) {\n            load();\n        }", $panel, 'printed open, it reads the talk');
	pg_assert_contains("if (live && running) {", $talk, 'polled only while a request runs');
	pg_assert_contains('talk.pause();', $panel, 'shut, it stops');

	// Focus: in the field on opening, back to the button on closing;
	// Escape only where the column lies over the page or covers it.
	pg_assert_contains('talk.focus();', $panel);
	pg_assert_contains('back.focus();', $panel);
	pg_assert_contains('window.matchMedia("(max-width: 1199.98px)")', $panel);
	pg_assert_contains('|| !over()) {', $panel, 'never the docked column');

	// The talk is a log; a new answer is said once.
	pg_assert_contains('log.setAttribute("role", "log");', $talk);
	pg_assert_contains('say.setAttribute("aria-live", "polite");', $talk);
}

function test_assistant_panel_folds_lines_asked_elsewhere()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');

	pg_assert_contains('here: "panel"', $panel, 'the panel is the column\'s own place');
	pg_assert_contains('button.setAttribute("aria-expanded"', $talk, 'the fold says whether it is open');
	pg_assert_contains('" · " + ((n === 1) ? words.fold_one : String(words.fold || "").replace("{n}", n))', $talk, '"Studio · Home page · 6 lines"');

	$words = pg_assistant_panel_words();
	pg_assert_same('1 line', $words['fold_one']);
	pg_assert_same('{n} lines', $words['fold']);
	pg_assert_same('Add a file', $words['add_file']);

	// "+" sends the file as a form part with the next line.
	pg_assert_contains('form.append("file", file, file.name);', $talk);
	pg_assert_contains('action: file ? "assistant_talk_attach" : "assistant_talk_send"', $talk);

	$node = function_exists('exec') ? 0 : 1;
	$version = array();

	if ($node === 0) {
		@exec('node --version 2>&1', $version, $node);
	}

	$file = ($node === 0) ? @tempnam(sys_get_temp_dir(), 'pgasstalk') : false;

	if ($file === false) {
		return;
	}

	$line = function ($id, $origin, $place, $day = '2026-12-15') {
		return array('id' => $id, 'origin' => $origin, 'place' => $place, 'day' => $day, 'day_label' => $day);
	};
	$lines = array(
		$line(1, 'studio', 'Studio · Home page'),
		$line(2, 'studio', 'Studio · Home page'),
		$line(3, '', ''),
		$line(4, 'studio', 'Studio · About'),
		$line(5, 'panel', 'Orders'),
		$line(6, 'panel', 'Orders'),
		$line(7, 'workspace', 'Workspace'),
		$line(8, 'workspace', 'Workspace', '2026-12-16'),
		$line(9, '', '', '2026-12-16'),
		$line(10, 'dashboard', 'Dashboard', '2026-12-17'),
		$line(11, 'dashboard', 'Dashboard', '2026-12-17'),
	);

	file_put_contents($file, 'var window = {};' . "\n" . $talk . "\n"
		. 'var rows = window.pgAssistantTalk.rows(' . json_encode($lines) . ', "panel");' . "\n"
		. 'console.log(JSON.stringify(rows.map(function (r) { return r.fold ? ["fold", r.place, r.lines.map(function (l) { return l.id; })] : ["line", r.id]; })));' . "\n"
		. 'console.log(JSON.stringify(window.pgAssistantTalk.rows(' . json_encode($lines) . ', "").length));');
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(
		array('fold', 'Studio · Home page', array(1, 2, 3)),
		array('fold', 'Studio · About', array(4)),
		array('line', 5),
		array('line', 6),
		array('line', 7),
		array('line', 8),
		array('line', 9),
		array('line', 10),
		array('line', 11),
	), json_decode($out[0] ?? '', true), 'a run of one place is one row, a line with no place stays with its run, the panel\'s own lines, the Workspace\'s and the dashboard card\'s stand, a new day starts a new row');
	pg_assert_same(11, json_decode($out[1] ?? '', true), 'a holder with no place of its own folds nothing');
}

function test_assistant_panel_talk_line_reply_and_reactions()
{
	$now = mktime(12, 0, 0, 12, 15, 2026);
	$quote = ws_talk_line_quote(array('id' => 4, 'deleted_at' => 0), 'Claude', 'The answer it replies to');
	$line = ws_talk_line(array('id' => 5, 'mine' => true, 'html' => 'x', 'timestamp' => $now, 'can_react' => true,
		'reactions' => array(array('emoji' => '👍', 'count' => 1, 'mine' => true, 'who' => array('Ayşe')))), '', $now, '', $quote);

	pg_assert_same(array('id' => 4, 'name' => 'Claude', 'text' => 'The answer it replies to', 'deleted' => false), $line['parent'], 'a reply carries the line it answers');
	pg_assert_same('👍', $line['reactions'][0]['emoji'], 'its reactions, as a channel\'s');
	pg_assert_true($line['can_react']);
	pg_assert_same(array('id' => 4, 'name' => '', 'text' => '', 'deleted' => true), ws_talk_line_quote(array('id' => 4, 'deleted_at' => 99), 'Claude', 'gone'), 'a deleted one keeps no words');

	$view = pg_test_function_source('ws_talk_view_lines');
	pg_assert_contains('ws_talk_line_quotes($viewer, $rows', $view, 'the answered lines are read once for the page');
	$send = pg_test_function_source('pg_assistant_talk_send');
	pg_assert_contains("'parent_id'", $send, 'a reply is sent with the line it answers');
	pg_assert_contains("'parent_id'", pg_test_function_source('pg_assistant_talk_attach'));
	pg_assert_contains("'reactions'", pg_test_function_source('pg_assistant_talk_open'), 'the quick reactions for the bar and the menu');
}

function test_assistant_panel_send_keeps_words_typed_meanwhile()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// The field stays open while a line or a command is out: what was
	// typed after it is kept when the answer empties the field.
	pg_assert_same(1, substr_count($talk, 'field.value = "";'), 'emptied in one place only, whatever it holds');
	pg_assert_contains('function clearSent(text) {', $talk, 'one helper empties it');
	pg_assert_contains('if (field.value.trim() === text) {', $talk, 'only while it still holds the sent words');
	pg_assert_same(4, substr_count($talk, 'clearSent(text);'), 'after a line, a command, /history and /delete');
}

function test_assistant_panel_try_again_takes_up_go_on()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// A failed "Go on" tried again takes up the same answer, never a new
	// line "Go on" carrying the file and reply waiting in the box.
	pg_assert_same(2, substr_count($talk, 'failedContinues = continues || 0;'), 'kept on both failures of a send');
	pg_assert_contains('ask(text, takenUp);', $talk, 'Try again sends it as it was');
}

function test_assistant_panel_copy_a_file_line()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// A line that carries only a file copies its name, as Reply quotes it,
	// never an empty text over what the clipboard held.
	pg_assert_contains('var text = plainText(item) || ((item.file && item.file.name) ? item.file.name : "");', $talk, 'the file\'s name');
}

function test_assistant_panel_picker_keeps_the_draft()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// Picking the other assistant draws its talk afresh in the same holder:
	// the words written and the file waiting go with the box, the reply
	// (a line of the talk left) does not.
	pg_assert_contains('drafts[opts.id || ""] = {text: field.value, staged: staged, guide: guiding};', $talk, 'kept before the other talk is drawn');
	pg_assert_contains('opts.onPick || function () {}', $talk, 'the holder\'s own pick still runs');
	pg_assert_contains('cards.picker(data.assistants || [assistant], assistant, words, picture, picked)', $talk, 'the picker calls through it');
	pg_assert_contains('var draft = drafts[opts.id || ""];', $talk, 'taken back by the new box');

	// The dashboard card's question has the column read its talk again: what
	// stood in the column's own box goes with it the same way.
	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');
	pg_assert_contains('keepBox: keepBox,', $talk, 'the talk lets its holder keep the box');
	pg_assert_true(preg_match('/open: function \(from, fresh, key\) \{.*?talk\.pause\(\);\s+talk\.keepBox\(\);.*?talk = null;/s', $panel) === 1, 'kept before the talk is read again');
}

function test_assistant_panel_phone_keeps_the_focus()
{
	$panel = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js');

	// Below 768 px the column covers the screen: the top bar, the menu and
	// the screen behind it are inert while it is open, so Tab stays in the
	// column instead of walking through buttons nobody sees. Only what the
	// column made inert is given back.
	pg_assert_contains('window.matchMedia("(max-width: 767.98px)")', $panel, 'the covering width');
	pg_assert_contains('.software-navbar, .software-sidebar, .software-content', $panel, 'what lies behind');
	pg_assert_contains('node.setAttribute("data-pg-assistant-inert", "");', $panel, 'marked as the column\'s own');
	pg_assert_contains('shield();', $panel, 'kept up on open, shut and a width change');
}

function test_assistant_panel_about_line_shown_whole()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend_assistant_context.src.css');

	// What leaves the screen is read before it goes: the list's line wraps
	// in the about line instead of ending in an ellipsis, and the field
	// leaves room for it under the message ceiling.
	pg_assert_contains('name.title = name.textContent;', $talk, 'the whole line on hover');
	pg_assert_true((bool) preg_match('/\.pg-assistant-about-name\s*\{[^}]*white-space:\s*normal;/', $css), 'the line wraps');
	pg_assert_contains('field.maxLength = Math.max(1, (data.max || 4000) - (line ? line.length + 3 : 0));', $talk, 'room for the list\'s line');
}

function test_assistant_panel_about_strip_takes_its_own_height()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$words = pg_assistant_panel_words();

	// The strip is a flex item above the scroller; it ends with room and an
	// edge of its own, so the scrolled talk never runs flush under its last
	// line and reads as lying beneath it.
	pg_assert_true((bool) preg_match('/\.pg-assistant-about\s*\{[^}]*padding:\s*9px 10px 8px 16px;[^}]*box-shadow:\s*inset 0 -1px 0 var\(--pg-border-color\);/', $css), 'its own bottom room and edge');
	pg_assert_true((bool) preg_match('/\.pg-assistant-about\s*\{[^}]*align-items:\s*flex-start;/', $css), 'tag and close on the first line');
	// A long line is clamped to three lines with More / Less, so the talk
	// keeps its room.
	pg_assert_true((bool) preg_match('/\.pg-assistant-about-name\.is-clamped\s*\{[^}]*-webkit-line-clamp:\s*3;/', $css), 'clamped to three lines');
	pg_assert_contains('more.setAttribute("aria-expanded", aboutWhole ? "true" : "false");', $talk, 'the toggle says its state');
	pg_assert_contains('name.scrollHeight > name.clientHeight + 1', $talk, 'the toggle only when the line overflows');
	pg_assert_same('More', $words['about_more'], 'More');
	pg_assert_same('Less', $words['about_less'], 'Less');
}

function test_assistant_panel_answer_said_as_text()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// A screen reader hears a new answer as its words, never its markup's
	// entities ("&amp;", "&#039;").
	pg_assert_contains('say.textContent = plainText(fresh[fresh.length - 1]).replace(/\s+/g, " ");', $talk, 'the answer\'s words');
	pg_assert_false(strpos($talk, '.html.replace(/<[^>]*>/g, " ")') !== false, 'the markup stripped by hand');
}

function test_assistant_panel_line_bar_never_covers_or_pins()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	// With a pointer the bar sits in a room above the line as tall as the
	// bar, so it covers no words of its line or of the line above.
	pg_assert_true((bool) preg_match('/\.pg-assistant-tools\s*\{\s*position:\s*absolute;\s*top:\s*0;/', $css), 'the bar at the top of its own line box');
	pg_assert_true((bool) preg_match('/@media \(hover: hover\)\s*\{\s*\.pg-assistant-talk\s*\{[^}]*\}\s*\.pg-assistant-line,\s*\.pg-assistant-line-me\s*\{\s*margin-top:\s*0;\s*padding-top:\s*var\(--pg-assistant-gap\);/', $css), 'the room above every line');
	pg_assert_true((bool) preg_match('/@media \(hover: hover\)\s*\{\s*\.pg-assistant-talk\s*\{\s*--pg-assistant-gap:\s*calc\(var\(--pg-icon-button-size-sm\) \+ 8px\);/', $css), 'as tall as the bar');
	// A click never pins it: the line shows it on hover and on keyboard
	// focus only, never on a mouse focus.
	pg_assert_false(strpos($css, '.pg-assistant-line:focus-within > .pg-assistant-tools') !== false, 'no :focus-within');
	pg_assert_contains(".pg-assistant-line:focus-visible > .pg-assistant-tools,\n.pg-assistant-tools:has(:focus-visible),", $css, 'keyboard focus shows it');
	pg_assert_contains('if (!noHover || !noHover.matches || event.target.closest("a, button, input, textarea, select")) {', $talk, 'a tap pins it only without hover');
	pg_assert_contains('var noHover = window.matchMedia ? window.matchMedia("(hover: none)") : null;', $talk);
	// A tap outside, on empty space too, closes a tapped line's bar.
	pg_assert_contains("if (other !== line) {\n                    other.classList.remove(\"is-active\");", $talk, 'a tap elsewhere');
	// Escape hides it and keeps the focus on the line, and is not passed
	// on to the column's own Escape.
	pg_assert_contains('wrap.classList.add("is-hushed");', $talk, 'Escape hides it');
	pg_assert_contains("event.preventDefault();\n                wrap.classList.remove(\"is-active\");", $talk, 'the column stays open');
	pg_assert_contains(".pg-assistant-line.is-hushed > .pg-assistant-tools {\n  display: none;", $css, 'hushed');
}

/**
 * The room above whatever comes first in the assistant's turn is the log's
 * own, the same as above a line: a part put into the log needs no margin of
 * its own, and the running work list never stands glued under the person's
 * message.
 */
function test_assistant_panel_log_gives_the_room_between_its_parts()
{
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_true((bool) preg_match('/\n\.pg-assistant-talk\s*\{\s*--pg-assistant-gap:\s*10px;/', $css), 'one value for the talk');
	pg_assert_true((bool) preg_match('/\n\.pg-assistant-line\s*\{[^}]*margin-top:\s*var\(--pg-assistant-gap\);/', $css), 'above a line');
	pg_assert_true((bool) preg_match('/\n\.pg-assistant-log > :not\(([^)]*)\)\s*\{\s*margin-top:\s*var\(--pg-assistant-gap\);/', $css, $found), 'above every other part of the log');

	// Left out are the lines, which carry the room themselves, and the
	// headings; never a part of the assistant's turn.
	$left_out = array_map('trim', explode(',', $found[1] ?? ''));

	foreach (array('steps', 'wait', 'card', 'failed') as $part) {
		pg_assert_false(in_array('.pg-assistant-' . $part, $left_out, true), $part . ' has the room');
	}
	foreach (array('line', 'day', 'place', 'folded', 'earlier', 'empty', 'quiet') as $part) {
		pg_assert_true(in_array('.pg-assistant-' . $part, $left_out, true), $part . ' keeps its own');
	}

	// The running list and "Working…" are put straight into the log.
	pg_assert_contains('log.appendChild(steps);', $talk);
	pg_assert_contains('log.appendChild(wait);', $talk);
	// "Working…" under the list is the same turn; a quiet line that answers
	// the person's message has the room, and an answer with no words starts
	// with its first part.
	pg_assert_true((bool) preg_match('/\.pg-assistant-log > \.pg-assistant-steps \+ \.pg-assistant-wait\s*\{\s*margin-top:\s*10px;/', $css), 'one turn');
	pg_assert_contains(".pg-assistant-line-me + .pg-assistant-quiet {\n  margin-top: var(--pg-assistant-gap);", $css);
	pg_assert_contains(".pg-assistant-answer > :first-child {\n  margin-top: 0;", $css);
}

// The line under the box: idle, at work, and while the day's allowance holds
// the question, when nothing works. The Studio's tab says the same.
function test_assistant_panel_box_says_that_the_question_waits()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$studio = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	pg_assert_same('Your question waits. What you write is taken into it.', pg_assistant_panel_words()['hint_waiting'] ?? '');
	pg_assert_contains("'hint_waiting'   => lang('Your question waits. What you write is taken into it.')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_ai.php'));
	pg_assert_contains("el.hint.textContent = t((runs && runs.waits) ? 'hint_waiting' : 'hint_working');", $studio);

	// Outside the branch that runs only when Stop comes or goes: a question
	// that begins to run keeps Stop and changes its words.
	pg_assert_same(1, preg_match('/hintMark\.hidden = joins;\s+\}\s+hintText\.textContent = boxHint\(joins, held \|\| waitsFor, words\);/', $talk));
	pg_assert_same(1, preg_match('/^    function boxHint\(.*?^    \}$/ms', $talk, $found));

	$out = array();
	$status = 1;
	@exec('node -e ' . escapeshellarg($found[0] . ' var w = {hint: "idle", hint_working: "works", hint_waiting: "waits"}; console.log([boxHint(false, "", w), boxHint(true, "", w), boxHint(true, "Waiting: until 00:00", w), boxHint(false, "Waiting: until 00:00", w)].join());') . ' 2>&1', $out, $status);

	if ($status !== 127) {
		pg_assert_same('idle,works,waits,idle', implode('', $out));
	}
}

function test_assistant_panel_newest_line_stays_over_a_taller_box()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	// The field shows what is written in it, up to its greatest height.
	pg_assert_same(1, preg_match('/\.pg-assistant-box \.pg-assistant-field \{[^}]*\}/', $css, $rule));
	pg_assert_contains('field-sizing: content;', $rule[0], 'the field grows with its words');

	// A waiting file, a reply or the line "Watching this screen" takes room
	// from the talk: read at its newest line it stays there.
	pg_assert_same(1, preg_match('/    function holdFoot\(.*?\n    \}\n/s', $talk, $found), 'the talk watches its own height');
	pg_assert_contains('holdFoot(talkBox, function () {', $talk);

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$script = 'var tell, window = {ResizeObserver: function (told) { tell = told; this.observe = function () {}; }};'
		. $found[0]
		. 'var end = true, box = {scrollTop: 10, scrollHeight: 90, clientHeight: 40}; var settled = holdFoot(box, function () { return end; });'
		. 'tell(); var out = [box.scrollTop, settled()]; box.clientHeight = 30; out.push(settled()); tell(); end = false; box.scrollTop = 20; tell(); out.push(box.scrollTop);'
		. 'end = true; box.clientHeight = 0; tell(); out.push(box.scrollTop); window = {}; out.push(holdFoot(box, null)()); console.log(out.join());';
	$out = array();
	@exec('node -e ' . escapeshellarg($script) . ' 2>&1', $out);

	pg_assert_same('90,true,false,20,20,true', implode("\n", $out), 'at its end it stays there, read further up or hidden it is left alone');
}

function test_assistant_question_choices_stay_inside_the_card()
{
	$css = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	// A column of its own width is as wide as the longest word of a choice:
	// the rows then run out of the card at its right edge.
	pg_assert_same(1, preg_match('/\n\.ws-poll-options \{[^}]*\}/', $css, $rule));
	pg_assert_contains('grid-template-columns: minmax(0, 1fr);', $rule[0], 'a long word breaks inside its row');
}

function test_assistant_panel_box_stays_open_while_it_works()
{
	$words = pg_assistant_panel_words();
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	pg_assert_same('The assistant is working. What you write is taken into the work.', $words['hint_working']);
	pg_assert_same('Waiting for the next step', $words['added_waiting']);
	pg_assert_same('Taken into the work', $words['added_taken']);
	pg_assert_contains('var joins = busy();', $talk, 'every assistant takes a line into its work, Claude too');
	pg_assert_contains('halt.hidden = !joins;', $talk, 'Stop beside Send');
	pg_assert_false(strpos($talk, 'assistant.key !== "claude"'), 'Send is Stop in no talk');
	pg_assert_contains('takeMarks(got.added);', $talk, 'the marks are read again with the talk');
	pg_assert_contains('if (began === asks) {', $talk, 'a reading older than the last line does not end its wait');
}

function test_assistant_panel_show_earlier_keeps_the_focus()
{
	$talk = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js');

	// The button is drawn again with the lines: a person at the keyboard
	// goes on from it, and from the line under it once there is no more.
	pg_assert_same(1, preg_match('/        function draw\(keepPlace\) \{.*?\n        \}\n/s', $talk, $found));
	pg_assert_same(1, preg_match('/var onEarlier = .*?log\.contains\(document\.activeElement\)/', $found[0]), 'asked before the talk is emptied');
	pg_assert_true(strpos($found[0], 'var onEarlier') < strpos($found[0], 'log.textContent = "";'));
	pg_assert_same(1, preg_match('/if \(onEarlier\) \{\s+var next = .*?next\.focus\(\{preventScroll: true\}\);/s', $found[0]), 'the focus is put back');
}

function test_assistant_card_refused_press_stays_in_sight()
{
	$cards = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	// A card, the leave card and "Apply all" say it the same way.
	pg_assert_same(3, preg_match_all('/refused\(trouble, message \|\| words\.failed, (?:buttons|\[\]), way\.pressed\);/', $cards));
	pg_assert_same(1, preg_match('/    function refused\(.*?\n    \}\n/s', $cards, $found));

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$script = 'var out = [], lost = true; function focusLost() { return lost; }'
		. 'function node(name) { return {hidden: true, isConnected: true, scrollIntoView: function (how) { out.push(name + ":" + how.block); }, focus: function () { out.push(name + ":focus"); }}; }'
		. $found[0]
		. 'var said = node("said"), yes = node("yes"); refused(said, "No.", [yes], yes); out.push(said.textContent, said.hidden);'
		. 'lost = false; refused(said, "No.", [], yes); lost = true; yes.isConnected = false; refused(said, "No.", [], yes); refused(said, "No.", [], null);'
		. 'console.log(out.join());';
	$out = array();
	@exec('node -e ' . escapeshellarg($script) . ' 2>&1', $out);

	pg_assert_same('said:nearest,yes:nearest,yes:focus,No.,false,said:nearest,said:nearest,said:nearest', implode("\n", $out), 'the sentence and the buttons are shown, a focus that went on is left');
}

function test_assistant_context_row_keeps_the_focus()
{
	$context = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_context.js');

	// "New conversation" under the Context row writes the row again.
	pg_assert_same(1, preg_match('/        function draw\(\) \{.*?\n        \}\n/s', $context, $draw));
	pg_assert_true(strpos($draw[0], 'var back = focusKept();') < strpos($draw[0], 'textContent = "";'), 'asked before the row is emptied');
	pg_assert_same(1, preg_match('/back\(\);\n        \}\n$/', $draw[0]), 'put back once it is written');
	pg_assert_same(1, preg_match('/        function focusKept\(.*?\n        \}\n/s', $context, $found));

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$script = 'var out = [], document = {}; function node(name) { return {focus: function () { out.push(name); }}; }'
		. 'function box(name) { var b = node(name); b.hidden = false; b.all = [node(name + "0"), node(name + "1")]; b.contains = function (one) { return b.all.indexOf(one) >= 0; }; b.querySelectorAll = function () { return b.all; }; return b; }'
		. 'var kinds = box("kinds"), pop = box("pop"), ring = node("ring"), rowButton = node("row");' . $found[0]
		. 'function run(at, then) { document.activeElement = at; var back = focusKept(); then(); back(); }'
		. 'run(kinds.all[1], function () { kinds.all = [node("new0"), node("new1")]; });'
		. 'run(kinds.all[1], function () { kinds.all = [node("one")]; }); run(pop.all[0], function () { pop.hidden = true; }); run(node("field"), function () {});'
		. 'console.log(out.join());';
	$out = array();
	@exec('node -e ' . escapeshellarg($script) . ' 2>&1', $out);

	pg_assert_same('new1,row,ring', implode("\n", $out), 'the same button, the one that opens, and a focus elsewhere is left');
}
