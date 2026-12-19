<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a translated animation made by the server over several runs
 * (includes/fn/picture_server_frames.php) and its frames painted by
 * includes/fn/image_draw.php: the frames a save makes, as the editor's
 * animJob() counts them (PHP and Node on a shared fixture), the limits, the
 * tiles and the maps that move them, the verdict, the runs that keep the
 * encoder between them, the folder per row, the queue's switch for the
 * server's job, a video clip's frames read and drawn. Painting is tested
 * only where Imagick is loaded.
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
 * A server that draws shapes and text.
 *
 * @return array
 */
function picture_frames_can()
{
	return array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => false, 'pictures' => array(), 'paused' => 0, 'engine' => 'test');
}

/**
 * Two scenes of 1 s with a fade between them: a red square sliding right
 * in the first, a blue text typed in the second.
 *
 * @return array
 */
function picture_frames_doc()
{
	return array('v' => 1, 'artboard' => array('width' => 200, 'height' => 100, 'background' => '#ffffff'),
		'motion' => array('duration' => 1000), 'scene' => 's1',
		'layers' => array(
			array('id' => 'a', 'type' => 'rect', 'x' => 10, 'y' => 10, 'w' => 40, 'h' => 40, 'color' => '#ff0000', 'fill' => 'solid', 'stroke' => 0,
				'anim' => array('keys' => array(array('t' => 0, 'x' => 0, 'y' => 0), array('t' => 1000, 'x' => 100, 'y' => 0, 'ease' => 'linear')))),
		),
		'scenes' => array(
			array('id' => 's1', 'transition' => array('kind' => 'fade', 'ms' => 400)),
			array('id' => 's2', 'duration' => 1000, 'background' => '#000000', 'layers' => array(
				array('id' => 'b', 'type' => 'text', 'text' => 'Hallo', 'font' => 'g:Roboto', 'size' => 20, 'color' => '#0000ff', 'x' => 10, 'y' => 60, 'w' => 100, 'h' => 30,
					'anim' => array('in' => array('kind' => 'type', 'ms' => 1000))),
			)),
		));
}

// The frames a save makes, as animJob() counts them: the artboard at the
// save's edge, every scene at its rate, the repeat and the dithering. The
// fixture is run by the editor's model too.
function test_picture_frames_set_twin()
{
	$cases = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/picture_language/frames.json'), true);

	foreach ($cases as $case) {
		pg_assert_same($case['want'], pg_picture_tr_frames_set($case['doc'], $case['save'], $case['format']), 'PHP: ' . $case['name']);
	}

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
		. 'var cases = require(' . json_encode(dirname(__FILE__) . '/fixtures/picture_language/frames.json') . ');' . "\n"
		. 'var keys = { gif: "gif", png: "apng", webp: "webp", mp4: "mp4", webm: "webm" };' . "\n"
		. 'console.log(JSON.stringify(cases.map(function (c) {' . "\n"
		. '  var set = M.languageAnimSet({ format: keys[c.format], save: c.save });' . "\n"
		. '  if (!set) { return null; }' . "\n"
		. '  var size = M.animSize(M.saveSize(c.doc), set.edge, M.ANIM_FORMATS[set.format].even), ms = M.sceneTotal(c.doc);' . "\n"
		. '  var out = { format: set.format, extension: c.format, w: size.w, h: size.h, count: M.animFrames(ms, set.fps), fps: set.fps, loop: set.loop, dither: set.dither };' . "\n"
		. '  if (M.ANIM_FORMATS[set.format].video) { out.sound = set.sound; out.bitrate = M.animBitrate(size, set.fps); out.ms = ms; }' . "\n"
		. '  return out;' . "\n"
		. '})));' . "\n";
	$file = tempnam(sys_get_temp_dir(), 'pgframes');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$node = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	pg_assert_true(is_array($node), 'the model ran: ' . implode("\n", $out));

	foreach ($cases as $i => $case) {
		pg_assert_same($case['want'], is_array($node) ? $node[$i] : 'none', 'Node: ' . $case['name']);
	}
}

// The limits: frames, and frames times the pixels of one.
function test_picture_frames_fit()
{
	$limits = pg_image_draw_limits();

	pg_assert_true(pg_image_draw_frames_fit(60, 480, 252), 'a usual GIF');
	pg_assert_false(pg_image_draw_frames_fit($limits['frames'] + 1, 10, 10), 'too many frames');
	pg_assert_false(pg_image_draw_frames_fit(400, 1080, 1080), 'too many pixels in all');
	pg_assert_false(pg_image_draw_frames_fit(0, 10, 10), 'no frame');
}

// A tile holds the layer whatever its turn, a text's laid out box with its
// size around it, a stroke's width; it is never cut to the artboard.
function test_picture_frames_tile()
{
	pg_assert_same(array(-12, 8, 34, 24), pg_image_draw_film_tile(array('type' => 'rect', 'x' => -10, 'y' => 10, 'w' => 30, 'h' => 20, 'stroke' => 0)), 'a shape off the artboard');
	pg_assert_same(array(6, 6, 48, 48), pg_image_draw_film_tile(array('type' => 'rect', 'x' => 10, 'y' => 10, 'w' => 40, 'h' => 40, 'stroke' => 2)), 'a stroke');

	$turned = pg_image_draw_film_tile(array('type' => 'line', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 0, 'rot' => 90, 'stroke' => 0));

	pg_assert_same(array(48, -52, 4, 104), $turned, 'turned around its middle');

	$text = pg_image_draw_film_tile(array('type' => 'text', 'x' => 10, 'y' => 20, 'w' => 5, 'h' => 5), array('size' => 20, 'layout' => array('w' => 50, 'h' => 25)));

	pg_assert_same(array(-12, -2, 94, 69), $text, 'a text by its laid out box and size');
}

