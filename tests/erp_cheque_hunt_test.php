<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cheque and note faults found in includes/erp/cheques.php and
 * the cheque API: the rate a bounce is posted at, the date a deposit asks
 * for, and the rehearsals that passed what the real call refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cheques.php');

// A bounce sends back the money the cheque's receipt took in: at that
// receipt's rate the two cancel out on the account in the main currency too.
// At the rate of the bounce day the customer was left owing the difference
// with no invoice or exchange line behind it.
function test_erp_cheque_bounce_rate_is_the_receipts_own()
{
	$receipt = array('currency' => 'USD', 'exchange_rate' => '30.50000000', 'exchange_rate_date' => '2026-03-02', 'exchange_rate_source' => 'tcmb');
	$rate = erp_cheque_bounce_receipt_rate($receipt, 'USD');

	pg_assert_true(is_array($rate), 'a receipt in the portfolio currency gives its rate');
	pg_assert_same('USD', $rate['currency'], 'the currency is kept');
	pg_assert_same(30.5, $rate['rate'], 'the receipt\'s own rate');
	pg_assert_same('2026-03-02', $rate['rate_date'], 'the receipt\'s rate date');
	pg_assert_same('tcmb', $rate['source'], 'the receipt\'s rate source');
	pg_assert_same('', $rate['error'], 'no error');
}

function test_erp_cheque_bounce_rate_falls_back_when_the_receipt_cannot_give_one()
{
	pg_assert_same(null, erp_cheque_bounce_receipt_rate(null, 'USD'), 'no receipt: the rate of the day');
	pg_assert_same(null, erp_cheque_bounce_receipt_rate(array('currency' => 'EUR', 'exchange_rate' => '33', 'exchange_rate_date' => '2026-03-02', 'exchange_rate_source' => ''), 'USD'), 'another currency: the rate of the day');
	pg_assert_same(null, erp_cheque_bounce_receipt_rate(array('currency' => 'USD', 'exchange_rate' => '0', 'exchange_rate_date' => '2026-03-02', 'exchange_rate_source' => ''), 'USD'), 'no usable rate: the rate of the day');
}

// The step and the API both take the bounce's rate from the one place.
function test_erp_cheque_bounce_uses_the_step_rate()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/cheques.php');
	$step = substr($src, (int) strpos($src, 'function erp_cheque_step('));
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_cash.php');
	$api_step = substr($api, (int) strpos($api, 'function erp_api_cheques_step('));

	pg_assert_contains('erp_cheque_step_rate(', $step, 'the step asks the step rate');
	pg_assert_contains('erp_cheque_step_rate(', $api_step, 'the API asks the step rate');
}

// Handing a cheque to the bank moves no money and keeps no date, and its form
// has no date box: a cheque taken on a later day could not be deposited, the
// refusal naming a date nobody could change.
function test_erp_cheque_deposit_asks_no_date()
{
	pg_assert_same(false, erp_cheque_step_is_dated('deposit'), 'a deposit is not dated');

	foreach (array('collect', 'endorse', 'bounce', 'pay') as $step) {
		pg_assert_same(true, erp_cheque_step_is_dated($step), $step . ' is dated');
	}
}

// The rehearsal answers as the call: an amount past the cheque's limit, and
// a bank paying a given cheque out of a drawer that does not hold it.
function test_erp_cheque_api_rehearsal_asks_the_calls_refusals()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_cash.php');
	$create = substr($api, (int) strpos($api, 'function erp_api_cheques_create('));
	$create = substr($create, 0, (int) strpos($create, 'api_dry_run_stop('));
	$step = substr($api, (int) strpos($api, 'function erp_api_cheques_step('));
	$step = substr($step, 0, (int) strpos($step, 'api_dry_run_stop('));

	pg_assert_contains('erp_cheque_amount_refusal(', $create, 'the create rehearsal asks the amount limit');
	pg_assert_contains('erp_till_outflow_refusal(', $step, 'the pay rehearsal asks what the bank till holds');
	pg_assert_contains('erp_cheque_step_is_dated(', $step, 'the API skips the date of a deposit too');
}
