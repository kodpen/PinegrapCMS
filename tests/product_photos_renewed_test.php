<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A shop renews all its product photos: what is refused at the upload, how
 * the import file finds the new pictures, and which of them a shopping feed,
 * a marketplace and the panel's small lists show.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_product_photos_renewed_open_pictures()
{
	$open = array('front.jpg' => true, 'side.jpg' => true);

	pg_assert_same(array('Front.jpg', 'side.jpg'), pg_product_pictures_keep_open(array('Front.jpg', 'gone.jpg', '', 'side.jpg', 'front.jpg'), $open), 'the order stays, a gone file and a repeat go');
	pg_assert_same(array(), pg_product_pictures_keep_open(array('gone.jpg'), $open), 'none left');

	$feeds = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');
	pg_assert_contains('pg_product_pictures_keep_open(', $feeds, 'the feeds send only pictures that open');
	pg_assert_false(strpos($feeds, 'ORDER BY product ASC, file_name ASC'), 'in the order the product screen saved');

	pg_assert_contains('pg_product_pictures_keep_open($names, pg_product_pictures_open($names))', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/listings.php'), 'so do the marketplaces');
}
