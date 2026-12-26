<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the writers of a product's options and of its pictures leave of the
 * pictures a view's options are bound to, out of a small shop in SQLite:
 * product 5 with the choice Color and the view Light. A process of its own,
 * because the test runner has the real db_items(). It prints JSON.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_several_options.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
require_once(__DIR__ . '/function_text.php');
eval(pg_test_function_text('includes/fn/ecommerce.php', 'pg_product_more_images'));

$pg_shop = pg_test_sqlite();
$pg_shop->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, image_name TEXT, image_alt TEXT DEFAULT '');
	CREATE TABLE products_images_xref (id INTEGER PRIMARY KEY, product INT, file_name TEXT, sort_order INT DEFAULT 0, alt TEXT DEFAULT '');
	CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT, label TEXT, several INT DEFAULT 0, kind TEXT DEFAULT 'text', role TEXT DEFAULT 'choice', meaning TEXT DEFAULT '', unit TEXT DEFAULT '', view_list TEXT DEFAULT 'switch', view_product INT DEFAULT 1);
	CREATE TABLE product_attribute_options (id INTEGER PRIMARY KEY, product_attribute_id INT, label TEXT, sort_order INT);
	CREATE TABLE products_attributes_xref (product_id INT, attribute_id INT, option_id INT, sort_order INT, image_name TEXT DEFAULT '');
	INSERT INTO products (id, image_name) VALUES (5, 'front.jpg');
	INSERT INTO products_images_xref (product, file_name) VALUES (5, 'lit.jpg'), (5, 'dark.jpg');
	INSERT INTO product_attributes (id, name, label, role) VALUES (1, 'Color', '', 'choice'), (7, 'Light', '', 'view');
	INSERT INTO product_attribute_options VALUES (10, 1, 'Red', 1), (11, 1, 'Blue', 2), (71, 7, 'Lit', 1), (72, 7, 'Unlit', 2);
	INSERT INTO products_attributes_xref VALUES (5, 1, 10, 1, ''), (5, 7, 71, 2, 'lit.jpg')");

$pg_reads = 0;
$pg_writes = 0;

function pg_schema_has() { return true; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop, $pg_reads; $pg_reads++; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_page_items($sql) { return db_items($sql); }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { return preg_match('/GET_LOCK|RELEASE_LOCK/', $sql) ? 1 : (string) current(db_values($sql)); }
function db($sql) { global $pg_shop, $pg_writes; $pg_writes++; return $pg_shop->exec(str_replace(' LIMIT 1', '', $sql)); }

function pg_run_rows()
{
	return implode(' ', array_map(function ($row) {
		return $row['attribute_id'] . ':' . $row['option_id'] . '=' . $row['image_name'];
	}, db_items('SELECT * FROM products_attributes_xref WHERE product_id = 5 ORDER BY sort_order')));
}

// The product screen's save, as pg_pb_update_product() calls it.
function pg_run_save($color, $pictures = array(), $were = array())
{
	pg_product_options_screen_write(5, array(array('attribute_id' => 1, 'option_id' => $color)), array('view_pictures' => $pictures, 'view_were' => $were));

	return pg_run_rows();
}

$out = array('start' => pg_run_rows());

$pg_writes = 0;
$out['unchanged'] = array(pg_run_save(10, array(71 => 'lit.jpg', 72 => ''), array(71 => 'lit.jpg', 72 => '')), $pg_writes);
$out['not_drawn'] = pg_run_save(10);
$out['changed'] = pg_run_save(11, array(71 => 'lit.jpg', 72 => 'dark.jpg'), array(71 => 'lit.jpg', 72 => ''));

// The screen writes the pictures first, without lit.jpg.
db("DELETE FROM products_images_xref WHERE file_name = 'lit.jpg'");
$out['picture_gone'] = pg_run_save(11, array(71 => '', 72 => 'dark.jpg'), array(71 => 'lit.jpg', 72 => 'dark.jpg'));

pg_product_images_write(5, array('dark.jpg', 'front.jpg'));
$out['images_reordered'] = pg_run_rows();
pg_product_images_write(5, array('dark-copy.jpg', 'front.jpg'), 'db', array('dark.jpg' => 'dark-copy.jpg'));
$out['images_moved'] = pg_run_rows();
pg_product_images_write(5, array('front.jpg'));
$out['images_replaced'] = pg_run_rows();

$pg_shop->exec("UPDATE product_attributes SET role = 'choice'");
pg_product_attribute_settings(true);
$pg_reads = 0;
pg_product_images_write(5, array('front.jpg', 'dark.jpg'));
$out['reads_without_views'] = $pg_reads;

echo json_encode($out);
