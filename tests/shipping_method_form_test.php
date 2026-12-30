<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping method form shared by the create and the edit
 * screens (includes/forms/shipping_method_form.php): the defaults of a new
 * method, the stored record read back into the form, the amounts, variable
 * base rates and excluded dates a post is saved with, the zone picker, and
 * that both screens use the shared form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

if (!defined('BASE_CURRENCY_SYMBOL')) {
	define('BASE_CURRENCY_SYMBOL', '$');
}

// The site's date order: day/month unless a test file before this one
// defined the month-first order.
function shipping_method_form_test_date_format()
{
	if (!defined('DATE_FORMAT')) {
		define('DATE_FORMAT', 'day_month');
	}

	return DATE_FORMAT;
}

// A date typed in the site's order.
function shipping_method_form_test_date($day, $month, $year)
{
	$order = (shipping_method_form_test_date_format() == 'month_day') ? $month . '/' . $day : $day . '/' . $month;

	return $order . '/' . $year;
}

function test_shipping_method_form_new_values()
{
	list($today, $values, $twelve_hours, $twenty_four_hours) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array((shipping_method_form_test_date_format() == 'month_day') ? date('n/j/Y') : date('j/n/Y'), pg_shipping_method_form_new_values(),
			pg_shipping_method_form_new_values('twelve_hours'), pg_shipping_method_form_new_values('twenty_four_hours'));
	});

	pg_assert_true($values['status'] && $values['street_address'] && $values['po_box'], 'enabled, street address and PO box on');
	pg_assert_false($values['protected'] || $values['realtime_rate'] || $values['variable_base_rate'] || $values['adjust_transit'], 'the other switches off');
	pg_assert_same(null, $values['service'], 'the service picker keeps its default');

	foreach (array('mon', 'tue', 'wed', 'thu', 'fri') as $day) {
		pg_assert_true($values['handle_' . $day] && $values['ship_' . $day], $day . ' handled and shipped');
	}

	pg_assert_false($values['handle_sat'] || $values['handle_sun'] || $values['ship_sat'] || $values['ship_sun'], 'not on the weekend');

	foreach (pg_shipping_method_form_days() as $long) {
		pg_assert_true($values['available_on_' . $long], 'available on ' . $long);
		pg_assert_same('', $values['available_on_' . $long . '_cutoff_time'], $long . ' has no cut-off');
	}

	// Month-first text read day-first was day 10 of month 27, or a swapped
	// date on days 1-12.
	$values = $twelve_hours;
	pg_assert_same($today . ' 12:00 AM', $values['start_time'], 'opens today, in the site\'s date order');
	pg_assert_contains('2099 11:59 PM', $values['end_time'], 'closes at the end of 2099');

	// The 24-hour clock read the fixed '12:00 AM' / '11:59 PM' as well.
	$values = $twenty_four_hours;
	pg_assert_same($today . ' 00:00', $values['start_time'], 'opens at midnight on the 24-hour clock');
	pg_assert_contains('2099 23:59', $values['end_time'], 'closes at 23:59 on the 24-hour clock');
	pg_assert_same(pg_shipping_method_form_date_time_column($values['start_time']), pg_shipping_method_form_date_time_column($twelve_hours['start_time']), 'both clocks save the same start');
	pg_assert_same('2026-01-01 00:00', pg_shipping_method_form_date_time_column(shipping_method_form_test_date(1, 1, 2026) . ' 12:00 AM'), 'the default is read back in the same order');
	pg_assert_same('2099-12-31 23:59', pg_shipping_method_form_date_time_column($values['end_time']), 'the end default is read back');
}

function test_shipping_method_form_date_time_column()
{
	$date = 'shipping_method_form_test_date';
	$swapped = (shipping_method_form_test_date_format() == 'month_day') ? '27/10/2026' : '10/27/2026';

	pg_assert_same('2026-10-27 00:00', pg_shipping_method_form_date_time_column($date(27, 10, 2026) . ' 12:00 AM'), 'midnight');
	pg_assert_same('2026-03-05 17:00', pg_shipping_method_form_date_time_column($date(5, 3, 2026) . ' 5:00 PM'), 'day 5 of March in the site\'s order');
	pg_assert_same('2026-10-27 17:00', pg_shipping_method_form_date_time_column($date(27, 10, 2026) . ' 17:00'), 'a 24-hour time');
	pg_assert_same('2026-10-27 09:05', pg_shipping_method_form_date_time_column(' ' . $date(27, 10, 2026) . '  9:05 AM '), 'white space around and between');
	pg_assert_same('2026-10-27 09:05', pg_shipping_method_form_date_time_column(str_replace('/', '-', $date(27, 10, 2026)) . ' 9:05 AM'), 'dashes as the date validator allows');

	pg_assert_same(null, pg_shipping_method_form_date_time_column($swapped . ' 12:00 AM'), 'the other order: day 10 of month 27 is no date');
	pg_assert_same(null, pg_shipping_method_form_date_time_column($date(30, 2, 2026) . ' 5:00 PM'), 'an impossible day');
	pg_assert_same(null, pg_shipping_method_form_date_time_column($date(27, 10, 2026)), 'no time');
	pg_assert_same(null, pg_shipping_method_form_date_time_column($date(27, 10, 2026) . ' 25:00'), 'no such hour');
	pg_assert_same(null, pg_shipping_method_form_date_time_column($date(27, 10, 2026) . ' 13:00 PM'), 'no such 12-hour time');
	pg_assert_same(null, pg_shipping_method_form_date_time_column('2026-10-27 17:00'), 'an ISO date is not in the site\'s order');
	pg_assert_same(null, pg_shipping_method_form_date_time_column('27/10/26 5:00 PM'), 'a two-digit year');
	pg_assert_same(null, pg_shipping_method_form_date_time_column(''), 'blank');
	pg_assert_same(null, pg_shipping_method_form_date_time_column(null), 'not posted');
	pg_assert_same(null, pg_shipping_method_form_date_time_column(array('27/10/2026 12:00 AM')), 'an array is no date');
}

