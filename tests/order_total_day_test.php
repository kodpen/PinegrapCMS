<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose total was made on one day and that completes on the
 * next: a recurring line that starts in between was not in the total, so its
 * subscription takes its first payment on the start day, and none is taken
 * twice (pg_order_charged_at(), pg_order_payment_total_at(),
 * pg_subscription_order_at()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A line as pg_order_lines_sql() reads it.
function order_total_day_line($id, $starts, $over = array())
{
	return $over + array('order_item_id' => (string) $id, 'product_id' => '44', 'price' => '10000', 'quantity' => '1', 'tax_total' => '0',
		'recurring' => ($starts === '') ? '0' : '1', 'recurring_start_date' => $starts, 'recurring_payment_period' => ($starts === '') ? '' : 'Monthly', 'recurring_number_of_payments' => '12');
}

// What an order of these lines, its total made at one moment and completed at
// another, charges itself, and the subscription of each recurring line.
function order_total_day_run($lines, $total_at, $completed_at, $made_at = 0)
{
	$charged_at = pg_order_charged_at($total_at, $lines, $completed_at);
	$order = array('id' => '501', 'user_id' => '17', 'status' => 'complete', 'order_date' => (string) $charged_at);
	$sealed = base64_encode(str_repeat('c', 32)) . ':' . base64_encode(str_repeat('i', 16));
	$run = array('subtotal' => pg_order_lines_charged($lines, date('Y-m-d', $charged_at), false)['subtotal'], 'date' => $charged_at, 'rows' => array());

	foreach (pg_subscription_checkout_lines($lines, 'store', 'cus_1|pm_1') as $line) {
		$run['rows'][$line['item']['id']] = pg_subscription_row_from_order_line($order, $line['item'], 'stripe', $line['period'], 'TRY', $sealed, '4242',
			pg_subscription_order_at($order, ($made_at > 0) ? $made_at : $completed_at));
	}

	return $run;
}

function test_order_total_day_a_line_that_starts_before_the_completion_keeps_its_first_payment()
{
	$line = order_total_day_line(1, '2027-01-10');
	$total_at = mktime(23, 55, 0, 1, 9, 2027);
	$start = mktime(0, 0, 0, 1, 10, 2027);

	foreach (array('before midnight' => mktime(23, 58, 0, 1, 9, 2027), 'after midnight' => mktime(0, 10, 0, 1, 10, 2027), 'late in the day' => mktime(18, 0, 0, 1, 10, 2027)) as $when => $completed_at) {
		$run = order_total_day_run(array($line), $total_at, $completed_at);
		$row = $run['rows'][1];

		pg_assert_same(0, $run['subtotal'], $when . ': the order charged nothing');
		pg_assert_same(date('c', $start), date('c', $row['next_charge_at']), $when . ': first charged on the start day');
		pg_assert_same(12, pg_subscription_renewal_payments_left($row, $line, 0), $when . ': all its payments are still to come');

		// The renewal job takes it once, and the series goes on from there.
		$plan = pg_subscription_renewal_plan($row, 'paid', array(), mktime(18, 30, 0, 1, 10, 2027), $line);
		pg_assert_same('2027-02-10', date('Y-m-d', $plan['fields']['next_charge_at']), $when);
		pg_assert_same(11, pg_subscription_renewal_payments_left($row, $line, 1), $when);
	}
}

function test_order_total_day_a_line_in_the_total_is_not_charged_twice()
{
	// Ordered on the start day itself, a full discount or not: the total held it.
	$line = order_total_day_line(1, '2027-01-10');
	$run = order_total_day_run(array($line), mktime(0, 2, 0, 1, 10, 2027), mktime(0, 10, 0, 1, 10, 2027));

	pg_assert_same(10000, $run['subtotal'], 'the subtotal holds it, whatever a discount takes off');
	pg_assert_same('2027-02-10', date('Y-m-d', $run['rows'][1]['next_charge_at']));
	pg_assert_same(11, pg_subscription_renewal_payments_left($run['rows'][1], $line, 0), 'the order was the first payment');

	// In the total of the day before, and completed on the next one.
	$run = order_total_day_run(array(order_total_day_line(1, '2027-01-09')), mktime(23, 55, 0, 1, 9, 2027), mktime(0, 10, 0, 1, 10, 2027));

	pg_assert_same(10000, $run['subtotal']);
	pg_assert_same(mktime(0, 10, 0, 1, 10, 2027), $run['date'], 'no line started in between: the order is dated by its completion, as before');
	pg_assert_same('2027-02-10', date('Y-m-d', $run['rows'][1]['next_charge_at']));
}

function test_order_total_day_a_mixed_cart()
{
	$lines = array(order_total_day_line(1, ''), order_total_day_line(2, '2027-01-09', array('price' => '300')), order_total_day_line(3, '2027-01-10', array('price' => '700')), order_total_day_line(4, '2027-03-01'));
	$run = order_total_day_run($lines, mktime(23, 55, 0, 1, 9, 2027), mktime(0, 10, 0, 1, 10, 2027));

	pg_assert_same(10300, $run['subtotal'], 'what the buyer was asked for');
	pg_assert_same(array('2' => '2027-02-09', '3' => '2027-01-10', '4' => '2027-03-01'), array_map(function ($row) {
		return date('Y-m-d', $row['next_charge_at']);
	}, $run['rows']));
}

function test_order_total_day_an_order_without_a_kept_time_is_judged_by_its_completion()
{
	$line = order_total_day_line(1, '2027-01-10');
	$completed_at = mktime(0, 10, 0, 1, 10, 2027);

	foreach (array(0, $completed_at, $completed_at + 60) as $total_at) {
		pg_assert_same($completed_at, pg_order_charged_at($total_at, array($line), $completed_at));
	}

	pg_assert_same($completed_at, pg_order_charged_at(mktime(23, 55, 0, 1, 9, 2027), array(order_total_day_line(1, '0000-00-00'), order_total_day_line(2, '')), $completed_at), 'no recurring line with a date');
}

function test_order_total_day_rows_made_later_run_from_the_order()
{
	// The service's message completed the order; the visitor's return makes
	// the rows on the next day, or they are asked for once more.
	$line = order_total_day_line(1, '2027-01-10');
	$run = order_total_day_run(array($line), mktime(23, 55, 0, 1, 9, 2027), mktime(23, 57, 0, 1, 9, 2027), mktime(0, 20, 0, 1, 10, 2027));

	pg_assert_same('2027-01-10', date('Y-m-d', $run['rows'][1]['next_charge_at']));

	$now = mktime(0, 20, 0, 1, 10, 2027);
	pg_assert_same($now, pg_subscription_order_at(array('status' => 'incomplete', 'order_date' => $now - 900), $now), 'a cart\'s date is no payment');
	pg_assert_same($now, pg_subscription_order_at(array(), $now));
	pg_assert_same($now, pg_subscription_order_at(array('status' => 'complete', 'order_date' => $now + 5), $now));
	pg_assert_same($now - 900, pg_subscription_order_at(array('status' => 'exported', 'order_date' => $now - 900), $now));
}

function test_order_total_day_in_the_sites_time_zone_and_on_clock_change_days()
{
	$zone = date_default_timezone_get();

	try {
		// Havana turns the clock at midnight: March 14, 2027 starts at 01:00,
		// and November 7 has the hour before 01:00 twice.
		foreach (array('Europe/Istanbul' => array('2027-01-10'), 'America/New_York' => array('2027-03-14', '2027-11-07'), 'Europe/Berlin' => array('2027-03-28', '2027-10-31'), 'America/Havana' => array('2027-03-14', '2027-11-07')) as $name => $days) {
			date_default_timezone_set($name);

			foreach ($days as $day) {
				$start = pg_subscription_later_start_at($day, strtotime($day . ' 12:00') - 86400);
				$run = order_total_day_run(array(order_total_day_line(1, $day)), $start - 300, $start + 300);

				pg_assert_same(0, $run['subtotal'], $name . ' ' . $day);
				pg_assert_same(date('c', $start), date('c', $run['rows'][1]['next_charge_at']), $name . ' ' . $day);
				pg_assert_same($day, date('Y-m-d', $run['rows'][1]['next_charge_at']), $name);

				$run = order_total_day_run(array(order_total_day_line(1, $day)), $start + 1, $start + 300);
				pg_assert_same(10000, $run['subtotal'], $name . ' ' . $day . ': ordered on the day itself');
			}
		}
	} finally {
		date_default_timezone_set($zone);
	}
}

function test_order_total_day_counts_only_for_the_payment_it_was_kept_with()
{
	$at = mktime(23, 55, 0, 1, 9, 2027);
	$order = array('status' => 'incomplete', 'transaction_id' => 'seti_1', 'legal_acceptance' => pg_order_legal_acceptance_json(array(), '', '', $at, '', false));

	pg_assert_same($at, pg_order_payment_total_at($order, 'seti_1'));
	pg_assert_same(0, pg_order_payment_total_at($order, 'pi_2'), 'another payment');
	pg_assert_same(0, pg_order_payment_total_at($order, ''));
	pg_assert_same(0, pg_order_payment_total_at(array('transaction_id' => '') + $order, ''), 'the order let go of it');
	pg_assert_same(0, pg_order_payment_total_at(array('status' => 'complete') + $order, 'seti_1'));
	pg_assert_same(0, pg_order_payment_total_at(array('legal_acceptance' => null) + $order, 'seti_1'), 'sent away before the update');
	pg_assert_same(0, pg_order_payment_total_at(null, 'seti_1'), 'no order');
	pg_assert_same($at, pg_order_payment_total_at(array('transaction_id' => 'iyzico-bank-123-B7') + $order, 'iyzico-bank-123'), 'iyzico\'s mark');
	pg_assert_same(0, pg_order_return_total_at(501, 'paypal_express_checkout_return', array(), array()), 'no driver\'s return');
}

function test_order_total_day_both_completions_use_it()
{
	$submit = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_contains('$total_at = pg_order_return_total_at(', $submit);
	pg_assert_contains("(\$product['recurring_start_date'] <= \$total_day)\n                && ((ECOMMERCE", $submit, 'the lines of the total');
	pg_assert_contains('$order_date = pg_order_charged_at($total_at, $products, $completed_at);', $submit);
	pg_assert_contains("'last_modified_timestamp' => \$completed_at,", $submit, 'only the order\'s date goes back');
	pg_assert_same(0, substr_count($submit, "['recurring_start_date'] <= date("), 'no line is judged by the day of the request');

	$message = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_contains("pg_order_lines_charged(\$lines, date('Y-m-d', \$charged_at)", $message);
	pg_assert_contains("array('order_date' => \$charged_at)", $message);
}
