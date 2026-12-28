<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product on sale without a picture of its own
 * (includes/fn/product_own_picture.php): the condition the products list's
 * view and the warnings share, the view, and what the Workspace's quick
 * create and change cards say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/quick_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

function test_product_no_picture_sql()
{
	$sql = pg_product_no_picture_sql();

	pg_assert_contains('products.id NOT IN (SELECT covers.id', $sql, 'no main picture');
	pg_assert_contains('products.id NOT IN (SELECT gallery.product', $sql, 'none in the gallery either');
	pg_assert_same(2, substr_count($sql, pg_product_own_picture_file_sql()), 'the files are asked of the main picture and of the gallery');
	pg_assert_contains('files.name IS NOT NULL', $sql, 'a file without a name does not empty the answer');

	// The gallery table has no index: a subquery that named the outer
	// product would read it whole for every product.
	pg_assert_same(2, substr_count($sql, 'products.'), 'nothing correlated');
	pg_assert_false(stripos($sql, 'exists') !== false);
}

/**
 * The pictures' own SQL over a shop in memory. The functions run in a
 * namespace whose database is SQLite, with a collation that compares as
 * utf8mb4_unicode_ci does: without case and accents.
 *
 * @return string the namespace
 */
function product_own_picture_test_shop()
{
	static $made = false;

	if ($made) {
		return 'PgOwnPicture\\';
	}

	$made = true;
	$code = 'namespace PgOwnPicture;
		const PG_PRODUCT_PLACEHOLDER_FOLDER = "Product placeholders";
		class Shop { public static $db; public static $queries = 0; }
		function e($value) { return \SQLite3::escapeString((string) $value); }
		function lang($text) { return \lang($text); }
		function h($text) { return \h($text); }
		function encode_json($value) { return \encode_json($value); }
		function pg_recycle_bin_folder_ids() { return array(90, 91); }
		function pg_files_public_sql() { return \pg_files_public_sql_for(array(1, 5)); }
		function pg_seo_schema_ready() { return true; }
		function db($sql) { Shop::$db->exec($sql); }
		function db_items($sql) {
			Shop::$queries++;
			$rows = array();
			$result = Shop::$db->query($sql);
			while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; }
			return $rows;
		}
		function db_values($sql) {
			return array_map(function ($row) { return reset($row); }, db_items($sql));
		}
	';

	require_once(PG_FUNCTIONS_DIR . '/seo.php');

	foreach (array(
		'pg_product_placeholder_folder_sql', 'pg_product_placeholder_names_sql',
		'pg_product_picture_is_address', 'pg_product_picture_address_sql', 'pg_product_picture_here_sql',
		'pg_product_pictures_with_file', 'pg_product_pictures_open', 'pg_product_pictures_given',
		'pg_product_own_picture_file_sql', 'pg_product_own_picture_ids_sql', 'pg_product_no_picture_sql',
		'pg_product_on_sale_no_picture_where', 'pg_product_picture_gone_name_sql', 'pg_product_picture_missing_sql',
		'pg_products_picture_missing', 'pg_product_pictures_read', 'pg_product_pictures_missing',
		'pg_product_picture_shown', 'pg_product_rows_pictures_shown',
		'pg_product_pictures_gone_text', 'pg_product_picture_panel_url', 'pg_product_pictures_url',
		'pg_product_no_picture_list_url', 'pg_product_no_picture_warning',
		'pg_seo_image_check', 'pg_seo_refresh_pictures',
	) as $function) {
		$code .= "\n" . pg_test_function_source($function);
	}

	eval($code);

	$fold = function ($name) {
		return mb_strtolower(strtr((string) $name, array('Ü' => 'u', 'ü' => 'u', 'ö' => 'o', 'Ö' => 'o', 'ı' => 'i', 'İ' => 'i', 'ş' => 's', 'Ş' => 's', 'é' => 'e', 'É' => 'e')), 'UTF-8');
	};
	$db = new \SQLite3(':memory:');
	$db->enableExceptions(true);
	$db->createCollation('site', function ($a, $b) use ($fold) {
		return strcmp($fold($a), $fold($b));
	});
	$db->exec("CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_name TEXT);
		INSERT INTO folder VALUES (1, 0, 'Home'), (5, 1, 'Product placeholders'), (7, 1, 'Dealers'), (90, 0, 'Recycle Bin'), (91, 90, 'Old photos');
		CREATE TABLE files (name TEXT COLLATE site, folder INTEGER, attachment INTEGER DEFAULT 0);
		INSERT INTO files (name, folder) VALUES ('front.jpg', 1), ('side.jpg', 1), ('Urun_Çanta.JPG', 1), ('Résumé.png', 1),
			('tile.png', 5), ('dealer.jpg', 7), ('pgbin_4_binned.jpg', 90), ('in-binned-folder.jpg', 91), (NULL, 1);
		CREATE TABLE products (id INTEGER, name TEXT, enabled INTEGER, image_name TEXT COLLATE site, seo_analysis TEXT, seo_analysis_current INTEGER);
		CREATE TABLE products_images_xref (product INTEGER, file_name TEXT COLLATE site);
		CREATE TABLE product_groups (id INTEGER, name TEXT, image_name TEXT COLLATE site, seo_analysis TEXT, seo_analysis_current INTEGER)");
	\PgOwnPicture\Shop::$db = $db;

	foreach (product_own_picture_test_cases() as $id => $case) {
		$db->exec("INSERT INTO products VALUES (" . $id . ", 'Product " . $id . "', 1, '" . \SQLite3::escapeString($case[1]) . "', '', 0)");

		foreach ($case[2] as $name) {
			$db->exec('INSERT INTO products_images_xref VALUES (' . $id . ', ' . (($name === null) ? 'NULL' : "'" . \SQLite3::escapeString($name) . "'") . ')');
		}
	}

	return 'PgOwnPicture\\';
}

