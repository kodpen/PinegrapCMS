<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Performance Log screen (view_performance_log.php): the clear
 * notice, the page names of the status buckets, the filter form keeping the
 * sort of both tables, a sort's tie-breaker and the rounding of averages.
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

// Changing the period, the area or the search submits the toolbar form. It
// carried no sort, so both tables fell back to their default order, while the
// column headers and the clear dialog kept it.
function test_performance_log_filter_form_keeps_the_sort()
{
	$source = performance_log_screen_test_source();
	$start = strpos($source, '<form action="view_performance_log.php" method="get"');
	$end = strpos($source, '</form>', (int) $start);
	pg_assert_true($start !== false && $end !== false, 'the filter form is found');
	$form = substr($source, (int) $start, (int) $end - (int) $start);

	foreach (array('slow_sort', 'slow_dir', 'mem_sort', 'mem_dir') as $name) {
		pg_assert_contains('<input type="hidden" name="' . $name . '" value="\' . h($' . $name . ') . \'">', $form, 'the filter form carries ' . $name);
	}
}

// Sorting by Area (two values) or Hits (many pages with the same count) left
// MySQL free to pick any 25 rows among the ties, and the pick could change
// from one load to the next. Each table orders ties by its own default key,
// then by page and area.
function test_performance_log_sort_breaks_ties()
{
	$source = performance_log_screen_test_source();

	pg_assert_contains("\$slowest_order = \$slow_sort_columns[\$slow_sort] . ' ' . strtoupper(\$slow_dir) . ', avg_ms DESC, label ASC, area ASC';", $source, 'the slowest pages break ties');
	pg_assert_contains("\$memory_order = \$mem_sort_columns[\$mem_sort] . ' ' . strtoupper(\$mem_dir) . ', max_kb DESC, label ASC, area ASC';", $source, 'the memory pages break ties');
	pg_assert_contains("ORDER BY duration_ms DESC, id DESC", $source, 'the slow requests break ties');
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
