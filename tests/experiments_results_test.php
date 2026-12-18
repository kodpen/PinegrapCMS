<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page experiment results in includes/fn/experiments_results.php:
 * the two-proportion test against known pairs, the lift, the visits still
 * needed and the plain sentence a result gives.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_experiment_near($expected, $actual, $tolerance, $label)
{
	pg_assert_true(is_float($actual) || is_int($actual), $label . ': a number');
	pg_assert_true(abs($expected - $actual) <= $tolerance, $label . ': ' . $expected . ' ~ ' . var_export($actual, true));
}

// The normal distribution's two-sided p from z.
function test_experiment_normal_p()
{
	_test_experiment_near(1.0, pg_experiment_two_sided_p(0.0), 0.0001, 'z 0');
	_test_experiment_near(0.05, pg_experiment_two_sided_p(1.96), 0.0005, 'z 1.96');
	_test_experiment_near(0.05, pg_experiment_two_sided_p(-1.96), 0.0005, 'symmetric');
	_test_experiment_near(0.0027, pg_experiment_two_sided_p(3.0), 0.0002, 'z 3');
}

// 10 % against 13 % over 1,000 views each: z about 2.10, p about 0.036.
function test_experiment_significance_known_pair()
{
	$r = pg_experiment_significance(1000, 100, 1000, 130);

	_test_experiment_near(0.10, $r['rate_a'], 0.00001, 'rate a');
	_test_experiment_near(0.13, $r['rate_b'], 0.00001, 'rate b');
	_test_experiment_near(0.30, $r['lift'], 0.00001, 'lift');
	_test_experiment_near(2.103, $r['z'], 0.002, 'z');
	_test_experiment_near(0.0355, $r['p'], 0.001, 'p');
	pg_assert_true($r['significant'], 'beyond chance');
	pg_assert_same(0, $r['needed'], 'nothing more needed');
}

// 10 % against 12 % over 100 views each: chance; the visits still needed.
function test_experiment_significance_too_few()
{
	$r = pg_experiment_significance(100, 10, 100, 12);

	pg_assert_false($r['significant'], 'not beyond chance');
	_test_experiment_near(0.2, $r['lift'], 0.00001, 'lift');
	// (1.96 + 0.84)^2 * (0.09 + 0.1056) / 0.0004 = 3833 per variant.
	pg_assert_true(($r['needed'] > 3600) && ($r['needed'] < 3800), 'about 3,700 more each: ' . $r['needed']);
}

// A handful of visits is never "beyond chance": the normal approximation
// holds only with at least 5 expected conversions and non-conversions on
// each side at the pooled rate.
function test_experiment_significance_tiny_samples()
{
	// 3 of 3 against 0 of 3: z about 2.45, p about 0.014, on six visits.
	$r = pg_experiment_significance(3, 3, 3, 0);
	pg_assert_false($r['significant'], 'six visits tell nothing');
	pg_assert_same('more', pg_experiment_verdict_kind($r), 'too early to call');
	// Pooled 0.5: 10 views each, 7 more.
	pg_assert_same(7, $r['needed'], 'the views each version still needs');

	// 1 of 20 against 8 of 20: pooled 0.225, 4.5 expected conversions.
	$r = pg_experiment_significance(20, 1, 20, 8);
	pg_assert_false($r['significant'], 'under five expected conversions');
	pg_assert_same(3, $r['needed'], 'ceil(5 / 0.225) = 23 views each');
	pg_assert_same('Not enough visits yet: about 3 more for each version.', pg_experiment_verdict_sentence($r, 'b'), 'the sentence asks for more');

	// 1 of 1000 against 9 of 1000: pooled 0.005, 5 expected each.
	$r = pg_experiment_significance(1000, 1, 1000, 9);
	pg_assert_true($r['significant'], 'enough expected conversions');
	pg_assert_same(0, $r['needed'], 'nothing more needed');
}

// Empty, equal and impossible figures never divide by zero.
function test_experiment_significance_edges()
{
	$r = pg_experiment_significance(0, 0, 0, 0);
	pg_assert_same(0.0, $r['rate_a'], 'no views');
	pg_assert_same(null, $r['lift'], 'no lift without a control rate');
	pg_assert_false($r['significant'], 'nothing to tell');
	pg_assert_same(null, $r['needed'], 'cannot say yet');

	$same = pg_experiment_significance(500, 50, 500, 50);
	pg_assert_false($same['significant'], 'equal rates');
	_test_experiment_near(0.0, $same['lift'], 0.00001, 'no lift');
	pg_assert_same(null, $same['needed'], 'equal rates never part');

	$clamped = pg_experiment_significance(10, 50, 10, -3);
	_test_experiment_near(1.0, $clamped['rate_a'], 0.00001, 'more goals than views counts as all');
	_test_experiment_near(0.0, $clamped['rate_b'], 0.00001, 'negative goals count as none');
}

// The sentence a result gives.
function test_experiment_verdict_kind()
{
	pg_assert_same('ahead', pg_experiment_verdict_kind(pg_experiment_significance(1000, 100, 1000, 130)), 'b ahead');
	pg_assert_same('behind', pg_experiment_verdict_kind(pg_experiment_significance(1000, 130, 1000, 100)), 'b behind');
	pg_assert_same('more', pg_experiment_verdict_kind(pg_experiment_significance(100, 10, 100, 12)), 'not enough yet');
	pg_assert_same('none', pg_experiment_verdict_kind(pg_experiment_significance(0, 0, 0, 0)), 'no visits');
	pg_assert_same('even', pg_experiment_verdict_kind(pg_experiment_significance(500, 50, 500, 50)), 'no difference');
	pg_assert_same('more', pg_experiment_verdict_kind(pg_experiment_significance(4, 0, 2, 0)), 'views but no conversions yet');
	pg_assert_same('more', pg_experiment_verdict_kind(pg_experiment_significance(0, 0, 8, 3)), 'one version without views');
	pg_assert_same('more', pg_experiment_verdict_kind(pg_experiment_significance(8, 3, 0, 0)), 'the variant without views');
}

