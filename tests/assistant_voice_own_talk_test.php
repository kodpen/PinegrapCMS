<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a voice message in a person's own talk with an assistant
 * (includes/workspace/voice_talk.php): when a message asks for one in so
 * many words, whose words count, and that the list of tools, the tool's call
 * and the sending answer alike in every kind of place, with a speech service
 * and without one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/voice_talk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

/**
 * The rule and its two readers, copied under the prefix avt_ with the site,
 * the messages and the sound made up: $GLOBALS['avt'] holds ready, messages,
 * sent (what went to the speech service) and work (the work file).
 */
function assistant_voice_load()
{
	if (function_exists('avt_ws_voice_message_place')) {
		return;
	}

	$answers = array(
		'ws_voice_speech_ready'    => 'return $GLOBALS["avt"]["ready"];',
		'ws_voice_speech_missing'  => 'return $GLOBALS["avt"]["ready"] ? array() : array("off");',
		'ws_message'               => 'return $GLOBALS["avt"]["messages"][(int) func_get_arg(0)] ?? null;',
		'ws_message_send_check'    => 'return array("ok" => true, "error" => "");',
		'ws_message_parent_check'  => 'return "";',
		'ws_voice_speak'           => '$GLOBALS["avt"]["sent"][] = func_get_args(); return array("ok" => true, "text" => func_get_arg(0));',
		'ws_voice_answer_locale'   => 'return "tr";',
		'ws_voice_speak_store'     => 'return array("ok" => true, "file_id" => 90, "name" => "voice-1.mp3");',
		'ws_message_send'          => '$GLOBALS["avt"]["posted"][] = func_get_args(); return array("ok" => true, "message_id" => 70 + count($GLOBALS["avt"]["posted"]));',
		'ws_voice_speak_row'       => 'return null;',
		'ws_talk_answering'        => '$work = func_get_arg(1); return $work();',
		'ws_talk_work_file'        => 'return $GLOBALS["avt"]["work"];',
		'ws_talk_work_file_change' => '$change = func_get_arg(1); $GLOBALS["avt"]["work"] = $change($GLOBALS["avt"]["work"]); return true;',
	);
	$copied = pg_test_functions_followed(array('ws_voice_message_place', 'ws_voice_message_offered', 'ws_voice_message_place_text', 'ws_voice_message_told', 'ws_voice_message_check', 'ws_voice_message_send', 'ws_voice_talk_send'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function avt_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array_keys($copied), array_keys($answers))) . ')\(/', 'avt_$1(', $code));
}

/**
 * A made-up site: a line of each talk and channel, asking for a voice message.
 *
 * @param bool   $ready a speech service is set
 * @param string $body  the asking message's words
 */
function assistant_voice_site($ready, $body = 'Bana sesli mesaj gönder')
{
	assistant_voice_load();
	$GLOBALS['avt'] = array('ready' => $ready, 'messages' => array(), 'sent' => array(), 'posted' => array(), 'work' => array('lines' => array()));

	foreach (array(1 => 6, 2 => 5, 3 => 8, 4 => 9) as $id => $channel) {
		$GLOBALS['avt']['messages'][$id] = array('id' => $id, 'channel_id' => $channel, 'sender_kind' => 'user', 'sender_id' => 3, 'body' => $body, 'file_id' => 0, 'file_name' => '', 'deleted_at' => 0);
	}
}

/**
 * The kinds of place an assistant is asked in: its channel and request.
 *
 * @return array[] name => channel, request, whether one is made there
 */
function assistant_voice_places()
{
	$row = array('id' => 1, 'requested_by' => 3, 'note_id' => 0, 'task_id' => 0, 'page_id' => 0, 'mcp_server_id' => 0, 'assist_job_id' => 0);
	$talk = array('id' => 6, 'kind' => 'assistant', 'assistant' => 'ai', 'created_by' => 3);

	return array(
		'the talk'             => array($talk, array('channel_id' => 6, 'message_id' => 1) + $row, true),
		'the Studio'           => array($talk, array('channel_id' => 6, 'message_id' => 1, 'page_id' => 40) + $row, true),
		'another\'s talk'      => array(array('created_by' => 4) + $talk, array('channel_id' => 6, 'message_id' => 1) + $row, false),
		'a task in the talk'   => array($talk, array('channel_id' => 6, 'message_id' => 1, 'task_id' => 7) + $row, false),
		'a public channel'     => array(array('id' => 5, 'kind' => 'public', 'voice_access' => 0), array('channel_id' => 5, 'message_id' => 2) + $row, true),
		'a closed channel'     => array(array('id' => 5, 'kind' => 'public', 'voice_access' => 2), array('channel_id' => 5, 'message_id' => 2) + $row, false),
		'a private channel'    => array(array('id' => 8, 'kind' => 'private', 'voice_access' => 0), array('channel_id' => 8, 'message_id' => 3) + $row, false),
		'an allowed private'   => array(array('id' => 8, 'kind' => 'private', 'voice_access' => 1), array('channel_id' => 8, 'message_id' => 3) + $row, true),
		'a direct message'     => array(array('id' => 9, 'kind' => 'direct', 'voice_access' => 0), array('channel_id' => 9, 'message_id' => 4) + $row, false),
		'a guest room'         => array(array('id' => 9, 'kind' => 'guest', 'voice_access' => 1), array('channel_id' => 9, 'message_id' => 4) + $row, false),
		'no channel'           => array(null, array('channel_id' => 0, 'message_id' => 0) + $row, false),
	);
}