function test_shipping_method_form_date_time_value()
{
	// The time is on the site's clock (pg_form_output_time()).
	$shown = ((shipping_method_form_test_date_format() == 'month_day') ? '10/27/2026 ' : '27/10/2026 ') . pg_form_output_time('17:00');

	pg_assert_same($shown, pg_shipping_method_form_date_time_value('2026-10-27 17:00:00'), 'a stored time as the form shows it');
	pg_assert_same('', pg_shipping_method_form_date_time_value('0000-00-00 00:00:00'), 'a zero date is shown empty, not as 0/0/0000 12:00 AM');
	pg_assert_same('', pg_shipping_method_form_date_time_value(''), 'blank');
	pg_assert_same('', pg_shipping_method_form_date_time_value(null), 'null');
}

function test_shipping_method_form_errors()
{
	$valid = array(
		'name' => 'Standart',
		'start_time' => shipping_method_form_test_date(27, 10, 2026) . ' 12:00 AM',
		'end_time' => shipping_method_form_test_date(31, 12, 2099) . ' 11:59 PM',
		'base_rate' => '12,50',
		'item_rate' => '',
		'handle_days' => '2',
		'base_transit_days' => '',
		'end_of_day' => '17:00',
		'available_on_monday_cutoff_time' => '5:00 PM',
	);

	pg_assert_same(array(), pg_shipping_method_form_errors($valid), 'both times in the site\'s order');

	$swapped = (shipping_method_form_test_date_format() == 'month_day') ? '27/10/2026' : '10/27/2026';
	$errors = pg_shipping_method_form_errors(array('start_time' => $swapped . ' 12:00 AM'));

	pg_assert_same(array('name', 'start_time', 'end_time'), array_keys($errors), 'the missing name, the swapped start and the missing end are named');
	pg_assert_contains(lang('Start Time'), $errors['start_time'], 'the start message names its field');
	pg_assert_contains(lang('End Time'), $errors['end_time'], 'the end message names its field');
}

// A method offered from the beginning holds no start (the ABC Kargo method
// the Turkish starting site shipped with): its other settings can be saved,
// with the start left blank. A new method, or one that has a start, needs one.
function test_shipping_method_form_open_start_stays_open()
{
	$post = array('name' => 'ABC Kargo', 'start_time' => ' ', 'end_time' => shipping_method_form_test_date(31, 12, 2099) . ' 11:59 PM');

	pg_assert_same(array(), pg_shipping_method_form_errors($post, array('start_time' => '0000-00-00 00:00:00')));
	pg_assert_same(array('start_time'), array_keys(pg_shipping_method_form_errors($post)), 'a new method');
	pg_assert_same(array('start_time'), array_keys(pg_shipping_method_form_errors($post, array('start_time' => '2017-01-01 00:00:00'))), 'a start is not taken away');
	pg_assert_same(array('start_time'), array_keys(pg_shipping_method_form_errors(array('start_time' => 'soon') + $post, array('start_time' => '0000-00-00 00:00:00'))), 'text is no start');
	pg_assert_same(array('end_time'), array_keys(pg_shipping_method_form_errors(array('end_time' => '') + $post, array('start_time' => '0000-00-00 00:00:00'))), 'the end is still needed');
}

// An end before the start is a method no checkout ever offers: refused, as
// the API refuses it. The same minute and a running period pass.
function test_shipping_method_form_end_before_start()
{
	$post = function ($start, $end) {
		return array('name' => 'Express', 'start_time' => $start, 'end_time' => $end);
	};
	$early = shipping_method_form_test_date(1, 3, 2027);
	$late = shipping_method_form_test_date(2, 3, 2027);

	$errors = pg_shipping_method_form_errors($post($late . ' 10:00 AM', $early . ' 11:00 AM'));
	pg_assert_same(array('end_time'), array_keys($errors), 'only the end is named');
	pg_assert_same(lang('The end date must not be before the start date.'), $errors['end_time'] ?? '', 'the reason');
	pg_assert_same(array('end_time'), array_keys(pg_shipping_method_form_errors($post($early . ' 1:00 PM', $early . ' 11:00 AM'))), 'on one day');
	pg_assert_same(array(), pg_shipping_method_form_errors($post($early . ' 10:00 AM', $late . ' 9:00 AM')), 'a running period');
}

