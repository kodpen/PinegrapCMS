<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults fixed in the new dashboard's shop cards
 * (includes/dashboard/v2/cards/shop.php and orders.php): the Ecommerce
 * Summary's change compares the period up to this moment with the window
 * before it up to the same moment, the Orders card names an order's amount
 * in the currency it was charged in, and an order with nothing to ship is
 * never "Not shipped yet".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/recovery.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/forms.php');

// Today at 10:30 against the whole of yesterday read every morning as a
// fall; the window compared with stops at the same time of day.
function test_dashboard_v2_shop_hunt_today_compares_up_to_now()
{
	$midnight = mktime(0, 0, 0, 3, 10, 2026);
	$now = mktime(10, 30, 0, 3, 10, 2026);

	$windows = pg_dashboard_v2_shop_windows(0, 0, $midnight, $now);
	pg_assert_same(array($midnight, mktime(0, 0, 0, 3, 11, 2026)), $windows['now'], 'today is still read to midnight');
	pg_assert_same(array(mktime(0, 0, 0, 3, 9, 2026), mktime(10, 30, 0, 3, 9, 2026)), $windows['before'], 'yesterday up to 10:30');

	$windows = pg_dashboard_v2_shop_windows(1, 0, $midnight, $now);
	pg_assert_same(array(mktime(0, 0, 0, 2, 25, 2026), mktime(10, 30, 0, 3, 3, 2026)), $windows['before'], 'the 7 days before, the last one up to 10:30');

	$windows = pg_dashboard_v2_shop_windows(2, 1, $midnight, $now);
	pg_assert_same(array(mktime(0, 0, 0, 2, 9, 2025), mktime(10, 30, 0, 3, 10, 2025)), $windows['before'], 'a year back, up to 10:30');

	pg_assert_same(array(mktime(0, 0, 0, 3, 9, 2026), $midnight), pg_dashboard_v2_shop_windows(0, 0, $midnight)['before'], 'without a time, whole days as before');
}

// A clock change inside the window keeps the same time of day.
function test_dashboard_v2_shop_hunt_compare_end_across_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	$midnight = mktime(0, 0, 0, 4, 1, 2026);
	$now = mktime(9, 0, 0, 4, 1, 2026);
	$before = pg_dashboard_v2_shop_windows(1, 0, $midnight, $now)['before'];

	pg_assert_same('2026-03-25 09:00', date('Y-m-d H:i', $before[1]), 'seven days before at 09:00, though March 29 was 23 hours');

	date_default_timezone_set($zone);
}

// An order charged in euros listed its total with the store's symbol.
function test_dashboard_v2_shop_hunt_order_amount_in_its_currency()
{
	$order = array('id' => 9, 'order_number' => 'A-9', 'status' => 'complete', 'total' => 5000, 'timestamp' => time(), 'name' => 'Jan', 'shipped' => true, 'charged_currency' => 'EUR');
	$base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';

	$row = pg_dashboard_v2_order_row($order, true, array('EUR' => '€'));
	pg_assert_same(pg_money_text(50, '€', ''), $row['amount'], 'the euro symbol');

	$row = pg_dashboard_v2_order_row($order, true, array());
	pg_assert_same(pg_money_text(50, '', ' EUR'), $row['amount'], 'the code after the figure when the store lists no symbol');

	$order['charged_currency'] = $base;
	pg_assert_same(pg_dashboard_v2_money(5000), pg_dashboard_v2_order_row($order, true)['amount'], 'an order in the base currency as before');

	unset($order['charged_currency']);
	pg_assert_same(pg_dashboard_v2_money(5000), pg_dashboard_v2_order_row($order, true)['amount'], 'an older order without the column');

	pg_assert_same(array(), pg_dashboard_v2_order_currencies(array()), 'no orders, no query');
}

// An order of downloads alone waited "Not shipped yet" in the warn tone
// for ever.
function test_dashboard_v2_shop_hunt_order_with_nothing_to_ship()
{
	$order = array('id' => 7, 'order_number' => 'A-7', 'status' => 'complete', 'total' => 100, 'timestamp' => time(), 'name' => 'Ayşe', 'shipped' => false, 'ships' => false);

	$row = pg_dashboard_v2_order_row($order, true);
	pg_assert_same(array('', ''), array($row['note'], $row['tone']), 'nothing to ship, no shipping state');

	$order['ships'] = true;
	pg_assert_same(array(lang('Not shipped yet'), 'warn'), array(pg_dashboard_v2_order_row($order, true)['note'], pg_dashboard_v2_order_row($order, true)['tone']));

	$order['ships'] = false;
	$order['status'] = 'cancelled';
	pg_assert_same('bad', pg_dashboard_v2_order_row($order, true)['tone'], 'cancelled is still said');

	pg_assert_same(array(), pg_dashboard_v2_orders_shipping(array()), 'no orders, no query');
}

