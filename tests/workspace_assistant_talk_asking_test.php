<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for asking in a person's talk with an assistant
 * (includes/workspace/assistant_talk_ask.php): a line asks the talk's own
 * assistant and nobody else, the refusals said under it, the answer written
 * as the talk's next line through its person, the place a line carries
 * built by the server alone, and the words a place shows to a viewer who
 * may no longer open its record. Writing the request and the answer needs
 * the database and is held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_assistant_talk_asking_one_assistant()
{
	pg_assert_same('ai', ws_talk_ask_plan('ai', ws_message_ask_skip(array())), 'a line in the talk with Pinegrap AI asks it, no name written');
	pg_assert_same('claude', ws_talk_ask_plan('claude', ws_message_ask_skip(array())));
	pg_assert_same('', ws_talk_ask_plan('claude', ws_message_ask_skip(array('claude'))), 'the same save asked it already');
	pg_assert_same('claude', ws_talk_ask_plan('claude', ws_message_ask_skip(array('ai'))), 'a skip of the other one changes nothing');
	pg_assert_same('', ws_talk_ask_plan('model_3', array()), 'no other assistant has a talk');

	// The line asks through the talk's road before any assistant is asked by name.
	$ask = pg_test_function_source('ws_message_ask_assistants');
	$talk = strpos($ask, 'return ws_talk_ask($viewer, $channel, $message_id, $body, $skip);');
	pg_assert_true($talk !== false, 'a talk returns from its own road');
	pg_assert_true($talk < strpos($ask, 'ws_claude_after_send('), 'before Claude is asked by name');
	pg_assert_true($talk < strpos($ask, 'ws_ai_after_send('), 'before Pinegrap AI is asked by name');
	pg_assert_true($talk < strpos($ask, 'ws_agent_after_send('), 'before the registry agents');

	$own = pg_test_function_source('ws_talk_ask');
	pg_assert_contains('ws_claude_after_send($viewer, $channel, $message_id, $body, true)', $own, 'asked as a followed assistant, no name needed');
	pg_assert_contains('ws_ai_after_send($viewer, $channel, $message_id, $body, true)', $own);
	pg_assert_false(strpos($own, 'ws_mcp_agent_after_send') !== false, 'no MCP alias');
	pg_assert_false(strpos($own, 'ws_agent_after_send') !== false, 'no registry agent');

	// An edit asks nobody in a talk: the line asked when it was written.
	pg_assert_contains("if ((\$added === '') || ws_channel_is_assistant_talk(\$channel)) {", pg_test_function_source('ws_message_ask_added'));
}

function test_workspace_assistant_talk_asking_another_name_asks_nobody_else()
{
	$ai = array('id' => 7, 'kind' => 'assistant', 'assistant' => 'ai', 'ai_access' => 2, 'claude_access' => 1);
	$claude = array('id' => 8, 'kind' => 'assistant', 'assistant' => 'claude', 'ai_access' => 1, 'claude_access' => 2);

	pg_assert_true(ws_ai_channel_allowed($ai), 'its own assistant, whatever the channel switch says');
	pg_assert_false(ws_claude_channel_allowed($ai), 'never the other one, whatever the switch says');
	pg_assert_true(ws_claude_channel_allowed($claude));
	pg_assert_false(ws_ai_channel_allowed($claude));
	pg_assert_false(ws_ai_channel_allowed(array('kind' => 'assistant', 'assistant' => '')), 'a row with no assistant asks nobody');

	// The plan reads no words: "@Claude" written in Pinegrap AI's talk still asks Pinegrap AI alone.
	$plan = pg_test_function_source('ws_talk_ask_plan');
	pg_assert_false(strpos($plan, '$body') !== false);
}

