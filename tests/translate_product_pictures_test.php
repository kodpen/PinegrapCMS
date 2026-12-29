<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the alt texts of products' pictures in the site's translation
 * (pg_tr_product_picture_segments() in includes/translate/content.php): an
 * owner type of its own in the catalog group, read with its product.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

/**
 * What is read of a small shop in SQLite, in a process of its own.
 *
 * @return array|null null when this PHP has no SQLite
 */
function translate_product_pictures_run()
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
$db->exec("CREATE TABLE products (id INTEGER, image_name TEXT, image_alt TEXT, enabled TEXT)");
$db->exec("CREATE TABLE products_images_xref (id INTEGER PRIMARY KEY, product INTEGER, file_name TEXT, sort_order INTEGER, alt TEXT)");
$db->exec("INSERT INTO products VALUES (1, \'a.jpg\', \'Red mug\', \'1\'), (2, \'b.jpg\', \'\', \'1\'), (3, \'c.jpg\', \'Off sale\', \'0\'), (4, \'d.jpg\', \'42\', \'1\')");
$db->exec("INSERT INTO products_images_xref (product, file_name, sort_order, alt) VALUES (1, \'side.jpg\', 2, \'From the side\'), (1, \'top.jpg\', 1, \'From the top\'), (1, \'none.jpg\', 3, \'\'), (2, \'z.jpg\', 1, \'A lid\'), (3, \'y.jpg\', 1, \'Off sale too\')");
$ready = true;
function pg_schema_has() { global $ready; return $ready; }
function db_items($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_page_items($sql) { return db_items($sql); }
function pg_tr_normalize($text, $format) { return trim($text); }
function pg_tr_translatable($text) { return (bool) preg_match("/\\p{L}/u", $text); }
function pg_tr_hash($text, $format) { return "h:" . $text; }
' . pg_test_function_source('pg_product_more_images') . pg_test_function_source('pg_tr_plain_segments') . pg_test_function_source('pg_tr_product_picture_segments') . '
$all = pg_tr_product_picture_segments();
$out = array(
	"all" => array_map(function ($segments) { return array_column($segments, "text"); }, $all),
	"positions" => array_column($all[1], "position"),
	"one" => array_keys(pg_tr_product_picture_segments(2)),
	"off" => pg_tr_product_picture_segments(3),
	"fields" => array_column($all[1], "field", "text"),
);
$db->exec("UPDATE products_images_xref SET sort_order = 9 WHERE file_name = \'top.jpg\'");
$out["moved"] = array_column(pg_tr_product_picture_segments(1)[1], "field", "text");
$ready = false;
$out["old"] = pg_tr_product_picture_segments();
echo json_encode($out);');
}

function test_translate_product_pictures_segments()
{
	$run = translate_product_pictures_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array(1 => array('Red mug', 'From the top', 'From the side'), 2 => array('A lid')), $run['all'], 'of the products on sale, those with words');
	pg_assert_same(array(0, 1, 2), $run['positions']);
	pg_assert_same(array(2), $run['one'], 'one product\'s alone');
	pg_assert_same(array(), $run['off']);
	pg_assert_same(3, count(array_unique($run['fields'])));
	pg_assert_same($run['fields']['From the top'], $run['moved']['From the top'], 'another order is no other text');
	pg_assert_same(array(), $run['old'], 'before the update that adds the texts');
}

function test_translate_product_pictures_go_with_their_product()
{
	pg_assert_same(array(array('product', 7), array('product_picture', 7), array('product_form', 7)), pg_tr_scope_owners('product:7'), 'a saved product\'s job takes its pictures\' and its form\'s texts');
	pg_assert_same(array(array('product_group', 7)), pg_tr_scope_owners('product_group:7'));
	pg_assert_true(in_array('product_picture', pg_tr_owner_groups()['catalog']['types'], true));
	$lines = pg_tr_screen_use_lines(array(array('owner_type' => 'product_picture', 'owner_id' => 7), array('owner_type' => 'product', 'owner_id' => 7)),
		array('product_picture:7' => 'MUG', 'product:7' => 'MUG'));
	pg_assert_same(array('product', 'product_picture'), array_column($lines, 'kind'));
	pg_assert_same(array('group' => 'catalog'), $lines[1]['scope']);
	pg_assert_contains('MUG', $lines[1]['label']);

	$content = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	pg_assert_same(2, substr_count($content, "pg_tr_store_owner_type('product_picture', pg_tr_product_picture_segments("), 'the whole catalog, and one product on its save');
	pg_assert_contains('pg_tr_product_pictures_prune()', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php'));
	pg_assert_contains("pg_tr_owner_auto_saved('product', \$id", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/product_image_details.php'));
}
