<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Free photos for the pages of a "Describe it" run
 * (includes/fn/site_photos.php): what a request may ask, the search words,
 * the photos picked past the ones already used, and the action's wiring.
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
 * The designer action asks the module; the run's host posts it.
 */
function test_site_photos_wiring()
{
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_true(strpos($panel, "case 'site_photos':") !== false && strpos($panel, 'pg_site_photos_request($request, $user)') !== false, 'the action');
	pg_assert_true(strpos($core, "photos: function (ask) { return _pgApiPost('site_photos', ask); }") !== false, 'the run\'s host');
}
