<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the requested arrival date at checkout: a date that has passed
 * or that no shipping method can meet comes back from
 * get_shipping_methods() with the arrival_date code, so the checkout shows
 * its own message instead of the "We cannot ship to this address" notice;
 * the date box offers no day before today, and a hidden box is not posted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_arrival_date_passed_only_before_today()
{
	pg_assert_true(pg_arrival_date_passed('2026-10-01', '2026-11-01'), 'a day of last month');
	pg_assert_true(pg_arrival_date_passed('2026-10-31', '2026-11-01'), 'yesterday');
	pg_assert_false(pg_arrival_date_passed('2026-11-01', '2026-11-01'), 'today');
	pg_assert_false(pg_arrival_date_passed('2026-11-20', '2026-11-01'), 'a later day');
	pg_assert_false(pg_arrival_date_passed('0000-00-00', '2026-11-01'), 'no date (At once)');
	pg_assert_false(pg_arrival_date_passed('', '2026-11-01'), 'empty');
	pg_assert_false(pg_arrival_date_passed('2026-02-30', '2026-11-01'), 'impossible date');
}

function test_checkout_arrival_date_box_bounds()
{
	pg_assert_same(' min="2026-11-01"', _eo_custom_arrival_bounds('', '2026-11-01'), 'no latest date');
	pg_assert_same(' min="2026-11-01"', _eo_custom_arrival_bounds('0000-00-00', '2026-11-01'), 'zero latest date');
	pg_assert_same(' min="2026-11-01" max="2026-12-31"', _eo_custom_arrival_bounds('2026-12-31', '2026-11-01'), 'latest date');
	pg_assert_same('', _eo_custom_arrival_bounds('', ''), 'no today');
}

function test_arrival_date_errors_carry_the_arrival_date_code()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping.php');

	pg_assert_true(
		preg_match("/'code' => 'arrival_date',\s*'message' => lang\('Sorry, we could not find a shipping method that would guarantee delivery/", $source) === 1,
		'no method meets the date: coded, so the checkout keeps it out of the address notice');
	pg_assert_true(
		preg_match("/pg_arrival_date_passed\(\\\$arrival_date, date\('Y-m-d'\)\)\)\s*\{\s*return array\(\s*'status' => 'error',\s*'code' => 'arrival_date',/", $source) === 1,
		'a passed date: coded');
}

function test_checkout_hidden_arrival_date_box_is_not_posted()
{
	$js = _eo_render_widget_js(7, 'eo_form', true, array(array('id' => 3)), '/', array(
		'shipping_drawn' => 0,
		'shipping'       => 0,
		'total'          => 2700,
	));

	pg_assert_true(strpos($js, "cd.querySelectorAll('input').forEach(function (inp) { inp.disabled = true; refreshField(inp); });") !== false, 'hidden boxes are disabled');
	pg_assert_true(strpos($js, "custWrap.querySelectorAll('input').forEach(function (inp) { inp.disabled = false; refreshField(inp); });") !== false, 'the shown box is enabled, the date control told');
}

function test_arrival_dates_offered_sql_matches_the_listed_window()
{
	pg_assert_same(
		"(status = 'enabled') AND (start_date <= CURRENT_DATE()) AND (concat(end_date, ' 17:00:00') > NOW()) AND ((custom = 1) OR (arrival_date = '0000-00-00') OR (arrival_date >= CURRENT_DATE()))",
		pg_arrival_dates_offered_sql('17:00:00'),
		'the window the arrival date list shows');
	pg_assert_same(
		"(status = 'enabled') AND (start_date <= CURRENT_DATE()) AND (concat(end_date, ' 9:30') > NOW()) AND ((custom = 1) OR (arrival_date = '0000-00-00') OR (arrival_date >= CURRENT_DATE()))",
		pg_arrival_dates_offered_sql('9:30'),
		'hours and minutes');
	pg_assert_same(
		"(status = 'enabled') AND (start_date <= CURRENT_DATE()) AND (concat(end_date, ' 23:59:59') > NOW()) AND ((custom = 1) OR (arrival_date = '0000-00-00') OR (arrival_date >= CURRENT_DATE()))",
		pg_arrival_dates_offered_sql("17:00') OR ('1"),
		'anything but a time reads as the end of the day');
}

// A fixed arrival date (Arrival Date 24 December, End Date 30 December) was
// offered until its End Date, after its day had passed: no shipping method
// could meet it and the visitor was refused on the next step. Its day ends
// the offer too; a custom one and an As soon as possible one have no day.
function test_arrival_dates_offered_sql_ends_on_the_arrival_day()
{
	$sql = pg_arrival_dates_offered_sql('17:00');

	pg_assert_contains("(arrival_date >= CURRENT_DATE())", $sql, 'a passed day is not offered');
	pg_assert_contains("(custom = 1)", $sql, 'a custom arrival date has no fixed day');
	pg_assert_contains("(arrival_date = '0000-00-00')", $sql, 'As soon as possible has no day');

	$files = array(
		'get_shipping_address_and_arrival.php' => 3,
		'get_express_order.php'                => 3,
		'express_order.php'                    => 1,
	);

	foreach ($files as $file => $count) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);

		pg_assert_false(strpos($source, "(start_date <= CURRENT_DATE())") !== false, $file . ': no window of its own');
		pg_assert_same($count, substr_count($source, 'pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME)'), $file . ': the offered window');
	}
}

