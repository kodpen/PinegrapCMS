<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled run of Update Exchange Rates that reached no feed is tried
 * again in an hour; it counted as the day's run, so the store kept
 * yesterday's rates until the next day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_exchange_rates_retry_asks_again_when_no_feed_answered()
{
	pg_assert_same(3600, pg_exchange_rates_retry_seconds(array('wanted' => array('USD'), 'reached' => false)), 'nothing came');
	pg_assert_same(0, pg_exchange_rates_retry_seconds(array('wanted' => array('USD', 'TRY'), 'reached' => true)), 'a feed answered');
	pg_assert_same(0, pg_exchange_rates_retry_seconds(array('wanted' => array(), 'reached' => false)), 'nothing to ask for');
}

function test_exchange_rates_retry_follows_the_run_mark()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_exchange_rates.php');
	$ran = strpos($source, "pg_cron_ran('update_exchange_rates');");
	$again = strpos($source, "pg_cron_due_again('update_exchange_rates', ");

	pg_assert_true(($ran !== false) && ($again !== false) && ($again > $ran), 'moved back after the run is recorded');
}
