<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures a page of the shop draws (includes/fn/shop_pictures.php):
 * a product whose picture's file was deleted is drawn as one without a
 * picture, or with the first of its gallery that is there, and a page asks
 * the File Manager once for all its products. What counts as deleted is
 * tested in product_own_picture_test.php.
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
 * What the functions answer over a small shop in SQLite, in a process of
 * their own.
 *
 * @return array|null null when this PHP has no SQLite
 */
function shop_deleted_pictures_run()
{
	static $answer = false;

	if ($answer !== false) {
		return $answer;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return $answer = null;
	}

	return $answer = pg_test_php_run('
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
define("PG_FUNCTIONS_DIR", $pg_dir);
$db = new PDO("sqlite::memory:");
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$db->exec("CREATE TABLE folder (folder_id INT, folder_parent INT, folder_name TEXT)");
$db->exec("CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT, folder INT)");
$db->exec("CREATE TABLE products (id INT, image_name TEXT)");
$db->exec("CREATE TABLE products_images_xref (product INT, file_name TEXT)");
$db->exec("CREATE TABLE product_groups_images_xref (product_group INT, file_name TEXT)");
$db->exec("CREATE TABLE order_items (order_id INT, product_id INT)");
// Folder 1 is public, 2 is private, 90 is the Recycle Bin.
$db->exec("INSERT INTO files (name, folder) VALUES (\'front.jpg\', 1), (\'side.jpg\', 1), (\'back.jpg\', 1), (\'members.jpg\', 2), (\'binned.jpg\', 90)");
$db->exec("INSERT INTO products VALUES (1, \'front.jpg\'), (2, \'gone.jpg\'), (3, \'gone.jpg\'), (4, \'\'), (5, \'binned.jpg\'), (6, \'members.jpg\'), (7, \'https://cdn.example.com/a.jpg\')");
$db->exec("INSERT INTO products_images_xref VALUES (1, \'back.jpg\'), (3, \'gone-too.jpg\'), (3, \'side.jpg\'), (3, \'back.jpg\'), (4, \'side.jpg\')");
$db->exec("INSERT INTO product_groups_images_xref VALUES (3, \'side.jpg\'), (3, \'gone.jpg\')");
$db->exec("INSERT INTO order_items VALUES (10, 1), (10, 3), (10, 3), (10, 2), (10, 4), (11, 6)");
$db->exec("INSERT INTO folder VALUES (1, 0, \'Home\'), (5, 1, \'Product placeholders\')");
$db->exec("INSERT INTO files (name, folder) VALUES (\'tile.png\', 5)");
$db->exec("INSERT INTO products VALUES (20, \'tile.png\'), (21, \'tile.png\'), (22, \'gone.jpg\'), (23, \'tile.png\')");
$db->exec("INSERT INTO products_images_xref VALUES (21, \'gone.jpg\'), (21, \'side.jpg\'), (21, \'back.jpg\'), (22, \'tile.png\'), (22, \'back.jpg\'), (23, \'https://cdn.example.com/b.jpg\')");
define("URL_SCHEME", "https://"); define("HOSTNAME_SETTING", "shop.example.com"); define("PATH", "/");
function pg_files_public_sql() { return "(files.folder IN (1, 5))"; }
$queries = 0;
function pg_schema_has() { return false; }
function e($value) { return str_replace("\'", "\'\'", (string) $value); }
function db_items($sql) { global $db, $queries; $queries++; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { global $db, $queries; $queries++; return $db->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_page_items($sql) { return db_items($sql); }
function pg_page_read($text, $read) { return call_user_func($read); }
function pg_recycle_bin_folder_ids() { return array(90); }
function counted($call) { global $queries; $queries = 0; $value = $call(); return array($value, $queries); }
require_once(PG_FUNCTIONS_DIR . "/includes/fn/shop_pictures.php");
' . pg_test_function_source('pg_product_more_images') . '
' . pg_test_function_source('pg_product_jsonld_images') . '
' . pg_test_function_source('pg_product_jsonld_image_value') . '
' . pg_test_function_source('pg_normalize_url_slashes') . '
' . pg_test_function_source('encode_url_path') . '
$row = function ($id, $name, $type = "product") { return array("id" => $id, "type" => $type, "image_name" => $name); };
$names = function ($rows) { return array_column($rows, "image_name"); };
echo json_encode(array(
	"page" => counted(function () use ($row, $names) {
		return $names(pg_shop_rows_pictures(array($row(1, "front.jpg"), $row(2, "gone.jpg"), $row(4, ""), $row(5, "binned.jpg"), $row(6, "members.jpg"), $row(7, "https://cdn.example.com/a.jpg"))));
	}),
	"all_there" => counted(function () use ($row, $names) {
		return $names(pg_shop_rows_pictures(array($row(1, "front.jpg"), $row(4, ""), $row(6, "members.jpg"))));
	}),
	"no_picture" => counted(function () use ($row, $names) { return $names(pg_shop_rows_pictures(array($row(4, "")))); }),
	"groups" => counted(function () use ($row, $names) {
		return $names(pg_shop_rows_pictures(array($row(3, "gone.jpg", "product group"), $row(3, "gone.jpg"))));
	}),
	"groups_alone" => pg_shop_rows_pictures(array(array("id" => 3, "image_name" => "gone.jpg")), ""),
	"lines" => $names(pg_shop_rows_pictures(array(
		"a" => array("id" => 51, "product_id" => 3, "image_name" => "gone.jpg"),
		"b" => array("id" => 52, "product_id" => 3, "image_name" => "gone.jpg"),
		"c" => array("id" => 3, "product_id" => null, "image_name" => null)), "product_id")),
	"keys" => array_keys(pg_shop_rows_pictures(array("a" => $row(3, "gone.jpg"), "b" => $row(1, "front.jpg")))),
	"failed_read" => pg_shop_rows_pictures(false),
	"given" => counted(function () use ($row) {
		return pg_shop_rows_pictures_given(array("a" => $row(1, "front.jpg"), "b" => $row(20, "tile.png"), "c" => $row(21, "tile.png"), "d" => $row(22, "gone.jpg"),
			"e" => $row(23, "tile.png"), "f" => $row(21, "tile.png", "product group"), "g" => $row(4, ""), "h" => $row(3, "gone.jpg")));
	}),
	"given_none" => counted(function () use ($row, $names) { return $names(pg_shop_rows_pictures_given(array($row(4, "")))); }),
	"given_one" => array(pg_shop_picture_given("tile.png", 21), pg_shop_picture_given("tile.png"), pg_shop_picture_given("front.jpg", 1)),
	"given_products" => pg_shop_product_pictures(array(20, 21)),
	"drawn" => pg_shop_picture("tile.png", 21),
	"jsonld" => array(pg_product_jsonld_images(20, "tile.png"), pg_product_jsonld_images(21, "tile.png"), pg_product_jsonld_images(1, "front.jpg")),
	"order" => counted(function () { return pg_shop_order_pictures(10); }),
	"products" => pg_shop_product_pictures(array("1", 2, 3, 0)),
	"product_page" => pg_shop_item_pictures("gone.jpg", pg_shop_gallery(3)),
	"group_page" => pg_shop_item_pictures("gone.jpg", pg_shop_gallery(3, false), false),
	"bare_page" => pg_shop_item_pictures("", pg_shop_gallery(2)),
	"one" => array(pg_shop_picture("gone.jpg", 3), pg_shop_picture("gone.jpg"), pg_shop_picture("members.jpg", 6), pg_shop_picture(null)),
));');
}

function test_shop_deleted_pictures_of_a_page()
{
	$run = shop_deleted_pictures_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array('front.jpg', '', '', '', 'members.jpg', 'https://cdn.example.com/a.jpg'), $run['page'][0],
		'deleted for good and in the Recycle Bin: none; a private folder and another site: drawn');
	pg_assert_same(3, $run['page'][1], 'the files, the tiles and the galleries of those that are gone, once for the page');
	pg_assert_same(array(array('front.jpg', '', 'members.jpg'), 2), $run['all_there'], 'no gallery is read while no picture is gone');
	pg_assert_same(array(array(''), 0), $run['no_picture'], 'nothing is asked of a page without pictures');
	pg_assert_same(array(), $run['failed_read']);
}

function test_shop_deleted_pictures_gallery_stands_in()
{
	$run = shop_deleted_pictures_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('', 'side.jpg'), $run['groups'][0], 'a product group has its main picture alone');
	pg_assert_same(array(array('id' => 3, 'image_name' => '')), $run['groups_alone']);
	pg_assert_same(array('side.jpg', 'side.jpg', null), $run['lines'], 'two lines of one product show the same picture; a line whose product was removed none');
	pg_assert_same(array('a', 'b'), $run['keys']);
	pg_assert_same(array('image_name' => 'side.jpg', 'gallery' => array('back.jpg')), $run['product_page'], 'and it is not drawn twice');
	pg_assert_same(array('image_name' => '', 'gallery' => array('side.jpg')), $run['group_page']);
	pg_assert_same(array('image_name' => '', 'gallery' => array()), $run['bare_page']);
	pg_assert_same(array('side.jpg', '', 'members.jpg', ''), $run['one']);
}

// The feeds, Mailchimp, the share picture and the structured data: a drawn
// placeholder is no picture of the product.
function test_shop_pictures_given_leave_the_placeholders_out()
{
	$run = shop_deleted_pictures_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array(
		'a' => 'front.jpg',
		'b' => '',
		'c' => 'side.jpg',
		'd' => 'back.jpg',
		'e' => 'https://cdn.example.com/b.jpg',
		'f' => '',
		'g' => '',
		'h' => 'side.jpg',
	), array_column(array_map(function ($key, $row) { return array($key, $row['image_name']); }, array_keys($run['given'][0]), $run['given'][0]), 1, 0),
		'none of its own: none; the first real picture of the gallery stands in, of a product alone');
	pg_assert_true($run['given'][1] <= 10, 'whatever the number of rows');
	pg_assert_same(array(array(''), 0), $run['given_none']);
	pg_assert_same(array('side.jpg', '', 'front.jpg'), $run['given_one']);
	pg_assert_same(array(20 => '', 21 => 'side.jpg'), $run['given_products']);
	pg_assert_same('tile.png', $run['drawn'], 'the shop itself still draws it');
	pg_assert_same(array('', array('https://shop.example.com/side.jpg', 'https://shop.example.com/back.jpg'),
		array('https://shop.example.com/front.jpg', 'https://shop.example.com/back.jpg')), $run['jsonld']);
}

