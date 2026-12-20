<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Not found (404) and Site search cards
 * (includes/dashboard/v2/cards/notfound.php, sitesearch.php): one request
 * or one search reads in the singular, and a term that found results on
 * some searches is never marked as one that found nothing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/notfound.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/sitesearch.php');

// An address asked for once is "1 time", not "1 times"; the search engines'
// part keeps the same rule.
function test_dashboard_v2_notfound_note_singular()
{
	$row = function ($path, $hits, $crawlers) {
		return array('id' => 1, 'path' => $path, 'referrer' => '', 'hit_count' => $hits, 'crawler_hits' => $crawlers, 'first_seen' => 1, 'last_seen' => 2);
	};

	$out = pg_dashboard_v2_notfound_rows(array($row('once', 1, 0), $row('twice', 2, 0), $row('mixed', 3, 1), $row('busy', 1200, 0)), array(), '/admin/', '/admin/view_not_found_log.php?who=visitors');

	pg_assert_same('1 time', $out[0]['note'], 'one request');
	pg_assert_same('2 times', $out[1]['note'], 'two requests');
	pg_assert_same('3 times, 1 from search engines', $out[2]['note'], 'with the search engines');
	pg_assert_same('1,200 times', $out[3]['note'], 'formatted');
}

// A term listed from the "found nothing" list is marked so only when every
// search of it found nothing; one that found results on most searches shows
// its count.
function test_dashboard_v2_sitesearch_partial_zero_not_nothing()
{
	$term = function ($term, $searches, $zero) {
		return array('term' => $term, 'searches' => $searches, 'zero_results' => $zero, 'clicks' => 0);
	};
	$top = array($term('delivery', 64, 0), $term('return', 41, 0), $term('oak', 30, 0));
	$zero = array($term('laptop', 50, 1), $term('teak', 6, 6));

	$rows = pg_dashboard_v2_sitesearch_rows($top, $zero);

	pg_assert_same(array('delivery', 'return', 'oak', 'laptop', 'teak'), array_column($rows, 'term'), 'the order holds');
	pg_assert_same(array(false, false, false, false, true), array_column($rows, 'nothing'), 'laptop found results on 49 of its 50 searches');
	pg_assert_same(1, $rows[3]['zero_results'], 'how many of its searches found nothing');
}

// The title of a term's count or tag: singular for one search, and the
// searches that found nothing when some did.
function test_dashboard_v2_sitesearch_label()
{
	pg_assert_same('1 search', pg_dashboard_v2_sitesearch_label(1, 0), 'one search');
	pg_assert_same('1 search', pg_dashboard_v2_sitesearch_label(1, 1), 'one search that found nothing: the tag says it');
	pg_assert_same('1,200 searches', pg_dashboard_v2_sitesearch_label(1200, 0), 'formatted');
	pg_assert_same('50 searches, 1 found nothing', pg_dashboard_v2_sitesearch_label(50, 1), 'some found nothing');
	pg_assert_same('6 searches', pg_dashboard_v2_sitesearch_label(6, 6), 'all found nothing: the tag says it');
}
