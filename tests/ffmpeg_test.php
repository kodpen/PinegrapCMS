<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the host's ffmpeg (includes/fn/ffmpeg.php): where it is looked
 * for, the call without a shell and its time limit, the probe and the
 * argument list a video's copy is written with (through a stand-in ffmpeg
 * script), the sound's gain ramps, the mix plan twinned with the editor's
 * M.mixPlan() under PHP and Node, and a real MP4 and WebM where this host
 * has ffmpeg.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');

/**
 * A stand-in ffmpeg in a folder of its own: it writes each argument on a
 * line of args.log beside it, answers -version and -encoders (H.264 and
 * AAC only), sleeps on "sleep", and, given -f, writes an MP4's first
 * box to the file named last.
 *
 * @return string the script, '' where it cannot run here
 */
function ffmpeg_test_fake()
{
	if ((DIRECTORY_SEPARATOR === '\\') || !pg_ffmpeg_allowed() || !is_file('/bin/sh')) {
		return '';
	}

	$dir = sys_get_temp_dir() . '/pgffmpeg' . bin2hex(random_bytes(4));
	@mkdir($dir, 0700);
	$script = $dir . '/ffmpeg';
	file_put_contents($script, "#!/bin/sh\n"
		. "for a in \"\$@\"; do printf '%s\\n' \"\$a\"; done >> \"\$(dirname \"\$0\")/args.log\"\n"
		. "case \"\$*\" in\n"
		. "  *-version*) echo 'ffmpeg version 9.9-test Copyright (c) 2000-2026'; exit 0 ;;\n"
		. "  *-encoders*) printf ' V....D libx264              H.264\\n A....D aac                  AAC\\n'; exit 0 ;;\n"
		. "  sleep) sleep 5; exit 0 ;;\n"
		. "  *' -f '*) ;;\n"
		. "  *) exit 0 ;;\n"
		. "esac\n"
		. "for last in \"\$@\"; do :; done\n"
		. "printf '\\000\\000\\000\\030ftypisom' > \"\${last#file:}\"\n");
	chmod($script, 0700);

	return $script;
}

/**
 * The stand-in's folder removed.
 *
 * @param string $script
 */
function ffmpeg_test_fake_clear($script)
{
	foreach ((array) glob(dirname($script) . '/*') as $file) {
		@unlink($file);
	}

	@rmdir(dirname($script));
}

// PATH's folders first, then the usual ones; a relative entry is never
// used, each name once.
function test_ffmpeg_candidates()
{
	$list = pg_ffmpeg_candidates('/opt/x/bin:bin:/usr/bin:', false);

	pg_assert_same('/opt/x/bin/ffmpeg', $list[0], 'PATH first');
	pg_assert_false(in_array('bin/ffmpeg', $list, true), 'a relative folder is left out');
	pg_assert_same(1, count(array_keys($list, '/usr/bin/ffmpeg', true)), 'each once');
	pg_assert_true(in_array('/usr/local/bin/ffmpeg', $list, true), 'the usual folders');
	pg_assert_same(array('C:\\ffmpeg\\bin\\ffmpeg.exe'), pg_ffmpeg_candidates('C:\\ffmpeg\\bin;.\\x', true), 'Windows');
}

// The encoders an -encoders list names.
function test_ffmpeg_encoders()
{
	$list = "Encoders:\n V..... = Video\n ------\n V....D libx264              libx264 H.264\n A....D aac                  AAC\n V.S..D libvpx-vp9           VP9\n";

	pg_assert_same(array('libx264', 'aac', 'libvpx-vp9'), pg_ffmpeg_encoders($list), 'names');
}

// Straight ramps between the corners, in the sound's own time.
function test_ffmpeg_gain_expr()
{
	pg_assert_same('if(lt(t,2),0.8+0*(t-0)/2,0.8)', pg_ffmpeg_gain_expr(array(array(500, 0.8), array(2500, 0.8)), 500), 'a flat gain');
	pg_assert_same('if(lt(t,0.5),0+1*(t-0)/0.5,if(lt(t,2),1+0*(t-0.5)/1.5,1))', pg_ffmpeg_gain_expr(array(array(1000, 0), array(1500, 1), array(3000, 1)), 1000), 'a fade in');
	pg_assert_same('0', pg_ffmpeg_gain_expr(array(), 0), 'no corner');
}

