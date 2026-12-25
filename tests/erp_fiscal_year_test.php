<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fiscal year (includes/erp/fiscal_year.php): the day it starts
 * on as it is read, checked and written in words, the year a date is in, and
 * the settings card in both places that draw it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/settings_cards.php');

function erp_fiscal_year_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_erp_fiscal_year_a_stored_day_is_not_trusted()
{
	foreach (array('101' => 101, '401' => 401, '406' => 406, '228' => 228, '1001' => 1001, '1231' => 1231, '0401' => 401) as $stored => $start) {
		pg_assert_same($start, erp_fiscal_year_start_read((string) $stored), $stored . ' is a day');
	}

	foreach (array('', '0', '1', '100', '132', '229', '230', '431', '1131', '1301', '9999', '-401', '4.1', '401 ', "401\n", '04-01', 'april', null, false, array('401')) as $stored) {
		pg_assert_same(101, erp_fiscal_year_start_read($stored), json_encode($stored) . ' reads as 1 January');
	}
}

function test_erp_fiscal_year_date_by_date()
{
	// start, date, the year's first day, last day and name
	$cases = array(
		array(101, '2026-01-01', '2026-01-01', '2026-12-31', '2026'),
		array(101, '2025-12-31', '2025-01-01', '2025-12-31', '2025'),
		array(101, '2028-02-29', '2028-01-01', '2028-12-31', '2028'),
		array(401, '2026-03-31', '2025-04-01', '2026-03-31', '2025-26'),
		array(401, '2026-04-01', '2026-04-01', '2027-03-31', '2026-27'),
		array(401, '2028-02-29', '2027-04-01', '2028-03-31', '2027-28'),
		array(406, '2026-04-05', '2025-04-06', '2026-04-05', '2025-26'),
		array(406, '2026-04-06', '2026-04-06', '2027-04-05', '2026-27'),
		array(701, '2026-06-30', '2025-07-01', '2026-06-30', '2025-26'),
		array(701, '2026-07-01', '2026-07-01', '2027-06-30', '2026-27'),
		array(1001, '2026-09-30', '2025-10-01', '2026-09-30', '2025-26'),
		array(1001, '2026-10-01', '2026-10-01', '2027-09-30', '2026-27'),
		array(1231, '2026-12-30', '2025-12-31', '2026-12-30', '2025-26'),
		array(1231, '2026-12-31', '2026-12-31', '2027-12-30', '2026-27'),
		// 1 March: the last day follows the leap year.
		array(301, '2027-02-28', '2026-03-01', '2027-02-28', '2026-27'),
		array(301, '2028-02-29', '2027-03-01', '2028-02-29', '2027-28'),
		array(228, '2028-02-29', '2028-02-28', '2029-02-27', '2028-29'),
		array(401, '2099-04-01', '2099-04-01', '2100-03-31', '2099-00'),
	);

	foreach ($cases as $case) {
		$year = erp_fiscal_year_of($case[1], $case[0]);
		pg_assert_same(array($case[2], $case[3], $case[4]), array($year['first'], $year['last'], $year['name']), $case[1] . ' with a start of ' . $case[0]);
	}

	foreach (array('', '2026-02-29', '2026-13-01', '2026-4-1', '0', null) as $date) {
		pg_assert_same(null, erp_fiscal_year_of($date, 401), json_encode($date) . ' is no date');
	}
}

function test_erp_fiscal_year_before_and_after_meet_day_by_day()
{
	foreach (array(101, 401, 406, 701, 1001, 1231, 301, 228) as $start) {
		for ($year = 2023; $year <= 2032; $year++) {
			$this_year = erp_fiscal_year($year, $start);
			$next = erp_fiscal_year($year + 1, $start);
			$day_after = gmdate('Y-m-d', strtotime($this_year['last'] . ' 00:00:00 UTC') + 86400);

			pg_assert_same($next['first'], $day_after, $start . ', ' . $year . ': no day between two years and none in both');
			pg_assert_same($this_year, erp_fiscal_year_of($this_year['first'], $start), $start . ', ' . $year . ': the first day is in it');
			pg_assert_same($this_year, erp_fiscal_year_of($this_year['last'], $start), $start . ', ' . $year . ': the last day is in it');
			pg_assert_same($next, erp_fiscal_year_of($day_after, $start), $start . ', ' . $year . ': the day after is in the next');
		}
	}
}

