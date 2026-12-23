<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an owner who comes back after months reads: a figure's link
 * opens the whole span it counted, and a daily figure that stopped says so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_greeting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');

// "+3,787 visits" since June opens the report from June, not its last 30 days.
function test_site_left_alone_visits_chip_opens_its_span()
{
	$since = mktime(16, 48, 0, 6, 26, 2026);
	$now = mktime(15, 48, 0, 12, 23, 2026);
	$url = pg_dashboard_v2_chip_url(pg_dashboard_v2_chip_list()['visits']['url'], $since, $now);

	pg_assert_same('view_visitor_report.php', parse_url($url, PHP_URL_PATH));
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
	pg_assert_same('visitors_over_time', $query['ready'] ?? null, 'the ready report');
	pg_assert_false(isset($query['p']), 'no preset beside the dates');
	pg_assert_same(array('06', '26', '2026'), array($query['start_month'] ?? '', $query['start_day'] ?? '', $query['start_year'] ?? ''), 'from');
	pg_assert_same(array('12', '23', '2026'), array($query['stop_month'] ?? '', $query['stop_day'] ?? '', $query['stop_year'] ?? ''), 'to');
}

// The blocks chip opens the firewall log on the shortest period that holds
// the span; the log offers 30 days at most.
function test_site_left_alone_blocks_chip_opens_its_span()
{
	$now = mktime(15, 48, 0, 12, 23, 2026);

	pg_assert_same('view_waf_log.php?range=1', pg_dashboard_v2_chip_url('view_waf_log.php', $now - 3600, $now), 'an hour');
	pg_assert_same('view_waf_log.php', pg_dashboard_v2_chip_url('view_waf_log.php', $now - 3 * 86400, $now), 'three days: the log opens on 7');
	pg_assert_same('view_waf_log.php?range=30', pg_dashboard_v2_chip_url('view_waf_log.php', $now - 180 * 86400, $now), 'half a year');
}
