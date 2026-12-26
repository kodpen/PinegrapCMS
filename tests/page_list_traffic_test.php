<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the pages list reads on a large site: the visits behind its
 * Impact column (pg_page_list_joins(), pg_page_list_impacts()), summed over
 * every page for the sort alone and read for the drawn batch otherwise, and
 * the same figure either way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every batch of a view in a sort; null where the run is not possible.
function page_list_traffic_test_run($sort, $order, $filter = 'all_my_pages')
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/page_list_traffic_run.php') . ' '
		. escapeshellarg(json_encode(array('sort' => $sort, 'order' => $order, 'filter' => $filter))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($answer) ? $answer : null;
}

// The queries that sum the visits of every page.
function page_list_traffic_test_sums(array $queries)
{
	return array_values(array_filter($queries, function ($query) {
		return (strpos($query, 'visitor_content_hourly') !== false) && (strpos($query, 'page_id IN (?') === false);
	}));
}

function test_page_list_reads_the_visits_of_the_batch_alone()
{
	$answer = page_list_traffic_test_run('last_modified', 'desc');

	if ($answer === null) {
		return;
	}

	foreach ($answer['queries'] as $queries) {
		pg_assert_same(array(), page_list_traffic_test_sums($queries), 'no sum over every page');
		pg_assert_contains('(page_id IN (?, ?', end($queries), 'the visits of the rows drawn');
	}

	pg_assert_false(strpos($answer['queries'][0][1], 'JOIN style'), 'the count reads no design');
	pg_assert_false(strpos($answer['queries'][0][1], 'JOIN user'), 'nor a person');
	pg_assert_same(23, (int) $answer['totals'][0], 'the archived page is left out');
}

function test_page_list_sums_the_visits_once_for_the_impact_sort()
{
	$answer = page_list_traffic_test_run('impact', 'desc');

	if ($answer === null) {
		return;
	}

	foreach ($answer['queries'] as $queries) {
		$sums = page_list_traffic_test_sums($queries);
		pg_assert_same(1, count($sums), 'one read needs the sum');
		pg_assert_same($queries[0], $sums[0], 'the one that picks the batch');
		pg_assert_contains('GROUP BY page_id + 0', $sums[0], 'not walked page by page');
	}
}

function test_page_list_impact_printed_is_the_impact_sorted_by()
{
	foreach (array('desc', 'asc') as $order) {
		$answer = page_list_traffic_test_run('impact', $order);

		if ($answer === null) {
			return;
		}

		pg_assert_same(23, count($answer['rows']));
		pg_assert_same(23, count(array_unique(array_column($answer['rows'], 'page_id'))), 'every page once');

		foreach ($answer['rows'] as $row) {
			$id = (int) $row['page_id'];
			$sorted = ($row['pg_lt_k0'] === null) ? null : (int) $row['pg_lt_k0'];
			pg_assert_same($sorted, $row['seo_impact'], 'page ' . $id);
			pg_assert_same(($id % 4) ? 41 + $id % 3 : 0, $row['seo_views'], 'its own visits of the period, whatever they showed');
		}

		pg_assert_same(null, $answer['rows'][($order === 'desc') ? 22 : 0]['seo_impact'], 'no figure sorts lowest');
	}
}

function test_page_list_of_rss_pages_holds_a_page_once()
{
	foreach (array('last_modified', 'impact') as $sort) {
		$answer = page_list_traffic_test_run($sort, 'desc', 'my_rss_enabled_pages');

		if ($answer === null) {
			return;
		}

		$ids = array_map('intval', array_column($answer['rows'], 'page_id'));
		sort($ids);
		pg_assert_same(array(3, 6, 9, 12, 15, 18, 21), $ids, 'one row a page, not one a field');
		pg_assert_same(7, (int) $answer['totals'][0], 'counted once each');
	}
}

function test_page_list_selection_and_quick_edit_do_not_sum_the_visits()
{
	$answer = page_list_traffic_test_run('impact', 'desc');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(3, 7), array_map('intval', $answer['selected']['ids']), 'the archived page is not in the view');
	pg_assert_same(array(), page_list_traffic_test_sums($answer['selected_queries']), 'a selection');
	pg_assert_same(array(), page_list_traffic_test_sums($answer['edited_queries']), 'a row drawn again');
	pg_assert_contains('(page_id IN (?)', end($answer['edited_queries']), 'its own visits');
}

function test_page_list_traffic_join_reads_through_only_where_asked()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/seo.php');
	pg_assert_contains("function pg_seo_traffic_join(\$type, \$id_expression, \$whole = false)", $source, 'a short read keeps the index');
	pg_assert_contains("\$whole ? 'page_id + 0' : 'page_id'", $source);
}
