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
function visitor_content_reads_test_views(array $rows, $key)
{
	$views = array();

	foreach ($rows as $row) {
		$views[$key($row)] = (int) $row['views'];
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

	pg_assert_same($answer['expected']['pages'], visitor_content_reads_test_views($answer['pages'], 'visitor_content_reads_test_key'), 'pages by id, deleted pages by name, records by id, cut at the hour');
	pg_assert_same($answer['expected']['products'], visitor_content_reads_test_views($answer['products'], 'visitor_content_reads_test_key'), 'products');
	pg_assert_same($answer['expected']['names'], visitor_content_reads_test_views($answer['names'], function ($row) {
		return strtolower($row['page_name']) . '|' . $row['item_type'] . '|' . $row['item_id'];
	}), 'views by recorded name, a name in another case the same one');
	pg_assert_same($answer['expected']['content'], visitor_content_reads_test_views($answer['content'], function ($row) {
		return $row['page_id'] . '|' . strtolower($row['page_name']) . '|' . $row['item_type'] . '|' . $row['item_id'];
	}), 'the busiest content, a renamed page once a name');
}

function test_visitor_content_lists_rank_and_name()
{
	$answer = visitor_content_reads_test_run();

	if ($answer === null) {
		return;
	}

	pg_assert_same(array_slice($answer['pages'], 0, 10), $answer['top'], 'a shorter list is the head of the longer one');

	$last = null;

	foreach ($answer['pages'] as $row) {
		$place = array(-$row['views'], $row['page_id'], $row['item_id']);
		pg_assert_true(($last === null) || ($last <= $place), 'by views, then page, then item');
		pg_assert_true($row['page_name'] !== '', 'every row has its name');
		$last = $place;

		if ($row['page_id'] === 7) {
			pg_assert_same('page-7', $row['page_name'], 'a renamed page: the last name by the alphabet');
		}
	}

	foreach ($answer['bare'] as $index => $row) {
		pg_assert_same($answer['pages'][$index]['views'], $row['views'], 'the earlier list has the same views');
		pg_assert_same(($row['page_id'] > 0) ? '' : $answer['pages'][$index]['page_name'], $row['page_name'], 'and names only what has no id');
	}
}

function test_visitor_content_lists_never_group_every_page_by_its_name()
{
	$answer = visitor_content_reads_test_run();

	if ($answer === null) {
		return;
	}

	foreach (array_merge($answer['pages_queries'], $answer['queries']) as $query) {
		preg_match('/GROUP BY(.*?)ORDER BY/s', $query . ' ORDER BY', $group);
		$bare = preg_replace('/WEIGHT_STRING\(RTRIM\(named\.page_name\)\)|CRC32\(page_name\)/', '', $group[1]);

		if (strpos($query, 'page_id = 0') === false) {
			pg_assert_false(strpos($bare, 'page_name') !== false, 'no text of a page in the grouping');
		}

		if (strpos($query, 'MAX(page_name)') !== false) {
			pg_assert_true((strpos($query, 'page_id = 0') !== false) || (strpos($query, ' IN (?') !== false), 'names are read for the rows of the list');
		}
	}

	pg_assert_same(3, count($answer['pages_queries']), 'the sum, the deleted pages, the names of the pages and the records');
}

function test_visitor_content_lists_are_named_in_one_read()
{
	$answer = visitor_content_reads_test_run();

	if ($answer === null) {
		return;
	}

	$alone = array('page' => $answer['pages'], 'product' => $answer['products']);
	pg_assert_same($alone, $answer['together'], 'read together, each list is what it is alone');
	pg_assert_same($alone, $answer['apart'], 'and the same where the buckets lie far apart');

	$ordered = array_filter($answer['apart_queries'], function ($query) { return strpos($query, 'USE INDEX') !== false; });
	pg_assert_same(0, count($ordered), 'far apart, no read goes through every bucket between');
	pg_assert_same(6, count($answer['apart_queries']), 'two sums, the deleted pages, the names of each of the three types');
}

function test_visitor_content_is_read_in_order_only_where_it_lies_together()
{
	$answer = visitor_content_reads_test_run();

	if ($answer === null) {
		return;
	}

	list($twenty, $more, $far) = $answer['in_order'];
	pg_assert_true($twenty, 'twenty buckets for one asked');
	pg_assert_false($more, 'more than twenty');
	pg_assert_true($far, 'from the first bucket, not from the start of the table');
}
