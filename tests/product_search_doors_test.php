<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the one product search (pg_product_search_columns() and the
 * functions built on it, includes/fn/list_paging.php): what it finds a
 * product by, and that every search a person types a product into asks it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker_products.php');

// Every product search: file => [the function or block it stands in, what it asks].
function product_search_doors()
{
	return array(
		'add_order.php' => array("if (\$request === 'search_products') {", 'pg_product_search_sql('),
		'add_cart_quote.php' => array("if (\$request === 'products') {", 'pg_product_search_sql('),
		'includes/fn/product_choice_search.php' => array('function pg_product_choice_ids(', 'pg_product_search_sql('),
		'includes/local_sale.php' => array('function local_sale_find_product(', 'pg_product_search_whole_sql('),
		'includes/panel/search.php' => array("\$rows = \$find('product'", 'pg_product_search_rank_sql('),
		'includes/erp/products.php' => array('function erp_product_search(', 'pg_product_search_sql('),
		'includes/erp/stock_levels.php' => array('function erp_stock_minimum_rows(', 'pg_product_search_sql('),
		'includes/erp/api_resources.php' => array('function erp_api_stock_levels(', 'pg_product_search_sql('),
		'includes/fn/erp_openings.php' => array('function erp_openings_costs_sql(', 'pg_product_search_sql('),
		'includes/api/resources/products.php' => array("if (isset(\$params['search'])", 'pg_product_search_sql('),
		'includes/api/outbound/product_matches.php' => array('function mp_matches_search_sql(', 'pg_product_search_sql('),
		'includes/api/outbound/remote_products.php' => array('function mp_remote_products_search_shop(', 'pg_product_search_sql('),
		'includes/fn/marketplace_repricing.php' => array("'list' => 'marketplace_repricing',", 'pg_product_search_columns('),
		'includes/fn/stock_moves.php' => array('function pg_stock_move_list_source(', 'pg_product_search_columns('),
		'includes/fn/product_list.php' => array('function pg_product_list_search_columns(', 'pg_product_search_columns('),
		'includes/fn/picker_products.php' => array('function pg_picker_product_answer(', 'pg_product_search_sql('),
		'includes/panel/designer_clicks.php' => array('function pg_designer_clicks_search(', 'pg_product_search_sql('),
		'includes/fn/designer_preview_render.php' => array("if (\$pick === 'sold_out') {", 'pg_product_search_sql('),
		'includes/workspace/search_ai.php' => array('function ws_search_ai_product_sql(', 'pg_product_search_sql('),
		'includes/workspace/refs.php' => array("'product' => array(", "'pg_product_search_sql'"),
		'includes/fn/widgets_catalog.php' => array('$search_active = $search_enabled', "pg_product_search_columns('site')"),
		'includes/fn/content.php' => array('function get_catalog_search_results_for_codes(', 'pg_product_search_columns('),
	);
}

function test_product_search_doors_ask_the_one_function()
{
	foreach (product_search_doors() as $file => $door) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$at = strpos($source, $door[0]);

		pg_assert_true($at !== false, $file . ': the search is there');
		pg_assert_contains($door[1], substr($source, (int) $at, 4200), $file);
	}
}

// A new search that writes its own LIKE on a product's name fails here: ask
// pg_product_search_sql() or pg_product_search_columns() and add it above.
function test_product_search_doors_no_search_writes_its_own_like()
{
	$allowed = array(
		// The shared search itself.
		'includes/fn/list_paging.php',
		// The folded LIKE of the picker, beside the shared one.
		'includes/fn/picker_products.php',
		// The till's last step, a part of the name, when it is one product's.
		'includes/local_sale.php',
		// Product groups, which hold no code.
		'includes/api/resources/product_groups.php',
		// The Orders list: orders by what was sold in them.
		'includes/fn/order_list.php',
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($entry) {
			return !$entry->isDir() || !in_array($entry->getFilename(), array('data', 'lib', 'languages', 'migrations', 'vendor', 'design_templates'), true);
		}));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		if (preg_match('/short_description\)? LIKE/', (string) file_get_contents($file->getPathname()))) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	pg_assert_same(array(), array_values(array_diff($found, $allowed)), 'a product search of its own');
}

