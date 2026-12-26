<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's closed periods (includes/fn/shop_closed_periods.php):
 * the stored list, the ranges they make, the days that count, the posted
 * form; and for the customer rhythm that leaves those days out
 * (includes/fn/customer_rhythm.php, customer_rhythm_pass.php), night by night.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_closed_periods.php');

function _scp_period($from, $to, $yearly = false)
{
	return array('from' => $from, 'to' => $to, 'yearly' => $yearly);
}

function _scp_ranges($periods, $until = '2030-01-01')
{
	return pg_shop_closed_ranges(pg_shop_closed_periods_normalize($periods), strtotime($until));
}

// The days that count from one moment to another.
function _scp_days($periods, $from, $to)
{
	return round(pg_shop_counted_seconds(_scp_ranges($periods), strtotime($from), strtotime($to)) / 86400, 2);
}

// Runs a callback in a time zone and puts the old one back.
function _scp_in_zone($zone, $call)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$call();
	} finally {
		date_default_timezone_set($before);
	}
}

// Orders of customers: name => list of 'Y-m-d H:i', as the walk reads them.
function _scp_orders($customers)
{
	$orders = array();

	foreach ($customers as $name => $times) {
		foreach ($times as $time) {
			$orders[] = array('order_date' => is_int($time) ? $time : strtotime($time), 'billing_email_address' => $name . '@example.com', 'contact_id' => 0,
				'total' => 5000, 'currency_code' => 'TRY', 'status' => 'complete', 'refunded_amount' => 0, 'type' => 'online', 'cancelled_at' => null);
		}
	}

	usort($orders, function ($a, $b) {
		return $a['order_date'] - $b['order_date'];
	});

	foreach ($orders as $index => $order) {
		$orders[$index]['id'] = $index + 1;
		$orders[$index]['order_number'] = $index + 1;
	}

	return $orders;
}

// One nightly pass over the orders placed so far, as the general job makes
// it: the rows replaced, the periods kept; returns the moves told.
function _scp_night(&$site, $orders, $periods, $now)
{
	$periods = pg_shop_closed_periods_normalize($periods);
	$state = pg_customer_rhythm_pass_state_new($now);
	$state['closed'] = pg_shop_closed_ranges($periods, $now + (366 * 86400));
	$state['anew'] = isset($site['periods']) && pg_shop_closed_differs($site['periods'], $periods, $now);
	pg_customer_rhythm_pass_add_rows($state, array_values(array_filter($orders, function ($order) use ($now) {
		return $order['order_date'] <= $now;
	})), array());
	$store = pg_customer_rhythm_pass_store($state, array(), array());
	$told = array();

	foreach ($state['c'] as $key => $text) {
		$made = pg_customer_rhythm_pass_row($key, pg_customer_rhythm_pass_orders($text), array(), isset($site['rows'][$key]) ? $site['rows'][$key] : null, $store, array(), $now);

		if ($made['moved']) {
			$told[] = date('Y-m-d', $now) . ' ' . pg_customer_rhythm_stage_name($made['row']['stage']);
		}

		$site['rows'][$key] = $made['row'];
	}

	$site['periods'] = $periods;

	return $told;
}

function _scp_nights(&$site, $orders, $periods, $from, $to, $skip = array())
{
	$told = array();

	for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
		if (!in_array($day, $skip, true)) {
			$told = array_merge($told, _scp_night($site, $orders, $periods, strtotime($day . ' 02:30')));
		}
	}

	return $told;
}

function _scp_stage($site, $name)
{
	return pg_customer_rhythm_stage_name($site['rows'][pg_customer_value_key(array('billing_email_address' => $name . '@example.com'))]['stage']);
}

