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