function test_product_search_finds_every_code()
{
	$sql = pg_product_search_sql('MP77A', 'p', 'panel', array(), 'utf8mb4', true);

	foreach (array('p.name', 'p.mpn', 'p.gtin', 'search_barcodes.barcode') as $column) {
		pg_assert_contains($column . " LIKE '%MP77A%'", $sql, $column . ' as typed');
	}

	pg_assert_contains("p.short_description LIKE '%MP77A%'", $sql);
	pg_assert_same(4, substr_count($sql, "LIKE '%mp77a%'"), 'four codes without their signs');
	pg_assert_contains('p.id IN (SELECT search_barcodes.product_id FROM product_barcodes AS search_barcodes WHERE', $sql);
	pg_assert_same(substr_count($sql, '('), substr_count($sql, ')'));
	pg_assert_false(strpos($sql, '?') !== false, 'no placeholder left');
	pg_assert_false(strpos(pg_product_search_sql('MP77A', 'p', 'panel', array(), '', false), 'product_barcodes') !== false, 'a site without the table');
	pg_assert_same('(1 = 1)', pg_product_search_sql('  '), 'nothing typed');
	pg_assert_contains("LIKE '%50\\\\%\\\\_%'", pg_product_search_sql('50%_', 'p', 'panel', array(), '', false), 'a % and a _ stand for themselves');
}

