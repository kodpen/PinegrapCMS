<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Staff who browse as a customer ("Log in as this user", or a ghost
 * session): no Google tag, no script marked for the cookie notice and none
 * of the site's own statistics runs, while the page they see and the notice
 * stay as they are. A visitor, a customer on their own and a panel user on
 * their own site are counted as before. The places run in
 * tests/helpers/staff_session_tags_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What each place did in one kind of session; null when it did not run.
function staff_session_tags_ran($who, $notice = true)
{
	static $kept = array();

	$key = $who . ($notice ? '' : ' without the notice');

	if (!array_key_exists($key, $kept)) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/staff_session_tags_run.php')
			. ' ' . escapeshellarg($who) . ' ' . ($notice ? '1' : '0') . ' 2>&1', $lines);
		$kept[$key] = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($kept[$key]), $key . ': ' . implode("\n", $lines));
	}

	return $kept[$key];
}

// One place in the sessions of staff, and in those that go on as before.
function staff_session_tags_check($place, $quiet, $counted)
{
	foreach (array('staff', 'ghost') as $who) {
		pg_assert_same($quiet, staff_session_tags_ran($who)[$place], $who);
	}

	foreach (array('visitor', 'member') as $who) {
		pg_assert_same($counted, staff_session_tags_ran($who)[$place], $who);
	}
}

function test_staff_session_tags_no_google_tag()
{
	staff_session_tags_check('google_tag', false, true);
	pg_assert_false(staff_session_tags_ran('staff', false)['google_tag'], 'the notice off');
}

function test_staff_session_tags_no_google_purchase()
{
	staff_session_tags_check('google_purchase', false, true);
}

function test_staff_session_tags_no_marked_script()
{
	foreach (array(true, false) as $notice) {
		foreach (array('staff', 'ghost') as $who) {
			$scripts = staff_session_tags_ran($who, $notice)['marked_scripts'];

			pg_assert_false($scripts['held'], $who . ': a held pixel never starts');
			pg_assert_false($scripts['to_run'], $who . ': one marked but written to run too');
		}

		$scripts = staff_session_tags_ran('visitor', $notice)['marked_scripts'];

		pg_assert_true($scripts['held'] && $scripts['to_run'], 'a visitor gets both');
	}
}

// Google tags the site pasted start as denied, whatever the browser stored.
function test_staff_session_tags_google_default_is_denied()
{
	pg_assert_true(staff_session_tags_ran('staff')['marked_scripts']['denied'], 'staff');
	pg_assert_false(staff_session_tags_ran('visitor')['marked_scripts']['denied'], 'a visitor who said yes');
	pg_assert_false(staff_session_tags_ran('staff', false)['marked_scripts']['mark'], 'nothing of the mark is left without the notice');
}

function test_staff_session_tags_page_and_notice_stay()
{
	$staff = staff_session_tags_ran('staff')['marked_scripts'];

	foreach (array('notice', 'listed', 'unmarked', 'player', 'text') as $part) {
		pg_assert_true($staff[$part], $part);
	}
}

function test_staff_session_tags_no_visitor_row()
{
	staff_session_tags_check('visitor_row', array(), array('visitors', 'visitor_stats_hourly'));
}

function test_staff_session_tags_no_page_view()
{
	staff_session_tags_check('page_view', array(), array('visitor_content_hourly', 'visitor_stats_hourly', 'visitors'));
}

function test_staff_session_tags_no_site_search()
{
	staff_session_tags_check('site_search', array(), array('site_search_daily'));
	staff_session_tags_check('site_search_click', array(), array('site_search_daily'));
}

function test_staff_session_tags_no_popup_count()
{
	staff_session_tags_check('popup', false, true);
}

function test_staff_session_tags_no_page_speed()
{
	staff_session_tags_check('page_speed', false, true);
}

function test_staff_session_tags_no_experiment()
{
	staff_session_tags_check('experiment_served', false, true);
	staff_session_tags_check('experiment_goal', array(), array('experiment_hourly'));
}

function test_staff_session_tags_no_article_view()
{
	staff_session_tags_check('article_view', false, true);
}

// Signed in as themselves, a panel user is counted where they were before.
function test_staff_session_tags_panel_user_as_before()
{
	$panel = staff_session_tags_ran('panel');

	foreach (array('google_tag', 'google_purchase', 'article_view') as $place) {
		pg_assert_true($panel[$place], $place);
	}

	pg_assert_same(array('visitors', 'visitor_stats_hourly'), $panel['visitor_row'], 'a visit');
	pg_assert_same(array('visitor_content_hourly', 'visitor_stats_hourly', 'visitors'), $panel['page_view'], 'a page view');
}

// A staff session's page is not kept for visitors, and such a session is
// marked, so the router draws its pages anew instead of answering a copy.
function test_staff_session_tags_page_is_never_shared()
{
	foreach (array('logged_in_as_different_user', 'ghost') as $flag) {
		pg_assert_false(pg_page_cache_session_anonymous(array('software' => array($flag => true))), $flag);
	}

	pg_assert_same('marker', pg_page_cache_serve_check(array('ttl' => 60, 'file' => true, 'generation_known' => true, 'method' => 'GET', 'uri' => '/about',
		'host' => 'example.com', 'hostname' => 'example.com', 'cookies' => array(PG_PAGE_CACHE_MARKER => '1'))), 'no copy is answered');
}