// The argument list: each input read through file and pipe only, every
// path as file:, the format's codecs, the sound mixed or left out.
function test_ffmpeg_video_args()
{
	$set = array('format' => 'mp4', 'w' => 640, 'h' => 360, 'fps' => 30, 'bitrate' => 691200, 'ms' => 2500);
	$mix = array(
		array('path' => 'file:/f/a.mp3', 'when' => 500, 'offset' => 1000, 'dur' => 2000, 'gains' => array(array(500, 0.8), array(2500, 0.8))),
		array('path' => 'file:/f/b.wav', 'when' => 0, 'offset' => 0, 'dur' => 1500, 'gains' => array(array(0, 0), array(300, 0.5), array(1500, 0.5))),
	);
	$args = pg_ffmpeg_video_args($set, '/tmp/frames', $mix, '/f/out.tmp');
	$inputs = array_keys($args, '-i', true);

	pg_assert_same(3, count($inputs), 'the frames and two sounds');

	foreach ($inputs as $at) {
		pg_assert_true(strpos($args[$at + 1], 'file:') === 0, 'a path as file: ' . $args[$at + 1]);
		pg_assert_same('file,pipe', $args[array_search('-protocol_whitelist', array_slice($args, 0, $at, true), true) + 1], 'the whitelist before ' . $args[$at + 1]);
	}

	pg_assert_same(3, count(array_keys($args, '-protocol_whitelist', true)), 'one whitelist per input');
	pg_assert_same('file:/tmp/frames/f%05d.png', $args[$inputs[0] + 1], 'the numbered frames');
	pg_assert_same('file:/f/out.tmp', end($args), 'the file written');
	pg_assert_contains('-c:v libx264 -profile:v baseline', implode(' ', $args), 'H.264 Constrained Baseline');
	pg_assert_contains('-c:a aac -b:a 128000 -ar 48000 -ac 2', implode(' ', $args), 'AAC 128 kbit/s, 48 kHz stereo');
	pg_assert_contains('-movflags +faststart', implode(' ', $args), 'the index first');
	pg_assert_contains('-ss 1 -t 2 -i file:/f/a.mp3', implode(' ', $args), 'the sound cut');
	pg_assert_contains('adelay=500|500', implode(' ', $args), 'the sound placed');
	pg_assert_contains('amix=inputs=2:dropout_transition=0,volume=2[aout]', implode(' ', $args), 'mixed by sum');
	pg_assert_contains('-t 2.5', implode(' ', $args), 'the length');
	pg_assert_contains('-g 60', implode(' ', $args), 'a key frame every 2 s');

	$webm = implode(' ', pg_ffmpeg_video_args(array('format' => 'webm') + $set, '/tmp/frames', array(), '/f/out.tmp'));

	pg_assert_contains('-c:v libvpx-vp9', $webm, 'VP9');
	pg_assert_contains('-map 0:v -an', $webm, 'no sound');
	pg_assert_false(strpos($webm, 'libopus') !== false, 'no sound codec without a sound');
	pg_assert_same(null, pg_ffmpeg_video_args(array('format' => 'gif') + $set, '/tmp/frames', array(), '/f/out.tmp'), 'not a video');
}

// The call: no shell between (a name with a quote is one argument), its
// exit code, and a run past its time killed.
function test_ffmpeg_run_fake()
{
	$fake = ffmpeg_test_fake();

	if ($fake === '') {
		pg_assert_true(true, 'no shell script runs here');

		return;
	}

	$run = pg_ffmpeg_run($fake, array('-version'), 5);

	pg_assert_same(0, $run['code'], 'exit code');
	pg_assert_contains('ffmpeg version 9.9-test', $run['out'], 'its output');

	@unlink(dirname($fake) . '/args.log');
	pg_ffmpeg_run($fake, array("a b'; touch x", '$(id)'), 5);
	pg_assert_same("a b'; touch x\n\$(id)\n", (string) @file_get_contents(dirname($fake) . '/args.log'), 'each argument as given, no shell');
	pg_assert_false(is_file(dirname($fake) . '/x'), 'nothing run from an argument');

	$start = microtime(true);
	$run = pg_ffmpeg_run($fake, array('sleep'), 0.5);

	pg_assert_true($run['timeout'], 'killed at its limit');
	pg_assert_same(-1, $run['code'], 'no exit code');
	pg_assert_true(microtime(true) - $start < 3, 'it did not wait for the end');

	ffmpeg_test_fake_clear($fake);
}

// The probe through the stand-in: the version line, the format whose
// encoders are listed made, the other not even tried; its files cleared.
function test_ffmpeg_probe_fake()
{
	$fake = ffmpeg_test_fake();

	if ($fake === '') {
		pg_assert_true(true, 'no shell script runs here');

		return;
	}

	$before = glob(PG_FUNCTIONS_DIR . '/data/temp/ffmpeg_probe_*');
	$can = pg_ffmpeg_probe($fake);
	$log = (string) file_get_contents(dirname($fake) . '/args.log');

	pg_assert_same(array('mp4' => true, 'webm' => false, 'engine' => 'ffmpeg version 9.9-test'), $can, 'MP4 only');
	pg_assert_contains("-protocol_whitelist\nfile,pipe\n-f\nimage2", $log, 'the probe uses the copy\'s argument list');
	pg_assert_false(strpos($log, 'libvpx-vp9') !== false, 'WebM not tried without its encoders');
	pg_assert_same($before, glob(PG_FUNCTIONS_DIR . '/data/temp/ffmpeg_probe_*'), 'the probe\'s folder cleared');

	// Found on PATH.
	$path = (string) getenv('PATH');
	putenv('PATH=' . dirname($fake) . ':' . $path);
	pg_assert_same($fake, pg_ffmpeg_binary(), 'the binary on PATH');
	putenv('PATH=' . $path);

	ffmpeg_test_fake_clear($fake);
}

