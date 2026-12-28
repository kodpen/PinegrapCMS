<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the ready setups and flow templates run to their last box and left
 * alone for a month: a customer who orders elsewhere, a job that ends with
 * nothing to post, a mail nobody got, a product looked for by its title.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_ready_hunt_test.php');

// A marketplace writes its orders without order.created: a customer who had
// just bought there still got the second e-mail and the call.
function test_flow_ready_second_a_marketplace_order_ends_the_win_back()
{
	$ladder = flow_ways_test_marked()['win_back_steps'];

	pg_assert_same(array('order.created', 'marketplace.order.imported'), array_column($ladder['graph']['leave'], 'event'));
	pg_assert_same(array(), ws_flow_leave_problems($ladder['graph']), 'both may stand on this start');
}
