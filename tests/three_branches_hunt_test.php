<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A business with several branches: the map that lists them, and a branch
 * open past midnight that takes bookings across it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');

// The local starts of a day, as "D HH:MM", for a 90 minute service every
// 30 minutes.
function three_branches_test_starts($day, $staff, $busy = array(), $policy = array())
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$starts = pg_booking_slots(array('length_minutes' => 90), $staff, $day, $busy,
		(new DateTime('2027-01-04 09:00:00', $zone))->getTimestamp(), $policy + array('zone' => 'Europe/Istanbul', 'step_minutes' => 30));

	return array_map(function ($start) use ($zone) {
		return (new DateTime('@' . $start))->setTimezone($zone)->format('D H:i');
	}, $starts);
}

function test_booking_past_midnight_runs_into_the_next_day()
{
	// Friday 21:00 to 02:00, typed as until midnight and from midnight on.
	$hours = array('5' => array(array('21:00', '24:00')), '6' => array(array('00:00', '02:00')));

	pg_assert_same(array('Fri 21:00', 'Fri 21:30', 'Fri 22:00', 'Fri 22:30', 'Fri 23:00', 'Fri 23:30'),
		three_branches_test_starts('2027-01-08', array('hours' => $hours)), 'a service that ends after midnight is offered while the next day opens at midnight');
	pg_assert_same(array('Sat 00:00', 'Sat 00:30'),
		three_branches_test_starts('2027-01-09', array('hours' => $hours)), 'the hours after midnight stay the next day\'s own');
}

function test_booking_past_midnight_stops_where_the_next_day_is_closed()
{
	$hours = array('5' => array(array('21:00', '24:00')), '6' => array(array('00:00', '02:00')));
	$until_midnight = array('Fri 21:00', 'Fri 21:30', 'Fri 22:00', 'Fri 22:30');

	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => array('5' => $hours['5'], '6' => array(array('00:30', '02:00'))))), 'a gap at midnight ends the hours');
	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => $hours, 'exceptions' => array('2027-01-09' => array()))), 'a day off');
	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => $hours), array(), array('holidays' => array('2027-01-09'))), 'a holiday');
	pg_assert_same(array('Fri 21:00', 'Fri 21:30', 'Fri 22:00', 'Fri 22:30', 'Fri 23:00'),
		three_branches_test_starts('2027-01-08', array('hours' => $hours, 'exceptions' => array('2027-01-09' => array(array('00:00', '00:30'))))), 'special hours of the next day bound it');

	$zone = new DateTimeZone('Europe/Istanbul');
	$taken = array(array((new DateTime('2027-01-09 00:00:00', $zone))->getTimestamp(), (new DateTime('2027-01-09 01:30:00', $zone))->getTimestamp()));
	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => $hours), $taken), 'a booking after midnight');
}

function test_booking_of_a_whole_day_starts_with_the_day()
{
	$hours = array_fill(1, 7, array(array('00:00', '24:00')));
	$now = (new DateTime('2027-01-04 09:00:00', new DateTimeZone('UTC')))->getTimestamp();
	$starts = pg_booking_slots(array('length_minutes' => 1440), array('hours' => $hours), '2027-01-08', array(), $now, array('zone' => 'UTC', 'step_minutes' => 30));

	pg_assert_same(array('2027-01-08 00:00'), array_map(function ($start) {
		return gmdate('Y-m-d H:i', $start);
	}, $starts), 'open round the clock with a step of 30 minutes, a 24 hour service is offered once a day');
}

// The script's pure functions, run under Node; null when Node is missing,
// what Node printed when the run failed.
function three_branches_test_map_script($expression)
{
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmap');
	file_put_contents($file, 'var m = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js') . '); console.log(JSON.stringify(' . $expression . '));');
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);

	$text = implode("\n", $lines);
	$result = json_decode($text, true);

	return ($result === null) ? $text : $result;
}

