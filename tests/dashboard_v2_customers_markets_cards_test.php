<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Customers and Marketplaces cards
 * (includes/dashboard/v2/cards/customers.php and markets.php, their
 * renderers in assets/js/pg_dash_cards_shop.js) and the marketplace reads
 * the Marketplaces screen shares with the card
 * (includes/fn/marketplace_status.php): the list entries, the gates, the
 * waiting state before the first rebuild, the data each hands its renderer,
 * its bounds, no customer name in it. The reads themselves need the
 * database and are not run here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_status.php');

foreach (array('customers', 'markets') as $dashboard_v2_cm_id) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_cm_id . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_cm_id . '.php');
	}
}

// A summary as the rebuild writes it: thirteen months, the last being the
// month it was worked out in, which is not whole yet.
function _dashboard_v2_cm_summary()
{
	$months = array();
	for ($m = 1; $m <= 12; $m++) {
		$months[sprintf('2025-%02d', $m)] = array($m, $m * 1000, 2 * $m, $m * 3000);
	}
	$months['2026-01'] = array(50, 50000, 50, 50000);

	return array(
		'at'        => mktime(3, 0, 0, 1, 10, 2026),
		'unit'      => 'TRY',
		'orders'    => 900,
		'customers' => 400,
		'tiles'     => array('12' => array(240, 60, 500, 1234500, 41.5), 'all' => array(400, 90, 900, 2000000, 50.0)),
		'months'    => $months,
		'top'       => array('all' => array(array(1001, 50000, 4)), 'year' => array(array(1001, 30000, 2))),
	);
}

// Both cards are in the list, built, in the Ecommerce category and the
// gallery, with no period; Customers medium with the bars sketch,
// Marketplaces narrow with the boxes.
function test_dashboard_v2_customers_markets_cards_registered()
{
	$cards = pg_dashboard_v2_cards();
	$gallery = pg_dashboard_v2_gallery_cards();
	$expect = array(
		'customers' => array('gate' => 'customers', 'width' => 'M', 'sketch' => 'bars', 'icon' => 'bi-person-hearts'),
		'markets'   => array('gate' => 'markets', 'width' => 'S', 'sketch' => 'boxes', 'icon' => 'bi-shop'),
	);

	foreach ($expect as $id => $want) {
		pg_assert_true(isset($cards[$id]), $id);
		pg_assert_true($cards[$id]['built'], $id . ' built');
		pg_assert_same($want['gate'], $cards[$id]['gate'], $id . ' gate');
		pg_assert_same('shop', $cards[$id]['category'], $id . ' category');
		pg_assert_same($want['width'], $cards[$id]['width'], $id . ' width');
		pg_assert_same(null, $cards[$id]['period'], $id . ' no period');
		pg_assert_same(false, $cards[$id]['compare'], $id . ' no compare');
		pg_assert_same($want['icon'], $cards[$id]['icon'], $id . ' icon');
		pg_assert_true(in_array($want['gate'], pg_dashboard_v2_gates(), true), $id . ' a known gate');
		pg_assert_same($want['sketch'], $gallery[$id]['sketch'], $id . ' sketch');
		pg_assert_same(1, $gallery[$id]['new'], $id . ' new');
		pg_assert_true(function_exists('pg_dashboard_v2_card_' . $id), $id . ' function');
	}
}

// Customers: the Customers Report's access, with commerce on.
function test_dashboard_v2_customers_gate()
{
	pg_assert_true(pg_dashboard_v2_customers_gate(0, false, true), 'administrator');
	pg_assert_true(pg_dashboard_v2_customers_gate(2, false, true), 'manager');
	pg_assert_true(pg_dashboard_v2_customers_gate(3, true, true), 'a user with the commerce reports right');
	pg_assert_false(pg_dashboard_v2_customers_gate(3, false, true), 'a user without the Customers report');
	pg_assert_false(pg_dashboard_v2_customers_gate(0, true, false), 'commerce off: not offered');

	$member = array('id' => 9, 'role' => 3, 'manage_ecommerce' => 1, 'manage_ecommerce_reports' => 0);
	pg_assert_false(pg_dashboard_v2_gate('customers', $member), 'the commerce right alone does not open the report');
	pg_assert_same('denied', pg_dashboard_v2_card_customers($member, null, 0)['status'], 'the card refuses them');
}