// The dates fold says "until" only of a method that is offered now.
function test_shipping_method_form_dates_state()
{
	$start = shipping_method_form_test_date(1, 3, 2027) . ' 10:00 AM';
	$end = shipping_method_form_test_date(2, 3, 2027) . ' 11:00 AM';
	$text = function ($string, $value) {
		return lang(array('string' => $string, 'vars' => $value));
	};

	pg_assert_same($text('Offered from {var:1}', $start), pg_shipping_method_form_dates_state($start, $end, '2027-03-01 09:59:59'), 'not begun');
	pg_assert_same($text('Offered until {var:1}', $end), pg_shipping_method_form_dates_state($start, $end, '2027-03-01 10:00:00'), 'its first second');
	pg_assert_same($text('Offered until {var:1}', $end), pg_shipping_method_form_dates_state($start, $end, '2027-03-02 11:00:00'), 'its last second');
	pg_assert_same($text('Ended on {var:1}', $end), pg_shipping_method_form_dates_state($start, $end, '2027-03-02 11:00:01'), 'over');
	pg_assert_same('', pg_shipping_method_form_dates_state('', '', '2027-03-02 11:00:01'), 'a blank form');
}

function test_shipping_method_form_time_help()
{
	pg_assert_same(lang('h:mm AM/PM'), pg_shipping_method_form_time_help('twelve_hours'), '12-hour site');
	pg_assert_same(lang('HH:mm'), pg_shipping_method_form_time_help('twenty_four_hours'), '24-hour site');
}

// The cards reach the database for the money mask, so their markup is read
// from the source.
function test_shipping_method_form_cards_times()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

	pg_assert_contains('name="start_time" id="start_time" class="form-control\' . $bad(\'start_time\') . \'" autocomplete="off" data-pg-datetime', $source, 'the start time has no maxlength: the value is 19 characters');
	pg_assert_contains('name="end_time" id="end_time" class="form-control\' . $bad(\'end_time\') . \'" autocomplete="off" data-pg-datetime', $source, 'the end time has no maxlength');
	pg_assert_false(strpos($source, '>h:mm AM/PM<') !== false, 'no hour format written into a time field\'s help');
	pg_assert_contains('pg_shipping_method_form_time_help(TIME_FORMAT)', $source, 'the help follows the time format setting');
	pg_assert_same(1, substr_count($source, '<div class="form-text">\' . $time_help . \'</div>'), 'under the end of day');
	pg_assert_contains("lang('On an available day the checkout stops offering this method at this time; empty is all day.') . ' ' . \$time_help", $source, 'the cut-off times say the hour format once');
}

function test_shipping_method_amount_cents()
{
	pg_assert_same(0, pg_shipping_method_amount_cents(''), 'blank');
	pg_assert_same(0, pg_shipping_method_amount_cents('0'), 'zero');
	pg_assert_same(1250, pg_shipping_method_amount_cents('12.50'), 'decimal point');
	pg_assert_same(1, pg_shipping_method_amount_cents('0.005'), 'rounded, not truncated');
	pg_assert_same(0, pg_shipping_method_amount_cents(array('1')), 'an array is no amount');
}

function test_shipping_method_variable_base_rates()
{
	$off = pg_shipping_method_variable_base_rates(array('base_rate_2' => '5', 'base_rate_2_subtotal' => '50'));
	pg_assert_same(0, $off['variable_base_rate'], 'switch off: nothing saved');
	pg_assert_same(0, $off['base_rate_2_subtotal'], 'switch off: pairs are 0');

	$rates = pg_shipping_method_variable_base_rates(array(
		'variable_base_rate' => '1',
		'base_rate_2' => '3',
		'base_rate_2_subtotal' => '100',
		'base_rate_3' => '',
		'base_rate_3_subtotal' => '',
		'base_rate_4' => '5',
		'base_rate_4_subtotal' => '50',
	));

	pg_assert_same(
		array(
			'variable_base_rate' => 1,
			'base_rate_2' => 500,
			'base_rate_2_subtotal' => 5000,
			'base_rate_3' => 300,
			'base_rate_3_subtotal' => 10000,
			'base_rate_4' => 0,
			'base_rate_4_subtotal' => 0,
		),
		$rates,
		'valid pairs ordered by subtotal, from base_rate_2 on');

	$none = pg_shipping_method_variable_base_rates(array('variable_base_rate' => '1', 'base_rate_2' => '3', 'base_rate_2_subtotal' => '0'));
	pg_assert_same(0, $none['variable_base_rate'], 'no pair with a subtotal: off');
}

