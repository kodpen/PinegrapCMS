<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for copying the pictures products hold on another site into Files
 * (includes/fn/product_picture_copy.php): the view of the products list, the
 * waiting list a press leaves, and what the product shows before, after and
 * when the fetch fails. The shop is one in Canada with an old import.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_copy.php');

// As an old import stored them: without https, with a space.
function product_picture_copy_test_held()
{
	return array('http://img.maple-outfitters.ca/red mug.jpg', 'side.jpg', '//img.maple-outfitters.ca/back.jpg');
}

function test_product_picture_copy_view()
{
	$filters = pg_product_list_filters(true);
	$keys = array_keys($filters);

	pg_assert_same('outside_picture_products', $keys[array_search('no_picture_products', $keys, true) - 1], 'beside the products without a picture');
	pg_assert_same(pg_product_outside_picture_where(), $filters['outside_picture_products']['where'], 'the one condition');
	pg_assert_contains(lang('Copy into Files'), $filters['outside_picture_products']['description'], 'the way to copy them');
	pg_assert_same(
		pg_product_list_column_codes('no_picture_products', true, true, array()),
		pg_product_list_column_codes('outside_picture_products', true, true, array()), 'its columns');

	// A page left open must not have its whole-view selection fall back to
	// every product once the last picture was copied.
	pg_assert_same('outside_picture_products', pg_product_list_filter_name('outside_picture_products'), 'the name stays a view when no product is in it');
}

function test_product_picture_copy_view_is_offered_while_it_holds_a_product()
{
	$filters = pg_product_list_filters(true);

	pg_assert_false(pg_product_list_filter_offered($filters['outside_picture_products'], 0, false), 'not when empty');
	pg_assert_true(pg_product_list_filter_offered($filters['outside_picture_products'], 3, false), 'with products');
	pg_assert_true(pg_product_list_filter_offered($filters['outside_picture_products'], 0, true), 'while it is the one shown');
	pg_assert_true(pg_product_list_filter_offered($filters['no_picture_products'], 0, false), 'the others always');
}

// The SQL and pg_product_picture_outside() answer the same.
function test_product_picture_copy_condition()
{
	$db = new SQLite3(':memory:');
	$db->enableExceptions(true);
	$db->exec('CREATE TABLE products (id INTEGER, image_name TEXT); CREATE TABLE products_images_xref (product INTEGER, file_name TEXT)');
	$cases = array(
		1 => array('mug.jpg', array(), 'a file'),
		2 => array('http://img.maple-outfitters.ca/a.jpg', array(), 'a cover'),
		3 => array('mug.jpg', array('side.jpg', 'HTTPS://img.maple-outfitters.ca/a.jpg'), 'one in the gallery'),
		4 => array('//img.maple-outfitters.ca/a.jpg', array(), 'without a scheme'),
		5 => array('', array(), 'none'),
		6 => array('httpfront.jpg', array('data:image/png;base64,AA'), 'only begins like one'),
	);

	foreach ($cases as $id => $case) {
		$db->exec("INSERT INTO products VALUES (" . $id . ", '" . $case[0] . "')");

		foreach ($case[1] as $name) {
			$db->exec("INSERT INTO products_images_xref VALUES (" . $id . ", '" . $name . "')");
		}
	}

	$found = array();
	$result = $db->query('SELECT products.id FROM products WHERE ' . pg_product_outside_picture_where());

	while ($row = $result->fetchArray(SQLITE3_NUM)) {
		$found[] = $row[0];
	}

	foreach ($cases as $id => $case) {
		$outside = array_filter(array_map('pg_product_picture_outside', array_merge(array($case[0]), $case[1])), 'strlen');
		pg_assert_same((bool) $outside, in_array($id, $found, true), $case[2]);
	}
}

function test_product_picture_copy_plan()
{
	$plan = pg_product_picture_copy_plan(product_picture_copy_test_held(), null, 4, 100);

	pg_assert_same(2, $plan['asked'], 'the cover and one of the gallery');
	pg_assert_same(array('https://img.maple-outfitters.ca/red%20mug.jpg', 'https://img.maple-outfitters.ca/back.jpg'), array_column($plan['row']['list'], 'url'));
	pg_assert_same(product_picture_copy_test_held(), $plan['row']['was'], 'the pictures it shows meanwhile');
	pg_assert_same(4, $plan['row']['user'], 'who pressed');

	$second = pg_product_picture_copy_plan(product_picture_copy_test_held(), $plan['row'], 9, 500);
	pg_assert_same(0, $second['asked'], 'a second press while they wait asks nothing');
	pg_assert_same(2, $second['waiting']);
	pg_assert_same($plan['row'], $second['row'], 'and changes nothing');

	$url = $plan['row']['list'][0]['url'];
	$failed = pg_product_picture_fetch_settle($plan['row'], $url, array('ok' => false, 'reason' => '404', 'again' => false), 200);
	$again = pg_product_picture_copy_plan(product_picture_copy_test_held(), $failed, 4, 600);
	pg_assert_same(1, $again['asked'], 'a failed one is asked again');
	pg_assert_true(pg_product_picture_waits($again['row'], $url));
	pg_assert_same(2, count($again['row']['list']), 'in its own line');

	$none = pg_product_picture_copy_plan(array('mug.jpg'), null, 4, 100);
	pg_assert_same(null, $none['row'], 'nothing of another site');
	pg_assert_same(0, $none['asked'] + $none['waiting']);
}

