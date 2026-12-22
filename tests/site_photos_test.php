<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Free photos for the pages of a "Describe it" run
 * (includes/fn/site_photos.php): what a request may ask, the search words,
 * and the photos picked past the ones already used.
 * No network: nothing here asks Openverse.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php';

/**
 * A request asks at most four bands, three photos a band and six in all,
 * each band one before any gets a second; a band with no words asks none;
 * only ids that look like Openverse's are skipped.
 */
function test_site_photos_input()
{
	$in = pg_site_photos_input(array(
		'asks' => array(
			array('q' => '<b>olive</b> grove!', 'n' => 3),
			array('q' => '', 'n' => 2),
			array('q' => 'farm', 'n' => 9),
			array('q' => 'shop', 'n' => 3),
			array('q' => 'more', 'n' => 1),
		),
		'skip' => array('0aF3c9d2-1111-2222-3333-444455556666', 'x; DROP', 12, 'abcdef12'),
	));

	pg_assert_same(array(
		array('q' => 'olive grove', 'n' => 3),
		array('q' => '', 'n' => 0),
		array('q' => 'farm', 'n' => 2),
		array('q' => 'shop', 'n' => 1),
	), $in['asks'], 'four bands at most, three a band, six in all, none without words; every band gets one');
	pg_assert_same(array(1, 1, 2), array_column(pg_site_photos_input(array('asks' => array(array('q' => 'a', 'n' => 1), array('q' => 'b', 'n' => 1), array('q' => 'c', 'n' => 2))))['asks'], 'n'), 'what fits is left as asked');
	pg_assert_same(array(0, 0), array_column(pg_site_photos_input(array('asks' => array(array('q' => 'a', 'n' => 0), array('q' => 'b', 'n' => -2))))['asks'], 'n'), 'a band that asks none gets none');
	pg_assert_same(array('0af3c9d2-1111-2222-3333-444455556666', 'abcdef12'), $in['skip'], 'only id-like skips, folded');
	pg_assert_same(array('asks' => array(), 'skip' => array()), pg_site_photos_input(array('asks' => 'x', 'skip' => 'y')), 'not lists');
	pg_assert_same(array('q' => '', 'n' => 0), pg_site_photos_input(array('asks' => array('olive')))['asks'][0], 'a band that is not an object');
}

/**
 * Search words: letters, digits, spaces and hyphens, at most 60.
 */
function test_site_photos_words()
{
	pg_assert_same('zeytin bahçesi sea-side', pg_site_photos_words("  zeytin\nbahçesi; sea-side "), 'letters of any language kept');
	pg_assert_same(60, mb_strlen(pg_site_photos_words(str_repeat('ab ', 40))) + 1, 'cut to 60 and trimmed');
	pg_assert_same('', pg_site_photos_words(array('x')), 'not text');
}

/**
 * The first photos not used yet, each once.
 */
function test_site_photos_pick()
{
	$records = array(array('id' => 'A1'), array('id' => 'b2'), array('id' => 'a1'), array('id' => ''), array('id' => 'c3'), array('id' => 'd4'));

	pg_assert_same(array(array('id' => 'A1'), array('id' => 'c3')), pg_site_photos_pick($records, 2, array('b2')), 'used and repeated ids skipped');
	pg_assert_same(array(), pg_site_photos_pick(null, 2, array()), 'no records');
}

/**
 * A photo that could not be downloaded or kept gives its place to the next
 * one found, a few times a request; a band never gets more than it asked.
 */
