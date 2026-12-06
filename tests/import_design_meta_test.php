<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page meta values Import My Site (import_design.php) reads
 * from an imported page: the same helper as Import ZIP File.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/update_imported_items.php');

function import_design_meta_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_design.php');
}

// The old inline read took the value up to the first quote of either kind,
// so "Türkiye'nin en iyi" in double quotes became "Türkiye".
function test_import_design_meta_old_read_was_cut()
{
	$tag = "<meta name=\"description\" content=\"Türkiye'nin en iyi\">";
	preg_match('/content\s*=\s*["\'](.*?)["\']/i', $tag, $matches);
	pg_assert_same('Türkiye', $matches[1], 'the old read stops at the apostrophe');

	list($value, $html) = pg_imported_page_take_meta('<head>' . $tag . '</head>', 'description');
	pg_assert_same("Türkiye'nin en iyi", $value, 'the helper reads to the closing quote');
	pg_assert_same('<head></head>', $html, 'and takes the tag out');
}

function test_import_design_reads_meta_with_helper()
{
	$source = import_design_meta_source();
	pg_assert_contains("pg_imported_page_take_meta(\$content, 'description')", $source, 'description');
	pg_assert_contains("pg_imported_page_take_meta(\$content, 'keywords')", $source, 'keywords');
	pg_assert_true(strpos($source, "content\\s*=\\s*[\"\\'](.*?)[\"\\']") === false, 'the inline read is gone');
}
