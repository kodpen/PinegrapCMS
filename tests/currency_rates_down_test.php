<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Update Exchange Rates while a rate feed is closed or answers something else
 * than a rate: it does not wait for every currency in turn, and only a
 * number is taken as a rate.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Fetches $codes against EUR; $frankfurter and $hexarate are array(status,
// body), status 0 for no answer; $seconds is what each call takes.
function currency_rates_down_test_run($codes, $frankfurter, $hexarate, $seconds = 0)
{
	return pg_test_php_run('$codes = ' . var_export($codes, true) . '; $feeds = ' . var_export(array($frankfurter, $hexarate), true) . '; $seconds = ' . (int) $seconds . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$GLOBALS['clock'] = 1000;
$GLOBALS['asked'] = 0;

function pg_curl_run($method, $url, $options)
{
	$GLOBALS['asked']++;
	$GLOBALS['clock'] += $GLOBALS['seconds'];
	$answer = $GLOBALS['feeds'][(strpos($url, 'frankfurter') !== false) ? 0 : 1];

	return array('ok' => ($answer[0] === 200), 'status' => $answer[0], 'body' => $answer[1], 'errno' => ($answer[0] === 0) ? 28 : 0, 'error' => '');
}

require $pg_dir . '/includes/fn/currency_rates.php';

$rates = pg_currency_rates_fetch('EUR', $codes, function () { return $GLOBALS['clock']; });

echo json_encode(array('asked' => $GLOBALS['asked'], 'rates' => $rates));
PHP
	);
}

function test_currency_rates_down_stops_asking_a_closed_feed()
{
	$run = currency_rates_down_test_run(array('USD', 'GBP', 'TRY', 'JPY', 'CHF', 'PLN', 'SEK', 'NOK'), array(0, ''), array(0, ''));

	if ($run === null) {
		return;
	}

	pg_assert_same(array('asked' => 3, 'rates' => array()), $run, 'the first feed once, the second twice');
}

function test_currency_rates_down_goes_on_past_an_unknown_currency()
{
	$run = currency_rates_down_test_run(array('AED', 'SAR', 'QAR', 'KWD'), array(0, ''), array(404, ''));

	if ($run === null) {
		return;
	}

	pg_assert_same(4, isset($run['asked']) ? $run['asked'] : json_encode($run), 'an answered refusal is about that currency only');
}

function test_currency_rates_down_ends_a_slow_run_with_what_it_has()
{
	$run = currency_rates_down_test_run(array('AED', 'SAR', 'QAR', 'KWD', 'EGP', 'MAD', 'JOD', 'LBP'), array(0, ''), array(200, '{"data":{"mid":2.5}}'), 9);

	if ($run === null) {
		return;
	}

	pg_assert_same(5, isset($run['asked']) ? $run['asked'] : json_encode($run), 'no call after 40 seconds');
	pg_assert_same(5, count($run['rates']), 'the rates read are kept');
}