// Marketplaces: the screen's access (manager and above) with commerce on
// and at least one account.
function test_dashboard_v2_markets_gate()
{
	pg_assert_true(pg_dashboard_v2_markets_gate(0, true, 1), 'administrator');
	pg_assert_true(pg_dashboard_v2_markets_gate(2, true, 3), 'manager');
	pg_assert_false(pg_dashboard_v2_markets_gate(3, true, 3), 'a user never opens the marketplace screen');
	pg_assert_false(pg_dashboard_v2_markets_gate(0, true, 0), 'no account: not offered');
	pg_assert_false(pg_dashboard_v2_markets_gate(0, false, 2), 'commerce off: not offered');

	$member = array('id' => 9, 'role' => 3, 'manage_ecommerce' => 1, 'manage_ecommerce_reports' => 1);
	pg_assert_false(pg_dashboard_v2_gate('markets', $member), 'commerce rights do not open the marketplace screen');
	pg_assert_same('denied', pg_dashboard_v2_card_markets($member, null, 0)['status'], 'the card refuses them');
}

// Before the first rebuild the card waits with the report's own words, the
// progress while a pass is under way.
function test_dashboard_v2_customers_waiting()
{
	pg_assert_same(
		lang('The figures are worked out from your orders by the scheduled jobs. They appear here after the next run.'),
		pg_dashboard_v2_customers_waiting(array('lease' => 0, 'started' => 0, 'done' => 0, 'total' => 0)),
		'no pass yet');

	$text = pg_dashboard_v2_customers_waiting(array('lease' => 1, 'started' => 1700000000, 'done' => 4000, 'total' => 9000));
	pg_assert_true(strpos($text, pg_format_number(4000, 0)) !== false, 'orders read');
	pg_assert_true(strpos($text, pg_format_number(9000, 0)) !== false, 'orders to read');
}

// The 12-month tile and the twelve whole months, oldest first; the month the
// summary was worked out in is left out.
function test_dashboard_v2_customers_view()
{
	$view = pg_dashboard_v2_customers_view(_dashboard_v2_cm_summary());

	pg_assert_same(array('tiles', 'months', 'tips', 'at'), array_keys($view), 'shape');
	pg_assert_same(3, count($view['tiles']), 'three tiles');
	pg_assert_same(pg_format_number(240, 0), $view['tiles'][0]['text'], 'customers of 12 months');
	pg_assert_same(pg_customer_value_share(60, 240), $view['tiles'][1]['text'], 'came back');
	pg_assert_same(pg_format_number(78, 0), $view['tiles'][2]['text'], 'first orders of the twelve months');

	pg_assert_same(12, count($view['months']), 'bounded to twelve months');
	pg_assert_same(12, count($view['tips']), 'a tip a month');
	pg_assert_same(array('name' => pg_customer_value_month_name('2025-01'), 'first' => 1, 'returning' => 2), $view['months'][0], 'oldest first');
	pg_assert_same(12, $view['months'][11]['first'], 'the last whole month');

	$empty = pg_dashboard_v2_customers_view(array('at' => 1, 'tiles' => array(), 'months' => array()));
	pg_assert_same('–', $empty['tiles'][1]['text'], 'no customer: no share');
	pg_assert_same(array(), $empty['months']);
}

// No customer name, address or order number leaves the summary for the card.
function test_dashboard_v2_customers_view_holds_no_person()
{
	$summary = _dashboard_v2_cm_summary();
	$summary['top']['all'][] = array(424242, 1000, 1);
	$json = json_encode(pg_dashboard_v2_customers_view($summary));

	pg_assert_false(strpos($json, '424242') !== false, 'no order number from the top list');
	pg_assert_false(strpos($json, '1001') !== false, 'no top customer');
}