// Every place a product's picture leaves the site from.
function test_shop_pictures_given_where_they_leave_the_site()
{
	foreach (array(
		array('includes/api/outbound/listings.php', 'pg_product_pictures_keep_open($names, pg_product_pictures_given($names))', 1),
		array('includes/fn/product_feeds.php', '$open_pictures = pg_product_pictures_given(', 1),
		array('includes/fn/widgets_catalog.php', '$open = pg_product_pictures_given(', 1),
		array('includes/fn/widgets_catalog.php', 'pg_shop_rows_pictures_given($products)', 1),
		array('includes/fn/widgets_catalog.php', 'pg_shop_picture_given($product[\'image_name\'], $_pid)', 1),
		array('get_page.php', 'pg_shop_rows_pictures_given(db_items("SELECT id, image_name FROM product_groups', 1),
		array('get_page_content.php', 'pg_shop_picture_given(', 3),
		array('mailchimp.php', 'pg_shop_rows_pictures_given(', 3),
	) as $place) {
		pg_assert_same($place[2], substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $place[0]), $place[1]), $place[0] . ': ' . $place[1]);
	}
}

function test_shop_deleted_pictures_of_an_order_are_read_once()
{
	$run = shop_deleted_pictures_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('front.jpg', $run['order'][0][1]);
	pg_assert_same('', $run['order'][0][2]);
	pg_assert_same('side.jpg', $run['order'][0][3]);
	pg_assert_false(isset($run['order'][0][4]), 'a product without a picture has no entry');
	pg_assert_true($run['order'][1] <= 6, 'whatever the number of lines and recipients');
	pg_assert_same(array(1 => 'front.jpg', 2 => '', 3 => 'side.jpg'), $run['products']);
}

