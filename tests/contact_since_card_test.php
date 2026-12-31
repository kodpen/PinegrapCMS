<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a record of an earlier holder of its contact number takes
 * nothing from the card of today's holder where the card is read and nothing
 * is sent (includes/fn/contact_number_since.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Three records each time: the earlier holder's of contact 7, today's
 * holder's, and one as old of contact 10, a number given once.
 */
function test_contact_since_card()
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_since_card_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	if (is_array($got) && !empty($got['skipped'])) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	if (!is_array($got)) {
		return;
	}

	foreach (array('leave_', 'leave_many_') as $door) {
		pg_assert_same(array(0, 7, 10, 0), $got[$door . 'order'], $door . 'order');
		pg_assert_same(array(0, 7, 10, 0), $got[$door . 'form'], $door . 'form');
		pg_assert_same(array(70, 70, 70, 70), $got[$door . 'booking'], 'a booking is found by its person');
	}

	$tax = array('/', '7777777777/Office 7', '1010101010/Office 10');
	pg_assert_same($tax, $got['tax_by_id'], 'an order named by its id');
	pg_assert_same($tax, $got['tax_by_row'], 'a row of orders');
	pg_assert_same($tax, $got['tax_named'], 'the contact given with the order');
	pg_assert_same('7777777777/Office 7', $got['tax_no_order'], 'a sale that is no order yet: the contact was just picked');
	pg_assert_same(array('1' => '', '2' => '7777777777', '3' => '1010101010'), $got['vat'], 'a subscription');
	pg_assert_same(array(true, false, false), $got['gift_missing_before'], 'a membership on the card is not what the earlier holder paid for');
	pg_assert_same(array('1' => null, '2' => 'M7', '3' => 'M10'), $got['shipworks'], 'the order stays, without a member number');
	pg_assert_same(array('', 'M7|page', 'M10|page', 'M7|account'), $got['paid_mail'], 'an order without an account names no number of today\'s card; an account\'s own does');
	pg_assert_same(array('', 'R1|page', 'R1|page', '|account'), $got['receipt_page'], 'the page of the order');
	pg_assert_same(array('', 'R1|page', 'R1|page', 'R1|account'), $got['receipt_placed'], 'an order being placed gets the number it gives');
	$plan = array('plan_1' => null, 'plan_2' => 'Ada Holder', 'plan_3' => 'Ten Once');
	pg_assert_same(array('', 'Ada Holder', 'Ten Once'), $got['author'], 'the name a submission is signed with');
	pg_assert_same(array(2, 3), $got['search'], 'a submission is not found by a name of the card');
	pg_assert_same(array(false, true, true), $got['waits'], 'a membership on the card is not what the order gave');
	pg_assert_same(array('1' => array(false, false), '2' => array(true, true), '3' => array(true, true)), $got['carts'], 'the mail of a left cart would find nobody');
	pg_assert_same(array('1' => null, '2' => 'ada@example.test', '3' => 'ten@example.test', '4' => 'ada@example.test'), $got['account'], 'an older account the card names is today\'s holder\'s');
	pg_assert_same($plan + array('picked' => 'Ada Holder'), $got['drawer'], 'a contact just picked has no day');
	pg_assert_same($plan, $got['api'], 'one page may hold both');
	pg_assert_same(array('untouched' => 7, 'same' => 7, 'chosen' => 10, 'cleared' => 0), $got['saved'], 'a save that leaves the customer alone keeps the number');
	pg_assert_same(array('1' => null, '2' => 'Ada Holder', '3' => 'Ten Once'), $got['plan_named']);
	pg_assert_same(array('1' => array(7, null), '2' => array(7, 'Ada Holder'), '3' => array(10, 'Ten Once')), $got['plan_time'], 'a time cut from a series keeps the number and whose it was');
	pg_assert_same(array('Ten Once', 'Ten Once'), $got['plan_chosen'], 'a customer chosen is stored');
	pg_assert_same(array('2' => 'Ada Holder', '3' => 'Ten Once'), $got['runs']);
	pg_assert_same(array('1' => array(false, 'view_contacts.php'), '2' => array(true, 'edit_contact.php?id=7'), '3' => array(true, 'edit_contact.php?id=10')), $got['bell']);
	pg_assert_same(array('1' => '', '2' => '7777777777', '3' => '1010101010'), $got['filled_with'], 'the orders filled once');
}
