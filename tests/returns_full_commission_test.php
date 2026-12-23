<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the affiliate commission of an order given back in full through
 * Returns (includes/fn/returns.php): the refund that gives back the last of
 * the order's money voids it by the cancellation's own code; a partial
 * refund moves nothing.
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

// Whether a refund of $amount completes an order with this much left.
function returns_full_commission_completes($method, $amount, $remaining, $gift_card_owed, $waiting = false)
{
	return pg_return_refund_completes_order(
		array('remaining' => $remaining, 'gift_card_owed' => $gift_card_owed, 'payment_waiting' => $waiting),
		pg_return_refund_split($method, $amount, $remaining, $gift_card_owed));
}

// 100.00 in two returns: the first leaves money, the second takes the last.
function test_returns_full_commission_second_return_completes()
{
	pg_assert_same(false, returns_full_commission_completes('manual', 4000, 10000, 0), 'the first of two');
	pg_assert_same(true, returns_full_commission_completes('manual', 6000, 6000, 0), 'the second reaches the total');
	pg_assert_same(true, returns_full_commission_completes('driver', 10000, 10000, 0), 'one refund of the whole');
	pg_assert_same(false, returns_full_commission_completes('driver', 9999, 10000, 0), 'one minor unit short');
}

// Shipping or a fee the shop kept stays on the order.
function test_returns_full_commission_shipping_kept()
{
	pg_assert_same(false, returns_full_commission_completes('manual', 10000, 11500, 0));
}

// What gift cards and store credit paid is part of the order's money.
function test_returns_full_commission_gift_card_part()
{
	pg_assert_same(false, returns_full_commission_completes('driver', 4000, 4000, 6000), 'the card part is still owed');
	pg_assert_same(true, returns_full_commission_completes('credit', 6000, 0, 6000), 'then given back as store credit');
	pg_assert_same(true, returns_full_commission_completes('credit', 10000, 4000, 6000), 'both at once');
	pg_assert_same(false, returns_full_commission_completes('credit', 9000, 4000, 6000), 'part of the card part');
}

// A payment that has not arrived shows nothing left, and the sale stands.
function test_returns_full_commission_payment_waiting()
{
	pg_assert_same(false, returns_full_commission_completes('credit', 2000, 0, 2000, true));
	pg_assert_same(true, returns_full_commission_completes('credit', 2000, 0, 2000, false));
}

// A refund of 0 gives nothing back: a commission changed by hand since stays.
function test_returns_full_commission_zero_refund()
{
	pg_assert_same(false, returns_full_commission_completes('manual', 0, 0, 0));
}

// The site log line, '' when nothing changed.
function test_returns_full_commission_line()
{
	pg_assert_same('', pg_return_commission_line('1001', 0, 0));
	pg_assert_contains('#1001', pg_return_commission_line('1001', 1, 0));
	pg_assert_true(pg_return_commission_line('1001', 0, 2) !== '', 'a stopped profile alone is told');
}

// The voiding runs once the refund stands, before the locks are let go, and
// by the cancellation's function.
function test_returns_full_commission_runs_after_the_refund()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$start = strpos($source, 'function pg_return_refund($return_id');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	$commit = strpos($body, 'erp_tx_commit()');
	$asked = strpos($body, 'pg_return_refund_completes_order($plan, $split)');
	$void = strpos($body, 'pg_order_cancel_commissions($return[\'order_id\'], $user_id)');

	pg_assert_true(($commit !== false) && ($asked > $commit) && ($void > $asked), 'after the last step that can take the refund back');
	pg_assert_true(strrpos($body, '$release();') > $void, 'under the refund locks');
	pg_assert_same(false, strpos($source, 'UPDATE commissions'), 'no second copy of the voiding');
}