function test_shipping_method_excluded_dates()
{
	pg_assert_same(array(), pg_shipping_method_excluded_dates(''), 'empty box');
	pg_assert_same(
		array('2026-01-01', '2026-12-25'),
		pg_shipping_method_excluded_dates('2026-12-25, 2026-01-01,2026-12-25,2026-02-30,nonsense'),
		'valid dates only, once each, sorted');
}

function test_shipping_method_excluded_date_errors()
{
	$valid = shipping_method_form_test_date(25, 12, 2026);
	$impossible = shipping_method_form_test_date(31, 2, 2027);

	pg_assert_same(array(), pg_shipping_method_excluded_date_errors(''), 'empty box');
	pg_assert_same(array(), pg_shipping_method_excluded_date_errors(' , ,'), 'blank entries are ignored');
	pg_assert_same(array(), pg_shipping_method_excluded_date_errors($valid . ',2027-06-30'), 'a date in the site order and an ISO date are kept');
	pg_assert_same(array($impossible, 'abc'), pg_shipping_method_excluded_date_errors($valid . ', ' . $impossible . ',abc '), 'an impossible day and text are named, trimmed');
	pg_assert_same(array('2026-12-25'), pg_shipping_method_excluded_dates($valid . ',' . $impossible), 'the same rule as the saved dates');

	$errors = pg_shipping_method_form_errors(array('excluded_transit_dates' => 'abc<b>'));
	pg_assert_true(isset($errors['excluded_transit_dates']), 'an entry that is not a date stops the save');
	pg_assert_contains('abc&lt;b&gt;', $errors['excluded_transit_dates'], 'the entry is named, escaped');

	$errors = pg_shipping_method_form_errors(array('excluded_transit_dates' => $valid));
	pg_assert_false(isset($errors['excluded_transit_dates']), 'valid dates pass');
}

function test_shipping_method_service_choices()
{
	$none = array('usps' => false, 'ups' => false, 'fedex' => false);

	pg_assert_same(array('groups' => array(), 'extra' => ''), pg_shipping_method_service_choices($none, null), 'no carrier, new method: nothing offered');
	pg_assert_same(array('groups' => array(), 'extra' => ''), pg_shipping_method_service_choices($none, ''), 'no carrier, no service stored');

	$choices = pg_shipping_method_service_choices($none, 'usps_ground');
	pg_assert_same('usps_ground', $choices['extra'], 'a stored service of a carrier not set up is kept');

	$choices = pg_shipping_method_service_choices(array('usps' => true, 'ups' => false, 'fedex' => false), 'usps_ground');
	pg_assert_same(array('USPS'), array_keys($choices['groups']), 'only the carriers set up');
	pg_assert_same(array('usps_express', 'usps_priority', 'usps_ground'), $choices['groups']['USPS'], 'its services');
	pg_assert_same('', $choices['extra'], 'an offered service is not repeated');

	$choices = pg_shipping_method_service_choices(array('usps' => true, 'ups' => false, 'fedex' => false), 'fedex_ground');
	pg_assert_same('fedex_ground', $choices['extra'], 'a stored service of another carrier is kept');
}

// get_shipping_service_name() lives in the ecommerce module the runner loads.
function test_shipping_method_service_field()
{
	$none = array('usps' => false, 'ups' => false, 'fedex' => false);

	pg_assert_same('<input type="hidden" name="service" id="service" value="" />', pg_shipping_method_service_field($none, ''), 'no carrier and nothing stored: no empty picker, the blank service posts back');

	$html = pg_shipping_method_service_field($none, 'usps_ground');
	pg_assert_contains('<option value="usps_ground" selected="selected">', $html, 'the stored service is selected on the server');

	$html = pg_shipping_method_service_field(array('usps' => false, 'ups' => true, 'fedex' => false), 'ups_ground');
	pg_assert_contains('<optgroup label="UPS">', $html, 'the carrier group');
	pg_assert_contains('<option value="ups_ground" selected="selected">', $html, 'selected inside its group');
	pg_assert_false(strpos($html, '<script') !== false, 'no script picks the value');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	pg_assert_false(strpos($source, '$("#service").val(') !== false, 'the inline selection script is gone');
}

function test_shipping_method_zone_options()
{
	$zones = array(
		array('id' => '1', 'name' => 'Europe'),
		array('id' => '2', 'name' => 'Turkey & <Cyprus>'),
		array('id' => '3', 'name' => 'World'),
	);

	pg_assert_same(
		'<option value="1">Europe</option><option value="2">Turkey &amp; &lt;Cyprus&gt;</option><option value="3">World</option>',
		pg_shipping_method_zone_options($zones, array()),
		'a new method: every zone, none selected');

	pg_assert_same(
		'<option selected="selected" value="3">World</option><option value="1">Europe</option><option value="2">Turkey &amp; &lt;Cyprus&gt;</option>',
		pg_shipping_method_zone_options($zones, array(3)),
		'allowed zones first and selected');
}