function test_shop_closed_periods_stored_list()
{
	pg_assert_same('', pg_shop_closed_periods_encode(array()), 'an empty list removes the row');
	pg_assert_same(array(), pg_shop_closed_periods_normalize(''));
	pg_assert_same(array(), pg_shop_closed_periods_normalize('no json'));
	pg_assert_same(array(), pg_shop_closed_periods_normalize(array('x', array('from' => '2026-02-30', 'to' => '2026-03-01'), array('from' => array(), 'to' => '2026-03-01'))));

	$list = array(_scp_period('2026-10-01', '2027-04-30', true), _scp_period('2026-08-01', '2026-08-15'), _scp_period('2026-08-01', '2026-08-15'));
	$stored = pg_shop_closed_periods_encode($list);
	pg_assert_same(array(_scp_period('2026-08-01', '2026-08-15'), _scp_period('2026-10-01', '2027-04-30', true)), pg_shop_closed_periods_normalize($stored), 'by first day, each once');
	pg_assert_same($stored, pg_shop_closed_periods_encode(pg_shop_closed_periods_normalize($stored)));
}

function test_shop_closed_period_checks()
{
	pg_assert_same('order', pg_shop_closed_period('2026-08-15', '2026-08-01', false));
	pg_assert_same('date', pg_shop_closed_period('', '2026-08-01', false));
	pg_assert_same('date', pg_shop_closed_period('2026-08-01', '', false), 'a mistyped last day arrives empty and is no single day');
	pg_assert_same('long', pg_shop_closed_period('2026-10-01', '2027-10-01', true));
	pg_assert_same(_scp_period('2026-08-15', '2026-08-15'), pg_shop_closed_period('2026-08-15', '2026-08-15', false), 'one day');
	pg_assert_same(_scp_period('2026-10-01', '2027-04-30', true), pg_shop_closed_period('2026-10-01', '2026-04-30', true), 'over New Year');
	pg_assert_same(_scp_period('2026-06-01', '2026-08-31', true), pg_shop_closed_period('2026-06-01', '2024-08-31', true));
	pg_assert_same(_scp_period('2026-10-01', '2027-02-28', true), pg_shop_closed_period('2026-10-01', '2024-02-29', true), 'no 29 February in 2027');
}

function test_shop_closed_days_that_count()
{
	$winter = array(_scp_period('2026-10-01', '2027-04-30', true));

	pg_assert_same(2.0, _scp_days($winter, '2026-09-30', '2027-05-02'), 'over New Year');
	pg_assert_same(2.0, _scp_days($winter, '2023-09-30', '2024-05-02'), 'an earlier year, over 29 February');
	pg_assert_same(0.0, _scp_days($winter, '2026-12-01', '2027-03-01'), 'both days inside');
	pg_assert_same(153.0, _scp_days($winter, '2027-01-10', '2028-01-10'), 'a year has its open days only');
	pg_assert_same(214.0, _scp_days(array(_scp_period('2026-10-01', '2027-04-30')), '2027-09-30', '2028-05-01'), 'without Every year only once');
	pg_assert_same(4.0, _scp_days(array(_scp_period('2026-08-10', '2026-08-10')), '2026-08-08', '2026-08-13'), 'one day');
	pg_assert_same(5.0, _scp_days(array(), '2026-08-08', '2026-08-13'));
	pg_assert_same(-3.0, _scp_days($winter, '2027-05-04', '2027-05-01'), 'backwards');

	// Overlapping, touching and enclosed periods are one.
	$many = array(_scp_period('2026-08-01', '2026-08-10'), _scp_period('2026-08-05', '2026-08-15'), _scp_period('2026-08-16', '2026-08-20'), _scp_period('2026-08-03', '2026-08-04'));
	pg_assert_same(1, count(_scp_ranges($many)));
	pg_assert_same(11.0, _scp_days($many, '2026-08-01', '2026-09-01'));
}

function test_shop_closed_29_february()
{
	$to = array(_scp_period('2028-02-01', '2028-02-29', true));
	pg_assert_same(1.0, _scp_days($to, '2028-02-01', '2028-03-02'));
	pg_assert_same(1.0, _scp_days($to, '2027-02-01', '2027-03-02'), 'ends on 28 February');

	$from = array(_scp_period('2028-02-29', '2028-03-10', true));
	pg_assert_same(1.0, _scp_days($from, '2028-02-28', '2028-03-11'));
	pg_assert_same(1.0, _scp_days($from, '2027-02-28', '2027-03-11'), 'begins on 1 March');

	$only = array(_scp_period('2028-02-29', '2028-02-29', true));
	pg_assert_same(2.0, _scp_days($only, '2028-02-28', '2028-03-02'));
	pg_assert_same(2.0, _scp_days($only, '2027-02-28', '2027-03-02'), 'no such day that year');
}

