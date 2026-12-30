<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads behind the content lists of Visitors on a site with
 * very many pages: the views are added up by numbers or by a checksum of the
 * name, never with the recorded name in the grouping, and the answers are the
 * ones a sum over the rows gives. The reads run on SQLite in a PHP of their
 * own (tests/helpers/visitor_content_reads_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The run's answer; null where the run is not possible.
function visitor_content_reads_test_run()
{
	static $answer = null;

	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($answer === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/visitor_content_reads_run.php') . ' 2>&1', $lines);
		$answer = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
	}

	return is_array($answer) ? $answer : null;
}

// The rows of an answer as key => views, for the sums of the run.
function visitor_content_reads_test_views(array $rows, $key, $figure = 'views')
{
	$views = array();

	foreach ($rows as $row) {
		$views[$key($row)] = (int) $row[$figure];
	}

	ksort($views);

	return $views;
}

function visitor_content_reads_test_key(array $row)
{
	if ((string) $row['item_type'] !== '') {
		return $row['item_type'] . ':' . $row['item_id'];
	}

	return ((int) $row['page_id'] > 0) ? 'page:' . $row['page_id'] : 'name:' . strtolower($row['page_name']);
}

function test_visitor_content_lists_count_what_the_rows_hold()
{
	$answer = visitor_content_reads_test_run();

	if ($answer === null) {
		return;
	}

	pg_assert_same($answer['expected']['now'], visitor_content_reads_test_views($answer['rows'], 'visitor_content_reads_test_key', 'now'), 'pages by id, deleted pages by name, items by id, cut at the hour');
	pg_assert_same($answer['expected']['before'], visitor_content_reads_test_views($answer['rows'], 'visitor_content_reads_test_key', 'before'), 'the earlier period, to the hour the period has reached');
	pg_assert_same(array('', 'form'), $answer['no_shop'], 'no products without a shop');
	pg_assert_same($answer['expected']['names'], visitor_content_reads_test_views($answer['names'], function ($row) {
		return strtolower($row['page_name']) . '|' . $row['item_type'] . '|' . $row['item_id'];
	}), 'views by recorded name, a name in another case the same one');
	pg_assert_same($answer['expected']['content'], visitor_content_reads_test_views($answer['content'], function ($row) {
		return $row['page_id'] . '|' . strtolower($row['page_name']) . '|' . $row['item_type'] . '|' . $row['item_id'];
	}), 'the busiest content, a renamed page once a name');
}

function test_visitor_content_lists_never_group_every_page_by_its_name()
{
	$answer = visitor_content_reads_test_run();

	if ($answer === null) {
		return;
	}

	foreach (array_merge($answer['content_queries'], $answer['queries']) as $query) {
		preg_match('/GROUP BY(.*?)ORDER BY/s', $query . ' ORDER BY', $group);
		$bare = preg_replace('/WEIGHT_STRING\(RTRIM\(named\.page_name\)\)|CRC32\(page_name\)/', '', $group[1]);

		if (strpos($query, 'page_id = 0') === false) {
			pg_assert_false(strpos($bare, 'page_name') !== false, 'no text of a page in the grouping');
		}
	}

	pg_assert_same(2, count($answer['content_queries']), 'both periods in one read, and the pages without an id');
}
