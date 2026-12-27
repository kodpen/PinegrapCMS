<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a link's offer code (?o=) whose offer has not begun, opened by a
 * visitor who has a cart. The code was dropped without a word, so the cart
 * charged the full price once the offer ran. It now waits beside the cart
 * (includes/fn/cart_offer_code.php) and goes onto the order at the first
 * cart view on which the offer runs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_offer_code.php');

function offer_link_before_start_test_offer($status, $start, $end)
{
	return array('status' => $status, 'start_date' => $start, 'end_date' => $end);
}

function test_offers_state()
{
	$today = '2026-12-24';
	$runs = offer_link_before_start_test_offer('enabled', '2026-12-24', '2026-12-24');
	$tomorrow = offer_link_before_start_test_offer('enabled', '2026-12-25', '2026-12-25');
	$off = offer_link_before_start_test_offer('disabled', '2026-12-01', '2026-12-24');
	$off_later = offer_link_before_start_test_offer('disabled', '2026-12-25', '2026-12-31');
	$ended = offer_link_before_start_test_offer('enabled', '2026-12-01', '2026-12-23');
	$off_ended = offer_link_before_start_test_offer('disabled', '2026-12-01', '2026-12-23');

	pg_assert_same('', pg_offers_state(array(), $today), 'a code of no offer');
	pg_assert_same('running', pg_offers_state(array($runs), $today), 'first and last day');
	pg_assert_same('running', pg_offers_state(array($tomorrow, $runs), $today), 'one of them runs');
	pg_assert_same('later', pg_offers_state(array($tomorrow), $today), 'starts tomorrow');
	pg_assert_same('later', pg_offers_state(array($ended, $tomorrow), $today), 'one ended, one to come');
	pg_assert_same('later', pg_offers_state(array($off), $today), 'switched off, last day not passed');
	pg_assert_same('later', pg_offers_state(array($off_later), $today), 'switched off and starts later');
	pg_assert_same('ended', pg_offers_state(array($ended), $today), 'ended');
	pg_assert_same('ended', pg_offers_state(array($off_ended), $today), 'ended and switched off');
	pg_assert_same('ended', pg_offers_state(array(offer_link_before_start_test_offer('enabled', '2026-12-30', '2026-12-26')), $today), 'ends before it starts: never runs');
}

function test_waiting_offer_code_step()
{
	$waiting = array('code' => 'HOUR', 'order_id' => 12, 'order_code' => '');
	$beside = array('code' => 'HOUR', 'order_id' => 12, 'order_code' => 'SAVE10');
	$yes = function () { return true; };
	$no = function () { return false; };

	pg_assert_same('wait', pg_waiting_offer_code_step($waiting, 12, '', 'later', $no), 'waits');
	pg_assert_same('wait', pg_waiting_offer_code_step($beside, 12, 'SAVE10', 'later', $no), 'never over the applied code');
	pg_assert_same('write', pg_waiting_offer_code_step($waiting, 12, '', 'running', $yes), 'runs: written, the conditions met or not');
	pg_assert_same('write', pg_waiting_offer_code_step($beside, 12, 'save10 ', 'running', $no), 'the later link replaces the code from before it');
	pg_assert_same('wait', pg_waiting_offer_code_step($beside, 12, 'SAVE10', 'running', $yes), 'a cart it gives nothing keeps its discount');
	pg_assert_same('write', pg_waiting_offer_code_step($beside, 12, '', 'running', $yes), 'the shopper took the old code off');

	foreach (array('running', 'later') as $state) {
		pg_assert_same('drop', pg_waiting_offer_code_step($waiting, 12, 'TYPED', $state, $no), $state . ': a code taken in between stays');
		pg_assert_same('drop', pg_waiting_offer_code_step($beside, 12, 'TYPED', $state, $no), $state . ': the same over an older code');
		pg_assert_same('drop', pg_waiting_offer_code_step($waiting, 12, 'hour', $state, $no), $state . ': the order has it already');
	}

	pg_assert_same('drop', pg_waiting_offer_code_step($waiting, 12, '', 'ended', $no), 'ended meanwhile');
	pg_assert_same('drop', pg_waiting_offer_code_step($waiting, 12, '', '', $no), 'offer deleted or key code switched off');
	pg_assert_same('wait', pg_waiting_offer_code_step($waiting, 0, '', 'running', $no), 'the order was placed: kept for the next cart');
	pg_assert_same('wait', pg_waiting_offer_code_step($waiting, 15, 'OTHER', 'later', $no), 'another cart: its own code is no choice made after the link');
	pg_assert_same('write', pg_waiting_offer_code_step($waiting, 15, 'OTHER', 'running', $no), 'another cart: as a running link');
}

// No page shows an offer before it starts, so the cart does not speak of it.
function test_a_waiting_code_is_not_spoken_of()
{
	foreach (array('pg_cart_take_session_offer_code', 'pg_cart_waiting_offer_code_look') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_true(strpos($source, 'add_notice') === false, $function . ': no notice');
		pg_assert_true(strpos($source, 'mark_error') === false, $function . ': no error');
	}
}

// The help says what the limit counts: one order, or each recipient of it
// where one order can go to several; the switch under it adds the customer's
// earlier orders.
function test_max_quantity_says_it_counts_for_one_order()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/product_builder.php');
	$field = substr($source, (int) strpos($source, 'id="maximum_quantity"'), 700);

	pg_assert_true(strpos($field, "ECOMMERCE_SHIPPING && (ECOMMERCE_RECIPIENT_MODE === 'multi-recipient')") !== false, 'the condition');
	pg_assert_true(strpos($field, "? lang('Counted for each recipient of one order, unless the switch below is on.')") !== false, 'several recipients');
	pg_assert_true(strpos($field, ": lang('Counted for one order, unless the switch below is on.')") !== false, 'one recipient');
}
