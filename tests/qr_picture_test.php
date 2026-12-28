<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A QR code read in a picture that is already on the page
 * (PgQrScan.picture() in assets/js/pg_qr_scan.js): run under Node with
 * pictures and a canvas of the test's own (tests/helpers/qr_picture.js), the
 * codes drawn by pg_qr_matrix() and read by the product's reader. Without
 * Node nothing runs.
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
function qr_picture_test_run($scenario)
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

	foreach (array('https://shop.example.ca/p/42?ref=qr', 'Straße 5, مرحبا, 東京', 'WIFI:T:WPA;S:Café Zürich;P:pass;;') as $text) {
		$codes[$text] = pg_qr_matrix($text, 'M');
	}

	$codes_file = tempnam(sys_get_temp_dir(), 'pgpict');
	$file = tempnam(sys_get_temp_dir(), 'pgpict');
	file_put_contents($codes_file, json_encode($codes));
	file_put_contents($file, $scenario);
	$out = array();
	exec('node ' . escapeshellarg(__DIR__ . '/helpers/qr_picture.js') . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js')
		. ' ' . escapeshellarg($codes_file) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($codes_file);
	unlink($file);
	pg_assert_same(0, $code, 'the scenario runs: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// An image, a canvas and a file answer the same; the reader comes with the
// first call only.
function test_qr_picture_reads_an_image_a_canvas_and_a_file()
{
	$run = qr_picture_test_run(<<<'JS'
const url = 'https://shop.example.ca/p/42?ref=qr';
const square = [[100, 60], [300, 60], [300, 260], [100, 260]];
const holds = scan.draw(url, 420, 320, square);
const before = scan.log.loads;
const answers = [await scan.ask(scan.image(holds)), await scan.ask(scan.canvas(holds)), await scan.ask(scan.file(holds))];
const late = scan.loading();
late.loading = 'lazy';
const waiting = scan.ask(late);
await new Promise(function (resolve) { setTimeout(resolve, 20); });
const hurried = late.loading;
late.arrive(holds);
answers.push(await waiting);
return {
    before: before, loads: scan.log.loads, revoked: scan.log.revoked, hurried: hurried, answers: answers,
    others: [
        await scan.ask(scan.image(scan.draw('Straße 5, مرحبا, 東京', 420, 320, square))),
        await scan.ask(scan.image(scan.draw('WIFI:T:WPA;S:Café Zürich;P:pass;;', 420, 320, scan.turned(210, 160, 190, 33)))),
        await scan.ask(scan.image(scan.draw(url, 420, 320, [[110, 60], [300, 90], [290, 250], [100, 270]])))
    ].map(function (one) { return one[0]; })
};
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 1, 1), array($run['before'], $run['loads'], $run['revoked']), 'the reader is loaded once, when it is asked; the file\'s address is given back');
	pg_assert_same('eager', $run['hurried'], 'a picture the page has put off is fetched');

	foreach (array('an image', 'a canvas', 'a file', 'an image still loading') as $i => $source) {
		pg_assert_same('https://shop.example.ca/p/42?ref=qr', $run['answers'][$i][0], $source);
		pg_assert_same('', $run['answers'][$i][1], $source . ': no reason beside an answer');
		qr_picture_test_corners(array(array(100, 60), array(300, 60), array(300, 260), array(100, 260)), $run['answers'][$i][2], 2, $source);
	}

	pg_assert_same(array('Straße 5, مرحبا, 東京', 'WIFI:T:WPA;S:Café Zürich;P:pass;;', 'https://shop.example.ca/p/42?ref=qr'), $run['others'], 'UTF-8 text, a wifi line turned, a slanted code');
}

function qr_picture_test_corners($expected, $corners, $off, $label)
{
	foreach ($expected as $i => $corner) {
		pg_assert_true((abs($corner[0] - $corners[$i][0]) <= $off) && (abs($corner[1] - $corners[$i][1]) <= $off), $label . ', corner ' . $i . ': ' . json_encode($corners));
	}
}

// Transparent counts as white, also where a large picture is reduced; a
// light code on a dark ground is read as it is.
function test_qr_picture_grounds()
{
	$run = qr_picture_test_run(<<<'JS'
const url = 'https://shop.example.ca/p/42?ref=qr';
return [
    await scan.ask(scan.image(scan.draw(url, 300, 300, [[50, 50], [250, 50], [250, 250], [50, 250]], { clear: true, dark: 0, light: 255, ground: 255 }))),
    await scan.ask(scan.image(scan.within(scan.draw(url, 400, 400, [[50, 50], [350, 50], [350, 350], [50, 350]], { clear: true, dark: 0, light: 255, ground: 255 }), 1800, 1500, 300, 200))),
    await scan.ask(scan.image(scan.draw(url, 300, 300, [[50, 50], [250, 50], [250, 250], [50, 250]], { dark: 235, light: 25, ground: 25 })))
].map(function (one) { return one[0]; });
JS
	);

	if ($run !== null) {
		$url = 'https://shop.example.ca/p/42?ref=qr';
		pg_assert_same(array($url, $url, $url), $run, 'transparent, transparent and large, light on dark');
	}
}

// Cut out along the edge of the code: a picture of a code often is, and one
// without any margin was never read.
function test_qr_picture_cropped_to_the_code()
{
	$run = qr_picture_test_run(<<<'JS'
const url = 'https://shop.example.ca/p/42?ref=qr';
const answers = [];
for (const side of [87, 116, 300, 1000, 1390, 1800]) {
    answers.push(await scan.ask(scan.image(scan.draw(url, side, side, [[0, 0], [side, 0], [side, side], [0, side]], { fine: 1 }))));
}
return { answers: answers, largest: scan.log.largest };
JS
	);

	if ($run === null) {
		return;
	}

	foreach (array(87, 116, 300, 1000, 1390, 1800) as $i => $side) {
		pg_assert_same('https://shop.example.ca/p/42?ref=qr', $run['answers'][$i][0], $side . ' pixels');
		qr_picture_test_corners(array(array(0, 0), array($side, 0), array($side, $side), array(0, $side)), (array) $run['answers'][$i][2], 3, $side . ' pixels');
	}

	pg_assert_same(1400, $run['largest'], 'no larger canvas for it');
}

// A picture made for a fine screen (srcset "2x") says half its size: a cut
// of that size held only a quarter of it, and nothing was read.
function test_qr_picture_made_for_a_fine_screen()
{
	$run = qr_picture_test_run(<<<'JS'
const holds = scan.draw('https://shop.example.ca/p/42?ref=qr', 120, 120, [[12, 12], [99, 12], [99, 99], [12, 99]]);
return await scan.ask(scan.image(Object.assign(holds, { dense: 2 })));
JS
	);

	if ($run !== null) {
		pg_assert_same('https://shop.example.ca/p/42?ref=qr', $run[0], 'read from the pixels it has');
		qr_picture_test_corners(array(array(6, 6), array(50, 6), array(50, 50), array(6, 50)), $run[2], 1, 'in the size it says');
	}
}

// Over 1,400 pixels a side: reduced first, then cut by cut at full size, so
// that no canvas is ever as large as the photo.
function test_qr_picture_large()
{
	$run = qr_picture_test_run(<<<'JS'
const url = 'https://shop.example.ca/p/42?ref=qr';
const large = await scan.ask(scan.image(scan.within(scan.draw(url, 500, 500, [[50, 50], [450, 50], [450, 450], [50, 450]]), 3000, 2000, 700, 500)));
const reduced = scan.log.reads.slice();
const small = await scan.ask(scan.image(scan.within(scan.draw(url, 130, 130, [[20, 20], [110, 20], [110, 110], [20, 110]]), 3000, 2000, 2680, 1780)));
return { large: large, reduced: reduced, small: small, after: scan.log.reads.slice(1), largest: scan.log.largest };
JS
	);

	if ($run === null) {
		return;
	}

	$url = 'https://shop.example.ca/p/42?ref=qr';
	pg_assert_same(array($url, array('1400x939')), array($run['large'][0], $run['reduced']), 'a large code: the reduced picture is enough');
	qr_picture_test_corners(array(array(750, 550), array(1150, 550), array(1150, 950), array(750, 950)), $run['large'][2], 4, 'the photo\'s own pixels');
	pg_assert_same($url, $run['small'][0], 'a small code in a corner of the photo');
	pg_assert_same('1400x939', $run['after'][0], 'reduced first');
	pg_assert_true(count($run['after']) > 1, 'then at full size');
	qr_picture_test_corners(array(array(2700, 1800), array(2790, 1800), array(2790, 1890), array(2700, 1890)), $run['small'][2], 2, 'the photo\'s own pixels, from a cut');
	pg_assert_same(1400, $run['largest'], 'no canvas larger than that');
}

// Nothing read is null and a reason, never an exception.
function test_qr_picture_says_why_nothing_was_read()
{
	$run = qr_picture_test_run(<<<'JS'
const url = 'https://shop.example.ca/p/42?ref=qr';
const square = [[50, 50], [250, 50], [250, 250], [50, 250]];
const holds = scan.draw(url, 300, 300, square);
const out = [];
scan.reader(false);
out.push(await scan.ask(scan.image(holds)));
scan.reader(true);
out.push(await scan.ask(scan.image(scan.draw('', 300, 300, square))));
out.push(await scan.ask(scan.image(Object.assign({}, holds, { foreign: true }))));
out.push(await scan.ask(scan.canvas(Object.assign({}, holds, { foreign: true }))));
out.push(await scan.ask(scan.image(null)));
out.push(await scan.ask(scan.file(null)));
out.push(await scan.ask(scan.canvas({ w: 0, h: 0 })));
const late = scan.loading();
const waiting = scan.ask(late);
late.arrive(null);
out.push(await waiting);
out.push(await scan.ask(null));
out.push(await scan.ask('photo.png'));
out.push(await scan.ask(scan.image(holds)));
return out.map(function (one) { return one[1] || one[0]; });
JS
	);

	if ($run !== null) {
		pg_assert_same(array('reader', 'none', 'origin', 'origin', 'broken', 'broken', 'broken', 'broken', 'broken', 'broken', 'https://shop.example.ca/p/42?ref=qr'), $run,
			'the reader not loaded, no code, another site\'s image and a canvas with it, broken: image, file, empty canvas, failed load, nothing, a text; then read');
	}
}
