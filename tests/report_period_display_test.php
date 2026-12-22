<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how two report screens name the period they were drawn for: the
 * Performance Log's period select marks the period of the list (the default
 * 7 days included), and the visitor report's date range under the period
 * buttons is drawn as dates, not as the text of their markup.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_filters.php');

require_once(__DIR__ . '/helpers/source_reader.php');

function report_period_display_test_source($screen)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
}

// The period keys '1', '7' and '30' are integer keys in PHP, and the period
// read from the address is a string: compared as they are, no option was
// ever selected, the select showed "Last 24 hours" over a 7-day list, and
// changing the area sent range=1.
function test_performance_log_period_select_marks_the_period()
{
	$source = report_period_display_test_source('view_performance_log.php');

	pg_assert_same(array(1, 7, 30), array_keys(array('1' => 'a', '7' => 'b', '30' => 'c')), 'numeric string keys are held as integers');
	pg_assert_same('30', pg_log_filters_checked(array('range' => '30'), array('range' => pg_log_periods()), array('range' => '7'))['range'], 'the period is a string');
	pg_assert_contains("pg_filter_select('range', pg_log_periods(), \$range,", $source, 'the select carries those periods');
	pg_assert_contains('<option value="7" selected>', pg_filter_select('range', pg_log_periods(), '7'), 'the option of the period is selected');
	pg_assert_same(1, substr_count(pg_filter_select('range', pg_log_periods(), '7'), ' selected'), 'and no other');
}

// get_absolute_time() draws a <time> element; the badge prints the range as
// it is, as the order report does, so it reads as two dates.
function test_visitor_report_date_range_reads_as_dates()
{
	$source = report_period_display_test_source('view_visitor_report.php');

	pg_assert_contains('<time datetime="2026-10-15">', get_absolute_time(array('timestamp' => mktime(12, 0, 0, 10, 15, 2026), 'type' => 'date')), 'the date is a time element');
	pg_assert_contains("\$start_date = get_absolute_time(array('timestamp' => \$start_timestamp, 'type' => 'date'));", $source, 'the start date as HTML');
	pg_assert_contains('<span class="pg-report-range"><i class="bi bi-calendar3" aria-hidden="true"></i>\' . $output_date_range . \'</span>', $source, 'the range printed as markup');
	pg_assert_false(strpos($source, 'h($output_date_range)') !== false, 'the markup is not escaped into text');
}
