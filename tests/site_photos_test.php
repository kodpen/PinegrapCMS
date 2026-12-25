<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Free photos for the pages of a "Describe it" run
 * (includes/fn/site_photos.php): what a request may ask, the search words,
 * the photos picked past the ones already used, and the shorter searches of
 * words that find too few (ws_canvas_photo_queries()).
 * No network: nothing here asks Openverse, a stand-in answers the searches.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/site_photos.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php';

/**
 * A stand-in for the search: the ids each words find, every search noted in
 * $log; words given an error text instead of ids fail with it.
 */
function site_photos_test_search($finds, &$log)
{
	return function ($words) use ($finds, &$log) {
		$log[] = $words;
		$ids = $finds[$words] ?? array();

		return array('error' => is_string($ids) ? $ids : '', 'more' => false, 'photos' => is_string($ids) ? array() : array_map(function ($id) {
			return array('id' => $id);
		}, $ids));
	};
}

// A keeper that loses no photo.
function site_photos_test_keep($record, $words)
{
	return $record;
}

// The ids of each band's records in pg_site_photos_find()'s answer.
function site_photos_test_ids($found)
{
	return array_map(function ($records) {
		return array_column($records, 'id');
	}, $found['photos']);
}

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
		'skip' => array('0aF3c9d2-1111-2222-3333-444455556666', 'x; DROP', 12, 'openverse:1AF3c9d2-1111-2222-3333-444455556666', 'pixabay:Ab12'),
	));

	pg_assert_same(array(
		array('q' => 'olive grove', 'n' => 3),
		array('q' => '', 'n' => 0),
		array('q' => 'farm', 'n' => 2),
		array('q' => 'shop', 'n' => 1),
	), $in['asks'], 'four bands at most, three a band, six in all, none without words; every band gets one');
	pg_assert_same(array(1, 1, 2), array_column(pg_site_photos_input(array('asks' => array(array('q' => 'a', 'n' => 1), array('q' => 'b', 'n' => 1), array('q' => 'c', 'n' => 2))))['asks'], 'n'), 'what fits is left as asked');
	pg_assert_same(array(0, 0), array_column(pg_site_photos_input(array('asks' => array(array('q' => 'a', 'n' => 0), array('q' => 'b', 'n' => -2))))['asks'], 'n'), 'a band that asks none gets none');
	pg_assert_same(array('0af3c9d2-1111-2222-3333-444455556666', '1af3c9d2-1111-2222-3333-444455556666', 'pixabay:Ab12'), $in['skip'], 'only photo ids; an Openverse photo the same however it was found');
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
	$records = array(array('id' => 'A1'), array('id' => 'b2'), array('id' => 'A1'), array('id' => ''), array('id' => 'c3'), array('id' => 'd4'));

	pg_assert_same(array(array('id' => 'A1'), array('id' => 'c3')), pg_site_photos_pick($records, 2, array('b2')), 'used and repeated ids skipped');
	pg_assert_same(array(), pg_site_photos_pick(null, 2, array()), 'no records');

	$uuid = '0af3c9d2-1111-2222-3333-444455556666';
	$records = array(array('id' => 'openverse:' . $uuid), array('id' => 'pixabay:12'), array('id' => $uuid), array('id' => 'elsewhere:12'));
	pg_assert_same(array('pixabay:12', 'elsewhere:12'), array_column(pg_site_photos_pick($records, 4, array($uuid)), 'id'), 'the source belongs to the id');
	pg_assert_same(3, count(pg_site_photos_pick($records, 4, array())), 'one Openverse photo found both ways is one');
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
 * The alternative text: the photo's title, or the search words when the
 * title is none or only a camera's file name.
 */
