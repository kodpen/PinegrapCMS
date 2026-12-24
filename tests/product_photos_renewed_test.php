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

// A small whole picture's bytes, as jpeg or png.
function product_photos_renewed_bytes($kind)
{
	$image = imagecreatetruecolor(60, 40);
	imagefilledellipse($image, 30, 20, 30, 20, imagecolorallocate($image, 200, 60, 40));

	ob_start();

	if ($kind === 'png') {
		imagepng($image);
	} else {
		imagejpeg($image);
	}

	return ob_get_clean();
}

function test_product_photos_renewed_broken_uploads()
{
	if (!function_exists('imagecreatetruecolor')) {
		return;
	}

	$jpeg = product_photos_renewed_bytes('jpeg');
	$png = product_photos_renewed_bytes('png');

	// A camera's file: a preview with an end mark of its own in the data
	// before the picture.
	$camera = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($jpeg) + 2) . $jpeg . substr($jpeg, 2);

	$cases = array(
		array('whole.jpg', $jpeg, false),
		array('trailing.jpg', $jpeg . "\0\0\0\0", false),
		array('camera.jpg', $camera, false),
		array('camera-cut.jpg', substr($camera, 0, -100), true),
		array('cut.JPG', substr($jpeg, 0, (int) (strlen($jpeg) * 0.8)), true),
		array('text.jpg', 'this is no picture', true),
		array('whole.png', $png, false),
		array('cut.png', substr($png, 0, -20), true),
		array('manual.pdf', '%PDF-1.4 no picture', false),
		array('drawing.svg', '<svg></svg>', false),
	);

	$files = array('name' => array(), 'tmp_name' => array(), 'size' => array(), 'error' => array());
	$refused = array();

	foreach ($cases as $index => $case) {
		$path = tempnam(sys_get_temp_dir(), 'pgp');
		file_put_contents($path, $case[1]);
		pg_assert_same($case[2], pg_picture_file_broken($path, $case[0]), $case[0]);

		$files['name'][$index] = $case[0];
		$files['tmp_name'][$index] = $path;
		$files['size'][$index] = strlen($case[1]);
		$files['error'][$index] = 0;

		if ($case[2]) {
			$refused[] = $case[0];
		}
	}

	$split = pg_picture_broken_split($files);

	foreach ($files['tmp_name'] as $path) {
		unlink($path);
	}

	pg_assert_same($refused, array_column($split['failed'], 'name'), 'each broken one is named');
	pg_assert_same(true, $split['failed'][0]['final'], 'sending it again cannot help');
	pg_assert_same(count($cases) - count($refused), count($split['files']['name']), 'the rest of the batch goes on');
	pg_assert_same(array_keys($split['files']['name']), array_keys($split['files']['tmp_name']), 'the lists stay in step');

	pg_assert_contains("pg_picture_broken_split(\$sent['files'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/content.php'), 'the product screen\'s upload asks');
}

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

function test_product_photos_renewed_import()
{
	$exists = function ($name) {
		return in_array($name, array('Urun_Cekimi_1.JPG', 'own.jpg', 'Ek ran.jpg'), true);
	};

	pg_assert_same(array('cell' => 'Urun_Cekimi_1.JPG', 'problem' => ''), pg_products_import_picture_cell('Ürün Çekimi 1.JPG', 'own.jpg', 'https://shop.example/', $exists), 'the photographer\'s name finds the uploaded file');
	pg_assert_same(array('cell' => 'Ek ran.jpg', 'problem' => ''), pg_products_import_picture_cell('Ek ran.jpg', '', 'https://shop.example/', $exists), 'a file of exactly that name comes first');
	pg_assert_same(array('cell' => '', 'problem' => 'missing'), pg_products_import_picture_cell('Ürün Çekimi 2.JPG', 'own.jpg', 'https://shop.example/', $exists), 'one that is not there is still named');

	pg_assert_contains('pg_products_import_picture_leaves_gallery($product_id, $row[$picture_position])', pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php'), 'a new main picture leaves the other pictures');
}

// A picture replaced under its name, or with a space in it, is drawn from
// the stamped and encoded address, as on the product list.
function test_product_photos_renewed_small_pictures()
{
	foreach (array(
		'includes/erp/products.php'              => 2,
		'includes/local_sale.php'                => 1,
		'includes/dashboard/widgets/widget_3.php' => 1,
	) as $file => $count) {
		pg_assert_same($count, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_image_panel_thumb_url(pg_file_page_address('), $file);
	}

	pg_assert_contains("'productImageSrc' => pg_file_page_address(\$product['image_name'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php'), 'the printed label');
}