function test_shipping_address_step_refuses_an_arrival_date_not_offered()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping_address_and_arrival.php');

	pg_assert_true(
		preg_match('/FROM arrival_dates\s+WHERE id = \?\s*AND " \. pg_arrival_dates_offered_sql\(ECOMMERCE_END_OF_DAY_TIME\)/', $source) === 1,
		'a posted id is read only inside the offered window');
	pg_assert_true(
		strpos($source, "\$liveform->mark_error('arrival_date', lang('The selected arrival date is not available. Please select another one.'));") !== false,
		'an id outside the window is refused');
}

function test_checkout_arrival_choice_touches_only_its_recipients_date_box()
{
	$js = _eo_render_widget_js(7, 'eo_form', true, array(array('id' => 3), array('id' => 4)), '/', array(
		'shipping_drawn' => 0,
		'shipping'       => 0,
		'total'          => 2700,
	));

	pg_assert_false(strpos($js, "form.querySelectorAll('.pg-eo-custom-arrival')") !== false, 'no radio hides every recipient\'s box');
	pg_assert_true(strpos($js, "form.querySelectorAll('.pg-eo-custom-arrival[data-pg-eo-rid=\"' + rid + '\"]')") !== false, 'boxes hidden are the radio recipient\'s');
	pg_assert_true(strpos($js, "form.querySelector('.pg-eo-custom-arrival[data-pg-eo-rid=\"' + rid + '\"][data-pg-eo-arrival-id=\"' + r.value + '\"]')") !== false, 'box shown is the radio recipient\'s');
	pg_assert_true(strpos($js, "form.querySelectorAll('.pg-eo-custom-arrival[data-pg-eo-rid=\"' + rid + '\"] input[type=\"date\"]')") !== false, 'a date change refetches only its recipient');
}

// A custom day before today was refused with "We could not find a shipping
// method …", which sends the visitor looking at the address; the step now
// says the day has passed, as the express checkout does.
function test_shipping_address_step_refuses_a_passed_custom_day_by_name()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping_address_and_arrival.php');
	$at = strpos($source, "pg_arrival_date_passed(\$arrival_date, date('Y-m-d'))");
	pg_assert_true($at !== false, 'the custom day is compared with today');
	pg_assert_true(strpos($source, "lang('Sorry, the requested arrival date has already passed. Please choose a later date.')", (int) $at) !== false, 'with the passed-day words');
	pg_assert_true($at < (int) strpos($source, 'We could not find a shipping method'), 'before the shipping method check');
}

// The designed Express Order checkout listed an arrival date until the end
// of its last day while the purchase (express_order.php) stops offering it
// at ECOMMERCE_END_OF_DAY_TIME: after that hour the visitor could pick it
// and was refused on Purchase. Both lists read the one window now.
function test_express_order_widget_offers_the_same_arrival_window()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_express_order.php');

	pg_assert_same(2, substr_count($source, 'FROM arrival_dates WHERE " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME)'), 'the list and the default choice read the offered window');
	pg_assert_false(strpos($source, "end_date >= '\$today_sql'") !== false, 'no window that ends at midnight');
}

// A shipping cut-off was looked up by the arrival date's day alone: the
// cut-off of a disabled or ended arrival date on the same day (last year's
// copy, a duplicate switched off) took the method off the checkout, and
// with two rows the first one MySQL returned won. Only an arrival date the
// checkout offers counts now; of two offered ones the later cut-off.
function test_arrival_date_cutoff_sql_reads_only_offered_arrival_dates()
{
	$sql = pg_arrival_date_cutoff_sql('2026-12-24', '7', '17:00');

	pg_assert_true(strpos($sql, 'SELECT MAX(shipping_cutoffs.date_and_time)') === 0, 'the latest cut-off of the day');
	pg_assert_true(strpos($sql, "(arrival_dates.arrival_date = '2026-12-24')") !== false, 'the day');
	pg_assert_true(strpos($sql, "(shipping_cutoffs.shipping_method_id = '7')") !== false, 'the method');
	pg_assert_true(strpos($sql, pg_arrival_dates_offered_sql('17:00')) !== false, 'only an offered arrival date');
	pg_assert_same('', pg_arrival_date_cutoff_sql("2026-12-24') OR ('1", '7', '17:00'), 'no query for a value that is not a day');
	pg_assert_same('', pg_arrival_date_cutoff_sql('0000-00-00', '7', '17:00'), 'no query for At once');

	foreach (array('shipping.php', 'get_shipping_method.php') as $file) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);

		pg_assert_false(strpos($source, 'LEFT JOIN arrival_dates ON shipping_cutoffs.arrival_date_id') !== false, $file . ': no lookup by the day alone');
	}
}
