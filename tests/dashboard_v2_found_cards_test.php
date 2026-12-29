<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Site search and Not found (404) cards
 * (includes/dashboard/v2/cards/sitesearch.php and notfound.php, their
 * renderers in assets/js/pg_dash_cards_visitors.js): the list entries,
 * the gates (the screens' own access, not offered before the tables
 * exist), the rows each hands its renderer and their bound, and the reads.
 * The reads themselves need the database and are not run here.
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

foreach (array('sitesearch', 'notfound') as $dashboard_v2_found_id) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_found_id . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_found_id . '.php');
	}
}

// Both cards are in the list, built, narrow, in the Visitors category and
// the gallery, behind their own gates; Site search has a period (Last 7
// Days) and no compare, Not found none.
function test_dashboard_v2_found_cards_registered()
{
	$cards = pg_dashboard_v2_cards();
	$gallery = pg_dashboard_v2_gallery_cards();

	foreach (array('sitesearch' => 1, 'notfound' => null) as $id => $period) {
		pg_assert_true(isset($cards[$id]), $id);
		pg_assert_true($cards[$id]['built'], $id . ' built');
		pg_assert_same($id, $cards[$id]['gate'], $id . ' gate');
		pg_assert_same('visitors', $cards[$id]['category'], $id . ' category');
		pg_assert_same('S', $cards[$id]['width'], $id . ' narrow');
		pg_assert_same($period, $cards[$id]['period'], $id . ' period');
		pg_assert_same(false, $cards[$id]['compare'], $id . ' no compare');
		pg_assert_true(in_array($id, pg_dashboard_v2_gates(), true), $id . ' a known gate');
		pg_assert_same('rows', $gallery[$id]['sketch'], $id . ' sketch');
		pg_assert_same(1, $gallery[$id]['new'], $id . ' new');
		pg_assert_true(function_exists('pg_dashboard_v2_card_' . $id), $id . ' function');
	}

	pg_assert_same('bi-sign-dead-end', $cards['notfound']['icon'], 'the 404 log\'s icon');
}

// Site search: whoever may open the Visitors screen, once site_search_daily
// is there.
function test_dashboard_v2_sitesearch_gate()
{
	pg_assert_true(pg_dashboard_v2_sitesearch_gate(true, true), 'visitors access and the table');
	pg_assert_false(pg_dashboard_v2_sitesearch_gate(false, true), 'no Visitors access');
	pg_assert_false(pg_dashboard_v2_sitesearch_gate(true, false), 'not offered before the table');

	// A role 3 without the Visitors right never reaches the table check.
	pg_assert_false(pg_dashboard_v2_gate('sitesearch', array('id' => 9, 'role' => 3, 'manage_visitors' => 0)), 'a user without the right');
	pg_assert_same(false, pg_dashboard_v2_card_sitesearch(array('id' => 9, 'role' => 3, 'manage_visitors' => 0), 1, 0)['status'] === 'success', 'the card refuses them');
}

// Not found (404): the 404 log's gate (managers and up), once the log's
// table is there.
function test_dashboard_v2_notfound_gate()
{
	pg_assert_true(pg_dashboard_v2_notfound_gate(0, true), 'administrator');
	pg_assert_true(pg_dashboard_v2_notfound_gate(2, true), 'manager');
	pg_assert_false(pg_dashboard_v2_notfound_gate(3, true), 'user');
	pg_assert_false(pg_dashboard_v2_notfound_gate(1, false), 'not offered before the table');

	$member = array('id' => 9, 'role' => 3, 'manage_visitors' => 1);
	pg_assert_false(pg_dashboard_v2_gate('notfound', $member), 'the Visitors right is not the log\'s');
	pg_assert_same('denied', pg_dashboard_v2_card_notfound($member, 0, 0)['status'], 'the card refuses them');
}

// The terms: three most searched, then the ones that found nothing, then the
// next most searched; never more than five, never twice.
function test_dashboard_v2_sitesearch_rows()
{
	$term = function ($term, $searches, $zero) {
		return array('term' => $term, 'searches' => $searches, 'zero_results' => $zero, 'clicks' => 0);
	};
	$top = array($term('delivery', 64, 0), $term('return', 41, 2), $term('gift wrap', 30, 30), $term('oak', 20, 0), $term('pine', 18, 0), $term('ash', 9, 0));
	$zero = array($term('gift wrap', 30, 30), $term('teak', 6, 6), $term('elm', 4, 4), $term('fir', 3, 3));

	$rows = pg_dashboard_v2_sitesearch_rows($top, $zero);

	pg_assert_same(array('delivery', 'return', 'gift wrap', 'teak', 'elm'), array_column($rows, 'term'), 'top three, then found nothing');
	pg_assert_same(array(false, false, true, true, true), array_column($rows, 'nothing'), 'marked');
	pg_assert_same(64, $rows[0]['searches'], 'searches as a number');
	pg_assert_same(array('term', 'searches', 'zero_results', 'nothing'), array_keys($rows[0]), 'shape');

	$few = pg_dashboard_v2_sitesearch_rows($top, array());
	pg_assert_same(array('delivery', 'return', 'gift wrap', 'oak', 'pine'), array_column($few, 'term'), 'the next most searched fill the room');
	pg_assert_same(5, PG_DASHBOARD_V2_SITESEARCH_ROWS);
	pg_assert_same(array(), pg_dashboard_v2_sitesearch_rows(array(), array()), 'nothing searched');
}