// id => what is wrong, main picture, gallery, why.
function product_own_picture_test_cases()
{
	return array(
		1  => array('', 'front.jpg', array(), 'a file that is there'),
		2  => array('none', '', array(), 'no picture yet'),
		3  => array('none', '', array('', null), 'empty rows of the gallery'),
		4  => array('gone', 'deleted.jpg', array(), 'the file was deleted'),
		5  => array('gone', 'deleted.jpg', array('also-deleted.jpg'), 'and those of the gallery'),
		6  => array('', 'deleted.jpg', array('side.jpg'), 'the cover is gone, the gallery has a real one'),
		7  => array('', 'https://images.example.com/bag.jpg', array(), 'an address on another site'),
		8  => array('', '', array('HTTP://images.example.com/bag.jpg'), 'one in the gallery'),
		9  => array('none', 'tile.png', array(), 'a placeholder alone'),
		10 => array('', 'tile.png', array('side.jpg'), 'a placeholder and a real one'),
		11 => array('gone', 'tile.png', array('deleted.jpg'), 'a placeholder and a deleted one'),
		12 => array('gone', 'binned.jpg', array(), 'in the Recycle Bin itself'),
		13 => array('gone', 'in-binned-folder.jpg', array(), 'in a folder of the Recycle Bin'),
		14 => array('', 'FRONT.JPG', array(), 'another letter case'),
		15 => array('', 'Ürün_çanta.jpg', array(), 'Turkish letters'),
		16 => array('', 'resume.PNG', array(), 'accents left out'),
		17 => array('', 'dealer.jpg', array(), 'in a private folder, still in the File Manager'),
		18 => array('gone', "dealer's.jpg", array(), 'a quote in the name'),
		19 => array('gone', 'httpfront.jpg', array(), 'a name that only begins like an address'),
	);
}

// The list, the SEO check and the warnings read the SQL; a change that is
// proposed is read by name. Both give the same answer.
function test_product_picture_missing_sql_and_names_agree()
{
	$shop = product_own_picture_test_shop();
	$cases = product_own_picture_test_cases();
	$missing = call_user_func($shop . 'pg_products_picture_missing', array_keys($cases));
	$listed = call_user_func($shop . 'db_values', 'SELECT products.id FROM products WHERE ' . call_user_func($shop . 'pg_product_on_sale_no_picture_where') . ' ORDER BY products.id');

	foreach ($cases as $id => $case) {
		pg_assert_same($case[0], $missing[$id] ?? '', 'SQL: ' . $case[3]);
		pg_assert_same($case[0], call_user_func($shop . 'pg_product_pictures_missing', array_merge(array($case[1]), $case[2])), 'names: ' . $case[3]);
		pg_assert_same($case[0] !== '', in_array($id, $listed, true), 'list: ' . $case[3]);
	}
}

