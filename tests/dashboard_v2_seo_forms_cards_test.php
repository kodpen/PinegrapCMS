<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's SEO health and Form submissions cards
 * (includes/dashboard/v2/cards/seo.php and forms.php, their renderers in
 * assets/js/pg_dash_cards_content.js): the list entries, the gates (staff
 * for SEO; Submitted Forms' own access, a user's folders only, not offered
 * with the module off or before the SEO columns), the rows each hands its
 * renderer and their bound, the period, and the reads. The reads themselves
 * need the database and are not run here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/gallery.php');

foreach (array('seo', 'forms') as $dashboard_v2_sf_id) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_sf_id . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_sf_id . '.php');
	}
}

// Both cards are in the list, built, narrow, in the Content category and
// the gallery; SEO health has no period and the gauge sketch, Form
// submissions Last 7 Days and the bars.
function test_dashboard_v2_seo_forms_cards_registered()
{
	$cards = pg_dashboard_v2_cards();
	$gallery = pg_dashboard_v2_gallery_cards();
	$expect = array(
		'seo'   => array('gate' => 'seo', 'period' => null, 'sketch' => 'gauge', 'icon' => 'bi-clipboard2-pulse'),
		'forms' => array('gate' => 'submitted_forms', 'period' => 1, 'sketch' => 'bars', 'icon' => 'bi-ui-checks'),
	);

	foreach ($expect as $id => $want) {
		pg_assert_true(isset($cards[$id]), $id);
		pg_assert_true($cards[$id]['built'], $id . ' built');
		pg_assert_same($want['gate'], $cards[$id]['gate'], $id . ' gate');
		pg_assert_same('content', $cards[$id]['category'], $id . ' category');
		pg_assert_same('S', $cards[$id]['width'], $id . ' narrow');
		pg_assert_same($want['period'], $cards[$id]['period'], $id . ' period');
		pg_assert_same(false, $cards[$id]['compare'], $id . ' no compare');
		pg_assert_same($want['icon'], $cards[$id]['icon'], $id . ' icon');
		pg_assert_true(in_array($want['gate'], pg_dashboard_v2_gates(), true), $id . ' a known gate');
		pg_assert_same($want['sketch'], $gallery[$id]['sketch'], $id . ' sketch');
		pg_assert_same(1, $gallery[$id]['new'], $id . ' new');
		pg_assert_true(function_exists('pg_dashboard_v2_card_' . $id), $id . ' function');
	}
}

// SEO health: staff only, once the SEO columns are there.
function test_dashboard_v2_seo_gate()
{
	pg_assert_true(pg_dashboard_v2_seo_gate(0, true), 'administrator');
	pg_assert_true(pg_dashboard_v2_seo_gate(1, true), 'designer');
	pg_assert_true(pg_dashboard_v2_seo_gate(2, true), 'manager');
	pg_assert_false(pg_dashboard_v2_seo_gate(3, true), 'a user: their Pages list is cut to their folders');
	pg_assert_false(pg_dashboard_v2_seo_gate(0, false), 'not offered before the SEO columns');

	$member = array('id' => 9, 'role' => 3, 'manage_visitors' => 1, 'manage_forms' => 1);
	pg_assert_false(pg_dashboard_v2_gate('seo', $member), 'a user with other rights');
	pg_assert_same('denied', pg_dashboard_v2_card_seo($member, null, 0)['status'], 'the card refuses them');
}

// Form submissions: Submitted Forms' access, with the Forms module on.
function test_dashboard_v2_forms_gate()
{
	pg_assert_true(pg_dashboard_v2_forms_gate(2, false, true), 'manager');
	pg_assert_true(pg_dashboard_v2_forms_gate(3, true, true), 'a user who manages forms');
	pg_assert_false(pg_dashboard_v2_forms_gate(3, false, true), 'a user without the right');
	pg_assert_false(pg_dashboard_v2_forms_gate(0, true, false), 'the module off: not offered');

	$member = array('id' => 9, 'role' => 3, 'manage_visitors' => 0, 'manage_forms' => 0);
	pg_assert_false(pg_dashboard_v2_gate('submitted_forms', $member), 'no forms right');
	pg_assert_same('denied', pg_dashboard_v2_card_forms($member, 1, 0)['status'], 'the card refuses them');
}

