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
	pg_assert_same('0.02650000', pg_store_currency_rate_storable(0.0265));
	pg_assert_same('34.12345600', pg_store_currency_rate_storable('34.123456'));
	pg_assert_same('34.12345679', pg_store_currency_rate_storable('34.123456789'), 'rounded, not cut');
	pg_assert_same('0.00000001', pg_store_currency_rate_storable(0.0000000074), 'half a step rounds up');
	pg_assert_same('0.00003630', pg_store_currency_rate_storable(0.0000363), 'EUR on a VND store, not 0.00004');
	pg_assert_same('0.00000400', pg_store_currency_rate_storable(0.000004), 'under the old five-decimal step');
	pg_assert_same('99999.99999000', pg_store_currency_rate_storable(99999.99999));
	pg_assert_same('2500000000.00000000', pg_store_currency_rate_storable(2500000000), 'a weak currency on a strong base');
}

function test_store_currency_rate_storable_refuses_a_rate_that_rounds_to_zero()
{
	pg_assert_same('', pg_store_currency_rate_storable(0.000000004));
	pg_assert_same('', pg_store_currency_rate_storable(0));
	pg_assert_same('', pg_store_currency_rate_storable(-1));
	pg_assert_same('', pg_store_currency_rate_storable('abc'));
}

function test_store_currency_rate_storable_refuses_a_rate_above_the_column()
{
	pg_assert_same('', pg_store_currency_rate_storable(10000000000));
	pg_assert_same('', pg_store_currency_rate_storable(9999999999.5), 'past the largest rate');
}

function test_store_currency_rates_refresh_writes_only_a_storable_rate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php');
	$refresh = substr($source, strpos($source, 'function pg_store_currency_rates_refresh('));

	pg_assert_contains('$store_rate = pg_store_currency_rate_storable($fetched[$code][\'rate\']);', $refresh, 'the refresh rounds through the check');
	pg_assert_true(strpos($refresh, 'number_format((float) $fetched[$code][\'rate\'], 5') === false, 'no unchecked rounding of the fetched rate');
}
