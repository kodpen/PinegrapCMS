<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a price decrease told to a subscriber
 * (includes/fn/subscription_renewal.php): it is charged on its date, also
 * when the product's price changed again before it, and the later change is
 * told for a charge after it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 100.00 USD a month, charged on the 1st at half past eleven at night.
function subscriptions_price_decrease_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'order_id' => '501', 'order_item_id' => '9001', 'product_id' => '44', 'driver' => 'stripe',
		'status' => 'active', 'period' => 'monthly', 'amount' => '10000', 'currency' => 'USD', 'card_ref' => 'x', 'retry_count' => '0',
		'next_charge_at' => (string) mktime(23, 30, 0, 2, 1, 2027), 'created_at' => (string) mktime(23, 30, 0, 12, 1, 2026),
		'price' => '10000', 'quantity' => '1', 'tax_total' => '0', 'recurring_start_date' => '',
		'recurring_number_of_payments' => '0', 'renewed_count' => '1', 'notice_amount' => null,
	), $over);
}

// The day's job on each date of $prices (Y-m-d => products.price): the notice
// run, then the renewal when the row is due, as the calendar job does. Gives
// the notices told and the charges taken, each as amount@date.
function subscriptions_price_decrease_test_days(array $prices, array $over = array())
{
	$row = subscriptions_price_decrease_test_row($over);
	$notices = array();
	$told = array();
	$charged = array();
	$io = array(
		'lock' => function ($id, $wait = 0) { return true; },
		'unlock' => function ($id) {},
		'read' => function ($id) use (&$row) { return $row; },
		'notice_read' => function ($id) use (&$row) { return $row; },
		'first_order' => function ($row) { return array('order' => array('id' => '501'), 'item' => $row); },
		'charge' => function ($driver, $driver_row) { return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1'); },
		'seal' => function ($token) { return $token; },
		'save' => function ($old, $plan) use (&$row) { $row = array_merge($row, $plan['fields']); return true; },
		'write_order' => function ($row, $first, $answer, $now) { return 880; },
		'log' => function ($message) {},
		'mail' => function ($id, $event_id, $event, $before, $after, $order_id = 0, $detail = '') {},
		'price_notice' => function ($id) use (&$notices) { return $notices; },
	);

	if (isset($over['today'])) {
		$io['today'] = function ($row) use ($over) { return array('price' => $row['product_price']) + $over['today']; };
	}

	$io['event'] = function ($id, $kind, $order_id, $amount, $detail, $remote = '') use (&$notices, &$told, &$charged, &$row, &$now) {
		if ($kind === 'price_notice') {
			array_unshift($notices, array('amount' => (string) $amount, 'detail' => $detail));
			$row['notice_amount'] = (string) $amount;
			$told[] = $amount . '@' . $detail;
		} elseif ($kind === 'renewed') {
			$row['renewed_count'] = (string) ((int) $row['renewed_count'] + 1);
			$charged[] = $amount . '@' . date('Y-m-d', $now);
		}

		return 900;
	};

	foreach ($prices as $day => $price) {
		$now = strtotime($day . ' 00:05:00');
		$row['product_price'] = (string) $price;
		pg_subscription_price_notice_run_row($row, $now, $io);

		if (pg_subscription_renewal_is_due($row, $now)) {
			pg_subscription_renewal_run_row(7, $now, $io);
		}
	}

	return array('told' => $told, 'charged' => $charged);
}

function test_told_decrease_is_charged_on_its_date_when_the_price_changes_again()
{
	$run = subscriptions_price_decrease_test_days(array(
		'2027-01-10' => 8000, '2027-01-25' => 9000, '2027-02-01' => 9000, '2027-03-01' => 9000, '2027-04-01' => 9000,
	));

	pg_assert_same(array('8000@2027-02-01', '9000@2027-03-01'), $run['told']);
	pg_assert_same(array('8000@2027-02-01', '9000@2027-03-01', '9000@2027-04-01'), $run['charged']);
}

// Three changes in one month: the decrease still comes on its date, and what
// was told after it and replaced never does.
function test_told_decrease_stays_while_the_later_change_is_replaced()
{
	$run = subscriptions_price_decrease_test_days(array(
		'2027-01-05' => 8000, '2027-01-10' => 9000, '2027-02-01' => 9000, '2027-02-20' => 9500, '2027-03-01' => 9500, '2027-04-01' => 9500,
	));

	pg_assert_same(array('8000@2027-02-01', '9000@2027-03-01', '9500@2027-04-01'), $run['told'], 'the rise is told for the charge after the decrease, also with 14 days left');
	pg_assert_same(array('8000@2027-02-01', '8000@2027-03-01', '9500@2027-04-01'), $run['charged']);
}

// The price set back, or raised above the old one, before the decrease.
function test_told_decrease_is_charged_when_the_price_is_set_back()
{
	foreach (array(10000, 12000) as $price) {
		$run = subscriptions_price_decrease_test_days(array('2027-01-05' => 8000, '2027-01-06' => $price, '2027-02-01' => $price, '2027-03-01' => $price));
		pg_assert_same(array('8000@2027-02-01', $price . '@2027-03-01'), $run['told'], 'told ' . $price);
		pg_assert_same(array('8000@2027-02-01', $price . '@2027-03-01'), $run['charged'], 'charged ' . $price);
	}
}

// A further decrease needs no day of its own; inside the 14 days it waits.
function test_further_decrease_joins_or_follows_the_first()
{
	$run = subscriptions_price_decrease_test_days(array('2027-01-05' => 8000, '2027-01-10' => 7000, '2027-02-01' => 7000));
	pg_assert_same(array('8000@2027-02-01', '7000@2027-02-01'), $run['told']);
	pg_assert_same(array('7000@2027-02-01'), $run['charged']);

	$run = subscriptions_price_decrease_test_days(array('2027-01-05' => 8000, '2027-01-25' => 7000, '2027-02-01' => 7000, '2027-03-01' => 7000));
	pg_assert_same(array('8000@2027-02-01', '7000@2027-03-01'), $run['told']);
	pg_assert_same(array('8000@2027-02-01', '7000@2027-03-01'), $run['charged']);
}

// A told increase that is replaced before its date is not charged: the
// customer pays the old amount until the later date.
function test_told_increase_is_replaced_by_a_later_change()
{
	$run = subscriptions_price_decrease_test_days(array('2027-01-05' => 12000, '2027-01-25' => 13000, '2027-02-01' => 13000, '2027-03-01' => 13000));
	pg_assert_same(array('12000@2027-02-01', '13000@2027-03-01'), $run['told']);
	pg_assert_same(array('10000@2027-02-01', '13000@2027-03-01'), $run['charged']);

	$run = subscriptions_price_decrease_test_days(array('2027-01-05' => 12000, '2027-01-25' => 11000, '2027-02-01' => 11000, '2027-03-01' => 11000));
	pg_assert_same(array('10000@2027-02-01', '11000@2027-03-01'), $run['charged'], 'a smaller increase is an increase');
}

// Tax on top moves with the price, and a dinar's price is kept in hundredths
// like any other.
function test_told_decrease_with_tax()
{
	foreach (array('EUR', 'KWD') as $currency) {
		$run = subscriptions_price_decrease_test_days(array('2027-01-10' => 8000, '2027-01-25' => 9000, '2027-02-01' => 9000, '2027-03-01' => 9000),
			array('amount' => '11900', 'tax_total' => '1900', 'currency' => $currency));
		pg_assert_same(array('9520@2027-02-01', '10710@2027-03-01'), $run['charged'], '19 percent in ' . $currency);
	}
}

// 1,000 yen and 100 yen of tax a month. 10 percent of 805 yen is 80.5: the
// amount told and charged is whole yen, which is what the card is charged.
function test_told_decrease_without_cents_is_a_whole_amount()
{
	$run = subscriptions_price_decrease_test_days(array('2027-01-10' => 80500, '2027-01-25' => 90000, '2027-02-01' => 90000, '2027-03-01' => 90000),
		array('amount' => '110000', 'price' => '100000', 'tax_total' => '10000', 'currency' => 'JPY', 'today' => array('rate' => 10.0, 'step' => pg_currency_minor_step('JPY'))));
	pg_assert_same(array('88600@2027-02-01', '99000@2027-03-01'), $run['charged']);

	$line = array('price' => '100500', 'quantity' => '1', 'tax_total' => '10050', 'tax_rate' => '10', 'today' => array('rate' => 10.0, 'step' => 100));
	pg_assert_same(110550, pg_subscription_price_amount($line, 100500), 'an unchanged price is the amount already charged');
}

// The last payment of a line with a number of payments is on the decrease's
// date: a later change reaches no charge, so none is told and the decrease
// stands.
function test_told_decrease_of_the_last_payment_stands()
{
	$run = subscriptions_price_decrease_test_days(array('2027-01-05' => 8000, '2027-01-06' => 9000, '2027-02-01' => 9000), array('recurring_number_of_payments' => '3'));
	pg_assert_same(array('8000@2027-02-01'), $run['told']);
	pg_assert_same(array('8000@2027-02-01'), $run['charged']);
}

// My Account, the operator screen and the webhook name the next change.
function test_next_told_change_is_the_one_that_comes_first()
{
	$told = array(array('amount' => '9000', 'detail' => '2027-03-01'), array('amount' => '8000', 'detail' => '2027-02-01'));

	pg_assert_same(array('amount' => 8000, 'date' => '2027-02-01'), pg_subscription_price_next_change('10000', $told, '2027-01-26'));
	pg_assert_same(array('amount' => 9000, 'date' => '2027-03-01'), pg_subscription_price_next_change('8000', $told, '2027-02-01'), 'the decrease is charged');
	pg_assert_same(null, pg_subscription_price_next_change('9000', $told, '2027-03-02'), 'both are');
	pg_assert_same(null, pg_subscription_price_next_change('10000', array(), '2027-03-02'));
	pg_assert_same(array('amount' => 11000, 'date' => '2027-03-01'), pg_subscription_price_next_change('10000', array(array('amount' => '11000', 'detail' => '2027-03-01'), array('amount' => '12000', 'detail' => '2027-02-01')), '2027-01-26'), 'a replaced increase is not promised');

	// An old notice charged long ago comes back with no later one.
	$old = array(array('amount' => '9700', 'detail' => '2027-05-01'), array('amount' => '9500', 'detail' => '2027-02-01'), array('amount' => '8000', 'detail' => '2027-01-01'));
	pg_assert_same(array('amount' => 9700, 'date' => '2027-05-01'), pg_subscription_price_next_change('9500', $old, '2027-04-02'));
	pg_assert_same(0, pg_subscription_price_due(array('amount' => '9500', 'currency' => 'USD'), $old, mktime(10, 0, 0, 4, 2, 2027), 'USD'));
}

// The date is the shop's own day: the job of a quarter past midnight charges
// the notice of a charge at half past eleven that night, east and west.
function test_told_decrease_at_the_turn_of_the_day()
{
	$zone = date_default_timezone_get();

	foreach (array('Pacific/Auckland', 'America/Los_Angeles', 'UTC') as $name) {
		date_default_timezone_set($name);

		try {
			$run = subscriptions_price_decrease_test_days(array('2027-01-10' => 8000, '2027-01-25' => 9000, '2027-02-01' => 9000, '2027-03-01' => 9000, '2027-04-01' => 9000));
		} finally {
			date_default_timezone_set($zone);
		}

		pg_assert_same(array('8000@2027-02-01', '9000@2027-03-01', '9000@2027-04-01'), $run['charged'], $name);
	}
}