function test_site_photos_alt()
{
	pg_assert_same('Olive grove, Crete', pg_site_photos_alt(" Olive\n grove, Crete ", 'olive farm'));
	pg_assert_same('Route 66 at dusk', pg_site_photos_alt('Route 66 at dusk', 'road'), 'a number in a title is a title');
	pg_assert_same('Zeytinlik', pg_site_photos_alt('Zeytinlik.JPG', 'olive farm'), 'without a file\'s extension');
	pg_assert_same('closeup aircraft engine', pg_site_photos_alt('Free closeup aircraft engine image', 'engineer'), 'without a stock archive\'s wrapping');
	pg_assert_same('Free climbing', pg_site_photos_alt('Free climbing', 'sport'), 'only the wrapping');
	pg_assert_same('富士', pg_site_photos_alt('富士', 'mountain'), 'a short title of another script');

	foreach (array('', '  ', 'IMG_2041', 'DSC_0042.jpg', 'DSCF1201', 'P1010023.JPG', '20190612_101530', 'image', 'Untitled', '-', 'PXL_20210503_1', 'DJI 0031') as $title) {
		pg_assert_same('olive farm', pg_site_photos_alt($title, 'olive farm'), 'tells nothing: ' . $title);
	}

	foreach (array('blossom, bloom, flower', 'Olive, Tree, Nature, Mediterranean', 'olive tree, grove; field, sky.jpg') as $title) {
		pg_assert_same('olive farm', pg_site_photos_alt($title, 'olive farm'), 'a list of tags: ' . $title);
	}

	foreach (array('Light Switch', 'Rome, Lazio, Italy', 'red, white and blue flags, seen from below, in the wind') as $title) {
		pg_assert_same($title, pg_site_photos_alt($title, 'olive farm'), 'a title that shares no word stays: ' . $title);
	}

	pg_assert_same(120, mb_strlen(pg_site_photos_alt(str_repeat('ş', 200), 'x')), 'cut');
}

/**
 * The searches of a phrase: the phrase, its last two words, its first two,
 * the first of its last two; never more than four, each once.
 */
function test_site_photos_queries()
{
	pg_assert_same(array('scada control room', 'control room', 'scada control', 'control'), ws_canvas_photo_queries('scada control room'), 'three words');
	pg_assert_same(array('industrial robot production line', 'production line', 'industrial robot', 'production'), ws_canvas_photo_queries('industrial robot production line'), 'four words');
	pg_assert_same(array('olive grove', 'olive'), ws_canvas_photo_queries(' olive  grove '), 'two words: the phrase, then its subject');
	pg_assert_same(array('factory'), ws_canvas_photo_queries('factory'), 'one word has no shorter search');
	pg_assert_same(array(), ws_canvas_photo_queries(' '), 'no words, no search');
	pg_assert_same(array(), ws_canvas_photo_queries(null), 'not text');
	pg_assert_same(array('a glass of wine', 'glass wine', 'glass'), ws_canvas_photo_queries('a glass of wine'), 'joining words are left out of the shorter searches');
	pg_assert_same(array('olive grove at sunset', 'olive grove', 'olive'), ws_canvas_photo_queries('olive grove at sunset'), 'the setting after "at" is given up first');
	pg_assert_same(array('Fresh Bread On a wooden table', 'Fresh Bread', 'Fresh'), ws_canvas_photo_queries('Fresh Bread On a wooden table'), 'the same in any case');
	pg_assert_same(array('chef in kitchen', 'chef kitchen', 'chef'), ws_canvas_photo_queries('chef in kitchen'), 'one word before it is too little to search by');
	pg_assert_same(array('of the'), ws_canvas_photo_queries('of the'), 'only joining words: as it is');
	pg_assert_same(array('zeytin bahçesi', 'zeytin'), ws_canvas_photo_queries('zeytin bahçesi'), 'letters of any language');
	pg_assert_same(4, count(ws_canvas_photo_queries('one two three four five six seven eight')), 'four searches at most, however long the phrase');

	foreach (array('"control room" night', 'control room -night', 'cat | dog') as $q) {
		pg_assert_same(array($q), ws_canvas_photo_queries($q), 'search signs: only as it is');
	}
}

/**
 * A band whose words find nothing takes the photos of a shorter search; the
 * searches stop once the band has enough.
 */