function test_workspace_assistant_talk_asking_refusals()
{
	pg_assert_same('', ws_talk_ask_refusal('ai', 0, false));
	pg_assert_same('', ws_talk_ask_refusal('claude', WS_CLAUDE_PER_PERSON - 1, true), 'Claude spends no licence tokens');
	pg_assert_same(lang(array('string' => 'Pinegrap AI already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => WS_AI_PER_PERSON)),
		ws_talk_ask_refusal('ai', WS_AI_PER_PERSON, false), 'the person\'s waiting requests');
	pg_assert_same(lang(array('string' => 'Claude already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => WS_CLAUDE_PER_PERSON)),
		ws_talk_ask_refusal('claude', WS_CLAUDE_PER_PERSON, false));
	pg_assert_same(lang('Pinegrap AI has used the licence\'s tokens for today. Please ask again once they are renewed.'),
		ws_talk_ask_refusal('ai', 1, true), 'the day\'s tokens');

	// Said as a quiet line under the person's words.
	pg_assert_contains('ws_message_system($channel[\'id\'], $refused);', pg_test_function_source('ws_talk_ask'));
}

function test_workspace_assistant_talk_asking_answer_is_the_next_line()
{
	pg_assert_same(0, ws_talk_answer_reach());

	$seen = ws_talk_answering(array('id' => 41, 'kind' => 'assistant'), function () {
		return ws_talk_answer_reach();
	});
	pg_assert_same(41, $seen, 'open for the one write');
	pg_assert_same(0, ws_talk_answer_reach(), 'closed after it');
	pg_assert_same(0, ws_talk_answering(array('id' => 42, 'kind' => 'private'), 'ws_talk_answer_reach'), 'another channel opens nothing');

	pg_assert_contains("\$options['parent_id'] = 0;", pg_test_function_source('ws_talk_answer_send'), 'not a reply');
	pg_assert_contains("\$options['asked_place'] = ", pg_test_function_source('ws_talk_answer_send'), 'its question\'s place');
	pg_assert_contains('return ws_talk_answer_writer($asker, $channel);', pg_test_function_source('ws_assistant_writer'), 'through the asker, never the application\'s owner');
	pg_assert_contains('ws_talk_answer_reach() === (int) $channel[\'id\']', pg_test_function_source('ws_talk_can_read'));

	foreach (array('ws_ai_deliver', 'ws_ai_finish_fail', 'ws_api_claude_answer', 'ws_api_claude_fail') as $function) {
		pg_assert_contains('ws_talk_answer_send(', pg_test_function_source($function), $function . ' writes a talk\'s line');
	}

	pg_assert_contains('ws_talk_request_waits($row)', pg_test_function_source('ws_api_claude_claim'), 'one question of a talk at a time');
	pg_assert_contains('ws_talk_queue_free_sql()', pg_test_function_source('ws_claude_routine_ids'));
	pg_assert_contains('ws_talk_request_ids($rows)', pg_test_function_source('ws_claude_request_holders'), 'the routine answers a talk');
}

function test_workspace_assistant_talk_asking_place_never_from_the_browser()
{
	$screens = array('view_orders.php' => 'Orders', 'view_order.php' => '');

	pg_assert_same('panel:view_orders.php', ws_talk_place_tag('panel', 'view_orders.php', null, $screens));
	pg_assert_same('panel:view_order.php <#order:12>', ws_talk_place_tag('panel', 'view_order.php', array('kind' => 'order', 'id' => 12), $screens));
	pg_assert_same('panel', ws_talk_place_tag('panel', '../secret.php', null, $screens), 'a screen the server does not know');
	pg_assert_same('studio:5', ws_talk_place_tag('studio', '', array('kind' => 'page', 'id' => 5), $screens));
	pg_assert_same('studio', ws_talk_place_tag('studio', '', array('kind' => 'order', 'id' => 5), $screens), 'the Studio names a page only');
	pg_assert_same('canvas:9', ws_talk_place_tag('canvas', '', array('kind' => 'file', 'id' => 9), $screens));
	pg_assert_same('dashboard', ws_talk_place_tag('dashboard', 'view_orders.php', array('kind' => 'order', 'id' => 1), $screens));
	pg_assert_same('', ws_talk_place_tag('panel:view_orders.php', '', null, $screens), 'a tag sent whole is no origin');
	pg_assert_same('', ws_talk_place_tag('elsewhere', '', null, $screens));

	pg_assert_same('panel:view_order.php <#order:12>', ws_talk_place_clean('panel:view_order.php <#order:12>'));
	pg_assert_same('', ws_talk_place_clean('panel:<b>x</b>'));
	pg_assert_same('', ws_talk_place_clean('studio:view_orders.php'));
	pg_assert_same('', ws_talk_place_clean('workspace:3'));
	pg_assert_same('', ws_talk_place_clean('studio:5 <#order:1>'), 'only the panel names a record by its tag');
	pg_assert_same('', ws_talk_place_clean(array('panel')));

	$viewer = array('id' => 3, 'role' => 3, 'member' => true);
	pg_assert_same('workspace', ws_talk_place_for($viewer, array('place' => 'workspace', 'place_screen' => 'x.php')));
	pg_assert_same('', ws_talk_place_for($viewer, array('place' => 'panel:view_orders.php')));
	pg_assert_same('panel:view_orders.php', ws_talk_place_for($viewer, array('place' => 'panel', 'place_screen' => 'view_orders.php', 'place_kind' => 'task', 'place_id' => '4')),
		'a kind no panel screen names is left out before anything is read');

	$send = pg_test_function_source('ws_handle_action');
	pg_assert_contains("'asked_place' => ws_channel_is_assistant_talk(\$channel) ? ws_talk_place_for(\$viewer, \$request) : ''", $send);
	pg_assert_contains("ws_talk_place_clean(\$options['asked_place'] ?? '')", pg_test_function_source('ws_message_send'));
}

function test_workspace_assistant_talk_asking_place_words()
{
	$record = ws_talk_place_parse('panel:view_order.php <#order:12>');
	pg_assert_same(array('origin' => 'panel', 'screen' => 'view_order.php', 'kind' => 'order', 'id' => 12), $record);
	pg_assert_same(lang('Order') . ' · 1042', ws_talk_place_words($record, '', lang('Order'), '1042'));
	pg_assert_same(lang('Order'), ws_talk_place_words($record, '', lang('Order'), ''), 'a record the viewer may not open shows its kind only');
	pg_assert_same(lang('Panel'), ws_talk_place_words($record, '', '', ''), 'a kind not theirs names nothing of it');
	pg_assert_same(lang('Orders'), ws_talk_place_words(ws_talk_place_parse('panel:view_orders.php'), lang('Orders'), '', ''));

	$studio = ws_talk_place_parse('studio:5');
	pg_assert_same(array('origin' => 'studio', 'screen' => '', 'kind' => 'page', 'id' => 5), $studio);
	pg_assert_same(lang('Studio') . ' · Home page', ws_talk_place_words($studio, '', lang('Page'), 'Home page'));
	pg_assert_same(lang('Studio') . ' · ' . lang('Page'), ws_talk_place_words($studio, '', lang('Page'), ''));
	pg_assert_same(lang('Workspace'), ws_talk_place_words(ws_talk_place_parse('workspace'), '', '', ''));
	pg_assert_same('', ws_talk_place_label('nowhere', array('id' => 1)), 'a line with no place');

	pg_assert_true(strlen('panel:edit_calendar_event.php <#calendar_event:1234567890>') <= WS_TALK_PLACE_MAX, 'the longest tag fits the column');
}
