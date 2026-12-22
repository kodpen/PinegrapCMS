<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the Pages list screen (view_pages.php,
 * includes/fn/page_list.php): the view the SEO tools return to and the
 * screen's texts.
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

/**
 * The pattern a file checks the filter it returns to with.
 *
 * @param string $file path under pinegrap/
 * @return string
 */
function page_list_hunt_test_return_pattern($file)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$found = preg_match("~preg_match\\('(/[^']+/)', \\\$_GET\\['filter'\\]\\)~", $source, $match);

	pg_assert_same(1, $found, $file . ' checks the filter it returns to');

	return $match[1];
}

function test_page_list_hunt_every_view_survives_the_seo_tools_return()
{
	// Every view the list offers, read from its definitions, so a view
	// added later is checked too. Missing H1 Heading is seo_no_h1.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_list.php');
	preg_match_all("~\\\$filters\\['([a-z0-9_]+)'\\] = array\\(~", $source, $seo_views);
	preg_match_all("~\n        '([a-z0-9_]+)' => array\\(lang\\(~", $source, $views);
	$names = array_merge($views[1], $seo_views[1]);

	pg_assert_true(in_array('seo_no_h1', $names, true), 'the H1 view is among the views read');
	pg_assert_true(in_array('all_my_pages', $names, true), 'the plain views are read too');

	foreach (array('view_pages.php', 'audit_run.php') as $file) {
		$pattern = page_list_hunt_test_return_pattern($file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match($pattern, $name), $file . ' returns to the ' . $name . ' view');
		}

		pg_assert_same(0, preg_match($pattern, 'seo_no_h1&x=1'), $file . ' carries a plain name only');
	}
}

function test_page_list_hunt_query_failure_is_translated()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_pages.php');

	pg_assert_same(0, substr_count($source, "output_error('Query failed.')"), 'no untranslated failure text');
	pg_assert_contains("output_error(lang('Query failed.'))", $source);
}
