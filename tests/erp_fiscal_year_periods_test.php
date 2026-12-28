<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the periods that follow the firm's fiscal year: the year choice
 * of the reports and of the expenses list, the quick ranges of Cash flow, the
 * default start of the reconciliation letter and of the late payment fee, the
 * name of a whole year and the assistants' year words. Each with a year that
 * starts on 1 January and one that starts on another day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/cashflow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

// Runs $check with the firm's year starting on $start, then puts it back.
function erp_fiscal_year_periods_test_with($start, $check)
{
	$before = erp_fiscal_year_start();
	erp_fiscal_year_start($start);

	try {
		$check();
	} finally {
		erp_fiscal_year_start($before);
	}
}

// from, to and range of a period.
function erp_fiscal_year_periods_test_days($period)
{
	return array($period['from'], $period['to'], $period['range']);
}

function test_erp_fiscal_year_periods_january_is_unchanged()
{
	$today = '2026-11-02';

	pg_assert_same(array('2026-01-01', '2026-12-31', 'year'), erp_fiscal_year_periods_test_days(erp_profit_period(array('range' => 'year', 'year' => '2026'), $today, 101)));
	pg_assert_same(array('2026-01-01', '2026-12-31', 'year'), erp_fiscal_year_periods_test_days(erp_profit_period(array('range' => 'year'), $today, 101)), 'no year named is this year');
	pg_assert_same(
		array(2026 => true, 2025 => false, 2024 => false, 2023 => false, 2022 => false, 2021 => false),
		erp_profit_period_choices(erp_profit_period(array('range' => 'year'), $today, 101), $today, 101)['year'],
		'the six years, by their number'
	);
	pg_assert_same(array(2026, 2025), erp_expense_period_years('', $today, 101));
	pg_assert_same('2026-01-01', erp_late_fee_default_from('2026-10-13', 101));
}

// The day before the start and the day itself, for a firm in the United
// Kingdom and one in Australia; with no year named it is the running one.
function test_erp_fiscal_year_periods_the_running_year()
{
	foreach (array(
		array(406, '2026-04-05', '2025-04-06', '2026-04-05'),
		array(406, '2026-04-06', '2026-04-06', '2027-04-05'),
		array(701, '2026-06-30', '2025-07-01', '2026-06-30'),
		array(701, '2026-07-01', '2026-07-01', '2027-06-30'),
		array(401, '2027-01-01', '2026-04-01', '2027-03-31'),
		array(101, '2026-12-31', '2026-01-01', '2026-12-31'),
		array(101, '2027-01-01', '2027-01-01', '2027-12-31'),
	) as $case) {
		$period = erp_profit_period(array('range' => 'year'), $case[1], $case[0]);
		pg_assert_same(array($case[2], $case[3], 'year'), erp_fiscal_year_periods_test_days($period), $case[1] . ' with a start of ' . $case[0]);
		pg_assert_same($case[2], erp_late_fee_default_from($case[1], $case[0]), 'the late fee starts there too');
	}
}

function test_erp_fiscal_year_periods_the_year_choice()
{
	$today = '2026-04-05';
	$period = erp_profit_period(array('range' => 'year', 'year' => '2024-04-06'), $today, 406);
	pg_assert_same(array('2024-04-06', '2025-04-05', 'year'), erp_fiscal_year_periods_test_days($period));

	$years = erp_profit_period_choices($period, $today, 406)['year'];
	pg_assert_same(array('2025-04-06', '2024-04-06', '2023-04-06', '2022-04-06', '2021-04-06', '2020-04-06'), array_keys($years), 'six years, the running one first');
	pg_assert_same(array('2024-04-06'), array_keys(array_filter($years)), 'the shown one is selected');

	$old = erp_profit_period(array('range' => 'year', 'year' => '2015-04-06'), $today, 406);
	$years = erp_profit_period_choices($old, $today, 406)['year'];
	pg_assert_same(7, count($years), 'an older one is added');
	pg_assert_same('2015-04-06', array_key_last($years));

	$html = erp_profit_period_options($period, 406)['year'];
	pg_assert_contains('<option value="2024-04-06" selected>2024-25</option>', $html, 'named by both calendar years');
}

