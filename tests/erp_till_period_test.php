<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the period of a till's Cash Book: the two days the screen sends
 * (erp_till_book_period()), the running balance from the balance brought
 * forward (erp_till_book_rows(), includes/erp/till_form.php), the printed
 * Period line (erp_statement_print_period()) and how Edit Till uses them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/till_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_print.php');

function erp_till_period_test_days($from, $to, $first = '2023-02-10', $last = '2026-11-20')
{
	$period = erp_till_book_period($from, $to, $first, $last, '2026-12-05');

	return array($period['from'], $period['to'], $period['error'] !== '');
}

function test_erp_till_period_days()
{
	pg_assert_same(array('', '', false), erp_till_period_test_days('', ''), 'nothing asked: the whole book');
	pg_assert_same(array('2026-03-01', '2026-03-31', false), erp_till_period_test_days('2026-03-01', '2026-03-31'), 'one month');
	pg_assert_same(array('2026-03-05', '2026-03-05', false), erp_till_period_test_days('2026-03-05', '2026-03-05'), 'one day only');
	pg_assert_same(array('2026-03-01', '2026-03-31', false), erp_till_period_test_days('2026-03-31', '2026-03-01'), 'the wrong way round: swapped');
	pg_assert_same(array('2020-01-01', '2020-12-31', false), erp_till_period_test_days('2020-01-01', '2020-12-31'), 'before the first movement');
	pg_assert_same(array('2022-01-01', '2026-12-31', false), erp_till_period_test_days('2022-01-01', '2026-12-31'), 'longer than two years: not cut');
}

function test_erp_till_period_one_day_left_empty()
{
	pg_assert_same(array('2026-03-01', '2026-12-05', false), erp_till_period_test_days('2026-03-01', ''), 'no end: up to today');
	pg_assert_same(array('2026-03-01', '2027-01-15', false), erp_till_period_test_days('2026-03-01', '', '2023-02-10', '2027-01-15'), 'no end: up to a later last movement');
	pg_assert_same(array('2027-02-01', '2027-02-01', false), erp_till_period_test_days('2027-02-01', ''), 'no end and a start to come: that day');
	pg_assert_same(array('2023-02-10', '2026-03-31', false), erp_till_period_test_days('', '2026-03-31'), 'no start: from the first movement');
	pg_assert_same(array('2020-12-31', '2020-12-31', false), erp_till_period_test_days('', '2020-12-31'), 'no start and an end before it: that day');
	pg_assert_same(array('2026-03-31', '2026-03-31', false), erp_till_period_test_days('', '2026-03-31', '', ''), 'a till with no movement');
}

function test_erp_till_period_day_that_is_no_date()
{
	foreach (array(array('2026-02-30', '2026-03-31'), array('2026-03-01', 'x'), array('0000-00-00', ''), array('', '9999-12-31'), array("2026-03-01' OR 1=1", '')) as $sent) {
		pg_assert_same(array('', '', true), erp_till_period_test_days($sent[0], $sent[1]), 'the whole book, with a warning: ' . json_encode($sent));
	}
}

// The balance beside a movement is the same with and without a period.
function test_erp_till_period_running_balance()
{
	$movements = array(
		array('id' => 1, 'doc_date' => '2026-01-05', 'direction' => 'in', 'amount' => 10000),
		array('id' => 2, 'doc_date' => '2026-02-01', 'direction' => 'out', 'amount' => 2550),
		array('id' => 3, 'doc_date' => '2026-02-28', 'direction' => 'in', 'amount' => 199),
		array('id' => 4, 'doc_date' => '2026-03-01', 'direction' => 'out', 'amount' => 20000),
	);
	$whole = erp_till_book_rows(5000, $movements);

	pg_assert_same(array(15000, 12450, 12649, -7351), array_column($whole['rows'], 'running'), 'from the opening figure');
	pg_assert_same(-7351, $whole['closing']);

	$month = erp_till_book_rows(15000, array($movements[1], $movements[2]));
	pg_assert_same(array(12450, 12649), array_column($month['rows'], 'running'), 'February, from the balance brought forward');
	pg_assert_same(12649, $month['closing'], 'the balance at the end of February');

	pg_assert_same(array('rows' => array(), 'closing' => 12649), erp_till_book_rows(12649, array()), 'a period with no movement closes as it began');
}

function test_erp_till_period_printed_line()
{
	$line = function ($count) {
		return lang(array('string' => '{var:1} movement(s) between {var:2} and {var:3}', 'vars' => array(
			$count,
			prepare_form_data_for_output('2026-02-01', 'date', false),
			prepare_form_data_for_output('2026-02-28', 'date', false),
		)));
	};
	$period = array('from' => '2026-02-01', 'to' => '2026-02-28');

	pg_assert_same($line(1), erp_statement_print_period(array(array('doc_date' => '2026-02-10')), $period), 'the days asked for');
	pg_assert_same($line(0), erp_statement_print_period(array(), $period), 'a period with no movement is still named');
	pg_assert_same('', erp_statement_print_period(array(), array('from' => '', 'to' => '')), 'no period and no movement');
}

function test_erp_till_period_on_the_screens()
{
	$till = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_till.php');

	pg_assert_contains('erp_statement_print_period($movements, $period)', $till, 'the printed sheet follows the period');
	pg_assert_contains('erp_till_form_cards($liveform, $has_movements, true, $opening_lock_note)', $till, 'the currency is locked by any movement of the till');
	pg_assert_contains("erp_till_opening_lock_note(erp_lock_date(), \$first_movement_date)", $till, 'the lock asks the first movement of the till');
	pg_assert_true(strpos($till, 'id="erp_till_period"') < strpos($till, '<div class="row erp-paper">'), 'the period form is not on the printed sheet');
	pg_assert_true(strpos($till, 'id="erp_till_period"') > strpos($till, "'</form>') . '"), 'nor inside the till\'s own form');

	$receipt = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_receipt.php');
	pg_assert_same(6, substr_count($receipt, '$send_to_field . \''), 'cancel, take off, free, allocate and the two forms of a deposit keep the way back');
	pg_assert_contains("'/erp_receipt.php?id=' . \$cash_id . \$send_to_query", $receipt);
}
