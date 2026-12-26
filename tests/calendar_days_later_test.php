<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_calendar_days_later() (includes/fn/core.php): a timestamp
 * moved by whole calendar days keeps the local date right across a
 * daylight saving change, where adding 86400 seconds lands an hour off and
 * on the wrong day near midnight. The start date of a recurring product is
 * counted so on Express Order, in the cart and in the order form widget.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $check with the default time zone set to $zone, then restores it.
function _calendar_days_later_test_in_zone($zone, $check)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$check();
	} finally {
		date_default_timezone_set($before);
	}
}

function test_calendar_days_later_yesterday_after_spring_change()
{
	_calendar_days_later_test_in_zone('Europe/Berlin', function () {
		// 00:30 on the day after the clock went forward (2026-03-29).
		$now = mktime(0, 30, 0, 3, 30, 2026);

		pg_assert_same('2026-03-28', date('Y-m-d', $now - 86400), 'the old arithmetic lands on the day before yesterday');
		pg_assert_same('2026-03-29', date('Y-m-d', pg_calendar_days_later(-1, $now)), 'yesterday is the calendar day before');
		pg_assert_same('00:30:00', date('H:i:s', pg_calendar_days_later(-1, $now)), 'the local time of day is kept');
	});
}

function test_calendar_days_later_forward_across_changes()
{
	_calendar_days_later_test_in_zone('Europe/Berlin', function () {
		// 23:30 the evening before the spring change.
		$spring = mktime(23, 30, 0, 3, 28, 2026);
		pg_assert_same('2026-03-29', date('Y-m-d', pg_calendar_days_later(1, $spring)), 'one day after the spring evening');
		pg_assert_same('2026-04-27', date('Y-m-d', pg_calendar_days_later(30, $spring)), 'thirty days, month boundary included');

		// 00:30 on the autumn change day (2026-10-25): that day lasts 25 hours.
		$autumn = mktime(0, 30, 0, 10, 25, 2026);
		pg_assert_same('2026-10-26', date('Y-m-d', pg_calendar_days_later(1, $autumn)), 'one day after the autumn change night');
		pg_assert_same('2027-10-25', date('Y-m-d', pg_calendar_days_later(365, $autumn)), 'a year of days');
	});
}

function test_calendar_days_later_plain_days()
{
	_calendar_days_later_test_in_zone('UTC', function () {
		$now = mktime(12, 0, 0, 12, 31, 2026);

		pg_assert_same($now, pg_calendar_days_later(0, $now), 'zero days is the same moment');
		pg_assert_same('2027-01-01', date('Y-m-d', pg_calendar_days_later(1, $now)), 'over the year end');
		pg_assert_same('2026-12-30', date('Y-m-d', pg_calendar_days_later('-1', $now)), 'a numeric string counts as days');
	});
}

// Runs $check($now, $expected) for a start three days later in New York: in
// the hour after midnight before the clock goes back, in the hour before
// midnight before it goes forward, and on an ordinary day.
function _calendar_days_later_test_recurring_starts($check)
{
	_calendar_days_later_test_in_zone('America/New_York', function () use ($check) {
		$check(mktime(0, 30, 0, 10, 31, 2026), '2026-11-03');
		$check(mktime(23, 30, 0, 3, 13, 2027), '2027-03-16');
		$check(mktime(12, 0, 0, 6, 10, 2027), '2027-06-13');
	});
}

function test_recurring_start_express_order_stores_calendar_days()
{
	// Express Order runs as a page: the date its fixed schedule stores is
	// taken from the source and worked out with the clock given.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	$from = (int) strpos($source, "\$recurring_number_of_payments = \$order_item['number_of_payments'];");
	$block = substr($source, $from, (int) strpos($source, 'UPDATE order_items', $from) - $from);
	pg_assert_true($from > 0, 'the fixed schedule is found');
	pg_assert_true(strpos($block, "\$recurring_start_date = _pg_cart_recurring_defaults(array('recurring_start_days' => \$order_item['start']))['start_date'];") !== false, 'the start date is the one of the defaults');
	pg_assert_true(strpos($block, '86400') === false, 'no day is counted in seconds');

	_calendar_days_later_test_recurring_starts(function ($now, $expected) {
		pg_assert_same($expected, _pg_cart_recurring_defaults(array('recurring_start_days' => '3'), $now)['start_date'], 'from ' . date('Y-m-d H:i', $now));
	});
}

function test_recurring_start_cart_action_stores_calendar_days()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');
	pg_assert_true(strpos($source, '$_def = _pg_cart_recurring_defaults($_rr);') !== false, 'the cart stores the defaults, with no second way to count');

	_calendar_days_later_test_recurring_starts(function ($now, $expected) {
		$row = array('payment_period' => '', 'product_number_of_payments' => '12', 'recurring_start_days' => '3');
		pg_assert_same(array('period' => 'Monthly', 'payments' => 12, 'start_date' => $expected), _pg_cart_recurring_defaults($row, $now), 'from ' . date('Y-m-d H:i', $now));
	});
}

function test_recurring_start_order_form_widget_opens_with_calendar_days()
{
	$form = new class {
		public function get_field_value($name) { return ''; }
		public function check_field_error($name) { return false; }
	};
	$product = array('id' => 7, 'payment_period' => 'Monthly', 'number_of_payments' => '12', 'start' => '3');

	_calendar_days_later_test_recurring_starts(function ($now, $expected) use ($form, $product) {
		$values = _pg_of_schedule_values($product, $form, true, $now);
		$written = date((DATE_FORMAT == 'month_day' ? 'n/j' : 'j/n') . '/Y', strtotime($expected . ' 12:00:00'));
		pg_assert_same($written, $values['start'], 'from ' . date('Y-m-d H:i', $now));
	});
}
