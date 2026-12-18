<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two rules of the currency writes (includes/fn/store_currencies.php): a
 * currency a market names is neither deleted nor given another code, as the
 * base currency is not, so no market is left priced in a currency nobody
 * chose; and a currency made the base rebases every rate in the same save,
 * each rate divided by the new base's old rate, five decimals rounded.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_store_currency_markets_naming_picks_every_market_of_the_code()
{
	$markets = array(
		array('name' => 'Europe', 'currency_code' => 'EUR', 'enabled' => 1),
		array('name' => 'Germany (paused)', 'currency_code' => 'eur', 'enabled' => 0),
		array('name' => 'United Kingdom', 'currency_code' => 'GBP', 'enabled' => 1),
	);

	pg_assert_same(array('Europe', 'Germany (paused)'), pg_store_currency_markets_naming($markets, ' eur '), 'a disabled market counts too, the code in any case');
	pg_assert_same(array(), pg_store_currency_markets_naming($markets, 'USD'), 'a market on another currency is let through');
	pg_assert_same(array(), pg_store_currency_markets_naming(array(), 'EUR'));
}

function test_store_currency_market_error_refuses_a_delete()
{
	$message = pg_store_currency_market_error('EUR', null, array('Europe', 'Germany'));

	pg_assert_contains('Europe, Germany', $message, 'the markets are named');
	pg_assert_contains('EUR', $message);
	pg_assert_contains('Markets', $message, 'the way out is named');
	pg_assert_same('', pg_store_currency_market_error('EUR', null, array()), 'no market, no refusal');
}

function test_store_currency_market_error_refuses_a_code_change_only()
{
	pg_assert_true(pg_store_currency_market_error('EUR', 'EUX', array('Europe')) !== '', 'a changed code is refused');
	pg_assert_same('', pg_store_currency_market_error('EUR', 'eur', array('Europe')), 'the same code in another case is kept');
	pg_assert_same('', pg_store_currency_market_error('EUR', 'EUX', array()), 'a currency no market names may change its code');
	pg_assert_true(pg_store_currency_market_error('EUR', 'EUX', array('Europe')) !== pg_store_currency_market_error('EUR', null, array('Europe')), 'the delete and the code change say what was refused');
}

function test_store_currency_rebased_rates_divides_by_the_new_base_old_rate()
{
	// A USD store; EUR becomes the base.
	$rates = array(1 => '1.00000', 2 => '0.92000', 3 => '0.79000', 4 => '34.50000');
	$rebased = pg_store_currency_rebased_rates($rates, 2);

	pg_assert_same('1.00000000', $rebased[2], 'the new base is 1');
	pg_assert_same('1.08695652', $rebased[1], 'the old base: 1 / 0.92, rounded');
	pg_assert_same('0.85869565', $rebased[3], '0.79 / 0.92 = 0.8586956521…, rounded, not cut');
	pg_assert_same('37.50000000', $rebased[4]);
}

function test_store_currency_rebased_rates_marks_a_rate_the_column_cannot_keep()
{
	$rebased = pg_store_currency_rebased_rates(array(1 => '1.00000000', 2 => '0.00000002', 3 => '300000.00000000', 4 => '0.00000001'), 4);

	pg_assert_same('', $rebased[3], '30000000000000 is above the column');
	pg_assert_same('100000000.00000000', $rebased[1], '100000000 is within the column');
	pg_assert_same('2.00000000', $rebased[2]);
	pg_assert_same('1.00000000', $rebased[4]);

	$weak = pg_store_currency_rebased_rates(array(1 => '1.00000000', 2 => '27550.00000000', 3 => '0.92000000'), 2);
	pg_assert_same('0.00003339', $weak[3], 'EUR on a new VND base keeps four figures');
	pg_assert_same('0.00003630', $weak[1], 'the old base on the new VND base');
	pg_assert_same(array(), pg_store_currency_rebased_rates(array(1 => '1.00000', 2 => '0.00000'), 2), 'no old rate to divide by: nothing is rebased');
	pg_assert_same(array(), pg_store_currency_rebased_rates(array(1 => '1.00000'), 9), 'an unknown base: nothing is rebased');
}

function test_store_currency_writes_check_the_markets_and_rebase()
{
	$fn = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php');
	$save = substr($fn, strpos($fn, 'function pg_store_currency_save('), 4000);

	pg_assert_contains('pg_store_currency_rebase(', $save, 'a save that makes the base rebases the rates');

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_currency.php');
	pg_assert_true(substr_count($edit, 'pg_store_currency_market_refusal(') >= 2, 'the screen checks the delete and the save');

	$quick = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php');
	pg_assert_contains('pg_store_currency_market_refusal(', $quick, 'the list quick edit checks a code change');

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/store_currencies.php');
	pg_assert_true(substr_count($api, "'market_currency'") >= 2, 'the API refuses the delete and the code change with 409 market_currency');
}
