<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A marketplace that sells in another currency gets its prices again when
 * the exchange rate they were worked out with moves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/source_reader.php';

require_once PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php';

function _mp_rate_account($id, $provider, $credentials = array())
{
	return array('id' => $id, 'provider' => $provider, 'credentials' => $credentials);
}

function test_mp_pricing_rate_currency_of_an_account()
{
	pg_assert_same('EUR', mp_pricing_rate_currency(_mp_rate_account(1, 'ebay', array('site' => 'EBAY_DE'))));
	pg_assert_same('USD', mp_pricing_rate_currency(_mp_rate_account(1, 'ebay')), 'the site a push falls back to');
	pg_assert_same('GBP', mp_pricing_rate_currency(_mp_rate_account(1, 'amazon', array('marketplace' => 'A1F83G8C2ARO7P'))));
	pg_assert_same('EUR', mp_pricing_rate_currency(_mp_rate_account(1, 'tiktok_shop', array('shop' => 'DE:abc'))));
	pg_assert_same('', mp_pricing_rate_currency(_mp_rate_account(1, 'amazon')), 'no marketplace chosen: nothing is sent');
	pg_assert_same('*', mp_pricing_rate_currency(_mp_rate_account(1, 'etsy')), 'only the shop on Etsy knows');
	pg_assert_same('*', mp_pricing_rate_currency(_mp_rate_account(1, 'merchant_center')), 'the feeds\' market');
	pg_assert_same('', mp_pricing_rate_currency(_mp_rate_account(1, 'trendyol')), 'sells in the shop\'s own currency');
}

function test_mp_pricing_rate_accounts_are_those_whose_rate_moved()
{
	$accounts = array(
		_mp_rate_account(1, 'ebay', array('site' => 'EBAY_DE')),
		_mp_rate_account(2, 'ebay', array('site' => 'EBAY_GB')),
		_mp_rate_account(3, 'etsy'),
		_mp_rate_account(4, 'trendyol'),
	);

	pg_assert_same(array(1, 3), mp_pricing_rate_accounts($accounts, array('EUR')));
	pg_assert_same(array(2, 3), mp_pricing_rate_accounts($accounts, array('gbp', 'JPY')));
	pg_assert_same(array(), mp_pricing_rate_accounts($accounts, array()));
}

function test_mp_pricing_rate_moved_is_told_by_both_writers()
{
	pg_assert_contains('mp_pricing_requeue_rates(', pg_test_function_source('pg_store_currency_rates_refresh'));
	pg_assert_contains('mp_pricing_requeue_rates(', pg_test_function_source('pg_store_currency_rate_by_hand_keep'));
}