// The columns and values the screens wrote before the form was shared.
function test_shipping_method_form_columns()
{
	$times = array(
		'start_time' => shipping_method_form_test_date(27, 10, 2026) . ' 12:00 AM',
		'end_time' => shipping_method_form_test_date(31, 12, 2099) . ' 11:59 PM',
	);

	$columns = pg_shipping_method_form_columns($times + array(
		'name' => 'Courier',
		'service' => 'fedex_ground',
		'realtime_rate' => '1',
		'status' => '1',
		'base_rate' => '9.99',
		'item_rate' => '1',
		'item_rate_first_item_excluded' => '1',
		'handle_mon' => '1',
		'available_on_sunday' => '1',
		'protected' => array('1'),
	));

	pg_assert_same(
		array('name', 'description', 'code', 'carrier_title', 'carrier_vkn', 'status', 'start_time', 'end_time', 'service', 'realtime_rate',
			'base_rate', 'variable_base_rate', 'base_rate_2', 'base_rate_2_subtotal', 'base_rate_3', 'base_rate_3_subtotal', 'base_rate_4', 'base_rate_4_subtotal',
			'primary_weight_rate', 'primary_weight_rate_first_item_excluded', 'secondary_weight_rate', 'secondary_weight_rate_first_item_excluded', 'item_rate', 'item_rate_first_item_excluded',
			'base_transit_days', 'adjust_transit', 'street_address', 'po_box', 'handle_days',
			'handle_mon', 'handle_tue', 'handle_wed', 'handle_thu', 'handle_fri', 'handle_sat', 'handle_sun',
			'ship_mon', 'ship_tue', 'ship_wed', 'ship_thu', 'ship_fri', 'ship_sat', 'ship_sun',
			'end_of_day', 'transit_on_sunday', 'transit_on_saturday',
			'available_on_monday', 'available_on_monday_cutoff_time', 'available_on_tuesday', 'available_on_tuesday_cutoff_time',
			'available_on_wednesday', 'available_on_wednesday_cutoff_time', 'available_on_thursday', 'available_on_thursday_cutoff_time',
			'available_on_friday', 'available_on_friday_cutoff_time', 'available_on_saturday', 'available_on_saturday_cutoff_time',
			'available_on_sunday', 'available_on_sunday_cutoff_time', 'protected', 'label_driver', 'label_service'),
		array_keys($columns),
		'every column the screens save');

	pg_assert_same('enabled', $columns['status'], 'ticked status');
	pg_assert_same('0', $columns['realtime_rate'], 'FedEx has no real-time rate');
	pg_assert_same('999', $columns['base_rate'], 'base rate in minor units');
	pg_assert_same('100', $columns['item_rate'], 'item rate in minor units');
	pg_assert_same('0', $columns['primary_weight_rate'], 'blank rate is 0');
	pg_assert_same('1', $columns['item_rate_first_item_excluded'], 'ticked box');
	pg_assert_same('', $columns['handle_tue'], 'unticked box is not posted');
	pg_assert_same('', $columns['protected'], 'an array is not saved as "Array"');
	pg_assert_same('', $columns['end_of_day'], 'blank time');
	pg_assert_same('2026-10-27 00:00', $columns['start_time'], 'the start time in storage format');
	pg_assert_same('2099-12-31 23:59', $columns['end_time'], 'the end time in storage format');

	foreach ($columns as $column => $value) {
		pg_assert_true(is_string($value), $column . ' is bound as a string, as before');
	}

	$disabled = pg_shipping_method_form_columns($times + array('name' => 'Courier', 'service' => 'ups_ground', 'realtime_rate' => '1'));
	pg_assert_same('disabled', $disabled['status'], 'unticked status');
	pg_assert_same('1', $disabled['realtime_rate'], 'a service with real-time rates keeps the box');
}

// A post whose start or end time is not a date and time in the site's order
// ends on the error screen before any column is read: a strict SQL mode
// refused the value as a failed query, a lenient one stored 0000-00-00 or,
// with the day and month swapped, a date in the future.
function test_shipping_method_form_columns_refuse_invalid_time()
{
	$swapped = (shipping_method_form_test_date_format() == 'month_day') ? '27/10/2026' : '10/27/2026';
	$throws = pg_error_throws();
	pg_error_throws(true);
	$message = '';

	try {
		pg_shipping_method_form_columns(array(
			'name' => 'Courier',
			'start_time' => $swapped . ' 12:00 AM',
			'end_time' => shipping_method_form_test_date(31, 12, 2099) . ' 11:59 PM',
		));
	} catch (RuntimeException $exception) {
		$message = $exception->getMessage();
	} finally {
		pg_error_throws($throws);
	}

	pg_assert_contains(lang('Start Time'), $message, 'the error screen names the start time');
	pg_assert_false(strpos($message, lang('End Time')) !== false, 'and not the valid end time');
}

