<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rate refresh and a rate that is clearly wrong: a feed's figure more
 * than twice, or less than half, of what the shop has is not taken
 * (pg_currency_rate_plausible()).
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

function test_exchange_rates_wrong_rate_is_told_from_a_jump()
{
	// Euros for one lira: 0.02 yesterday.
	pg_assert_true(pg_currency_rate_plausible(0.0174, array(0.02, 0.02)), 'a jump of fifteen per cent');
	pg_assert_true(pg_currency_rate_plausible(0.0101, array(0.02, 0.02)), 'just under double the price of a euro');
	pg_assert_true(!pg_currency_rate_plausible(1.74, array(0.02, 0.02)), 'the decimal point moved');
	pg_assert_true(!pg_currency_rate_plausible(0.00174, array(0.02, 0.02)), 'or the other way');
	pg_assert_true(!pg_currency_rate_plausible(57.47, array(0.02, 0.02)), 'the rate upside down');
}

// Either figure lets it through: a slip in a hand-typed rate is put right by
// the feed, and a feed's wrong rate by the one typed by hand.
function test_exchange_rates_wrong_rate_needs_both_figures_far()
{
	pg_assert_true(pg_currency_rate_plausible(0.0174, array(0.02, 175.0)), 'the shop\'s own rate is the slip');
	pg_assert_true(pg_currency_rate_plausible(0.0174, array(1.74, 0.0175)), 'the feed\'s last one is');
	pg_assert_true(pg_currency_rate_plausible(0.0174, array()), 'nothing to compare with');
}

function test_exchange_rates_wrong_rate_is_not_written_and_is_told()
{
	$refresh = pg_test_function_source('pg_store_currency_rates_refresh');
	$check = strpos($refresh, 'pg_currency_rate_plausible(');

	pg_assert_true($check !== false, 'the refresh asks');
	pg_assert_true($check < strpos($refresh, '$currency = $store_currencies[$code];'), 'before the store\'s rate');
	pg_assert_true($check < strrpos($refresh, 'pg_currency_rate_store('), 'and the history are written');
	pg_assert_contains("'refused' => \$refused,", $refresh);

	$log = pg_exchange_rates_refused_line('EUR');
	pg_assert_same(array('EUR'), $log['vars']);
	pg_assert_contains('pg_exchange_rates_refused_line(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_exchange_rates.php'), 'the button and the job');
	pg_assert_contains('pg_exchange_rates_refused_line(', pg_test_function_source('pg_store_currency_rates_run'), 'the API and the Workspace');
}
