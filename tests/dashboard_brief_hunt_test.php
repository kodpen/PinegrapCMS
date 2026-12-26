<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dashboard brief's readings and links (includes/dashboard/brief.php):
 * what a sentence claims about orders, the sales-map place it names, and the
 * lists its links open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');

// Each reading holds today's visits against today's orders, and says of the
// orders only what is true: "the same orders" only when they are the same.
function test_dashboard_brief_traffic_order_reads()
{
	$texts = function ($rows) {
		return array_column($rows, 'text');
	};

	$same = 'More visits than yesterday, and the same orders as yesterday.';
	$fewer = 'More visits than yesterday, though fewer orders than yesterday.';

	pg_assert_same(array($same), $texts(pg_dashboard_brief_traffic_order_reads(true, false, 4, 4)), 'up, equal orders');
	pg_assert_same(array($fewer), $texts(pg_dashboard_brief_traffic_order_reads(true, false, 0, 5)), 'up, fewer orders');
	pg_assert_same(array('Traffic is up on yesterday and orders have moved up with it.'),
		$texts(pg_dashboard_brief_traffic_order_reads(true, false, 6, 2)), 'up, more orders');
	pg_assert_same(array('Fewer visits than yesterday and more orders, so the people arriving are the right ones.'),
		$texts(pg_dashboard_brief_traffic_order_reads(false, true, 6, 2)), 'down, more orders');
	pg_assert_same(array(), pg_dashboard_brief_traffic_order_reads(false, false, 6, 2), 'traffic level');
	pg_assert_same(array(), pg_dashboard_brief_traffic_order_reads(true, false, null, null), 'no order signal');

	foreach (pg_dashboard_brief_traffic_order_reads(true, false, 0, 5) as $row) {
		pg_assert_same('orders', $row['topic'], 'topic');
	}
}

// A sales-map row with no state has no place to name: the label would be
// "Unknown" ("Unknown leads the week with 5 orders") and its link would list
// the whole month. A named place links to its own country's orders, so a
// state name two countries share opens only the one counted.
function test_dashboard_brief_map_place()
{
	$from = 1700000000;

	pg_assert_same(null, pg_dashboard_brief_map_place(array('billing_country' => 'DE', 'billing_state' => ''), 4, $from), 'no state');
	pg_assert_same(null, pg_dashboard_brief_map_place(array('billing_country' => 'DE', 'billing_state' => '  '), 4, $from), 'blank state');

	$place = pg_dashboard_brief_map_place(array('billing_country' => 'TR', 'billing_state' => 'Istanbul'), 4, $from);

	pg_assert_true(is_array($place), 'a place with a state');
	pg_assert_same(4, $place['count'], 'count');
	pg_assert_same($from, $place['from'], 'window');
	pg_assert_true($place['name'] !== lang('Unknown'), 'named');
	pg_assert_true(strpos($place['url'], 'billing_country=TR') !== false, 'link carries the country');
	pg_assert_true(strpos($place['url'], 'billing_country_code=TR') !== false, 'link carries the country code');
	pg_assert_true(strpos($place['url'], 'billing_state=Istanbul') !== false, 'link carries the state');
}

// "N forms came in this week" opens what visitors sent in the week: the
// forms list keeps Unread, Not answered, payment, last-24-hours and the date
// type in the session, and any of them left there hid counted forms.
function test_dashboard_brief_forms_url()
{
	$start = mktime(0, 0, 0, 11, 29, 2026);
	$now = mktime(15, 0, 0, 12, 5, 2026);

	$url = pg_form_visitor_list_url($start, $now);
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('view_submitted_forms.php', (string) parse_url($url, PHP_URL_PATH), 'screen');

	foreach (array(
		'advanced_filters' => 'false', 'custom_form' => '[All]', 'query' => '', 'date_type' => 'submitted',
		'unread' => '0', 'payment' => 'any', 'answered' => 'any', 'recent' => '0', 'sender' => 'visitors',
		'start_day' => '29', 'start_month' => '11', 'stop_day' => '05', 'stop_month' => '12',
	) as $key => $value) {
		pg_assert_same($value, $query[$key] ?? null, $key);
	}
}
