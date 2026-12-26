<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rate of each person on an invoice draft made from a
 * channel's time (includes/workspace/task_time_rates.php): what is typed, the
 * lines it makes, and the time of a line taken off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time_rates.php');

function pg_test_rate_person_rows()
{
	return array(
		array('id' => 1, 'task_id' => 5, 'user_id' => 7, 'minutes' => 60, 'worked_on' => '2026-12-02'),
		array('id' => 2, 'task_id' => 5, 'user_id' => 8, 'minutes' => 30, 'worked_on' => '2026-12-01'),
		array('id' => 3, 'task_id' => 5, 'user_id' => 7, 'minutes' => 15, 'worked_on' => '2026-12-04'),
		array('id' => 4, 'task_id' => 6, 'user_id' => 8, 'minutes' => 20, 'worked_on' => '2026-12-03'),
	);
}

// One rate for all: a line a task, as the draft was before.
function test_rate_per_person_one_rate_makes_a_line_a_task()
{
	$expected = array(
		array('task_id' => 5, 'user_id' => 0, 'minutes' => 105, 'rate' => 20000, 'first' => '2026-12-01', 'last' => '2026-12-04'),
		array('task_id' => 6, 'user_id' => 0, 'minutes' => 20, 'rate' => 20000, 'first' => '2026-12-03', 'last' => '2026-12-03'),
	);

	pg_assert_same($expected, ws_task_time_bill_lines(pg_test_rate_person_rows(), array('default' => 20000, 'people' => array())));
	pg_assert_same($expected, ws_task_time_bill_lines(pg_test_rate_person_rows(), array('default' => 20000, 'people' => array(7 => 20000, 8 => 20000))), 'the same rate written for each');
	pg_assert_same($expected, ws_task_time_bill_lines(pg_test_rate_person_rows(), array('default' => 0, 'people' => array(7 => 20000, 8 => 20000, 9 => 5000))), 'a rate of somebody with no time in it');
}

function test_rate_per_person_two_rates_make_a_line_a_task_and_person()
{
	$lines = ws_task_time_bill_lines(pg_test_rate_person_rows(), array('default' => 20000, 'people' => array(8 => 9000)));

	pg_assert_same(array(
		array('task_id' => 5, 'user_id' => 7, 'minutes' => 75, 'rate' => 20000, 'first' => '2026-12-02', 'last' => '2026-12-04'),
		array('task_id' => 5, 'user_id' => 8, 'minutes' => 30, 'rate' => 9000, 'first' => '2026-12-01', 'last' => '2026-12-01'),
		array('task_id' => 6, 'user_id' => 8, 'minutes' => 20, 'rate' => 9000, 'first' => '2026-12-03', 'last' => '2026-12-03'),
	), $lines);
}

function test_rate_per_person_what_is_typed()
{
	$read = ws_task_time_rates_read('240', array('7' => '', '8' => '90'), 'USD');
	pg_assert_same(array('ok' => true, 'error' => '', 'field' => '', 'rates' => array('default' => 24000, 'people' => array(8 => 9000))), $read, 'an empty box takes the rate for all');

	pg_assert_true(ws_task_time_rates_read('', array('7' => '100'), 'USD')['ok'], 'the rate for all may stay empty beside a person\'s own');
	pg_assert_same('rate', ws_task_time_rates_read('', array(), 'USD')['field']);
	pg_assert_same(array('default' => 0, 'people' => array(7 => 10000)), ws_task_time_rates_read('0', array('7' => '100'), 'USD')['rates'], 'a zero is a rate, not an empty box');
	pg_assert_same(array(7 => 0), ws_task_time_rates_read('240', array('7' => '0,00'), 'USD')['rates']['people'], 'a person whose work is not charged');
	pg_assert_same(null, ws_task_time_rates_read('', array('7' => '100'), 'USD')['rates']['default'], 'empty is none');
	pg_assert_same('rates[8]', ws_task_time_rates_read('240', array('8' => 'free'), 'USD')['field']);
	pg_assert_same('rates[8]', ws_task_time_rates_read('240', array('8' => '-5'), 'USD')['field']);
	pg_assert_same('rates[8]', ws_task_time_rates_read('240', array('8' => '0.085'), 'USD')['field'], 'finer than the currency');
	pg_assert_same(array(), ws_task_time_rates_read('240', 'x', 'USD')['rates']['people'], 'not a list');
	pg_assert_same(array(), ws_task_time_rates_read('240', array('8' => array('5')), 'USD')['rates']['people'], 'a box posted as a list');
}

