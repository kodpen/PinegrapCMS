<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Google search card's change notes
 * (includes/dashboard/v2/cards/gsearch.php): a change against the period
 * before only when the download reaches back to that period's first day.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/gsearch.php');

// With the period before downloaded, clicks, impressions and position each
// carry their change.
function test_dashboard_v2_gsearch_changes_with_the_period_before()
{
	$now = array('clicks' => 100, 'impressions' => 2000, 'position' => 8.0);
	$before = array('clicks' => 50, 'impressions' => 1000, 'position' => 10.0);
	$changes = pg_dashboard_v2_gsearch_changes($now, $before);

	pg_assert_same(100, $changes['clicks']['pct'], 'clicks doubled');
	pg_assert_same(100, $changes['impressions']['pct'], 'impressions doubled');
	pg_assert_same('good', $changes['position']['tone'], 'a smaller position is better');
}

// A period before that was never downloaded (null) gives no change note, so
// its missing days never read as a large growth (issue #12869).
function test_dashboard_v2_gsearch_changes_without_the_period_before()
{
	$now = array('clicks' => 100, 'impressions' => 2000, 'position' => 8.0);
	$changes = pg_dashboard_v2_gsearch_changes($now, null);

	pg_assert_same(null, $changes['clicks'], 'no clicks change');
	pg_assert_same(null, $changes['impressions'], 'no impressions change');
	pg_assert_same(null, $changes['position'], 'no position change');
}