// The maps: a layer at rest is laid by its tile's corner; a turn and a
// scale keep the layer's centre where its shift puts it; a scene placed
// in a transition is scaled around the middle.
function test_picture_frames_affine_and_place()
{
	$rest = array('x' => 0.0, 'y' => 0.0, 'scale' => 1.0, 'rot' => 0.0);

	pg_assert_same(array(1.0, 0.0, -0.0, 1.0, 5.0, 7.0), pg_image_draw_film_affine($rest, 30, 30, 5, 7), 'at rest: the tile\'s corner');

	$m = pg_image_draw_film_affine(array('x' => 10.0, 'y' => -4.0, 'scale' => 2.0, 'rot' => 90.0), 30, 30, 5, 7);
	$centre = array($m[0] * 25 + $m[2] * 23 + $m[4], $m[1] * 25 + $m[3] * 23 + $m[5]);

	pg_assert_true((abs($centre[0] - 40) < 1e-9) && (abs($centre[1] - 26) < 1e-9), 'the centre moved by the shift alone');
	pg_assert_true((abs($m[0]) < 1e-9) && (abs($m[1] - 2) < 1e-9) && (abs($m[2] + 2) < 1e-9), 'a quarter turn, twice the size');

	pg_assert_same(array(0.5, 0.0, 0.0, 0.5, 35.0, 12.5), pg_image_draw_film_place(array('x' => 10.0, 'y' => 0.0, 'scale' => 0.5), 100, 50), 'a scene zoomed and slid');
}

// A wipe shows a share of the layer's bounds from its side, as the
// editor's wipeRect().
function test_picture_frames_wipe()
{
	$l = array('x' => 10, 'y' => 20, 'w' => 100, 'h' => 50);

	pg_assert_same(array(10.0, 20.0, 25.0, 50.0), pg_image_draw_film_wipe($l, array('side' => 'left', 'f' => 0.25)), 'from the left');
	pg_assert_same(array(85.0, 20.0, 25.0, 50.0), pg_image_draw_film_wipe($l, array('side' => 'right', 'f' => 0.25)), 'from the right');
	pg_assert_same(array(10.0, 20.0, 100.0, 10.0), pg_image_draw_film_wipe($l, array('side' => 'top', 'f' => 0.2)), 'from the top');
	pg_assert_same(array(10.0, 60.0, 100.0, 10.0), pg_image_draw_film_wipe($l, array('side' => 'bottom', 'f' => 0.2)), 'from the bottom');
	pg_assert_same(0.0, pg_image_draw_film_wipe($l, array('side' => 'left', 'f' => -1))[2], 'never below nothing');
}

// The verdict: every scene planned, each layer on a tile, the motion left
// out of the plan; a stroke drawn on, a video clip or a field the twin
// does not hold leaves the document to a browser.
function test_picture_frames_film_verdict()
{
	$film = pg_image_draw_film(picture_frames_doc(), picture_frames_can());

	pg_assert_same('', $film['error'], 'two scenes are planned');
	pg_assert_same(array(200, 100), array($film['width'], $film['height']), 'the artboard');
	pg_assert_same(2, count($film['scenes']), 'both scenes');
	pg_assert_same('#000000', $film['scenes'][1]['background'], 'a closed scene\'s background');
	pg_assert_same(array(30.0, 30.0), array($film['scenes'][0]['layers'][0]['cx'], $film['scenes'][0]['layers'][0]['cy']), 'the centre it moves around');
	pg_assert_false(isset($film['scenes'][0]['layers'][0]['layer']['anim']), 'the motion is not drawn');
	pg_assert_same(array(8, 8), array($film['scenes'][0]['layers'][0]['tile']['x'], $film['scenes'][0]['layers'][0]['tile']['y']), 'the tile\'s corner');

	$doc = picture_frames_doc();
	$doc['layers'][0]['anim']['in'] = array('kind' => 'draw', 'ms' => 500);
	pg_assert_same('motion', pg_image_draw_film($doc, picture_frames_can())['error'], 'a stroke drawn on');

	$doc = picture_frames_doc();
	$doc['scenes'][1]['layers'][] = array('id' => 'v', 'type' => 'video', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10);
	pg_assert_same('motion', pg_image_draw_film($doc, picture_frames_can())['error'], 'a video clip');

	$doc = picture_frames_doc();
	$doc['scenes'][1]['layers'][0]['shadow'] = array('blur' => 4);
	pg_assert_same('text', pg_image_draw_film($doc, picture_frames_can())['error'], 'an effect in a closed scene');

	pg_assert_same('board', pg_image_draw_film(array('v' => 1, 'layers' => array()), picture_frames_can())['error'], 'a photo has no artboard');

	$doc = picture_frames_doc();
	$doc['scenes'][1]['grad'] = array('kind' => 'blobs', 'seed' => 4, 'colors' => array('#ff0000', '#00ff00', '#0000ff'));
	pg_assert_same('board', pg_image_draw_film($doc, picture_frames_can())['error'], 'a closed scene with a gradient ground is left to a browser');

	$doc = picture_frames_doc();
	$doc['artboard']['grad'] = array('kind' => 'linear', 'stops' => array(array('at' => 0, 'color' => '#000000'), array('at' => 1, 'color' => '#ffffff')));
	pg_assert_same('board', pg_image_draw_film($doc, picture_frames_can())['error'], 'the open scene\'s gradient ground is left to a browser');
}

