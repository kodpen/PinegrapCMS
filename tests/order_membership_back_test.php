<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for taking back the membership days an order sold
 * (includes/fn/order_membership_back.php): what a cancellation or a refunded
 * return does to the member's end date, what other orders keep, the calls in
 * the cancel, restore and return refund paths, and the cancel box's line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

function _order_membership_line($days, $quantity, $id = 1)
{
	return array('order_item_id' => $id, 'membership_renewal' => $days, 'quantity' => $quantity);
}

function test_order_membership_back_days_are_the_days_times_the_units()
{
	pg_assert_same(425, pg_order_membership_back_days(array(_order_membership_line('365', '1'), _order_membership_line('30', '2'))), 'every line adds its days');
	pg_assert_same(0, pg_order_membership_back_days(array(_order_membership_line('365', 0))), 'no units left');
	pg_assert_same(0, pg_order_membership_back_days(array()), 'no membership line');
	pg_assert_same(3000000, pg_order_membership_back_days(array(_order_membership_line('9999999', 9))), 'as far as a date reaches');
}

function test_order_membership_back_cancel_takes_the_days_off_the_end()
{
	pg_assert_same(array('action' => 'update', 'expiration_date' => '2027-06-01'),
		pg_order_membership_back_plan('M1', '2028-05-31', 365, '', '2026-12-22'), 'a leap year is counted in calendar days');
	pg_assert_same(array('action' => 'update', 'expiration_date' => '2026-12-22'),
		pg_order_membership_back_plan('M1', '2027-01-21', 30, '', '2026-12-22'), 'an end that is today stays open today');
}

function test_order_membership_back_counts_calendar_days_over_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	$plan = pg_order_membership_back_plan('M1', '2027-04-10', 30, '', '2026-12-22');
	$spring = pg_order_membership_back_plan('M1', '2027-11-10', 30, '', '2026-12-22');
	date_default_timezone_set($zone);

	pg_assert_same('2027-03-11', $plan['expiration_date'], 'over the short day');
	pg_assert_same('2027-10-11', $spring['expiration_date'], 'over the long day');
}

function test_order_membership_back_an_end_in_the_past_closes_the_membership()
{
	pg_assert_same(array('action' => 'close', 'expiration_date' => '2026-12-21'),
		pg_order_membership_back_plan('M1', '2027-01-20', 30, '', '2026-12-22'), 'closed as an expiry: it ended yesterday');
	pg_assert_same(array('action' => 'none', 'expiration_date' => ''),
		pg_order_membership_back_plan('M1', '2026-12-21', 30, '', '2026-12-22'), 'one that has ended is left as it is');
}

function test_order_membership_back_never_touches_a_membership_without_an_end()
{
	$lifetime = array('action' => 'lifetime', 'expiration_date' => '');

	foreach (array('0000-00-00', '', null) as $end) {
		pg_assert_same($lifetime, pg_order_membership_back_plan('M1', $end, 365, '', '2026-12-22'), 'no end: ' . var_export($end, true));
	}

	$none = array('action' => 'none', 'expiration_date' => '');
	pg_assert_same($none, pg_order_membership_back_plan('', '0000-00-00', 365, '', '2026-12-22'), 'not a member');
	pg_assert_same($none, pg_order_membership_back_plan('M1', '0000-00-00', 0, '', '2026-12-22'), 'nothing to take: no word about it');
}

function test_order_membership_back_leaves_the_days_other_orders_paid_for()
{
	$today = '2026-06-10';

	// January's thirty days ran out; June's order paid for the rest.
	pg_assert_same(array('action' => 'none', 'expiration_date' => ''),
		pg_order_membership_back_plan('M1', '2026-07-01', 30, '2026-07-01', $today), 'the newer order keeps its days');
	pg_assert_same(array('action' => 'update', 'expiration_date' => '2026-07-01'),
		pg_order_membership_back_plan('M1', '2026-07-11', 30, '2026-07-01', $today), 'cut to what the other order gives');
	pg_assert_same(array('action' => 'update', 'expiration_date' => '2026-09-01'),
		pg_order_membership_back_plan('M1', '2026-10-01', 30, '2026-07-01', $today), 'days staff added stay');
	pg_assert_same(array('action' => 'close', 'expiration_date' => '2026-01-31'),
		pg_order_membership_back_plan('M1', '2026-07-01', 30, '2026-01-31', $today), 'the days that stay are over: closed with their last day');
}

