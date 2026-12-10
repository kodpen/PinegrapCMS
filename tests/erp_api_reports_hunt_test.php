<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP reports through the external API
 * (includes/erp/api_reports.php and the period helper in api_resources.php)
 * that need no database: a period the report cannot cover is refused rather
 * than answered with another period's figures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

/**
 * What a handler answered when it refused: [status, error code, field], or
 * null when it returned without answering.
 *
 * @param callable $call
 * @return array|null
 */
function erp_api_reports_hunt_refusal($call)
{
	api_send_capture(true);

	try {
		$call();
	} catch (ApiAnswerCaptured $answer) {
		api_send_capture(false);

		return array($answer->status, (string) ($answer->body['error']['code'] ?? ''), $answer->body['error']['field'] ?? null);
	}

	api_send_capture(false);

	return null;
}

// The profit, VAT and profitability reports read their period here. A year
// the report does not reach (1970 to 2100) made erp_profit_period() fall back
// to this month, and the call answered 200 with this month's figures.
function test_erp_api_report_period_outside_the_years_is_refused()
{
	$day = function ($date) {
		return strtotime($date . ' 12:00:00');
	};

	pg_assert_same(array(422, 'validation_failed', 'month'), erp_api_reports_hunt_refusal(function () {
		erp_api_report_period(array('month' => '2101-01'));
	}), 'a month after 2100');

	pg_assert_same(array(422, 'validation_failed', 'from'), erp_api_reports_hunt_refusal(function () use ($day) {
		erp_api_report_period(array('from' => $day('1969-12-01'), 'to' => $day('1970-01-31')));
	}), 'a start before 1970');

	pg_assert_same(array(422, 'validation_failed', 'to'), erp_api_reports_hunt_refusal(function () use ($day) {
		erp_api_report_period(array('from' => $day('2100-06-01'), 'to' => $day('2101-01-31')));
	}), 'an end after 2100');

	pg_assert_same(array('from' => '2026-03-01', 'to' => '2026-03-31'), erp_api_report_period(array('month' => '2026-03')), 'a month in range');
	pg_assert_same(array('from' => '2100-01-01', 'to' => '2100-12-31'), erp_api_report_period(array('from' => $day('2100-01-01'), 'to' => $day('2100-12-31'))), 'the last year reached');
}

// The cash flow's period is counted in calendar days, as the screen counts
// it. Seconds over 86400 came up a day short across a daylight saving change,
// so 1101 days passed the 1100-day limit and erp_cashflow_options() then cut
// the start date in silence.
function test_erp_api_cashflow_period_counts_calendar_days()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	$day = function ($date) {
		return strtotime($date . ' 00:00:00');
	};

	$long = erp_api_reports_hunt_refusal(function () use ($day) {
		erp_api_cashflow_period(array('from' => $day('2023-03-26'), 'to' => $day('2026-03-30')), '2026-12-10');
	});
	$full = erp_api_cashflow_period(array('from' => $day('2023-03-27'), 'to' => $day('2026-03-30')), '2026-12-10');
	$month = erp_api_cashflow_period(array('to' => $day('2026-11-20')), '2026-12-10');

	date_default_timezone_set($zone);

	pg_assert_same(array(422, 'validation_failed', 'from'), $long, '1101 days across a clock change are refused');
	pg_assert_same(array('from' => '2023-03-27', 'to' => '2026-03-30'), $full, '1100 days are taken whole');
	pg_assert_same(array('from' => '2026-11-01', 'to' => '2026-11-20'), $month, 'the end date\'s month by default');

	pg_assert_same(array(422, 'validation_failed', 'to'), erp_api_reports_hunt_refusal(function () {
		erp_api_cashflow_period(array('to' => strtotime('2026-12-11 00:00:00')), '2026-12-10');
	}), 'an end after today');
}