// The SEO rows: the filters with a count, in the drawing's order, each with
// the Pages filter it opens; never more than five.
function test_dashboard_v2_seo_rows()
{
	$summary = array(
		'in_sitemap' => 40, 'sitemap_no_title' => 4, 'sitemap_no_description' => 12, 'in_search' => 30,
		'search_weak_keywords' => 9, 'not_calculated' => 6, 'no_h1' => 0, 'img_no_alt' => 27,
	);
	$rows = pg_dashboard_v2_seo_rows($summary);

	pg_assert_same(array('sitemap_no_description', 'sitemap_no_title', 'img_no_alt', 'not_calculated'), array_column($rows, 'key'), 'counts above 0, in order');
	pg_assert_same(array('key', 'count', 'filter'), array_keys($rows[0]), 'shape');
	pg_assert_same(12, $rows[0]['count']);
	pg_assert_same('seo_sitemap_no_description', $rows[0]['filter']);

	$all = pg_dashboard_v2_seo_rows(array_fill_keys(array_keys($summary), 3));
	pg_assert_same(array('seo_sitemap_no_description', 'seo_sitemap_no_title', 'seo_no_h1', 'seo_img_no_alt', 'seo_not_calculated'), array_column($all, 'filter'), 'the five Pages filters');
	pg_assert_same(array(), pg_dashboard_v2_seo_rows(pg_seo_pages_summary(array())), 'nothing missing');
}

// The average reads the scored pages only: never scored or marked stale
// pages are what "Not scored or out of date" counts.
function test_dashboard_v2_seo_average()
{
	$page = function ($score, $checked, $current) {
		return array('seo_score' => $score, 'seo_checked_at' => $checked, 'seo_analysis_current' => $current, 'seo_flags' => 0, 'sitemap' => 0, 'page_search' => 0, 'public' => true);
	};
	$rows = array($page(80, 100, '1'), $page(67, 100, '1'), $page(10, 0, '1'), $page(20, 100, '0'));

	pg_assert_same(array('average' => 74, 'scored' => 2, 'critical' => 0), pg_seo_pages_average($rows));
	pg_assert_same(2, pg_seo_pages_summary($rows)['not_calculated'], 'the others are not scored');
	pg_assert_same(array('average' => null, 'scored' => 0, 'critical' => 0), pg_seo_pages_average(array()), 'none scored');
	pg_assert_same(null, pg_seo_pages_average(array($page(10, 0, '1'), $page(20, 100, '0')))['average'], 'only unscored and stale pages: no average, not 0');
}

// Critical: the scored pages and records under 30; a stale or never scored
// page is not counted, whatever its stored score.
function test_dashboard_v2_seo_average_counts_critical()
{
	$page = function ($score, $checked, $current) {
		return array('seo_score' => $score, 'seo_checked_at' => $checked, 'seo_analysis_current' => $current, 'public' => true);
	};
	$record = array('seo_score' => '12', 'seo_checked_at' => '500', 'page_id' => '7');
	$rows = array($page(29, 100, '1'), $page(30, 100, '1'), $page(5, 0, '1'), $page(5, 100, '0'), $record);

	pg_assert_same(array('average' => 24, 'scored' => 3, 'critical' => 2), pg_seo_pages_average($rows));
	pg_assert_same(30, PG_SEO_CRITICAL_SCORE);
}

// The card and the greeting's Average SEO score tile read one function, over
// the Pages screen's rows and the scored records.
function test_dashboard_v2_seo_card_and_tile_share_the_read()
{
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/seo.php');
	pg_assert_contains('pg_seo_site_score()', $card);

	$figures = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');
	$start = strpos($figures, 'function pg_dashboard_v2_figure_raw(');
	pg_assert_true($start !== false);
	$raw = substr($figures, $start);
	pg_assert_contains('pg_seo_site_score()', $raw);
	pg_assert_true(strpos($raw, 'FROM page WHERE seo_analysis_current') === false, 'no own read of page');

	$record = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');
	$start = strpos($record, 'function pg_seo_site_score()');
	pg_assert_true($start !== false);
	$read = substr($record, $start, 600);
	pg_assert_contains('pg_seo_pages_summary_rows()', $read);
	pg_assert_contains('pg_seo_record_summary()', $read);
	pg_assert_contains("pg_seo_pages_average(array_merge(\$pages, \$records['rows']))", $read);
}

// The forms rows: most first, five at most, named as Submitted Forms names
// them.
function test_dashboard_v2_forms_rows()
{
	$groups = array();
	foreach (array(41, 28, 17, 9, 4, 2, 1) as $i => $count) {
		$groups[] = array('page_id' => (string) (10 + $i), 'submissions' => (string) $count);
	}
	$names = array(
		10 => array('form_name' => 'Contact', 'page_name' => 'contact-us'),
		11 => array('form_name' => '', 'page_name' => 'quote-request'),
	);

	$rows = pg_dashboard_v2_forms_rows($groups, $names);

	pg_assert_same(5, count($rows), 'five rows');
	pg_assert_same(5, PG_DASHBOARD_V2_FORMS_ROWS);
	pg_assert_same(array('page_id', 'page_ids', 'name', 'submissions', 'content'), array_keys($rows[0]), 'shape');
	pg_assert_same(false, $rows[0]['content'], 'a form without the flag');
	pg_assert_same('Contact', $rows[0]['name'], 'the form name');
	pg_assert_same('quote-request', $rows[1]['name'], 'else the page name');
	pg_assert_same('Custom Form', $rows[2]['name'], 'a form whose page is gone');
	pg_assert_same(41, $rows[0]['submissions']);
	pg_assert_same(10, $rows[0]['page_id']);
	pg_assert_same(array(), pg_dashboard_v2_forms_rows(array(), array()), 'nothing submitted');
}