function test_shop_deleted_pictures_code_loop()
{
	$code = '<b>^^image_loop_start^^<img src="^^image_url^^" alt="^^image_alt^^">^^image_loop_end^^</b>';

	pg_assert_same('<b><img src="/a.jpg" alt="Tea"><img src="/b.jpg" alt="Tea"></b>', pg_shop_code_with_pictures($code, array('', '/a.jpg', '/b.jpg'), 'Tea'));
	pg_assert_same('<b><img src="/a.jpg" alt="Tea"><img src="/b.jpg" alt="5 &lt; 6"></b>', pg_shop_code_with_pictures($code, array('/a.jpg', '/b.jpg'), 'Tea', array('b.jpg' => '5 < 6')), 'a picture\'s own alt text');
	pg_assert_same('', pg_shop_code_with_pictures($code, array(''), 'Tea'), 'without a picture the code is not printed');
	pg_assert_same('<p>Plain</p>', pg_shop_code_with_pictures('<p>Plain</p>', array(), ''));
	pg_assert_same('^^image_loop_end^^^^image_url^^^^image_loop_start^^', pg_shop_code_with_pictures('^^image_loop_end^^^^image_url^^^^image_loop_start^^', array('/a.jpg'), ''));
	pg_assert_same('', pg_shop_code_with_pictures(null, array('/a.jpg'), ''));
}