// Two units, one returned and refunded, then the order cancelled: each unit
// goes once.
function test_order_membership_back_partial_return_then_cancel()
{
	$lines = array(_order_membership_line('30', '2', 7), _order_membership_line('365', '1', 8));

	pg_assert_same(30, pg_order_membership_back_days(pg_order_folder_access_return_lines($lines, array(7 => 1))), 'the return takes its unit');
	pg_assert_same(395, pg_order_membership_back_days(pg_order_folder_access_held($lines, array(7 => 1))), 'the cancel takes the rest');
}

function test_order_membership_back_called_on_cancel_restore_and_return_refund()
{
	$ecommerce = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$returns = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

	pg_assert_same(1, substr_count($ecommerce, 'pg_order_membership_take_back($order_id);'), 'a cancellation takes them back');
	pg_assert_same(1, substr_count($ecommerce, 'pg_order_membership_give_again($order_id);'), 'a restore gives them again');
	pg_assert_same(1, substr_count($returns, 'pg_order_refund_rights_back($return[\'order_id\'], $returned_quantities, '), 'a refunded return takes its units');
	pg_assert_same(1, substr_count($module, 'pg_order_complete_line_membership($line,'), 'given through the completion\'s function');
	pg_assert_same(2, substr_count($module, "<=> 'marketplace'"), 'a marketplace order gave no days: neither taken nor counted');
}

function test_order_membership_back_cancel_box_line()
{
	pg_assert_same(null, pg_order_membership_cancel_effect('none', '', ''), 'nothing happens: no line');

	$update = pg_order_membership_cancel_effect('update', '05/31/2028', '06/01/2027');
	pg_assert_same('membership', $update['key'], 'key');
	pg_assert_same(array('05/31/2028', '06/01/2027'), $update['text']['vars'], 'both dates');

	$close = pg_order_membership_cancel_effect('close', '01/20/2027', '12/21/2026');
	pg_assert_same('The membership this order sold ends now.', $close['text']['string'], 'closed');

	$lifetime = pg_order_membership_cancel_effect('lifetime', '', '');
	pg_assert_same('The member has no end date, so no membership days are taken back.', $lifetime['text']['string'], 'lifetime');

	foreach (array($update, $close, $lifetime) as $effect) {
		pg_assert_true(in_array($effect['tone'], array('secondary', 'warning', 'info'), true) && (strpos($effect['icon'], 'bi-') === 0), 'drawn as the other lines');
	}
}

function test_order_membership_back_cancel_box_line_stands_in_the_cancel_s_order()
{
	$keys = function (array $effects) {
		return array_map(function ($effect) {
			return $effect['key'];
		}, $effects);
	};
	$facts = array('commissions' => 1, 'event_places' => 2, 'invoice' => 'SAT1');
	$line = pg_order_membership_cancel_effect('close', '', '');

	pg_assert_same(array('mail', 'commissions', 'membership', 'event_places', 'invoice'), $keys(pg_order_membership_cancel_effects_with(pg_order_cancel_effects($facts), $line)), 'before the event places');
	pg_assert_same(array('mail', 'membership'), $keys(pg_order_membership_cancel_effects_with(pg_order_cancel_effects(array()), $line)), 'last when nothing follows');
	pg_assert_same(array('mail'), $keys(pg_order_membership_cancel_effects_with(pg_order_cancel_effects(array()), null)), 'no line');
}

// A family on one member id: the cancellation takes each of them out of the
// membership contact group, so the restore puts each of them back.
function test_order_membership_back_a_restore_puts_every_sharer_into_the_group()
{
	$contacts = array(
		array('id' => '5', 'expiration_date' => '2027-12-22'),
		array('id' => '6', 'expiration_date' => '2027-12-22'),
		array('id' => '7', 'expiration_date' => '2028-03-01'),
		array('id' => '8', 'expiration_date' => '0000-00-00'),
	);

	pg_assert_same(array(6, 5), pg_order_membership_joining(6, '2027-12-22', $contacts), 'the buyer and the one with the same end, once each');
	pg_assert_same(array(9), pg_order_membership_joining('9', '2027-12-22', array()), 'a member alone');

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');
	pg_assert_contains("foreach (pg_order_membership_joining(\$order['contact_id'], \$member['expiration_date'], \$contacts) as \$contact_id) {", $module, 'the restore joins them all');
}