// Somebody whose time was written after the form was opened, with no rate
// for all to fall back on.
function test_rate_per_person_somebody_without_a_rate_is_named()
{
	pg_assert_same(8, ws_task_time_rates_missing(pg_test_rate_person_rows(), array('default' => null, 'people' => array(7 => 20000))));
	pg_assert_same(0, ws_task_time_rates_missing(pg_test_rate_person_rows(), array('default' => 0, 'people' => array())), 'not charged is a rate');
	pg_assert_same(0, ws_task_time_rates_missing(pg_test_rate_person_rows(), array('default' => 100, 'people' => array())));
}

// Sixteen letters are all a line's mark holds, whatever the numbers.
function test_rate_per_person_the_mark_names_task_and_person()
{
	foreach (array(array(5, 7), array(30, 30), array(4294967295, 4294967295), array(1, 4294967295)) as $pair) {
		$key = ws_task_time_line_key($pair[0], $pair[1]);

		pg_assert_same(16, strlen($key));
		pg_assert_same($key, erp_source_line_key($key), 'kept as it is by the editor');
		pg_assert_same($pair[0], erp_source_line_task($key));
		pg_assert_same($pair[1], erp_source_line_person($key));
		pg_assert_same($pair[0], erp_source_line_task(strtoupper($key)));
		pg_assert_same('', erp_api_invoice_line_order_key($key), 'never handed out by the API');
	}

	pg_assert_same('task5', ws_task_time_line_key(5));
	pg_assert_same(0, erp_source_line_person('task5'));
	pg_assert_same(0, erp_source_line_task('ab12cd34ab12cd34'), 'a purchase order line');
	pg_assert_same(0, erp_source_line_person('ab12cd34ab12cd34'));
}

// The line of one of two people taken off frees that person's time alone.
function test_rate_per_person_a_line_taken_off_frees_its_person()
{
	$minutes = array('5:7' => 75, '5:8' => 30, '6:8' => 20);
	$keys = array(ws_task_time_line_key(5, 7), ws_task_time_line_key(5, 8), ws_task_time_line_key(6, 8));

	pg_assert_same(array(), ws_task_time_lineless($minutes, $keys));
	pg_assert_same(array('5:8' => 30), ws_task_time_lineless($minutes, array($keys[0], $keys[2])));
	pg_assert_same(array('5:8' => 30), ws_task_time_lineless($minutes, $keys, array($keys[1])), 'given back whole');
	pg_assert_same(array(), ws_task_time_lineless($minutes, array('task5', 'task6')), 'a line for the task bills everybody on it');
	pg_assert_same(array('6:8' => 20), ws_task_time_lineless($minutes, array('task5')));
}

// Quarter hours, minutes, a currency without decimals and one with three:
// the lines come to what they came to with one rate.
function test_rate_per_person_the_lines_in_other_currencies()
{
	foreach (array('USD' => 1, 'JPY' => 100, 'KWD' => 1) as $currency => $step) {
		$lines = array();

		foreach (ws_task_time_bill_lines(pg_test_rate_person_rows(), array('default' => 20000, 'people' => array(8 => 9000))) as $line) {
			$lines[] = array('description' => 'x', 'quantity' => ws_task_time_hours($line['minutes']), 'unit_code' => 'HUR', 'unit_price' => $line['rate'], 'tax_rate' => 0);
		}

		$built = erp_manual_lines_build($lines, $step);

		pg_assert_same(25000 + 4500 + 3000, (int) array_sum(array_column($built['lines'], 'line_total')), $currency);
	}
}

// The box says before the draft is made which lines it will have.
function test_rate_per_person_the_form_says_the_lines()
{
	$strings = ws_task_time_js_strings();
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');

	foreach (array('tt_lines_task', 'tt_lines_person', 'tt_person_rates') as $key) {
		pg_assert_true(isset($strings[$key]), $key);
		pg_assert_true(strpos($script, "'" . $key . "'") !== false, $key);
	}

	pg_assert_true(strpos($strings['tt_invoice_help'], lang('One line for each task.')) === false, 'the help no longer promises one line per task');
}