// The server's plan of an animation's language: the words over every
// scene, then the film.
function test_picture_frames_server_plan()
{
	$texts = array(array('id' => 's2:b', 'field' => 'text', 'text' => 'Hello'));
	$drawn = pg_picture_tr_server_plan(picture_frames_doc(), $texts, picture_frames_can(), 0.0, 'en', true);

	pg_assert_same('', $drawn['error'], 'drawn whole');
	pg_assert_same('Hello', $drawn['plan']['scenes'][1]['layers'][0]['layer']['text'], 'the closed scene\'s words put back');
	pg_assert_true(isset($drawn['plan']['doc']['scenes'][1]['layers'][0]['anim']), 'the film keeps the motion to read');
}

// The runs: the samples first, then the frames in order, while the slowest
// frame fits in the budget; the encoder goes from one run to the next as
// the folder keeps it, and the file is whole at the end.
function test_picture_frames_runs()
{
	$dir = sys_get_temp_dir() . '/pgframes' . mt_rand();
	$count = 12;
	$job = array('stamp' => 'abc', 'started' => time(), 'count' => $count, 'next' => 0, 'sampled' => 0,
		'enc' => pg_anim_encoder('gif', array('width' => 4, 'height' => 2, 'fps' => 10)));
	$painted = array();
	$paint = function ($i) use (&$painted) {
		$painted[] = $i;

		return str_repeat(chr(20 * $i) . "\x00\x00\xff", 8);
	};
	$now = 0.0;
	$clock = function () use (&$now) {
		$now += 1.0;

		return $now;
	};

	// Each frame takes a second; the ninth starts at 17 and fits by 18.
	pg_assert_same('', pg_picture_tr_frames_step($job, $paint, 18.0, $clock), 'the first run');
	pg_assert_same(array(0, 2, 3, 5, 6, 8, 9, 11, 0), $painted, 'eight samples, then the first frame');
	pg_assert_same(array(8, 1), array($job['sampled'], $job['next']), 'where it stopped');
	pg_assert_true(pg_picture_tr_frames_write($dir, $job), 'kept');

	$job = pg_picture_tr_frames_read($dir);
	$now = 0.0;
	$painted = array();

	pg_assert_same('', pg_picture_tr_frames_step($job, $paint, 100.0, $clock), 'the next run');
	pg_assert_same(range(1, $count - 1), $painted, 'the frames left, in order');

	$file = pg_anim_encode_end($job['enc']);
	$gd = function_exists('imagecreatefromstring') ? @imagecreatefromstring($file['bytes']) : true;

	pg_assert_same(array($count, 'image/gif'), array($file['frames'], $file['mime']), 'a GIF of every frame');
	pg_assert_true($gd !== false, 'GD reads it');
	pg_assert_same('', pg_picture_tr_frames_step($job, function () {
		pg_assert_true(false, 'nothing is painted');

		return null;
	}, 100.0), 'a finished job paints nothing');

	$job['next'] = 0;
	pg_assert_same('paint', pg_picture_tr_frames_step($job, function () {
		return null;
	}, 100.0, function () {
		return 0.0;
	}), 'a frame that could not be painted');

	pg_picture_tr_frames_clear($dir);
	pg_assert_false(is_dir($dir), 'the folder is cleared');
}

// A video's runs: no samples, each frame in order handed to the keep (a
// PNG in the row's folder), the job written between runs with its
// failure; a frame not kept stops the run.
function test_picture_frames_runs_video()
{
	$dir = sys_get_temp_dir() . '/pgframesv' . mt_rand();
	$job = array('stamp' => 'abc', 'started' => time(), 'count' => 5, 'next' => 0, 'sampled' => 0, 'enc' => array('video' => 'mp4'));
	$kept = array();
	$keep = function ($i, $image) use (&$kept) {
		$kept[] = array($i, $image);

		return true;
	};
	$paint = function ($i) {
		return 'frame ' . $i;
	};
	$now = 0.0;
	$clock = function () use (&$now) {
		$now += 1.0;

		return $now;
	};

	pg_assert_same('', pg_picture_tr_frames_step($job, $paint, 6.0, $clock, $keep), 'the first run');
	pg_assert_same(array(array(0, 'frame 0'), array(1, 'frame 1'), array(2, 'frame 2')), $kept, 'no samples, the frames in order');
	pg_assert_same(array(0, 3), array($job['sampled'], $job['next']), 'where it stopped');

	$job['failed'] = 'run';
	pg_assert_true(pg_picture_tr_frames_write($dir, $job), 'kept');
	pg_assert_same('run', pg_picture_tr_frames_read($dir)['failed'], 'a failed ffmpeg is read again');

	pg_assert_same('write', pg_picture_tr_frames_step($job, $paint, 100.0, function () {
		return 0.0;
	}, function () {
		return false;
	}), 'a frame not kept');
	pg_assert_same(3, $job['next'], 'and not counted');

	pg_picture_tr_frames_clear($dir);
}

