<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the writer of a product's pictures leaves in a small shop in SQLite,
 * once with the tables as they were before the pictures had an order and an
 * alt text of their own ("old") and once with them ("new"). A process of its
 * own, because the test runner has the real db_items(). It prints JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

require_once(__DIR__ . '/sqlite.php');
require_once(__DIR__ . '/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');

$pg_new = false;
$pg_shop = null;

function pg_product_attribute_kinds_ready() { return false; }
function pg_schema_has($table, $column = null) { global $pg_new; return $pg_new; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_page_items($sql) { return db_items($sql); }
function db_item($sql) { return current(db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? (string) current($row) : ''; }
function db($sql) { global $pg_shop; return $pg_shop->exec(str_replace(' LIMIT 1', '', $sql)); }

eval(pg_test_function_text('includes/fn/ecommerce.php', 'pg_product_more_images'));
eval(pg_test_function_text('import_products_f.php', 'pg_products_import_picture_first'));

// "cover | the others", as the readers give them.
function pg_run_pictures($product_id)
{
	$cover = db_value("SELECT image_name FROM products WHERE id = '" . $product_id . "'");

	return $cover . ' | ' . implode(' ', pg_product_more_images(array($product_id))[$product_id] ?? array());
}

// "name=alt" of every picture, the cover first.
function pg_run_alt($product_id)
{
	$cover = db_item("SELECT image_name AS file_name, image_alt AS alt FROM products WHERE id = '" . $product_id . "'");

	return implode(' ', array_map(function ($row) {
		return $row['file_name'] . '=' . $row['alt'];
	}, array_merge(array($cover), db_items("SELECT file_name, alt FROM products_images_xref WHERE product = '" . $product_id . "' ORDER BY sort_order"))));
}

// The same shop's pictures get texts of their own.
function pg_run_alts()
{
	$run = array();

	pg_product_images_write(5, array('a.jpg', 'b.jpg', 'c.jpg'), 'db', array(), array('a.jpg' => 'Lamp', 'C.JPG' => "O'Neil"));
	$run['given'] = pg_run_alt(5);

	pg_product_images_write(5, array('c.jpg', 'a.jpg', 'b.jpg'));
	$run['reordered'] = pg_run_alt(5);

	pg_product_images_write(5, array('c.jpg', 'a.jpg', 'b.jpg'), 'db', array(), array('a.jpg' => '', 'b.jpg' => "  Two\n lines\t"));
	$run['changed'] = pg_run_alt(5);

	pg_product_images_copy(5, 6);
	$run['copy'] = pg_run_alt(6);

	pg_product_images_write(5, array('new.jpg', 'b.jpg'), 'db', array('c.jpg' => 'new.jpg'));
	$run['moved'] = pg_run_alt(5);

	pg_product_images_write(5, array('b.jpg'));
	pg_product_images_write(5, array('b.jpg', 'new.jpg'));
	$run['taken_off'] = pg_run_alt(5);

	// An import names another main picture, then one of the gallery.
	pg_product_images_write(5, array('a.jpg', 'b.jpg'), 'db', array(), array('a.jpg' => 'Lamp', 'b.jpg' => 'Box'));
	pg_products_import_picture_first(5, 'x.jpg');
	$run['imported'] = pg_run_alt(5);
	pg_products_import_picture_first(5, 'b.jpg');
	$run['imported_gallery'] = pg_run_alt(5);

	$run['long'] = mb_strlen(pg_product_picture_alt_text(str_repeat('ş', 300)), 'UTF-8');
	$run['read'] = pg_product_image_alts(array(5, 6, 7));
	$run['old_order'] = array(array_map('intval', array_column(db_items("SELECT sort_order FROM products_images_xref WHERE product = 6 ORDER BY id"), 'sort_order')), pg_run_pictures(7));

	return $run;
}

$out = array();

foreach (array('old' => false, 'new' => true) as $shop => $pg_new) {
	$pg_shop = pg_test_sqlite();
	$pg_shop->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, image_name TEXT DEFAULT ''" . ($pg_new ? ", image_alt TEXT DEFAULT ''" : '') . ");
		CREATE TABLE products_images_xref (" . ($pg_new ? 'id INTEGER PRIMARY KEY AUTOINCREMENT, ' : '') . "product INT, file_name TEXT" . ($pg_new ? ", sort_order INT DEFAULT 0, alt TEXT DEFAULT ''" : '') . ");
		INSERT INTO products (id, image_name) VALUES (5, 'front.jpg'), (6, ''), (7, ''), (8, '');
		INSERT INTO products_images_xref (product, file_name) VALUES (5, 'lit.jpg'), (7, 'lit.jpg'), (5, 'dark.jpg')");

	$run = array('start' => pg_run_pictures(5));

	pg_product_images_write(5, array('dark.jpg', 'front.jpg', 'lit.jpg'));
	$run['reordered'] = pg_run_pictures(5);

	pg_product_images_copy(5, 6);
	$run['copy'] = pg_run_pictures(6);

	pg_product_images_copy(7, 8);
	$run['no_cover_copy'] = pg_run_pictures(8);

	pg_products_import_picture_first(6, 'LIT.jpg ') && db("UPDATE products SET image_name = 'lit.jpg' WHERE id = 6");
	$run['imported'] = pg_run_pictures(6);
	$run['imported_again'] = array(pg_products_import_picture_first(6, 'lit.jpg'), pg_products_import_picture_first(6, ' '));

	pg_product_images_write(5, array());
	$run['emptied'] = pg_run_pictures(5);

	if ($pg_new) {
		$run['alts'] = pg_run_alts();
	}

	$out[$shop] = $run;
}

echo json_encode($out);