// Each page's file, what it asks with, and what it draws after.
function test_shop_deleted_pictures_pages_ask_before_they_draw()
{
	$line = "\$item['image_name'] = \$line_pictures[\$item['product_id']] ?? '';";
	$url = "\$item['image_url'] = pg_product_picture_url(\$item['image_name'], PATH);";

	foreach (array(
		array('get_catalog.php', '$items = pg_shop_rows_pictures($items);', $url, 2),
		array('get_catalog.php', 'pg_shop_rows_pictures(array_merge(array_values($featured_items), array_values($new_items)))', "\$featured_item['image_name'] != ''", 1),
		array('get_catalog.php', 'pg_shop_item_pictures(', 'pg_shop_code_with_pictures(', 2),
		array('get_catalog_detail.php', 'pg_shop_item_pictures(', '$item_picture_addresses[] = pg_product_picture_url($item_picture, PATH);', 1),
		array('get_catalog_detail.php', '$products = pg_shop_rows_pictures($products);', "pg_file_script_name(\$product['image_name'])", 1),
		array('get_catalog_item.php', "if (empty(\$request['pictures_read'])) {", $url, 1),
		array('get_cross_sell_items.php', '$items = pg_shop_rows_pictures($items);', "pg_product_picture_url(\$item['image_name'], PATH)", 1),
		array('get_search_results.php', '$catalog_items = pg_shop_rows_pictures($catalog_items);', $url, 1),
		array('get_shopping_cart.php', '$line_pictures = pg_shop_order_pictures($order_id);', $line, 1),
		array('get_express_order.php', '$line_pictures = pg_shop_order_pictures($order_id);', $line, 1),
		array('get_order_preview.php', '$line_pictures = pg_shop_order_pictures($order_id);', $line, 1),
		array('get_order_receipt.php', '$line_pictures = pg_shop_order_pictures($order_id);', $line, 1),
		array('get_view_order_screen_content.php', '$line_pictures = pg_shop_order_pictures($order_id);', $line, 1),
		array('get_shipping_method.php', "\$items = pg_shop_rows_pictures(\$items, 'product_id');", $url, 1),
		array('get_order_form.php', '$products = pg_shop_rows_pictures($products);', "pg_product_picture_url(\$product['image_name'], PATH)", 1),
		array('get_page.php', '$rss_product_pictures = pg_shop_product_pictures(', '<g:image_link>', 1),
		array('get_page_content.php', 'pg_shop_picture_given(', 'pg_og_image_from_file_name($image_name)', 3),
		array('mailchimp.php', '$products = pg_shop_rows_pictures_given($products);', "pg_product_picture_url(\$product['image_name'])", 1),
		array('includes/panel/commerce.php', 'pg_shop_item_pictures(', "\$product['image_url']       =", 1),
		array('includes/fn/widgets.php', "\$rows = pg_shop_rows_pictures(\$rows, 'item_id', 'image_name');", "\$rows[\$i]['image'] = pg_product_picture_url(", 1),
		array('includes/fn/widgets.php', "\$item_rows = pg_shop_rows_pictures(\$item_rows, 'product_id');", "pg_product_picture_url(\$r['image_name'] ?? '', \$output_base)", 1),
		array('includes/fn/widgets_cart.php', "\$rows = pg_shop_rows_pictures(\$rows, 'product_id');", "pg_product_picture_url(\$r['image_name'] ?? '', \$output_base)", 1),
		array('includes/fn/widgets_cart.php', "\$items = pg_shop_rows_pictures(\$items, 'product_id');", "\$items[\$_i]['image'] =", 1),
		array('includes/fn/widgets_catalog.php', '$products = pg_shop_rows_pictures($products);', "pg_product_picture_url(\$p['image_name'] ?? '', \$base_path)", 1),
		array('includes/fn/widgets_catalog.php', "\$children = pg_shop_rows_pictures(\$children, '');", "pg_product_picture_url(\$cg['image_name'] ?? '', \$base_path)", 1),
		array('includes/fn/widgets_catalog.php', '$rows = pg_shop_rows_pictures($rows);', '_civ_normalize_xsell_item(array(', 1),
		array('includes/fn/widgets_catalog.php', "\$_civ_var_rows[\$_vi]['product_image'] = \$_civ_var_covers[(int)\$_vr['product_id']]['image_name'];", "pg_file_page_address((string)\$_vr['product_image'], \$base_path)", 1),
		array('includes/fn/widgets_lists_cart.php', "pg_shop_rows_pictures(\$rows, 'product_id')", "pg_product_picture_url(\$r['image_name'], \$base)", 1),
		array('includes/fn/widgets_lists_product.php', "pg_shop_rows_pictures(\$parts, 'product_id')", 'pg_sw_list_product_bundle_rows($bundles[$pid]', 1),
		array('includes/fn/widgets_order_form.php', 'return pg_shop_rows_pictures(db_items(', "pg_product_picture_url(\$p['image_name'], PATH)", 1),
		array('includes/fn/widgets_wishlist.php', 'pg_shop_rows_pictures($rows)', 'pg_wishlist_widget_html($tree', 1),
		array('includes/fn/collections.php', 'foreach (pg_shop_rows_pictures(db_items(', 'pg_coll_ref_product_fields($row', 1),
		array('includes/fn/cart_held.php', "pg_shop_rows_pictures(\$rows, 'product_id')", "pg_product_picture_url(\$row['image_name'], \$path)", 1),
		array('includes/api/resources/products.php', '$here = pg_product_pictures_read(', "pg_product_picture_shown(\$name, \$here)", 1),
		array('includes/api/resources/product_groups.php', '$here     = pg_product_pictures_read($pictures);', 'pg_product_picture_shown($name, $here)', 1),
	) as $page) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $page[0]);
		$asked = strpos($source, $page[1]);

		pg_assert_same($page[3], substr_count($source, $page[1]), $page[0] . ' asks: ' . $page[1]);
		pg_assert_true(($asked !== false) && (strpos($source, $page[2], $asked) !== false), $page[0] . ' draws after it has asked: ' . $page[2]);
	}
}