function test_site_photos_find_shorter()
{
	$log = array();
	$found = pg_site_photos_find(array(array('q' => 'scada control room', 'n' => 2)), array(), 0, site_photos_test_search(array('control room' => array('a', 'b', 'c')), $log), 'site_photos_test_keep');
	pg_assert_same(array(array('a', 'b')), site_photos_test_ids($found), 'the shorter search fills the band');
	pg_assert_same(array('scada control room', 'control room'), $log, 'no search past the one that was enough');

	$log = array();
	$found = pg_site_photos_find(array(array('q' => 'olive grove', 'n' => 1)), array(), 0, site_photos_test_search(array('olive grove' => array('a'), 'olive' => array('b')), $log), 'site_photos_test_keep');
	pg_assert_same(array(array('a')), site_photos_test_ids($found));
	pg_assert_same(array('olive grove'), $log, 'words that find enough are searched once');

	$log = array();
	$found = pg_site_photos_find(array(array('q' => 'olive grove', 'n' => 3)), array('used'), 0, site_photos_test_search(array('olive grove' => array('used', 'a'), 'olive' => array('a', 'b', 'c', 'd')), $log), 'site_photos_test_keep');
	pg_assert_same(array(array('a', 'b', 'c')), site_photos_test_ids($found), 'too few unused: the rest from the shorter search, none twice');
}

/**
 * No band is searched more than four times, a band without photos asks
 * none, and words searched already are not searched again.
 */
function test_site_photos_find_limit()
{
	$log = array();
	$found = pg_site_photos_find(array(
		array('q' => 'one two three four five', 'n' => 3),
		array('q' => 'no photos asked', 'n' => 0),
	), array(), 0, site_photos_test_search(array(), $log), 'site_photos_test_keep')['photos'];
	pg_assert_same(array(array(), array()), $found, 'nothing found: every band has its empty list');
	pg_assert_same(array('one two three four five', 'four five', 'one two', 'four'), $log, 'four searches, then the band keeps its samples');

	$log = array();
	$found = pg_site_photos_find(array(
		array('q' => 'scada control room', 'n' => 1),
		array('q' => 'control room', 'n' => 1),
	), array(), 0, site_photos_test_search(array('control room' => array('a', 'b')), $log), 'site_photos_test_keep');
	pg_assert_same(array(array('a'), array('b')), site_photos_test_ids($found), 'the next photo of the same answer');
	pg_assert_same(array('scada control room', 'control room'), $log, 'the same words are asked once a request');
}

/**
 * A search that fails starts no other: not a shorter one, not the next
 * band's. What was found before it stays.
 */
function test_site_photos_find_failed()
{
	foreach (array('down', 'busy') as $error) {
		$log = array();
		$found = pg_site_photos_find(array(
			array('q' => 'olive grove', 'n' => 1),
			array('q' => 'scada control room', 'n' => 1),
			array('q' => 'factory', 'n' => 1),
			array('q' => 'olive grove', 'n' => 1),
		), array(), 0, site_photos_test_search(array('olive grove' => array('a', 'b'), 'scada control room' => $error, 'control room' => array('c'), 'factory' => array('d')), $log), 'site_photos_test_keep');
		pg_assert_same(array(array('a'), array(), array(), array('b')), site_photos_test_ids($found), $error . ': the photos already found are used');
		pg_assert_same(array('olive grove', 'scada control room'), $log, $error . ': no search after it');
		pg_assert_same($error, $found['stopped'], $error . ': the answer says why');
	}
}

/**
 * Photos lost on the way are made up for by the next ones found, then by a
 * shorter search; the further tries are counted for the whole request, and a
 * photo tried once is not tried again.
 */