// A day begins and ends at the site's midnight, a day of 23 hours included.
function test_shop_closed_site_time_zone()
{
	foreach (array('Europe/Istanbul', 'America/New_York', 'Pacific/Auckland') as $zone) {
		_scp_in_zone($zone, function () use ($zone) {
			$ranges = _scp_ranges(array(_scp_period('2026-03-01', '2026-04-10')));
			pg_assert_same('2026-03-01 00:00', date('Y-m-d H:i', $ranges[0][0]), $zone);
			pg_assert_same('2026-04-11 00:00', date('Y-m-d H:i', $ranges[0][1]), $zone);
			pg_assert_same(0, pg_shop_closed_until($ranges, $ranges[0][0] - 1));
			pg_assert_same($ranges[0][1], pg_shop_closed_until($ranges, $ranges[0][0]));
			pg_assert_same($ranges[0][1], pg_shop_closed_until($ranges, $ranges[0][1] - 1));
			pg_assert_same(0, pg_shop_closed_until($ranges, $ranges[0][1]), 'open from the midnight after');
			pg_assert_same($ranges[0][1], pg_shop_closed_opened($ranges, $ranges[0][1]));
			pg_assert_same(0, pg_shop_closed_opened($ranges, $ranges[0][1] - 1));
		});
	}
}

function test_shop_closed_change_that_counts()
{
	$now = strtotime('2026-09-15 02:00');
	$differs = function ($one, $other) use ($now) {
		return pg_shop_closed_differs(pg_shop_closed_periods_normalize($one), pg_shop_closed_periods_normalize($other), $now);
	};

	pg_assert_false($differs(array(), array()));
	pg_assert_false($differs(array(), array(_scp_period('2026-10-01', '2027-04-30'))), 'still to come');
	pg_assert_true($differs(array(), array(_scp_period('2026-10-01', '2027-04-30', true))), 'every year reaches back');
	pg_assert_false($differs(array(_scp_period('2026-09-01', '2026-09-20')), array(_scp_period('2026-09-01', '2026-09-30'))), 'a running one made longer');
	pg_assert_true($differs(array(_scp_period('2026-09-01', '2026-09-20')), array(_scp_period('2026-09-01', '2026-09-10'))));
	pg_assert_true($differs(array(_scp_period('2026-08-01', '2026-08-10')), array()));
}

function test_shop_closed_form()
{
	$read = pg_shop_closed_periods_from_post(array(
		array('from' => '2026-10-01', 'to' => '2027-04-30', 'yearly' => '1'),
		'7' => array('from' => '2026-08-10', 'to' => '2026-08-10'),
		array('from' => '', 'to' => '', 'yearly' => '1'),
		'junk',
	));
	pg_assert_same(array(), $read['rows']);
	pg_assert_same(array(_scp_period('2026-08-10', '2026-08-10'), _scp_period('2026-10-01', '2027-04-30', true)), $read['periods'], 'a row without dates is no period');

	foreach (array('x', null, array()) as $nothing) {
		pg_assert_same(array('periods' => array(), 'rows' => array()), pg_shop_closed_periods_from_post($nothing));
	}

	$read = pg_shop_closed_periods_from_post(array(
		array('from' => '2026-08-10', 'to' => '2026-08-01'),
		array('from' => '2026-07-01', 'to' => '2026-07-02'),
		array('from' => '', 'to' => '2026-07-02'),
		array('from' => array('x'), 'to' => 'soon'),
	));
	pg_assert_same(4, count($read['rows']), 'every row is drawn again');
	pg_assert_same(lang('The last day is before the first day.'), $read['rows'][0]['error']);
	pg_assert_same('2026-08-01', $read['rows'][0]['to'], 'as typed');
	pg_assert_same('', $read['rows'][1]['error']);
	pg_assert_same(lang('Give the first and the last day of the period.'), $read['rows'][2]['error']);
	pg_assert_true($read['rows'][3]['error'] === lang('Give the first and the last day of the period.'));
	pg_assert_contains('aria-invalid="true"', pg_shop_closed_periods_row_html(0, $read['rows'][0]));
}

