<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that GET /seo/issues?category=a11y keeps accessibility findings to the
 * pages the accessibility report covers now (api_seo_issues_a11y_scope_sql()),
 * so a page moved to the Recycle Bin, made private or archived is not listed
 * until the next full pass deletes its rows.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/seo.php');

function test_api_seo_issues_a11y_scope_without_entity_type()
{
	pg_assert_same('(entity_id IN (3,7))', api_seo_issues_a11y_scope_sql(array('category' => 'a11y'), array(7, 3)));

	pg_assert_same('(entity_id IN (3,7))', api_seo_issues_a11y_scope_sql(array('category' => 'a11y', 'entity_type' => ''), array(7, 3)));
}

function test_api_seo_issues_a11y_scope_for_pages()
{
	pg_assert_same('(entity_id IN (5))', api_seo_issues_a11y_scope_sql(array('category' => 'a11y', 'entity_type' => 'page'), array(5)));
}

function test_api_seo_issues_a11y_scope_with_no_covered_page_lists_nothing()
{
	pg_assert_same('(1 = 0)', api_seo_issues_a11y_scope_sql(array('category' => 'a11y'), array()));
}

function test_api_seo_issues_a11y_scope_left_off_for_seo_findings()
{
	pg_assert_same('', api_seo_issues_a11y_scope_sql(array(), array(5)));

	pg_assert_same('', api_seo_issues_a11y_scope_sql(array('category' => 'seo'), array(5)));
}

function test_api_seo_issues_a11y_scope_left_off_for_other_records()
{
	pg_assert_same('', api_seo_issues_a11y_scope_sql(array('category' => 'a11y', 'entity_type' => 'product'), array(5)));
}

function test_api_seo_issues_list_uses_the_scope()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/seo.php');

	pg_assert_true(strpos($source, 'api_seo_issues_a11y_scope_sql($params, pg_a11y_covered_page_ids())') !== false);
}
