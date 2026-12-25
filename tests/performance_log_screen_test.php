<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Performance Log screen (view_performance_log.php): the clear
 * notice, the page names of the status buckets, the filter form keeping the
 * sort of both tables, the one read of perf_stats and the report made from
 * it (pg_perf_report()), and the rounding of averages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function performance_log_screen_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_performance_log.php');
}

// The clear action queues "Performance log data has been cleared." in the
// liveform session. output_notices() only reads it: without remove_form()
// the notice came back on every later visit to the screen.
function test_performance_log_clear_notice_is_shown_once()
{
	$source = performance_log_screen_test_source();

	pg_assert_contains("\$liveform->add_notice(lang('Performance log data has been cleared.'));", $source, 'the clear action queues its notice');
	pg_assert_contains("\$liveform->output_notices()", $source, 'the screen prints the notice');
	$printed = strpos($source, "\$liveform->output_notices()");
	$removed = strpos($source, "\$liveform->remove_form();");
	pg_assert_true($removed !== false && $removed > $printed, 'the form is removed after the notice is printed');
}

// perf_monitor_shutdown() groups every request answering 400 or above under
// "[<status>]". Both page tables printed that key as if it were a page named
// "[410]"; the dashboard names it "Error responses (410)".
function test_performance_log_status_buckets_are_named()
{
	$source = performance_log_screen_test_source();

	pg_assert_same(2, substr_count($source, "<td><code>' . h(pg_perf_label_display(\$r['label'])) . '</code></td>"), 'both page tables name a status bucket');
	pg_assert_false(strpos($source, "h(\$r['label'])") !== false, 'no raw bucket key printed');
}

// Each filter is a form of its own and carries the other filters and the sort
// of both tables: without them the tables fell back to their default order.
function test_performance_log_filters_keep_the_sort()
{
	$source = performance_log_screen_test_source();

	foreach (array('range', 'area') as $name) {
		pg_assert_true((bool) preg_match("/pg_filter_select\\('" . $name . "', .*'keep' => \\\$filter_keep/", $source), 'the select ' . $name . ' carries the rest');
	}

	pg_assert_contains("\$filter_keep = array_keys(\$filter_defaults);", $source, 'the rest is every filter and sort');
	pg_assert_contains("pg_log_filters_hidden(\$filters, \$filter_defaults, 'search')", $source, 'the search form carries them too');
	pg_assert_contains('pg_log_clear_item($list_url, ', $source, 'Clear Log posts to the filtered address');

	foreach (array('slow_sort', 'slow_dir', 'mem_sort', 'mem_dir') as $name) {
		pg_assert_true((bool) preg_match("/^    '" . $name . "' +=> '[a-z_]+',$/m", $source), $name . ' has a default');
	}
}

function performance_log_screen_test_group($label, $area, $hits, $total_ms, $max_ms, $total_kb, $max_kb, $extra = array())
{
	return array_merge(array(
		'label' => $label, 'area' => $area, 'hits' => (string) $hits, 'slow_hits' => '0',
		'total_ms' => (string) $total_ms, 'min_ms' => '1', 'max_ms' => (string) $max_ms,
		'total_kb' => (string) $total_kb, 'max_kb' => (string) $max_kb, 'total_cpu_ms' => '0',
	), $extra);
}

// The screen groups perf_stats once and makes the summary and both page
// tables in PHP: three groupings took most of its time on a large table.
function test_performance_log_reads_perf_stats_once()
{
	$source = performance_log_screen_test_source();

	pg_assert_same(0, substr_count($source, 'FROM perf_stats'), 'the screen has no read of perf_stats of its own');
	pg_assert_same(1, substr_count($source, 'pg_perf_report_sql('), 'perf_stats is read once');
	pg_assert_contains('pg_perf_report_read($groups_result', $source, 'the tables come from pg_perf_report()');
	pg_assert_contains("ORDER BY duration_ms DESC, id DESC", $source, 'the slow requests break ties');
}

