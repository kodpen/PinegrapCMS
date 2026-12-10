<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visits that saw no page (includes/fn/visitor_figures.php):
 * the two counting queries over a window's summary and raw days, the quiet
 * line under the Visits figure, and that line on the Visitors screen's
 * Visits tile (includes/visitors/traffic.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_VISITORS_SCREEN')) {
	define('PG_VISITORS_SCREEN', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/traffic.php');

// Summary days read the empty value of the landing page dimension, never the
// rest row; raw moments count the rows with an empty landing page.
function test_visitor_no_page_sql_reads_both_sources()
{
	$parts = array(
		array('source' => 'summary', 'first' => '2026-11-01', 'last' => '2026-11-06', 'from' => 0, 'to' => 0, 'days' => 6),
		array('source' => 'raw', 'first' => '2026-11-07', 'last' => '2026-11-07', 'from' => 1762473600, 'to' => 1762500000, 'days' => 1),
	);

	$sql = pg_visitor_no_page_sql($parts);

	pg_assert_true(strpos($sql['summary'], 'FROM visitor_stats_daily') !== false, 'summary table');
	pg_assert_true(strpos($sql['summary'], "dimension = 'landing_page_name'") !== false, 'landing page dimension');
	pg_assert_true(strpos($sql['summary'], "dim_value = ''") !== false, 'the empty value');
	pg_assert_true(strpos($sql['summary'], 'is_rest = 0') !== false, 'never the rest row');
	pg_assert_true(strpos($sql['summary'], "stat_date >= '2026-11-01'") !== false, 'summary days');

	pg_assert_true(strpos($sql['raw'], 'FROM visitors') !== false, 'raw rows');
	pg_assert_true(strpos($sql['raw'], "landing_page_name = ''") !== false, 'empty landing page');
	pg_assert_true(strpos($sql['raw'], 'start_timestamp >= 1762473600') !== false, 'raw moments');
}

function test_visitor_no_page_sql_with_one_source()
{
	$raw_only = pg_visitor_no_page_sql(array(
		array('source' => 'raw', 'first' => '2026-11-07', 'last' => '2026-11-07', 'from' => 10, 'to' => 20, 'days' => 1),
	));

	pg_assert_same('', $raw_only['summary'], 'no summary day, no summary query');
	pg_assert_true($raw_only['raw'] !== '', 'raw query');

	pg_assert_same(array('summary' => '', 'raw' => ''), pg_visitor_no_page_sql(array()), 'an empty window reads nothing');
}

function test_visitor_no_page_line_only_above_zero()
{
	pg_assert_same('', pg_visitor_no_page_line(0), 'no line for none');
	pg_assert_same('', pg_visitor_no_page_line(-3), 'no line for a bad count');

	pg_assert_same(lang(array('string' => '{var:1} of them saw no page', 'vars' => array(pg_format_number(459, 0)))), pg_visitor_no_page_line(459));
	pg_assert_true(strpos(pg_visitor_no_page_line(1), '1') === 0, 'one visit');
}

function visitor_no_page_test_figures($no_page)
{
	return array(
		'now'             => array('visits' => 40, 'page_views' => 100),
		'before'          => null,
		'online'          => 3,
		'no_page'         => $no_page,
		'series'          => array('2026-11-03' => array('visits' => 40, 'page_views' => 100)),
		'previous_series' => array(),
		'notes'           => array(''),
		'backfill'        => false,
	);
}

function test_visitors_traffic_visits_tile_says_how_many_saw_no_page()
{
	$period = array('grain' => 'day', 'from' => '2026-11-03', 'to' => '2026-11-03', 'compare' => false, 'previous_from' => '', 'previous_to' => '');

	$html = pg_visitors_traffic_render($period, visitor_no_page_test_figures(12));
	$line = h(pg_visitor_no_page_line(12));

	pg_assert_true(strpos($html, '<div class="pg-visitors-tile-note">' . $line . '</div>') !== false, 'the quiet line');

	// The line belongs to the Visits tile: it comes before the Page views tile.
	pg_assert_true(strpos($html, $line) < strpos($html, h(lang('Page views'))), 'under the Visits figure');

	$none = pg_visitors_traffic_render($period, visitor_no_page_test_figures(0));
	pg_assert_true(strpos($none, h(pg_visitor_no_page_line(1))) === false, 'no line without such visits');

	$figures = visitor_no_page_test_figures(0);
	unset($figures['no_page']);
	pg_assert_true(is_string(pg_visitors_traffic_render($period, $figures)), 'figures without the count still draw');
}
