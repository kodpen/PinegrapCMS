<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the designer's lists of search results pages and system region
 * pages (get_style_designer_regions_as_json()): a page in the Recycle Bin is
 * not offered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_designer_region_lists_leave_out_binned_pages()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_same(1, preg_match('/^function get_style_designer_regions_as_json\(.*?^\}$/ms', $source, $m), 'the lists');
	$body = isset($m[0]) ? $m[0] : '';

	// Every statement that reads the page table.
	preg_match_all('/"SELECT [^"]*? FROM page WHERE[^;]*;/s', $body, $reads);
	pg_assert_same(2, count($reads[0]), 'search results pages and system region pages');

	foreach ($reads[0] as $sql) {
		pg_assert_contains('$not_binned', $sql, 'leaves out the Recycle Bin');
	}

	pg_assert_contains("\$not_binned = pg_designer_not_binned_sql('page_folder');", $body, 'by the pages\' folder');
	pg_assert_same(1, preg_match('/WHERE \(\s*\(page_type = \'folder view\'\).*?\(page_type = \'search results\'\)\s*\)" \. \$not_binned/s', $body),
		'the types are one group, so the condition holds for each of them');
}
