<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a video's frame and facts (includes/fn/video_frame.php): the
 * facts read from ffmpeg's -i text, the frame's time, the request, the
 * names in the derivative cache and which of them the sweep removes, and,
 * where this host has ffmpeg with the encoders, a real MP4 (one of them
 * turned by its display matrix) and WebM read for their facts and frame,
 * and a broken one left with its .skip.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_GET_FILE')) {
	define('PG_GET_FILE', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/image_engine.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

function test_video_facts_from_mp4_log()
{
	$log = "Input #0, mov,mp4,m4a,3gp,3g2,mj2, from 'file:/x/a.mp4':\n"
		. "  Metadata:\n    major_brand     : isom\n"
		. "  Duration: 00:01:02.50, start: 0.000000, bitrate: 85 kb/s\n"
		. "  Stream #0:0[0x1](und): Video: h264 (High) (avc1 / 0x31637661), yuv420p(tv, bt709, progressive), 1920x1080 [SAR 1:1 DAR 16:9], 4999 kb/s, 30 fps, 30 tbr, 15360 tbn (default)\n"
		. "    Metadata:\n      handler_name    : VideoHandler\n"
		. "  Stream #0:1[0x2](und): Audio: aac (LC) (mp4a / 0x6134706D), 48000 Hz, stereo, fltp, 128 kb/s (default)\n"
		. "At least one output file must be specified\n";

	pg_assert_same(array('ms' => 62500, 'width' => 1920, 'height' => 1080, 'video' => 'h264', 'audio' => 'aac'), pg_video_facts_from($log), 'an MP4');
	pg_assert_same(pg_video_facts_from($log), pg_video_facts_from(str_replace("\n", "\r\n", $log)), 'Windows line ends');
}

function test_video_facts_from_webm_and_edges()
{
	$webm = "Input #0, matroska,webm, from 'file:/x/b.webm':\n"
		. "  Duration: N/A, start: 0.000000, bitrate: N/A\n"
		. "  Stream #0:0(eng): Video: vp9 (Profile 0), yuv420p(tv), 640x360, SAR 1:1 DAR 16:9, 30 fps, 30 tbr, 1k tbn (default)\n"
		. "  Stream #0:1(eng): Audio: opus, 48000 Hz, stereo, fltp (default)\n";

	pg_assert_same(array('ms' => 0, 'width' => 640, 'height' => 360, 'video' => 'vp9', 'audio' => 'opus'), pg_video_facts_from($webm), 'a WebM with no length');

	$silent = "  Duration: 00:00:04.00, start: 0.000000, bitrate: 85 kb/s\n"
		. "  Stream #0:0: Video: mjpeg (Baseline), yuvj420p(pc), 300x300 [SAR 1:1 DAR 1:1], 90k tbr, 90k tbn (attached pic)\n"
		. "  Stream #0:1[0x1](und): Video: av1 (libdav1d) (Main) (av01 / 0x31307661), yuv420p(tv, progressive), 1080x1920, 30 fps (default)\n"
		. "    Side data:\n      displaymatrix: rotation of -90.00 degrees\n"
		. "Output #0, webp, to 'x.webp':\n  Stream #0:0: Audio: mp3\n";

	pg_assert_same(array('ms' => 4000, 'width' => 1920, 'height' => 1080, 'video' => 'av1', 'audio' => ''), pg_video_facts_from($silent), 'cover picture skipped, turned, no sound, output ignored');

	$old = "  Duration: 00:00:02.00, start: 0.0\n"
		. "  Stream #0:0(und): Video: h264 (avc1 / 0x31637661), yuv420p, 1280x720, 30 fps\n"
		. "    Metadata:\n      rotate          : 180\n";

	pg_assert_same(1280, pg_video_facts_from($old)['width'], 'a half turn keeps the edges');

	// Pixels that are not square (a PAL DVD, HDV): the width as a player
	// shows it, with the turn after it.
	$wide = "  Duration: 00:00:03.00, start: 0.000000\n"
		. "  Stream #0:0[0x1](und): Video: h264 (High) (avc1 / 0x31637661), yuv420p(progressive), 720x576 [SAR 16:15 DAR 4:3], 74 kb/s, 25 fps (default)\n";

	pg_assert_same(array(768, 576), array_slice(array_values(pg_video_facts_from($wide)), 1, 2), 'SAR 16:15: shown 768 wide');

	$hdv = "  Stream #0:0: Video: h264, yuv420p, 1440x1080, SAR 4:3 DAR 16:9, 25 fps\n"
		. "    Side data:\n      displaymatrix: rotation of 90.00 degrees\n";

	pg_assert_same(array(1080, 1920), array_slice(array_values(pg_video_facts_from($hdv)), 1, 2), 'SAR without brackets, then turned');

	pg_assert_same(null, pg_video_facts_from("  Duration: 00:00:02.00\n  Stream #0:0: Audio: aac (LC), 44100 Hz\n"), 'no video stream');
	pg_assert_same(null, pg_video_facts_from(''), 'nothing read');
	pg_assert_same(null, pg_video_facts_from("file:/x: Invalid data found when processing input\n"), 'unreadable');
}

function test_video_frame_time()
{
	pg_assert_same(1000, pg_video_frame_time(62500), 'a long video: 1 s');
	pg_assert_same(1000, pg_video_frame_time(10000), 'exactly 10 s: 1 s');
	pg_assert_same(999, pg_video_frame_time(9999), 'under 10 s: a tenth');
	pg_assert_same(300, pg_video_frame_time(3000), 'a 3 s video: 0.3 s');
	pg_assert_same(1000, pg_video_frame_time(0), 'no length named: 1 s');
}

function test_video_frame_request_and_names()
{
	pg_assert_same(array('width' => 320), pg_video_frame_request(array('w' => '320', 'f' => 'webp')), 'width and WebP');
	pg_assert_same(array('width' => 0), pg_video_frame_request(array('f' => 'WEBP')), 'WebP alone');
	pg_assert_same(array('width' => 0), pg_video_frame_request(array('w' => '-1', 'f' => 'webp')), 'a bad width is the own');
	pg_assert_same(null, pg_video_frame_request(array('w' => '320')), 'a width alone is the video');
	pg_assert_same(null, pg_video_frame_request(array('f' => 'avif')), 'AVIF is no frame');
	pg_assert_same(null, pg_video_frame_request(array('f' => array('webp'))), 'an array');

	pg_assert_true(pg_video_frame_source_ok('MP4') && pg_video_frame_source_ok('webm') && pg_video_frame_source_ok('m4v'), 'MP4 and WebM names');
	pg_assert_true(!pg_video_frame_source_ok('mov') && !pg_video_frame_source_ok('jpg'), 'others');

	$signature = pg_video_signature(1750000000, 4321);

	pg_assert_true((bool) preg_match('/^[0-9a-f]{12}$/', $signature), 'twelve hex');
	pg_assert_true($signature !== pg_image_derivative_signature(1750000000, 4321, 0), 'its own recipe');
	pg_assert_true($signature !== pg_video_signature(1750000001, 4321) && ($signature !== pg_video_signature(1750000000, 4322)), 'mtime and size');
	pg_assert_same('320-' . $signature . '.webp', pg_video_frame_file_name(320, $signature), 'frame');
	pg_assert_same('video-' . $signature . '.json', pg_video_facts_file_name($signature), 'facts');
}

function test_video_args_read_only_files()
{
	$facts = pg_video_facts_args('/x/a.mp4', 'mov');
	$frame = pg_video_frame_args('/x/a.mp4', 'matroska', 300, 320, 180, '/c/1/320-x.webp.tmp1png');

	foreach (array($facts, $frame) as $args) {
		$at = array_search('-i', $args, true);
		pg_assert_same('file', $args[array_search('-protocol_whitelist', $args, true) + 1], 'the file protocol only');
		pg_assert_true(array_search('-protocol_whitelist', $args, true) < $at, 'whitelist before the input');
		pg_assert_true(array_search('-f', $args, true) < $at, 'demuxer named before the input');
		pg_assert_same('file:/x/a.mp4', $args[$at + 1], 'the input as file:');
	}

	pg_assert_same('0.3', $frame[array_search('-ss', $frame, true) + 1], 'the time');
	pg_assert_true(in_array('scale=320:180:flags=bicubic,setsar=1', $frame, true), 'the width and the height as shown');
	pg_assert_same('file:/c/1/320-x.webp.tmp1png', end($frame), 'the PNG');

	pg_assert_same(240, pg_video_frame_height(320, array('width' => 768, 'height' => 576)), 'height from the shown size');
	pg_assert_same(569, pg_video_frame_height(320, array('width' => 1080, 'height' => 1920)), 'upright, rounded');
	pg_assert_same(320, pg_video_frame_height(320, array('width' => 0, 'height' => 0)), 'no size: square');
}

function test_video_sweep_names()
{
	$now = 1760000000;
	$source = array('mtime' => 1750000000, 'size' => 4321, 'extension' => 'mp4');
	$current = pg_video_signature($source['mtime'], $source['size']);
	$old = pg_video_signature($source['mtime'] - 5, $source['size']);

	$entries = array(
		'320-' . $current . '.webp'              => $now - 10,
		'video-' . $current . '.json'            => $now - 10,
		'960-' . $current . '.webp.skip'         => $now - 10,
		'320-' . $old . '.webp'                  => $now - 10,
		'video-' . $old . '.json'                => $now - 10,
		'video-' . $old . '.json.skip'           => $now - 10,
		'480-' . $old . '.webp.try'              => $now - 10,
		'320-' . $current . '.webp.lock'         => $now - 7200,
		'video-' . $current . '.json.lock'       => $now - 10,
		'320-' . $current . '.webp.tmp42png'     => $now - 7200,
		'readme.txt'                             => $now - 99999,
	);

	pg_assert_same(array(
		'320-' . $old . '.webp',
		'video-' . $old . '.json',
		'video-' . $old . '.json.skip',
		'480-' . $old . '.webp.try',
		'320-' . $current . '.webp.lock',
		'320-' . $current . '.webp.tmp42png',
	), pg_image_derivative_stale_entries($entries, $source, $now), 'old signatures and dead locks go, current frames and facts stay');

	pg_assert_same(array_keys($entries), pg_image_derivative_stale_entries($entries, null, $now), 'everything when the video is gone');
}

function test_video_purge_takes_the_folder()
{
	$root = sys_get_temp_dir() . '/pgvfpurge' . bin2hex(random_bytes(4));
	$directory = $root . '/cache/img';
	mkdir($directory . '/12', 0755, true);
	file_put_contents($directory . '/12/320-0123456789ab.webp', 'x');
	file_put_contents($directory . '/12/video-0123456789ab.json', '{}');

	pg_assert_true(pg_image_derivative_purge($directory), 'purged');
	pg_assert_true(!is_dir($directory . '/12'), 'the frame and the facts went with the folder');

	foreach (pg_image_derivative_set_aside($directory) as $aside) {
		pg_image_derivative_remove_tree($aside, microtime(true) + 5);
	}

	@rmdir($root . '/cache');
	@rmdir($root);
}

function test_video_length_label()
{
	pg_assert_same('', pg_video_length_label(0), 'no length: nothing');
	pg_assert_same('0:01', pg_video_length_label(400), 'under a second reads one');
	pg_assert_same('0:42', pg_video_length_label(42000), 'seconds');
	pg_assert_same('0:43', pg_video_length_label(42500), 'rounded');
	pg_assert_same('12:05', pg_video_length_label(725000), 'minutes');
	pg_assert_same('59:59', pg_video_length_label(3599000), 'under an hour');
	pg_assert_same('1:03:20', pg_video_length_label(3800000), 'from an hour on');
}

function test_video_length_spoken()
{
	pg_assert_same('', pg_video_length_spoken(0), 'no length: nothing');
	pg_assert_same('Length: 42 seconds', pg_video_length_spoken(42000), 'seconds');
	pg_assert_same('Length: 1 minute 3 seconds', pg_video_length_spoken(63000), 'a minute and seconds');
	pg_assert_same('Length: 1 hour 3 minutes', pg_video_length_spoken(3780000), 'no zero part said');
	pg_assert_same('Length: 2 hours 1 second', pg_video_length_spoken(7201000), 'hours and a second');
}

function test_video_panel_thumb_url()
{
	pg_assert_same('/v.mp4', pg_image_panel_thumb_url('/v.mp4'), 'a video without frames: as it is');
	pg_assert_same('/v.mp4?v=9&w=320&f=webp', pg_image_panel_thumb_url('/v.mp4?v=9', true), 'an MP4\'s frame');
	pg_assert_same('/a/V.WEBM?w=320&f=webp', pg_image_panel_thumb_url('/a/V.WEBM', true), 'a WebM, any case');
	pg_assert_same('/v.m4v?w=320&f=webp#t', pg_image_panel_thumb_url('/v.m4v#t', true), 'an M4V, the fragment last');
	pg_assert_same('/v.mov', pg_image_panel_thumb_url('/v.mov', true), 'a MOV gets no frame');
	pg_assert_same('/p.jpg?w=320&f=webp', pg_image_panel_thumb_url('/p.jpg', true), 'a picture as before');
	pg_assert_same('/v.mp4?f=original', pg_image_panel_thumb_url('/v.mp4?f=original', true), 'a format already asked for');
}

function test_video_list_details_without_a_video()
{
	$details = pg_video_list_details('photo.jpg', 4);
	pg_assert_same(false, $details['video'], 'a picture is no video');
	pg_assert_same(false, $details['frame'], 'and asks for no frame');

	$details = pg_video_list_details('clip.mp4', 5, true);
	pg_assert_same(true, $details['video'], 'an MP4 by its name');
	pg_assert_same(false, $details['frame'], 'a form or comment upload gets no frame');
	pg_assert_same('', $details['length_label'], 'and no length');
}

function test_video_facts_kept_reads_only()
{
	$root = sys_get_temp_dir() . '/pgvfkept' . bin2hex(random_bytes(4));
	$directory = $root . '/cache/img';
	mkdir($directory, 0755, true);
	$video = $root . '/a.webm';
	file_put_contents($video, "\x1A\x45\xDF\xA3" . str_repeat("\0", 60) . 'webm');

	pg_assert_same(null, pg_video_facts_kept($video, 7, $directory), 'not read yet: none');
	pg_assert_true(!is_dir($directory . '/7'), 'and nothing written');

	$signature = pg_video_signature(filemtime($video), filesize($video));
	mkdir($directory . '/7');
	$facts = array('ms' => 42000, 'width' => 640, 'height' => 360, 'video' => 'vp9', 'audio' => 'opus');
	file_put_contents($directory . '/7/' . pg_video_facts_file_name($signature), json_encode($facts));
	pg_assert_same($facts, pg_video_facts_kept($video, 7, $directory), 'read by the first frame: kept');

	pg_image_derivative_remove_tree($root, microtime(true) + 5);
}

/**
 * A real video written by this host's ffmpeg from its test sources; ''
 * where ffmpeg or the encoders are not here.
 *
 * @param string $binary
 * @param string $out
 * @param array  $codecs video, audio
 * @param array  $more   arguments before the output
 * @return bool
 */
function video_frame_test_make($binary, $out, $codecs, $more = array())
{
	$run = pg_ffmpeg_run($binary, array_merge(
		array('-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
			'-f', 'lavfi', '-i', 'testsrc2=s=64x36:r=10:d=3', '-f', 'lavfi', '-i', 'sine=d=3',
			'-c:v', $codecs[0], '-pix_fmt', 'yuv420p', '-c:a', $codecs[1], '-shortest'),
		$more,
		array($out)), 30);

	return ($run['code'] === 0) && is_file($out);
}

// Where this host has ffmpeg with the encoders and writes WebP: an MP4 and
// a WebM read for their facts and frame, a turned MP4, a broken one.
function test_video_frame_real()
{
	$binary = pg_ffmpeg_binary();
	$have = ($binary !== '') ? pg_ffmpeg_encoders(pg_ffmpeg_run($binary, array('-hide_banner', '-encoders'), 20)['out']) : array();

	if (!$have || (pg_image_format_writer('webp') === '')) {
		pg_assert_true(true, 'no ffmpeg or no WebP writer here');

		return;
	}

	$root = sys_get_temp_dir() . '/pgvfreal' . bin2hex(random_bytes(4));
	$directory = $root . '/cache/img';
	mkdir($directory, 0755, true);

	$cases = array(
		'mp4'  => array(array('libx264', 'aac'), 'h264', 'aac'),
		'webm' => array(array('libvpx-vp9', 'libopus'), 'vp9', 'opus'),
	);
	$key = 0;

	foreach ($cases as $format => $case) {
		$key++;
		$video = $root . '/a.' . $format;

		if (array_diff($case[0], $have) || !video_frame_test_make($binary, $video, $case[0])) {
			pg_assert_true(true, $format . ': its encoders are not here');
			continue;
		}

		$state = pg_video_facts_state($video, $key, $directory);
		pg_assert_same('facts', $state['status'], $format . ' facts read');
		pg_assert_true(abs($state['facts']['ms'] - 3000) <= 100, $format . ' length about 3 s');
		pg_assert_same(array(64, 36, $case[1], $case[2]), array($state['facts']['width'], $state['facts']['height'], $state['facts']['video'], $state['facts']['audio']), $format . ' size and codecs');

		$signature = pg_video_signature(filemtime($video), filesize($video));
		pg_assert_true(is_file($directory . '/' . $key . '/video-' . $signature . '.json'), $format . ' facts kept');
		pg_assert_same($state['facts'], pg_video_facts_kept($video, $key, $directory), $format . ' a list reads the kept facts');

		$frame = pg_video_frame($video, $key, 320, $directory);
		pg_assert_same('frame', $frame['status'], $format . ' frame made');
		pg_assert_same(64, $frame['width'], $format . ' never wider than the video');
		pg_assert_same($directory . '/' . $key . '/64-' . $signature . '.webp', $frame['path'], $format . ' frame name');

		$size = @getimagesize($frame['path']);
		pg_assert_same(array(64, 36, IMAGETYPE_WEBP), is_array($size) ? array($size[0], $size[1], $size[2]) : null, $format . ' frame is a WebP of the video\'s size');
		pg_assert_same(array(), array_values(preg_grep('/\.(lock|try|skip)$|\.tmp/', scandir($directory . '/' . $key))), $format . ' nothing left behind');
		pg_assert_same($frame, pg_video_frame($video, $key, 320, $directory), $format . ' second request answered from the cache');
	}

	// A video turned by its display matrix: the facts and the frame upright.
	$turned = $root . '/r.mp4';

	if (is_file($root . '/a.mp4') && (pg_ffmpeg_run($binary, array('-nostdin', '-hide_banner', '-loglevel', 'error', '-y', '-display_rotation', '90', '-i', $root . '/a.mp4', '-c', 'copy', $turned), 30)['code'] === 0)) {
		$facts = pg_video_facts_state($turned, 'turned', $directory)['facts'];
		pg_assert_same(array(36, 64), array($facts['width'], $facts['height']), 'turned: facts upright');

		$frame = pg_video_frame($turned, 'turned', 0, $directory);
		$size = ($frame['status'] === 'frame') ? @getimagesize($frame['path']) : false;
		pg_assert_same(array(36, 64), is_array($size) ? array($size[0], $size[1]) : null, 'turned: frame upright');
	} else {
		pg_assert_true(true, 'this ffmpeg does not turn a copy');
	}

	if (is_file($root . '/a.mp4')) {
		// Pixels twice as wide as tall: the frame as a player shows it.
		$wide = $root . '/wide.mp4';

		if (pg_ffmpeg_run($binary, array('-nostdin', '-hide_banner', '-loglevel', 'error', '-y', '-i', $root . '/a.mp4', '-vf', 'setsar=2', '-c:v', 'libx264', '-an', $wide), 30)['code'] === 0) {
			$frame = pg_video_frame($wide, 'wide', 0, $directory);
			$size = ($frame['status'] === 'frame') ? @getimagesize($frame['path']) : false;
			pg_assert_same(array(128, 36), is_array($size) ? array($size[0], $size[1]) : null, 'SAR 2: frame as shown');
		}

		// One picture under twelve seconds of sound (a song with its
		// cover): nothing at 1 s, so the frame is the one at 0.
		$still = $root . '/still.mp4';

		if (pg_ffmpeg_run($binary, array('-nostdin', '-hide_banner', '-loglevel', 'error', '-y',
			'-f', 'lavfi', '-i', 'testsrc2=s=64x36:r=10:d=0.1', '-f', 'lavfi', '-i', 'sine=d=12', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', $still), 30)['code'] === 0) {
			pg_assert_same('frame', pg_video_frame($still, 'still', 320, $directory)['status'], 'a picture shorter than the frame time: its first frame');
		}
	}

	// An MP4's first box over nothing a demuxer reads: none, with a .skip.
	$broken = $root . '/broken.mp4';
	file_put_contents($broken, "\0\0\0\x18ftypisom\0\0\x02\0isomiso2" . str_repeat("\0", 200));
	pg_assert_same('none', pg_video_frame($broken, 'broken', 320, $directory)['status'], 'broken: no frame');
	$signature = pg_video_signature(filemtime($broken), filesize($broken));
	pg_assert_true(is_file($directory . '/broken/video-' . $signature . '.json.skip'), 'broken: skip kept');
	pg_assert_same(null, pg_video_facts_state($broken, 'broken', $directory)['facts'], 'broken: not read again');

	// A file named .mp4 whose bytes are no MP4 never reaches ffmpeg.
	$named = $root . '/named.mp4';
	file_put_contents($named, 'not a video');
	pg_assert_same('none', pg_video_frame($named, 'named', 320, $directory)['status'], 'bytes not MP4 or WebM: none');
	pg_assert_true(!is_dir($directory . '/named'), 'and nothing written');

	pg_image_derivative_remove_tree($root, microtime(true) + 10);
}

// The codec warning (VF5): a video or sound codec outside what browsers play.
function test_video_codec_warning()
{
	$facts = array('ms' => 3000, 'width' => 64, 'height' => 36, 'video' => 'h264', 'audio' => 'aac');

	foreach (array(array('h264', 'aac'), array('vp8', 'vorbis'), array('vp9', 'opus'), array('av1', ''), array('h264', 'mp3'), array('h264', 'flac'), array('vp9', 'flac')) as $pair) {
		pg_assert_same('', pg_video_codec_warning(array_merge($facts, array('video' => $pair[0], 'audio' => $pair[1]))), $pair[0] . '/' . $pair[1] . ': played');
	}

	pg_assert_same('Most browsers cannot play this video (HEVC). Save it as an H.264 MP4 or a WebM.',
		pg_video_codec_warning(array_merge($facts, array('video' => 'hevc'))), 'a video codec');
	pg_assert_same('Most browsers cannot play this video (PRORES, PCM_S16LE). Save it as an H.264 MP4 or a WebM.',
		pg_video_codec_warning(array_merge($facts, array('video' => 'prores', 'audio' => 'pcm_s16le'))), 'both wrong: both named');
	pg_assert_same('Most browsers cannot play this video\'s sound (AC3).',
		pg_video_codec_warning(array_merge($facts, array('audio' => 'ac3'))), 'the sound alone');
	pg_assert_same('', pg_video_codec_warning(null), 'nothing read: nothing said');
	pg_assert_same('', pg_video_codec_warning(array()), 'no facts: nothing said');
}

// A file that is no MP4, WebM or MOV is never read for the warning.
function test_video_upload_warning_skips_other_files()
{
	pg_assert_same('', pg_video_upload_warning('/nowhere/photo.jpg', 1), 'a picture');
	pg_assert_same('', pg_video_upload_warning('/nowhere/film.avi', 1), 'a video of another kind');
	pg_assert_same('', pg_video_upload_warning('/nowhere/clip.mov', 1), 'a QuickTime file that is not there');
}

// The upload's answer carries the warning; the file is written first.
function test_video_upload_warning_in_the_answer()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_upload.php');
	$insert = strpos($source, 'pg_file_record_new($file_path');
	$warning = strpos($source, 'pg_video_upload_warning($file_path, (int) $file_id)');

	pg_assert_true(($insert !== false) && ($warning !== false) && ($warning > $insert), 'read after the file is kept and listed');
	pg_assert_true(strpos($source, "\$answer['warning'] = \$codec_warning;") !== false, 'a warning, never a refusal');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_true(strpos($screen, 'if (response.warning) { codecWarnings.push(') !== false, 'the screen keeps each file\'s warning');
	pg_assert_true(strpos($screen, '<i class="bi bi-exclamation-triangle flex-shrink-0" aria-hidden="true"></i>') !== false, 'drawn on the file\'s own line');
}

// Where this host has ffmpeg: a real HEVC MP4 and an H.264 MP4 with AC-3
// sound give their warnings, an H.264 MP4 with AAC none.
function test_video_upload_warning_real()
{
	$binary = pg_ffmpeg_binary();
	$have = ($binary !== '') ? pg_ffmpeg_encoders(pg_ffmpeg_run($binary, array('-hide_banner', '-encoders'), 20)['out']) : array();

	if (!$have || !pg_video_list_frames()) {
		pg_assert_true(true, 'no ffmpeg that reads clips here');

		return;
	}

	$root = sys_get_temp_dir() . '/pgvfwarn' . bin2hex(random_bytes(4));
	$directory = $root . '/cache/img';
	mkdir($directory, 0755, true);

	$cases = array(
		'good' => array(array('libx264', 'aac'), ''),
		'hevc' => array(array('libx265', 'aac'), 'Most browsers cannot play this video (HEVC). Save it as an H.264 MP4 or a WebM.'),
		'ac3'  => array(array('libx264', 'ac3'), 'Most browsers cannot play this video\'s sound (AC3).'),
	);

	foreach ($cases as $name => $case) {
		$video = $root . '/' . $name . '.mp4';

		if (array_diff($case[0], $have) || !video_frame_test_make($binary, $video, $case[0])) {
			pg_assert_true(true, $name . ': its encoders are not here');
			continue;
		}

		pg_assert_same($case[1], pg_video_upload_warning($video, $name, $directory), $name . ': the warning');
		pg_assert_true(pg_video_facts_kept($video, $name, $directory) !== null, $name . ': facts kept for the lists');

		// The same film as an iPhone names it.
		rename($video, $root . '/IMG_' . $name . '.MOV');
		pg_assert_same($case[1], pg_video_upload_warning($root . '/IMG_' . $name . '.MOV', 'mov-' . $name, $directory), $name . ': the warning for a .MOV');
		pg_assert_false(is_dir($directory . '/mov-' . $name), $name . ': nothing kept for a .MOV');
	}

	pg_image_derivative_remove_tree($root, microtime(true) + 5);
}

// A File Manager tile draws a video's frame across the tile, cut to it, as
// the picker does: a portrait frame drawn at its own narrow width put the
// length pill, set from the right past the access badge, half off its left
// edge and the play mark over most of it.
function test_video_tile_frame_fills_the_tile()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_true(strpos($screen, '.explorer-item .video-thumb .item-thumb { width: calc(var(--pg-tile) - 20px); }') !== false, 'the frame takes the tile\'s width');
}

// Every encode slot taken by other frames (a list asks for six at once, a
// server has two slots): the request waits for one rather than answering
// 503 at once, which an img takes as an error and a list as no frame.
function test_video_frame_waits_for_a_slot()
{
	$binary = pg_ffmpeg_binary();
	$have = ($binary !== '') ? pg_ffmpeg_encoders(pg_ffmpeg_run($binary, array('-hide_banner', '-encoders'), 20)['out']) : array();

	if (!$have || (pg_image_format_writer('webp') === '') || !in_array('libx264', $have, true)) {
		pg_assert_true(true, 'no ffmpeg with libx264 or no WebP writer here');

		return;
	}

	$root = sys_get_temp_dir() . '/pgvfwait' . bin2hex(random_bytes(4));
	$directory = $root . '/cache/img';
	mkdir($directory, 0755, true);
	$video = $root . '/a.mp4';

	if (!video_frame_test_make($binary, $video, array('libx264', 'aac'))) {
		pg_assert_true(true, 'the clip could not be made here');

		return;
	}

	$slots = array();

	for ($slot = 0; $slot < pg_image_encode_slot_count(); $slot++) {
		$slots[] = pg_image_encode_slot_take($directory);
	}

	pg_assert_same('busy', pg_video_frame($video, 1, 320, $directory)['status'], 'every slot taken: busy');
	pg_assert_same('busy', pg_video_frame_waited($video, 1, 320, $directory, 0)['status'], 'no time to wait: busy');

	$pauses = 0;
	$frame = pg_video_frame_waited($video, 1, 320, $directory, 5000, function ($ms) use (&$slots, &$pauses) {
		$pauses++;

		// The other frames are done after a while.
		foreach ($slots as $slot) {
			if ($slot) {
				pg_image_encode_slot_release($slot);
			}
		}
		$slots = array();
	});

	pg_assert_same('frame', $frame['status'], 'made once a slot is free');
	pg_assert_same(1, $pauses, 'one pause');

	$pauses = 0;
	pg_video_frame_waited($root . '/none.mp4', 2, 320, $directory, 5000, function ($ms) use (&$pauses) { $pauses++; });
	pg_assert_same(0, $pauses, 'no frame to be had: no wait');

	// A cache folder that cannot be written is busy for good: no wait.
	$blocked = $root . '/blocked';
	file_put_contents($blocked, '');
	$pauses = 0;
	pg_assert_same('busy', pg_video_frame_waited($video, 3, 320, $blocked, 5000, function ($ms) use (&$pauses) { $pauses++; })['status'], 'unwritable cache: busy');
	pg_assert_same(0, $pauses, 'and answered at once');

	pg_image_derivative_remove_tree($root, microtime(true) + 10);
}

// The picker's length pill sits in the lower right corner, moved left of
// the lock only where a lock is drawn: it kept the lock's place on every
// public file and floated 2rem off the corner.
function test_video_picker_length_beside_the_lock_only()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_picker.js');

	pg_assert_true(preg_match('/\.pg-picker-thumb\.is-ready \.pg-picker-length \{[^}]*right: 0\.35rem;/', $css) === 1, 'in the corner');
	pg_assert_true(preg_match('/\.pg-picker-thumb\.has-lock\.is-ready \.pg-picker-length \{\s*right: 2rem;\s*\}/', $css) === 1, 'left of a lock');
	pg_assert_true(strpos($js, "thumb.classList.add('has-lock');") !== false, 'the thumb says it holds a lock');
}