// The mix plan twins M.soundList() and M.mixPlan() on a shared fixture;
// an address the server cannot tell is its own leaves the row to a panel.
function test_ffmpeg_mix_plan_twin()
{
	$cases = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/picture_language/mix.json'), true);
	$plain = function ($plan) {
		return json_decode((string) json_encode(array_map(function ($p) {
			unset($p['file']);

			return $p;
		}, (array) $plan)), true);
	};
	$numbers = function ($v) use (&$numbers) {
		return is_array($v) ? array_map($numbers, $v) : (is_int($v) ? (float) $v : $v);
	};

	foreach ($cases as $case) {
		pg_assert_same($numbers($case['want']), $numbers($plain(pg_picture_tr_mix_plan(array('sounds' => $case['sounds']), $case['total']))), 'PHP: ' . $case['name']);
	}

	$plan = pg_picture_tr_mix_plan(array('sounds' => $cases[0]['sounds']), $cases[0]['total']);
	pg_assert_same(7, $plan[0]['file'], 'the sound\'s file');
	pg_assert_same(null, pg_picture_tr_mix_plan(array('sounds' => array(array('id' => 'x', 'src' => 'https://example.com/a.mp3', 'length' => 1000, 'to' => 1000))), 1000), 'an address');
	pg_assert_same(array(), pg_picture_tr_mix_plan(array('layers' => array()), 1000), 'no sound');

	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'Node is not installed here');

		return;
	}

	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var cases = require(' . json_encode(dirname(__FILE__) . '/fixtures/picture_language/mix.json') . ');' . "\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { return M.mixPlan(M.soundList({ sounds: c.sounds }, ""), c.total); })));' . "\n";
	$file = tempnam(sys_get_temp_dir(), 'pgmix');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$node = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	pg_assert_true(is_array($node), 'the model ran: ' . implode("\n", $out));

	foreach ($cases as $i => $case) {
		pg_assert_same($numbers($case['want']), $numbers(is_array($node) ? $node[$i] : 'none'), 'Node: ' . $case['name']);
	}
}

// Where this host has ffmpeg with the encoders: an MP4 and a WebM of two
// frames and two sounds come out as the format's bytes.
function test_ffmpeg_real_video()
{
	$binary = pg_ffmpeg_binary();
	$have = ($binary !== '') ? pg_ffmpeg_encoders(pg_ffmpeg_run($binary, array('-hide_banner', '-encoders'), 20)['out']) : array();

	if (!$have) {
		pg_assert_true(true, 'no ffmpeg here');

		return;
	}

	$dir = sys_get_temp_dir() . '/pgffreal' . bin2hex(random_bytes(4));
	@mkdir($dir, 0700);
	file_put_contents($dir . '/f00000.png', pg_ffmpeg_fixture_png(32, 18, array(255, 0, 0)));
	file_put_contents($dir . '/f00001.png', pg_ffmpeg_fixture_png(32, 18, array(0, 0, 255)));
	file_put_contents($dir . '/a.wav', pg_ffmpeg_fixture_wav(300));
	$mix = array(
		array('path' => 'file:' . $dir . '/a.wav', 'when' => 0, 'offset' => 0, 'dur' => 300, 'gains' => array(array(0, 0), array(100, 1), array(300, 1))),
		array('path' => 'file:' . $dir . '/a.wav', 'when' => 100, 'offset' => 100, 'dur' => 100, 'gains' => array(array(100, 0.5), array(200, 0.5))),
	);

	foreach (pg_ffmpeg_codecs() as $format => $codecs) {
		if (array_diff($codecs, $have)) {
			pg_assert_true(true, $format . ': its encoders are not here');
			continue;
		}

		$out = $dir . '/out.' . $format;
		$set = array('format' => $format, 'w' => 32, 'h' => 18, 'fps' => 10, 'bitrate' => 250000, 'ms' => 200);

		pg_assert_same('', pg_ffmpeg_video($binary, $set, $dir, $mix, $out), $format . ' written');
		pg_assert_same($format, pg_image_editor_animation_type((string) @file_get_contents($out)), $format . ' bytes');
	}

	foreach ((array) glob($dir . '/*') as $file) {
		@unlink($file);
	}

	@rmdir($dir);
}