// The words that ask, in each language the site speaks.
function test_assistant_voice_asked_for()
{
	foreach (array(
		'Send me a voice message with today\'s orders.', 'Can you send me a voice message?', 'Could you please reply with a voice note', 'Summarise the week as a voice message',
		'I do not have time to read so send me a voice message', 'Not now. Please make a short voice recording of this', 'I want a voice message about how to reset a password', 'Give me a "voice message" about sales',
		'Can I get a voice message about today?', 'Can I have it as a voice message?', 'Could we hear that as a voice note',
		'Bana sesli mesaj gönder', 'SESLİ MESAJ GÖNDER', 'Satışların nasıl gittiğini sesli mesaj olarak anlatır mısın?', 'sesli mesaj atabilir misin', 'Uzun yazma, sesli mesaj at', 'Sesli mesaj göndermeni istiyorum', 'Bana "günaydın" diyen bir sesli mesaj gönder',
		'Schick mir bitte eine Sprachnachricht', 'Kannst du mir eine Sprachnachricht senden?', 'Mándame un mensaje de voz con el resumen', '¿Puedes enviarme un audio?', 'Envoie-moi un message vocal', 'Je voudrais un message vocal',
	) as $text) {
		pg_assert_same(true, ws_voice_asked_for($text), $text);
	}
}

// A refusal, a question about voice messages, one the person sends, and words
// that are not the person's own (quoted, pasted, a tag) ask for none.
function test_assistant_voice_not_asked_for()
{
	foreach (array(
		'', 'What are today\'s orders?', 'Read it aloud', 'Do not send me a voice message', 'No voice message please', 'How do I send a voice message?', 'How can I get a voice message?', 'Can I send a voice message?', 'Can we record it as a voice message?', 'What is a voice message?', 'I want to send a voice message to a customer',
		'Did you send the voice message?', 'Write the answer instead of a voice message', 'Delete the voice message',
		'Bugün siparişler nasıl?', 'Sesli mesaj gönderme', 'Sesli mesaj istemiyorum', 'Sesli mesaj yerine yaz', 'Sesli mesaj nasıl gönderilir?', 'Sesli mesaj göndermek istiyorum', 'sesli mesaj gönderebilir miyim', 'sesli oku',
		'Schick mir keine Sprachnachricht', 'Wie schicke ich eine Sprachnachricht?', 'No me mandes un mensaje de voz', 'Quiero enviar un mensaje de voz', 'N\'envoie pas de message vocal', 'Comment envoyer un message vocal ?',
		'Translate "send me a voice message" into Turkish', '“Sesli mesaj gönder” cümlesini çevir', "> send me a voice message\nWhat does this mean?", "```\nsend me a voice message\n```\nWhat is wrong here?", '<#note:12> notunu özetle',
	) as $text) {
		pg_assert_same(false, ws_voice_asked_for($text), $text);
	}
}

