<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Music Artist design template's features added in 2.1.0
 * (includes/design_templates/pinegrap-music.php): the show calendar with
 * its event page and their links, the fans' star ratings on a release,
 * the home page's Google reviews, and the features Publish switches on.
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

function test_music_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-music', 'google_reviews', 'home', lang('Google Reviews'));
}

// The calendar page places the calendar view, whose days open the calendar
// event page with its reservation form; both keep the editor's layout. The
// tour, the footer and the calendar link each other.
function test_music_calendar_pages()
{
	$tpl = _tpl_threads_tpl('pinegrap-music');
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
	pg_assert_same('starter', $ev['tree'], 'the starter, with its reservation form');

	$cal_page = _tpl_threads_page($tpl, 'calendar');
	$ev_page = _tpl_threads_page($tpl, 'calendar_event');
	pg_assert_same(array('calendar'), array_values(array_intersect(_tpl_threads_order($cal_page['tree']), array('calendar', 'calendar_event'))), 'the calendar page places the calendar');
	pg_assert_same(array('calendar_event'), array_values(array_intersect(_tpl_threads_order($ev_page['tree']), array('calendar', 'calendar_event'))), 'the event page places the event');
	pg_assert_false(isset($ev_page['sitemap']) ? (bool)$ev_page['sitemap'] : true, 'the event page is left out of the sitemap');
	pg_assert_false(isset($cal_page['requires']) || isset($ev_page['requires']), 'both stand without the shop');
	pg_assert_contains('"_fx"', json_encode($cal_page['tree']), 'the calendar page moves');
	pg_assert_contains('"_fx"', json_encode($ev_page['tree']), 'the event page moves');
	pg_assert_contains('{{page:calendar}}', json_encode($ev_page['tree']), 'the event page leads back to the month');
	pg_assert_contains('{{page:tour}}', json_encode($cal_page['tree']), 'the calendar leads to the tour dates');
	pg_assert_contains('{{page:calendar}}', json_encode(_tpl_threads_page($tpl, 'tour')['tree']), 'the tour links the calendar');
	pg_assert_contains('{{page:calendar}}', json_encode($tpl['shared']['footer']['tree']), 'the footer links the calendar');
}

// The fans give a release stars beside their words; the thread draws the
// stars and the star input.
function test_music_release_ratings()
{
	$tpl = _tpl_threads_tpl('pinegrap-music');
	$release = _tpl_threads_page($tpl, 'release');
	pg_assert_true(!empty($release['comments']['rating']), 'a release takes stars');
	pg_assert_true(!empty($release['comments']['login']), 'from signed-in fans');
	$tree = json_encode($tpl['widgets']['release_comments']['tree']);
	pg_assert_contains('comment_has_rating', $tree, 'a comment shows its stars');
	pg_assert_contains('comment_rating_input', $tree, 'the form asks for stars');
}

function test_music_features_and_version()
{
	$tpl = _tpl_threads_tpl('pinegrap-music');
	pg_assert_same(array('forms', 'calendars', 'commerce', 'tickets'), pg_design_template_features($tpl), 'Publish switches on the forms, the calendars, the shop and the tickets');
	pg_assert_true(version_compare($tpl['version'], '2.1.0', '>='), 'the version is raised');
}