// A page kept open, or a saved link, over a change of the setting: the year
// it names keeps its own days, and is not one of the years offered now.
function test_erp_fiscal_year_periods_an_old_link_keeps_its_days()
{
	$today = '2026-11-02';

	foreach (array(
		array('2026', 701, '2026-01-01', '2026-12-31'),
		array('2026-07-01', 101, '2026-07-01', '2027-06-30'),
		array('2026-04-06', 401, '2026-04-06', '2027-04-05'),
	) as $case) {
		$period = erp_profit_period(array('range' => 'year', 'year' => $case[0]), $today, $case[1]);
		pg_assert_same(array($case[2], $case[3], 'dates'), erp_fiscal_year_periods_test_days($period), $case[0] . ' once the year starts on ' . $case[1]);
		pg_assert_same('', $period['error']);
		pg_assert_same(array(), array_filter(erp_profit_period_choices($period, $today, $case[1])['year']), 'no year of the list is selected');
	}

	foreach (array('2026-02-29', '2026-13-01', '2026-4-6', 'x', "2026\n", '2026-04-06 ') as $year) {
		pg_assert_same(array('2026-11-01', '2026-11-30', 'month'), erp_fiscal_year_periods_test_days(erp_profit_period(array('range' => 'year', 'year' => $year), $today, 406)), json_encode($year) . ' is no year: this month');
	}

	foreach (array('1969-07-01', '2100-07-01', '9999-07-01') as $year) {
		pg_assert_true(erp_profit_period(array('range' => 'year', 'year' => $year), $today, 701)['error'] !== '', $year . ' leaves the years the report reaches');
	}
}

// The year before, across a leap day: its last day is the day before this
// one starts, 29 February for a year that starts on 1 March.
function test_erp_fiscal_year_periods_the_year_before_with_a_leap_day()
{
	$ranges = erp_cashflow_quick_ranges('2028-03-01', 301);
	pg_assert_same(array('2028-03-01', '2028-03-01'), array_slice($ranges['this_year'], 1), 'the first day of the year');
	pg_assert_same(array('2027-03-01', '2028-02-29'), array_slice($ranges['last_year'], 1), 'the leap day is in the year before');

	$ranges = erp_cashflow_quick_ranges('2028-02-29', 301);
	pg_assert_same(array('2027-03-01', '2028-02-29'), array_slice($ranges['this_year'], 1));
	pg_assert_same(array('2026-03-01', '2027-02-28'), array_slice($ranges['last_year'], 1));

	pg_assert_same(array('2027-04-01', '2028-03-31'), array_slice(erp_cashflow_quick_ranges('2028-04-01', 401)['last_year'], 1), 'a year of 366 days');
	pg_assert_same(array('from' => '2027-04-01', 'to' => '2028-03-31', 'range' => 'year', 'error' => ''), erp_profit_period(array('range' => 'year', 'year' => '2027-04-01'), '2028-04-01', 401));
}

function test_erp_fiscal_year_periods_cash_flow_ranges()
{
	$ranges = erp_cashflow_quick_ranges('2026-03-31', 101);
	pg_assert_same(array('2026-03-01', '2026-03-31'), array_slice($ranges['this_month'], 1));
	pg_assert_same(array('2026-02-01', '2026-02-28'), array_slice($ranges['last_month'], 1), 'from a day last month did not have');
	pg_assert_same(array('2026-01-01', '2026-03-31'), array_slice($ranges['last_90'], 1));
	pg_assert_same(array('2026-01-01', '2026-03-31'), array_slice($ranges['this_year'], 1), 'from 1 January as before');
	pg_assert_same(array('2025-01-01', '2025-12-31'), array_slice($ranges['last_year'], 1));

	pg_assert_same(array('2025-04-06', '2026-04-05'), array_slice(erp_cashflow_quick_ranges('2026-04-05', 406)['this_year'], 1), 'the day before the start');
	pg_assert_same(array('2026-04-06', '2026-04-06'), array_slice(erp_cashflow_quick_ranges('2026-04-06', 406)['this_year'], 1), 'the day itself');
}