// The period's days and the overview's preset for the foot.
function test_dashboard_v2_sitesearch_window()
{
	$now = mktime(12, 0, 0, 6, 15, 2026);

	pg_assert_same(array('from' => '2026-06-15', 'to' => '2026-06-15', 'preset' => 'today'), pg_dashboard_v2_sitesearch_window(0, $now));
	pg_assert_same(array('from' => '2026-06-09', 'to' => '2026-06-15', 'preset' => '7d'), pg_dashboard_v2_sitesearch_window(1, $now));
	pg_assert_same(array('from' => '2026-05-17', 'to' => '2026-06-15', 'preset' => '30d'), pg_dashboard_v2_sitesearch_window(2, $now));
	pg_assert_same('7d', pg_dashboard_v2_sitesearch_window(9, $now)['preset'], 'an unknown period is the week');
}

// The addresses: five at most, "/name", the running total in "times" (the
// search engines' share when there is one, never "this week"), Redirect only
// while nothing answers.
function test_dashboard_v2_notfound_rows()
{
	$row = function ($path, $hits, $crawlers) {
		return array('id' => 1, 'path' => $path, 'referrer' => '', 'hit_count' => $hits, 'crawler_hits' => $crawlers, 'first_seen' => 1, 'last_seen' => 2);
	};
	$rows = array($row('catalogue-2024.pdf', 118, 40), $row('blog/summer-sale', 42, 0), $row('old', 17, 0), $row('a', 5, 0), $row('b', 4, 0), $row('c', 3, 0));
	$answers = array('old' => array('state' => 'redirect', 'id' => 7), 'a' => array('state' => 'reserved', 'id' => 0), 'b' => array('state' => 'gone', 'id' => 8), 'c' => array('state' => 'binned', 'id' => 9));

	$out = pg_dashboard_v2_notfound_rows($rows, $answers, '/admin/', '/admin/view_not_found_log.php?who=visitors');
	$binned = pg_dashboard_v2_notfound_rows(array($row('c', 3, 0)), $answers, '/admin/', '/admin/view_not_found_log.php?who=visitors');

	pg_assert_same(array('', 'In the Recycle Bin'), array($binned[0]['redirect'], $binned[0]['state']), 'a short link in the Recycle Bin holds the name: no Redirect, and the row says why');

	pg_assert_same(5, count($out), 'five rows');
	pg_assert_same(array('text', 'note', 'redirect', 'state'), array_keys($out[0]), 'shape');
	pg_assert_same('/catalogue-2024.pdf', $out[0]['text']);
	pg_assert_contains('118', $out[0]['note'], 'the running total');
	pg_assert_contains('40', $out[0]['note'], 'search engines');
	pg_assert_same('42 times', $out[1]['note'], 'times');
	pg_assert_contains('/admin/add_short_link.php?name=blog%2Fsummer-sale', $out[1]['redirect'], 'the short link screen filled in');
	pg_assert_contains('send_to=' . rawurlencode('/admin/view_not_found_log.php?who=visitors'), $out[1]['redirect'], 'back to the log');
	pg_assert_same('', $out[2]['redirect'], 'a short link answers it');
	pg_assert_same('Short link', $out[2]['state']);
	pg_assert_same(array('', ''), array($out[3]['redirect'], $out[3]['state']), 'a language directory: nothing to offer');
	pg_assert_same(array('', 'Broken short link'), array($out[4]['redirect'], $out[4]['state']), 'a short link whose page or file was deleted: no new redirect, the link is the one to fix');

	foreach ($out as $one) {
		pg_assert_false(stripos($one['note'], 'week') !== false, 'never this week');
	}
}

// The 404 card reads the log through the API's page read with the log's
// "Visitors" filter, sorted by hits, five rows; both cards' figures are the
// screens' own reads, bounded.
function test_dashboard_v2_found_cards_reads()
{
	$sql = pg_not_found_log_page_sql('hits', 1760000000 - (7 * 86400), null, 5, 1760000000, 'visitors');

	pg_assert_contains("last_seen >= '" . (1760000000 - (7 * 86400)) . "'", $sql, 'seven days');
	pg_assert_contains('hit_count > crawler_hits', $sql, 'visitors only');
	pg_assert_contains('ORDER BY hit_count DESC, id DESC', $sql, 'most asked first');
	pg_assert_contains('LIMIT 5', $sql, 'five rows');
	pg_assert_false(strpos(pg_not_found_log_page_sql('hits', 0, null, 51, 1760000000), 'crawler_hits >') !== false, 'the API page keeps everyone');

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/notfound.php');
	pg_assert_contains("pg_not_found_log_page_sql('hits', \$since, null, PG_DASHBOARD_V2_NOTFOUND_ROWS, \$now, 'visitors')", $card, 'the page read');
	pg_assert_contains("'who' => 'visitors'", $card, 'the count with the same filter');

	$search = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/sitesearch.php');
	pg_assert_contains('pg_site_search_figures($window[\'from\'], $window[\'to\'], PG_DASHBOARD_V2_SITESEARCH_ROWS)', $search, 'five terms of each list');
	pg_assert_contains("pg_visitors_section_url('site_search'", $search, 'the foot opens the section');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_visitors.js');
	pg_assert_contains('pgDash.renderers.sitesearch', $script);
	pg_assert_contains('pgDash.renderers.notfound', $script);
	pg_assert_false(strpos($script, 'innerHTML') !== false, 'terms and addresses as text');
}
