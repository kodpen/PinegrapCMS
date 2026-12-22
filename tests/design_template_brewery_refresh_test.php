<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Craft Brewery design template's features added in 2.1.0
 * (includes/design_templates/pinegrap-brewery.php): the home page's
 * Google reviews, the calendar page with its event page and their links,
 * and the features Publish switches on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

function test_brewery_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-brewery', 'google_reviews', 'home', lang('Google Reviews'));
}

// The calendar page places the calendar view, whose days open the calendar
// event page; both keep the editor's layout. The events page, the footer
// and the calendar link each other.
function test_brewery_calendar_pages()
{
	$tpl = _tpl_threads_tpl('pinegrap-brewery');
	$cal = $tpl['widgets']['calendar'];
	pg_assert_same('calendar_view', pg_sw_widget_kind($cal['config']), 'a calendar view');
	pg_assert_same('calendar', $cal['page'], 'on the calendar page');
	pg_assert_same('monthly', $cal['config']['default_view'], 'a month at a time');
	pg_assert_same('{{tab:calendar_event}}', $cal['config']['event_page_id'], 'events open the calendar event page');
	pg_assert_true(empty($cal['config']['calendar_ids']), 'every calendar of the site');
	pg_assert_true(trim($cal['config']['empty_message']) !== '', 'says when the month is empty');
	pg_assert_same('starter', $cal['tree'], 'the editor\'s layout');

	$ev = $tpl['widgets']['calendar_event'];
	pg_assert_same('calendar_event_view', pg_sw_widget_kind($ev['config']), 'a calendar event view');
	pg_assert_same('calendar_event', $ev['page'], 'on the calendar event page');
	pg_assert_same('starter', $ev['tree'], 'the editor\'s layout');

	$cal_page = _tpl_threads_page($tpl, 'calendar');
	$ev_page = _tpl_threads_page($tpl, 'calendar_event');
	pg_assert_same(array('calendar'), array_values(array_intersect(_tpl_threads_order($cal_page['tree']), array('calendar', 'calendar_event'))), 'the calendar page places the calendar');
	pg_assert_same(array('calendar_event'), array_values(array_intersect(_tpl_threads_order($ev_page['tree']), array('calendar', 'calendar_event'))), 'the event page places the event');
	pg_assert_false(isset($ev_page['sitemap']) ? (bool)$ev_page['sitemap'] : true, 'the event page is left out of the sitemap');
	pg_assert_contains('{{page:book_online}}', json_encode($cal_page['tree']), 'the calendar offers a private tasting');
	pg_assert_contains('{{page:events}}', json_encode($cal_page['tree']), 'and the events as a list');
	pg_assert_contains('"_fx"', json_encode($cal_page['tree']), 'the new page moves');
	pg_assert_contains('{{page:calendar}}', json_encode(_tpl_threads_page($tpl, 'events')['tree']), 'the events page links the calendar');
	pg_assert_contains('{{page:calendar}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the calendar');
}

function test_brewery_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-brewery');
	pg_assert_same(array('forms', 'calendars', 'commerce', 'maps', 'tickets'), pg_design_template_features($tpl), 'Publish switches on what the pages use');
	pg_assert_true(version_compare($tpl['version'], '2.2.0', '>='), 'the version is raised');
	$events = $tpl['events']['items'];
	pg_assert_same(4, count($events), 'four sample events for the calendar');
	foreach ($events as $n => $e) pg_assert_true($e['day'] > 0, "sample event $n is to come");
}
