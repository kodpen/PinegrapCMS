<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A transfer between tills of two currencies (includes/erp/cash.php): both
 * amounts are given, each row keeps its till's currency, amount and base
 * figure, and the gap between the two base figures is the exchange
 * difference. It used to be refused, so a card provider's payout in the
 * store's currency could not leave the till kept in the charged one.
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

function erp_transfer_two_currencies_test_rate($rate)
{
	return array('rate' => $rate, 'rate_date' => '2026-12-18', 'source' => 'frankfurter');
}

function test_erp_transfer_two_currencies_payout_in_the_store_currency()
{
	// 200.00 EUR left, 228.00 USD arrived, the day's rate is 1.10.
	$money = erp_transfer_sides('EUR', 'USD', 20000, 22800, 'USD', '2026-12-20', erp_transfer_two_currencies_test_rate(1.10), false);

	pg_assert_same('', $money['error'], 'the transfer is taken');
	pg_assert_same(array('amount' => 20000, 'currency' => 'EUR', 'exchange_rate' => 1.10, 'exchange_rate_date' => '2026-12-18', 'exchange_rate_source' => 'frankfurter', 'amount_base' => 22000), $money['out'], 'the euro till leaves at the day\'s rate');
	pg_assert_same(array('amount' => 22800, 'currency' => 'USD', 'exchange_rate' => 1.0, 'exchange_rate_date' => '2026-12-20', 'exchange_rate_source' => 'base', 'amount_base' => 22800), $money['in'], 'the bank account takes what arrived');
	pg_assert_same(800, $money['difference'], 'what the rate gave');
}

function test_erp_transfer_two_currencies_the_other_way_takes_it_back()
{
	$rate = erp_transfer_two_currencies_test_rate(1.10);
	$there = erp_transfer_sides('EUR', 'USD', 20000, 22800, 'USD', '2026-12-20', $rate, false);
	$back = erp_transfer_sides('USD', 'EUR', 22800, 20000, 'USD', '2026-12-20', false, $rate);

	pg_assert_same($there['out'], $back['in'], 'the euro till gets its row back');
	pg_assert_same($there['in'], $back['out'], 'the bank account gives its row back');
	pg_assert_same(0, $there['difference'] + $back['difference'], 'and the difference with them');
}

function test_erp_transfer_two_currencies_between_two_foreign_tills()
{
	$money = erp_transfer_sides('EUR', 'GBP', 10000, 8500, 'USD', '2026-12-20', erp_transfer_two_currencies_test_rate(1.10), erp_transfer_two_currencies_test_rate(1.28));

	pg_assert_same(11000, $money['out']['amount_base'], 'the euros at their rate');
	pg_assert_same(10880, $money['in']['amount_base'], 'the pounds at theirs');
	pg_assert_same(-120, $money['difference'], 'what the bank kept is a loss');
}

function test_erp_transfer_two_currencies_without_a_recorded_rate()
{
	$money = erp_transfer_sides('EUR', 'USD', 20000, 22800, 'USD', '2026-12-20', false, false);
	pg_assert_same(22800, $money['out']['amount_base'], 'the side with no rate takes the other side\'s figure');
	pg_assert_same(1.14, $money['out']['exchange_rate'], 'at the rate the two amounts make');
	pg_assert_same('manual', $money['out']['exchange_rate_source'], 'which nobody recorded');
	pg_assert_same(0, $money['difference'], 'so there is no difference to count');

	$money = erp_transfer_sides('EUR', 'GBP', 10000, 8500, 'USD', '2026-12-20', erp_transfer_two_currencies_test_rate(1.10), false);
	pg_assert_same(11000, $money['in']['amount_base'], 'one recorded rate is enough for two foreign tills');

	$money = erp_transfer_sides('EUR', 'GBP', 10000, 8500, 'USD', '2026-12-20', false, false);
	pg_assert_true($money['error'] !== '', 'with neither there is nothing to measure the money with');
	pg_assert_same('amount', $money['field'], 'and the refusal has a box');
}