// One reading of the files answers for all the rows of a bulk change.
function test_product_pictures_read_once()
{
	$shop = product_own_picture_test_shop();
	$read = call_user_func($shop . 'pg_product_pictures_read', array('front.jpg', 'tile.png', 'deleted.jpg'));
	$before = \PgOwnPicture\Shop::$queries;

	pg_assert_same('', call_user_func($shop . 'pg_product_pictures_missing', array('Front.jpg'), $read));
	pg_assert_same('none', call_user_func($shop . 'pg_product_pictures_missing', array('tile.png'), $read));
	pg_assert_same('gone', call_user_func($shop . 'pg_product_pictures_missing', array('deleted.jpg'), $read));
	pg_assert_same($before, \PgOwnPicture\Shop::$queries);
}

// What a panel list draws for a stored name: the name, or nothing when its
// file is gone. A private file and an address on another site are drawn.
function test_product_rows_pictures_shown()
{
	$shown = product_own_picture_test_shop() . 'pg_product_rows_pictures_shown';
	$cases = array(
		'its own'               => array('front.jpg', 'front.jpg'),
		'deleted'               => array('deleted.jpg', ''),
		'in the Recycle Bin'    => array('binned.jpg', ''),
		'in a binned folder'    => array('in-binned-folder.jpg', ''),
		'in a private folder'   => array('dealer.jpg', 'dealer.jpg'),
		'on another site'       => array('https://images.example.com/bag.jpg', 'https://images.example.com/bag.jpg'),
		'a placeholder'         => array('tile.png', 'tile.png'),
		'another letter case'   => array('FRONT.JPG', 'FRONT.JPG'),
		'Turkish letters'       => array('Ürün_çanta.jpg', 'Ürün_çanta.jpg'),
		'a quote in the name'   => array("dealer's.jpg", ''),
		'none'                  => array('', ''),
		'a line of no product'  => array(null, ''),
	);
	$rows = array();

	foreach ($cases as $why => $case) {
		$rows[$why] = array('name' => $why, 'image_name' => $case[0]);
	}

	$before = \PgOwnPicture\Shop::$queries;
	$out = $shown($rows);
	pg_assert_same(2, \PgOwnPicture\Shop::$queries - $before, 'two queries for all the rows');
	pg_assert_same(array_keys($rows), array_keys($out), 'the rows keep their keys and their order');

	foreach ($cases as $why => $case) {
		pg_assert_same($case[1], (string) $out[$why]['image_name'], $why);
		pg_assert_same($why, $out[$why]['name'], 'the rest of the row stays');
	}

	pg_assert_same(array(array('image' => 'side.jpg'), array('image' => '')), $shown(array(array('image' => 'side.jpg'), array('image' => 'deleted.jpg')), 'image'), 'under another key');
}

function test_product_rows_pictures_ask_once()
{
	$shown = product_own_picture_test_shop() . 'pg_product_rows_pictures_shown';
	$rows = array();

	for ($i = 0; $i < 200; $i++) {
		$rows[] = array('image_name' => 'photo-' . $i . '.jpg');
	}

	$before = \PgOwnPicture\Shop::$queries;
	$shown($rows);
	pg_assert_same(2, \PgOwnPicture\Shop::$queries - $before, '200 rows');

	$before = \PgOwnPicture\Shop::$queries;
	$rows = array(array('image_name' => ''), array('image_name' => null), array('name' => 'no column'), array('image_name' => 'https://images.example.com/bag.jpg'));
	pg_assert_same($rows, $shown($rows), 'nothing to ask: the rows come back as they are');
	pg_assert_same(array(), $shown(array()));
	pg_assert_same($before, \PgOwnPicture\Shop::$queries, 'and no query is sent');
}

