<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the content lists' cells: All Pages
 * (pg_page_list_export_figures()), Submitted Forms
 * (pg_submitted_form_list_row()) and Content Review
 * (pg_content_review_list_row()), from made-up records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');

function test_list_view_export_values_pages()
{
	$at = list_view_export_rows_time();
	$figures = pg_page_list_export_figures(array('seo_impact' => '57', 'page_timestamp' => (string) $at));

	pg_assert_same(array('number', 57), $figures['impact'], 'the SEO impact');
	pg_assert_same(array('datetime', $at), $figures['last_modified'], 'the last change\'s moment, without "by <user>"');

	$figures = pg_page_list_export_figures(array('seo_impact' => null, 'page_timestamp' => '0'));
	pg_assert_same(false, $figures['impact'][1], 'no impact measured: the shown dash');
	pg_assert_same(null, $figures['last_modified'][1], 'no moment: an empty cell, never 1970');

	$cells = pg_list_cells_export(array('impact' => pg_list_cell('57'), 'last_modified' => pg_list_cell('x')), pg_page_list_export_figures(array('seo_impact' => '57', 'page_timestamp' => (string) $at)));
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['last_modified']['export'] ?? null, 'a moment in the site time zone');
}

function test_list_view_export_values_submitted_forms()
{
	$at = list_view_export_rows_time();
	$cells = pg_submitted_form_list_row(list_view_export_rows_submitted_form_record(array('last_modified_timestamp' => '0')), false)['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['submitted']['export'] ?? null, 'the moment it was submitted');
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['last_modified']['export'] ?? null, 'never changed: an empty cell');
	pg_assert_contains('ali', $cells['submitted']['html'], 'the screen still names who submitted it');
}

function test_list_view_export_values_submitted_forms_votes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

	pg_assert_contains("'number', ((int) (\$record['yes'] ?? 0) > 0) ? (int) \$record['yes'] : null)", $source, 'Helpful: Yes as a count');
	pg_assert_contains("'number', ((int) (\$record['no'] ?? 0) > 0) ? (int) \$record['no'] : null)", $source, 'Helpful: No as a count');
}

function test_list_view_export_values_content_review()
{
	$at = list_view_export_rows_time();
	$cells = list_view_export_rows_content_review_row()['cells'];

	pg_assert_same(array('type' => 'date', 'value' => '2026-12-20'), $cells['review']['export'] ?? null, 'the review day, a date without its state');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['last']['export'] ?? null, 'the last change\'s moment');
	pg_assert_same(array('type' => 'number', 'value' => 40), $cells['views']['export'] ?? null, 'the views of 30 days');

	$cells = list_view_export_rows_content_review_row(array('review_on' => null, 'changed_at' => '0', 'views' => null))['cells'];
	pg_assert_false(isset($cells['review']['export']), 'no review day: the state stays its words');
	pg_assert_false(isset($cells['last']['export']), 'never published: the shown dash');
	pg_assert_false(isset($cells['views']['export']), 'no views read: the shown dash');
}

// The SEO column (All Pages, All Products) is a badge holding a score from
// 0 to 100: a number in the file, never "55" as text; a record not scored
// yet keeps its dash.
function test_list_view_export_values_seo_score()
{
	$cell = pg_list_table_seo_cell('page', 7, array('seo_score' => '55', 'seo_flags' => '0', 'seo_checked_at' => '1700000000'));

	pg_assert_same(array('t' => 'n', 'v' => '55'), pg_list_view_export_cell($cell, array('kind' => 'badge')), 'a score is a number');

	$cell = pg_list_table_seo_cell('product', 7, array('seo_score' => '0', 'seo_flags' => '0', 'seo_checked_at' => '1700000000'));

	pg_assert_same(array('t' => 'n', 'v' => '0'), pg_list_view_export_cell($cell, array('kind' => 'badge')), 'a score of 0 is a number too');

	$cell = pg_list_table_seo_cell('page', 7, array('seo_score' => '0', 'seo_flags' => '0', 'seo_checked_at' => '0'));

	pg_assert_same(array('t' => 's', 'v' => '—'), pg_list_view_export_cell($cell, array('kind' => 'badge')), 'not scored yet: the dash stays');
}
