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

require_once __DIR__ . '/helpers/source_reader.php';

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

// The health screens and the bell's "A scheduled task stopped running" read
// when the job last finished: a run that brought no rate is not one, or a
// feed closed for weeks left the shop on old rates with every light green.
function test_exchange_rates_run_without_a_rate_is_not_finished()
{
	pg_assert_false(pg_exchange_rates_run_done(array('wanted' => array('USD'), 'reached' => false, 'refused' => array())), 'no feed answered');
	pg_assert_false(pg_exchange_rates_run_done(array('wanted' => array('USD', 'EUR'), 'reached' => true, 'refused' => array('EUR'))), 'a rate was not used');
	pg_assert_true(pg_exchange_rates_run_done(array('wanted' => array('USD', 'XYZ'), 'reached' => true, 'refused' => array(), 'failed' => array('XYZ'))), 'a currency the feeds do not know');
	pg_assert_true(pg_exchange_rates_run_done(array('wanted' => array(), 'reached' => false, 'refused' => array())), 'nothing to ask for');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_exchange_rates.php');
	$guard = "if (pg_exchange_rates_run_done(\$refresh)) {\n    pg_cron_ran('update_exchange_rates');\n";

	pg_assert_contains($guard, str_replace("\r\n", "\n", $script), 'the button and the job');
	pg_assert_true(strpos(pg_test_function_source('pg_store_currency_rates_run'), 'if (pg_exchange_rates_run_done(') !== false, 'the API and the Workspace');
}
