<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders list's actions on many selected orders when some of them cannot
 * take the action: the others are done, and the list says how many were not,
 * which and why.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');

function test_order_bulk_delete_goes_on_past_an_order_already_deleted()
{
	$asked = array();
	$result = pg_order_bulk_delete(array('1', '2', '3'), function ($request) use (&$asked) {
		$asked[] = $request['order']['id'];

		return ($request['order']['id'] === 2)
			? array('status' => 'error', 'message' => 'The order could not be found.')
			: array('status' => 'success', 'order' => array('id' => $request['order']['id']));
	});

	pg_assert_same(array(1, 2, 3), $asked, 'the orders after it are reached');
	pg_assert_same(array('deleted' => 2, 'gone' => 1, 'busy' => 0, 'units' => 0, 'notes' => array(), 'payments' => array()), $result);
	pg_assert_same('', pg_order_bulk_gone_text(0));
	pg_assert_contains('1', pg_order_bulk_gone_text(1));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');
	$start = strpos($source, "case 'delete':");
	$case = substr($source, $start, strpos($source, "case 'cancel':") - $start);
	pg_assert_contains('pg_order_bulk_delete(', $case);
	pg_assert_contains('pg_order_bulk_gone_text(', $case);
	pg_assert_false(strpos($case, 'output_error('), 'one order does not end the run with an error page');
}

function test_order_bulk_left_orders_are_named_with_their_reason()
{
	$texts = pg_order_bulk_left_texts('cancel', array('already' => array('1005'), 'incomplete' => array(), 'gone' => array('7'), 'failed' => array('1009', '1010')));

	pg_assert_same(3, count($texts), 'a reason with no order says nothing');
	pg_assert_contains('#1005', $texts[0]['text']);
	pg_assert_false($texts[0]['error']);
	pg_assert_false(strpos($texts[1]['text'], '#7'), 'a deleted order has no number to name');
	pg_assert_contains('#1009, #1010', $texts[2]['text']);
	pg_assert_true($texts[2]['error']);

	$many = pg_order_bulk_left_texts('mark_shipped', array('shipped' => range(1, 14)));
	pg_assert_contains('#10 ', $many[0]['text']);
	pg_assert_false(strpos($many[0]['text'], '#11'), 'a long list is cut');
	pg_assert_contains('4', substr($many[0]['text'], strpos($many[0]['text'], '#10') + 3), 'and says how many more');
}
