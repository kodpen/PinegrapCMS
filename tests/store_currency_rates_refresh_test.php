<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rate refresh writes a fetched rate into currencies.exchange_rate
 * (decimal(10,5)) only when the column can keep it: a rate that rounds to
 * 0.00000 made the currency drop out of every picker and showed its prices
 * as 0.00, and a rate above 99999.99999 was cut to the column's top. Such a
 * code is reported as failed, as the screens refuse the same rates.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_store_currency_rate_storable_keeps_a_rate_the_column_holds()
{
	pg_assert_same('0.02650', pg_store_currency_rate_storable(0.0265));
	pg_assert_same('34.12346', pg_store_currency_rate_storable('34.123456'));
	pg_assert_same('0.00001', pg_store_currency_rate_storable(0.0000074), 'half a step rounds up');
	pg_assert_same('99999.99999', pg_store_currency_rate_storable(99999.99999));
}

function test_store_currency_rate_storable_refuses_a_rate_that_rounds_to_zero()
{
	pg_assert_same('', pg_store_currency_rate_storable(0.000004));
	pg_assert_same('', pg_store_currency_rate_storable(0));
	pg_assert_same('', pg_store_currency_rate_storable(-1));
	pg_assert_same('', pg_store_currency_rate_storable('abc'));
}

function test_store_currency_rate_storable_refuses_a_rate_above_the_column()
{
	pg_assert_same('', pg_store_currency_rate_storable(100000));
	pg_assert_same('', pg_store_currency_rate_storable(99999.999996), 'rounds past the top');
}

function test_store_currency_rates_refresh_writes_only_a_storable_rate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php');
	$refresh = substr($source, strpos($source, 'function pg_store_currency_rates_refresh('));

	pg_assert_contains('$store_rate = pg_store_currency_rate_storable($fetched[$code][\'rate\']);', $refresh, 'the refresh rounds through the check');
	pg_assert_true(strpos($refresh, 'number_format((float) $fetched[$code][\'rate\'], 5') === false, 'no unchecked rounding of the fetched rate');
}
