<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the visitor report's CSV export: the grouping columns
 * are named with the same labels the report form offers, every grouping
 * cell reads as it does on the screen, the file name keeps the letters of a
 * Turkish report name, and the Pay Per Click / Organic grouping is
 * translated.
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

function visitor_report_export_source()
{
	return (string) pg_test_read_source(__DIR__ . '/../pinegrap/view_visitor_report.php');
}

// The export block alone, from its request check to its exit.
function visitor_report_export_block()
{
	$source = visitor_report_export_source();
	$start = strpos($source, "if (isset(\$_GET['export']) && \$_GET['export'] == 'csv')");
	pg_assert_true($start !== false, 'the export block exists');
	$end = strpos($source, 'exit();', $start);
	pg_assert_true($end !== false, 'the export block ends with exit()');

	return substr($source, $start, $end - $start);
}

function visitor_report_summarize_name_function()
{
	$source = visitor_report_export_source();
	$start = strpos($source, 'function update_summarize_by_name(');
	pg_assert_true($start !== false, 'update_summarize_by_name() exists');
	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, ($end === false ? strlen($source) : $end) - $start);
}

// A grouping header is the option's label, not its stored value.
function test_visitor_report_export_headers_are_option_labels()
{
	$block = visitor_report_export_block();
	pg_assert_contains('array_flip($summarize_by_options)', $block);
	pg_assert_false(
		(bool) preg_match('/\$export_headers\[\]\s*=\s*\$liveform->get_field_value\(/', $block),
		'no raw option value as a header'
	);
}

// Each grouping cell goes through the screen's own labelling.
function test_visitor_report_export_cells_use_screen_names()
{
	$block = visitor_report_export_block();
	pg_assert_true(
		(bool) preg_match('/update_summarize_by_name\(\s*\$row\[\'sb\'\s*\.\s*\$i\]/', $block),
		'grouping cells labelled by update_summarize_by_name()'
	);
}

// The report name keeps its letters in the file name.
function test_visitor_report_export_file_name_is_transliterated()
{
	$block = visitor_report_export_block();
	$transliterate = strpos($block, 'pg_transliterate_to_ascii($export_name)');
	$filter = strpos($block, "preg_replace('/[^A-Za-z0-9_-]+/'");
	pg_assert_true($transliterate !== false, 'the name is transliterated');
	pg_assert_true($filter !== false && $transliterate < $filter, 'before the safe-set filter');
}

// The export still streams: an unbuffered query into the held-back file
// (includes/fn/export_hold.php), whose end is told from a broken-off read.
function test_visitor_report_export_still_streams()
{
	$block = visitor_report_export_block();
	pg_assert_contains('MYSQLI_USE_RESULT', $block);
	pg_assert_contains('pg_export_hold_start();', $block);
	pg_assert_true(strpos($block, 'mysqli_errno(db::$con)') > strpos($block, 'mysqli_fetch_assoc($result)'), 'the error is asked for after the loop');
	pg_assert_true(strpos($block, 'pg_db_failed(') < strpos($block, 'pg_export_hold_send('), 'before the file is sent');
	pg_assert_contains("number_format(\$row['order_total'] / 100, 2, '.', '')", $block);
}

// The two SQL literals of the Pay Per Click / Organic grouping are translated.
function test_visitor_report_pay_per_click_organic_translated()
{
	$function = visitor_report_summarize_name_function();
	pg_assert_contains("case 'pay_per_click_organic':", $function);
	pg_assert_contains("lang('Pay Per Click')", $function);
	pg_assert_contains("lang('Organic')", $function);

	// The SQL still returns the literals the case maps.
	$sql = pg_visitor_report_channel_sql(false);
	pg_assert_contains("THEN 'Pay Per Click'", $sql);
	pg_assert_contains("THEN 'Organic'", $sql);
}

// A grouping cell (referrer, search terms, tracking and affiliate codes,
// utm_* values) is set by the visitor, so it gets the formula guard; the
// visitor number, date, counts, flags and Order Total do not.
function test_visitor_report_export_guards_grouping_cells()
{
	$block = visitor_report_export_block();
	pg_assert_contains('$line[] = pg_csv_formula_guard($cell);', $block);
	pg_assert_same(1, substr_count($block, 'pg_csv_formula_guard('), 'only the grouping cells are guarded');
}

// A visitor-set value holding a backslash before a quote (?utm_source=x\",=1+1)
// stays in its own cell: quotes are doubled (RFC 4180, as spreadsheets read
// it), with no backslash escape that would end the cell early and put =1+1
// unguarded in the next one.
function test_visitor_report_csv_line_doubles_quotes_after_backslash()
{
	pg_assert_same("\"x\\\"\",=1+1\",b\n", pg_visitor_report_csv_line(array("x\\\",=1+1", 'b')));
	pg_assert_same("a,\"b,c\",\"\"\"q\"\"\",\"l\nm\",12.50\n", pg_visitor_report_csv_line(array('a', 'b,c', '"q"', "l\nm", '12.50')));
	pg_assert_same("\" lead\",'=1+1\n", pg_visitor_report_csv_line(array(' lead', "'=1+1")));
}

// The export writes its lines through that function, never fputcsv().
function test_visitor_report_export_lines_without_fputcsv()
{
	$block = visitor_report_export_block();
	pg_assert_same(0, substr_count($block, 'fputcsv('), 'no fputcsv() in the export');
	pg_assert_same(2, substr_count($block, 'pg_visitor_report_csv_line('), 'heading and visit lines');
}
