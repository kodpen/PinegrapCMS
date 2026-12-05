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