// A list that opens the product's other pictures: those whose file is gone
// leave the viewer, and the first that is there stands in for a gone cover.
function test_product_rows_pictures_with_the_gallery()
{
	$shown = product_own_picture_test_shop() . 'pg_product_rows_pictures_shown';
	$rows = array(
		array('id' => '1', 'image_name' => 'front.jpg'),
		array('id' => '2', 'image_name' => 'deleted.jpg'),
		array('id' => '3', 'image_name' => 'deleted.jpg'),
		array('id' => '4', 'image_name' => ''),
		array('id' => '2', 'image_name' => 'deleted.jpg', 'type' => 'product_group'),
	);
	$more = array(1 => array('also-deleted.jpg', 'side.jpg'), 2 => array('binned.jpg', 'side.jpg', 'dealer.jpg'), 3 => array('also-deleted.jpg'), 4 => array('side.jpg'));
	$before = \PgOwnPicture\Shop::$queries;
	$out = call_user_func_array($shown, array($rows, 'image_name', &$more));

	pg_assert_same(2, \PgOwnPicture\Shop::$queries - $before, 'covers and galleries are asked together');
	pg_assert_same(array('front.jpg', 'side.jpg', '', '', ''), array_column($out, 'image_name'));
	pg_assert_same(array(1 => array('side.jpg'), 2 => array('dealer.jpg'), 3 => array(), 4 => array('side.jpg')), $more);
}

// The feeds ask for a file everyone can open: the same names, and the
// private folder left out.
function test_product_pictures_open_is_stricter()
{
	$shop = product_own_picture_test_shop();

	pg_assert_same(
		array('front.jpg' => true, 'ürün_çanta.jpg' => true),
		call_user_func($shop . 'pg_product_pictures_open', array('Front.jpg', 'Ürün_çanta.jpg', 'dealer.jpg', 'binned.jpg', 'in-binned-folder.jpg', 'deleted.jpg', '')));
}

// What leaves the site as a picture of the product: a file everyone can open
// that is no placeholder.
function test_product_pictures_given_leave_the_placeholders_out()
{
	$shop = product_own_picture_test_shop();
	$names = array('tile.png', 'TILE.png', 'Front.jpg', 'Ürün_çanta.jpg', 'dealer.jpg', 'binned.jpg', 'deleted.jpg', '');

	pg_assert_true(isset(call_user_func($shop . 'pg_product_pictures_open', $names)['tile.png']), 'the placeholder is a file everyone can open');
	pg_assert_same(array('front.jpg' => true, 'ürün_çanta.jpg' => true), call_user_func($shop . 'pg_product_pictures_given', $names));
}

function test_product_no_picture_warning_says_what_is_wrong()
{
	$shop = product_own_picture_test_shop();
	$warning = $shop . 'pg_product_no_picture_warning';

	pg_assert_same('', $warning(array(1), true), 'it has one');
	pg_assert_contains('without a picture of its own.', $warning(array(2), true), 'none yet');
	pg_assert_contains('the file of its picture was deleted.', $warning(array(4), true), 'deleted');
	pg_assert_contains('Product 4 is on sale without a picture: the file', $warning(array(4)), 'on the list after a save');
	pg_assert_contains('Product 2 is on sale without a picture of its own.', $warning(array(2)));

	$many = $warning(array(1, 2, 4, 12));
	pg_assert_contains('3 of 4 products.', $many);
	pg_assert_contains('2 of them had one, but its file was deleted.', $many);
	pg_assert_false(strpos($warning(array(1, 2)), 'deleted') !== false, 'none of them deleted');
}