// The folders: one per row, a bad job reads as none, an old folder is
// swept.
function test_picture_frames_folders()
{
	$root = sys_get_temp_dir() . '/pgframesroot' . mt_rand();
	$dir = pg_picture_tr_frames_dir(42, "de'/x", $root);

	pg_assert_true(strpos($dir, $root . '/') === 0, 'under its root');
	pg_assert_true((bool) preg_match('/-42-dex$/', $dir), 'the file and the language, cleaned');
	pg_assert_contains('/data/temp/picture_frames/', pg_picture_tr_frames_dir(1, 'de'), 'in data/temp');

	@mkdir($dir, 0755, true);
	file_put_contents($dir . '/job.bin', 'O:8:"stdClass":0:{}');
	pg_assert_same(null, pg_picture_tr_frames_read($dir), 'an object is never read back');

	$fresh = pg_picture_tr_frames_dir(43, 'de', $root);
	pg_picture_tr_frames_write($fresh, array('stamp' => 's', 'started' => 1, 'count' => 1, 'next' => 0, 'sampled' => 0, 'enc' => array()));
	touch($dir . '/job.bin', time() - pg_picture_tr_frames_stale() - 10);

	pg_assert_same(1, pg_picture_tr_frames_sweep($root), 'the stale folder alone');
	pg_assert_false(is_dir($dir), 'swept');
	pg_assert_true(is_dir($fresh), 'a fresh one stays');

	pg_picture_tr_frames_clear($fresh);
	@rmdir($root);
}

// One run at a time on a row: a second run finds the row's lock held and
// leaves it; once let go it is taken again. A lock left a day is swept,
// one held is not.
function test_picture_frames_row_lock()
{
	$root = sys_get_temp_dir() . '/pgframeslock' . mt_rand();
	$dir = pg_picture_tr_frames_dir(44, 'de', $root);
	$first = pg_picture_tr_frames_lock($dir);

	pg_assert_true(is_resource($first), 'the first run takes the lock');
	pg_assert_same(false, pg_picture_tr_frames_lock($dir), 'a second run does not');

	pg_picture_tr_frames_unlock($first);
	$again = pg_picture_tr_frames_lock($dir);
	pg_assert_true(is_resource($again), 'let go, it is taken again');

	touch($dir . '.lock', time() - pg_picture_tr_frames_stale() - 10);
	pg_picture_tr_frames_sweep($root);
	pg_assert_true(is_file($dir . '.lock'), 'a held lock is not swept');

	pg_picture_tr_frames_unlock($again);
	touch($dir . '.lock', time() - pg_picture_tr_frames_stale() - 10);
	pg_picture_tr_frames_sweep($root);
	pg_assert_false(is_file($dir . '.lock'), 'a lock left a day is swept');

	@rmdir($root);
}

// A video's frames are handed to ffmpeg only when every one is in the
// folder: one missing would make a shorter video.
function test_picture_frames_complete()
{
	$dir = sys_get_temp_dir() . '/pgframesfull' . mt_rand();
	@mkdir($dir, 0755, true);

	foreach (array(0, 1, 3) as $i) {
		file_put_contents($dir . '/' . sprintf('f%05d.png', $i), 'x');
	}

	pg_assert_false(pg_picture_tr_frames_complete($dir, 4), 'a frame missing');
	file_put_contents($dir . '/f00002.png', 'x');
	pg_assert_true(pg_picture_tr_frames_complete($dir, 4), 'every frame');
	pg_assert_false(pg_picture_tr_frames_complete($dir, 5), 'the last one missing');

	pg_picture_tr_frames_clear($dir);
}