// Marketplaces: the queue as tiles, a row an account, bounded, those in
// error with when they last worked and the error as the row's title.
function test_dashboard_v2_markets_view()
{
	$now = 1700000000;
	$account = function ($id, $name, $status, $error, $success) {
		return array('id' => $id, 'provider' => 'trendyol', 'name' => $name, 'status' => $status, 'last_success' => $success, 'last_failure' => 0, 'last_error' => $error);
	};
	$accounts = array(
		$account(3, 'Amazon', 'active', 'Token expired', $now - 3 * 3600),
		$account(1, 'Hepsiburada', 'active', '', $now - 60),
		$account(2, 'Trendyol', 'paused', '', 0),
	);
	$view = pg_dashboard_v2_markets_view($accounts, array('waiting' => 12, 'sent' => 0, 'done' => 7, 'failed' => 2), array(1 => 6, 3 => 1), $now - 240, '/m.php', $now);

	pg_assert_same(array('tiles', 'rows', 'note'), array_keys($view), 'shape');
	pg_assert_same(array('12', 'warn'), array($view['tiles'][0]['text'], $view['tiles'][0]['tone']), 'waiting');
	pg_assert_same(array('2', 'bad'), array($view['tiles'][1]['text'], $view['tiles'][1]['tone']), 'failed');
	pg_assert_same(array('bad', 'good', ''), array_column($view['rows'], 'tone'), 'error, working, paused');
	pg_assert_same('Token expired', $view['rows'][0]['title'], 'the error as the title');
	pg_assert_true(strpos($view['rows'][0]['meta'], pg_marketplace_ago($now - 3 * 3600, $now)) !== false, 'when it last worked');
	pg_assert_true(strpos($view['rows'][1]['meta'], '6') !== false, 'orders today');
	pg_assert_same('/m.php?account=1', $view['rows'][1]['url'], 'opens the account');
	pg_assert_true(strpos($view['note'], pg_marketplace_ago($now - 240, $now)) !== false, 'last run');

	$many = array();
	for ($i = 1; $i <= 9; $i++) {
		$many[] = $account($i, 'Store ' . $i, 'active', '', $now);
	}
	pg_assert_same(PG_DASHBOARD_V2_MARKETS_ROWS, count(pg_dashboard_v2_markets_view($many, array(), array(), 0, '/m.php', $now)['rows']), 'bounded');

	$quiet = pg_dashboard_v2_markets_view(array(), array(), array(), 0, '/m.php', $now);
	pg_assert_same(array('', ''), array_column($quiet['tiles'], 'tone'), 'nothing waiting: no tone');
	pg_assert_same('', $quiet['note'], 'never run: no note');
}

// The shared reads count as the screen counted inline: by status for the
// selected account, every status present.
function test_marketplace_status_shared_reads()
{
	pg_assert_same("SELECT status, COUNT(*) AS n FROM marketplace_sync_queue WHERE account_id = '7' GROUP BY status", pg_marketplace_queue_counts_query(7), 'one account');
	pg_assert_same('SELECT status, COUNT(*) AS n FROM marketplace_sync_queue GROUP BY status', pg_marketplace_queue_counts_query(0), 'every account');
	pg_assert_same(array('waiting' => 3, 'sent' => 0, 'done' => 0, 'failed' => 1), pg_marketplace_queue_counts_from_rows(array(array('status' => 'waiting', 'n' => '3'), array('status' => 'failed', 'n' => '1'))));
	pg_assert_same(array('waiting' => 0, 'sent' => 0, 'done' => 0, 'failed' => 0), pg_marketplace_queue_counts_from_rows(false), 'a failed query counts nothing');

	pg_assert_same('error', pg_marketplace_account_state(array('status' => 'active', 'last_error' => 'x')));
	pg_assert_same('error', pg_marketplace_account_state(array('status' => 'error', 'last_error' => '')));
	pg_assert_same('paused', pg_marketplace_account_state(array('status' => 'paused', 'last_error' => '')));
	pg_assert_same('working', pg_marketplace_account_state(array('status' => 'active', 'last_error' => '')));

	pg_assert_same(lang('Never'), pg_marketplace_ago(0));
	pg_assert_same(lang('Just now'), pg_marketplace_ago(100, 130));
	pg_assert_same(lang(array('string' => '{var:1} hour{suffix:1} ago', 'vars' => 2, 'suffix' => 's')), pg_marketplace_ago(100, 100 + 7300));

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/marketplace_settings.php');
	pg_assert_true(strpos($screen, 'pg_marketplace_queue_counts($selected_id)') !== false, 'the screen reads the shared queue counts');
	pg_assert_true(strpos($screen, 'pg_marketplace_last_run()') !== false, 'and the shared last run');
	pg_assert_false(strpos($screen, 'SELECT marketplace_sync_last_run FROM config') !== false, 'no inline copy left');
}