function test_seo_image_check_says_what_is_wrong()
{
	require_once(PG_FUNCTIONS_DIR . '/seo.php');

	$check = function ($row) {
		$entity = pg_seo_normalize_entity('product', $row + array('id' => 1, 'name' => 'Bag'));
		$result = pg_seo_evaluate_meta($entity, array('site_title' => '', 'duplicate_titles' => array(), 'duplicate_descriptions' => array()));

		foreach ($result['analysis']['checks'] as $one) {
			if ($one['c'] === 'image') {
				return $one;
			}
		}

		return null;
	};

	$ok = $check(array('image_name' => 'front.jpg', 'picture_missing' => ''));
	$none = $check(array('image_name' => '', 'picture_missing' => 'none'));
	$gone = $check(array('image_name' => 'deleted.jpg', 'picture_missing' => 'gone'));

	pg_assert_same(array(6, 0, 0), array($ok['e'], $none['e'], $gone['e']), 'a deleted picture earns nothing');
	pg_assert_same('Product image is set', pg_seo_check_label($ok));
	pg_assert_same('No product image', pg_seo_check_label($none));
	pg_assert_same('The file of the product image was deleted', pg_seo_check_label($gone));
	pg_assert_same('fail', $check(array('image_name' => ''))['s'], 'files not asked: the name alone');

	$source = pg_test_function_source('pg_seo_recalculate');
	pg_assert_contains("pg_products_picture_missing(array_column(\$rows, 'id'), \$table)", $source, 'asked once for the rows of a pass');
}

// Deleting a file writes no product: the nightly job finds those whose
// stored check is no longer so, and those alone.
function test_seo_refresh_pictures_queues_what_changed()
{
	$shop = product_own_picture_test_shop();
	$db = \PgOwnPicture\Shop::$db;
	$stored = function ($missing) use ($shop) {
		return \SQLite3::escapeString(encode_json(array('v' => 1, 'checks' => array(array('c' => 'gtin', 's' => 'ok'), call_user_func($shop . 'pg_seo_image_check', $missing), array('c' => 'last')))));
	};

	// Every record as it is now, but: 1 was scored with its picture deleted,
	// 2 with one, 4 and 12 before the file went, 9 as set.
	foreach (product_own_picture_test_cases() as $id => $case) {
		$was = array(1 => 'gone', 2 => '', 4 => '', 12 => '', 9 => '');
		$db->exec("UPDATE products SET seo_analysis_current = 1, seo_analysis = '" . $stored($was[$id] ?? $case[0]) . "' WHERE id = " . $id);
	}

	// Never scored, and one that is stale already.
	$db->exec("UPDATE products SET seo_analysis = '' WHERE id = 5");
	$db->exec("INSERT INTO product_groups VALUES (1, 'Bags', 'deleted.jpg', '" . $stored('') . "', 1), (2, 'Hats', 'front.jpg', '" . $stored('') . "', 1), (3, 'Belts', '', '" . $stored('none') . "', 1)");

	$refresh = $shop . 'pg_seo_refresh_pictures';
	$stale = function ($table) use ($shop) {
		return call_user_func($shop . 'db_values', 'SELECT id FROM ' . $table . ' WHERE seo_analysis_current = 0 ORDER BY id');
	};

	pg_assert_same(2, $refresh('product', 2), 'no more than the limit');
	pg_assert_same(3, $refresh('product'), 'the rest');
	pg_assert_same(array(1, 2, 4, 9, 12), $stale('products'));
	pg_assert_same(0, $refresh('product'), 'nothing twice');
	pg_assert_same(1, $refresh('product_group'));
	pg_assert_same(array(1), $stale('product_groups'));
	pg_assert_same(0, $refresh('page'), 'a page has no such check');

	pg_assert_contains('pg_seo_refresh_pictures($type);', pg_test_read_source(PG_FUNCTIONS_DIR . '/seo_score_job.php'), 'nightly');
}

function test_product_list_no_picture_view()
{
	$filters = pg_product_list_filters();

	pg_assert_true(isset($filters['no_picture_products']), 'the view is offered');
	pg_assert_contains("products.enabled = '1'", $filters['no_picture_products']['where'], 'products on sale alone');
	pg_assert_contains(pg_product_no_picture_sql(), $filters['no_picture_products']['where'], 'the one condition');
	pg_assert_same('no_picture_products', pg_product_list_filter_name('no_picture_products'));
	pg_assert_same(
		pg_product_list_column_codes('all_products', true, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => '')),
		pg_product_list_column_codes('no_picture_products', true, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => '')),
		'the columns of all products');
}

