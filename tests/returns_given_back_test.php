<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for goods of a return that go back to the customer, a repaired piece
 * (includes/fn/returns.php, given_back): when it can be said, that the goods
 * are free to be returned again, and what the customer reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php';

function returns_given_back_test_row($status, $received = 1760000000, $refunded = 0)
{
	return array(
		'id' => 4, 'status' => $status, 'reason' => 'faulty', 'customer_note' => '', 'decision_note' => '',
		'carrier' => '', 'carrier_code' => '', 'tracking_number' => '', 'items' => array(),
		'requested_at' => 1750000000, 'shipped_at' => 1755000000, 'received_at' => $received, 'refunded_at' => $refunded, 'closed_at' => 0,
	);
}

function test_returns_given_back_only_received_and_not_refunded()
{
	pg_assert_true(pg_return_can_give_back(returns_given_back_test_row('received')));
	pg_assert_true(pg_return_can_give_back(returns_given_back_test_row('closed')), 'closed before anybody said so');

	pg_assert_false(pg_return_can_give_back(returns_given_back_test_row('closed', 0)), 'closed, never received');
	pg_assert_false(pg_return_can_give_back(returns_given_back_test_row('closed', 1760000000, 1761000000)), 'closed after its refund');
	pg_assert_false(pg_return_can_give_back(returns_given_back_test_row('refunded', 1760000000, 1761000000)));
	pg_assert_false(pg_return_can_give_back(returns_given_back_test_row('shipped', 0)));
	pg_assert_false(pg_return_can_give_back(returns_given_back_test_row('given_back')), 'said once');
	pg_assert_false(pg_return_can_give_back(null));
}

function test_returns_given_back_frees_the_goods()
{
	pg_assert_false(pg_return_holds_goods(returns_given_back_test_row('given_back')));
	pg_assert_true(pg_return_holds_goods(returns_given_back_test_row('closed')), 'closed with the goods in the shop');
}

// The status alone cannot tell, so it is offered only with the row.
function test_returns_given_back_staff_actions()
{
	pg_assert_same(array('closed', 'given_back'), pg_return_staff_actions('received', returns_given_back_test_row('received')));
	pg_assert_same(array('closed'), pg_return_staff_actions('received'));
	pg_assert_same(array('given_back'), pg_return_staff_actions('closed', returns_given_back_test_row('closed')));
	pg_assert_same(array('received'), pg_return_staff_actions('closed', returns_given_back_test_row('closed', 0)), 'its parcel may still arrive');
	pg_assert_same(array(), pg_return_staff_actions('given_back', returns_given_back_test_row('given_back')), 'an end');
	pg_assert_false(pg_return_can_move('closed', 'given_back', 'customer'), 'staff say it');
}

function test_returns_given_back_stamp_label_and_lists()
{
	pg_assert_same('closed_at', pg_return_stamp_column('given_back'));
	pg_assert_true(pg_return_status_label('given_back') !== '');
	pg_assert_false(in_array('given_back', pg_return_open_statuses(), true), 'nothing left to do');
	pg_assert_true(array_key_exists('given_back', pg_return_filter_options(array('given_back' => 1))), 'in the list\'s filter');
	pg_assert_same('given_back', ws_record_site_status_word('return', 'given_back'), 'a search by the status');
}


// To the customer it is a closed return: the layouts know no other end.
function test_returns_given_back_customer_reads_closed()
{
	$shown = pg_return_present(returns_given_back_test_row('given_back'), true, null);

	pg_assert_same('closed', $shown['status']);
	pg_assert_same(pg_return_status_label('closed'), $shown['status_label']);
	pg_assert_same('', $shown['refund_deadline']);
	pg_assert_false($shown['can_withdraw']);
}

// A counter sale's return is received as it is recorded, so its goods may go
// back too, and a gift card stays one after its product, which tells a
// counter sale's goods, was deleted.
function test_returns_given_back_and_gift_card_of_a_counter_sale()
{
	pg_assert_true(pg_return_can_give_back(array('ship_to_id' => 0) + returns_given_back_test_row('received')));
	pg_assert_true(pg_return_counter_goods(array('shippable' => null), true), 'a deleted product counts as goods');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$start = strpos($source, 'function pg_return_order_lines(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('AS card_issued', $body);
	pg_assert_contains("orders.type = 'local'", $body);
}
