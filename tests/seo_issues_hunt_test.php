<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults of the SEO issues list and the page speed reports: what each check
 * reads and what each report counts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/seo.php');
require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');

// A page's title is "used on 2 pages" only when both are on the site: a page
// in the Recycle Bin or an archived folder is no copy a search engine sees.
function test_seo_duplicate_counts_read_live_pages_only()
{
	$sql = pg_seo_duplicate_source_sql('page', array(7, 9));

	pg_assert_contains('page.page_title AS title', $sql, 'page titles are counted');
	pg_assert_contains('LEFT JOIN folder ON page.page_folder = folder.folder_id', $sql, 'the folder is read');
	pg_assert_contains("(folder.folder_archived = '0') OR (folder.folder_archived IS NULL)", $sql, 'archived folders are left out');
	pg_assert_contains('page.page_folder NOT IN (7, 9)', $sql, 'the Recycle Bin is left out');

	pg_assert_true(strpos(pg_seo_duplicate_source_sql('page', array()), 'NOT IN') === false, 'no bin, no bin condition');
	pg_assert_same('SELECT title, meta_description AS description FROM products', pg_seo_duplicate_source_sql('product', array(7)), 'products unchanged');
	pg_assert_same('SELECT title, meta_description AS description FROM product_groups', pg_seo_duplicate_source_sql('product_group', array(7)), 'groups unchanged');
}

// JSON-LD lets @type be a list ("@type": ["Product", "Thing"]): a product
// given so is still checked for its offer, and the list is no PHP warning.
function test_seo_product_schema_with_a_type_list_is_checked()
{
	$html = '<!doctype html><html lang="en"><head><title>x</title>'
		. '<script type="application/ld+json">{"@context":"https://schema.org","@type":["Product","Thing"],"name":"A"}</script>'
		. '</head><body><main><h1>Hello</h1></main></body></html>';

	$warnings = array();
	set_error_handler(function ($number, $message) use (&$warnings) {
		$warnings[] = $message;
		return true;
	});
	$findings = pg_seo_analyze_html($html, 'document', array());
	restore_error_handler();

	pg_assert_same(array(), $warnings, 'no warning for a type list');
	pg_assert_true(isset($findings['product_schema_incomplete']), 'the product without an offer is found');
	pg_assert_true(!isset($findings['jsonld_missing_type']), 'a type list is a type');
}
