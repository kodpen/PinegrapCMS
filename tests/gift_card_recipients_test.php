<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gift card recipient check at the order preview: every card a
 * gift card line issues needs its recipient row with a valid e-mail address
 * before the order is placed, or the card is issued with no recipient and,
 * with validity days set, an end date in 1971.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');
}

function test_gift_card_recipients_missing_counts_units_without_a_recipient()
{
	pg_assert_true(function_exists('pg_gift_card_recipients_missing'), 'the check has a pure helper');

	if (!function_exists('pg_gift_card_recipients_missing')) {
		return;
	}

	$row = function ($item, $number, $email) {
		return array('order_item_id' => $item, 'quantity_number' => $number, 'recipient_email_address' => $email);
	};

	pg_assert_same(0, pg_gift_card_recipients_missing(array(), array()), 'no gift card line: nothing missing');

	pg_assert_same(0, pg_gift_card_recipients_missing(
		array(7 => 2),
		array($row(7, 1, 'a@example.com'), $row(7, 2, 'b@example.com'))), 'every unit has its recipient');

	// The designer cart saves only the units drawn before the quantity was
	// raised in the same post: units 2 and 3 have no row.
	pg_assert_same(2, pg_gift_card_recipients_missing(
		array(7 => 3),
		array($row(7, 1, 'a@example.com'))), 'units without a row are missing');

	pg_assert_same(1, pg_gift_card_recipients_missing(
		array(7 => 1),
		array($row(7, 1, ''))), 'an empty recipient is missing');

	pg_assert_same(1, pg_gift_card_recipients_missing(
		array(7 => 1),
		array($row(7, 1, 'not an address'))), 'an invalid recipient is missing');

	pg_assert_same(1, pg_gift_card_recipients_missing(
		array(7 => 1, 8 => 1),
		array($row(7, 1, 'a@example.com'), $row(9, 1, 'c@example.com'))), 'a row of another line does not count');

	pg_assert_same(0, pg_gift_card_recipients_missing(
		array(7 => 1),
		array($row(7, 1, 'a@example.com'), $row(7, 2, ''))), 'a row past the line quantity is not asked for');

	pg_assert_same(100, pg_gift_card_recipients_missing(array(7 => 150), array()), 'only the cards the line issues are counted');
}

function test_gift_card_recipients_checked_before_the_order_is_submitted()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_preview.php');
	$check = strpos($source, 'pg_order_gift_card_recipients_missing(');
	$submit = strpos($source, "require(dirname(__FILE__) . '/submit_order.php');");

	pg_assert_true($check !== false, 'order_preview.php checks the recipients');
	pg_assert_true(($check !== false) && ($submit !== false) && ($check < $submit), 'the check runs before submit_order()');
}

function test_gift_card_recipients_missing_reads_spaces_and_odd_quantities()
{
	if (!function_exists('pg_gift_card_recipients_missing')) {
		return;
	}

	$row = function ($item, $number, $email) {
		return array('order_item_id' => $item, 'quantity_number' => $number, 'recipient_email_address' => $email);
	};

	pg_assert_same(1, pg_gift_card_recipients_missing(
		array(7 => 1),
		array($row(7, 1, "   \t "))), 'a recipient of spaces only is missing');

	pg_assert_same(0, pg_gift_card_recipients_missing(
		array(7 => 1),
		array($row('7', '1', ' a@example.com '))), 'surrounding spaces and ids read as text are accepted');

	pg_assert_same(0, pg_gift_card_recipients_missing(
		array(7 => 0, 8 => -2),
		array()), 'a line of no units issues no card and asks for no recipient');

	// A line lowered after its recipients were given keeps the extra rows,
	// and a line raised asks for the new units.
	pg_assert_same(0, pg_gift_card_recipients_missing(
		array(7 => 1),
		array($row(7, 1, 'a@example.com'), $row(7, 2, 'b@example.com'), $row(7, 3, ''))), 'rows past a lowered quantity are not asked for');

	pg_assert_same(1, pg_gift_card_recipients_missing(
		array(7 => 2),
		array($row(7, 1, 'a@example.com'), $row(7, 3, 'c@example.com'))), 'a row for another unit does not stand for a missing one');
}

// A gift card product issues its cards at order completion whether or not
// the store accepts gift cards as payment (Site Settings, "Accept gift
// cards"): the recipient check may not hang on that switch.
function test_gift_card_recipients_checked_whatever_the_accept_switch()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_preview.php');
	$load = strpos($source, "/includes/fn/gift_card_recipients.php'");

	pg_assert_true($load !== false, 'order_preview.php loads the recipient check');

	if ($load === false) {
		return;
	}

	$guard_start = strrpos(substr($source, 0, $load), 'if (');
	$guard = ($guard_start === false) ? '' : substr($source, $guard_start, $load - $guard_start);

	pg_assert_true($guard !== '', 'the check sits under its guard');
	pg_assert_true(strpos($guard, 'ECOMMERCE_GIFT_CARD') === false, 'the guard does not ask for the Accept gift cards switch');
	pg_assert_true(strpos($guard, '$is_gateway_return') !== false, 'a payment return is still left alone');
}

// The designer cart saved a recipient for every unit posted, after it had
// lowered the line's quantity in the same post: the rows of units the line
// no longer holds stayed, and the order screen and its printout listed
// "Gift card (2 of 3)" with no card under it.
function test_gift_card_recipient_unit_kept_only_inside_the_line()
{
	pg_assert_true(function_exists('pg_gift_card_recipient_unit_kept'), 'which units keep a recipient row has a pure helper');

	if (!function_exists('pg_gift_card_recipient_unit_kept')) {
		return;
	}

	pg_assert_true(pg_gift_card_recipient_unit_kept(1, 1), 'the one unit of a line of one');
	pg_assert_true(pg_gift_card_recipient_unit_kept(3, 3), 'the last unit');
	pg_assert_same(false, pg_gift_card_recipient_unit_kept(2, 1), 'a unit above a lowered quantity');
	pg_assert_same(false, pg_gift_card_recipient_unit_kept(0, 3), 'no unit 0');
	pg_assert_same(false, pg_gift_card_recipient_unit_kept(101, 150), 'no unit above the 100 cards a line issues');
}

function test_cart_action_trims_gift_card_recipients_to_the_quantity()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');

	pg_assert_true(strpos($source, "includes/fn/gift_card_recipients.php") !== false, 'the designer cart loads the recipient helpers');
	pg_assert_contains('pg_cart_line_quantity_write($oid, $iid, $q, $line[\'quantity\']);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_posted_lines.php'), 'a lowered quantity drops the rows above it');
	pg_assert_contains('pg_order_item_gift_cards_trim((int) $order_item_id, (int) $quantity);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'));
	pg_assert_true(preg_match_all('/pg_order_item_gift_cards_trim\(/', $source) >= 1, 'and so does the recipient save');
	pg_assert_true(strpos($source, 'pg_gift_card_recipient_unit_kept(') !== false, 'a posted unit above the quantity is not written');
}