function test_product_picture_copy_takes_the_place_of_the_address()
{
	$held = product_picture_copy_test_held();
	$row = pg_product_picture_copy_plan($held, null, 4, 100)['row'];
	list($cover, $back) = array_column($row['list'], 'url');

	// The gallery's comes first: the cover keeps its old address.
	$settled = pg_product_picture_fetch_settle($row, $back, array('ok' => true, 'name' => 'back.jpg'), 200);
	$pictures = pg_product_picture_fetch_next($row, $settled, $held, $back, 'back.jpg');
	pg_assert_same(array($held[0], 'side.jpg', 'back.jpg'), $pictures);
	$settled['was'] = $pictures;

	// The cover fails: it goes on showing the old address.
	$failed = pg_product_picture_fetch_settle($settled, $cover, array('ok' => false, 'reason' => '404', 'again' => false), 300);
	pg_assert_true(pg_product_picture_fetch_has($failed, 'failed'), 'named with its reason');

	// Changed by hand while it waited: the rest stays as it was put, and a
	// picture taken off does not come back.
	$done = pg_product_picture_fetch_settle($settled, $cover, array('ok' => true, 'name' => 'red-mug.jpg'), 300);
	pg_assert_same(array('new.jpg', 'red-mug.jpg'), pg_product_picture_fetch_next($settled, $done, array('new.jpg', $held[0]), $cover, 'red-mug.jpg'), 'in its new place');
	pg_assert_same(array('new.jpg'), pg_product_picture_fetch_next($settled, $done, array('new.jpg'), $cover, 'red-mug.jpg'), 'taken off meanwhile');
	pg_assert_false(pg_product_picture_fetch_has($done), 'nothing left to keep a list for');
}

// An import waits for a new cover while the gallery's old address is copied.
function test_product_picture_copy_beside_an_import()
{
	$old = 'http://img.maple-outfitters.ca/back.jpg';
	$held = array('cover.jpg', $old);
	$new = 'https://supplier.example/new.jpg';
	$import = pg_product_picture_fetch_plan(array(array('url' => $new), $old), $held, null, 1, 100);
	$row = pg_product_picture_copy_plan($held, $import, 4, 200)['row'];
	$copy = pg_product_picture_fetch_address($old);

	pg_assert_same(3, count($row['list']), 'the import keeps its place');
	$settled = pg_product_picture_fetch_settle($row, $copy, array('ok' => true, 'name' => 'back.jpg'), 300);
	$pictures = pg_product_picture_fetch_next($row, $settled, $held, $copy, 'back.jpg');
	pg_assert_same(array('cover.jpg', 'back.jpg'), $pictures, 'the cover waits for its own');
	$settled['was'] = $pictures;
	$done = pg_product_picture_fetch_settle($settled, $new, array('ok' => true, 'name' => 'new.jpg'), 400);
	pg_assert_same(array('new.jpg', 'back.jpg'), pg_product_picture_fetch_next($settled, $done, $pictures, $new, 'new.jpg'), 'the copy, not the old address');
}

// A file imported again while a copy waits does not drop the copy.
function test_product_picture_copy_outlives_an_import()
{
	$held = product_picture_copy_test_held();
	$row = pg_product_picture_copy_plan($held, null, 4, 100)['row'];

	$plan = pg_product_picture_fetch_plan($held, $held, $row, 1, 200);
	pg_assert_same(2, count(array_filter(array_column($plan['list'], 'copy'))), 'both still wait');
	pg_assert_same(null, pg_product_picture_fetch_plan(array('mug.jpg'), array('mug.jpg'), $row, 1, 200), 'not for a picture the product no longer has');
}

function test_product_picture_copy_result_text()
{
	pg_assert_contains('12', pg_product_pictures_copy_text(12, 0, 0));
	pg_assert_same(1, substr_count(pg_product_pictures_copy_text(0, 5, 0), '5'));
	pg_assert_true(pg_product_pictures_copy_text(0, 0, 0) !== '', 'never silent');
}
