<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of ERP receipts, tills and transfers (includes/erp/cash.php,
 * edit_erp_till.php): two receipts at once on one invoice both closed its whole
 * open amount; a transfer between two foreign-currency tills without a
 * recorded rate wrote its base figure one to one; a till taken off while it
 * still held money dropped that money out of every total; a receipt rate too
 * large for the rate column or the base figure was written anyway.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');

// The body of one function in a source file, up to the next top-level function.
function erp_receipt_till_hunt_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_erp_receipt_till_hunt_receipt_locks_the_invoice_it_closes()
{
	$body = erp_receipt_till_hunt_test_body('includes/erp/cash.php', 'erp_post_receipt');
	$begin = strpos($body, 'erp_tx_begin()');
	$lock = strpos($body, 'erp_receipt_invoice_row($invoice_id, true)');

	pg_assert_true($begin !== false, 'the receipt opens a transaction');
	pg_assert_true(($lock !== false) && ($lock > $begin), 'the invoice is read again with a row lock inside the transaction');
	pg_assert_contains("(\$lock ? ' FOR UPDATE' : '')", erp_receipt_till_hunt_test_body('includes/erp/cash.php', 'erp_receipt_invoice_row'), 'the lock the reader takes');
}

function test_erp_receipt_till_hunt_passive_till_must_be_empty()
{
	$refused = lang('This till still holds money. Move it to another till with a transfer before setting this one to passive.');

	pg_assert_same($refused, erp_till_passive_refusal(1, '0', 125000), 'an active till holding money is not taken off');
	pg_assert_same($refused, erp_till_passive_refusal('1', '0', -5000), 'a card till still owing is not taken off');
	pg_assert_same('', erp_till_passive_refusal(1, '0', 0), 'an empty till may be taken off');
	pg_assert_same('', erp_till_passive_refusal(1, '1', 125000), 'a till staying active keeps its money');
	pg_assert_same('', erp_till_passive_refusal(0, '0', 125000), 'a till already passive is saved as it is');
	pg_assert_same('', erp_till_passive_refusal(0, '1', 0), 'a passive till may be made active again');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_till.php');
	pg_assert_true(strpos($source, 'erp_till_passive_refusal(') !== false, 'the till form asks it');
}

function test_erp_receipt_till_hunt_transfer_rate()
{
	pg_assert_same(32.5, erp_transfer_rate_pick(array('rate' => 32.5), 0), 'the recorded rate of the day');
	pg_assert_same(32.5, erp_transfer_rate_pick(array('rate' => 32.5), 30.0), 'the recorded rate wins over a sent one');
	pg_assert_same(30.0, erp_transfer_rate_pick(false, 30.0), 'a sent rate stands in when none is recorded');
	pg_assert_same(0.0, erp_transfer_rate_pick(false, 0), 'no rate at all is 0, never one to one');
	pg_assert_same(0.0, erp_transfer_rate_pick(null, null), 'nothing sent is 0');

	$body = erp_receipt_till_hunt_test_body('includes/erp/cash.php', 'erp_transfer_money');
	pg_assert_true(strpos($body, 'erp_transfer_rate_pick(') !== false, 'the transfer picks its rate with it');
	pg_assert_true(strpos($body, "(float) (\$data['exchange_rate'] ?? 1)") === false, 'no fallback to a rate of 1 is left');
}

function test_erp_receipt_till_hunt_receipt_rate_bounds()
{
	pg_assert_same('', erp_receipt_rate_refusal(150000, 32.5), 'an ordinary rate passes');
	pg_assert_same(lang('The exchange rate is too large.'), erp_receipt_rate_refusal(100, 2000000000.0), 'a rate the column cannot store is refused');
	pg_assert_same(lang('The amount is too large in the home currency.'), erp_receipt_rate_refusal(999999999999999, 99999.0), 'an amount whose base figure would not be an integer is refused');

	$body = erp_receipt_till_hunt_test_body('includes/erp/cash.php', 'erp_post_receipt_check');
	pg_assert_true(strpos($body, 'erp_receipt_rate_refusal(') !== false, 'the receipt check asks it');
}

function test_erp_receipt_till_hunt_rate_refusal_names_its_box()
{
	pg_assert_same('', erp_receipt_rate_refusal_field(150000, 32.5), 'an ordinary rate names no box');
	pg_assert_same('exchange_rate', erp_receipt_rate_refusal_field(100, 1000000000000.0), 'a rate the column cannot store is the Exchange rate box');
	pg_assert_same('amount', erp_receipt_rate_refusal_field(999999999999999, 99999.0), 'a base figure past the bound is the Amount box');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_receipt.php');
	pg_assert_true(strpos($source, 'erp_receipt_rate_refusal_field(') !== false, 'Add Receipt marks the box before it posts');
}

function test_erp_receipt_till_hunt_transfer_rate_is_bounded()
{
	foreach (array('erp_transfer_money', 'erp_transfer_sides') as $function) {
		pg_assert_contains('erp_receipt_rate_refusal(', erp_receipt_till_hunt_test_body('includes/erp/cash.php', $function), $function . '() bounds the rate');
	}

	$body = erp_receipt_till_hunt_test_body('includes/erp/cash.php', 'erp_post_transfer');
	$asked = strpos($body, 'erp_transfer_money(');
	$begin = strpos($body, 'erp_tx_begin()');
	pg_assert_true(($asked !== false) && ($begin !== false) && ($asked < $begin), 'a transfer bounds its rate before the transaction');

	$api = erp_receipt_till_hunt_test_body('includes/erp/api_cash.php', 'erp_api_cash_transfers_create');
	$asked = strpos($api, 'erp_transfer_money(');
	$dry = strpos($api, 'api_dry_run_stop(');
	pg_assert_true(($asked !== false) && ($dry !== false) && ($asked < $dry), 'the API transfer bounds its rate before the dry run');
}