// The switch: the server's job lists every animation but a video's; a
// query that found nothing then keeps the mark.
function test_picture_frames_queue_switch()
{
	$server = pg_picture_tr_queue_sql(array('de'), 200, 'server');
	$stills = pg_picture_tr_queue_sql(array('de'), 200, false);

	pg_assert_contains("OR SUBSTRING_INDEX(LOWER(f.name), '.', -1) IN ('gif', 'png', 'webp')", $server, 'a picture animation is let in');
	pg_assert_contains('AND (NOT EXISTS (SELECT 1 FROM file_versions v', $server, 'a video is still left out');
	pg_assert_false(strpos($stills, 'SUBSTRING_INDEX') !== false, 'the footer\'s tag still leaves every animation out');
	pg_assert_contains("OR SUBSTRING_INDEX(LOWER(f.name), '.', -1) IN ('gif', 'png', 'webp', 'mp4', 'webm')", pg_picture_tr_queue_sql(array('de'), 200, 'video'), 'with ffmpeg a video is let in');
	pg_assert_false(strpos($server, "'mp4'") !== false, 'without it a video is not');
	pg_assert_false(strpos(pg_picture_tr_queue_sql(array('de'), 200), 'file_versions') !== false, 'the queue view lists them all');

	$mark = tempnam(sys_get_temp_dir(), 'pgpicmark');

	pg_picture_tr_mark_set($mark);
	pg_picture_tr_draw_due_with(array('de'), 20, function () {
		return array();
	}, function () {
		return '';
	}, $mark, null, 'server');
	pg_assert_true(pg_picture_tr_marked($mark), 'a video may still wait: the mark stays');
	@unlink($mark);

	$body = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');

	pg_assert_contains("null, null, pg_file_versions_ready() ? \$animations : true);", $body, 'the job passes the switch');
	pg_assert_contains("\$animations = (!empty(\$ffmpeg['mp4']) || !empty(\$ffmpeg['webm'])) ? 'video' : 'server';", $body, 'videos only where ffmpeg makes one');
	pg_assert_contains('pg_picture_tr_frames_sweep();', $body, 'the job sweeps the old folders');
	pg_assert_contains("return pg_picture_tr_frames_row(\$row, \$live, \$can, \$until);", $body, 'an animation\'s row is made in runs');
}

// Where Imagick is loaded: a frame is the save's size; the square slides,
// the text is typed, the fade lays one scene over the other.
function test_picture_frames_paint_with_imagick()
{
	if (!class_exists('Imagick')) {
		pg_assert_true(true, 'Imagick is not loaded here');

		return;
	}

	$film = pg_image_draw_film(picture_frames_doc(), picture_frames_can());
	$tiles = array();
	$pixel = function ($image, $x, $y) {
		$c = $image->getImagePixelColor($x, $y)->getColor();

		return array($c['r'], $c['g'], $c['b']);
	};

	$start = pg_image_draw_film_frame($film, 0, 200, 100, $tiles);
	pg_assert_same(array(200, 100), array($start->getImageWidth(), $start->getImageHeight()), 'the frame\'s size');
	pg_assert_same(array(255, 0, 0), $pixel($start, 30, 30), 'the square at rest');

	$half = pg_image_draw_film_frame($film, 500, 200, 100, $tiles);
	pg_assert_same(array(255, 255, 255), $pixel($half, 15, 30), 'the square left its place');
	pg_assert_same(array(255, 0, 0), $pixel($half, 80, 30), 'and slid half its way');

	$fade = pg_image_draw_film_frame($film, 1200, 200, 100, $tiles);
	$mid = $pixel($fade, 190, 5);
	pg_assert_true(($mid[0] > 40) && ($mid[0] < 215) && ($mid[0] === $mid[2]), 'the fade lays black over white');

	$small = pg_image_draw_film_frame($film, 1999, 100, 50, $tiles);
	pg_assert_same(array(100, 50), array($small->getImageWidth(), $small->getImageHeight()), 'brought to the save\'s size');
	pg_assert_true(count($tiles) > 2, 'the typed text\'s tiles are kept');

	foreach (array($start, $half, $fade, $small) as $image) {
		$image->clear();
	}

	pg_image_draw_film_release($tiles);
	pg_assert_same(array(), $tiles, 'the tiles let go');
}

// Where Imagick and ffmpeg are both here: a video's frames kept as PNG
// files flattened over white, then written by ffmpeg as an MP4 whose
// first frame is white where the frame was see-through.
function test_picture_frames_video_png_ffmpeg()
{
	$ffmpeg = pg_ffmpeg_can();

	if (!class_exists('Imagick') || empty($ffmpeg['mp4'])) {
		pg_assert_true(true, 'no Imagick or no ffmpeg making MP4 here');

		return;
	}

	$dir = sys_get_temp_dir() . '/pgframesff' . mt_rand();

	for ($i = 0; $i < 4; $i++) {
		$frame = new Imagick();
		$frame->newImage(32, 18, new ImagickPixel('transparent'));
		$draw = new ImagickDraw();
		$draw->setFillColor(new ImagickPixel('#0000ff'));
		$draw->rectangle(16, 0, 31, 17);
		$frame->drawImage($draw);
		pg_assert_true(pg_picture_tr_frames_png($dir, $i, $frame), 'frame ' . $i . ' kept');
		$frame->clear();
	}

	$png = new Imagick($dir . '/f00000.png');
	$left = $png->getImagePixelColor(4, 9)->getColor();
	pg_assert_same(array(255, 255, 255), array($left['r'], $left['g'], $left['b']), 'flattened over white');

	$out = $dir . '/out.mp4';
	$set = array('format' => 'mp4', 'w' => 32, 'h' => 18, 'fps' => 10, 'bitrate' => 250000, 'ms' => 400);

	pg_assert_same('', pg_ffmpeg_video($ffmpeg['binary'], $set, $dir, array(), $out), 'written');
	pg_assert_same('mp4', pg_image_editor_animation_type((string) @file_get_contents($out)), 'an MP4');

	$still = $dir . '/still.png';
	pg_ffmpeg_run($ffmpeg['binary'], array('-nostdin', '-loglevel', 'error', '-protocol_whitelist', 'file,pipe', '-i', 'file:' . $out, '-frames:v', '1', 'file:' . $still), 20);
	$first = is_file($still) ? new Imagick($still) : null;
	$white = $first ? $first->getImagePixelColor(4, 9)->getColor() : array('r' => 0, 'g' => 0, 'b' => 0);
	pg_assert_true(($white['r'] > 230) && ($white['g'] > 230) && ($white['b'] > 230), 'the see-through half is white in the video');

	pg_picture_tr_frames_clear($dir);
}

