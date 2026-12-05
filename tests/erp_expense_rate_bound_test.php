<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An expense in another currency refuses a rate past what the rate column
 * keeps and a total too large in the home currency, as an invoice does: the
 * expense save converted any typed rate, so a figure past the integer range
 * came out of erp_to_base() as a random number or a PHP 8.5 warning.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_expense_save_bounds_the_rate_and_the_base_total()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	$save = substr($source, strpos($source, 'function erp_expense_save_check('));
	$convert = strpos($save, '$total_base = ');

	$refusal = strpos($save, 'erp_exchange_rate_refusal($exchange_rate)');
	$fits = strpos($save, 'erp_base_amount_fits($figures[\'total\'], $exchange_rate)');

	pg_assert_true($refusal !== false, 'the rate is bounded');
	pg_assert_true($fits !== false, 'the base total is bounded');
	pg_assert_true(($refusal < $convert) && ($fits < $convert), 'both before the conversion');
}

function test_erp_expense_rate_bounds_refuse_what_overflows()
{
	pg_assert_true(erp_exchange_rate_refusal(ERP_MAX_EXCHANGE_RATE * 10) !== '');
	pg_assert_same(false, erp_base_amount_fits(100000000000000, 999999999.0));
	pg_assert_same(true, erp_base_amount_fits(12345, 36.25));
}
