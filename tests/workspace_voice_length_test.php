<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the length a recording's container header gives
 * (ws_voice_length_seconds() in includes/workspace/voice.php): WAV, MP3
 * (Xing and constant bit rate), Ogg Opus and Vorbis, WebM and MP4, so an
 * upload over the five-minute cap is not sent to transcription; and the
 * voice rows an expired discussion's purge takes with it.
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

function ws_voice_length_test_close($expected, $actual, $message)
{
	pg_assert_true(($actual !== null) && (abs((float) $actual - $expected) < 0.05), $message . ' (got ' . var_export($actual, true) . ')');
}

function ws_voice_length_test_wav($seconds)
{
	$rate = 8000;
	$data = str_repeat("\x00", $rate * 2 * $seconds);
	$fmt = pack('vvVVvv', 1, 1, $rate, $rate * 2, 2, 16);

	return 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVE' . 'fmt ' . pack('V', 16) . $fmt . 'data' . pack('V', strlen($data)) . $data;
}

function ws_voice_length_test_ogg_page($granule, $payload, $flags = 0)
{
	$low = $granule & 0xFFFFFFFF;
	$high = ($granule >> 32) & 0xFFFFFFFF;

	return 'OggS' . "\x00" . chr($flags) . pack('VV', $low, $high) . pack('V', 1234) . pack('V', 0) . pack('V', 0) . chr(1) . chr(strlen($payload)) . $payload;
}

function ws_voice_length_test_ebml_size($length)
{
	return chr(0x80 | $length);
}

function test_ws_voice_length_wav()
{
	ws_voice_length_test_close(3.0, ws_voice_length_seconds(ws_voice_length_test_wav(3)), 'a three-second WAV');
}

function test_ws_voice_length_mp3_xing()
{
	// MPEG-1 Layer III, 64 kbit/s, 44.1 kHz, stereo: Xing after 32 bytes of
	// side information; 45,000 frames of 1,152 samples is 1,175.5 seconds.
	$header = "\xFF\xFB\x50\x00";
	$frame = $header . str_repeat("\x00", 32) . 'Xing' . pack('N', 1) . pack('N', 45000);
	$frame .= str_repeat("\x00", 208 - strlen($frame));
	$file = 'ID3' . "\x04\x00\x00" . "\x00\x00\x00\x0A" . str_repeat("\x00", 10) . $frame . str_repeat($header . str_repeat("\x00", 204), 3);

	ws_voice_length_test_close(45000 * 1152 / 44100, ws_voice_length_seconds($file), 'a long MP3 counted by its Xing frames');
}

function test_ws_voice_length_mp3_constant()
{
	// 32 kbit/s, 44.1 kHz, no Xing: 4,000 bytes of frames is one second.
	$header = "\xFF\xFB\x10\x00";
	$file = $header . str_repeat("\x00", 4000 - 4);

	ws_voice_length_test_close(1.0, ws_voice_length_seconds($file), 'a constant bit rate MP3 by its size');
}

function test_ws_voice_length_ogg()
{
	// Opus counts at 48 kHz less its pre-skip: 20 minutes.
	$head = 'OpusHead' . "\x01\x01" . pack('v', 312) . pack('V', 48000) . "\x00\x00\x00";
	$opus = ws_voice_length_test_ogg_page(0, $head, 2) . ws_voice_length_test_ogg_page(0, 'OpusTags') . ws_voice_length_test_ogg_page(48000 * 1200 + 312, 'x', 4);

	ws_voice_length_test_close(1200.0, ws_voice_length_seconds($opus), 'a 20-minute Ogg Opus by its last page');

	// Vorbis counts at its own rate.
	$ident = "\x01vorbis" . pack('V', 0) . "\x01" . pack('V', 16000) . str_repeat("\x00", 16);
	$vorbis = ws_voice_length_test_ogg_page(0, $ident, 2) . ws_voice_length_test_ogg_page(16000 * 90, 'x', 4);

	ws_voice_length_test_close(90.0, ws_voice_length_seconds($vorbis), 'a 90-second Ogg Vorbis');

	// A last page with no packet ending on it (granule -1): the page before counts.
	$open = 'OggS' . "\x00\x00" . str_repeat("\xFF", 8) . pack('V', 1234) . pack('V', 3) . pack('V', 0) . chr(1) . chr(1) . 'y';
	ws_voice_length_test_close(1200.0, ws_voice_length_seconds($opus . $open), 'a trailing page without a granule');
}

