<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the balance check on money leaving a till (includes/erp/cash.php,
 * erp_till_outflow_row_refusal() and erp_till_outflow_refusal()): a till of
 * kind cash (the drawer, a received-cheque portfolio) never goes below zero
 * on a transfer, a payment or an expense, and one already below zero pays
 * nothing until money comes in; bank, POS and credit card tills may run
 * below zero. The cheque module's own postings skip the check, because the
 * given-cheques till is below zero between the giving and the bank's payment.
 * A back-dated outflow is held against what the till held on its own date
 * and on every later day (erp_till_dated_outflow_refusal()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

// The body of one function in a source file, up to the next top-level function.
function erp_till_below_zero_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_erp_till_below_zero_cash_till_pays_only_what_it_holds()
{
	$refused = lang('Not enough balance in the till.');

	pg_assert_same($refused, erp_till_outflow_row_refusal(array('kind' => 'cash', 'balance' => 71200), 500000), 'a transfer larger than the drawer is refused');
	pg_assert_same('', erp_till_outflow_row_refusal(array('kind' => 'cash', 'balance' => 71200), 71200), 'the drawer may be emptied to zero');
	pg_assert_same('', erp_till_outflow_row_refusal(array('kind' => 'cash', 'balance' => 71200), 100), 'a smaller amount passes');
	pg_assert_same($refused, erp_till_outflow_row_refusal(array('kind' => 'cash', 'balance' => 0), 100), 'an empty portfolio pays nothing');
	pg_assert_same($refused, erp_till_outflow_row_refusal(array('kind' => 'cash', 'balance' => -428800), 1), 'a till already below zero refuses its next outflow');
	pg_assert_same($refused, erp_till_outflow_row_refusal(array('kind' => 'cash', 'balance' => '71200'), '71201'), 'database strings are compared as numbers');
}

function test_erp_till_below_zero_bank_pos_and_card_tills_stay_free()
{
	foreach (array('bank', 'pos', 'credit_card') as $kind) {
		pg_assert_same('', erp_till_outflow_row_refusal(array('kind' => $kind, 'balance' => 0), 500000), $kind . ' may go below zero');
		pg_assert_same('', erp_till_outflow_row_refusal(array('kind' => $kind, 'balance' => -100), 100), $kind . ' already below zero still pays');
	}

	pg_assert_same('', erp_till_outflow_row_refusal(null, 100), 'a missing till is refused by the till checks, not here');
}

// The till row is read locked, so two outflows at once cannot both pass on
// the same balance.
function test_erp_till_below_zero_reads_the_till_locked()
{
	$body = erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_till_outflow_refusal');

	pg_assert_contains('FROM erp_cash_accounts', $body, 'the till row is read');
	pg_assert_contains('FOR UPDATE', $body, 'with the row locked');
	pg_assert_contains('erp_till_dated_outflow_refusal(', $body, 'and judged by the dated rule');
	pg_assert_contains('doc_date >=', $body, 'the days from the movement\'s date on are read');
}

// The issue's steps: the till held 0 until a receipt of 1,000 on 15 December;
// a payment of 800 dated 5 December is refused on its own date, although
// the till holds 1,000 today.
function test_erp_till_below_zero_back_dated_outflow_is_held_on_its_date()
{
	$refused = lang(array('string' => 'The till did not hold enough on {var:1}.', 'vars' => array(erp_till_day_label('2026-12-05'))));

	pg_assert_same($refused, erp_till_dated_outflow_refusal('cash', 80000, '2026-12-05', 0, array('2026-12-15' => 100000)), 'the payment before the receipt is refused');
	pg_assert_same('', erp_till_dated_outflow_refusal('cash', 80000, '2026-12-15', 0, array('2026-12-15' => 100000)), 'the same payment on the receipt\'s day passes');
	pg_assert_same('', erp_till_dated_outflow_refusal('cash', 80000, '2026-12-16', 100000, array()), 'and after it');
}

// Covered on its own date, but a later payment already spent the money: the
// first day the outflow would cross is named.
function test_erp_till_below_zero_covered_on_its_date_but_not_later()
{
	$days = array('2026-12-03' => 100000, '2026-12-08' => -90000, '2026-12-12' => 50000);
	$refused = lang(array('string' => 'The till did not hold enough on {var:1}.', 'vars' => array(erp_till_day_label('2026-12-08'))));

	pg_assert_same($refused, erp_till_dated_outflow_refusal('cash', 20000, '2026-12-03', 0, $days), 'the later day is named');
	pg_assert_same('', erp_till_dated_outflow_refusal('cash', 10000, '2026-12-03', 0, $days), 'an amount every day covers passes');
	pg_assert_same('', erp_till_dated_outflow_refusal('cash', 20000, '2026-12-12', 10000, array('2026-12-12' => 50000)), 'dated after the low day it passes');
}

// Emptying the till to exactly zero on a day is allowed; a cent more is not.
function test_erp_till_below_zero_dated_outflow_may_empty_the_till()
{
	$days = array('2026-12-05' => 30000, '2026-12-09' => -30000, '2026-12-10' => 40000);

	pg_assert_same('', erp_till_dated_outflow_refusal('cash', 10000, '2026-12-05', 10000, $days), 'zero on 9 December is allowed');
	pg_assert_contains(erp_till_day_label('2026-12-09'), erp_till_dated_outflow_refusal('cash', 10001, '2026-12-05', 10000, $days), 'one more is refused on 9 December');
	pg_assert_same('', erp_till_dated_outflow_refusal('cash', 50000, '2026-12-20', 50000, array()), 'a day with no movements holds the balance before it');
}

// When the till does not hold enough today either, the plain sentence stays.
function test_erp_till_below_zero_dated_outflow_short_today()
{
	$refused = lang('Not enough balance in the till.');

	pg_assert_same($refused, erp_till_dated_outflow_refusal('cash', 80000, '2026-12-05', 0, array('2026-12-15' => 50000)), 'short on every day');
	pg_assert_same($refused, erp_till_dated_outflow_refusal('cash', 100, '2026-12-17', -428800, array()), 'a till already below zero');
	pg_assert_same($refused, erp_till_dated_outflow_refusal('cash', '71201', '2026-12-17', '71200', array('2026-12-17' => '0')), 'database strings are compared as numbers');
}

// Bank, POS and card tills may run below zero on any day.
function test_erp_till_below_zero_dated_outflow_bank_tills_stay_free()
{
	foreach (array('bank', 'pos', 'credit_card') as $kind) {
		pg_assert_same('', erp_till_dated_outflow_refusal($kind, 80000, '2026-12-05', 0, array('2026-12-15' => 100000)), $kind . ' may go below zero on a past day');
	}

	pg_assert_same('', erp_till_dated_outflow_refusal('', 80000, '2026-12-05', 0, array()), 'a missing till is refused by the till checks, not here');
}

// Every door passes the movement's date to the check.
function test_erp_till_below_zero_doors_pass_the_movement_date()
{
	pg_assert_contains("erp_till_outflow_refusal(\$cash_account_id, \$amount, (string) (\$data['doc_date'] ?? ''))", erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_post_receipt_check'), 'a payment');
	pg_assert_contains("erp_till_outflow_refusal(\$cash_account_id, \$amount, (string) (\$data['doc_date'] ?? ''))", erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_post_receipt'), 'a payment under the lock');
	pg_assert_contains("erp_till_outflow_refusal(\$from_id, \$amount, (string) (\$data['doc_date'] ?? ''))", erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_post_transfer'), 'a transfer');
	pg_assert_contains('$paid_date)', erp_till_below_zero_test_body('includes/erp/expenses.php', 'erp_expense_payment_refusal'), 'an expense payment');
	pg_assert_contains('erp_till_outflow_refusal((int) $from[\'id\'], $amount, $date)', erp_till_below_zero_test_body('includes/erp/api_cash.php', 'erp_api_cash_transfers_create'), 'an API transfer and its dry run');
}

function test_erp_till_below_zero_transfer_is_checked_inside_its_transaction()
{
	$body = erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_post_transfer');
	$begin = strpos($body, 'erp_tx_begin()');
	$check = strpos($body, 'erp_till_outflow_refusal($from_id, $amount,');
	$write = strpos($body, "erp_cash_post(\$shared + array('cash_account_id' => \$from_id");

	pg_assert_true($check !== false, 'the from-till balance is checked');
	pg_assert_true(($begin !== false) && ($check > $begin) && ($check < $write), 'after the transaction starts and before the first movement');
	pg_assert_contains("empty(\$data['allow_below_zero'])", $body, 'the cheque module may skip it');
}

function test_erp_till_below_zero_payment_is_checked_before_and_inside_its_transaction()
{
	$check = erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_post_receipt_check');
	pg_assert_contains('erp_till_outflow_refusal($cash_account_id, $amount,', $check, 'a rehearsal meets the refusal');
	pg_assert_contains('!$is_collection', $check, 'only money going out is checked');
	pg_assert_contains("empty(\$data['allow_below_zero'])", $check, 'the cheque module may skip it');

	$post = erp_till_below_zero_test_body('includes/erp/cash.php', 'erp_post_receipt');
	$begin = strpos($post, 'erp_tx_begin()');
	$again = strpos($post, 'erp_till_outflow_refusal($cash_account_id, $amount,');
	$write = strpos($post, '$cash_id = erp_cash_post(');

	pg_assert_true(($again !== false) && ($again > $begin) && ($again < $write), 'asked again under the lock before the movement');
}

function test_erp_till_below_zero_expense_payment_is_checked()
{
	$refusal = erp_till_below_zero_test_body('includes/erp/expenses.php', 'erp_expense_payment_refusal');
	pg_assert_contains("erp_till_outflow_refusal((int) (\$payment['cash_account_id'] ?? 0), (int) (\$expense['total_amount'] ?? 0), \$paid_date)", $refusal, 'the payment is held against the till balance');

	// Paying on the spot names the amount the payment will take.
	$save = erp_till_below_zero_test_body('includes/erp/expenses.php', 'erp_expense_save_check');
	pg_assert_contains("'total_amount' => \$columns['total_amount']", $save, 'the save check passes the total');

	// The same refusal is asked inside the transaction, under the expense's lock.
	$post = erp_till_below_zero_test_body('includes/erp/expenses.php', 'erp_expense_post_payment');
	pg_assert_contains('erp_expense_payment_refusal($expense, $payment)', $post, 'and again inside the transaction');
}

function test_erp_till_below_zero_cheque_postings_skip_the_check()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cheques.php');
	$doors = substr_count($source, '= erp_post_receipt(array(') + substr_count($source, '= erp_post_transfer(array(');

	pg_assert_same(3, $doors, 'the cheque module posts through three calls');
	// The entry and endorse or bounce leave the cheque's own till; collect
	// and pay skip it only for that till (erp_cheque_step_skips_below_zero()),
	// so paying out of a cash drawer chosen as the bank is checked.
	pg_assert_same(2, substr_count($source, "'allow_below_zero' => true,"), 'two of them always skip the balance check');
	pg_assert_same(1, substr_count($source, "'allow_below_zero' => erp_cheque_step_skips_below_zero(\$from_till, \$cheque),"), 'the transfer skips it only for the cheque\'s own till');
}

// The API refuses the same and cannot ask for the skip.
function test_erp_till_below_zero_api_gives_the_same_refusal()
{
	$transfer = erp_till_below_zero_test_body('includes/erp/api_cash.php', 'erp_api_cash_transfers_create');
	$check = strpos($transfer, 'erp_till_outflow_refusal((int) $from[\'id\'], $amount, $date)');
	$stop = strpos($transfer, 'api_dry_run_stop(');

	pg_assert_true(($check !== false) && ($check < $stop), 'a transfer is checked before the dry run stops');

	foreach (array('includes/erp/api_cash.php', 'includes/erp/api_resources.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'allow_below_zero') !== false, $file . ' never skips the check');
	}
}

// A bank, POS or card till below zero is not switched to a cash till; a
// cash till keeps its kind whatever its balance.
function test_erp_till_below_zero_kind_change_to_cash()
{
	$refused = lang('A till below zero cannot be made a cash till.');

	pg_assert_same($refused, erp_till_kind_refusal('bank', 'cash', -4250), 'a bank till below zero cannot become a drawer');
	pg_assert_same('', erp_till_kind_refusal('bank', 'cash', 0), 'an empty bank till may become a drawer');
	pg_assert_same('', erp_till_kind_refusal('pos', 'cash', 8750), 'a till in credit may become a drawer');
	pg_assert_same('', erp_till_kind_refusal('cash', 'cash', -4250), 'a drawer already below zero keeps its kind');
	pg_assert_same('', erp_till_kind_refusal('cash', 'bank', -4250), 'any till may become a bank till');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_till.php');
	pg_assert_contains("\$liveform->mark_error('kind', \$refusal)", $edit, 'the edit screen refuses the kind on its field');
}