// A clip's frame among the frames read: the last one not after the time,
// the first before it only when the read began at the source's start, none
// past what a read holds.
function test_picture_frames_clip_pick()
{
	$a = array('from' => 0.0, 'to' => 1000.0, 'frames' => array(array(40.0, 'a1'), array(80.0, 'a2'), array(120.0, 'a3')));
	$b = array('from' => 750.0, 'to' => 1500.0, 'frames' => array(array(760.0, 'b1'), array(800.0, 'b2')));

	pg_assert_same('a1', pg_picture_tr_clip_pick(array($a), 0), 'before the first frame of the source');
	pg_assert_same('a2', pg_picture_tr_clip_pick(array($a), 80), 'on a frame');
	pg_assert_same('a2', pg_picture_tr_clip_pick(array($a), 119), 'between two');
	pg_assert_same('a3', pg_picture_tr_clip_pick(array($a), 999), 'held to the read\'s end');
	pg_assert_same(null, pg_picture_tr_clip_pick(array($b), 755), 'before a later read\'s first frame');
	pg_assert_same('b2', pg_picture_tr_clip_pick(array($a, $b), 1200), 'the read that holds it');
	pg_assert_same(null, pg_picture_tr_clip_pick(array($a, $b), 1500), 'past every read');
	pg_assert_same(null, pg_picture_tr_clip_pick(array(array('from' => 0.0, 'to' => 9.0, 'frames' => array())), 1), 'a read with no frame');
}

/**
 * A stand-in ffmpeg for a source whose frames start at 0 s and 5 s only
 * (a still with sound, a slideshow): a read logs and writes the frames
 * that start inside its -ss/-t, as an accurate seek does.
 *
 * @return string the script, '' where it cannot run here
 */
function picture_frames_fake_sparse()
{
	if ((DIRECTORY_SEPARATOR === '\\') || !pg_ffmpeg_allowed() || !is_file('/bin/sh')) {
		return '';
	}

	$dir = sys_get_temp_dir() . '/pgsparse' . bin2hex(random_bytes(4));
	@mkdir($dir, 0700);
	$script = $dir . '/ffmpeg';
	file_put_contents($script, "#!/bin/sh\n"
		. "ss=0; t=0; prev=''; last=''\n"
		. "for a in \"\$@\"; do case \"\$prev\" in -ss) ss=\"\$a\" ;; -t) t=\"\$a\" ;; esac; prev=\"\$a\"; last=\"\$a\"; done\n"
		. "pat=\"\${last#file:}\"; n=0\n"
		. "for f in 0 5; do\n"
		. "  if awk -v f=\$f -v s=\$ss -v t=\$t 'BEGIN { exit !((f >= s) && (f < s + t)) }'; then\n"
		. "    pt=\$(awk -v f=\$f -v s=\$ss 'BEGIN { printf \"%.3f\", f - s }')\n"
		. "    printf '[Parsed_showinfo_3 @ 0x1] n:   %d pts:   %d pts_time:%s    duration: 1\\n' \$n \$n \$pt >&2\n"
		. "    printf 'png' > \"\$(printf \"\$pat\" \$n)\"; n=\$((n + 1))\n"
		. "  fi\n"
		. "done\n");
	chmod($script, 0700);

	return $script;
}

// A source whose frames lie more than three seconds apart: the frame
// shown is the last one started before the time, read from the source's
// start when the reads before the time hold none, as videoSeek() shows it.
function test_picture_frames_clip_file_sparse()
{
	$fake = picture_frames_fake_sparse();

	if ($fake === '') {
		pg_assert_true(true, 'no shell script runs here');

		return;
	}

	$dir = dirname($fake) . '/row';
	$source = array('path' => '/f/still.mp4', 'demuxer' => 'mov');
	$ffmpeg = array('binary' => $fake, 'engine' => 'ffmpeg version 6.1');
	$job = array();
	$name = function ($file) {
		return ($file === null) ? null : basename($file);
	};

	pg_assert_same('k0-00000.png', $name(pg_picture_tr_clip_file($job, $dir, $source, $ffmpeg, 7, 100, 8, 6)), 'the first frame at the start');
	pg_assert_same('k3-00000.png', $name(pg_picture_tr_clip_file($job, $dir, $source, $ffmpeg, 7, 4000, 8, 6)), 'the first frame four seconds on, read from the start');
	pg_assert_same('k6-00001.png', $name(pg_picture_tr_clip_file($job, $dir, $source, $ffmpeg, 7, 9000, 8, 6)), 'the second frame four seconds after it');
	pg_assert_same(4, count($job['clips']['chunks']), 'four reads kept');
	pg_assert_false(is_file($dir . '/k0-00000.png'), 'an older read\'s frames removed');

	foreach ((array) glob($dir . '/*') as $file) {
		@unlink($file);
	}

	@rmdir($dir);
	pg_picture_tr_frames_clear(dirname($fake));
}

