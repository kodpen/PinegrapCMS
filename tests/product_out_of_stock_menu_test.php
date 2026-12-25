<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's Products count (includes/fn/product_list.php):
 * the query run on an in-memory SQLite copy of the table, the quiet count's
 * markup and the Products row that draws it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

/**
 * The count the menu's query gives on a sample: products as
 * array(out_of_stock, recycled, enabled), a variant being a row of its own.
 */
function _product_oos_menu_count($catalog_bin)
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, out_of_stock TEXT, recycled TEXT, enabled TEXT, seo_score INT, seo_analysis_current INT, seo_flags INT)');

	foreach (array(array('1', '0', '1'), array('1', '0', '1'), array('0', '0', '1'), array('1', '1', '1'), array('0', '1', '1'), array('1', '0', '0')) as $p) {
		$db->prepare('INSERT INTO products (out_of_stock, recycled, enabled) VALUES (?, ?, ?)')->execute($p);
	}

	$result = $db->query(pg_product_out_of_stock_menu_sql($catalog_bin));
	pg_assert_true($result !== false, 'the query runs');

	return $result ? (int) $result->fetchColumn() : -1;
}

// The list's own out-of-stock condition, without the Recycle Bin once it exists.
function test_product_out_of_stock_menu_sql()
{
	pg_assert_same(2, _product_oos_menu_count(true), 'the one in the bin and the one off sale are left out');
	pg_assert_same(3, _product_oos_menu_count(false), 'no bin, every flagged product on sale');

	$filters = pg_product_list_filters();
	pg_assert_contains($filters['out_of_stock_products']['where'], pg_product_out_of_stock_menu_sql(true), 'the view\'s condition, not a copy');
}

// The warning tone is still and keeps the live markup; zero draws nothing.
function test_menu_quiet_count_markup()
{
	if (!function_exists('pg_menu_live_count')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	}

	pg_assert_same('', pg_menu_live_count(0, 'x', 'warning'), 'zero draws nothing');
	$html = pg_menu_live_count(4, '4 product(s) out of stock', 'warning');
	pg_assert_contains('class="pg-menu-live pg-menu-live-warning"', $html, 'the warning tone');
	pg_assert_contains('>4</span>', $html, 'the number');
	pg_assert_contains('class="pg-menu-live"', pg_menu_live_count(2, 'running'), 'the flows\' count keeps its tone');
}

// The Products row reads the count and its entry opens the filtered list.
function test_product_out_of_stock_menu_is_wired()
{
	$output = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains("\$menu_items[11]['live'] = pg_product_out_of_stock_menu_count();", $output, 'the Products row reads the count');
	pg_assert_contains("'{var:1} product(s) out of stock'", $output, 'its hover sentence');
	pg_assert_contains("\$menu_items[11]['live_tone'] = 'warning';", $output, 'the quiet tone');
	pg_assert_contains("view_products.php?filter=out_of_stock_products", $output, 'the Out of stock entry');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('.pg-menu-live.pg-menu-live-warning::before', $css, 'the warning dot');
}

// The menu is drawn on every panel page, where only functions.php and this
// module are loaded: its count must not lean on seo.php having been loaded by
// some other screen. The runner shares one process across test files and an
// earlier file loads seo.php, so the count is taken in a PHP of its own.
function test_product_out_of_stock_menu_without_seo_loaded()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgoosmenu');

	if ($file === false) {
		pg_assert_true(true, 'no temporary file');
		return;
	}

	$script = <<<'PHP'
require $pg_dir . '/functions.php';
require_once $pg_dir . '/includes/fn/product_list.php';

$out = array('seo_before' => function_exists('pg_seo_schema_ready'));

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, out_of_stock TEXT, recycled TEXT, enabled TEXT)');
$db->exec("INSERT INTO products (out_of_stock, recycled, enabled) VALUES ('1', '0', '1'), ('1', '1', '1'), ('0', '0', '1'), ('1', '0', '0')");
$out['count'] = (int) $db->query(pg_product_out_of_stock_menu_sql(true))->fetchColumn();
$out['seo_after'] = function_exists('pg_seo_schema_ready');

echo json_encode($out);
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);
	pg_assert_true(($code === 0) && is_array($result), 'no fatal error: ' . implode("\n", $lines));

	if (!is_array($result)) {
		return;
	}

	pg_assert_false($result['seo_before'], 'seo.php was not loaded before the count');
	pg_assert_same(1, $result['count'], 'the count of the one product out of stock');
	pg_assert_false($result['seo_after'], 'the count does not load seo.php');
}
