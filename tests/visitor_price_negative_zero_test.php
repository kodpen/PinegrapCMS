<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * prepare_price_for_output() puts the minus sign before the symbol only for
 * an amount that is still negative once rounded to cents: a one-cent credit
 * or rounding line of the base currency shown in a currency worth more
 * (1 kuruş at 0.029 USD) printed "-$0.00 USD".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_price_output_rounded_to_zero_has_no_minus()
{
	pg_order_display(array('code' => 'USD', 'symbol' => '$', 'suffix' => ' USD', 'rate' => 0.029));

	$plain = prepare_price_for_output(-1, false, '', 'plain_text');
	$html = prepare_price_for_output(-1, true, -1, 'html');
	$minus = prepare_price_for_output(-100, false, '', 'plain_text');

	pg_order_display_end(null);

	pg_assert_same('$' . pg_format_number(0, 2) . ' USD', $plain, 'a converted cent rounds to zero');
	pg_assert_true(strpos($html, '-$') === false, 'no minus in either price of the html');
	pg_assert_same('-$' . pg_format_number(0.03, 2) . ' USD', $minus, 'a real negative keeps its sign');
}
