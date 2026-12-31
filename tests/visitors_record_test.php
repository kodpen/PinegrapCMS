<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's own view in Visitors (includes/visitors/record.php) and the
 * counter's figures of one record (includes/fn/page_clicks_record.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
	define('PG_VISITORS_SCREEN', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/clicks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks_record.php');

function visitors_record_test_period($p = '30d')
{
	return pg_visitor_period(array('p' => $p), strtotime('2026-11-16 12:00:00'));
}

function test_visitors_record_address()
{
	pg_assert_same(null, pg_visitors_record_asked(array('tab' => 'content')), 'no record asked');
	pg_assert_same(array('type' => 'form', 'id' => 55, 'device' => 'mobile'), pg_visitors_record_asked(array('record' => 'form.55', 'record_device' => 'mobile')));

	foreach (array('page.5', "form.5' OR 1", '', array('form.5')) as $wrong) {
		$asked = pg_visitors_record_asked(array('record' => $wrong, 'record_device' => array('x')));
		pg_assert_same(array(0, ''), array($asked['id'], $asked['device']), 'an unknown record is none, not the tab');
	}

	pg_assert_same('visitors.php?tab=content&p=30d&record=product.7&record_device=tablet', pg_visitors_record_url(visitors_record_test_period(), 'product', 7, 'tablet'));
	pg_assert_same('content', pg_visitors_tab_asked(array('record' => 'form.55'), pg_visitors_open_tabs()), 'the address alone opens its tab');
	pg_assert_contains('record=form.55', pg_visitors_period_field(visitors_record_test_period(), 'content', array('record' => 'form.55')), 'another period keeps the record');
}

function test_page_clicks_record_sums_of_a_window()
{
	$row = function ($day, $kind, $hits, $depth = 0) {
		return array('day' => $day, 'kind' => $kind, 'depth' => $depth, 'hits' => (string) $hits);
	};
	$sums = pg_page_clicks_record_sums(array(
		$row('2026-11-01', 'view', 50), $row('2026-11-02', 'view', 10), $row('2026-11-02', 'element', 3), $row('2026-11-02', 'other', 2),
		$row('2026-11-02', 'depth', 4, 10), $row('2026-11-03', 'depth', 1, 10), $row('2026-11-03', 'depth', 5, 2),
		$row('2026-11-03', 'rage', 2), $row('2026-11-03', 'dead', 1), $row('2026-11-03', 'left', 9), $row('2026-11-04', 'view', 70),
	), '2026-11-02', '2026-11-03');

	pg_assert_same(array(10, 5, 2, 1), array($sums['views'], $sums['clicks'], $sums['rage'], $sums['dead']), 'the window alone, others counted as clicks');
	pg_assert_same(array(10 => 5, 2 => 5), $sums['depths']);
	pg_assert_same(array('2026-11-02' => array('views' => 10, 'clicks' => 5)), $sums['days']);
}

function test_visitors_record_window_ends_at_its_last_hour()
{
	$row = function ($day, $hour, $page, $views) {
		return array('stat_date' => $day, 'stat_hour' => $hour, 'page_id' => $page, 'views' => $views);
	};
	$rows = array($row('2026-11-01', 9, 4, 5), $row('2026-11-02', 9, 4, 2), $row('2026-11-02', 9, 6, 1), $row('2026-11-02', 15, 6, 9), $row('2026-11-01', 1, 0, 99));
	$window = pg_visitors_record_window($rows, array('first' => '2026-11-02', 'last' => '2026-11-02', 'last_hour' => 12));

	pg_assert_same(3, $window['total']);
	pg_assert_same(3, $window['stats']['2026-11-02'][9]['visitors']);
	pg_assert_same(6, pg_visitors_record_page($rows), 'the page that showed it most, never page 0');
	pg_assert_same(0, pg_visitors_record_page(array()));
}

function test_visitors_record_series_put_views_and_clicks_together()
{
	$stats = array('2026-11-02' => array(9 => array('visitors' => 4, 'page_views' => 0)));
	$days = array('2026-11-02' => array('views' => 3, 'clicks' => 2));
	$rollup = pg_visitors_record_series($stats, $days, false, '2026-11-01', '2026-11-02', 'day');
	$device = pg_visitors_record_series($stats, $days, true, '2026-11-01', '2026-11-02', 'day');

	pg_assert_same(array(4, 2), array((int) $rollup['2026-11-02']['visits'], (int) $rollup['2026-11-02']['page_views']));
	pg_assert_same(3, (int) $device['2026-11-02']['visits'], 'by device the counter\'s views');
}

function test_visitors_record_most_clicked()
{
	$rows = pg_visitors_record_clicked(array(
		array('area' => 'main', 'role' => 'button', 'url' => '', 'label' => '<b>Get</b>', 'clicks' => '6'),
		array('area' => 'nav', 'role' => 'link', 'url' => '/c', 'label' => 'Contact', 'clicks' => '2'),
		array('area' => 'main', 'role' => 'link', 'url' => '/d', 'label' => '', 'clicks' => '1'),
	), 12);

	pg_assert_same(array(lang('button'), lang('menu'), lang('link'), ''), array_column($rows, 'kind'));
	pg_assert_same(array(6, 2, 1, 3), array_column($rows, 'value'), 'all others in the last row');
	pg_assert_same(lang('Other clicks'), $rows[3]['label']);
	pg_assert_same(pg_visitors_percent(50, 1), $rows[0]['share'], 'of every click');

	$bars = pg_visitors_card_bars($rows, 'Most clicked');
	pg_assert_true(strpos($bars, '<b>Get') === false, 'a label is text');
	pg_assert_contains('<small>· ' . h(lang('button')) . '</small>', $bars);
	pg_assert_same(array(), pg_visitors_record_clicked(array(), 0));
}

function test_visitors_record_scroll_depth_never_says_more_than_was_measured()
{
	$rows = pg_visitors_record_depth(array(2 => 10, 3 => 5, 7 => 5, 10 => 20));

	pg_assert_same(array('30', '25', '20', '20'), array_column($rows, 'figure'), 'a view at 20-29 % is not told as a quarter');
	pg_assert_same(pg_visitors_percent(50, 0), $rows[3]['share']);
	pg_assert_same(array(), pg_visitors_record_depth(array()), 'nothing without a measured view');
}

// The dashed line is the whole earlier day: only the figure beside it stops
// at the hour the period has reached.
function test_visitors_record_earlier_line_is_not_cut_at_this_hour()
{
	$row = function ($day, $hour, $views) {
		return array('stat_date' => $day, 'stat_hour' => $hour, 'page_id' => 4, 'views' => $views);
	};
	$period = visitors_record_test_period('today');
	$stats = pg_visitors_record_earlier(array($row('2026-11-15', 9, 5), $row('2026-11-15', 20, 7), $row('2026-11-16', 9, 3), $row('2026-11-14', 9, 8)), $period);
	$series = pg_visitors_record_series($stats, array(), false, $period['previous_from'], $period['previous_to'], $period['grain']);

	pg_assert_same(5, $series['2026-11-15 09:00']['visits']);
	pg_assert_same(7, $series['2026-11-15 20:00']['visits'], 'after the hour of now');
	pg_assert_same(24, count($series), 'the earlier day alone');
}

// Days nobody counted are no zeros: the counter is compared only when it was
// already running on the first day the record was viewed.
function test_visitors_record_counter_is_compared_from_its_start()
{
	$period = visitors_record_test_period();
	$views = array(array('stat_date' => '2026-10-20', 'views' => 4), array('stat_date' => '2026-09-19', 'views' => 9), array('stat_date' => '2026-11-02', 'views' => 5));
	$day = function ($day, $kind = 'view') {
		return array('day' => $day, 'kind' => $kind, 'depth' => 0, 'hits' => 1);
	};
	$asked = 0;
	$since = function ($first) use (&$asked) {
		return function () use ($first, &$asked) {
			$asked++;

			return $first;
		};
	};

	pg_assert_same('2026-10-17', $period['previous_to']);
	pg_assert_same(true, pg_visitors_record_counted_before($views, array($day('2026-09-19')), $period, $since('')), 'counted from its first viewed day');
	pg_assert_same(0, $asked, 'the record\'s own rows are enough');
	pg_assert_same(false, pg_visitors_record_counted_before($views, array($day('2026-10-14')), $period, $since('2026-10-14')), 'four counted days are not thirty');
	pg_assert_same(true, pg_visitors_record_counted_before($views, array($day('2026-10-14')), $period, $since('2026-08-01')), 'the page was counted, nobody measured came to the record');
	pg_assert_same(false, pg_visitors_record_counted_before($views, array($day('2026-10-14', 'element')), $period, $since('')), 'never counted');
	pg_assert_same(false, pg_visitors_record_counted_before(array(), array(), $period, $since('2026-08-01')), 'nothing before');
}

// The Clicks layer knows articles, products and their groups; of another
// form's record it would only say that it could not be shown.
function test_visitors_record_clicks_button_leads_to_a_record_the_layer_knows()
{
	pg_assert_same(true, pg_visitors_record_on_layer('form', true));
	pg_assert_same(false, pg_visitors_record_on_layer('form', false), 'another form\'s record');
	pg_assert_same(true, pg_visitors_record_on_layer('product', false));
	pg_assert_same(true, pg_visitors_record_on_layer('product_group', false));
}

// A name with one long word breaks: its column keeps to a phone's width.
function test_visitors_record_long_name_breaks_on_a_phone()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_visitors.src.css');

	pg_assert_true(preg_match('/#button_bar\.pg-visitors-record-head \.pg-title-screen \{\s*overflow-wrap: anywhere;/', $css) === 1);
}

function test_visitors_record_uncounted_days_have_no_line()
{
	$period = visitors_record_test_period('7d');
	$series = array('2026-11-15' => array('visits' => 3, 'page_views' => 2));
	$own = array('measures' => array('visits' => 'Views', 'page_views' => 'Clicks'));
	$lines = function ($previous) use ($period, $series, $own) {
		return substr_count(pg_visitors_overview_traffic($period, $series, $previous, $own), '"dashed":true');
	};

	pg_assert_same(2, $lines(pg_visitors_record_known($series, true, false)));
	pg_assert_same(1, $lines(pg_visitors_record_known($series, false, false)), 'the views alone: the clicks were not counted');
	pg_assert_same(0, $lines(pg_visitors_record_known($series, false, true)), 'by device the views are the counter\'s too');
}