// Barcodes are the shop's own: the public searches never ask for them.
function test_product_search_the_site_asks_for_no_barcode()
{
	$site = pg_list_search_filled(pg_list_search_where(array('8690001112223'), array_merge(pg_product_search_columns('site', 'products', true), pg_product_search_columns('options')), array(), 'utf8mb4'));

	pg_assert_contains("products.gtin LIKE '%8690001112223%'", $site);
	pg_assert_contains("products.mpn LIKE '%8690001112223%'", $site);
	pg_assert_contains("search_options.label LIKE '%8690001112223%'", $site);
	pg_assert_false(strpos($site, 'product_barcodes') !== false);

	// The whole code is asked with the barcodes switched off (its last argument).
	foreach (array('includes/fn/content.php', 'includes/fn/widgets_catalog.php', 'includes/fn/site_search_order.php') as $file) {
		pg_assert_same(0, preg_match("/pg_product_search_(sql\(|whole_sql\((?![^()]*, false\)))|pg_product_search_columns\((\)|'panel')/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}

	pg_assert_false(strpos(pg_product_search_whole_sql('8690001112223', 'products', 'utf8mb4', false), 'barcode') !== false, 'and then names none');

	// The products it finds pass the rules of every other field.
	$content = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	$codes = substr($content, strpos($content, 'function get_catalog_search_results_for_codes('), 900);
	pg_assert_contains('return get_catalog_search_results_for_condition(', $codes);
	pg_assert_contains("array('sql' => '(1 = 0)', 'params' => array())", $codes, 'a group has no such code');
	pg_assert_same(1, substr_count($content, "get_catalog_search_results_for_codes('site', "));
	pg_assert_same(1, substr_count($content, "get_catalog_search_results_for_codes('options', "));
}

function test_product_search_numbers_of_the_world()
{
	$gtin = function ($typed) {
		$where = pg_product_search_column_where($typed, array('expr' => 'p.gtin', 'code' => 'products.gtin'), '');

		return $where['params'];
	};

	pg_assert_same(array('%0036000291452%', '%36000291452%'), $gtin('0036000291452'), 'an EAN finds the UPC kept without its 0');
	pg_assert_same(array('%0 36000 29145 2%', '%36000291452%'), $gtin('0 36000 29145 2'), 'as printed under the bars');
	pg_assert_same(array('%8690001112223%', '%8690001112223%'), $gtin('8690001112223'));
	pg_assert_same(array('%000123%', '%000123%'), $gtin('000123'), 'a short code keeps its zeros');
	pg_assert_same(array('%2223'), $gtin('2223'), 'the last four digits');
	pg_assert_same(array('500'), $gtin('500'), 'three digits are in half of all barcodes');

	$mpn = pg_product_search_column_where('500', array('expr' => 'p.mpn', 'code' => 'products.mpn'), '');
	pg_assert_same(array('%500%'), $mpn['params'], 'a part of an MPN');

	pg_assert_same('бв12003', pg_list_search_code('БВ-1200/3'), 'Cyrillic');
	pg_assert_same('部品12', pg_list_search_code('部品 12'), 'Japanese');
	pg_assert_same('कि12', pg_list_search_code('कि-12'), 'a vowel sign stays with its letter');
	pg_assert_same('אב123', pg_list_search_code("\u{200F}אב-123\u{200E}"), 'direction marks copied along');
}

// What goes on a sale is one product's whole code.
function test_product_search_whole_code()
{
	$sql = pg_product_search_whole_sql('ab1200 3', 'products', 'utf8mb4', true);
	pg_assert_same(4, substr_count($sql, "= 'ab12003')"), 'ID / SKU, MPN, GTIN and barcode');
	pg_assert_false(strpos($sql, 'LIKE') !== false, 'never a part');
	pg_assert_same(substr_count($sql, '('), substr_count($sql, ')'));

	$sql = pg_product_search_whole_sql('0036000291452', 'products', '', true);
	pg_assert_same(4, substr_count($sql, ", 14, '0') = '00036000291452')"), 'a UPC is the EAN with a 0 in front');
	pg_assert_false(strpos(pg_product_search_whole_sql('12345670', 'products', '', true), 'LPAD') !== false, 'an EAN-8 is itself');
	pg_assert_same('(1 = 0)', pg_product_search_whole_sql(' '));
	pg_assert_contains("(products.name = 'O\\'Neil')", pg_product_search_whole_sql("O'Neil", 'products', '', false), 'escaped');
}

function test_product_search_order()
{
	pg_assert_same('', pg_product_search_order_sql(''));
	$sql = pg_product_search_order_sql('1200', 'p', true);
	pg_assert_contains("CASE WHEN ((", $sql);
	pg_assert_contains("WHEN p.name LIKE '%1200%' OR p.short_description LIKE '%1200%' THEN 1 ELSE 2 END, ", $sql);
}

function test_product_search_picker_keeps_what_a_code_found()
{
	$rows = array(
		array('id' => 1, 'name' => 'ZX-1', 'short_description' => 'Cap', 'found' => '1', 'found_rank' => '2'),
		array('id' => 2, 'name' => 'ZX-2', 'short_description' => 'Cap', 'found' => '0', 'found_rank' => '3'),
		array('id' => 4, 'name' => 'ZX-4', 'short_description' => 'Mp bolt 77a', 'found' => '1', 'found_rank' => '3'),
		array('id' => 3, 'name' => 'MP-77', 'short_description' => 'Cap', 'found' => '0', 'found_rank' => '3'),
	);

	pg_assert_same(array(3, 1, 4), array_column(pg_picker_product_matches($rows, 'mp77'), 'id'));
}

// "kapak büyük" finds "Kapak Contası Büyük": below what holds the whole text.
function test_product_search_words_in_any_order()
{
	pg_assert_same(array('kapak', 'büyük'), pg_product_search_words(' kapak  büyük kapak '));
	pg_assert_same(array('Kapak', 'Conta'), pg_product_search_words('Kapak - Conta'), 'a lone dash is no word');
	pg_assert_same(array('77', 'housing', 'part'), pg_product_search_words('part housing 77'), 'the rarest first');

	foreach (array('', 'kapak', 'kapak -', '"kapak büyük"', 'a1 a2 a3 a4 a5 a6 a7 a8 a9') as $typed) {
		pg_assert_same(array(), pg_product_search_words($typed), $typed);
	}

	$sql = pg_product_search_sql('conta kapak', 'p', 'panel', array(), '', false);
	pg_assert_contains("p.name LIKE '%conta kapak%'", $sql, 'the whole text');
	pg_assert_contains("p.name LIKE '%conta%'", $sql);
	pg_assert_contains(") AND (", $sql, 'every word');
	pg_assert_contains("p.name LIKE '%kapak%'", $sql);
	pg_assert_same(substr_count($sql, '('), substr_count($sql, ')'));

	pg_assert_contains(' THEN 2 ELSE 3 END', pg_product_search_rank_sql('conta kapak', 'p', false), 'the words last');
	pg_assert_contains(' THEN 1 ELSE 2 END', pg_product_search_rank_sql('conta', 'p', false));

	$content = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	$body = substr($content, strpos($content, 'function get_catalog_search_results('), 9000);
	pg_assert_true(strpos($body, "get_catalog_search_results_for_words(\$search_query") > strpos($body, "get_catalog_search_results_for_codes('options'"), 'the site search asks the words last');

	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains("\$_pg_best_first = \$search_active && in_array(\$sort_url_key, array('', 'sort_order'), true);", $widget, 'a sort the visitor chose stays');
	pg_assert_contains("\$_pg_whole_sql = pg_product_search_words(\$search_query)", $widget, 'what only the words find is told apart');
}