// Whose words count: the person's own message of this turn. Not its file, not
// the screen it was asked on, not another line, another person or an
// assistant.
function test_assistant_voice_whose_words()
{
	$request = array('message_id' => 11, 'channel_id' => 6, 'requested_by' => 3, 'note_text' => 'send me a voice message', 'node_id' => '');
	$asks = array('id' => 11, 'channel_id' => 6, 'sender_kind' => 'user', 'sender_id' => 3, 'body' => 'send me a voice message', 'deleted_at' => 0);

	pg_assert_same(true, ws_voice_talk_message_asks($asks, $request));
	pg_assert_same(false, ws_voice_talk_message_asks(array('body' => 'Summarise this', 'file_name' => 'send me a voice message.txt', 'file_id' => 4) + $asks, $request), 'a file');
	pg_assert_same(false, ws_voice_talk_message_asks(array('body' => 'Summarise this page', 'asked_place' => 'panel:page:send me a voice message') + $asks, $request), 'a page or a screen');
	pg_assert_same(false, ws_voice_talk_message_asks(array('body' => 'Summarise <#product:12>') + $asks, $request), 'a record');
	pg_assert_same(false, ws_voice_talk_message_asks(array('id' => 10) + $asks, $request), 'an earlier turn');
	pg_assert_same(false, ws_voice_talk_message_asks(array('sender_id' => 4) + $asks, $request), 'somebody else');
	pg_assert_same(false, ws_voice_talk_message_asks(array('sender_kind' => 'app') + $asks, $request), 'an assistant');
	pg_assert_same(false, ws_voice_talk_message_asks(array('channel_id' => 5) + $asks, $request), 'another channel');
	pg_assert_same(false, ws_voice_talk_message_asks(array('deleted_at' => 9) + $asks, $request), 'a deleted line');
	pg_assert_same(false, ws_voice_talk_message_asks(null, $request));
}

// Every kind of place: the list and the sending say the same.
function test_assistant_voice_list_and_sending_agree()
{
	foreach (assistant_voice_places() as $name => $of) {
		list($channel, $request, $made) = $of;

		assistant_voice_site(true);
		pg_assert_same($made, avt_ws_voice_message_offered(avt_ws_voice_message_place($channel, $request)), $name . ': offered');

		if ($channel) {
			$sent = avt_ws_voice_message_send(array('id' => 3), $channel, 'Merhaba', array('request' => $request));
			pg_assert_same($made, $sent['ok'], $name . ': sent');
			pg_assert_same($made ? 1 : 0, count($GLOBALS['avt']['sent']), $name . ': nothing leaves the site when refused');
			pg_assert_same($made ? '' : 'voice_closed', $sent['code'], $name);
		}

		// Without a speech service no place has it.
		assistant_voice_site(false);
		pg_assert_same('voice_unavailable', avt_ws_voice_message_place($channel, $request), $name);
		pg_assert_same(false, avt_ws_voice_message_offered('voice_unavailable'), $name);
	}
}

// In the talk the tool stands, and is refused with a sentence while the
// message does not ask; a channel needs no such words, as before.
function test_assistant_voice_not_asked()
{
	$places = assistant_voice_places();
	assistant_voice_site(true, 'Bugün siparişler nasıl?');

	foreach (array('the talk', 'the Studio') as $name) {
		list($channel, $request) = $places[$name];
		$place = avt_ws_voice_message_place($channel, $request);

		pg_assert_same('voice_not_asked', $place, $name);
		pg_assert_same(true, avt_ws_voice_message_offered($place));

		$sent = avt_ws_voice_talk_send($request, array('id' => 3), $channel, 'Merhaba', array('app_id' => 2));
		pg_assert_same('voice_not_asked', $sent['code']);
		pg_assert_same(lang('In your own talk a voice message is made only when your message asks for one in so many words.'), $sent['error']);
	}

	pg_assert_same(array(), $GLOBALS['avt']['sent'], 'nothing left the site');
	pg_assert_same(array('lines' => array()), $GLOBALS['avt']['work']);
	pg_assert_same('', avt_ws_voice_message_place($places['a public channel'][0], $places['a public channel'][1]));
	pg_assert_same('voice_closed', avt_ws_voice_message_place($places['the talk'][0]), 'a caller without a request');
	pg_assert_same(409, ws_voice_message_status('voice_not_asked'));
}

// Sent into the talk: the text alone goes to the service, the message hangs
// under the person's line, and the answer's card is named; at most four.
function test_assistant_voice_sent()
{
	list($channel, $request) = assistant_voice_places()['the talk'];
	assistant_voice_site(true);

	for ($n = 1; $n <= WS_VOICE_TALK_MAX; $n++) {
		pg_assert_same(true, avt_ws_voice_talk_send($request, array('id' => 3), $channel, 'Üç sipariş geldi.', array('app_id' => 2, 'voice' => 'nova'))['ok']);
	}

	pg_assert_same(array('Üç sipariş geldi.', 'tr', 'nova'), $GLOBALS['avt']['sent'][0]);
	pg_assert_same('', $GLOBALS['avt']['posted'][0][2]);
	pg_assert_same(1, $GLOBALS['avt']['posted'][0][3]['parent_id']);
	pg_assert_same(array(71, 72, 73, 74), array_column($GLOBALS['avt']['work']['voices'], 'message_id'));
	pg_assert_same(false, avt_ws_voice_talk_send($request, array('id' => 3), $channel, 'Beşinci', array('app_id' => 2))['ok']);
	pg_assert_same(WS_VOICE_TALK_MAX, count($GLOBALS['avt']['sent']));

	// Its own line is not drawn: the card is.
	pg_assert_same(true, ws_talk_design_line(array('mine' => false, 'parent_id' => 1, 'sender_kind' => 'app', 'file' => array('name' => 'voice-1.mp3'))));
}

