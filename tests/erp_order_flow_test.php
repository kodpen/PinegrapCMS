<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order screen's documents card (includes/erp/order_flow.php):
 * the account the invoice step holds against what the e-document provider
 * would refuse (erp_order_flow_invoice_account_id()), the card its gaps are
 * put right on (erp_order_flow_buyer_card()), and when the reverse step
 * reads an invoice as returned in full (erp_order_flow_returned_in_full()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

// Before the invoice is written, the account it will be written to: a
// returning customer's web order names none (orders.erp_account_id is 0 until
// it is invoiced), and its invoice goes to the contact's account.
function test_erp_order_flow_invoice_account_before_the_invoice()
{
	pg_assert_same(9, erp_order_flow_invoice_account_id(null, 9), 'the contact\'s account');
	pg_assert_same(9, erp_order_flow_invoice_account_id(null, '9'), 'as the database hands it back');
	pg_assert_same(0, erp_order_flow_invoice_account_id(null, 0), 'no account yet: the first invoice opens it');
}

// Once the invoice is written, its own account, whichever account the order
// or the contact names by now.
function test_erp_order_flow_invoice_account_after_the_invoice()
{
	pg_assert_same(7, erp_order_flow_invoice_account_id(array('id' => '31', 'account_id' => '7', 'status' => 'issued'), 9));
	pg_assert_same(7, erp_order_flow_invoice_account_id(array('id' => '31', 'account_id' => '7', 'status' => 'draft'), 0), 'a draft');
}

// The buyer's gaps are put right on the account card when there is an account.
function test_erp_order_flow_buyer_card_of_an_account()
{
	pg_assert_same(array('card' => 'account', 'url' => 'edit_erp_account.php?id=9'),
		erp_order_flow_buyer_card(array('id' => '9', 'contact_id' => '140', 'title' => 'Acme'), 448), 'an account linked to a contact');
	pg_assert_same(array('card' => 'account', 'url' => 'edit_erp_account.php?id=9'),
		erp_order_flow_buyer_card(array('id' => '9', 'contact_id' => '0'), 448), 'an account without a contact');
}

// A new customer's first order has no account yet: the invoice opens it from
// the contact card and the order's billing block (erp_account_data_for_contact(),
// unsaved and without an id). The account form, filled in the same way, holds
// every field the provider asks for and is behind the ERP's own gate; the
// contact card has no district and its street brings the whole address.
function test_erp_order_flow_buyer_card_of_the_account_to_open()
{
	pg_assert_same(array('card' => 'new_account', 'url' => 'add_erp_account.php?contact_id=139&order_id=448'),
		erp_order_flow_buyer_card(array('kind' => 'customer', 'title' => 'Acme Hotels', 'contact_id' => 139), 448));
	pg_assert_same(array('card' => 'new_account', 'url' => 'add_erp_account.php?contact_id=139&order_id=448'),
		erp_order_flow_buyer_card(array('id' => 0, 'contact_id' => '139'), '448'), 'an id of 0 is no account');
	pg_assert_same(array('card' => 'new_account', 'url' => 'add_erp_account.php?contact_id=139'),
		erp_order_flow_buyer_card(array('contact_id' => 139), 0), 'without an order the form is filled from the card');
	pg_assert_same(array('card' => '', 'url' => ''), erp_order_flow_buyer_card(array('title' => 'Acme Hotels'), 448), 'neither');
}

// A free order's invoice comes to 0.00. Nothing has been returned until a
// return stands against it, so a cancelled order's 0.00 invoice is still to
// be cancelled or answered with a return, not read as returned in full.
function test_erp_order_flow_zero_invoice_returned_only_with_a_return()
{
	pg_assert_false(erp_order_flow_returned_in_full(0, 0, 0), 'a 0.00 invoice without a return');
	pg_assert_false(erp_order_flow_returned_in_full('0', '0', 0), 'as the database hands it back');
	pg_assert_true(erp_order_flow_returned_in_full(0, 0, 1), 'a 0.00 invoice answered with a return');
}

// Any other invoice is measured in money, whatever the number of returns.
function test_erp_order_flow_invoice_returned_in_full_by_money()
{
	pg_assert_false(erp_order_flow_returned_in_full(100000, 0, 0), 'nothing returned');
	pg_assert_false(erp_order_flow_returned_in_full(100000, 40000, 1), 'part returned');
	pg_assert_true(erp_order_flow_returned_in_full(100000, 100000, 1), 'all returned');
	pg_assert_true(erp_order_flow_returned_in_full('100000', '100000', 2), 'over two returns, as the database hands it back');
}

// The delivery note's notice says only what went onto the invoice: the date
// and the carrier are written apart (erp_waybill_write_back()).
function test_erp_order_flow_written_back_message()
{
	pg_assert_same('', erp_order_flow_written_back_message(array()), 'nothing written');
	pg_assert_same('', erp_order_flow_written_back_message(array('order_ship_date' => '2026-11-02')), 'only the order');
	pg_assert_same('The shipment date was written onto the invoice, which had none.',
		erp_order_flow_written_back_message(array('invoice_shipment_date' => '2026-11-02')), 'a note with no carrier');
	pg_assert_same('The carrier was written onto the invoice, which had none.',
		erp_order_flow_written_back_message(array('invoice_carrier' => 'Cargo')));
	pg_assert_same('The shipment date and the carrier were written onto the invoice, which had none.',
		erp_order_flow_written_back_message(array('invoice_shipment_date' => '2026-11-02', 'invoice_carrier' => 'Cargo')));
}

// An invoice written again after a cancel takes over the note still tied to
// the cancelled one; a note on a live invoice stays where it is.
function test_erp_order_flow_waybill_takes_invoice()
{
	pg_assert_same(true, erp_order_flow_waybill_takes_invoice(0, null), 'no invoice yet');
	pg_assert_same(true, erp_order_flow_waybill_takes_invoice('83', 'cancelled'), 'the cancelled invoice');
	pg_assert_same(true, erp_order_flow_waybill_takes_invoice(83, null), 'an invoice no longer there');
	pg_assert_same(false, erp_order_flow_waybill_takes_invoice(83, 'issued'));
	pg_assert_same(false, erp_order_flow_waybill_takes_invoice(83, 'paid'));
	pg_assert_same(false, erp_order_flow_waybill_takes_invoice(83, 'draft'));
}

// Cancelling takes the allocations off first, so with allocations it needs
// the cash right, like the invoice screen's "remove allocation".
function test_erp_order_flow_cancel_refusal()
{
	pg_assert_same('', erp_order_flow_cancel_refusal(0, false), 'nothing allocated');
	pg_assert_same('', erp_order_flow_cancel_refusal(2, true), 'the cash right');
	pg_assert_true(erp_order_flow_cancel_refusal(1, false) !== '', 'allocations without the cash right');
}

// The card's cancel button asks the invoice screen's question.
function test_erp_order_flow_cancel_confirm()
{
	pg_assert_same('Cancel PGF1? It keeps its number and stays in the register as cancelled. This cannot be undone.',
		erp_order_flow_cancel_confirm('PGF1', false, ''));
	pg_assert_true(strpos(erp_order_flow_cancel_confirm('PGF1', false, 'Acme'), 'taken back at Acme first') !== false, 'at the provider');
	pg_assert_true(strpos(erp_order_flow_cancel_confirm('PGF1', true, 'Acme'), 'here too?') !== false, 'cancelled on the provider screen');
}

// The read-only accountant keeps the links that read and loses every button
// and link that writes.
function test_erp_order_flow_readonly_step()
{
	$step = erp_order_flow_readonly_step(array(
		'state' => 'ready',
		'action' => 'invoice',
		'disabled_action' => 'waybill',
		'goto' => array('label' => 'Record the refund', 'url' => 'add_erp_receipt.php?direction=payment', 'icon' => 'bi-cash'),
		'print' => array('label' => 'Print', 'url' => 'get_erp_invoice_pdf.php?id=3'),
		'links' => array(
			array('label' => 'View', 'url' => 'edit_erp_invoice.php?id=3'),
			array('label' => 'PDF', 'url' => 'get_erp_invoice_pdf.php?id=3', 'blank' => true),
			array('label' => 'Write it on the form', 'url' => 'add_erp_waybill.php?invoice_id=3'),
			array('label' => 'Issue the return invoice', 'url' => 'add_erp_return.php?invoice_id=3'),
		),
	));

	pg_assert_same('', $step['action'], 'no step action');
	pg_assert_same('', $step['disabled_action'], 'no greyed action either');
	pg_assert_same(false, isset($step['goto']), 'no goto button');
	pg_assert_same('ready', $step['state'], 'the state stays');
	pg_assert_same('get_erp_invoice_pdf.php?id=3', $step['print']['url'], 'print stays');
	pg_assert_same(array('edit_erp_invoice.php?id=3', 'get_erp_invoice_pdf.php?id=3'), array_column($step['links'], 'url'), 'only the reading links');
}

// The refund step opens the payment form, which takes the cash right: a
// clerk without it is told so on the card instead of being sent to a refusal.
function test_erp_order_flow_refund_refusal()
{
	pg_assert_same('', erp_order_flow_refund_refusal(true), 'the cash right');
	pg_assert_true(erp_order_flow_refund_refusal(false) !== '', 'without the cash right');
}

// The account's credit stands in for an order whose money is tied to nothing,
// but the sale can owe back no more than it was worth: a walk-in account
// holds the credit of every counter sale.
function test_erp_order_flow_guessed_owed()
{
	pg_assert_same(10000, erp_order_flow_guessed_owed(-10000, 10000), 'the credit is the sale');
	pg_assert_same(4000, erp_order_flow_guessed_owed(-4000, 10000), 'less credit than the sale');
	pg_assert_same(10000, erp_order_flow_guessed_owed(-500000, 10000), 'other sales\' credit is left out');
	pg_assert_same(0, erp_order_flow_guessed_owed(0, 10000), 'no credit');
	pg_assert_same(0, erp_order_flow_guessed_owed(2500, 10000), 'the account owes');
	pg_assert_same(0, erp_order_flow_guessed_owed('-3000', 0), 'a 0.00 sale took nothing');
}

// One movement as the refund step reads it: its currency, amount, home value.
function erp_order_flow_test_money($currency, $amount, $base, $date = '2026-12-10')
{
	return array('currency' => $currency, 'amount' => $amount, 'amount_base' => $base, 'doc_date' => $date);
}

// The rates of a shop in dollars: the euro's by day, the yen's.
function erp_order_flow_test_rate($code, $date)
{
	$euro = array('2026-12-10' => 1.12, '2026-12-20' => 1.20);

	if ($code === 'USD') {
		return 1.0;
	}

	return ($code === 'EUR') ? (float) $euro[$date] : (($code === 'JPY') ? 0.0067 : 0.0);
}

// 100.00 EUR taken is 100.00 EUR given back whatever the rate did: the
// invoice was issued at 1.10, the money came at 1.12 and goes back at 1.20.
function test_erp_order_flow_money_owed_in_the_invoice_currency()
{
	$in = array(erp_order_flow_test_money('EUR', 10000, 11200));

	pg_assert_same(array('currency' => 'EUR', 'in' => 10000, 'worth' => 0, 'owed' => 10000),
		erp_order_flow_money_count($in, array(), 0, 0, 'EUR', 'erp_order_flow_test_rate'), 'the invoice was cancelled');

	$out = array(erp_order_flow_test_money('EUR', 10000, 12000, '2026-12-20'));
	pg_assert_same(0, erp_order_flow_money_count($in, $out, 0, 0, 'EUR', 'erp_order_flow_test_rate')['owed'], 'paid back');
	pg_assert_same(0, erp_order_flow_money_count($in, array(), 0, 10000, 'EUR', 'erp_order_flow_test_rate')['owed'], 'given as store credit');
}

// 30.00 EUR of 100.00 EUR returned and paid back at another rate: 0.20 of
// the home currency stayed owed for good.
function test_erp_order_flow_part_refund_ends()
{
	$in = array(erp_order_flow_test_money('EUR', 10000, 11600));
	$out = array(erp_order_flow_test_money('EUR', 3000, 3600, '2026-12-20'));

	pg_assert_same(3000, erp_order_flow_money_count($in, array(), 7000, 0, 'EUR', 'erp_order_flow_test_rate')['owed'], 'before the payment');
	pg_assert_same(0, erp_order_flow_money_count($in, $out, 7000, 0, 'EUR', 'erp_order_flow_test_rate')['owed'], 'after it');
}

// 100.00 EUR paid with ¥16,251: of 30.00 EUR that came back ¥4,875 are owed,
// where ¥4,875.30 was asked for.
function test_erp_order_flow_money_share_in_whole_yen()
{
	$in = array(array('currency' => 'JPY', 'amount' => 1625100, 'amount_base' => 11000, 'doc_date' => '2030-01-02'));
	$rate = function ($code) { return array('EUR' => 1.1, 'JPY' => 0.0067688)[$code] ?? 1.0; };
	$money = erp_order_flow_money_count($in, array(), 7000, 0, 'EUR', $rate);

	pg_assert_same(array('JPY', 1625100), array($money['currency'], $money['in']));
	pg_assert_same(0, $money['owed'] % 100, 'whole yen');
	pg_assert_true(abs($money['owed'] - 487500) <= 100, 'the share of what came back');
}

// A till in another currency: the payment counts at the rate of its day.
function test_erp_order_flow_refund_from_another_till()
{
	$in = array(erp_order_flow_test_money('EUR', 10000, 11200));
	$out = array(erp_order_flow_test_money('USD', 12000, 12000, '2026-12-20'));

	pg_assert_same(0, erp_order_flow_money_count($in, $out, 0, 0, 'EUR', 'erp_order_flow_test_rate')['owed'], '120.00 USD on a day at 1.20 is 100.00 EUR');

	$out = array(erp_order_flow_test_money('USD', 6000, 6000, '2026-12-20'));
	pg_assert_same(5000, erp_order_flow_money_count($in, $out, 0, 0, 'EUR', 'erp_order_flow_test_rate')['owed'], 'half of it leaves half');

	// 3,333 yen are 22.33 dollars; the cent's rounding is worth a yen.
	$in = array(erp_order_flow_test_money('JPY', 333300, 2233));
	$out = array(erp_order_flow_test_money('USD', 2233, 2233));
	pg_assert_same(0, erp_order_flow_money_count($in, $out, 0, 0, 'JPY', 'erp_order_flow_test_rate')['owed'], 'rounding is not owed');
}

// 7.77 dollars of an order of 3,300 yen went back at 0.0067: 1,159.70 yen,
// but nobody can send the 30 hundredths that would close it.
function test_erp_order_flow_money_owes_whole_yen()
{
	$in = array(erp_order_flow_test_money('JPY', 330000, 2211));
	$out = array(erp_order_flow_test_money('USD', 777, 777, '2026-12-20'));

	pg_assert_same(214000, erp_order_flow_money_count($in, $out, 0, 0, 'JPY', 'erp_order_flow_test_rate')['owed']);

	// 3,307 yen paid back with 22.16 dollars, 3,307.46 yen, and 3,301 with 22.11, 3,300.00.
	foreach (array(330700 => 2216, 330100 => 2211) as $yen => $cents) {
		$in = array(erp_order_flow_test_money('JPY', $yen, $cents));
		$out = array(erp_order_flow_test_money('USD', $cents, $cents, '2026-12-20'));
		pg_assert_same(0, erp_order_flow_money_count($in, $out, 0, 0, 'JPY', 'erp_order_flow_test_rate')['owed'], 'a cent cannot name the last yen');
	}
}

// All of the money came in one other currency: it goes back in that one, and
// a part return gives back the same share of it.
function test_erp_order_flow_money_taken_in_another_currency()
{
	$in = array(erp_order_flow_test_money('USD', 11200, 11200));

	pg_assert_same(array('currency' => 'USD', 'in' => 11200, 'worth' => 0, 'owed' => 11200),
		erp_order_flow_money_count($in, array(), 0, 0, 'EUR', 'erp_order_flow_test_rate'), 'cancelled');
	pg_assert_same(array('currency' => 'USD', 'in' => 11200, 'worth' => 7840, 'owed' => 3360),
		erp_order_flow_money_count($in, array(), 7000, 0, 'EUR', 'erp_order_flow_test_rate'), '30.00 EUR of it returned');

	$in[] = erp_order_flow_test_money('EUR', 5000, 6000, '2026-12-20');
	$mixed = erp_order_flow_money_count($in, array(), 0, 0, 'EUR', 'erp_order_flow_test_rate');
	pg_assert_same(array('EUR', 15000), array($mixed['currency'], $mixed['owed']), 'two currencies: the invoice\'s');
}

// An order in the home currency is counted as it always was.
function test_erp_order_flow_money_of_a_home_order()
{
	$in = array(erp_order_flow_test_money('USD', 10000, 10000));
	$out = array(erp_order_flow_test_money('USD', 1000, 1000));

	pg_assert_same(array('currency' => 'USD', 'in' => 10000, 'worth' => 7000, 'owed' => 2000),
		erp_order_flow_money_count($in, $out, 7000, 0, 'USD', 'erp_order_flow_test_rate'));
	pg_assert_same(0, erp_order_flow_money_count(array(), array(), 0, 0, 'USD', 'erp_order_flow_test_rate')['owed'], 'no money came in');
}

// "Mark refund as processed" on an order paid in cash or by bank transfer was
// told as a card payment the provider had refunded.
function test_erp_order_flow_refund_marked_by_hand_is_no_card_refund()
{
	pg_assert_same(false, erp_order_flow_paid_by_card(array('transaction_id' => '', 'payment_method' => 'Offline Payment')));
	pg_assert_same(false, erp_order_flow_paid_by_card(array('transaction_id' => '', 'payment_method' => '')), 'a counter sale');
	pg_assert_same(true, erp_order_flow_paid_by_card(array('transaction_id' => 'pi_1', 'payment_method' => '')));
	pg_assert_same(true, erp_order_flow_paid_by_card(array('transaction_id' => '', 'payment_method' => 'Credit/Debit Card')));

	pg_assert_same('', erp_order_flow_refund_marked(array('refund_status' => 'manual_required')), 'a refund that waits');
	pg_assert_same(lang('On the order the refund is marked as processed.'), erp_order_flow_refund_marked(array('refund_status' => 'refunded', 'payment_method' => '')), 'by hand');
	pg_assert_same(lang('The card payment has already been refunded through the payment provider.'), erp_order_flow_refund_marked(array('refund_status' => 'refunded', 'transaction_id' => 'pi_1')), 'by card');
}

// The figure travels with its currency, and the payment form takes both.
function test_erp_order_flow_refund_link_names_its_currency()
{
	$flow = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_receipt.php');

	pg_assert_contains("'&amount=' . \$money['owed'] . '&currency=' . rawurlencode(\$money['currency'])", $flow, 'the link');
	pg_assert_false(strpos($flow, "erp_money_out(\$money['owed'])") !== false, 'the sentence is not in the home currency');
	pg_assert_contains('$preset_currency = $preset_amount_currency;', $form, 'the form');
}

// An issued invoice keeps the seller it was issued with: what the store has
// not entered yet is said before the number is spent.
function test_erp_order_flow_says_what_the_seller_lacks()
{
	$empty = array('address_1' => '', 'address_2' => '', 'city' => '', 'state' => '', 'zip_code' => '');
	$typed = array('address_1' => 'Strada Fabricii 5', 'city' => 'Cluj-Napoca') + $empty;

	pg_assert_same(array('address', 'number'), pg_invoice_seller_gaps($empty, ' ', 399));
	pg_assert_same(array('address'), pg_invoice_seller_gaps($empty, 'RO12345674', 399));
	pg_assert_same(array('number'), pg_invoice_seller_gaps($typed, '', 399));
	pg_assert_same(array(), pg_invoice_seller_gaps($typed, '', 0), 'a store that charges no tax may have no number');
	pg_assert_same(array(), pg_invoice_seller_gaps($typed, 'RO12345674', 399));
	pg_assert_same(array(), pg_invoice_seller_gaps(null, 'RO12345674', 399), 'an address that could not be read is no gap');

	pg_assert_same('', pg_invoice_seller_gaps_text(array()));
	pg_assert_contains('neither', pg_invoice_seller_gaps_text(array('address', 'number')));
	pg_assert_contains('address', pg_invoice_seller_gaps_text(array('address')));
	pg_assert_contains('tax number', pg_invoice_seller_gaps_text(array('number')));
	pg_assert_contains('pg_invoice_seller_gaps(', pg_test_function_source('erp_order_flow_state'));
}

// Site Settings open from the manager role up: below it the step draws no way
// there and says who fills the gap in.
function test_erp_order_flow_leads_to_the_organization_only_who_may_open_it()
{
	$flow = preg_replace('/\s+/', ' ', pg_test_function_source('erp_order_flow_state'));

	pg_assert_contains("\$settings_open = defined('USER_ROLE') && is_numeric(USER_ROLE) && ((int) USER_ROLE < 3);", $flow);
	pg_assert_contains("if (\$settings_open) { \$step['links'][] = array('label' => lang('Organization')", $flow, 'the link');
	pg_assert_contains("!\$settings_open && !empty(\$_SESSION['sessionuserid'])) { \$seller .= ' ' . lang('A manager can fix this.');", $flow, 'the sentence, never in the background');
}