function test_place_map_samples_leave_the_published_page()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

	$list = '<ul data-pg-map-list=""><li class="pg-map-card" data-pg-map-sample=""><h3>Old address</h3><ul><li>9 to 5</li></ul></li>' . "\n"
		. '<li title="a > b" data-pg-map-sample><img src="x.png"></li><li>Kept</li></ul>';
	$page = '<body><div data-pg-map="">' . $list . '</div></body>';
	$out = pg_place_list_inject($page, 17, '/pinegrap/assets/js/pg_map.js?v=1', array('on' => false));

	pg_assert_contains('<div data-pg-map=""><ul data-pg-map-list="">' . "\n" . '<li>Kept</li></ul></div>', $out, 'both samples are gone, the rest stays');
	pg_assert_same('<li data-pg-map-sample>open', pg_place_list_drop_samples('<li data-pg-map-sample>open'), 'an element that is not closed is left');
	pg_assert_same('<li data-pg-map-samples>x</li>', pg_place_list_drop_samples('<li data-pg-map-samples>x</li>'), 'another attribute is no mark');
}

function test_place_map_refusal_is_no_empty_list()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js');
	$load = substr($source, strpos($source, 'function load()'));

	pg_assert_true(preg_match('/if \(!answer \|\| !answer\.ok\) \{\s*throw /', $load) === 1, 'a 429 or 403 answer takes the failure path');
	pg_assert_contains("t('The places could not be loaded.')", $load);
}

function test_place_map_near_me_shows_the_nearest_place()
{
	$rows = '[{name: "Far", lat: 38.32, lng: 26.3}, {name: "Near", lat: 38.4, lng: 27.1}, {name: "No point"}]';
	$bounds = three_branches_test_map_script('[m.nearBounds(m.arrange(' . $rows . ', "", {lat: 39.9, lng: 32.8}), {lat: 39.9, lng: 32.8}),'
		. ' m.nearBounds(m.arrange(' . $rows . ', "far", {lat: 39.9, lng: 32.8}), {lat: 39.9, lng: 32.8}),'
		. ' m.nearBounds(m.arrange(' . $rows . ', "no point", {lat: 39.9, lng: 32.8}), {lat: 39.9, lng: 32.8}), m.nearBounds([], {lat: 1, lng: 2})]');

	if ($bounds === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}

	pg_assert_same(array(array(array(39.9, 32.8), array(38.4, 27.1)), array(array(39.9, 32.8), array(38.32, 26.3)), null, null), $bounds, 'the point and the nearest shown place');
}

function test_place_map_phone_links_call_one_number()
{
	$phones = array(
		'+90 555 000 00 00' => array('+905550000000'),
		'+90 (0) 232 555 10 10' => array('+902325551010'),
		'0044 (0)20 7946 0000' => array('00442079460000'),
		'(0232) 555 10 10' => array('02325551010'),
		'0232 555 20 20 / 0532 555 30 30' => array('02325552020', '05325553030'),
		'0232 555 20 20 / 21' => array('02325552020'),
		'0232 555 20 20 dahili 12' => array('02325552020'),
		'Tel: 0232 555 20 20 (ext. 4)' => array('02325552020'),
		'Ask at the desk' => array(),
	);
	$parts = three_branches_test_map_script(json_encode(array_keys($phones), JSON_UNESCAPED_UNICODE) . '.map(function (p) { return m.phoneParts(p); })');

	if ($parts === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}

	pg_assert_true(is_array($parts), 'the script runs under Node');

	foreach (is_array($parts) ? array_keys($phones) : array() as $i => $phone) {
		pg_assert_same($phones[$phone], array_column($parts[$i], 'tel'), $phone);
		pg_assert_same($phone, implode('', array_column($parts[$i], 'text')), 'the field is shown as typed');
	}
}

function test_place_map_hours_keep_their_lines()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js');

	pg_assert_true(preg_match("/place\\.hours\\);[^}]*whiteSpace = 'pre-line'/s", $source) === 1, 'a line per day stays a line');
}