// In the first month of the year "This month" and "This year" are the same
// days: the select shows the one that was picked.
function test_erp_fiscal_year_periods_cash_flow_range_shown()
{
	$january = erp_cashflow_quick_ranges('2027-01-15', 101);
	pg_assert_same('this_month', erp_cashflow_quick_range_shown($january, '2027-01-01', '2027-01-15', 'this_month'), 'picked: This month');
	pg_assert_same('this_year', erp_cashflow_quick_range_shown($january, '2027-01-01', '2027-01-15', 'this_year'), 'picked: This year');
	pg_assert_same('this_month', erp_cashflow_quick_range_shown($january, '2027-01-01', '2027-01-15', ''), 'the screen as it opens, this month so far');
	pg_assert_same('last_year', erp_cashflow_quick_range_shown($january, '2026-01-01', '2026-12-31', 'this_month'), 'other days than the picked range has');
	pg_assert_same('', erp_cashflow_quick_range_shown($january, '2027-01-02', '2027-01-15', ''), 'two dates that are no quick range');

	$april = erp_cashflow_quick_ranges('2027-04-30', 401);
	pg_assert_same('this_month', erp_cashflow_quick_range_shown($april, '2027-04-01', '2027-04-30', 'this_month'), 'a year from 1 April');

	$february = erp_cashflow_quick_ranges('2027-02-15', 101);
	pg_assert_same('this_year', erp_cashflow_quick_range_shown($february, '2027-01-01', '2027-02-15', ''), 'the second month: the dates alone tell');
}

function test_erp_fiscal_year_periods_a_whole_year_is_named()
{
	$said = function ($name) {
		return lang(array('string' => 'Year {var:1}', 'vars' => $name));
	};

	pg_assert_same($said('2026-27'), erp_profit_period_title('2026-04-06', '2027-04-05', 406), 'both calendar years');
	pg_assert_same($said('1999-00'), erp_profit_period_title('1999-07-01', '2000-06-30', 701), 'over a century');
	pg_assert_same($said('2027-28'), erp_profit_period_title('2027-03-01', '2028-02-29', 301), 'a leap day at its end');
	pg_assert_same($said('2026'), erp_profit_period_title('2026-01-01', '2026-12-31', 101));
	pg_assert_same($said('2026'), erp_profit_period_title('2026-01-01', '2026-12-31', 406), 'a calendar year keeps its own name');
	pg_assert_false(strpos(erp_profit_period_title('2026-04-06', '2027-04-05', 401), '2026-27') !== false, 'the year of another start is two dates');
}

function test_erp_fiscal_year_periods_expense_years()
{
	pg_assert_same(array(2025, 2024), erp_expense_period_years('', '2026-04-05', 406), 'the running year and the one before');
	pg_assert_same(array(2026, 2025, 2024, 2023), erp_expense_period_years('2024-04-05', '2026-04-06', 406), 'back to the year of the first expense');
	pg_assert_same(array(2026, 2025, 2024), erp_expense_period_years('2024-04-06', '2026-04-06', 406));
	pg_assert_same(array(2026, 2025, 2024), erp_expense_period_years('2024-01-01', '2026-04-06', 101));
}

// The screens hand no start over: they read the setting.
function test_erp_fiscal_year_periods_follow_the_setting()
{
	erp_fiscal_year_periods_test_with(701, function () {
		$this_year = erp_fiscal_year_of(date('Y-m-d'), 701);
		pg_assert_same($this_year['first'], erp_profit_period(array('range' => 'year'))['from'], 'the reports');
		pg_assert_same('2025-07-01', erp_late_fee_default_from('2026-06-30'), 'the late fee');

		$letter = erp_reconciliation_options(array('as_of' => '2026-06-30'));
		pg_assert_same(array('2025-07-01', '2026-06-30'), array($letter['from'], $letter['as_of']), 'the letter');
		pg_assert_same('2026-07-01', erp_reconciliation_options(array('as_of' => '2026-07-01'))['from'], 'on the first day');
		pg_assert_same('2026-02-10', erp_reconciliation_options(array('as_of' => '2026-06-30', 'from' => '2026-02-10'))['from'], 'a typed start is used as it is');
	});

	erp_fiscal_year_periods_test_with(101, function () {
		pg_assert_same('2026-01-01', erp_reconciliation_options(array('as_of' => '2026-06-30'))['from'], 'the letter from 1 January');
	});
}