function test_shipping_method_screens_use_shared_form()
{
	foreach (array('add_shipping_method.php', 'edit_shipping_method.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('includes/forms/shipping_method_form.php', $source, $file . ' loads the form');
		pg_assert_contains('pg_shipping_method_form_cards(', $source, $file . ' prints the shared cards');
		pg_assert_contains('pg_shipping_method_form_columns($_POST', $source, $file . ' saves the shared columns');
		pg_assert_contains('pg_shipping_method_save(', $source, $file . ' writes through the shared shipping method function');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_contains('get_token_field()', $source, $file . ' prints the token');
	}
}

function test_shipping_method_form_errors_numbers_and_times()
{
	$post = array(
		'name' => 'Standart',
		'start_time' => shipping_method_form_test_date(27, 10, 2026) . ' 12:00 AM',
		'end_time' => shipping_method_form_test_date(31, 12, 2099) . ' 11:59 PM',
		'item_rate' => '-5,00',
		'base_rate' => 'abc',
		'handle_days' => '2.5',
		'base_transit_days' => '-3',
		'end_of_day' => '25:99',
		'available_on_tuesday_cutoff_time' => 'xx',
		'available_on_friday_cutoff_time' => '',
	);
	$errors = pg_shipping_method_form_errors($post);

	pg_assert_same(array('base_rate', 'item_rate', 'handle_days', 'base_transit_days', 'end_of_day', 'available_on_tuesday_cutoff_time'), array_keys($errors), 'each wrong box is named, a blank cut-off is not');
	pg_assert_contains(lang('Item Rate'), $errors['item_rate'], 'the fee message names its field');
	pg_assert_contains(lang('Tuesday'), $errors['available_on_tuesday_cutoff_time'], 'the cut-off message names its day');

	pg_assert_same(array('name' => $errors['name'] ?? null), array('name' => null), 'a name is there');
	pg_assert_true(isset(pg_shipping_method_form_errors(array('name' => '   ') + $post)['name']), 'a blank name is refused');

	pg_assert_true(pg_shipping_method_form_days_valid('65535', 65535), 'the column\'s largest value');
	pg_assert_false(pg_shipping_method_form_days_valid('65536', 65535), 'above it');
	pg_assert_false(pg_shipping_method_form_days_valid(array('1'), 65535), 'a list');
	pg_assert_true(pg_shipping_method_form_amount_valid('1.234,56'), 'group and decimal separators');
	pg_assert_false(pg_shipping_method_form_amount_valid(array('1')), 'a list is no amount');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	pg_assert_same(2, substr_count($source, 'data-inputmask-alias="integer" data-inputmask-allowMinus="false"'), 'the day boxes take whole numbers only');
	pg_assert_false(strpos($source, 'data-inputmask-alias="decimal"') !== false, 'no decimal mask left on a day box');
}

function test_shipping_method_no_zone_notice()
{
	pg_assert_same(pg_shipping_method_no_zone_text(), pg_shipping_method_no_zone_notice(array()), 'no zone posted: the save warns');
	pg_assert_same(pg_shipping_method_no_zone_text(), pg_shipping_method_no_zone_notice(array('', '0')), 'blank and zero ids are no zone');
	pg_assert_same(pg_shipping_method_no_zone_text(), pg_shipping_method_no_zone_notice('x'), 'a value that is no list is no zone');
	pg_assert_same('', pg_shipping_method_no_zone_notice(array('3')), 'a zone: nothing to say');

	foreach (array('add_shipping_method.php', 'edit_shipping_method.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_contains("(new liveform('view_shipping_methods'))->add_warning(", $source, $screen . ' leaves the warning for the list');
		pg_assert_true(strpos($source, 'pg_shipping_method_save(') < strpos($source, 'pg_shipping_method_no_zone_notice('), $screen . ' warns after the save, never instead of it');
	}

	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_shipping_methods.php');
	pg_assert_contains('$liveform->get_warnings()', $list, 'the list prints the warning');
	pg_assert_contains('$liveform->remove_form();', $list, 'and clears it once drawn');
}

function test_shipping_method_zone_warning()
{
	$zones = array(array('id' => 2, 'name' => 'Europe'), array('id' => 5, 'name' => 'Asia'));

	$none = pg_shipping_method_zone_warning(pg_shipping_method_zone_options($zones, array()));
	pg_assert_contains('id="allowed_zones_warning"', $none, 'the line the picker toggles');
	pg_assert_contains(h(pg_shipping_method_no_zone_text()), $none, 'says the method reaches no address');
	pg_assert_false(strpos($none, 'd-none') !== false, 'shown while no zone is chosen');
	pg_assert_false(strpos($none, 'add_zone.php') !== false, 'no Create a zone while the site has zones');

	$chosen = pg_shipping_method_zone_warning(pg_shipping_method_zone_options($zones, array(5)));
	pg_assert_contains('d-none', $chosen, 'hidden while a zone is chosen');

	$empty = pg_shipping_method_zone_warning(pg_shipping_method_zone_options(array(), array()));
	pg_assert_contains('<a href="add_zone.php">' . h(lang('Create a zone')) . '</a>', $empty, 'a site with no zone is led to Create Zone');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	pg_assert_contains('pg_shipping_method_zone_warning($zone_options)', $source, 'the line stands under the picker');
	pg_assert_contains("jQuery(document).on(\\'change\\', \\'#allowed_zones\\'", $source, 'and follows its change');
}

function test_shipping_method_fee_help()
{
	$help = pg_shipping_method_fee_help();

	pg_assert_same(array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate', 'first_item', 'sum', 'protected'), array_keys($help), 'a line for each fee field, the first-item switch, the sum and Protected');

	foreach ($help as $key => $text) {
		pg_assert_true(trim($text) !== '', $key . ' has a line');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	pg_assert_contains("lang('Skip the first item')", $source, 'the first-item switches read Skip the first item');
	pg_assert_false(strpos($source, 'apply to first item') !== false, 'the old wording is gone');

	foreach (array('base_rate', 'protected') as $field) {
		pg_assert_contains("h(\$fee_help['" . $field . "'])", $source, $field . ' gets its help line');
	}

	pg_assert_contains('h($fee_help[$rate])', $source, 'each weight and item rate gets its help line');
	pg_assert_contains("h(\$fee_help['first_item'])", $source, 'each Skip the first item switch gets its help line');
	pg_assert_contains("h(\$fee_help['sum'])", $source, 'the card ends with the whole sum');

	// The help says what the sum does: if the sum changes, the words do too.
	$shipping = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shipping.php');
	pg_assert_contains("(\$order_item['primary_weight_points'] * \$shipping_method_primary_weight_rate * \$shipping_method_primary_weight_rate_quantity)", $shipping, 'primary rate × points × quantity');
	pg_assert_contains("(\$shipping_method_item_rate * \$shipping_method_item_rate_quantity)", $shipping, 'item rate × quantity');
	pg_assert_contains("AND (products.free_shipping = '0')", $shipping, 'only items without free shipping');
	pg_assert_contains('$shipping_method_primary_weight_rate_quantity--;', $shipping, 'the first item is one unit less');
	// The first of the delivery address's lines without free shipping, in
	// cart order: the loop runs over that list only.
	pg_assert_contains('if ($key == 0) {', $shipping, 'the first line of the list');
	pg_assert_contains("WHERE\n            (order_items.ship_to_id = '\" . escape(\$ship_to_id) . \"')", $shipping, 'one delivery address\'s lines');
	pg_assert_contains('without free shipping', $help['first_item'], 'a free-shipping line is not the first item');
	pg_assert_contains('delivery address', $help['first_item'], 'one unit for each delivery address');
	pg_assert_contains('$shipping_cost += $zone_base_rate;', $shipping, 'the zone\'s rates on top');

	$filter = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains("((USER_ROLE == 3) and empty(\$_SESSION['software']['logged_in_as_different_user']))", $filter, 'a protected method is hidden from role 3 unless logged in as another user');
}

function test_shipping_method_delete_is_not_held_by_the_form_checks()
{
	// The name is required: an emptied name must not stop Delete in the
	// browser, as on Edit Zone.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_shipping_method.php');
	pg_assert_contains('name="submit_delete" value="Delete" class="btn my-1 btn-solid theme-danger" formnovalidate', $source);
}

function test_shipping_method_variable_base_rate_blank_rate_is_zero()
{
	// "Free over 500": a band with a subtotal and an empty rate box charges
	// nothing above the subtotal, as an empty Base Rate box is 0.
	$rates = pg_shipping_method_variable_base_rates(array(
		'variable_base_rate' => '1',
		'base_rate_2' => '',
		'base_rate_2_subtotal' => '500',
	));

	pg_assert_same(1, $rates['variable_base_rate'], 'the band is kept');
	pg_assert_same(0, $rates['base_rate_2'], 'its empty rate is 0');
	pg_assert_same(50000, $rates['base_rate_2_subtotal'], 'from its subtotal');
}

function test_shipping_method_form_errors_amount_limits()
{
	$post = array(
		'name' => 'Standart',
		'start_time' => shipping_method_form_test_date(27, 10, 2026) . ' 12:00 AM',
		'end_time' => shipping_method_form_test_date(31, 12, 2099) . ' 11:59 PM',
		'base_rate' => '42949672,95',
		'item_rate' => '999999999999',
	);
	$errors = pg_shipping_method_form_errors($post);

	pg_assert_same(array('item_rate'), array_keys($errors), 'the column\'s largest amount passes, one above it is named');
	pg_assert_contains(lang('Item Rate'), $errors['item_rate'], 'the message names its field');

	// The band boxes are checked while the switch is on: an amount typed
	// there was dropped without a word, or clamped by the column.
	$bands = array(
		'variable_base_rate' => '1',
		'base_rate_2' => 'abc',
		'base_rate_2_subtotal' => '100',
		'base_rate_3' => '5',
		'base_rate_3_subtotal' => '999999999999',
		'base_rate_4' => '',
		'base_rate_4_subtotal' => '',
	);
	$errors = pg_shipping_method_form_errors($bands + array('item_rate' => '') + $post);

	pg_assert_same(array('base_rate_2', 'base_rate_3_subtotal'), array_keys($errors), 'the unreadable rate and the too large subtotal are named, the empty band is not');

	$errors = pg_shipping_method_form_errors(array('variable_base_rate' => '') + $bands + array('item_rate' => '') + $post);
	pg_assert_same(array(), $errors, 'switch off: the bands are not saved, so not checked');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	pg_assert_same(0, substr_count($source, 'data-inputmask-max='), 'no amount box drops the digits of one too large: the save refuses it in words');
	pg_assert_same(0, substr_count($source, 'maxlength="12"'), 'nor one of ten million and more, whose group separators count too');
	pg_assert_same(array('item_rate'), array_keys(pg_shipping_method_form_errors(array('item_rate' => '184467440737095516160') + $post)), 'an amount no integer holds is too large, not 0');
}

// A refused save draws the form again with what was typed.
function test_shipping_method_form_post_values()
{
	$link = array('label_driver' => 'geliver', 'label_service' => 'X1');
	$values = pg_shipping_method_form_post_values(array(
		'name' => 'Courier',
		'base_rate' => '50.000.000,00',
		'variable_base_rate' => '1',
		'base_rate_2_subtotal' => '100',
		'code' => array('x'),
		'service' => 'ups_ground',
		'available_on_monday' => '1',
		'available_on_monday_cutoff_time' => '25:99',
		'other' => 'x',
	), pg_shipping_method_form_new_values('twenty_four_hours'), $link);

	pg_assert_same('50.000.000,00', $values['base_rate'], 'the amount as typed');
	pg_assert_same('100', $values['base_rate_2_subtotal'], 'a band');
	pg_assert_same('25:99', $values['available_on_monday_cutoff_time'], 'a time that is none');
	pg_assert_same('ups_ground', $values['service'], 'the picked service');
	pg_assert_same('', $values['code'], 'a list is no text');
	pg_assert_same(true, $values['variable_base_rate'], 'a ticked switch');
	pg_assert_same(true, $values['available_on_monday'], 'a ticked day');
	pg_assert_same(false, $values['available_on_tuesday'], 'an unticked day is not posted');
	pg_assert_same(false, $values['status'], 'nor is an unticked switch');
	pg_assert_same($link, array_intersect_key($values, $link), 'the label link');
	pg_assert_false(isset($values['other']), 'only what the form shows');
}

// Every field a save can be refused for prints its message; the messages
// used to be a page of their own.
function test_shipping_method_form_messages_under_their_fields()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');

	foreach (array("'name'", "'start_time'", "'end_time'", "'base_rate'", '$rate', '\'base_rate_\' . $number', '\'base_rate_\' . $number . \'_subtotal\'', "'handle_days'", "'base_transit_days'", "'end_of_day'", '$field . \'_cutoff_time\'', "'stock_location_id'", "'excluded_transit_dates'") as $field) {
		pg_assert_contains('$message(' . $field . ')', $source, $field . ' has its message');
		pg_assert_contains('$bad(' . $field . ')', $source, $field . ' is marked');
	}

	foreach (array('add_shipping_method.php', 'edit_shipping_method.php') as $file) {
		$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('$errors = pg_shipping_method_form_errors($_POST', $screen, $file . ' checks before it draws');
		pg_assert_contains('if (!$_POST || $errors) {', $screen, $file . ' draws the form again');
		pg_assert_contains('pg_settings_calendar_line($user), $errors)', $screen, $file . ' passes the messages');
	}
}

// The panel widens the narrow columns of a .row beside an open Assistant
// column; a column outside a row stayed a sliver.
function test_shipping_method_form_columns_stand_in_rows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
	$open = array();
	$outside = array();
	$seen = 0;

	preg_match_all('/<div\b[^>]*>|<\/div>/', $source, $tags);

	foreach ($tags[0] as $tag) {
		if ($tag === '</div>') {
			array_pop($open);
			continue;
		}

		$class = preg_match('/class="([^"]*)"/', $tag, $match) ? ' ' . $match[1] . ' ' : ' ';

		if (preg_match('/ (?:sm|md|lg|xl|2xl):col-\d/', $class)) {
			$seen++;

			if (strpos((string) end($open), ' col-') !== false) {
				$outside[] = trim($class);
			}
		}

		$open[] = $class;
	}

	pg_assert_true($seen > 5, 'the form\'s columns are read');
	pg_assert_same(array(), $outside, 'no column stands straight in another');
}
