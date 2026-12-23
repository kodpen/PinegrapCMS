<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Only a number a feed gives is an exchange rate: PHP reads an array and true
 * as 1 and '1,234.5' as 1, so an answer of another shape set a currency at
 * par with the base.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_currency_rate_number_takes_only_a_number()
{
	pg_assert_same(1.0842, pg_currency_rate_number(1.0842));
	pg_assert_same(35.0, pg_currency_rate_number(35));
	pg_assert_same(0.5, pg_currency_rate_number('0.5'));

	foreach (array(array('mid' => 34.2), array(), true, null, '', '1,234.5', '34.2 TRY', 0, -2, INF) as $value) {
		pg_assert_same(0.0, pg_currency_rate_number($value), json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR));
	}
}

function test_currency_rate_number_reads_both_feeds()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php');

	pg_assert_contains('pg_currency_rate_number($rate)', $source, 'Frankfurter');
	pg_assert_contains("pg_currency_rate_number(\$response['data']['mid'])", $source, 'HexaRate');
	pg_assert_same(false, strpos($source, "(float) \$response['data']['mid']"), 'no unchecked cast');
}
