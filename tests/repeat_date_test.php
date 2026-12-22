<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one date rule of repeating records
 * (includes/fn/repeat_date.php): task series, personal plans and the ERP's
 * repeating expenses get the dates their own rules gave before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php');

// The rule task series had of their own.
function repeat_date_old_series($rule, $k)
{
	$anchor = (string) $rule['anchor_date'];
	$step = max(1, (int) $rule['interval_count']) * max(0, (int) $k);
	list($year, $month, $day) = array_map('intval', explode('-', $anchor));

	switch ((string) $rule['frequency']) {
		case 'daily':
			return date('Y-m-d', strtotime($anchor . ' 12:00:00 +' . $step . ' days'));

		case 'weekly':
			return date('Y-m-d', strtotime($anchor . ' 12:00:00 +' . ($step * 7) . ' days'));

		case 'yearly':
			$year += $step;
			break;

		default:
			$months = ($month - 1) + $step;
			$year += intdiv($months, 12);
			$month = ($months % 12) + 1;
	}

	$last = (int) date('t', mktime(12, 0, 0, $month, 1, $year));

	return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last));
}

// The rule personal plans had of their own.
function repeat_date_old_plan($first, $frequency, $interval, $k)
{
	list($y, $m, $d) = array_map('intval', explode('-', $first));
	$step = max(1, (int) $interval) * max(0, (int) $k);

	if (($frequency === 'daily') || ($frequency === 'weekly')) {
		return gmdate('Y-m-d', gmmktime(0, 0, 0, $m, $d, $y) + $step * (($frequency === 'weekly') ? 7 : 1) * 86400);
	}

	if ($frequency === 'monthly') {
		$months = ($y * 12 + ($m - 1)) + $step;
		$y = intdiv($months, 12);
		$m = ($months % 12) + 1;
	} else {
		$y += $step;
	}

	$last = (int) gmdate('t', gmmktime(0, 0, 0, $m, 1, $y));

	return sprintf('%04d-%02d-%02d', $y, $m, min($d, $last));
}

// The rule the ERP's repeating expenses had of their own.
function repeat_date_old_expense($date, $months, $day)
{
	$year = (int) substr((string) $date, 0, 4);
	$month = (int) substr((string) $date, 5, 2) + max(1, (int) $months);

	while ($month > 12) {
		$month -= 12;
		$year++;
	}

	$last = (int) date('t', mktime(0, 0, 0, $month, 1, $year));

	return sprintf('%04d-%02d-%02d', $year, $month, min(max(1, (int) $day), $last));
}

// Month ends, both sides of a leap day, the turn of the year and the days
// the clocks change on.
function repeat_date_anchors()
{
	return array(
		'2023-02-28', '2023-12-31', '2024-01-01', '2024-01-29', '2024-01-30', '2024-01-31', '2024-02-28', '2024-02-29',
		'2024-03-01', '2024-03-31', '2024-04-30', '2024-10-27', '2024-11-03', '2024-11-30', '2024-12-31', '2025-01-15',
		'2025-02-28', '2025-03-09', '2025-03-30', '2025-08-31', '2026-05-31', '2027-01-29', '2028-02-29', '2099-12-31',
	);
}

// Runs a check in zones east and west of UTC, with and without clock changes.
function repeat_date_in_zones($check)
{
	$zone = date_default_timezone_get();

	try {
		foreach (array('UTC', 'Europe/Istanbul', 'Europe/Berlin', 'America/New_York', 'Pacific/Auckland') as $name) {
			date_default_timezone_set($name);
			$check($name);
		}
	} finally {
		date_default_timezone_set($zone);
	}
}

function test_repeat_date_task_series_and_plans_keep_their_dates()
{
	repeat_date_in_zones(function ($zone) {
		$wrong = array();

		foreach (repeat_date_anchors() as $anchor) {
			// '' stands for a frequency neither knows: a series steps by
			// months then, a plan by years.
			foreach (array('daily', 'weekly', 'monthly', 'yearly', '') as $frequency) {
				foreach (array(0, 1, 2, 3, 5, 12, 13, 99) as $interval) {
					foreach (array(-1, 0, 1, 2, 3, 4, 7, 11, 12, 13, 25, 48, 60) as $k) {
						$rule = array('frequency' => $frequency, 'interval_count' => $interval, 'anchor_date' => $anchor);
						$name = $anchor . ' ' . $frequency . ' x' . $interval . ' k' . $k;

						if (ws_recurrence_nth($rule, $k) !== repeat_date_old_series($rule, $k)) {
							$wrong[] = 'series ' . $name;
						}

						if (ws_personal_plan_repeat_day($anchor, $frequency, $interval, $k) !== repeat_date_old_plan($anchor, $frequency, $interval, $k)) {
							$wrong[] = 'plan ' . $name;
						}
					}
				}
			}
		}

		pg_assert_same(array(), array_slice($wrong, 0, 5), 'the same dates in ' . $zone);
	});
}

function test_repeat_date_expenses_keep_their_dates()
{
	repeat_date_in_zones(function ($zone) {
		$wrong = array();

		foreach (array_merge(repeat_date_anchors(), array('0000-00-00')) as $date) {
			foreach (array(0, 1, 2, 3, 6, 11, 12, 13, 24, 25) as $months) {
				foreach (array(0, 1, 15, 28, 29, 30, 31) as $day) {
					// Each date is stepped from the one before, as a run does.
					$new = $date;
					$old = $date;

					for ($round = 0; $round < 14; $round++) {
						$new = erp_expense_recurring_step($new, $months, $day);
						$old = repeat_date_old_expense($old, $months, $day);

						if ($new !== $old) {
							$wrong[] = $date . ' +' . $months . ' day ' . $day . ' round ' . $round;
							break;
						}
					}
				}
			}
		}

		pg_assert_same(array(), array_slice($wrong, 0, 5), 'the same dates in ' . $zone);
	});
}

function test_repeat_date_rule()
{
	pg_assert_same('2026-01-31', pg_repeat_date('2026-01-31', 'monthly', 1, 0), 'the first date is itself');
	pg_assert_same('2026-02-28', pg_repeat_date('2026-01-31', 'monthly', 1, 1), 'a short month takes its last day');
	pg_assert_same('2026-03-31', pg_repeat_date('2026-01-31', 'monthly', 1, 2), 'the next month is back on the 31st');
	pg_assert_same('2028-02-29', pg_repeat_date('2024-02-29', 'yearly', 1, 4), 'a leap day in a leap year');
	pg_assert_same('2027-02-28', pg_repeat_date('2024-02-29', 'yearly', 1, 3), 'a leap day in a common year');
	pg_assert_same('2024-03-07', pg_repeat_date('2024-02-22', 'weekly', 1, 2), 'weeks across a leap day');
	pg_assert_same('2027-01-01', pg_repeat_date('2026-12-30', 'daily', 2, 1), 'days across the new year');
	pg_assert_same('2026-03-31', pg_repeat_date('2026-02-28', 'monthly', 1, 1, 31), 'the day kept, not the day of the date');
}
