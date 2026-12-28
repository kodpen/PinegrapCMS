<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the quiet line of older work on the dashboard
 * (includes/fn/older_waiting.php): what it counts, the list it opens, and
 * how the Operations Desk's lane and the Next up card carry it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ops.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/older_waiting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

function _older_waiting_query($url)
{
	parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

	return $query;
}

function test_older_waiting_line_only_when_there_are_any()
{
	pg_assert_same(null, pg_older_waiting_line('orders', 0, 'x'), 'no older order, no line');
	pg_assert_same(null, pg_older_waiting_line('forms', 0, 'x'), 'no older submission, no line');
	pg_assert_same('1 older order is not shipped either', pg_older_waiting_line('orders', 1, 'x')['text']);
	pg_assert_same('12 older orders are not shipped either', pg_older_waiting_line('orders', 12, 'x')['text']);
	pg_assert_same('1 older submission is not answered', pg_older_waiting_line('forms', 1, 'x')['text']);
	pg_assert_same('85 older submissions are not answered', pg_older_waiting_line('forms', 85, 'x')['text']);
}

// The list ends on the day before the lane's window, so no order is both in
// the lane and in the line, and none falls between them.
function test_older_waiting_orders_open_the_list_up_to_the_window()
{
	$since = mktime(0, 0, 0, 11, 24, 2026);
	$url = pg_older_orders_url(mktime(15, 0, 0, 5, 2, 2026), $since);
	$query = _older_waiting_query($url);

	pg_assert_same('view_orders.php', strtok($url, '?'));
	pg_assert_same(array('true', 'any', 'to_ship'), array($query['reset'], $query['type'], $query['quick']));
	pg_assert_same('2026-05-02', $query['start_year'] . '-' . $query['start_month'] . '-' . $query['start_day'], 'from the oldest');
	pg_assert_same('2026-11-23', $query['stop_year'] . '-' . $query['stop_month'] . '-' . $query['stop_day'], 'to the day before the window');
}

// The number comes with the menu's To ship count: no query and no keeping of
// its own.
function test_older_waiting_orders_come_with_the_menu_count()
{
	$line = pg_test_function_source('pg_older_orders_line');
	pg_assert_contains('pg_older_waiting_line(\'orders\', $menu[\'older\']', $line);

	foreach (array('db_item', 'db_q', '_SESSION', 'pg_menu_count_kept') as $own) {
		pg_assert_same(false, strpos($line, $own), $own);
	}

	pg_assert_contains("pg_dashboard_ops_shipping_scope()['since']", pg_test_function_source('pg_order_to_ship_menu_count'), 'the lane\'s window');
}

// A submission is in the last 24 hours or older, never in both or neither.
function test_older_waiting_forms_are_the_rest_of_the_24_hours()
{
	$now = mktime(12, 0, 0, 12, 24, 2026);

	pg_assert_same('(forms.submitted_timestamp >= ' . ($now - 86400) . ')', pg_submitted_form_list_recent_sql($now));
	pg_assert_same('(forms.submitted_timestamp < ' . ($now - 86400) . ')', pg_older_forms_sql($now));

	$query = _older_waiting_query(pg_older_forms_url(mktime(9, 0, 0, 6, 1, 2026), $now));
	pg_assert_same(array('no', 'older', 'submitted', '[All]', 'false'), array($query['answered'], $query['recent'], $query['date_type'], $query['custom_form'], $query['advanced_filters']));
	pg_assert_same('2026-06-01', $query['start_year'] . '-' . $query['start_month'] . '-' . $query['start_day'], 'from the oldest');
	pg_assert_same('2026-12-23', $query['stop_year'] . '-' . $query['stop_month'] . '-' . $query['stop_day'], 'to the day the 24 hours begin on');
}

function test_older_waiting_submitted_forms_list_applies_older()
{
	$now = 1700000000;
	$context = array('blog' => 0, 'collection' => false, 'awaits' => false);
	$conditions = pg_submitted_form_list_reply_conditions(array('recent' => 'older'), false, $now, $context);

	pg_assert_same(array(pg_older_forms_sql($now)), $conditions, 'the list keeps the older ones alone');
	pg_assert_same(array(), pg_submitted_form_list_reply_conditions(array('recent' => 'older'), true, $now, $context), 'not on forms that wait for no reply');
}

function test_older_waiting_lane_carries_the_line_outside_its_count()
{
	$older = pg_older_waiting_line('orders', 12, 'view_orders.php?quick=to_ship');
	$lane = pg_dashboard_v2_ops_lane('ship', 'To ship', 0, array(), '', 'warn', 'All Orders', 'view_orders.php', 'Nothing waiting from the last 30 days.', 0, $older);

	pg_assert_same(0, $lane['count']);
	pg_assert_same('', $lane['tone'], 'older work gives the lane no tone');
	pg_assert_same('Nothing waiting from the last 30 days.', $lane['empty']);
	pg_assert_same(array('text' => '12 older orders are not shipped either', 'url' => 'view_orders.php?quick=to_ship'), $lane['older']);

	$none = pg_dashboard_v2_ops_lane('ship', 'To ship', 0, array(), '', 'warn', '', '', 'Nothing');
	pg_assert_same(null, $none['older'], 'nothing older, no line');
}

function test_older_waiting_next_up_names_it_under_the_rows()
{
	$older = array('older_forms' => pg_older_waiting_line('forms', 85, 'view_submitted_forms.php?recent=older'));

	$data = pg_dashboard_v2_queue_data($older + array('forms' => array('count' => 2, 'oldest' => 0, 'url' => '')));
	pg_assert_same(1, count($data['rows']), 'the row stays the last 24 hours');
	pg_assert_same(array(array('text' => '85 older submissions are not answered', 'url' => 'view_submitted_forms.php?recent=older')), $data['older']);
	pg_assert_same(array('', ''), array($data['quiet'], $data['empty']));

	$data = pg_dashboard_v2_queue_data($older);
	pg_assert_same('', $data['empty'], 'the card does not say that nothing waits');
	pg_assert_same('Nothing new is waiting for you.', $data['quiet']);

	$data = pg_dashboard_v2_queue_data(array('older_forms' => null, 'older_orders' => null));
	pg_assert_same('Nothing is waiting for you.', $data['empty']);
	pg_assert_same(array(), $data['older']);
}