function test_erp_transfer_two_currencies_with_no_decimals_and_with_three()
{
	// 31,000 JPY for 200.00 USD: every amount is kept in hundredths.
	$money = erp_transfer_sides('USD', 'JPY', 20000, 3100000, 'USD', '2026-12-20', false, erp_transfer_two_currencies_test_rate(0.0064));
	pg_assert_same(19840, $money['in']['amount_base'], 'yen in dollars');
	pg_assert_same(-160, $money['difference'], 'and the difference');

	// A store kept in yen sells dollars.
	$money = erp_transfer_sides('USD', 'JPY', 20000, 3100000, 'JPY', '2026-12-20', erp_transfer_two_currencies_test_rate(154.0), false);
	pg_assert_same(3080000, $money['out']['amount_base'], 'dollars in yen');
	pg_assert_same(20000, $money['difference'], '200 yen gained');

	// 100.00 KWD for 325.50 USD.
	$money = erp_transfer_sides('KWD', 'USD', 10000, 32550, 'USD', '2026-12-20', erp_transfer_two_currencies_test_rate(3.25), false);
	pg_assert_same(32500, $money['out']['amount_base'], 'dinars in dollars');
	pg_assert_same(50, $money['difference'], 'and the difference');
}

function test_erp_transfer_two_currencies_needs_both_amounts()
{
	$money = erp_transfer_sides('EUR', 'USD', 20000, 0, 'USD', '2026-12-20', erp_transfer_two_currencies_test_rate(1.10), false);
	pg_assert_contains('EUR', $money['error'], 'the refusal names the currencies');
	pg_assert_same('amount_received', $money['field'], 'and the box that is empty');

	$money = erp_transfer_sides('USD', 'IDR', 1, 900000000000000, 'USD', '2026-12-20', false, false);
	pg_assert_same('amount_received', $money['field'], 'two amounts that make no rate the book can keep are refused');

	$money = erp_transfer_sides('EUR', 'USD', 999999999999999, 100, 'USD', '2026-12-20', erp_transfer_two_currencies_test_rate(99999.0), false);
	pg_assert_same('amount', $money['field'], 'a base figure past the bound names its own box');
}

function test_erp_transfer_one_currency_takes_one_amount()
{
	pg_assert_same('', erp_transfer_received_refusal('EUR', 20000, 0), 'nothing said of what arrived');
	pg_assert_same('', erp_transfer_received_refusal('EUR', 20000, 20000), 'the same amount said twice');
	pg_assert_contains('EUR', erp_transfer_received_refusal('EUR', 20000, 19900), 'another amount is refused, not dropped');
}

function test_erp_transfer_two_currencies_doors()
{
	$post = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/cash.php');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_cash.php');

	foreach (array('the posting' => $post, 'the API' => $api) as $door => $source) {
		pg_assert_contains('= erp_transfer_money(', $source, $door . ' works both rows out in one place');
		pg_assert_true(strpos($source, 'a transfer has to stay in one') === false, $door . ' no longer refuses two currencies');
	}
}

function test_erp_transfer_two_currencies_form()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_transfer.php');

	pg_assert_contains("'amount_received' => \$sent['amount_received']", $form, 'the form sends what arrived');
	pg_assert_contains("!isset(\$_POST['amount_received'])", $form, 'a figure left from an earlier try is not read');
	pg_assert_true(strpos($form, "'name' => 'exchange_rate'") === false, 'no rate is asked for');
}

function test_erp_transfer_two_currencies_cash_flow_counts_the_difference()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/cashflow.php');

	$options = array('from' => '2026-12-01', 'to' => '2026-12-03', 'group' => 'day', 'till' => 0);
	$opening = array('opening' => 100000, 'foreign_tills' => 1);
	$sums = array(
		array('bucket' => '2026-12-01', 'direction' => 'in', 'total' => 5000, 'movements' => 1),
		array('bucket' => '2026-12-03', 'direction' => 'out', 'total' => 2000, 'movements' => 1),
	);

	// 200.00 EUR booked at 220.00 left and 228.00 arrived on the 2nd.
	$report = erp_cashflow_build($options, $opening, $sums, array(array('bucket' => '2026-12-02', 'total' => 800)));
	pg_assert_same(array(105000, 105800, 103800), array_column($report['rows'], 'balance'), 'the balance moves on the transfer\'s date');
	pg_assert_same(array(0, 800, 0), array_column($report['rows'], 'difference'), 'as a figure of its own');
	pg_assert_same(array(5000, 2000, 3000, 800, 2), array($report['in'], $report['out'], $report['net'], $report['difference'], $report['count']), 'neither in nor out, nor a movement');
	pg_assert_same(103800, $report['closing'], 'the closing the tills add up to');
	pg_assert_same(true, $report['has_difference'], 'and its column is drawn');

	$report = erp_cashflow_build($options, $opening, $sums, array());
	pg_assert_same(103000, $report['closing'], 'with no such transfer the report reads as before');
	pg_assert_same(false, $report['has_difference'], 'without the column');
}