// Folding the buckets by their key first is faster over 7 and 30 days; over
// 24 hours it only adds a second grouping, so that period keeps the one.
function test_performance_log_folds_by_bucket_over_the_longer_periods()
{
	pg_assert_contains("pg_perf_report_sql(\$stats_where, \$range !== '1', \$has_query_stats)", performance_log_screen_test_source(), 'the period picks the form');

	pg_assert_same(0, substr_count(pg_perf_report_sql('WHERE hour_start >= 1', false, true), 'bucket_key'), 'one grouping, by page and area');
	$sql = pg_perf_report_sql('WHERE hour_start >= 1', true, true);
	pg_assert_same(1, substr_count($sql, 'GROUP BY bucket_key'), 'the buckets are folded by their key');
	pg_assert_same(1, substr_count($sql, 'WHERE hour_start >= 1'), 'the filter is applied once');
	pg_assert_true(strpos($sql, 'WHERE hour_start >= 1') < strpos($sql, 'GROUP BY bucket_key'), 'on the buckets, before they are folded');
	pg_assert_same(false, strpos(pg_perf_report_sql('', true, false), 'queries'), 'no query count before its columns exist');
}

// Both forms on the same rows, with the screen's filters: a page over several
// hours, several records behind one label, one label in both areas and a
// status bucket.
function test_performance_log_both_forms_give_one_answer()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$columns = array('hits', 'slow_hits', 'total_ms', 'min_ms', 'max_ms', 'total_kb', 'max_kb', 'total_cpu_ms', 'total_queries', 'max_queries');
	$db->exec('CREATE TABLE perf_stats (bucket_key TEXT, hour_start INT, label TEXT, area TEXT, ' . implode(' INT, ', $columns) . ' INT, PRIMARY KEY (hour_start, bucket_key))');
	$insert = $db->prepare('INSERT INTO perf_stats VALUES (' . implode(', ', array_fill(0, 14, '?')) . ')');

	$pages = array(
		array('frontend', '/a', 'page|1'), array('frontend', '/b', 'page|2'),
		array('frontend', '[home]', 'page|3'), array('frontend', '[home]', 'page|4'), array('frontend', '[home]', '|0'),
		array('frontend', '/item', 'product|5'), array('frontend', '/item', 'product|6'),
		array('frontend', '[404]', '|0'), array('backend', '[404]', '|0'),
		array('backend', 'orders.php', '|0'), array('backend', 'pages.php', '|0'),
	);

	for ($hour = 1; $hour <= 40; $hour++) {
		foreach ($pages as $i => $page) {
			if (($hour * 7 + $i * 5) % 3 === 0) {
				continue;
			}

			$row = array(sha1($page[0] . '|' . $page[1] . '|' . $page[2]), $hour, $page[1], $page[0]);

			foreach ($columns as $c => $column) {
				$row[] = 1 + ($hour * 31 + $i * 17 + $c * 13) % 97;
			}

			$insert->execute($row);
		}
	}

	$read = function ($where, $by_bucket, $has_queries) use ($db) {
		$groups = array();

		foreach ($db->query(pg_perf_report_sql($where, $by_bucket, $has_queries))->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$groups[$row['area'] . ' ' . $row['label']] = $row;
		}

		ksort($groups);

		return $groups;
	};

	$counts = array(
		"WHERE hour_start >= 1" => 8,
		"WHERE hour_start >= 34" => 8,
		"WHERE hour_start >= 1 AND area = 'backend'" => 3,
		"WHERE hour_start >= 1 AND area = 'frontend'" => 5,
		"WHERE hour_start >= 1 AND label LIKE '%item%'" => 1,
		"WHERE hour_start >= 1 AND area = 'frontend' AND label LIKE '%.php%'" => 0,
	);

	foreach ($counts as $where => $count) {
		foreach (array(true, false) as $has_queries) {
			$one = $read($where, false, $has_queries);
			$folded = $read($where, true, $has_queries);

			pg_assert_same($count, count($one), 'a row per page and area: ' . $where);
			pg_assert_same($one, $folded, 'the same sums, least and greatest values: ' . $where);
			pg_assert_same(
				pg_perf_report($one, 'max_ms', 'asc', 'hits', 'desc'),
				pg_perf_report($folded, 'max_ms', 'asc', 'hits', 'desc'),
				'the same report: ' . $where
			);
		}
	}
}

