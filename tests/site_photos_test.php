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

// The ids of each band's records.
function site_photos_test_ids($bands)
{
	return array_map(function ($records) {
		return array_column($records, 'id');
	}, $bands);
}

/**
 * A request asks at most four bands, three photos a band and six in all;
 * a band with no words asks none; only ids that look like Openverse's are
 * skipped.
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
		array('q' => 'farm', 'n' => 3),
		array('q' => 'shop', 'n' => 0),
	), $in['asks'], 'four bands at most, three a band, six in all, none without words');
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
 * The searches of a phrase: the phrase, its last two words, its first two,
 * its last word; never more than four, each once.
 */
function test_site_photos_queries()
{
	pg_assert_same(array('scada control room', 'control room', 'scada control', 'room'), ws_canvas_photo_queries('scada control room'), 'three words');
	pg_assert_same(array('industrial robot production line', 'production line', 'industrial robot', 'line'), ws_canvas_photo_queries('industrial robot production line'), 'four words');
	pg_assert_same(array('olive grove', 'grove'), ws_canvas_photo_queries(' olive  grove '), 'two words: the phrase, then what it names');
	pg_assert_same(array('factory'), ws_canvas_photo_queries('factory'), 'one word has no shorter search');
	pg_assert_same(array(), ws_canvas_photo_queries(' '), 'no words, no search');
	pg_assert_same(array(), ws_canvas_photo_queries(null), 'not text');
	pg_assert_same(array('a glass of wine', 'glass wine', 'wine'), ws_canvas_photo_queries('a glass of wine'), 'joining words are left out of the shorter searches');
	pg_assert_same(array('olive grove at sunset', 'olive grove', 'grove'), ws_canvas_photo_queries('olive grove at sunset'), 'the setting after "at" is given up first');
	pg_assert_same(array('Fresh Bread On a wooden table', 'Fresh Bread', 'Bread'), ws_canvas_photo_queries('Fresh Bread On a wooden table'), 'the same in any case');
	pg_assert_same(array('chef in kitchen', 'chef kitchen', 'kitchen'), ws_canvas_photo_queries('chef in kitchen'), 'one word before it is too little to search by');
	pg_assert_same(array('of the'), ws_canvas_photo_queries('of the'), 'only joining words: as it is');
	pg_assert_same(array('zeytin bahçesi', 'bahçesi'), ws_canvas_photo_queries('zeytin bahçesi'), 'letters of any language');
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
	$found = pg_site_photos_find(array(array('q' => 'scada control room', 'n' => 2)), array(), site_photos_test_search(array('control room' => array('a', 'b', 'c')), $log));
	pg_assert_same(array(array('a', 'b')), site_photos_test_ids($found), 'the shorter search fills the band');
	pg_assert_same(array('scada control room', 'control room'), $log, 'no search past the one that was enough');

	$log = array();
	$found = pg_site_photos_find(array(array('q' => 'olive grove', 'n' => 1)), array(), site_photos_test_search(array('olive grove' => array('a'), 'grove' => array('b')), $log));
	pg_assert_same(array(array('a')), site_photos_test_ids($found));
	pg_assert_same(array('olive grove'), $log, 'words that find enough are searched once');

	$log = array();
	$found = pg_site_photos_find(array(array('q' => 'olive grove', 'n' => 3)), array('used'), site_photos_test_search(array('olive grove' => array('used', 'a'), 'grove' => array('a', 'b', 'c', 'd')), $log));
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
	), array(), site_photos_test_search(array(), $log));
	pg_assert_same(array(array(), array()), $found, 'nothing found: every band has its empty list');
	pg_assert_same(array('one two three four five', 'four five', 'one two', 'five'), $log, 'four searches, then the band keeps its samples');

	$log = array();
	$found = pg_site_photos_find(array(
		array('q' => 'scada control room', 'n' => 1),
		array('q' => 'control room', 'n' => 1),
	), array(), site_photos_test_search(array('control room' => array('a', 'b')), $log));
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
		), array(), site_photos_test_search(array('olive grove' => array('a', 'b'), 'scada control room' => $error, 'control room' => array('c'), 'factory' => array('d')), $log));
		pg_assert_same(array(array('a'), array(), array(), array('b')), site_photos_test_ids($found), $error . ': the photos already found are used');
		pg_assert_same(array('olive grove', 'scada control room'), $log, $error . ': no search after it');
	}
}

/**
 * The request searches through pg_site_photos_find(), on Openverse alone.
 */
function test_site_photos_request_wiring()
{
	$source = pg_test_function_source('pg_site_photos_request');
	pg_assert_contains("pg_site_photos_find(\$in['asks'], \$in['skip'],", $source);
	pg_assert_contains("ws_canvas_photo_search('openverse', \$words, 1, '')", $source);
	pg_assert_same(array('cc0', 'pdm'), ws_canvas_photo_openverse_licences(), 'the free licences only');
}
