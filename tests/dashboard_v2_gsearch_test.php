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
	$now = array('clicks' => 100, 'impressions' => 2000, 'ctr' => 0.05, 'position' => 8.0);
	$before = array('clicks' => 50, 'impressions' => 1000, 'ctr' => 0.04, 'position' => 10.0);
	$changes = pg_dashboard_v2_gsearch_changes($now, $before);

	pg_assert_same(100, $changes['clicks']['pct'], 'clicks doubled');
	pg_assert_same(100, $changes['impressions']['pct'], 'impressions doubled');
	// The click rate keeps its percentage, as on the Search Console screen.
	pg_assert_same(25, $changes['ctr']['pct'], 'click rate up a quarter');
	pg_assert_same('good', $changes['ctr']['tone'], 'a higher click rate is better');
	pg_assert_same('good', $changes['position']['tone'], 'a smaller position is better');
}

// A period before that was never downloaded (null) gives no change note, so
// its missing days never read as a large growth (issue #12869).
function test_dashboard_v2_gsearch_changes_without_the_period_before()
{
	$now = array('clicks' => 100, 'impressions' => 2000, 'ctr' => 0.05, 'position' => 8.0);
	$changes = pg_dashboard_v2_gsearch_changes($now, null);

	pg_assert_same(null, $changes['clicks'], 'no clicks change');
	pg_assert_same(null, $changes['impressions'], 'no impressions change');
	pg_assert_same(null, $changes['ctr'], 'no click rate change');
	pg_assert_same(null, $changes['position'], 'no position change');
}

// A period before without impressions has no click rate to compare with.
function test_dashboard_v2_gsearch_ctr_change_without_impressions_before()
{
	$now = array('clicks' => 10, 'impressions' => 200, 'ctr' => 0.05, 'position' => 8.0);
	$before = array('clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0);
	$changes = pg_dashboard_v2_gsearch_changes($now, $before);

	pg_assert_same(null, $changes['ctr'], 'no click rate change');
	pg_assert_same(null, $changes['position'], 'no position change');
}

// The card's span under the tiles: the latest day alone is one date, not
// the same date twice.
function test_dashboard_v2_gsearch_range_names_one_day_once()
{
	$day = prepare_form_data_for_output('2026-12-16', 'date', false);
	$first = prepare_form_data_for_output('2026-12-10', 'date', false);

	pg_assert_same($day, pg_dashboard_v2_gsearch_range(array('from' => '2026-12-16', 'to' => '2026-12-16')), 'one day');
	pg_assert_same($first . ' – ' . $day, pg_dashboard_v2_gsearch_range(array('from' => '2026-12-10', 'to' => '2026-12-16')), 'seven days');
}

// The period pill named the card's spans "Today" and "Last 30 Days" while
// it counts back from the last day with figures, 28 days at most; other
// cards keep the common names.
function test_dashboard_v2_gsearch_period_names()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');

	$names = pg_dashboard_v2_card_periods('gsearch');

	pg_assert_same(lang('Latest day'), $names[0], 'the latest day');
	pg_assert_same(lang('Last 7 Days'), $names[1], 'seven days');
	pg_assert_same(lang('Last 28 Days'), $names[2], '28 days');
	pg_assert_same(pg_dashboard_v2_periods(), pg_dashboard_v2_card_periods('visitors'), 'others keep the common names');
}
