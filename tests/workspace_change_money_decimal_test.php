<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an amount with a decimal mark in a proposed or applied change
 * (ws_change_value(), ws_change_value_refusal(), ws_change_currency_walk(),
 * ws_pr_prices_value(), ws_bulk_input()): "31.00" is refused with the form
 * wanted, never taken as 31 hundredths; and what a job's propose_change says
 * of an amount (ws_assist_tools()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function money_decimal_test_field()
{
	return array('money', 2147483647, 'Price', 'price');
}

// Every way an amount in whole units is written, whole or not.
function test_change_money_decimal_is_refused()
{
	$price = money_decimal_test_field();

	foreach (array('31.00', '31,00', '$31,00', '$31.00', ' 31.00 ', '32.50', '1.250', '3100.00', '0.00', '31.', '-31.00', 31.0, 32.5) as $sent) {
		$name = json_encode($sent);
		pg_assert_same(null, ws_change_value($price, $sent), $name . ' is not taken');
		pg_assert_contains(' 3100', ws_change_value_refusal($price, $sent, 'price'), $name . ' is told the form');
	}

	// "31" is hundredths by its form.
	foreach (array(array('31', 31), array('3100', 3100), array(3100, 3100), array(' 3100 ', 3100), array('0', 0), array(0, 0)) as $pair) {
		pg_assert_same($pair[1], ws_change_value($price, $pair[0]), json_encode($pair[0]));
		pg_assert_same('', ws_change_value_refusal($price, $pair[0], 'price'), json_encode($pair[0]) . ' has no refusal');
	}

	pg_assert_contains(' 3100', ws_change_value_refusal($price, '31 dolar', 'price'), 'a figure with a word');
}

// 3100 stands for 31 of any currency; the example is written with the
// decimals of the shop's own.
function test_change_money_decimal_example_by_currency()
{
	foreach (array('USD' => '31.00', 'JPY' => '31', 'KWD' => '31.000') as $code => $written) {
		$run = pg_test_php_run('define("BASE_CURRENCY_CODE", "' . $code . '"); define("PG_TEST_RUNNER", 1);'
			. 'require($pg_dir . "/functions.php"); require_once($pg_dir . "/includes/workspace/changes.php");'
			. '$price = array("money", 2147483647, "Price", "price"); $out = array("whole" => ws_change_value($price, "3100"));'
			. 'foreach (array("31.00", "31,00", "31.000") as $sent) { $out["taken"][] = ws_change_value($price, $sent); }'
			. '$out["said"] = ws_change_value_refusal($price, "31.00", "price"); echo json_encode($out);');

		if ($run === null) {
			return;
		}

		pg_assert_same(3100, $run['whole'] ?? $run, $code);
		pg_assert_same(array(null, null, null), $run['taken'], $code);
		pg_assert_contains(': ' . $written . ' ', $run['said'], $code);
		pg_assert_contains(' 3100', $run['said'], $code);
	}
}

// A price by market is read by its own function; a zero takes the price off
// however it is written.
function test_change_money_decimal_market_price()
{
	$field = array('market_prices', 50, 'Market prices', '');

	pg_assert_same(array(3 => 3100, 4 => null), ws_change_value($field, array(3 => '3100', 4 => '0.00')));

	foreach (array('31.00', '31,00', 31.0) as $sent) {
		pg_assert_same(null, ws_change_value($field, array(3 => 3100, 4 => $sent)), json_encode($sent));
		pg_assert_contains(' 3100', ws_change_value_refusal($field, array(3 => 3100, 4 => $sent), 'market_prices'), json_encode($sent));
	}
}

// An amount named in another currency reaches the check as it was sent: a
// conversion would hand it over as a whole number.
function test_change_money_decimal_is_not_converted()
{
	$convert = function ($minor) {
		return $minor * 2;
	};

	pg_assert_same(6200, ws_change_currency_walk('product', 'price', money_decimal_test_field(), '3100', $convert));

	foreach (array('100.00', 100.0) as $sent) {
		pg_assert_same($sent, ws_change_currency_walk('product', 'price', money_decimal_test_field(), $sent, $convert), json_encode($sent));
	}
}

// "add" of a bulk change reads its amount itself; a percentage keeps its
// decimals.
function test_change_money_decimal_bulk_add()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
	$at = strpos($source, "case 'add':", strpos($source, 'function ws_bulk_input('));
	$part = substr($source, $at, strpos($source, "case 'generate':", $at) - $at);
	$read = function ($operation, $kind, $value) use ($part) {
		$bulk = array('value' => $value);
		$field = ($kind === 'money') ? money_decimal_test_field() : array('decimal', array(0, 100, 2), 'Rate', 'rate');
		$names = array('price');
		$spec = array();
		$fail = function ($error) {
			return array('error' => $error);
		};
		$out = eval('switch ("add") { ' . $part . ' } return $spec;');

		return $out;
	};

	foreach (array('31.00', '-31,50', 31.0) as $sent) {
		pg_assert_contains(' 3100', $read('add', 'money', $sent)['error'] ?? '', json_encode($sent));
	}

	pg_assert_same(-3100.0, $read('add', 'money', '-3100')['value'] ?? null);
	pg_assert_same(7.5, $read('percent', 'money', '7,5')['value'] ?? null, 'a percentage');
	pg_assert_same(0.5, $read('add', 'decimal', '0.5')['value'] ?? null, 'a rate');
}

// A job is told how an amount is sent before it sends one, where one of its
// kinds holds an amount.
function test_change_money_decimal_a_job_is_told()
{
	$value = function ($changes) {
		foreach (ws_assist_tools(array('product'), $changes) as $tool) {
			if ($tool['function']['name'] === 'propose_change') {
				return ((array) $tool['function']['parameters']['properties'])['value']['description'];
			}
		}

		return '';
	};

	pg_assert_contains('31.00 is sent as 3100', $value(array('product' => array('update'), 'file' => array('update'))));
	pg_assert_contains('new value as text', $value(array('file' => array('update'))));
	pg_assert_true(strpos($value(array('file' => array('update'))), '3100') === false, 'a file holds no amount');
}
