<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Restore Order refused on a cancelled order whose money went back
 * in full (pg_order_refunded_in_full(), includes/fn/ecommerce.php): the rule
 * itself, the order screen's button, and the order screen, the API and the
 * Workspace all going through pg_order_restore_cancelled(), which refuses.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * A paid card order of 100.00 with no gift card, changed by $changes.
 *
 * @param array $changes
 * @return array
 */
function pg_test_restore_refunded_order(array $changes = array())
{
	return $changes + array(
		'id'                 => 5,
		'total'              => 10000,
		'refunded_amount'    => 0,
		'refund_status'      => '',
		'payment_method'     => 'Credit/Debit Card',
		'transaction_id'     => 'tx_1',
		'paid_at'            => 1700000000,
		'gift_card_redeemed' => 0,
		'gift_card_owed'     => 0,
	);
}

// The payment voided, or the operator's refund recorded: refunded in full.
function test_order_refunded_in_full_by_refund_status()
{
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refund_status' => 'refunded'))), 'payment voided');
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refund_status' => 'refunded', 'refunded_amount' => 4000))), 'rest marked refunded after a partial refund');
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refund_status' => 'refunded', 'total' => 0, 'gift_card_redeemed' => 5000, 'gift_card_owed' => 0))), 'gift card order given back as store credit');
}

// Nothing owed any more and something went back: refunded in full, whatever
// the refund status says (a refund and returns before the cancellation).
function test_order_refunded_in_full_by_amounts()
{
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refunded_amount' => 10000))), 'the whole payment refunded before the cancel');
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refunded_amount' => 12000))), 'more than the total');
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('total' => 0, 'gift_card_redeemed' => 5000, 'gift_card_owed' => 0))), 'gift card part returned by a return');
	pg_assert_true(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refunded_amount' => 10000, 'gift_card_redeemed' => 5000, 'gift_card_owed' => 0))), 'payment and gift card part both back');
}

// Money not back, or back only in part: restored as before.
function test_order_not_refunded_in_full()
{
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refund_status' => 'manual_required'))), 'refund still to make');
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refund_status' => 'failed'))), 'void failed');
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refund_status' => 'manual_required', 'refunded_amount' => 4000))), 'refunded in part');
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('refunded_amount' => 10000, 'gift_card_redeemed' => 5000, 'gift_card_owed' => 5000))), 'gift card part still owed');
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('total' => 0, 'gift_card_redeemed' => 5000, 'gift_card_owed' => 2000))), 'gift card part returned in part');
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0))), 'bank transfer never arrived: nothing went back');
	pg_assert_false(pg_order_refunded_in_full(pg_test_restore_refunded_order(array('total' => 0))), 'free order');
	pg_assert_false(pg_order_refunded_in_full(array('total' => 10000)), 'a row without refund columns');
}

// The order screen does not offer Restore on such an order and says why.
function test_order_restore_button_refused_when_refunded()
{
	$button = pg_order_view_restore_button('cancelled', 3, true);

	pg_assert_true(strpos($button, 'name="submit_restore_order"') === false, 'nothing to post');
	pg_assert_contains(' disabled', $button, 'the button is disabled');
	pg_assert_contains(h(pg_order_restore_refunded_message()), $button, 'it says why');
	pg_assert_contains('name="submit_restore_order" value="restore"', pg_order_view_restore_button('cancelled', 3, false), 'offered otherwise');
	pg_assert_same('', pg_order_view_restore_button('complete', 0, true), 'only on a cancelled order');
}

// The one restore path refuses, and the three callers answer with its words.
function test_order_restore_callers_answer_the_refusal()
{
	$restore = pg_test_function_source('pg_order_restore_cancelled_locked');
	pg_assert_contains('pg_order_restore_refused(', $restore, 'the restore path checks the refund');

	$root = dirname(__DIR__) . '/pinegrap/';
	foreach (array('view_order.php', 'includes/api/resources/orders.php', 'includes/workspace/changes.php') as $file) {
		$source = (string) file_get_contents($root . $file);
		pg_assert_contains('pg_order_restore_refunded_message()', $source, $file . ' answers that the payment was refunded');
		pg_assert_true(preg_match('/pg_order_restore_cancelled\([^;]*\$restore_refusal\)/', $source) === 1, $file . ' reads the refusal');
	}

	pg_assert_contains('pg_order_restore_refused(', (string) file_get_contents($root . 'view_order.php'), 'the screen asks before drawing the button');
}