function test_site_photos_gather_past_a_lost_photo()
{
	$records = array_map(function ($id) {
		return array('id' => $id);
	}, array('a', 'b', 'c', 'd', 'e', 'f'));
	$keep = function ($lost) {
		return function ($record) use ($lost) {
			return in_array($record['id'], $lost, true) ? null : array('url' => '/' . $record['id']);
		};
	};
	$urls = function ($kept) {
		return array_column($kept, 'url');
	};

	$used = array('b');
	$spare = PG_SITE_PHOTOS_SPARE;
	pg_assert_same(array('/c', '/d'), $urls(pg_site_photos_gather($records, 2, $used, $spare, $keep(array('a')))), 'the next one stands in');
	pg_assert_same(array('b', 'a', 'c', 'd'), $used, 'what was tried is not tried again');
	pg_assert_same(PG_SITE_PHOTOS_SPARE - 1, $spare);

	$used = array();
	$spare = 1;
	pg_assert_same(array(), $urls(pg_site_photos_gather($records, 1, $used, $spare, $keep(array('a', 'b', 'c')))), 'a source that serves none is not asked for every photo');
	pg_assert_same(array('a', 'b'), $used);
	pg_assert_same(array('/c'), $urls(pg_site_photos_gather($records, 1, $used, $spare, $keep(array()))), 'the next band still asks its own');
}

/**
 * A kept photo is no larger than a page shows, and its size is the kept
 * file's, the way up it is shown.
 */
function test_site_photos_fit()
{
	if (!function_exists('imagejpeg')) {
		return;
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_site_photo_');
	$write = function ($w, $h) use ($path) {
		$image = imagecreatetruecolor($w, $h);
		imagefilledellipse($image, (int) ($w / 2), (int) ($h / 2), (int) ($w / 2), (int) ($h / 2), 0x88AA22);
		imagejpeg($image, $path, 95);
	};

	$write(3000, 1500);
	pg_assert_same(array('width' => 2560, 'height' => 1280), pg_site_photos_fit($path, 85), 'a camera\'s own size is brought down');
	pg_assert_same(array(2560, 1280), array_slice(getimagesize($path), 0, 2), 'in the file itself');

	$write(800, 600);
	$bytes = file_get_contents($path);
	pg_assert_same(array('width' => 800, 'height' => 600), pg_site_photos_fit($path, 85));
	pg_assert_same($bytes, file_get_contents($path), 'a photo that fits is left as it is');

	// The same photo stored on its side (Exif orientation 6).
	$exif = "Exif\x00\x00MM\x00\x2a\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
	file_put_contents($path, substr($bytes, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($bytes, 2));
	pg_assert_same(array('width' => 600, 'height' => 800), pg_site_photos_fit($path, 85), 'the size it is shown at');

	file_put_contents($path, 'no picture');
	pg_assert_same(null, pg_site_photos_fit($path, 85));
	unlink($path);
}

/**
 * The alternative text: the photo's title, or the band's words when the
 * title is none or only a camera's file name.
 */
function test_site_photos_alt()
{
	pg_assert_same('Olive grove, Crete', pg_site_photos_alt(" Olive\n grove, Crete ", 'olive farm'));
	pg_assert_same('Route 66 at dusk', pg_site_photos_alt('Route 66 at dusk', 'road'), 'a number in a title is a title');
	pg_assert_same('Zeytinlik', pg_site_photos_alt('Zeytinlik.JPG', 'olive farm'), 'without a file\'s extension');
	pg_assert_same('富士', pg_site_photos_alt('富士', 'mountain'), 'a short title of another script');

	foreach (array('', '  ', 'IMG_2041', 'DSC_0042.jpg', 'DSCF1201', 'P1010023.JPG', '20190612_101530', 'image', 'Untitled', '-', 'PXL_20210503_1', 'DJI 0031') as $title) {
		pg_assert_same('olive farm', pg_site_photos_alt($title, 'olive farm'), 'tells nothing: ' . $title);
	}

	pg_assert_same(120, mb_strlen(pg_site_photos_alt(str_repeat('ş', 200), 'x')), 'cut');
	pg_assert_contains("'alt' => pg_site_photos_alt(\$record['title'], \$ask['q'])", pg_test_function_source('pg_site_photos_request'));
}