// The tax period stays the calendar year whatever the firm's year is.
function test_erp_fiscal_year_periods_the_vat_report_keeps_the_calendar_year()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_vat_report.php');

	pg_assert_contains('erp_profit_period($input, null, ERP_FISCAL_YEAR_DEFAULT)', $source);
	pg_assert_contains('erp_profit_period_options($period, ERP_FISCAL_YEAR_DEFAULT)', $source);
}

function test_erp_fiscal_year_periods_assistant_year_words()
{
	$year = function ($word, $today, $start) {
		$period = ws_report_ai_period($word, $today, $start);

		return array($period['from'], $period['to']);
	};

	pg_assert_same(array('2025-04-06', '2026-04-05'), $year('this_year', '2026-04-05', 406));
	pg_assert_same(array('2026-04-06', '2026-04-06'), $year('this_year', '2026-04-06', 406));
	pg_assert_same(array('2025-04-06', '2026-04-05'), $year('last_year', '2026-04-06', 406));
	pg_assert_same(array('2027-03-01', '2028-02-29'), $year('last_year', '2028-03-01', 301), 'a leap day');
	pg_assert_same(array('2026-01-01', '2026-04-06'), $year('this_year', '2026-04-06', 101));

	erp_fiscal_year_periods_test_with(406, function () {
		foreach (array('profit', 'cash_flow', 'aging') as $key) {
			pg_assert_same(406, ws_report_ai_year_start($key), $key . ' reads the books');
		}

		foreach (array('vat', 'sales', 'visitors', 'delivery') as $key) {
			pg_assert_same(101, ws_report_ai_year_start($key), $key . ' keeps the calendar year');
		}
	});
}

// A quarter is a calendar quarter. Its number says July to September to a
// firm whose year starts in July and January to March to one whose year
// starts in January, so away from 1 January the months are named.
function test_erp_fiscal_year_periods_a_quarter_away_from_january_names_its_months()
{
	$months = pg_short_month_names();
	$name = $months['Jul'] . ' – ' . $months['Sep'] . ' 2026';
	$input = array('range' => 'quarter', 'quarter' => '2026-Q3');

	foreach (array(406, 701) as $start) {
		erp_fiscal_year_periods_test_with($start, function () use ($input, $name, $months) {
			$period = erp_profit_period($input);
			pg_assert_same(array('2026-07-01', '2026-09-30', 'quarter'), erp_fiscal_year_periods_test_days($period), 'the days and the value stay');
			pg_assert_contains('<option value="2026-Q3" selected>' . $name . '</option>', erp_profit_period_options($period)['quarter'], 'the choice');
			pg_assert_contains('<option value="2026-Q3" selected>' . $name . '</option>', erp_profit_period_options($period, 101)['quarter'], 'the choice of the VAT report');
			pg_assert_same($name, erp_profit_period_title('2026-07-01', '2026-09-30'), 'the title');
			pg_assert_false(erp_profit_period_title('2026-08-01', '2026-10-31') === $months['Aug'] . ' – ' . $months['Oct'] . ' 2026', 'three other months are no quarter');
		});
	}
}

function test_erp_fiscal_year_periods_a_quarter_from_january_keeps_its_number()
{
	erp_fiscal_year_periods_test_with(101, function () {
		$period = erp_profit_period(array('range' => 'quarter', 'quarter' => '2026-Q3'));
		$name = lang(array('string' => '{var:1} / Q{var:2}', 'vars' => array('2026', '3')));

		pg_assert_contains('<option value="2026-Q3" selected>' . $name . '</option>', erp_profit_period_options($period)['quarter']);
		pg_assert_same(
			prepare_form_data_for_output('2026-07-01', 'date', false) . ' – ' . prepare_form_data_for_output('2026-09-30', 'date', false),
			erp_profit_period_title('2026-07-01', '2026-09-30'),
			'the title is the two dates as before'
		);
	});
}