// The maps that lay a clip's frame: its box at rest, turned around its
// centre, a transition's shift and scale, then the motion.
function test_picture_frames_clip_maps()
{
	$layer = array('x' => 10, 'y' => 20, 'w' => 100, 'h' => 50, 'rot' => 0);
	$rest = array('x' => 0, 'y' => 0, 'scale' => 1, 'rot' => 0);
	$at = function ($m, $u, $v) {
		return array(round($m[0] * $u + $m[2] * $v + $m[4], 6), round($m[1] * $u + $m[3] * $v + $m[5], 6));
	};

	$maps = pg_image_draw_film_clip_maps($layer, null, $rest, 50, 25);
	pg_assert_same(array(10.0, 20.0), $at($maps['whole'], 0, 0), 'the corner at its place');
	pg_assert_same(array(110.0, 70.0), $at($maps['whole'], 50, 25), 'the frame\'s pixels stretched to the box');
	pg_assert_same($maps['place'], $maps['whole'], 'no motion');

	$maps = pg_image_draw_film_clip_maps(array('rot' => 90) + $layer, null, $rest, 100, 50);
	pg_assert_same(array(85.0, -5.0), $at($maps['whole'], 0, 0), 'turned around its centre');

	$maps = pg_image_draw_film_clip_maps($layer, array('x' => 30, 'y' => 0, 'scale' => 0.5), $rest, 100, 50);
	pg_assert_same(array(65.0, 32.5), $at($maps['whole'], 0, 0), 'a transition\'s shift and scale');

	$maps = pg_image_draw_film_clip_maps($layer, null, array('x' => 5, 'y' => -5, 'scale' => 2, 'rot' => 0), 100, 50);
	pg_assert_same(array(-35.0, -10.0), $at($maps['whole'], 0, 0), 'the motion around the centre');
	pg_assert_same(array(10.0, 20.0), $at($maps['place'], 0, 0), 'its place before the motion');
}

// The verdict on a document with a clip: drawn only with a reader of its
// frames; a field the renderer does not know, or a box past the limit,
// leaves it.
function test_picture_frames_clip_film()
{
	$doc = picture_frames_doc();
	$doc['layers'][] = array('id' => 'v', 'type' => 'video', 'fileId' => 3, 'src' => '/v.mp4', 'length' => 2000, 'x' => 0, 'y' => 0, 'w' => 99.6, 'h' => 50,
		'fx' => array('blur' => 10), 'transition' => array('kind' => 'fade'), 'radius' => 4, 'border' => '#ffffff', 'anim' => array('in' => array('kind' => 'fade')));
	$reader = function () {
		return null;
	};

	pg_assert_same('motion', pg_image_draw_film($doc, picture_frames_can())['error'], 'no reader');

	$film = pg_image_draw_film($doc, picture_frames_can(), 0.0, $reader);
	$entry = $film['scenes'][0]['layers'][1];

	pg_assert_same('', $film['error'], 'drawn with a reader');
	pg_assert_same(array(1, array(100, 50)), array($entry['clip'], $entry['box']), 'its place among the scene\'s layers, its pixels');
	pg_assert_same(1000.0, (float) $film['scenes'][0]['duration'], 'the scene\'s length');
	pg_assert_false(isset($entry['layer']['anim']), 'its motion is read, not drawn');

	$doc['layers'][1]['shadow'] = array('blur' => 4);
	pg_assert_same('kind', pg_image_draw_film($doc, picture_frames_can(), 0.0, $reader)['error'], 'a field it does not know');

	unset($doc['layers'][1]['shadow']);
	$doc['layers'][1]['w'] = 100000;
	$doc['layers'][1]['h'] = 100000;
	pg_assert_same('kind', pg_image_draw_film($doc, picture_frames_can(), 0.0, $reader)['error'], 'a box past the limit');
}

