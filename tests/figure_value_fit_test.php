<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the figure cards' long amounts (pgFitFigures() in
 * assets/js/backend.src.js): a value wider than its box takes a smaller
 * size, one that fits keeps the stylesheet's, and the report screens, which
 * draw their cards in the browser, ask for the same.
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

// pgFigureSize() for each [size, wide, room]; null when Node cannot run.
function figure_value_fit_test_sizes($source, $cases)
{
	if (!function_exists('exec') || !preg_match('/^var FIGURE_LEAST = \d+;$/m', $source, $least) || !preg_match('/^function pgFigureSize\(.*?^\}$/ms', $source, $function)) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfigure');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $least[0] . "\n" . $function[0] . "\nconsole.log(JSON.stringify(" . json_encode($cases)
		. '.map(function (one) { return pgFigureSize(one[0], one[1], one[2]); })));');
	$out = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_figure_value_fit_function()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains("function pgFigureSize(size, wide, room) {", $source, 'the size of a value is worked out');

	$sizes = figure_value_fit_test_sizes($source, array(
		array(21, 100, 153),
		array(21, 153, 153),
		array(21, 157, 153),
		array(21, 157, 138),
		array(26, 2000, 100),
		array(21, 157, 0),
	));

	if ($sizes === null) {
		return; // No Node here: CI runs it.
	}

	// json_decode() gives 21 and 12 as integers.
	pg_assert_same(array(21, 21, 20.4, 18.4, 12, 21), $sizes, 'a short value keeps its size, a wide one shrinks to its box, never below 12, a hidden box changes nothing');
}

function test_figure_value_fit_runs_everywhere_figures_are_drawn()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$init = (string) substr($source, (int) strpos($source, 'function pgInitInjected(scope) {'), 1500);

	pg_assert_contains("find('.pg-figure-value, .pg-report-fig-value')", $source, 'both kinds of card');
	pg_assert_contains("    pgFitFigures(document);\n", $source, 'on load');
	pg_assert_contains('pgFitFigures($scope);', $init, 'on injected markup');

	$report = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_report_view.js');
	pg_assert_contains('window.pgFitFigures(grid);', $report, 'on a report\'s cards, drawn after the page loaded');
}