function test_site_photos_find_past_lost_photos()
{
	$tried = array();
	$keep = function ($record, $words) use (&$tried) {
		$tried[] = $record['id'];

		return in_array($record['id'], array('a', 'b', 'c'), true) ? null : array('id' => $record['id'], 'words' => $words);
	};

	$log = array();
	$found = pg_site_photos_find(array(array('q' => 'scada control room', 'n' => 2)), array(), 4,
		site_photos_test_search(array('scada control room' => array('a', 'd'), 'control room' => array('a', 'b', 'e', 'f')), $log), $keep);
	pg_assert_same(array(array(array('id' => 'd', 'words' => 'scada control room'), array('id' => 'e', 'words' => 'control room'))), $found['photos'], 'each with the words that found it');
	pg_assert_same(array('a', 'd', 'b', 'e'), $tried, 'a lost photo is not tried again');

	$log = array();
	$tried = array();
	$found = pg_site_photos_find(array(array('q' => 'factory', 'n' => 1), array('q' => 'bakery', 'n' => 1)), array(), 1,
		site_photos_test_search(array('factory' => array('a', 'b', 'd'), 'bakery' => array('c', 'e')), $log), $keep);
	pg_assert_same(array('photos' => array(array(), array()), 'stopped' => ''), $found, 'photos lost on the way are no failed search');
	pg_assert_same(array('a', 'b', 'c'), $tried, 'one further try in all, not one a band');
}

/**
 * The request searches through pg_site_photos_find(), on Openverse alone.
 */
function test_site_photos_request_wiring()
{
	$source = pg_test_function_source('pg_site_photos_request');
	pg_assert_contains("pg_site_photos_find(\$in['asks'], \$in['skip'], PG_SITE_PHOTOS_SPARE,", $source);
	pg_assert_contains("'alt' => pg_site_photos_alt(\$record['title'], \$words)", $source, 'the words that found the photo');
	pg_assert_contains("pg_site_photos_shown(ws_canvas_photo_search('openverse', \$words, 1, ''))", $source);
	$found = array('error' => '', 'photos' => array(array('id' => 'a:1', 'creditRequired' => true), array('id' => 'a:2', 'creditRequired' => false), array('id' => 'x')), 'more' => true);
	pg_assert_same(array('a:2', 'x'), array_column(pg_site_photos_shown($found)['photos'], 'id'), 'a page has no place for a credit');
	pg_assert_contains("return array('status' => 'success') + \$found;", $source, 'the photos and why the searching stopped');
	pg_assert_same(array('photos' => array(array()), 'stopped' => ''), array_diff_key(pg_site_photos_request(array('asks' => array(array('q' => '', 'n' => 1))), array('id' => 1)), array('status' => 1)), 'nothing asked: nothing stopped');
	pg_assert_same(array('cc0', 'pdm'), ws_canvas_photo_openverse_licences(), 'the free licences only');
}

/**
 * Photos were found but none could be downloaded, and the source could not
 * be asked for them again: the answer says so instead of "none was found".
 * A band that got a photo, one that found none and a photo merely lost do
 * not say it, and the searching goes on.
 */
function test_site_photos_downloads_refused()
{
	$run = function ($asks, $finds, $keep) {
		$log = array();
		$found = pg_site_photos_find(array_map(function ($q) {
			return array('q' => $q, 'n' => 1);
		}, $asks), array(), 1, site_photos_test_search($finds, $log), $keep);

		return array(site_photos_test_ids($found), $found['stopped'], count(array_unique($log)));
	};
	$refuse = function ($record) {
		return ($record['id'][0] === 'x') ? 'busy' : $record;
	};

	pg_assert_same(array(array(array()), 'busy', 1), $run(array('olive'), array('olive' => array('x1', 'x2')), $refuse));
	pg_assert_same(array(array(array(), array('b')), 'busy', 2), $run(array('olive', 'farm'), array('olive' => array('x1'), 'farm' => array('b')), $refuse), 'the next band is still searched');
	pg_assert_same(array(array(array('b')), '', 1), $run(array('olive'), array('olive' => array('x1', 'b')), $refuse), 'the next photo stood in');
	pg_assert_same(array(array(array('b'), array()), '', 2), $run(array('olive', 'farm'), array('olive' => array('x1', 'b')), $refuse), 'the second band found none');
	pg_assert_same(array(array(array()), '', 1), $run(array('olive'), array('olive' => array('a')), function () {
		return null;
	}), 'lost, but the source answers');

	pg_assert_contains('pg_site_photos_file($record, (int) $folder[\'folder\'], $user, $error)', pg_test_function_source('pg_site_photos_request'));
}
