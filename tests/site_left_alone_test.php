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

// The Exchange rates card names the day the daily rates stopped instead of
// "Updated every day", once the newest is over a week old (the days the card
// carries a rate over a weekend or a holiday).
function test_site_left_alone_exchange_rates_card_names_the_last_day()
{
	$fresh = lang('Updated every day · last 7 days');

	pg_assert_same($fresh, pg_dashboard_v2_fx_note(array('EUR' => '2026-12-22', 'TRY' => '2026-12-16'), '2026-12-23'));

	$stopped = pg_dashboard_v2_fx_note(array('EUR' => '2026-08-25', 'TRY' => '2026-08-20'), '2026-12-23');
	pg_assert_contains(prepare_form_data_for_output('2026-08-25', 'date', false), $stopped, 'the newest day there is');
	pg_assert_true(strpos($stopped, $fresh) === false, 'not updated every day');

	$one = pg_dashboard_v2_fx_note(array('EUR' => '2026-12-22', 'TRY' => '2026-08-20'), '2026-12-23');
	pg_assert_contains('TRY', $one, 'the currency that stopped');
	pg_assert_true(strpos($one, 'EUR') === false, 'the other is up to date');

	pg_assert_same(lang('No daily rate is recorded.'), pg_dashboard_v2_fx_note(array('EUR' => '', 'TRY' => ''), '2026-12-23'), 'rates typed by hand');
	pg_assert_same($fresh, pg_dashboard_v2_fx_note(array(), '2026-12-23'), 'no other currency');
}

// A rate carried from before the seven days is not read as "no change".
function test_site_left_alone_exchange_rates_card_claims_no_change()
{
	$dates = array('2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20', '2026-12-21', '2026-12-22', '2026-12-23');
	$currency = array('id' => 7, 'base' => 0, 'code' => 'EUR', 'name' => 'Euro', 'exchange_rate' => '0.92');

	$rows = pg_dashboard_v2_fx_rows(array($currency), array('EUR' => array('2026-12-14' => 1.08)), $dates, '$');
	pg_assert_same('', $rows[0]['change'], 'the last rate is nine days old');

	$rows = pg_dashboard_v2_fx_rows(array($currency), array('EUR' => array('2026-12-14' => 1.08, '2026-12-17' => 1.08)), $dates, '$');
	pg_assert_same(lang('no change'), $rows[0]['change'], 'a rate within the week');
}

// Failed messages are kept a month, the Sends list opens on seven days: the
// Failed and Outcome unknown figures, which count every row kept, open the
// list on them.
function test_site_left_alone_sends_figures_open_what_they_count()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php');

	pg_assert_contains("pg_messages_sends_url(array('state' => \$sends_tile[1], 'period' => '90') + pg_messages_sends_defaults())", $source);
}

// The nightly plan is of the day before its run; two nights missed and the
// Stock Planning screen says of which day it is.
function test_site_left_alone_stock_plan_says_its_day()
{
	pg_assert_same('', erp_stock_plan_stopped_on('2026-12-22', '2026-12-23'), 'last night');
	pg_assert_same('', erp_stock_plan_stopped_on('2026-12-21', '2026-12-23'), 'before tonight\'s run');
	pg_assert_same('2026-11-24', erp_stock_plan_stopped_on('2026-11-23', '2026-12-23'), 'a month without the job');
	pg_assert_same('', erp_stock_plan_stopped_on('', '2026-12-23'), 'never planned');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_plan.php');
	pg_assert_contains("erp_stock_plan_stopped_on(\$marks['planned'], \$today)", $source, 'the screen asks');
}