// The summary adds the groups up; an average is a sum over hits, never an
// average of averages.
function test_performance_log_report_summary()
{
	$report = pg_perf_report(array(
		performance_log_screen_test_group('/a', 'frontend', 1, 1000, 1000, 100, 100, array('slow_hits' => '1', 'total_cpu_ms' => '30')),
		performance_log_screen_test_group('/b', 'frontend', 3, 300, 200, 900, 500, array('total_cpu_ms' => '10')),
	), 'avg_ms', 'desc', 'max_kb', 'desc');

	$summary = $report['summary'];
	pg_assert_same(4, $summary['total'], 'hits are added');
	pg_assert_same(1, $summary['slow_total'], 'slow hits are added');
	pg_assert_same(1000, $summary['max_duration'], 'the longest request is kept');
	pg_assert_same(500, $summary['max_memory'], 'the largest memory is kept');
	pg_assert_same(325.0, (float) $summary['avg_duration'], 'average time is total over hits');
	pg_assert_same(250.0, (float) $summary['avg_memory'], 'average memory is total over hits');
	pg_assert_same(10.0, (float) $summary['avg_cpu'], 'average CPU is total over hits');
	pg_assert_same(100.0, $report['slowest'][1]['avg_ms'], 'a page average is its total over its hits');

	$empty = pg_perf_report(array(), 'avg_ms', 'desc', 'max_kb', 'desc');
	pg_assert_same(0, $empty['summary']['total'], 'an empty period sums to zero');
	pg_assert_same(0, $empty['summary']['avg_duration'], 'an empty period has no average');
	pg_assert_same(array(), $empty['slowest'], 'an empty period lists no page');
}

// Sorting by Area (two values) or Hits (many pages with the same count) left
// the pick among ties free and it could change from one load to the next.
// Each table orders ties by its own default key, then by page and area.
function test_performance_log_report_sort_breaks_ties()
{
	$groups = array(
		performance_log_screen_test_group('/c', 'frontend', 2, 200, 100, 20, 10),
		performance_log_screen_test_group('/b', 'frontend', 2, 400, 300, 20, 30),
		performance_log_screen_test_group('/A', 'frontend', 2, 400, 300, 20, 30),
		performance_log_screen_test_group('/a', 'backend', 2, 400, 300, 20, 30),
	);
	$report = pg_perf_report($groups, 'hits', 'desc', 'area', 'asc');

	$slowest = array();
	foreach ($report['slowest'] as $row) {
		$slowest[] = $row['area'] . ' ' . $row['label'];
	}
	pg_assert_same(array('backend /a', 'frontend /A', 'frontend /b', 'frontend /c'), $slowest, 'same hits: average time, then page and area');

	$memory = array();
	foreach ($report['memory'] as $row) {
		$memory[] = $row['area'] . ' ' . $row['label'];
	}
	pg_assert_same(array('backend /a', 'frontend /A', 'frontend /b', 'frontend /c'), $memory, 'same area: largest memory, then page');
}

// Only the best rows of each table are kept while the groups stream in; the
// trimmed lists must be the same as sorting every group at once.
function test_performance_log_report_keeps_the_best_rows()
{
	$groups = array();
	for ($i = 0; $i < 700; $i++) {
		$groups[] = performance_log_screen_test_group('/p' . $i, ($i % 2) ? 'frontend' : 'backend', 1 + ($i * 7) % 13, (($i * 37) % 501) * 10, ($i * 53) % 997, 1000, ($i * 31) % 409, array(
			'total_queries' => (string) (($i * 11) % 90), 'max_queries' => (string) (($i * 17) % 60),
		));
	}

	foreach (array(array('avg_ms', 'desc'), array('max_queries', 'asc'), array('label', 'desc')) as $sort) {
		$report = pg_perf_report($groups, $sort[0], $sort[1], 'hits', 'asc', 25);
		$all = pg_perf_report($groups, $sort[0], $sort[1], 'hits', 'asc', 1000);

		pg_assert_same(25, count($report['slowest']), 'the slowest list holds 25 rows');
		pg_assert_same(array_slice($all['slowest'], 0, 25), $report['slowest'], 'the slowest list by ' . $sort[0] . ' is the full sort\'s top');
		pg_assert_same(array_slice($all['memory'], 0, 25), $report['memory'], 'the memory list is the full sort\'s top');
	}

	pg_assert_true(isset($report['slowest'][0]['avg_queries']), 'query counts are carried when read');
	$without = pg_perf_report(array(performance_log_screen_test_group('/x', 'frontend', 1, 1, 1, 1, 1)), 'avg_queries', 'desc', 'max_kb', 'desc');
	pg_assert_false(isset($without['slowest'][0]['avg_queries']), 'no query count before the upgrade');
	pg_assert_same('/x', $without['slowest'][0]['label'], 'an unknown sort column falls back to the default key');
}

