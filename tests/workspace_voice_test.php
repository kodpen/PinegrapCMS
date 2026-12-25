<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for voice messages (assets/js/workspace_voice.js,
 * includes/workspace/voice.php): the extensions a recording is saved with are
 * sounds to a channel (never .webm, which a channel draws as a video),
 * get_file.php hands them out with a sound type, and every text the script
 * asks for is given to it and translated.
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
require_once(__DIR__ . '/helpers/language_map.php');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

function ws_voice_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The body of a function of the script, up to the next function.
function ws_voice_test_function($source, $name)
{
	$from = strpos($source, 'function ' . $name . '(');

	if ($from === false) {
		return '';
	}

	$to = strpos($source, "\n    function ", $from + 1);

	return ($to === false) ? substr($source, $from) : substr($source, $from, $to - $from);
}

// Every extension the recorder may save with: those of its list of
// containers and those extensionOf() answers for the type a browser made.
function ws_voice_test_extensions()
{
	$source = ws_voice_test_source('assets/js/workspace_voice.js');

	preg_match_all("/\\['audio\\/[^']+',\\s*'([a-z0-9]+)'\\]/", $source, $listed);
	preg_match_all("/return '([a-z0-9]+)';/", ws_voice_test_function($source, 'extensionOf'), $answered);

	return array_values(array_unique(array_merge($listed[1], $answered[1])));
}

// A recording lands in the channel as a sound: .weba, .ogg and .m4a, never
// .webm. A file of the channel is handed out to be played in place, and
// nothing refuses it.
function test_ws_voice_extensions_are_sounds()
{
	$extensions = ws_voice_test_extensions();

	foreach (array('weba', 'ogg', 'm4a') as $expected) {
		pg_assert_true(in_array($expected, $extensions, true), 'the recorder saves .' . $expected);
	}

	pg_assert_false(in_array('webm', $extensions, true), 'a recording is never saved as .webm');

	foreach ($extensions as $extension) {
		$name = 'voice-20261024-093015.' . $extension;
		$type = ws_file_type($name);

		pg_assert_same('audio', ws_file_kind($name), $name);
		pg_assert_false(ws_upload_refused($name), $name . ' is taken');
		pg_assert_true($type['inline'], $name . ' plays in place');
		pg_assert_same(0, strpos($type['mime'], 'audio/'), $name . ' ' . $type['mime']);
	}
}

// get_file.php, which serves a channel's files by their address, gives
// every recording's extension, and the other sounds a channel plays, a type
// of its own: without one a file goes out as an attachment to be saved.
function test_ws_voice_get_file_has_the_sound_types()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/media_types.php');
	pg_assert_contains('$mimetype = pg_media_types() + array(', ws_voice_test_source('get_file.php'), 'get_file.php types by the shared list');

	$types = pg_media_types();

	foreach (array_merge(ws_voice_test_extensions(), array('oga', 'opus', 'aac')) as $extension) {
		pg_assert_same(0, strpos(isset($types[$extension]) ? $types[$extension] : '', 'audio/'), 'get_file.php types .' . $extension);
	}

	pg_assert_same('video/webm', $types['webm'], 'get_file.php types .webm as a video');
}

// Every text the script asks for is one the screen gives it, and every
// English source of voice.php is a Turkish key.
function test_ws_voice_texts_are_given_and_translated()
{
	$script = ws_voice_test_source('assets/js/workspace_voice.js');
	$strings = ws_voice_test_source('includes/workspace/voice.php');
	$screen = ws_voice_test_source('includes/workspace/screen.php');
	$tr = pg_test_language_map();

	preg_match_all("/\\bt\\('([a-z_]+)'/", $script, $asked);
	pg_assert_true(count($asked[1]) > 5, 'the script asks for its texts');

	foreach (array_unique($asked[1]) as $key) {
		$given = (strpos($strings, "'" . $key . "'") !== false) || (strpos($screen, "'" . $key . "'") !== false);

		pg_assert_true($given, $key . ' is given to the script');
	}

	preg_match_all("/(?:lang|ws_js_template)\\('((?:[^'\\\\]|\\\\.)+)'/", $strings, $sources);
	pg_assert_true(count($sources[1]) >= 10, 'voice.php has its texts');

	foreach ($sources[1] as $source) {
		pg_assert_true(isset($tr[stripslashes($source)]), $source . ' has a Turkish text');
	}
}

// A voice reply answers a message only of its own channel or discussion, not
// deleted, and of the conversation as it is now; anything else gets the
// refusal the API answers 422 on parent_id with. No parent asks nothing.
function test_ws_voice_reply_parent_refusal()
{
	$parent = array('id' => 50, 'channel_id' => 7, 'deleted_at' => 0);
	$missing = lang('That message could not be found.');

	pg_assert_same('', ws_message_parent_refusal($parent, 7, 0), 'a message of the channel');
	pg_assert_same('', ws_message_parent_refusal($parent, 7, 49), 'a message just after a clear');
	pg_assert_same($missing, ws_message_parent_refusal(null, 7, 0), 'no such message');
	pg_assert_same($missing, ws_message_parent_refusal($parent, 8, 0), 'a message of another channel');
	pg_assert_same($missing, ws_message_parent_refusal(array('deleted_at' => 1790000000) + $parent, 7, 0), 'a deleted message');
	pg_assert_same(lang('This message is in an earlier version of the conversation, which is kept as it was.'),
		ws_message_parent_refusal($parent, 7, 50), 'a message cleared away');
	pg_assert_same('', ws_message_parent_check(array('id' => 7), 0), 'no parent');
}

