<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the pages section of the Visitors overview
 * (includes/fn/visitor_pages.php): an address of the other scheme under a
 * domain property, the Google window before the first downloaded day, a
 * period with no Google day in it, an unknown sort column, and the Google
 * columns' heading of a window clipped to the first downloaded day.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/pages.php');

function test_visitors_pages_hunt_other_scheme_is_one_page()
{
	// A domain property downloads both http and https addresses of the
	// site's host; both are the site's page.
	$site = 'https://www.example.com/';

	pg_assert_same('/about-us', pg_visitor_pages_google_path('http://www.example.com/about-us', $site), 'http under an https site');
	pg_assert_same('/about-us', pg_visitor_pages_google_path('https://www.example.com/about-us', $site));
	pg_assert_same('/about-us', pg_visitor_pages_google_path('https://www.example.com/about-us', 'http://www.example.com/'), 'https under an http site');
	pg_assert_same('/about-us', pg_visitor_pages_google_path('http://www.example.com/site/about-us', 'https://www.example.com/site/'), 'a site in a sub-folder');
	pg_assert_same('/blog-post?r=AB12', pg_visitor_pages_google_path('http://www.example.com/blog-post?r=AB12', $site), 'the query is kept');

	// Another host is never the site's page.
	pg_assert_same('shop.example.com/about-us', pg_visitor_pages_google_path('http://shop.example.com/about-us', $site), 'another host');

	$google = array(
		array('name' => 'https://www.example.com/about-us', 'clicks' => 10, 'impressions' => 100, 'position' => 4.0),
		array('name' => 'http://www.example.com/about-us', 'clicks' => 2, 'impressions' => 100, 'position' => 8.0),
		array('name' => 'http://www.example.com/', 'clicks' => 1, 'impressions' => 10, 'position' => 2.0),
	);
	$landing = array(array('value' => 'about-us', 'visits' => 30));

	$rows = pg_visitor_pages_join($google, $landing, array(), array(), $site, array('home'));

	pg_assert_same(array('about-us', ''), array_map('strval', array_keys($rows)), 'one row per page');
	pg_assert_same(12, $rows['about-us']['clicks'], 'both schemes add up');
	pg_assert_same(6.0, $rows['about-us']['position'], 'position weighted by impressions');
	pg_assert_same(0.06, $rows['about-us']['ctr']);
	pg_assert_same(1, $rows['']['clicks'], 'the http root is the home page');
}

function test_visitors_pages_hunt_window_starts_on_the_first_downloaded_day()
{
	// A year asked, figures from 2026-09-14 to 2026-12-16.
	$window = pg_visitor_pages_window_of('2026-12-19', 365, '2026-12-16', '2026-09-14');

	pg_assert_same('2026-09-14', $window['from'], 'no day before the first download');
	pg_assert_same('2026-12-16', $window['to'], 'ends on the latest day');

	$window = pg_visitor_pages_window_of('2026-12-10', 7, '2026-12-16', '2026-09-14');

	pg_assert_same('2026-12-04', $window['from'], 'a past period inside the download');
	pg_assert_same('2026-12-10', $window['to']);

	$window = pg_visitor_pages_window_of('2026-12-19', 30, '', '');

	pg_assert_same('2026-11-20', $window['from'], 'nothing downloaded: the period itself');
	pg_assert_same('2026-12-19', $window['to']);
}

function test_visitors_pages_hunt_window_before_the_first_downloaded_day()
{
	// Figures from 2026-09-10 to 2026-12-16; November 2025 is before them.
	$window = pg_visitor_pages_window_of('2025-11-30', 30, '2026-12-16', '2026-09-10');

	pg_assert_same(false, $window['google'], 'a period before the download has no Google day');
	pg_assert_same('2025-11-01', $window['from'], 'the period itself');
	pg_assert_same('2025-11-30', $window['to']);

	$window = pg_visitor_pages_window_of('2026-09-10', 30, '2026-12-16', '2026-09-10');

	pg_assert_same(true, $window['google'], 'ending on the first downloaded day');
	pg_assert_same('2026-09-10', $window['from'], 'one Google day');
	pg_assert_same('2026-09-10', $window['to']);

	$window = pg_visitor_pages_window_of('2026-09-20', 30, '2026-12-16', '2026-09-10');

	pg_assert_same(true, $window['google'], 'a period that overlaps the download');
	pg_assert_same('2026-09-10', $window['from'], 'still clipped to the first day');
	pg_assert_same('2026-09-20', $window['to']);

	$window = pg_visitor_pages_window_of('2026-12-19', 30, '', '');

	pg_assert_same('2026-11-20', $window['from'], 'not linked: the period itself');
	pg_assert_same('2026-12-19', $window['to']);
}

