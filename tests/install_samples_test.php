<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Sample pictures" folder of a new site (includes/fn/install_samples.php):
 * the thirteen photos and their sources, the skip of a missing source, the two
 * poster documents and when they are owed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_samples.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

// Ten pixels a letter: enough to place the texts without a font file.
function pg_install_samples_test_measure($text, $size, $weight)
{
	return 10.0 * mb_strlen((string) $text);
}

function test_install_samples_lists_thirteen_photos_from_the_classic_folder()
{
	$photos = pg_install_samples_photos();
	$names = array();

	pg_assert_same(13, count($photos));

	foreach ($photos as $photo) {
		pg_assert_true(is_file(pg_install_samples_source_dir() . '/' . $photo['source']), $photo['source'] . ' is in the classic folder');
		pg_assert_true((bool) preg_match('/^sample-[a-z0-9-]+\.jpg$/', $photo['name']), $photo['name'] . ' says what it shows');
		pg_assert_true(is_string($photo['description']['string']) && ($photo['description']['string'] !== ''));
		$names[] = $photo['name'];
	}

	pg_assert_same(13, count(array_unique($names)));
}

function test_install_samples_leaves_out_portraits_watches_and_words()
{
	$sources = array_column(pg_install_samples_photos(), 'source');

	foreach (array('cover25.jpg', 'cover27.jpg', 'cover33.jpg') as $left_out) {
		pg_assert_false(in_array($left_out, $sources, true), $left_out . ' is left out');
	}
}

function test_install_samples_skips_a_missing_source()
{
	$photos = pg_install_samples_photos();
	$present = pg_install_samples_present($photos, function ($source) {
		return $source !== 'cover8.jpg';
	});

	pg_assert_same(12, count($present));
	pg_assert_false(in_array('cover8.jpg', array_column($present, 'source'), true));
	pg_assert_same(array(), pg_install_samples_present($photos, function () {
		return false;
	}));
}

function test_install_samples_opening_poster_lies_on_the_city_at_night()
{
	$texts = array('heading' => 'Büyük açılış', 'line' => 'Cumartesi 10:00', 'small' => 'Adresiniz');
	$photo = array('src' => '/sample-city-at-night.jpg', 'id' => 7, 'name' => 'sample-city-at-night.jpg', 'width' => 1280, 'height' => 853);
	$doc = pg_install_samples_poster_doc('opening', $texts, $photo, 'pg_install_samples_test_measure');
	$posters = pg_install_samples_posters();

	pg_assert_same('sample-city-at-night.jpg', $posters['opening']['photo']);
	pg_assert_same(1, $doc['v']);
	// The editor opens a canvas only with its geometry and no source picture.
	pg_assert_true(is_array($doc['geometry']) && ($doc['source'] === null));
	pg_assert_same(array(1200, 630), array($doc['artboard']['width'], $doc['artboard']['height']));
	pg_assert_same('image', $doc['layers'][0]['type']);
	pg_assert_same(7, $doc['layers'][0]['fileId']);
	// The photo covers the artboard: 1280 x 853 scaled by 1200 / 1280.
	pg_assert_same(1200.0, (float) $doc['layers'][0]['w']);
	pg_assert_true($doc['layers'][0]['h'] >= 630);

	$words = array();

	foreach ($doc['layers'] as $layer) {
		if ($layer['type'] === 'text') {
			$words[] = $layer['text'];
		}
	}

	pg_assert_same(array('Büyük açılış', 'Cumartesi 10:00', 'Adresiniz'), $words);
	pg_assert_same(null, pg_install_samples_poster_doc('opening', $texts, null, 'pg_install_samples_test_measure'));
}

function test_install_samples_sale_poster_has_no_photo()
{
	$texts = array('heading' => 'Season sale', 'line' => 'Up to 30% off', 'small' => 'Shop now');
	$doc = pg_install_samples_poster_doc('sale', $texts, null, 'pg_install_samples_test_measure');

	pg_assert_same(array(1080, 1080), array($doc['artboard']['width'], $doc['artboard']['height']));

	$ids = array();

	foreach ($doc['layers'] as $layer) {
		pg_assert_true($layer['type'] !== 'image', 'no photo on the sale poster');
		$ids[] = $layer['id'];
	}

	pg_assert_same(count($ids), count(array_unique($ids)));

	// A text's box is its laid-out width, with the padding round a background.
	$button = $doc['layers'][count($doc['layers']) - 1];
	pg_assert_same('Shop now', $button['text']);
	pg_assert_same(round(80 + 2 * 0.6 * 40, 2), (float) $button['w']);
	pg_assert_same(round(40 * 1.25 + 2 * 0.6 * 40, 2), (float) $button['h']);
}

function test_install_samples_are_owed_only_on_the_baseline_path()
{
	$owed = pg_install_owed_new('tr', array(), 1, true, null);
	pg_assert_false(in_array('sample_pictures', pg_install_owed_pending($owed), true), 'the classic sample site gets none');

	$owed['baseline'] = true;
	pg_assert_true(in_array('sample_pictures', pg_install_owed_pending($owed), true), 'a template or "later" gets the folder');

	$owed['language'] = '';
	pg_assert_false(in_array('sample_pictures', pg_install_owed_pending($owed), true), 'a backup gets none');
}