function test_erp_fiscal_year_refusals()
{
	pg_assert_same(array('start' => 401, 'field' => '', 'error' => ''), erp_fiscal_year_start_check('1', '4'), '1 April');
	pg_assert_same(406, erp_fiscal_year_start_check('06', '04')['start'], '6 April');
	pg_assert_same(228, erp_fiscal_year_start_check('28', '2')['start'], '28 February');

	$leap = erp_fiscal_year_start_check('29', '2');
	pg_assert_same(array(0, 'erp_fiscal_year_day', lang('A fiscal year cannot start on 29 February, which only a leap year has. Pick 28 February or 1 March.')), array_values($leap), '29 February has its own sentence');

	foreach (array(array('30', '2'), array('31', '4'), array('31', '11')) as $picked) {
		pg_assert_same(lang('The month picked for the start of the fiscal year does not have that day.'), erp_fiscal_year_start_check($picked[0], $picked[1])['error'], implode('.', $picked));
	}

	foreach (array(array('', ''), array('1', ''), array('', '4'), array('0', '4'), array('32', '1'), array('1', '13'), array('a', '4'), array(array('1'), '4'), array('1.5', '4')) as $picked) {
		$check = erp_fiscal_year_start_check($picked[0], $picked[1]);
		pg_assert_same(0, $check['start'], json_encode($picked) . ' is refused');
		pg_assert_same(lang('Pick the day and the month the fiscal year starts on.'), $check['error'], json_encode($picked));
	}

	pg_assert_same(
		array('erp_fiscal_year_day'),
		array_keys(erp_settings_cards_refusals(array('erp_fiscal_year_day' => '29', 'erp_fiscal_year_month' => '2'), array('fiscal_year'))),
		'the pane refuses the whole save on its field'
	);
	pg_assert_same(array(), erp_settings_cards_refusals(array('erp_fiscal_year_day' => '1', 'erp_fiscal_year_month' => '7'), array('fiscal_year')), '1 July passes');
}

function test_erp_fiscal_year_start_in_words()
{
	$april = lang('April');

	pg_assert_same('1 ' . $april, erp_fiscal_year_start_text(401, 'day_month', 'en'), 'the day first');
	pg_assert_same($april . ' 1', erp_fiscal_year_start_text(401, 'month_day', 'en'), 'the month first');
	pg_assert_same('6. ' . $april, erp_fiscal_year_start_text(406, 'day_month', 'de'), 'German');
	pg_assert_same('6 de ' . $april, erp_fiscal_year_start_text(406, 'day_month', 'es'), 'Spanish');
	pg_assert_same('6 ' . $april, erp_fiscal_year_start_text(406, 'day_month', 'fr'), 'French');
	pg_assert_same('31 ' . lang('December'), erp_fiscal_year_start_text(1231, 'day_month', 'tr'), 'Turkish');
	pg_assert_same('1. ' . $april, erp_fiscal_year_start_text(401, 'month_day', 'de'), 'German on a month-first site');
	pg_assert_same('1 de ' . $april, erp_fiscal_year_start_text(401, 'month_day', 'es'), 'Spanish on a month-first site');
	pg_assert_same('1 ' . $april, erp_fiscal_year_start_text(401, 'month_day', 'fr'), 'French on a month-first site');
	pg_assert_same('1 ' . $april, erp_fiscal_year_start_text(401, 'month_day', 'tr'), 'Turkish on a month-first site');
	pg_assert_same('1 ' . lang('January'), erp_fiscal_year_start_text('no day', 'day_month', 'en'), 'an impossible day is 1 January');
}

function test_erp_fiscal_year_card_fields()
{
	$fields = erp_settings_fiscal_year_fields_html(406, 'day_month');
	pg_assert_true(strpos($fields, 'name="erp_fiscal_year_day"') < strpos($fields, 'name="erp_fiscal_year_month"'), 'the day first');
	pg_assert_contains('<option value="6" selected>6</option>', $fields, 'the day kept');
	pg_assert_contains('<option value="4" selected>' . h(lang('April')) . '</option>', $fields, 'the month in words');
	pg_assert_same(2, substr_count($fields, ' selected>'), 'one of each');
	pg_assert_same(31 + 12, substr_count($fields, '<option '), 'every day and month');
	pg_assert_contains(h(lang('Fiscal year starts on')), $fields, 'named');

	$fields = erp_settings_fiscal_year_fields_html(701, 'month_day');
	pg_assert_true(strpos($fields, 'name="erp_fiscal_year_month"') < strpos($fields, 'name="erp_fiscal_year_day"'), 'the month first where the site writes it so');
}

function test_erp_fiscal_year_both_places_draw_and_save_the_card()
{
	$pane = erp_fiscal_year_test_source('includes/settings/accounting.php');
	pg_assert_contains('id="pgset-fiscal-year"', $pane, 'the pane\'s card');
	pg_assert_contains('erp_settings_fiscal_year_fields()', $pane, 'from the module');

	$save = erp_fiscal_year_test_source('includes/settings/accounting.save.php');
	pg_assert_contains("if (erp_fiscal_year_ready() && isset(\$_POST['erp_fiscal_year_day'], \$_POST['erp_fiscal_year_month'])) {", $save, 'a post without the fields leaves the day alone');

	$screen = erp_fiscal_year_test_source('erp_settings.php');
	pg_assert_contains("if (!\$can_site_settings && erp_fiscal_year_ready())", $screen, 'the screen\'s card is for who has no Site Settings');
	pg_assert_contains('name="fiscal_year" value="1"', $screen, 'its flag');
	pg_assert_contains('erp_settings_fiscal_year_fields()', $screen, 'the same fields');

	$module = erp_fiscal_year_test_source('includes/erp/fiscal_year.php');
	pg_assert_same(1, substr_count($module, "pg_config_text('erp_fiscal_year_start')"), 'one reader');

	pg_assert_same(lang(array('string' => 'Starts on {var:1}', 'vars' => array('1 April'))), pg_accounting_fold_fiscal_year('1 April')['line'], 'the closed row says the day');
	pg_assert_same(null, pg_accounting_fold_fiscal_year('1 April')['pill'], 'no pill');
}