// An average comes out of SUM / hits as a fraction. Cast with (int) it was
// cut down: 1.9 ms showed as 1 ms, 1999.6 ms as 1999 ms in the "under 2000"
// colour. Averages are rounded.
function test_performance_log_averages_are_rounded()
{
	$source = performance_log_screen_test_source();

	pg_assert_false((bool) preg_match('/\(int\) \$(r|summary)\[\'avg_/', $source), 'no average is cut with (int)');
	pg_assert_same(2, substr_count($source, "pg_format_number(round((float) \$r['avg_ms']), 0)"), 'both page tables round the average time');
	pg_assert_contains("pg_format_number(round((float) \$summary['avg_duration']), 0)", $source, 'the summary rounds the average time');
	pg_assert_same(2.0, round((float) '1.9'), 'round() takes 1.9 to 2');
}

// A slow server can end the read before its last row (a statement time
// limit, a lost connection). What was read until then is not the period's
// report, and nothing read is not an empty period.
function test_performance_log_unfinished_read_is_no_report()
{
	$groups = array(performance_log_screen_test_group('/a', 'frontend', 4, 400, 200, 1000, 300));
	$read = function ($result, $errno) {
		return pg_perf_report_read($result, function () use ($errno) {
			return $errno;
		}, 'avg_ms', 'desc', 'max_kb', 'desc', 25);
	};

	pg_assert_same(null, $read(false, 1969), 'a refused query');
	pg_assert_same(null, $read($groups, 1317), 'a read ended among its rows');
	pg_assert_same(pg_perf_report($groups, 'avg_ms', 'desc', 'max_kb', 'desc', 25), $read($groups, 0), 'a whole read is the report');
	pg_assert_same(0, $read(array(), 0)['summary']['total'], 'an empty period is a report too');

	$source = performance_log_screen_test_source();
	pg_assert_contains('$report = pg_perf_report_read($groups_result,', $source, 'the screen reads through it');
	pg_assert_contains("\$liveform->output_notices() . \$unread_notice", $source, 'the notice stands above the cards');
	pg_assert_same(4, substr_count($source, '$unread ? \'—\' :'), 'no card shows a zero for a read that failed');
	pg_assert_same(2, substr_count($source, '$unread ? \'&mdash;\' :'), 'and no page table an empty period');
	pg_assert_contains('!$recent_slow_result ? \'&mdash;\' :', $source, 'nor does the table of single requests');
}

// Runs the screen's own part between its first read and its drawing helpers,
// with the two queries answered by the test; returns the notice.
function performance_log_screen_test_notice($groups, $recent, $errno)
{
	$source = performance_log_screen_test_source();
	$start = strpos($source, '$groups_result = mysqli_query(');
	$end = strpos($source, '// ---- Render helpers');
	pg_assert_true($start !== false && $end !== false && $end > $start, 'the reading part of the screen is found');

	$part = strtr(substr($source, $start, $end - $start), array(
		'mysqli_query('       => '$answer(',
		'mysqli_errno('       => '$errno_answer(',
		'mysqli_free_result(' => '$ignore(',
		'function () {'       => 'function () use ($errno_answer) {',
		'db::$con'            => 'null',
	));

	$answers = array($groups, $recent);
	$answer = function () use (&$answers) {
		return array_shift($answers);
	};
	$errno_answer = function () use ($errno) {
		return $errno;
	};
	$ignore = function () {
	};
	$groups_query = $where = '';
	$has_query_log = false;
	$slow_sort = 'avg_ms';
	$mem_sort = 'max_kb';
	$slow_dir = $mem_dir = 'desc';

	// A variable read before it is set fails the test instead of passing as null.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_notices.php');
	set_error_handler(function ($level, $message) {
		throw new Exception($message);
	});
	try {
		eval($part);
	} finally {
		restore_error_handler();
	}

	return $unread_notice;
}

// The notice was worked out before the query of the single requests, so it
// stood above every report that had been read whole.
function test_performance_log_notice_only_for_a_failed_read()
{
	$groups = array(performance_log_screen_test_group('/a', 'frontend', 4, 400, 200, 1000, 300));
	$recent = array(array('id' => 1));

	pg_assert_same('', performance_log_screen_test_notice($groups, $recent, 0), 'both reads whole: no notice');
	pg_assert_contains('theme-warning', performance_log_screen_test_notice($groups, false, 0), 'the read of the single requests failed');
	pg_assert_contains('theme-warning', performance_log_screen_test_notice(false, $recent, 1969), 'the grouped read was refused');
	pg_assert_contains('theme-warning', performance_log_screen_test_notice($groups, $recent, 1317), 'the grouped read ended among its rows');
}
