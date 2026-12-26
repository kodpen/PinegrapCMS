<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Views in 30 days" of the Content review list on a site with
 * very many visits: a batch reads the visits of its own pages, the count and
 * a selection read none, and only a list sorted by views asks them for the
 * items of its filter. The list runs on SQLite in a PHP of its own
 * (tests/helpers/content_review_traffic_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every batch of a filter in a sort; null where the run is not possible.
function content_review_traffic_test_run($filter, $sort, $order)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	// The visits of pages alone come with the Pages list's own reading of them.
	if (strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/seo.php'), "\$column = \$page ? 'page_id' : 'item_id'") === false) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/content_review_traffic_run.php') . ' '
		. escapeshellarg(json_encode(array('filter' => $filter, 'sort' => $sort, 'order' => $order))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($answer) ? $answer : null;
}

// The views the run's site holds for a page in the last 30 days.
function content_review_traffic_test_views($id)
{
	return ($id % 4) ? ($id % 5 + 41) : 0;
}

function content_review_traffic_test_figures(array $rows)
{
	foreach ($rows as $row) {
		if ($row['item_kind'] === 'page') {
			pg_assert_same(content_review_traffic_test_views((int) $row['item_id']), (int) $row['views'], 'the views of page ' . $row['item_id']);
		} else {
			pg_assert_same(null, $row['views'], 'a record has no figure');
		}
	}
}

function test_content_review_reads_the_visits_of_the_batch_alone()
{
	$answer = content_review_traffic_test_run('all', 'review', 'asc');

	if ($answer === null) {
		return;
	}

	pg_assert_same(30, $answer['totals'][0], '24 pages and six records');
	pg_assert_same(30, count(array_unique(array_column($answer['rows'], 'row_id'))), 'each once over the batches');
	content_review_traffic_test_figures($answer['rows']);

	foreach ($answer['queries'] as $queries) {
		foreach ($queries as $query) {
			if (strpos($query, 'visitor_content_hourly') !== false) {
				pg_assert_contains('(page_id IN (?', $query, 'the visits of the rows drawn');
			}
		}
	}

	foreach ($answer['selected_queries'] as $query) {
		pg_assert_false(strpos($query, 'visitor_content_hourly') !== false, 'a selection reads no visits');
	}

	pg_assert_same(30, count($answer['selected']['ids']), 'the whole list selected');
}

function test_content_review_sorted_by_views()
{
	foreach (array('desc', 'asc') as $order) {
		$answer = content_review_traffic_test_run('overdue', 'views', $order);

		if ($answer === null) {
			return;
		}

		pg_assert_same(11, $answer['totals'][0], 'eight pages and three records with a date');
		pg_assert_false(strpos($answer['queries'][0][0], 'visitor_content_hourly') !== false, 'the count reads no visits');
		content_review_traffic_test_figures($answer['rows']);

		$last = null;

		foreach ($answer['rows'] as $row) {
			$views = ($row['views'] === null) ? -1 : (int) $row['views'];
			$place = array(($order === 'desc') ? -$views : $views, (int) $row['row_id']);
			pg_assert_true(($last === null) || ($last < $place), 'by views, then by id, over the batches: ' . $order);
			$last = $place;
		}
	}
}