// The Recovered carts card set today so far against the whole of yesterday
// and read "down" every morning; it now takes its windows from the moment,
// as the Ecommerce Summary does.
function test_dashboard_v2_shop_hunt_windows_from_the_moment()
{
	$now = mktime(10, 30, 0, 3, 10, 2026);
	$midnight = mktime(0, 0, 0, 3, 10, 2026);

	pg_assert_same(pg_dashboard_v2_shop_windows(0, 0, $midnight, $now), pg_dashboard_v2_shop_windows_at(0, 0, $now), 'today from the moment');
	pg_assert_same(array(mktime(0, 0, 0, 3, 9, 2026), mktime(10, 30, 0, 3, 9, 2026)), pg_dashboard_v2_shop_windows_at(0, 0, $now)['before'], 'yesterday up to 10:30');
	pg_assert_same(array(mktime(0, 0, 0, 2, 9, 2025), mktime(10, 30, 0, 3, 10, 2025)), pg_dashboard_v2_shop_windows_at(2, 1, $now)['before'], 'a year back, up to 10:30');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/recovery.php');
	pg_assert_true(strpos($source, 'pg_dashboard_v2_shop_windows_at(') !== false, 'the card reads its windows from the moment');
}

// The change says what it is set against, so "down 12%" at 10:30 reads as
// against yesterday up to 10:30, not the whole day.
function test_dashboard_v2_shop_hunt_compared_text()
{
	$now = mktime(10, 30, 0, 3, 10, 2026);
	$time = get_absolute_time(array('timestamp' => $now, 'type' => 'time', 'format' => 'plain_text', 'timezone_type' => 'site'));

	pg_assert_same(lang(array('string' => 'vs. yesterday until {var:1}', 'vars' => $time)), pg_dashboard_v2_compared_text(0, 0, $now));
	pg_assert_same(lang(array('string' => 'vs. a year ago until {var:1}', 'vars' => $time)), pg_dashboard_v2_compared_text(0, 1, $now));
	pg_assert_same(lang(array('string' => 'vs. the {var:1} days before', 'vars' => '7')), pg_dashboard_v2_compared_text(1, 0, $now));
	pg_assert_same(lang('vs. the same days last year'), pg_dashboard_v2_compared_text(2, 1, $now));
	pg_assert_same('', pg_dashboard_v2_compared_text(0, 2, $now), 'no compare, no words');

	pg_assert_same('', pg_dashboard_v2_change_text(null, 0, 0, $now), 'no change figure, no words');
	pg_assert_same(lang(array('string' => 'down {var:1}%', 'vars' => '12')) . ' ' . pg_dashboard_v2_compared_text(0, 0, $now), pg_dashboard_v2_change_text(pg_dashboard_v2_change(88, 100), 0, 0, $now));
}

// The Form submissions card had the same fault: today so far against the
// whole of yesterday. The period before now stops at the same time of day.
function test_dashboard_v2_shop_hunt_forms_compare_up_to_now()
{
	$midnight = mktime(0, 0, 0, 6, 15, 2026);
	$now = mktime(9, 15, 0, 6, 15, 2026);

	$day = pg_dashboard_v2_forms_window(0, $midnight, $now);
	pg_assert_same(array(mktime(0, 0, 0, 6, 14, 2026), mktime(9, 15, 0, 6, 14, 2026)), array($day['before'], $day['before_to']), 'yesterday up to 09:15');

	$week = pg_dashboard_v2_forms_window(1, $midnight, $now);
	pg_assert_same(mktime(9, 15, 0, 6, 8, 2026), $week['before_to'], 'the week before, its last day up to 09:15');

	pg_assert_same(mktime(0, 0, 0, 6, 15, 2026), pg_dashboard_v2_forms_window(0, $midnight)['before_to'], 'without a time, whole days as before');
}