// A shop without periods: every figure of a pass is the one it was before
// there were any. The sum was taken from the code before them.
function test_customer_rhythm_without_closed_periods_is_unchanged()
{
	$customers = array();
	$start = 1700000000;

	for ($n = 0; $n < 260; $n++) {
		$time = $start + ($n * 7919);

		for ($order = 0, $count = 1 + ($n % 7); $order < $count; $order++) {
			$customers['c' . $n][] = $time;
			$time += 3600 * (10 + (($n * 37 + $order * 101) % 900));
		}
	}

	$orders = _scp_orders($customers);
	$state = pg_customer_rhythm_pass_state_new($start + (240 * 86400));
	$state['closed'] = _scp_ranges(array());
	pg_customer_rhythm_pass_add_rows($state, $orders, array());
	$store = pg_customer_rhythm_pass_store($state, array(), array());
	$rows = array();

	foreach ($state['c'] as $key => $text) {
		$list = pg_customer_rhythm_pass_orders($text);
		$first = pg_customer_rhythm_pass_row($key, $list, array(), null, $store, array(), $state['started']);
		$later = pg_customer_rhythm_pass_row($key, $list, array(), $first['row'], $store, array(), $state['started'] + (20 * 86400));
		$rows[] = array(array_values($first['row']), array_values($later['row']), $later['moved']);
	}

	pg_assert_false($store['curve']['fixed']);
	pg_assert_same('09a5ce11e0817d71c7deed1ed0ba6037', md5(json_encode(array($store['median'], array_map('strval', array_map(function ($chance) {
		return round($chance, 6);
	}, $store['curve']['bands'])), $rows))));
}

// The winter of the issue: nobody is told anything while the shop is closed,
// the interval stays the customer's own, and after it the silence goes on
// from where it stood.
function test_customer_rhythm_closed_winter()
{
	$winter = array(_scp_period('2026-10-01', '2027-04-30', true));
	$orders = _scp_orders(array('ada' => array('2026-08-20 12:00', '2026-08-29 12:00', '2026-09-07 12:00', '2026-09-16 12:00', '2026-09-25 12:00')));
	$site = array();

	pg_assert_same(array(), _scp_nights($site, $orders, $winter, '2026-09-26', '2027-04-30'), 'told nothing');
	pg_assert_same('regular', _scp_stage($site, 'ada'));
	pg_assert_same(array('2027-05-05 due', '2027-05-14 late', '2027-05-23 slipping'), array_slice(_scp_nights($site, $orders, $winter, '2027-05-01', '2027-05-25'), 0, 3), 'nine counted days after 25 September');

	// The same winter without the period: lost long before spring.
	$site = array();
	_scp_nights($site, $orders, array(), '2026-09-26', '2027-01-31');
	pg_assert_same('lost', _scp_stage($site, 'ada'));

	// The period given now: counted anew once, told to nobody.
	pg_assert_same(array(), _scp_nights($site, $orders, $winter, '2027-02-01', '2027-02-01'));
	pg_assert_same('regular', _scp_stage($site, 'ada'));

	// Given in the open season after it: as silent.
	$site = array();
	_scp_nights($site, $orders, array(), '2026-09-26', '2027-05-01');
	pg_assert_same(array(), _scp_nights($site, $orders, $winter, '2027-05-02', '2027-05-02'));
	pg_assert_same('regular', _scp_stage($site, 'ada'));
	pg_assert_same(array('2027-05-05 due'), _scp_nights($site, $orders, $winter, '2027-05-03', '2027-05-06'), 'then as every night');
}