function test_visitors_pages_hunt_sort_by_an_unknown_column()
{
	$rows = array(
		'a' => array('key' => 'a', 'clicks' => 5, 'visits' => 1, 'score' => null),
		'b' => array('key' => 'b', 'clicks' => null, 'visits' => 9, 'score' => 40),
	);

	pg_assert_same(array('b', 'a'), array_keys(pg_visitor_pages_sort($rows, 'nonsense')), 'visits first');
}

function test_visitors_pages_hunt_window_says_when_it_is_clipped()
{
	$window = pg_visitor_pages_window_of('2026-12-19', 365, '2026-12-18', '2026-03-03');

	pg_assert_same(true, $window['clipped'], 'a year asked, figures from March');

	$window = pg_visitor_pages_window_of('2026-12-19', 7, '2026-12-18', '2026-03-03');

	pg_assert_same(false, $window['clipped'], 'a week inside the download');

	// Ending on the latest published day is Google's usual lag, not a clip.
	pg_assert_same('2026-12-18', $window['to']);

	$window = pg_visitor_pages_window_of('2025-11-30', 30, '2026-12-18', '2026-03-03');

	pg_assert_same(false, $window['clipped'], 'no Google day: nothing to clip');
}

function test_visitors_pages_hunt_clipped_heading_names_its_days()
{
	$window = pg_visitor_pages_window_of('2026-12-19', 365, '2026-12-18', '2026-03-03');

	pg_assert_same('Google · 3 Mar – 18 Dec 2026', pg_visitor_pages_google_heading($window, 'day_month'), 'day before month');
	pg_assert_same('Google · Mar 3 – Dec 18, 2026', pg_visitor_pages_google_heading($window, 'month_day'), 'month before day');

	$window = pg_visitor_pages_window_of('2026-02-10', 365, '2026-12-18', '2025-03-03');

	pg_assert_same('Google · 3 Mar 2025 – 10 Feb 2026', pg_visitor_pages_google_heading($window, 'day_month'), 'across a year');
}

function test_visitors_pages_hunt_unclipped_heading_stays_as_it_is()
{
	$window = pg_visitor_pages_window_of('2026-12-19', 7, '2026-12-18', '2026-03-03');

	pg_assert_same('', pg_visitor_pages_google_heading($window, 'day_month'), 'no heading over the columns');

	$window = pg_visitor_pages_window_of('2025-11-30', 30, '2026-12-18', '2026-03-03');

	pg_assert_same('', pg_visitor_pages_google_heading($window, 'day_month'), 'no Google columns at all');

	$row = array('key' => 'about', 'impressions' => 10, 'clicks' => 2, 'ctr' => 0.2, 'position' => 3.0, 'visits' => 4, 'page_views' => 6, 'forms' => 0, 'orders' => 0, 'score' => null, 'page_id' => 0);
	$html = pg_visitors_pages_table(array('about' => $row), true, false, 'https://example.com/');

	pg_assert_same(1, substr_count($html, '<tr><th scope="col"'), 'one heading row, as before');
	pg_assert_same(false, strpos($html, 'colgroup'), 'no group heading');
}

function test_visitors_pages_hunt_clipped_heading_in_turkish()
{
	$window = pg_visitor_pages_window_of('2026-12-19', 365, '2026-12-18', '2026-03-03');

	$heading = pg_tr_hold_language('tr', function () use ($window) {
		return pg_visitor_pages_google_heading($window, 'day_month');
	});

	pg_assert_same('Google · 3 Mar – 18 Ara 2026', $heading, 'Turkish month names');
}

function test_visitors_pages_hunt_table_carries_the_heading()
{
	$row = array('key' => 'about', 'impressions' => 10, 'clicks' => 2, 'ctr' => 0.2, 'position' => 3.0, 'visits' => 4, 'page_views' => 6, 'forms' => 0, 'orders' => 0, 'score' => null, 'page_id' => 0);
	$html = pg_visitors_pages_table(array('about' => $row), true, true, 'https://example.com/', 'Google · 3 Mar – 18 Dec 2026');

	pg_assert_contains('<th scope="colgroup" colspan="4"', $html, 'over the four Google columns');
	pg_assert_contains('>Google · 3 Mar – 18 Dec 2026</th>', $html, 'the heading as text, as a copy of the table takes it');

	// The Page column before it and the six site columns after it.
	pg_assert_contains('<td colspan="1"></td>', $html);
	pg_assert_contains('<td colspan="5"></td>', $html);

	$html = pg_visitors_pages_table(array('about' => $row), true, false, 'https://example.com/', '<b>');

	pg_assert_contains('&lt;b&gt;', $html, 'escaped');
	pg_assert_contains('<td colspan="4"></td>', $html, 'without the orders column');
}