// Where Imagick and ffmpeg are both here: a clip's frames read in runs
// kept in the job, then drawn under a square with their effects; a frame
// that cannot be read throws, so the row waits.
function test_picture_frames_clip_paint()
{
	$ffmpeg = pg_ffmpeg_can();

	if (!class_exists('Imagick') || empty($ffmpeg['mp4']) || empty($ffmpeg['clips'])) {
		pg_assert_true(true, 'no Imagick or no ffmpeg reading clips here');

		return;
	}

	$dir = sys_get_temp_dir() . '/pgframesclip' . mt_rand();
	@mkdir($dir, 0700);
	file_put_contents($dir . '/f00000.png', pg_ffmpeg_fixture_png(32, 18, array(255, 0, 0)));
	file_put_contents($dir . '/f00001.png', pg_ffmpeg_fixture_png(32, 18, array(0, 0, 255)));
	pg_assert_same('', pg_ffmpeg_video($ffmpeg['binary'], array('format' => 'mp4', 'w' => 32, 'h' => 18, 'fps' => 10, 'bitrate' => 250000, 'ms' => 200), $dir, array(), $dir . '/v.mp4'), 'a clip');
	@unlink($dir . '/f00000.png');
	@unlink($dir . '/f00001.png');

	$source = array('path' => $dir . '/v.mp4', 'demuxer' => 'mov');
	$job = array('stamp' => 'x', 'started' => time(), 'count' => 1, 'next' => 0, 'sampled' => 0, 'enc' => array());
	$color = function ($image, $x, $y) {
		$c = $image->getImagePixelColor($x, $y)->getColor();

		return array($c['r'], $c['g'], $c['b']);
	};

	$first = pg_picture_tr_clip_frame($job, $dir, $source, $ffmpeg, 3, 0, 20, 10);
	pg_assert_true($first instanceof Imagick, 'the first frame');
	pg_assert_true($first && ($color($first, 10, 5)[0] > 200), 'red');
	$late = pg_picture_tr_clip_frame($job, $dir, $source, $ffmpeg, 3, 199, 20, 10);
	pg_assert_true($late && ($color($late, 10, 5)[2] > 200), 'the last frame, blue');
	pg_assert_same(1, $job['clips']['n'], 'from the same read');

	$fresh = array('clips' => array('n' => 5, 'chunks' => array())) + $job;
	$past = pg_picture_tr_clip_frame($fresh, $dir, $source, $ffmpeg, 3, 1000, 20, 10);
	pg_assert_true($past && ($color($past, 10, 5)[2] > 200), 'past the source\'s end, its last frame');
	pg_assert_same(7, $fresh['clips']['n'], 'a read a quarter second back held none, one three seconds back did');

	pg_picture_tr_clip_frame($job, $dir, $source, $ffmpeg, 3, 50, 20, 10);
	pg_assert_same(1, $job['clips']['n'], 'a time a read holds is not read again');
	pg_assert_same(null, pg_picture_tr_clip_frame($job, $dir, array('path' => $dir . '/none.mp4') + $source, $ffmpeg, 4, 0, 20, 10), 'a file that is not read');

	foreach (array($first, $late, $past) as $image) {
		if ($image) {
			$image->clear();
		}
	}

	$doc = array('v' => 1, 'artboard' => array('width' => 40, 'height' => 20, 'background' => '#ffffff'), 'motion' => array('duration' => 200), 'layers' => array(
		array('id' => 'v', 'type' => 'video', 'fileId' => 3, 'src' => '/v.mp4', 'length' => 200, 'to' => 200, 'x' => 0, 'y' => 0, 'w' => 40, 'h' => 20, 'fx' => array('saturation' => -100)),
		array('id' => 'r', 'type' => 'rect', 'x' => 30, 'y' => 0, 'w' => 10, 'h' => 10, 'color' => '#00ff00', 'fill' => 'solid', 'stroke' => 0),
	));
	$film = pg_image_draw_film($doc, picture_frames_can(), 0.0, function ($layer, $ms, $w, $h) use (&$job, $dir, $source, $ffmpeg) {
		return pg_picture_tr_clip_frame($job, $dir, $source, $ffmpeg, 3, $ms, $w, $h);
	});
	$tiles = array();
	$frame = pg_image_draw_film_frame($film, 0, 40, 20, $tiles);
	$grey = $color($frame, 5, 15);

	pg_assert_same('', $film['error'], 'planned');
	pg_assert_true(($grey[0] === $grey[1]) && ($grey[1] === $grey[2]) && ($grey[0] < 200), 'the red frame without its colour');
	pg_assert_same(array(0, 255, 0), $color($frame, 35, 5), 'the square over the clip');
	$frame->clear();

	$broken = pg_image_draw_film($doc, picture_frames_can(), 0.0, function () {
		return null;
	});
	$threw = false;

	try {
		pg_image_draw_film_frame($broken, 0, 40, 20, $tiles);
	} catch (RuntimeException $error) {
		$threw = true;
	}

	pg_assert_true($threw, 'a frame not read stops the frame');
	pg_image_draw_film_release($tiles);
	pg_picture_tr_frames_clear($dir);
}

function test_picture_frames_server_makes()
{
	$all = array('gif' => true, 'apng' => true, 'webp' => true);
	$video = array('mp4' => true, 'webm' => false, 'clips' => true);
	$makes = pg_picture_tr_server_makes_from(picture_frames_can(), $all, $video);

	pg_assert_same(array('stills' => true, 'animations' => array('GIF', 'APNG', 'WebP'), 'videos' => array('MP4'), 'clips' => true), $makes, 'every writer, ffmpeg making MP4');
	pg_assert_same(array('GIF'), pg_picture_tr_server_makes_from(picture_frames_can(), array('gif' => true, 'apng' => false, 'webp' => false), array())['animations'], 'GIF on every host');

	$paused = array('paused' => time() + 60) + picture_frames_can();
	$none = array('stills' => false, 'animations' => array(), 'videos' => array(), 'clips' => false);

	pg_assert_same($none, pg_picture_tr_server_makes_from($paused, $all, $video), 'nothing while paused');
	pg_assert_same($none, pg_picture_tr_server_makes_from(array('text' => false) + picture_frames_can(), $all, $video), 'nothing without text');

	pg_assert_true(strpos(pg_picture_tr_server_note($makes), 'GIF, APNG, WebP, MP4 is made by the server') !== false, 'the note names the formats');
	pg_assert_true(strpos(pg_picture_tr_server_note($none), 'made by an open panel too') !== false, 'the open panel makes them all');
}