// The sentence tells no views, no conversions and one side without views
// apart.
function test_experiment_verdict_sentence_early()
{
	pg_assert_same('No visits counted yet.', pg_experiment_verdict_sentence(pg_experiment_significance(0, 0, 0, 0), 'b'), 'no visits');
	pg_assert_same('No conversions counted yet.', pg_experiment_verdict_sentence(pg_experiment_significance(4, 0, 2, 0), 'b'), 'no conversions');
	pg_assert_same('Not enough visits yet.', pg_experiment_verdict_sentence(pg_experiment_significance(0, 0, 8, 3), 'b'), 'one side empty');
}

// Daily rates from hourly rows: summed per day and variant, every day of the
// range present.
function test_experiment_daily_series()
{
	$rows = array(
		array('day' => '2026-11-01', 'variant_id' => 1, 'views' => 10, 'goals' => 1),
		array('day' => '2026-11-01', 'variant_id' => 1, 'views' => 10, 'goals' => 3),
		array('day' => '2026-11-03', 'variant_id' => 2, 'views' => 4, 'goals' => 1),
	);

	$series = pg_experiment_daily_series($rows, array(1, 2), '2026-11-01', '2026-11-03');

	pg_assert_same(array('2026-11-01', '2026-11-02', '2026-11-03'), $series['days'], 'every day');
	pg_assert_same(array(20.0, null, null), $series['rates'][1], 'a day without views has no rate');
	pg_assert_same(array(null, null, 25.0), $series['rates'][2], 'percent');
}

// Each variant against the live page; the live page is the control.
function test_experiment_results_rows()
{
	$rows = pg_experiment_results_rows(array(
		'a' => array('id' => 1, 'draft_page_id' => 0, 'views' => 1000, 'goals' => 100),
		'b' => array('id' => 2, 'draft_page_id' => 9, 'views' => 1000, 'goals' => 130),
		'c' => array('id' => 3, 'draft_page_id' => 8, 'views' => 0, 'goals' => 4),
	));

	pg_assert_true($rows['a']['control'], 'the live page is the control');
	pg_assert_same(null, $rows['a']['result'], 'the control has no comparison');
	_test_experiment_near(0.1, $rows['a']['rate'], 0.00001, 'control rate');
	_test_experiment_near(0.3, $rows['b']['lift'], 0.00001, 'b lift');
	pg_assert_true($rows['b']['result']['significant'], 'b beyond chance');
	pg_assert_same(0, $rows['c']['goals'], 'goals held inside the views');
	pg_assert_same(null, $rows['c']['rate'], 'no views, no rate');
}

// The chart covers the run, at most the last 90 days.
function test_experiment_chart_range()
{
	$now = strtotime('2026-11-03 15:00:00');

	pg_assert_same(array('from' => '2026-11-01', 'to' => '2026-11-03'),
		pg_experiment_chart_range(array('started_at' => strtotime('2026-11-01 09:00:00')), $now), 'running');
	pg_assert_same(array('from' => '2026-10-01', 'to' => '2026-10-10'),
		pg_experiment_chart_range(array('started_at' => strtotime('2026-10-01 09:00:00'), 'ended_at' => strtotime('2026-10-10 09:00:00')), $now), 'ended');
	pg_assert_same('2026-08-06', pg_experiment_chart_range(array('started_at' => strtotime('2025-01-01')), $now)['from'], 'the last 90 days');
	pg_assert_same(array('from' => '2026-11-03', 'to' => '2026-11-03'), pg_experiment_chart_range(array(), $now), 'never started');
}

// One polyline per variant with a rate; nothing without one.
function test_experiment_chart_svg()
{
	$series = array('days' => array('d1', 'd2', 'd3'), 'rates' => array(1 => array(10.0, null, 20.0), 2 => array(null, null, null)));
	$svg = pg_experiment_chart_svg($series, array(1 => 'var(--pg-primary)', 2 => 'var(--pg-success)'));

	pg_assert_same(1, substr_count($svg, '<polyline'), 'a line for the variant with rates');
	pg_assert_true(strpos($svg, 'aria-hidden="true"') !== false, 'the table carries the figures');
	pg_assert_true(strpos($svg, 'points="0,80 600,0"') !== false, 'scaled to the top of 20: ' . $svg);
	pg_assert_same('', pg_experiment_chart_svg(array('days' => array('d1'), 'rates' => array(1 => array(null))), array()), 'no rates, no chart');

	$zero = pg_experiment_chart_svg(array('days' => array('d1', 'd2'), 'rates' => array(1 => array(0.0, 0.0))), array(1 => 'var(--pg-primary)'));
	pg_assert_true(strpos($zero, 'points="0,160 600,160"') !== false, 'a 0 % series draws at the bottom: ' . $zero);

	$one = pg_experiment_chart_svg(array('days' => array('d1'), 'rates' => array(1 => array(10.0))), array(1 => 'var(--pg-primary)'));
	pg_assert_same(false, strpos($one, '<circle'), 'a lone point is no circle');
	pg_assert_true(strpos($one, 'stroke-linecap="round"') !== false, 'a lone point keeps its round shape');
}

// Percentages go through the language's figure and sign format.
function test_experiment_percent()
{
	pg_assert_same('37.5%', pg_experiment_percent(37.5), 'one decimal');
	pg_assert_same('70%', pg_experiment_percent(70, 0), 'whole');
}