// An interval is not learned from September to May, and the next twelve
// months have the open days only.
function test_customer_rhythm_closed_gap_and_expected()
{
	$winter = _scp_ranges(array(_scp_period('2026-10-01', '2027-04-30', true)));
	$orders = _scp_orders(array('ada' => array('2026-09-24 12:00', '2027-05-07 12:00')));
	$now = strtotime('2027-05-08 12:00');

	pg_assert_same(array(225.0), pg_customer_rhythm_customer($orders, null, $now)['gaps']);
	$customer = pg_customer_rhythm_customer($orders, null, $now, $winter);
	pg_assert_same(array(13.0), $customer['gaps']);
	pg_assert_same(1, $customer['days']);

	// One order each season, on the same day: one order a year is expected.
	$orders = _scp_orders(array('ada' => array('2026-06-01 12:00', '2027-06-01 12:00')));
	$customer = pg_customer_rhythm_customer($orders, null, $now, $winter);
	pg_assert_same(153.0, $customer['interval']);
	pg_assert_same(5000, pg_customer_rhythm_expected(1.0, 153.0, 5000, 10000, 153));

	// Less than a counted day apart is one visit, on the card too.
	$orders = _scp_orders(array('ada' => array('2026-09-30 20:00', '2027-05-01 09:00')));
	pg_assert_same(array(), pg_customer_rhythm_customer($orders, null, $now, $winter)['gaps']);
	$row = array('orders' => 2, 'first_order_at' => $orders[0]['order_date'], 'last_order_at' => $orders[1]['order_date']);
	pg_assert_true(pg_customer_rhythm_own_interval($row));
	pg_assert_false(pg_customer_rhythm_own_interval($row, $winter));
}

// An order placed while the shop is closed counts, and brings its customer
// back without a word; also when no pass ran on the period's last day.
function test_customer_rhythm_order_inside_a_closed_period()
{
	$winter = array(_scp_period('2026-10-01', '2027-04-30', true));
	$orders = _scp_orders(array('ada' => array('2026-07-20 12:00', '2026-07-25 12:00', '2026-07-30 12:00', '2027-04-30 15:00')));

	foreach (array(array(), array('2027-04-29', '2027-04-30', '2027-05-01')) as $skip) {
		$site = array();
		_scp_nights($site, $orders, $winter, '2026-07-31', '2026-09-30');
		pg_assert_same('lost', _scp_stage($site, 'ada'));
		pg_assert_same(array(), _scp_nights($site, $orders, $winter, '2026-10-01', '2027-05-03', $skip), 'told nothing');
		pg_assert_same('won_back', _scp_stage($site, 'ada'));
		pg_assert_same(array('2027-05-06 due'), _scp_nights($site, $orders, $winter, '2027-05-04', '2027-05-08'));
	}
}

// A pass that stood still over the whole period and the week after it tells
// the open week only.
function test_customer_rhythm_pass_missed_over_the_period()
{
	$winter = array(_scp_period('2026-10-01', '2027-04-30', true));
	$orders = _scp_orders(array('ada' => array('2026-09-07 12:00', '2026-09-16 12:00', '2026-09-25 12:00')));
	$site = array();
	_scp_nights($site, $orders, $winter, '2026-09-26', '2026-09-28');

	pg_assert_same(array('2027-05-06 due'), _scp_night($site, $orders, $winter, strtotime('2027-05-06 02:30')));
}

// The pass counts with the periods it began with and keeps them, so the
// next one knows whether they changed.
function test_customer_rhythm_summary_keeps_the_periods()
{
	$store = array('median' => null, 'curve' => array('fixed' => true, 'bands' => array()), 'products' => array());
	$counts = array('customers' => 0, 'stages' => array());
	$periods = array(_scp_period('2026-10-01', '2027-04-30', true));

	pg_assert_false(isset(json_decode(pg_customer_rhythm_summary_encode($store, 1, $counts + array('closed' => array())), true)['closed']), 'as before without one');
	pg_assert_same($periods, pg_shop_closed_periods_normalize(json_decode(pg_customer_rhythm_summary_encode($store, 1, $counts + array('closed' => $periods)), true)['closed']));
}