// A content form (the blog, a collection) keeps its count and goes after the
// forms that may wait for a reply, even with more submissions.
function test_dashboard_v2_forms_rows_content_last()
{
	$groups = array(
		array('page_id' => '20', 'submissions' => '90', 'content' => '1'),
		array('page_id' => '21', 'submissions' => '12', 'content' => '0'),
		array('page_id' => '22', 'submissions' => '7', 'content' => '1'),
		array('page_id' => '23', 'submissions' => '3', 'content' => '0'),
	);
	$names = array(20 => array('form_name' => 'Blog', 'page_name' => 'blog'));

	$rows = pg_dashboard_v2_forms_rows($groups, $names);

	pg_assert_same(array(21, 23, 20, 22), array_column($rows, 'page_id'), 'waiting forms first, content after, each by count');
	pg_assert_same(90, $rows[2]['submissions'], 'the blog keeps its count');
	pg_assert_same(true, $rows[2]['content'], 'marked as content');
	pg_assert_same(false, $rows[0]['content'], 'a contact form is not');
}

// The period from its first midnight to tomorrow's, and the period before
// as long.
function test_dashboard_v2_forms_window()
{
	$midnight = mktime(0, 0, 0, 6, 15, 2026);
	$week = pg_dashboard_v2_forms_window(1, $midnight);

	pg_assert_same(mktime(0, 0, 0, 6, 9, 2026), $week['from'], 'seven days, today included');
	pg_assert_same(mktime(0, 0, 0, 6, 16, 2026), $week['to'], 'until tomorrow');
	pg_assert_same(mktime(0, 0, 0, 6, 2, 2026), $week['before'], 'the week before');
	pg_assert_same(array($midnight, mktime(0, 0, 0, 6, 14, 2026)), array(pg_dashboard_v2_forms_window(0, $midnight)['from'], pg_dashboard_v2_forms_window(0, $midnight)['before']), 'today and yesterday');
	pg_assert_same(30, pg_dashboard_v2_forms_window(2, $midnight)['days']);
	pg_assert_same(7, pg_dashboard_v2_forms_window(9, $midnight)['days'], 'an unknown period is the week');
}

// The reads: the forms card counts through the list's folder rule, by
// submission date, five forms by name; the waiting count is the list's; the SEO card
// reads the Pages screen's rows.
function test_dashboard_v2_seo_forms_cards_reads()
{
	$forms = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/forms.php');
	pg_assert_contains('pg_submitted_form_list_access($user)', $forms, 'a user sees their folders\' forms only');
	pg_assert_contains("\$access['sql']", $forms, 'the folder rule in the counts');
	pg_assert_contains('forms.submitted_timestamp', $forms, 'by submission date');
	pg_assert_contains('pg_dashboard_v2_forms_rows($groups, $names)', $forms, 'five forms, by name');
	pg_assert_contains('pg_submitted_form_list_waiting($user, $now)', $forms, 'the waiting count');

	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/seo.php');
	pg_assert_contains('pg_seo_pages_summary_rows()', $seo, 'the Pages screen\'s rows');
	pg_assert_contains('pg_seo_pages_summary($pages)', $seo, 'its counts');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_content.js');
	pg_assert_contains('pgDash.renderers.seo', $script);
	pg_assert_contains('pgDash.renderers.forms', $script);
	pg_assert_false(strpos($script, 'innerHTML') !== false, 'form names as text');
}

// The Form submissions card's bar rows share one set of columns: a row
// whose figure carries the "Content" tag keeps the same bar track as the
// others, so its bar is as long as its count says.
function test_dashboard_v2_forms_card_rows_share_columns()
{
	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_dash.src.css');

	pg_assert_true(preg_match('/\.pg-dash-cardbox\[data-card="forms"\] \.pg-dash-rows-list \{[^}]*display: grid;[^}]*grid-template-columns: minmax\(0, 6\.5rem\) minmax\(2\.5rem, 1fr\) auto;/', $css) === 1, 'one grid for the list');
	pg_assert_true(preg_match('/\.pg-dash-cardbox\[data-card="forms"\] \.pg-dash-row \{[^}]*grid-column: 1 \/ -1;[^}]*grid-template-columns: subgrid;/', $css) === 1, 'rows on its columns');
}
