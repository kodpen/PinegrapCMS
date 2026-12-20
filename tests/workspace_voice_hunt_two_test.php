<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of the Workspace voice messages found by their second
 * hunt (includes/workspace/voice.php): an answer to a recording spoken a
 * second time after the assistant already posted a voice message for it, a
 * transcription key sent to a speech service at another address, and a
 * browser's transcript kept on a file that is no sound or too long to be a
 * recording. Pure parts, and the wiring read from the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/voice.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// An assistant asked by a recording to send a voice message posts one
// (send_voice_message, POST /workspace/messages/voice) and then answers: the
// answer is not spoken again, or the person hears two voice messages and
// the speech service is paid twice.
function test_ws_voice_hunt_two_answer_already_spoken()
{
	$answer = array('id' => 30, 'sender_kind' => 'app', 'sender_id' => 7);
	$voice = array('id' => 29, 'sender_kind' => 'app', 'sender_id' => 7, 'file_id' => 12, 'file_name' => 'voice-20261220-101500.mp3', 'deleted_at' => 0);

	pg_assert_true(ws_voice_answer_spoken_already($answer, array($voice)), 'the same assistant posted a voice message for the request');
	pg_assert_false(ws_voice_answer_spoken_already($answer, array()), 'no other answer');
	pg_assert_false(ws_voice_answer_spoken_already($answer, array(array_merge($voice, array('sender_id' => 8)))), 'another application\'s voice message');
	pg_assert_false(ws_voice_answer_spoken_already($answer, array(array_merge($voice, array('sender_kind' => 'user')))), 'a person\'s recording answering it');
	pg_assert_false(ws_voice_answer_spoken_already($answer, array(array_merge($voice, array('deleted_at' => 1766000000)))), 'a voice message deleted since');
	pg_assert_false(ws_voice_answer_spoken_already($answer, array(array_merge($voice, array('file_name' => 'report.pdf')))), 'a file that is no voice message');
	pg_assert_false(ws_voice_answer_spoken_already($answer, array(array_merge($voice, array('id' => 30)))), 'the answer itself');
	pg_assert_false(ws_voice_answer_spoken_already(array('id' => 30, 'sender_kind' => 'user', 'sender_id' => 3), array(array_merge($voice, array('sender_kind' => 'user', 'sender_id' => 3)))), 'an MCP agent\'s answer, kept in the person\'s name');

	$source = pg_test_function_source('ws_voice_answer_spoken');
	$check = strpos($source, 'ws_voice_answer_spoken_already(');
	$speak = strpos($source, 'ws_voice_speak(');

	pg_assert_true(($check !== false) && ($speak !== false) && ($check < $speak), 'asked before the speech service is called');
}

// A speech service at an address of its own is never sent the
// transcription service's key: with no key of its own it has none.
function test_ws_voice_hunt_two_speech_key_shared()
{
	pg_assert_true(ws_voice_speech_key_shared('', ''), 'no address: the transcripts\' service');
	pg_assert_true(ws_voice_speech_key_shared('', 'https://voice.example.com/v1'), 'no address beside a custom transcripts service');
	pg_assert_true(ws_voice_speech_key_shared('https://api.openai.com/v1', ''), 'OpenAI\'s address beside OpenAI\'s transcripts');
	pg_assert_true(ws_voice_speech_key_shared('https://VOICE.example.com/v2', 'https://voice.example.com/v1'), 'the same host');
	pg_assert_false(ws_voice_speech_key_shared('https://tts.other.example/v1', ''), 'another host beside OpenAI\'s transcripts');
	pg_assert_false(ws_voice_speech_key_shared('https://tts.other.example/v1', 'https://voice.example.com/v1'), 'another host beside a custom service');
	pg_assert_false(ws_voice_speech_key_shared('https://voice.example.com:8443/v1', 'https://voice.example.com/v1'), 'another port');

	pg_assert_true(strpos(pg_test_function_source('ws_voice_speech_key'), 'ws_voice_speech_key_shared(') !== false, 'the key read asks it');
	pg_assert_true(strpos(pg_test_function_source('ws_voice_speech_config'), 'ws_voice_speech_key_shared(') !== false, 'key_set asks it');
}

// The sender's browser's text is kept only for a file the transcription
// service would have taken: a sound, within the recordings' size.
function test_ws_voice_hunt_two_browser_file_rule()
{
	$ogg = 'OggS' . str_repeat("\0", 20);

	pg_assert_true(ws_voice_browser_file_rule($ogg, 40000), 'a recording');
	pg_assert_false(ws_voice_browser_file_rule('%PDF-1.7 a contract', 40000), 'a PDF named voice-….ogg');
	pg_assert_false(ws_voice_browser_file_rule($ogg, WS_VOICE_MAX_BYTES + 1), 'longer than a recording');
	pg_assert_false(ws_voice_browser_file_rule($ogg, 0), 'nothing read');
	pg_assert_false(ws_voice_browser_file_rule('', 40000), 'no bytes');

	$source = pg_test_function_source('ws_voice_queue');

	pg_assert_true(strpos($source, 'ws_voice_browser_file_rule(') !== false, 'the queue asks it before the browser\'s text is kept');
}

// A speech service moved to another host without a new key loses the
// stored one, as a transcripts provider change does; the same host, or a
// new key typed, keeps or replaces it.
function test_ws_voice_hunt_two_speech_key_moves()
{
	$card = array('url' => '', 'speech_url' => 'https://tts.other.example/v1', 'speech_key' => '');

	pg_assert_true(ws_voice_speech_key_moves($card, '', ''), 'from OpenAI\'s address to another host');
	pg_assert_true(ws_voice_speech_key_moves(array_merge($card, array('speech_url' => '')), 'https://tts.other.example/v1', ''), 'from another host back to OpenAI\'s');
	pg_assert_true(ws_voice_speech_key_moves(array_merge($card, array('speech_url' => '', 'url' => 'https://voice.example.com/v1')), '', ''), 'the transcripts\' address moves the speech with it');
	pg_assert_false(ws_voice_speech_key_moves($card, 'https://tts.other.example/v2', ''), 'the same host');
	pg_assert_false(ws_voice_speech_key_moves(array_merge($card, array('speech_key' => 'sk-new-key-123')), '', ''), 'a new key typed');
	pg_assert_false(ws_voice_speech_key_moves(array_merge($card, array('speech_url' => 'https://api.openai.com/v1')), '', ''), 'OpenAI\'s address typed out');

	pg_assert_true(strpos(pg_test_function_source('ws_voice_settings_write'), 'ws_voice_speech_key_moves(') !== false, 'the write asks it before the key is sealed');
}
