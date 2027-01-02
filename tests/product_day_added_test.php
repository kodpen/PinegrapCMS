<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day a product was added (includes/fn/product_day_added.php):
 * products.created_timestamp is written by every place that inserts a
 * product and by no update, is left out before the upgrade adds it, and the
 * designed product widgets print it as "Date added", in the site's own time
 * zone, beside "Last changed" (products.timestamp).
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function product_day_added_test_file($relative)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative));
}

function test_product_day_added_insert_names_the_column_once_it_is_there()
{
	pg_assert_same(array('columns' => 'created_timestamp,', 'values' => 'UNIX_TIMESTAMP(),'), pg_product_day_added_insert_sql(true));
	pg_assert_same(array('columns' => '', 'values' => ''), pg_product_day_added_insert_sql(false), 'the files are there, the column is not');
}

function test_product_day_added_select_answers_unknown_before_the_column()
{
	pg_assert_same('products.created_timestamp', pg_product_day_added_select_sql(true));
	pg_assert_same('0 AS created_timestamp', pg_product_day_added_select_sql(false), 'the row has the key either way');
}

// A row prepared for the shared insert: its own moment, whatever the row
// it was prepared from says.
function test_product_day_added_row_gets_its_own_moment()
{
	$row = array('name' => 'A', 'created_timestamp' => 1500000000);

	pg_assert_same(1800000000, pg_product_day_added_row($row, 1800000000, true)['created_timestamp']);
	pg_assert_same(array('name' => 'A'), pg_product_day_added_row($row, 1800000000, false), 'no such column yet');
}

// The day is the shop's day: the same moment is one day in Los Angeles and
// the next in Tokyo, and a minute moves each across its own midnight.
function test_product_day_added_is_the_day_of_the_site()
{
	$zone = date_default_timezone_get();

	try {
		$moment = gmmktime(15, 0, 0, 12, 23, 2026);
		date_default_timezone_set('America/Los_Angeles');
		pg_assert_same('2026-12-23', pg_product_day_text($moment));
		date_default_timezone_set('Asia/Tokyo');
		pg_assert_same('2026-12-24', pg_product_day_text($moment), 'midnight in Tokyo');
		pg_assert_same('2026-12-23', pg_product_day_text($moment - 1), 'a second before it');

		date_default_timezone_set('America/Los_Angeles');
		$midnight = gmmktime(8, 0, 0, 12, 24, 2026);
		pg_assert_same('2026-12-23', pg_product_day_text($midnight - 1));
		pg_assert_same('2026-12-24', pg_product_day_text($midnight));
	} finally {
		date_default_timezone_set($zone);
	}
}

function test_product_day_added_unknown_prints_nothing()
{
	foreach (array(0, '0', '', null, -5) as $unknown) {
		pg_assert_same('', pg_product_day_text($unknown));
	}
}

// Every statement that inserts a product gives it its day. A new INSERT INTO
// products in another file fails here until it does too.
function test_product_day_added_every_insert_writes_it()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if (preg_match('#^(data|includes/migrations)/#', $path)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (preg_match("/INSERT INTO `?products`?\s*\(|pg_pb_insert_row\('products',/", $source)) {
			$found[] = $path;
			pg_assert_contains('pg_product_day_added_', $source, $path);
		}
	}

	sort($found);
	pg_assert_same(array('duplicate_products.php', 'import_products.php', 'includes/fn/ecommerce.php', 'product_builder.php'), $found);
}

function test_product_day_added_the_four_writers()
{
	$create = pg_test_function_source('pg_pb_create_product');
	$prepare = strpos($create, "\$product = pg_product_day_added_row(\$product, \$product['timestamp']);");
	pg_assert_true(($prepare !== false) && ($prepare < strpos($create, "pg_pb_insert_row('products', \$product)")), 'the panel and the API');

	foreach (array(
		'duplicate'     => pg_test_function_source('duplicate_product'),
		'bulk duplicate' => product_day_added_test_file('duplicate_products.php'),
		'import'        => product_day_added_test_file('import_products.php'),
	) as $name => $source) {
		pg_assert_contains('$day_added = pg_product_day_added_insert_sql();', $source, $name);
		pg_assert_contains("\" . \$day_added['columns'] . \"", $source, $name);
		pg_assert_contains("\" . \$day_added['values'] . \"", $source, $name);
	}
}

// Saving a product again, on its screen or from a file, leaves the day.
function test_product_day_added_no_update_writes_it()
{
	pg_assert_same(false, strpos(pg_test_function_source('pg_pb_update_product'), 'created_timestamp'));
	pg_assert_same(false, strpos(product_day_added_test_file('import_products.php'), 'created_timestamp'));
}

function test_product_day_added_widgets_print_both_days()
{
	$source = product_day_added_test_file('includes/fn/widgets_catalog.php');

	pg_assert_same(2, preg_match_all("/'__created_at' +=> pg_product_day_text\(\\\$p\['created_timestamp'\]\),/", $source), 'the listing and the product page');
	pg_assert_same(2, preg_match_all("/'__updated_at' +=> pg_product_day_text\(\\\$p\['timestamp'\]\),/", $source));
	pg_assert_same(1, preg_match_all("/'__updated_at' +=> '',/", $source), 'no product found: empty');
	pg_assert_same(2, substr_count($source, "\" . pg_product_day_added_select_sql() . \""), 'the listing\'s read, and the columns of the product page\'s reads');
}

// The designer offers both fields for a listing and for the product page.
function test_product_day_added_picker_offers_both()
{
	$source = product_day_added_test_file('assets/js/style_designer.src.js');

	pg_assert_same(2, preg_match_all("/\['__created_at', +_sdT\('Date added'\)\],\n +\['__updated_at', +_sdT\('Last changed'\)\],/", $source));
}
