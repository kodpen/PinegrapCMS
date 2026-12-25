<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a signature field in the classic Form List View: filters, search,
 * advanced search and sorts read it by the name of its file, as a file upload
 * field, on every path that builds SQL from the view's fields.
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

// Every place that reads a field through its file's name asks for both types,
// right before it does.
function test_classic_form_list_reads_a_signature_by_its_file()
{
	foreach (array(
		// The printed value twice, two filters, search, advanced search, three sorts.
		'get_form_list_view.php' => 9,
		'get_form_view_directory_screen_content.php' => 1,
		'get_page.php' => 1,
		'get_sitemap_info.php' => 1,
		'update_search_index.php' => 1,
	) as $file => $places) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$reads  = substr_count($source, '(SELECT files.name FROM form_data LEFT JOIN files ON form_data.file_id = files.id');
		pg_assert_same($places, $reads, $file);
		pg_assert_same($places, preg_match_all('/if \(in_array\(\$[^,]+, array\(\'file upload\', \'signature\'\), true\)\)\s*\{\s*\$\w+ \.?= "\(SELECT files\.name FROM form_data/', $source), $file . ' asks for both types');
	}
}
