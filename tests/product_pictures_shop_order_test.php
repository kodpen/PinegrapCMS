<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order of a product's pictures: the order the shop saved on
 * the product screen (Pictures card) is products_images_xref.sort_order, and the lists of pictures, the ?rss=true feeds, the
 * structured data and the designed product page give it as it is.
 *
 * The readers run over a small shop in SQLite, in a process of their own. Its
 * rows are written in another order than their places.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * What the readers give for a shop whose products 1 and 2 were saved in turn.
 *
 * @return array|null null when this PHP has no SQLite
 */
function product_pictures_shop_order_run()
{
	static $answer = false;

	if ($answer !== false) {
		return $answer;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return $answer = null;
	}

	$functions = array(
		'pg_product_more_images', 'pg_sw_list_product_read', 'pg_sw_list_product_image_rows',
		'_pg_product_rss_galleries', 'pg_product_jsonld_images', 'pg_product_jsonld_image_value',
	);

	return $answer = pg_test_php_run('
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
define("PG_FUNCTIONS_DIR", $pg_dir);
define("OUTPUT_PATH", "/");
define("PATH", "/");
define("URL_SCHEME", "https://");
define("HOSTNAME_SETTING", "shop.example");
$db = new PDO("sqlite::memory:");
$texts = array();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE products_images_xref (id INTEGER PRIMARY KEY, product INT, file_name TEXT, sort_order INT DEFAULT 0)");
$db->exec("CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT, folder INT, attachment TEXT DEFAULT \'0\')");
// Folder 1 is public, 2 is private.
$db->exec("INSERT INTO files (name, folder) VALUES (\'a.jpg\', 1), (\'b.jpg\', 1), (\'c.jpg\', 1), (\'closed.jpg\', 2), (\'cover.jpg\', 1), (\'x.jpg\', 1), (\'y z.jpg\', 1)");
$db->exec("CREATE TABLE folder (folder_id INT, folder_parent INT, folder_name TEXT)");
$db->exec("INSERT INTO products_images_xref (product, file_name) VALUES (1, \'a.jpg\'), (2, \'y z.jpg\'), (1, \'b.jpg\')");
// Product 1 saved again, dragged into another order, between two of product 2.
$db->exec("DELETE FROM products_images_xref WHERE product = 1");
$db->exec("INSERT INTO products_images_xref (product, file_name, sort_order) VALUES (1, \'a.jpg\', 7), (1, \'https://cdn.example.com/0.jpg\', 2), (2, \'x.jpg\', 0), (1, \'closed.jpg\', 3), (1, \'b.jpg\', 4), (1, \'\', 5), (1, \'gone.jpg\', 6), (1, \'c.jpg\', 1)");
function e($value) { return str_replace("\'", "\'\'", (string) $value); }
function db_items($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has() { return true; }
function db_page_items($sql) { return db_items($sql); }
function pg_page_read($text, $read) { return call_user_func($read); }
function encode_url_path($path) { return str_replace("%2F", "/", rawurlencode((string) $path)); }
function pg_normalize_url_slashes($url) { return $url; }
function pg_feed_structured_data_on() { return true; }
function pg_files_public_sql() { return "(files.folder IN (1)) AND (files.attachment = \'0\')"; }
function pg_recycle_bin_folder_ids() { return array(); }
function pg_product_picture_key($name) { return strtolower($name); }
function pg_shop_picture_texts($ids) { global $texts; return $texts; }
require_once(PG_FUNCTIONS_DIR . "/includes/fn/product_own_picture.php");
' . implode("\n", array_map('pg_test_function_source', $functions)) . '
$list = pg_sw_list_product_read(array(array("id" => 1, "image_name" => "cover.jpg"), array("id" => 2, "image_name" => ""), array("id" => 3, "image_name" => "a.jpg")), array("product.images" => true));
echo json_encode(array(
	"list" => array_map(function ($rows) { return array_column($rows, "__gallery_url"); }, $list["product.images"]),
	"feed" => _pg_product_rss_galleries(array(2, 1, 3)),
	"jsonld" => pg_product_jsonld_images(1, "cover.jpg"),
	"jsonld_texts" => call_user_func(function () { global $texts; $texts = array(1 => array("cover.jpg" => "A \\"mug\\"")); return array(array_slice(pg_product_jsonld_images(1, "cover.jpg"), 0, 2), pg_product_jsonld_images(9, "cover.jpg"), pg_product_jsonld_image_value(array("cover.jpg"), null, "https://shop.example/", $texts[1])); }),
));');
}

function test_product_pictures_shop_order_in_lists()
{
	$run = product_pictures_shop_order_run();

	if ($run === null) {
		return;
	}

	pg_assert_true(isset($run['list']), isset($run['error']) ? $run['error'] : 'the readers ran');
	pg_assert_same(
		array('/cover.jpg', '/c.jpg', 'https://cdn.example.com/0.jpg', '/closed.jpg', '/b.jpg', '/a.jpg'),
		$run['list'][1], 'the main picture, then the order saved; a picture on another site by its own address, one whose file was deleted left out');
	pg_assert_same(array('/y%20z.jpg', '/x.jpg'), $run['list'][2], 'another product, written in between');
	pg_assert_same(array('/a.jpg'), $run['list'][3], 'one with its main picture alone');
}

function test_product_pictures_shop_order_in_the_page_feed()
{
	$run = product_pictures_shop_order_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('c.jpg', 'https://cdn.example.com/0.jpg', 'b.jpg', 'a.jpg'), $run['feed'][1], 'the order saved, a closed and a deleted file left out');
	pg_assert_same(array('y z.jpg', 'x.jpg'), $run['feed'][2], 'another product');
	pg_assert_false(isset($run['feed'][3]), 'one without further pictures');
}

function test_product_pictures_shop_order_in_structured_data()
{
	$run = product_pictures_shop_order_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(
		array('https://shop.example/cover.jpg', 'https://shop.example/c.jpg', 'https://cdn.example.com/0.jpg', 'https://shop.example/b.jpg', 'https://shop.example/a.jpg'),
		$run['jsonld'], 'the picture, then the order saved');

	$with = array('@type' => 'ImageObject', 'url' => 'https://shop.example/cover.jpg', 'caption' => 'A "mug"');
	pg_assert_same(array($with, 'https://shop.example/c.jpg'), $run['jsonld_texts'][0], 'a picture with an alt text carries it, one without is its address');
	pg_assert_same('https://shop.example/cover.jpg', $run['jsonld_texts'][1], 'another product\'s text is not its own');
	pg_assert_same(array($with), $run['jsonld_texts'][2]);
}

// The designed product page: the pictures drawn, those of its variants and
// the ^^__gallery_image_N^^ fields come from the shared reader.
function test_product_pictures_shop_order_on_the_designed_page()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	pg_assert_same(3, preg_match_all('/pg_product_more_images\((?!\))/', $source), 'the listing, the variants and the feeds');
	pg_assert_same(2, substr_count($source, 'pg_shop_gallery('), 'the page and its fields');
	pg_assert_same(0, preg_match('/SELECT (?:product, )?file_name FROM products_images_xref/', $source), 'no read of its own');
}

