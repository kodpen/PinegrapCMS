<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The camera scanner (assets/js/pg_qr_scan.js) as the event door and the
 * volunteer check-in use it: run under Node with a clock, a camera and
 * frames of the test's own (tests/helpers/qr_scan.js), the codes drawn by
 * pg_qr_matrix() and read by the product's reader. Without Node only the
 * checks of the PHP side run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/qr.php');

// Runs a scenario (the body of an async function given `scan`) and reads
// what it returns; null without Node.
function qr_scan_test_run($scenario)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$codes = array();

	// A ticket's code alone, one inside a link, and a text of another maker.
	foreach (array('AAAA-BBBB-CCCC', 'DDDD-EEEE-FFFF', 'https://billets.example.ca/t/GGGG-HHHH-JJJJ', 'WIFI:S:Café Montréal;;') as $text) {
		$codes[$text] = pg_qr_matrix($text, 'M');
	}

	$codes_file = tempnam(sys_get_temp_dir(), 'pgscan');
	$file = tempnam(sys_get_temp_dir(), 'pgscan');
	file_put_contents($codes_file, json_encode($codes));
	file_put_contents($file, $scenario);
	$out = array();
	exec('node ' . escapeshellarg(__DIR__ . '/helpers/qr_scan.js') . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js')
		. ' ' . escapeshellarg($codes_file) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($codes_file);
	unlink($file);
	pg_assert_same(0, $code, 'the scenario runs: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Safari on an iPhone has no BarcodeDetector: the ticket had to be typed.
function test_qr_scan_reads_without_the_browsers_reader()
{
	$run = qr_scan_test_run(<<<'JS'
const scanner = scan.on();
const before = scan.log.loads.length;
scan.show('AAAA-BBBB-CCCC');
scanner.start();
await scan.wait(9000);
const held = scan.log.found.slice();
scan.show('DDDD-EEEE-FFFF');
await scan.wait(400);
const next = scan.log.found.slice();
scan.show('');
await scan.wait(1000);
scan.show('DDDD-EEEE-FFFF');
await scan.wait(1000);
const blink = scan.log.found.length;
scan.show('');
await scan.wait(2500);
scan.show('DDDD-EEEE-FFFF');
await scan.wait(1000);
return { before: before, loads: scan.log.loads, held: held, next: next, blink: blink, back: scan.log.found.length, size: scan.log.sizes[0], asked: scan.log.asked[0], states: scan.log.states };
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(0, $run['before'], 'the reader is loaded only when the camera is opened');
	pg_assert_same(array('/assets/js/pg_qr_read.js?v=1'), $run['loads'], 'and once');
	pg_assert_same(array('AAAA-BBBB-CCCC'), $run['held'], 'nine seconds in view: one text');
	pg_assert_same(array('AAAA-BBBB-CCCC', 'DDDD-EEEE-FFFF'), $run['next'], 'the next guest\'s code straight after it');
	pg_assert_same(2, $run['blink'], 'a second without it is the same showing');
	pg_assert_same(3, $run['back'], 'taken away and shown again');
	pg_assert_same('640x640', $run['size'], 'the square middle of the picture, reduced');
	pg_assert_same(array('ideal' => 'environment'), $run['asked']['video']['facingMode'], 'the back camera');
	pg_assert_same(false, $run['asked']['audio'], 'no microphone');
	pg_assert_same(array('opening', 'on'), $run['states'], 'the states');
}

// Frames are skipped while one is read, never queued: about five a second,
// and on a slow phone as many as it can read, with a rest after each.
function test_qr_scan_skips_frames_and_never_queues_them()
{
	$run = qr_scan_test_run(<<<'JS'
const scanner = scan.on();
scan.show('');
scanner.start();
await scan.wait(1000);
let first = scan.log.frames;
await scan.wait(4000);
const quick = scan.log.frames - first;
scan.slow(450);
await scan.wait(1000);
first = scan.log.frames;
await scan.wait(6000);
return [quick, scan.log.frames - first];
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(20, $run[0], 'five a second');
	pg_assert_true(($run[1] >= 9) && ($run[1] <= 11), 'a frame of 450 ms takes three places: ' . $run[1]);
}

// Two reads a frame, each over a second: the ticket still held up counted as
// a new one each time, and the guest just let in read "already checked in".
function test_qr_scan_a_held_code_is_given_once_on_a_very_slow_phone()
{
	$run = qr_scan_test_run(<<<'JS'
const scanner = scan.on();
scan.slow(1300);
scan.show('AAAA-BBBB-CCCC');
scanner.start();
await scan.wait(15000);
const held = scan.log.found.length;
scan.show('');
const seen = scan.log.frames;
while (scan.log.frames === seen) {
    await scan.wait(100);
}
scan.show('AAAA-BBBB-CCCC');
await scan.wait(6000);
const blink = scan.log.found.length;
scan.show('');
await scan.wait(9000);
scan.show('AAAA-BBBB-CCCC');
await scan.wait(4000);
const back = scan.log.found.length;
scan.hide(true);
await scan.wait(60000);
scan.hide(false);
await scan.wait(5000);
return { held: held, blink: blink, back: back, locked: scan.log.found.length };
JS
	);

	if ($run !== null) {
		pg_assert_same(array('held' => 1, 'blink' => 1, 'back' => 2, 'locked' => 3), $run, 'held fifteen seconds, one frame missed, taken away and shown again, and after a locked minute');
	}
}

// The tickets page shows every code of an order; the own reader finds one
// code a picture, so the found one is painted over and looked for again.
function test_qr_scan_several_codes_with_the_own_reader()
{
	$run = qr_scan_test_run(<<<'JS'
const several = [];
const scanner = scan.on({ several: function (codes, beside) { several.push([codes.slice().sort(), beside]); } });
scan.see([{ code: 'AAAA-BBBB-CCCC', x: 320, y: 220, size: 260 }, { code: 'DDDD-EEEE-FFFF', x: 690, y: 220, size: 260 }]);
scanner.start();
await scan.wait(600);
const both = [scan.log.found.slice(), several[0]];
scan.show('AAAA-BBBB-CCCC');
await scan.wait(400);
const alone = [scan.log.found.slice(), several[several.length - 1]];
scan.see([{ code: 'AAAA-BBBB-CCCC', x: 320, y: 220, size: 260 }, { code: 'DDDD-EEEE-FFFF', x: 690, y: 220, size: 260 }]);
await scan.wait(400);
const beside = [scan.log.found.length, several[several.length - 1][1]];
// Outside the square the screen shows.
scan.see([{ code: 'DDDD-EEEE-FFFF', x: 10, y: 220, size: 220 }]);
await scan.wait(3000);
return { both: both, alone: alone, beside: beside, outside: scan.log.found.length };
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), array(array('AAAA-BBBB-CCCC', 'DDDD-EEEE-FFFF'), false)), $run['both'], 'two in view: none is given');
	pg_assert_same(array(array('AAAA-BBBB-CCCC'), array(array(), false)), $run['alone'], 'one alone is given, and the several are over');
	pg_assert_same(array(1, true), $run['beside'], 'the next one beside the one just read');
	pg_assert_same(1, $run['outside'], 'a code the screen does not show is left alone');

	$each = qr_scan_test_run(<<<'JS'
const scanner = scan.on();
scan.see([{ code: 'WIFI:S:Café Montréal;;', x: 320, y: 220, size: 260 }, { code: 'DDDD-EEEE-FFFF', x: 690, y: 220, size: 260 }]);
scanner.start();
await scan.wait(3000);
return scan.log.found.sort();
JS
	);

	pg_assert_same(array('DDDD-EEEE-FFFF', 'WIFI:S:Café Montréal;;'), $each, 'a screen that does not ask about several gets each once');
}

// The screen is busy with the last ticket, or got no answer for it.
function test_qr_scan_offers_a_text_again()
{
	$run = qr_scan_test_run(<<<'JS'
let busy = true;
let offered = 0;
const taken = [];
const scanner = scan.on({ code: function (raw) { return raw.slice(-14); }, found: function (code) { offered++; if (busy) { return false; } taken.push(code); } });
scan.show('https://billets.example.ca/t/GGGG-HHHH-JJJJ');
scanner.start();
await scan.wait(1000);
const waiting = [offered > 2, taken.length];
busy = false;
await scan.wait(3000);
const once = taken.slice();
scanner.again(1000);
await scan.wait(600);
const early = taken.length;
await scan.wait(3000);
const again = taken.length;
scanner.forget();
await scan.wait(400);
return [waiting, once, early, again, taken.length];
JS
	);

	if ($run !== null) {
		pg_assert_same(array(array(true, 0), array('GGGG-HHHH-JJJJ'), 1, 2, 3), $run, 'offered until taken, once more after no answer, and new after forget()');
	}
}

// The camera stayed open behind a locked phone or never came back.
function test_qr_scan_lets_the_camera_go_and_takes_it_back()
{
	$run = qr_scan_test_run(<<<'JS'
const seen = [];
const note = function () { seen.push([scan.log.open, scanner.wanted(), scan.video.classList.contains('d-none')]); };
const scanner = scan.on();
scanner.start();
await scan.wait(500);
note();
scan.hide(true);
note();
await scan.wait(60000);
const frames = scan.log.frames;
scan.hide(false);
await scan.wait(500);
note();
const back = scan.log.frames > frames;
scan.window.fire('pagehide', {});
note();
scan.window.fire('pageshow', { persisted: true });
await scan.wait(500);
note();
scanner.stop();
note();
scan.hide(true);
scan.hide(false);
await scan.wait(500);
note();
return { seen: seen, back: back, states: scan.log.states, asked: scan.log.asked.length };
JS
	);

	if ($run === null) {
		return;
	}

	$on = array(1, true, false);
	$away = array(0, true, true);
	$off = array(0, false, true);
	pg_assert_same(array($on, $away, $on, $away, $on, $off, $off), $run['seen'], 'on, locked, back, left, back, stopped and stays stopped');
	pg_assert_true($run['back'], 'it reads again');
	pg_assert_same(array('opening', 'on', 'waiting', 'opening', 'on', 'waiting', 'opening', 'on', 'off'), $run['states'], 'the states');
	pg_assert_same(3, $run['asked'], 'opened three times');

	// Stopped, or locked, while the browser still asks: the camera that is
	// given afterwards is let go at once.
	$late = qr_scan_test_run(<<<'JS'
let give;
scan.camera(function () { return new Promise(function (resolve) { give = resolve; }); });
const scanner = scan.on();
scanner.start();
await scan.wait(100);
scanner.stop();
give(true);
await scan.wait(500);
const stopped = [scan.log.open, scan.log.frames];
scanner.start();
await scan.wait(100);
scan.hide(true);
give(true);
await scan.wait(500);
const locked = scan.log.open;
scan.camera(function () { return true; });
scan.hide(false);
await scan.wait(500);
return [stopped, locked, scan.log.open, scan.log.states[scan.log.states.length - 1]];
JS
	);

	pg_assert_same(array(array(0, 0), 0, 1, 'on'), $late, 'given too late');
}

// Each way of having no camera has its reason, and the button works again.
function test_qr_scan_says_why_there_is_no_camera()
{
	$run = qr_scan_test_run(<<<'JS'
const said = [];
const scanner = scan.on();
const tryOnce = async function () {
    scanner.start();
    await scan.wait(20000);
    said.push(scan.log.states[scan.log.states.length - 1] + ' ' + scan.log.open + ' ' + scanner.wanted());
};
scan.reader(false);
await tryOnce();
scan.reader(true);
for (const name of ['NotAllowedError', 'SecurityError', 'NotFoundError', 'OverconstrainedError', 'NotReadableError', 'AbortError', 'TypeError']) {
    scan.camera(function () { return name; });
    await tryOnce();
}
scan.camera(function () { return true; });
await tryOnce();
scan.end();
await scan.wait(1000);
said.push(scan.log.states[scan.log.states.length - 1] + ' ' + scan.log.open + ' ' + scanner.wanted());
const devices = scan.navigator.mediaDevices;
delete scan.navigator.mediaDevices;
await tryOnce();
scan.window.isSecureContext = false;
await tryOnce();
return said;
JS
	);

	if ($run !== null) {
		pg_assert_same(array('off:reader 0 false', 'off:refused 0 false', 'off:refused 0 false', 'off:missing 0 false', 'off:missing 0 false', 'off:taken 0 false',
			'off:taken 0 false', 'off:failed 0 false', 'on 1 true', 'off:lost 0 false', 'off:unsupported 0 false',
			'off:insecure 0 false'), $run, 'the reader not loaded, refused, missing, taken, failed, then on, lost, unsupported, over http');
	}

	// A phone being locked ends the camera a moment before the page is told.
	$lock = qr_scan_test_run(<<<'JS'
const scanner = scan.on();
scanner.start();
await scan.wait(500);
scan.end();
scan.hide(true);
await scan.wait(5000);
scan.hide(false);
await scan.wait(500);
return [scan.log.states.slice(-3), scan.log.open];
JS
	);

	if ($lock !== null) {
		pg_assert_same(array(array('waiting', 'opening', 'on'), 1), $lock, 'it comes back all the same');
	}
}

// Where the browser has a reader of its own that one is used, unless it does
// not know QR codes (Chrome on Windows and Linux) or cannot run at all
// (Android without Google's service), which was silence for ever.
function test_qr_scan_uses_the_browsers_reader_when_it_works()
{
	$run = qr_scan_test_run(<<<'JS'
let detects = 0;
scan.detector(['ean_13', 'qr_code'], function () { detects++; return Promise.resolve([{ rawValue: 'AAAA-BBBB-CCCC', boundingBox: { x: 460, y: 180, width: 360, height: 360 } }, { rawValue: 'DDDD-EEEE-FFFF', boundingBox: { x: 10, y: 180, width: 100, height: 100 } }]); });
scan.on().start();
await scan.wait(1000);
return [scan.log.found, scan.log.loads.length, detects > 3];
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('AAAA-BBBB-CCCC'), 0, true), $run, 'the browser\'s, nothing loaded, the code outside the square left alone');

	foreach (array("[]", "['qr_code']") as $formats) {
		$own = qr_scan_test_run("scan.detector(" . $formats . ", function () { return Promise.reject(new Error('service')); });" . <<<'JS'
scan.show('AAAA-BBBB-CCCC');
scan.on().start();
await scan.wait(4000);
return [scan.log.found, scan.log.loads.length];
JS
		);
		pg_assert_same(array(array('AAAA-BBBB-CCCC'), 1), $own, 'the product\'s reader after ' . $formats);
	}
}

// The page's side: the script with the reader's address, a text a reason.
function test_qr_scan_page_side()
{
	$tag = pg_qr_scan_script();

	pg_assert_true(preg_match('~<script src="[^"]*/assets/js/pg_qr_scan\.js\?v=\d+" data-reader="[^"]*/assets/js/pg_qr_read\.js\?v=\d+"></script>~', $tag) === 1, 'the script: ' . $tag);

	$texts = pg_qr_scan_texts('Type it.', 'Refused.', 'Unsupported.');

	pg_assert_same(array('refused', 'failed', 'unsupported', 'missing', 'taken', 'lost', 'insecure', 'reader'), array_keys($texts), 'a text a reason');
	pg_assert_same('Refused.', $texts['refused'], 'the screen\'s own words');

	foreach (array('missing', 'taken', 'lost', 'insecure', 'reader') as $reason) {
		pg_assert_true(substr($texts[$reason], -9) === ' Type it.', $reason . ' says what to do instead');
	}

	foreach (array('event_check_in.php', 'volunteer_check_in.php') as $screen) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_true((strpos($source, 'pg_qr_scan_script()') !== false) && (strpos($source, 'pg_qr_scan_texts(') !== false), $screen);
	}
}