// The panel's upload sends the parent a recording answers, and the player
// offers its own microphone only when the screen gives it an answer to make.
function test_ws_voice_reply_reaches_the_upload()
{
	$screen = ws_voice_test_source('assets/js/workspace.js');
	$voice = ws_voice_test_source('assets/js/workspace_voice.js');

	pg_assert_true((bool) preg_match("/apiUpload\\('ws_attach', \\{[^}]*parent_id: settings\\.parent_id/s", $screen), 'ws_attach carries parent_id');
	pg_assert_contains('parent_id: parent ? parent.id : 0', $screen, 'a recording answers the reply bar\'s message');
	pg_assert_contains('if (options && options.reply)', ws_voice_test_function($voice, 'player'), 'the reply microphone needs an answer to make');
}

// Answers are read aloud only for a person who switched it on in this
// browser: off by default, kept per site and person, a long answer cut at a
// sentence end. Run under Node with a stub window; skipped without Node.
function test_ws_voice_speak_choice_and_text()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = ws_voice_test_source('assets/js/workspace_voice.js');
	$file = tempnam(sys_get_temp_dir(), 'pgspeak') . '.js';
	$probe = 'var store = {}; var spoken = []; var cancelled = 0;' . "\n"
		. 'global.window = { localStorage: { getItem: function (k) { return store.hasOwnProperty(k) ? store[k] : null; }, setItem: function (k, v) { store[k] = String(v); }, removeItem: function (k) { delete store[k]; } },'
		. ' speechSynthesis: { speak: function (u) { spoken.push(u); }, cancel: function () { cancelled++; } }, SpeechSynthesisUtterance: function (text) { this.text = text; } };' . "\n"
		. $script . "\n"
		. 'var v = window.PGWsVoice; var out = {};' . "\n"
		. 'out.off = v.speakOn("s", 3);' . "\n"
		. 'v.speakSet("s", 3, true); out.on = v.speakOn("s", 3); out.other = v.speakOn("s", 4); out.keys = Object.keys(store);' . "\n"
		. 'out.read = v.speak("  Hello\n there.  ", "tr"); out.text = spoken[0].text; out.lang = spoken[0].lang;' . "\n"
		. 'out.empty = v.speak("   ", "tr");' . "\n"
		. 'var long = ""; for (var i = 0; i < 400; i++) { long += "Word word. "; } v.speak(long, ""); out.cut = spoken[1].text.length <= 1500 && /\.$/.test(spoken[1].text);' . "\n"
		. 'v.speakSet("s", 3, false); out.after = v.speakOn("s", 3); out.cancelled = cancelled; out.left = Object.keys(store).length;' . "\n"
		. 'console.log(JSON.stringify(out));';

	file_put_contents($file, $probe);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $lines));
	$result = json_decode(implode("\n", $lines), true);

	pg_assert_false($result['off'], 'off until switched on');
	pg_assert_true($result['on'], 'switched on');
	pg_assert_false($result['other'], 'another person on the same browser keeps their own');
	pg_assert_same(array('ws-voice-speak:s:3'), $result['keys']);
	pg_assert_true($result['read']);
	pg_assert_same('Hello there.', $result['text'], 'white space folded');
	pg_assert_same('tr', $result['lang']);
	pg_assert_false($result['empty'], 'nothing to read');
	pg_assert_true($result['cut'], 'a long answer is cut at a sentence end');
	pg_assert_false($result['after'], 'switched off');
	pg_assert_true($result['cancelled'] >= 1, 'switching off stops the reading');
	pg_assert_same(0, $result['left'], 'off leaves nothing stored');
}

// The screen reads only an assistant's answer to the viewer's own message,
// arrived live, and stops when another channel opens or a sound plays.
function test_ws_voice_speak_wiring()
{
	$screen = ws_voice_test_source('assets/js/workspace.js');
	$script = ws_voice_test_source('assets/js/workspace_voice.js');

	pg_assert_contains("self.speakAnswer(message, self.pane.lastElementChild);", $screen);
	pg_assert_contains('!speaksAnswer(message, parent, this.channel)', $screen);
	pg_assert_contains("if (sender.claude || sender.ai || sender.mcp) {\n            return mine;", $screen);
	pg_assert_contains('window.PGWsVoice.speakStop();', $screen);
	pg_assert_contains("t('voice_speak')", $screen);
	pg_assert_contains("audio.addEventListener('play', function () {\n            speakStop();", $script);
}