function test_ws_voice_length_webm()
{
	// Info: TimecodeScale 1 ms, Duration 400,000 ms as an 8-byte float.
	$scale = "\x2A\xD7\xB1" . ws_voice_length_test_ebml_size(3) . "\x0F\x42\x40";
	$duration = "\x44\x89" . ws_voice_length_test_ebml_size(8) . strrev(pack('d', 400000.0));
	$info = "\x15\x49\xA9\x66" . ws_voice_length_test_ebml_size(strlen($scale . $duration)) . $scale . $duration;
	$file = "\x1A\x45\xDF\xA3" . ws_voice_length_test_ebml_size(4) . "\x42\x86\x81\x01" . "\x18\x53\x80\x67" . "\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF" . $info;

	ws_voice_length_test_close(400.0, ws_voice_length_seconds($file), 'a WebM with a Duration');

	// The browser's recorder writes no Duration: unknown, the byte cap holds.
	$live = "\x1A\x45\xDF\xA3" . ws_voice_length_test_ebml_size(4) . "\x42\x86\x81\x01" . "\x18\x53\x80\x67" . "\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF"
		. "\x15\x49\xA9\x66" . ws_voice_length_test_ebml_size(strlen($scale)) . $scale;
	pg_assert_true(ws_voice_length_seconds($live) === null, 'a WebM without a Duration is unknown');
}

function test_ws_voice_length_mp4()
{
	$mvhd = 'mvhd' . "\x00\x00\x00\x00" . pack('NN', 0, 0) . pack('N', 1000) . pack('N', 600000) . str_repeat("\x00", 80);
	$moov = pack('N', 8 + 4 + strlen($mvhd)) . 'moov' . pack('N', 4 + strlen($mvhd)) . $mvhd;
	$file = pack('N', 16) . 'ftypM4A ' . "\x00\x00\x00\x00" . $moov;

	ws_voice_length_test_close(600.0, ws_voice_length_seconds($file), 'an M4A by its mvhd');
}

function test_ws_voice_length_unknown()
{
	pg_assert_true(ws_voice_length_seconds('') === null, 'nothing');
	pg_assert_true(ws_voice_length_seconds('not a sound at all') === null, 'no sound');
	pg_assert_true(ws_voice_length_seconds('RIFF' . pack('V', 4) . 'WAVE') === null, 'a WAV without its format');
	pg_assert_true(ws_voice_length_seconds("\xFF\xF1\x50\x80\x00\x1F\xFC") === null, 'AAC (ADTS) has no cheap length');
}

function test_ws_voice_length_over_cap()
{
	pg_assert_true(ws_voice_length_over_cap(301.5), 'over the cap and its second of grace');
	pg_assert_false(ws_voice_length_over_cap(300.9), 'within the grace');
	pg_assert_false(ws_voice_length_over_cap(null), 'unknown length: the byte cap decides');

	$source = pg_test_function_source('ws_voice_run');
	$check = strpos($source, 'ws_voice_length_over_cap(');
	$call = strpos($source, 'ws_voice_call(');

	pg_assert_true(($check !== false) && ($call !== false) && ($check < $call), 'checked before the recording is sent');
}

// An expired discussion's purge takes its voice rows, or moves those whose
// file the channel's copy still carries.
function test_ws_voice_length_purge_wired()
{
	$purge = pg_test_function_source('ws_threads_purge');
	$voice = strpos($purge, 'ws_voice_channel_purge(');
	$messages = strpos($purge, 'DELETE FROM ws_messages');

	pg_assert_true(($voice !== false) && ($messages !== false) && ($voice < $messages), 'voice rows go before the messages');

	$source = pg_test_function_source('ws_voice_channel_purge');
	pg_assert_true(strpos($source, 'ws_voice_schema_ready()') !== false, 'guarded by the schema');
	pg_assert_true(strpos($source, 'UPDATE ws_voice SET message_id') !== false, 'a row whose file a copy carries moves to it');
	pg_assert_true(strpos($source, 'DELETE FROM ws_voice') !== false, 'the others are deleted');
}
