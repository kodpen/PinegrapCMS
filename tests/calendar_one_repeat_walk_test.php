<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every reader of a repeating calendar event works its dates out
 * with one walk, pg_calendar_event_recurrence_dates(). The calendar and the
 * room check used to carry their own copy of the walk; that copy is kept here
 * as the measure, and both must give the same dates over a range of rules.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

/**
 * The walk get_calendar() and check_calendar_event_location_availability()
 * carried, ending as get_calendar() ended it: after the first date on or
 * after $stop_date.
 */
function calendar_one_repeat_walk_test_copied_walk($event_start_date, $recurrence_number, $recurrence_type, $days, $recurrence_month_type, $stop_date)
{
	$dates = array();
	list($event_start_year, $event_start_month, $event_start_day) = explode('-', $event_start_date);
	$week = '';

	if (($recurrence_type == 'month') && ($recurrence_month_type == 'day_of_the_week')) {
		$day_of_the_week = date('l', strtotime($event_start_date));
		$first_day_of_the_month_timestamp = strtotime($event_start_year . '-' . $event_start_month . '-01');

		for ($week_index = 0; $week_index <= 3; $week_index++) {
			if ($event_start_date == date('Y-m-d', strtotime('+' . $week_index . ' week ' . $day_of_the_week, $first_day_of_the_month_timestamp))) {
				$week = $week_index + 1;
				break;
			}
		}

		if ($week == '') {
			$week = 'last';
		}
	}

	for ($i = 0; $i <= $recurrence_number; $i++) {
		if ($i > 0) {
			switch ($recurrence_type) {
				case 'day':
					$count = 0;

					while (true) {
						$new_time = strtotime('+1 day', strtotime($event_start_date));
						$event_start_date = date('Y-m-d', $new_time);

						if ($days[strtolower(date('D', $new_time))] == 1) {
							break;
						}

						$count++;

						if ($count == 7) {
							break 3;
						}
					}
					break;

				case 'week':
					$event_start_date = date('Y-m-d', mktime(0, 0, 0, $event_start_month, $event_start_day + (7 * $i), $event_start_year));
					break;

				case 'month':
					if ($recurrence_month_type == 'day_of_the_month') {
						$new_time = mktime(0, 0, 0, $event_start_month + $i, 1, $event_start_year);
						$new_day = $event_start_day;

						if (checkdate(date('m', $new_time), $new_day, date('Y', $new_time)) == false) {
							$new_day = date('t', $new_time);
						}

						$event_start_date = date('Y', $new_time) . '-' . date('m', $new_time) . '-' . $new_day;
					} else {
						$first_day_of_the_month_timestamp = mktime(0, 0, 0, $event_start_month + $i, 1, $event_start_year);

						if ($week != 'last') {
							$new_time = strtotime('+' . ($week - 1) . ' week ' . $day_of_the_week, $first_day_of_the_month_timestamp);
						} else {
							$new_time = strtotime(date('Y-m-t', $first_day_of_the_month_timestamp));

							if (date('l', $new_time) != $day_of_the_week) {
								$new_time = strtotime('last ' . $day_of_the_week, $new_time);
							}
						}

						$event_start_date = date('Y-m-d', $new_time);
					}
					break;

				case 'year':
					$new_year = $event_start_year + $i;
					$new_day = $event_start_day;

					if (checkdate($event_start_month, $new_day, $new_year) == false) {
						$new_day = date('t', mktime(0, 0, 0, $event_start_month, 1, $new_year));
					}

					$event_start_date = $new_year . '-' . $event_start_month . '-' . $new_day;
					break;
			}
		}

		if ($event_start_date <= $stop_date) {
			$dates[$i] = $event_start_date;
		}

		if ($event_start_date >= $stop_date) {
			break;
		}
	}

	return $dates;
}

/** The chosen weekdays as the event form stores them. */
function calendar_one_repeat_walk_test_days(array $chosen)
{
	$days = array();

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$days[$day] = in_array($day, $chosen, true) ? '1' : '0';
	}

	return $days;
}

function test_calendar_one_repeat_walk_gives_the_copied_walks_dates()
{
	$every_day = array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat');
	$rules = array(
		'every day'            => array('day', $every_day, 'day_of_the_month', '60'),
		'chosen days'          => array('day', array('mon', 'thu'), 'day_of_the_month', '40'),
		'one day'              => array('day', array('sun'), 'day_of_the_month', '20'),
		'no day'               => array('day', array(), 'day_of_the_month', '5'),
		'week'                 => array('week', array(), 'day_of_the_month', '60'),
		'month by its day'     => array('month', array(), 'day_of_the_month', '30'),
		'month by its weekday' => array('month', array(), 'day_of_the_week', '30'),
		'year'                 => array('year', array(), 'day_of_the_month', '9'),
		'no repeat'            => array('week', array(), 'day_of_the_month', '0'),
	);
	// A leap day, the 29th to the 31st, a first and a fifth weekday, the
	// year's end, the days before the clocks change.
	$starts = array('2024-02-29', '2026-01-29', '2026-01-30', '2026-01-31', '2026-10-01', '2026-11-30', '2026-12-31', '2026-03-28', '2026-10-24', '2018-11-03');
	// The clocks change at night, at midnight, and not at all.
	$zones = array('Europe/Berlin', 'America/Sao_Paulo', 'Europe/Istanbul', 'UTC');
	$zone = date_default_timezone_get();

	try {
		foreach ($zones as $test_zone) {
			date_default_timezone_set($test_zone);

			foreach ($rules as $name => $rule) {
				foreach ($starts as $start) {
					foreach (array('9999-99-99', '2026-12-31', '2026-01-15', '2010-01-01') as $stop) {
						$days = calendar_one_repeat_walk_test_days($rule[1]);

						pg_assert_same(
							calendar_one_repeat_walk_test_copied_walk($start, $rule[3], $rule[0], $days, $rule[2], $stop),
							pg_calendar_event_recurrence_dates($start, $rule[3], $rule[0], $days, $rule[2], $stop),
							$name . ' from ' . $start . ' to ' . $stop . ' in ' . $test_zone);
					}
				}
			}
		}
	} finally {
		date_default_timezone_set($zone);
	}
}