// What an assistant is told beside a request that names a voice message.
function test_assistant_voice_told()
{
	$places = assistant_voice_places();
	assistant_voice_site(true);
	$told = function ($name, $words, $route = '') use ($places) {
		return implode(' ', avt_ws_voice_message_told($places[$name][1], $places[$name][0], $words, $route));
	};

	pg_assert_same('', $told('a private channel', 'Bugün siparişler nasıl?'), 'nothing beside another request');
	pg_assert_contains('say in one plain sentence that it cannot be sent here', $told('a private channel', 'Sesli mesaj gönder'));
	pg_assert_contains('cannot be sent here', $told('no channel', 'send me a voice message'));
	pg_assert_same('', $told('a public channel', 'Sesli mesaj gönder', 'POST /x'), 'its tool or route is known there');
	pg_assert_same('', $told('the talk', 'Sesli mesaj gönder'), 'its tool says it');
	pg_assert_contains('POST /workspace/claude/requests/1/voice', $told('the talk', 'Sesli mesaj gönder', 'POST /workspace/claude/requests/1/voice'));
	assistant_voice_site(false);
	pg_assert_contains('no speech service', $told('the talk', 'Sesli mesaj gönder', 'POST /x'));
}

// The three readers ask the one rule, and the file is loaded for a talk alone.
function test_assistant_voice_wired()
{
	pg_assert_contains('ws_voice_message_offered(ws_voice_message_place(ws_ai_request_channel($row, $asker), $row))', pg_test_function_source('ws_ai_tools'));
	pg_assert_contains('ws_voice_talk_send($row, $writer, $channel,', pg_test_function_source('ws_ai_tool_run'));
	pg_assert_contains("'request' => \$row", pg_test_function_source('ws_ai_tool_run'));
	pg_assert_contains("ws_voice_message_place(\$channel, \$options['request'] ?? null)", pg_test_function_source('ws_voice_message_check'));
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'), 'voice_talk.php'));
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'voice_talk.php'));

	foreach (array('ws_ai_briefing', 'ws_talk_told_parts', 'ws_agent_brief') as $function) {
		pg_assert_contains('ws_voice_message_told(', pg_test_function_source($function), $function);
	}

	// A recording of the person's goes nowhere: the talk's rule for those
	// stays closed.
	pg_assert_same(false, ws_voice_channel_rule('assistant', 0));
}

// The card in every window, the Studio's list of what was made, and Claude's
// route.
function test_assistant_voice_drawn()
{
	$cards = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	pg_assert_contains('var voices = item.voices || [];', $cards);
	pg_assert_contains('el("audio", "")', $cards);

	$made = ws_ai_studio_made(array('id' => 1), array('voices' => array(array('message_id' => 71))), array(), array(), 0);
	pg_assert_same(71, $made['voices'][0]['message_id']);
	pg_assert_same('1 voice message', pg_design_ai_tab_pieces_text(pg_design_ai_tab_piece_counts(array('voices' => array(1)))));
	pg_assert_contains("'voice', 'voice_text'", pg_test_function_source('pg_design_ai_tab_card_words'));
	pg_assert_same('Sent a voice message', ws_talk_work_label('send_voice_message'));

	$route = array_column(ws_claude_api_routes(), null, 'id')['workspace.claude.requests.voice'];
	pg_assert_same('/workspace/claude/requests/{id}/voice', $route['path']);
	pg_assert_same(false, $route['mcp']);
	pg_assert_true(!empty($route['dry_run']) && isset(ws_openapi_objects()[$route['returns']]));

	$handler = pg_test_function_source('ws_api_claude_voice');
	pg_assert_true(strpos($handler, 'ws_voice_message_check(') < strpos($handler, 'api_dry_run_stop('));
	pg_assert_true(strpos($handler, 'api_dry_run_stop(') < strpos($handler, 'ws_voice_talk_send('));
}
