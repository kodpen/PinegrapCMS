<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a video in a Workspace message: the frame's address in a
 * channel file's payload, its length read from the kept facts without
 * ffmpeg, get_file.php answering the frame after the channel file's gate,
 * and the clock and the spoken length the card, a group's tile and the
 * Files tab draw.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

function test_workspace_video_frame_address()
{
	pg_assert_same('/files/clip.mp4?w=320&f=webp', ws_file_frame_url('/files/clip.mp4', true), 'an MP4 asks its 320 px frame as WebP');
	pg_assert_same('/files/Clip.WEBM?w=320&f=webp', ws_file_frame_url('/files/Clip.WEBM', true), 'a WebM too, whatever the case');
	pg_assert_same('/files/a.m4v?v=2&w=320&f=webp', ws_file_frame_url('/files/a.m4v?v=2', true), 'a query stays');
	pg_assert_same('', ws_file_frame_url('/files/clip.mov', true), 'a QuickTime file gets no frame');
	pg_assert_same('', ws_file_frame_url('/files/clip.ogv', true), 'nor an Ogg video');
	pg_assert_same('', ws_file_frame_url('/files/clip.mp4?w=960', true), 'a width already asked stays without one');
	pg_assert_same('', ws_file_frame_url('/files/clip.mp4', false), 'no frame where the server reads none');
}

function test_workspace_video_frame_length_from_kept_facts()
{
	$root = sys_get_temp_dir() . '/pgwsvf' . bin2hex(random_bytes(4));
	@mkdir($root . '/cache/7', 0755, true);
	$video = $root . '/clip.mp4';
	file_put_contents($video, "\0\0\0\x18ftypisom\0\0\x02\0isomiso2" . str_repeat("\0", 200));

	pg_assert_same(null, pg_video_facts_kept($video, 7, $root . '/cache'), 'nothing before a frame was made');

	clearstatcache(true, $video);
	$signature = pg_video_signature(filemtime($video), filesize($video));
	$facts = array('ms' => 42500, 'width' => 640, 'height' => 360, 'video' => 'h264', 'audio' => 'aac');
	file_put_contents($root . '/cache/7/' . pg_video_facts_file_name($signature), json_encode($facts));

	pg_assert_same($facts, pg_video_facts_kept($video, 7, $root . '/cache'), 'the kept facts are read');
	pg_assert_same(null, pg_video_facts_kept($root . '/clip.gif', 7, $root . '/cache'), 'no facts for a file that is no video');
	pg_assert_same(0, ws_file_video_length('clip.mp4', 0), 'no length without a file id');

	@unlink($root . '/cache/7/' . pg_video_facts_file_name($signature));
	@unlink($video);
	@rmdir($root . '/cache/7');
	@rmdir($root . '/cache');
	@rmdir($root);
}

function test_workspace_video_frame_payload_and_gate()
{
	$messages = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
	pg_assert_contains("'frame'    => (\$kind === 'video') ? ws_file_frame_url(PATH . encode_url_path(\$stored), ws_file_frames_read()) : '',", $messages, 'a video\'s payload names its frame');
	pg_assert_contains("ws_file_video_length(\$stored, (int) \$row['file_id'])", $messages, 'and its kept length');

	$get_file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php');
	pg_assert_contains("if (!\$image_original_asked && (\$erp_document === false) && (\$file['attachment'] != 1)\n    && in_array(\$extension, array('mp4', 'm4v', 'webm'), true)) {", $get_file, 'a Workspace video is no longer left out of frames');
	pg_assert_contains("if (\$workspace_file && (\$video_frame_request !== null)) {\n        \$video_frame_request = array('width' => 320);", $get_file, 'its frame only at the tiles\' width');

	$gate = strpos($get_file, 'pg_ws_channel_file_verdict(');
	$frame = strpos($get_file, '$video_frame = pg_video_frame_waited(');
	pg_assert_true(($gate !== false) && ($frame !== false) && ($gate < $frame), 'the frame is made after the channel file\'s gate');
}

// Runs videoClock() and videoLengthSpoken() of workspace.js under node;
// false when node is missing, null when a function is not found.
function workspace_video_frame_test_run($values)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/^    function videoClock\(ms\) \{.*?^    \}$/ms', $js, $clock)
		|| !preg_match('/^    function videoLengthSpoken\(ms\) \{.*?^    \}$/ms', $js, $spoken)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return false;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsvf');

	if ($file === false) {
		return false;
	}

	$strings = array(
		'video_length' => 'Length: {1}', 'video_hour' => '1 hour', 'video_hours' => '{1} hours',
		'video_minute' => '1 minute', 'video_minutes' => '{1} minutes', 'video_second' => '1 second', 'video_seconds' => '{1} seconds');
	$t = 'var S = ' . json_encode($strings) . ';' . "\n"
		. 'function t(key) { var text = S[key] || key; Array.prototype.slice.call(arguments, 1).forEach(function (v, i) { text = text.split("{" + (i + 1) + "}").join(String(v)); }); return text; }' . "\n";

	file_put_contents($file, $t . $clock[0] . "\n" . $spoken[0] . "\n"
		. 'console.log(JSON.stringify(' . json_encode($values) . '.map(function (ms) { return [videoClock(ms), videoLengthSpoken(ms)]; })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_video_frame_clock_and_spoken_length()
{
	$run = workspace_video_frame_test_run(array(42000, 63400, 3800000, 1000, 400, 0));

	pg_assert_true($run !== null, 'workspace.js defines videoClock() and videoLengthSpoken()');

	if ($run === false) {
		return;
	}

	pg_assert_same(array(
		array('0:42', 'Length: 42 seconds'),
		array('1:03', 'Length: 1 minute 3 seconds'),
		array('1:03:20', 'Length: 1 hour 3 minutes 20 seconds'),
		array('0:01', 'Length: 1 second'),
		array('0:01', 'Length: 1 second'),
		array('0:00', 'Length: 0 seconds'),
	), $run, 'the clock from an hour on and the words a screen reader hears');
}

function test_workspace_video_frame_drawn_in_three_places()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("if ((kind === 'video') && file.frame) {", $js, 'the message card draws the frame');
	pg_assert_contains("if ((file.kind === 'video') && file.frame) {", $js, 'a group\'s tile too');
	pg_assert_contains('if (message.file.frame) {', $js, 'and the Files tab');
	pg_assert_contains("img.alt = '';", $js, 'the frame\'s alt is empty beside its name');
}