// The shared reader alone knows the order: another ORDER BY loses the one the
// shop saved, and so does a join, whose first table the server picks.
function test_product_pictures_shop_order_no_sorted_read()
{
	$bad = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$code = file_get_contents($file->getPathname());

		if (strpos($code, 'products_images_xref') === false) {
			continue;
		}

		preg_match_all('/FROM\s+products_images_xref\b.*?"\s*[),;]/is', $code, $queries);

		foreach ($queries[0] as $query) {
			if (preg_match('/ORDER\s+BY|\bJOIN\b/i', $query)) {
				$bad[] = substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1);
			}
		}
	}

	pg_assert_same(array(), $bad, 'reads of products_images_xref with ORDER BY or a join');
}

// The product screen's printed label and the printed order.
function test_product_pictures_shop_order_printed_ones_use_the_address()
{
	$label = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');
	$print = pg_test_read_source(PG_FUNCTIONS_DIR . '/print_order.php');

	pg_assert_contains("'productImageSrc' => pg_file_page_address(", $label, 'the label');
	pg_assert_same(3, substr_count($print, 'src="\' .  h(pg_file_page_address($image_name))') + substr_count($print, 'src="\' . h(pg_file_page_address($image_name))'), 'the lines of a parcel and the others');
	pg_assert_same(0, substr_count($print, 'pg_product_picture_url('), 'no address without the file\'s change time');
}