function product_own_picture_test_code($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . '() is there');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_ws_picture_line_change()
{
	pg_new_item_shop_lists(array());

	pg_assert_same(null, ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => false)), 'off sale: nothing is said');
	pg_assert_same(null, ws_picture_line_change('product', 'update', 4, array('price' => 100)), 'nor of a change that does not put it on sale');
	pg_assert_same(null, ws_picture_line_change('product', 'delete', 4, array('enabled' => true)));
	pg_assert_same(null, ws_picture_line_change('product_group', 'create', 0, array('enabled' => true)), 'a group is no product');

	$line = ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => true, 'group_ids' => array(1)));
	pg_assert_same(ws_picture_line_new_text(), $line['text']);
	pg_assert_same('', $line['url'], 'no screen before it is made');

	$line = ws_picture_line_change('variant_set', 'create', 0, array('enabled' => true, 'variants' => array(array(), array(), array())));
	pg_assert_contains('3 of 3', $line['text'], 'the rows of a set take no pictures');
}

function test_ws_picture_line_bulk()
{
	pg_new_item_shop_lists(array());

	$create = function ($rows) {
		return ws_picture_line_bulk(array('type' => 'product', 'action' => 'create', 'rows' => $rows));
	};

	pg_assert_same(null, $create(array(array('name' => 'A'), array('name' => 'B', 'enabled' => false))), 'all off sale');

	$line = $create(array(array('name' => 'A', 'enabled' => true), array('name' => 'B', 'enabled' => true, 'placeholder' => true), array('name' => 'C')));
	pg_assert_contains('2 of 2', $line['text'], 'one line, a placeholder counted as none');
	pg_assert_contains('filter=no_picture_products', $line['url'], 'the list of them');

	foreach (array(
		array('type' => 'stock', 'action' => 'update', 'field' => 'enabled', 'operation' => 'set', 'value' => true),
		array('type' => 'product', 'action' => 'delete'),
		array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'set', 'value' => 100),
		array('type' => 'product', 'action' => 'update', 'field' => 'enabled', 'operation' => 'set', 'value' => false),
		array('type' => 'product', 'action' => 'update', 'field' => 'enabled', 'operation' => 'values', 'values' => array(4 => false)),
	) as $spec) {
		pg_assert_same(null, ws_picture_line_bulk($spec), json_encode($spec));
	}

	pg_assert_same(null, ws_picture_line_many(0, 7), 'every one has a picture');
	pg_assert_contains('3 of 7 products. 2 of them had one, but its file was deleted.', ws_picture_line_many(3, 7, 2)['text'], 'a deleted one is told apart');
}

// The line stands beside warning, which Apply asks about first; this one is
// only said.
function test_picture_line_is_carried_to_the_cards()
{
	$map = product_own_picture_test_code('/includes/workspace/changes.php', 'ws_changes_map');
	pg_assert_contains("'picture'      => (\$pending && \$sees) ? ws_picture_line_bulk(", $map);
	pg_assert_contains("'picture'      => (\$pending && \$sees) ? ws_picture_line_change(", $map);

	$card = ws_talk_change_card(array('id' => 1, 'type' => 'product', 'action' => 'update', 'status' => 'pending', 'picture' => ws_picture_line_many(1, 2)), '');
	pg_assert_contains('1 of 2', $card['picture']['text'], 'the assistant\'s card');
	pg_assert_same('', $card['warning']);
	pg_assert_same('', $card['confirm'], 'Apply asks nothing more');
	pg_assert_same(null, ws_talk_change_card(array('id' => 1, 'type' => 'product', 'action' => 'update', 'status' => 'pending'), '')['picture']);
}

// The new product's form: no input for what the drawer cannot draw.
function test_quick_create_leaves_out_what_a_new_product_does_not_take()
{
	pg_assert_same(array_merge(ws_pr_field_names(), ws_pf_all_names()), ws_quick_create_left_out('product'));
	pg_assert_same(array('product_ids'), ws_quick_create_left_out('product_group'));
	pg_assert_same(array(), ws_quick_create_left_out('contact'));
}
