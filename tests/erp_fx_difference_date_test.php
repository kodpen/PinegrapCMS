<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The date of an ERP exchange difference (includes/erp/fx.php): the day the
 * debt was settled, the first open day when that one is locked, and the day
 * one is taken back.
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');

function erp_fx_difference_date_move($date, $amount)
{
	return array('doc_date' => $date, 'amount' => $amount);
}

function test_erp_fx_difference_date_is_the_day_the_debt_was_settled()
{
	$move = 'erp_fx_difference_date_move';
	$invoice = '2026-11-10';

	pg_assert_same('2026-11-10', erp_fx_settled_day($invoice, 10000, array($move('2026-10-28', 10000)), ''), 'money before the invoice');
	pg_assert_same('2026-11-20', erp_fx_settled_day($invoice, 10000, array($move('2026-11-20', 10000)), ''), 'money after it');
	pg_assert_same('2026-11-25', erp_fx_settled_day($invoice, 10000, array($move('2026-11-25', 4000), $move('2026-11-12', 6000)), ''), 'two receipts, typed in the other order');
	pg_assert_same('2026-11-10', erp_fx_settled_day($invoice, 10000, array($move('2026-10-01', 4000), $move('2026-10-28', 6000)), ''), 'two before the invoice');
	pg_assert_same('2026-12-03', erp_fx_settled_day($invoice, 10000, array($move('2026-11-12', 6000), $move('2026-12-03', 4000)), ''), 'a return covers the rest');
	pg_assert_same('2026-12-05', erp_fx_settled_day($invoice, 10003, array($move('2026-11-12', 10000), $move('2026-12-05', 3)), ''), 'a closed remainder');
	pg_assert_same('2026-11-12', erp_fx_settled_day($invoice, 10000, array($move('2026-11-12', 10000), $move('2026-12-03', 3000)), ''), 'a return after it was paid closed nothing');
	pg_assert_same('2026-11-10', erp_fx_settled_day($invoice, 10000, array(), ''), 'nothing but the invoice');
}

function test_erp_fx_difference_date_in_a_locked_period_is_the_first_open_day()
{
	$moves = array(erp_fx_difference_date_move('2026-11-20', 10000));

	pg_assert_same('2026-12-01', erp_fx_settled_day('2026-11-10', 10000, $moves, '2026-11-30'));
	pg_assert_same('2026-11-20', erp_fx_settled_day('2026-11-10', 10000, $moves, '2026-11-19'), 'the lock ends the day before');
	pg_assert_same('2026-11-21', erp_fx_settled_day('2026-11-10', 10000, $moves, '2026-11-20'), 'the locked day itself');
	pg_assert_same('2027-01-01', erp_fx_open_day('2026-12-31', '2026-12-31'), 'over the end of a year');
	pg_assert_same('2028-02-29', erp_fx_open_day('2028-02-10', '2028-02-28'), 'a leap year');
}

function test_erp_fx_difference_taken_back_goes_with_its_movement()
{
	pg_assert_same('2026-12-15', erp_fx_taken_back_day('2026-11-20', '2026-12-15', ''), 'the day the receipt was turned round');
	pg_assert_same('2026-11-20', erp_fx_taken_back_day('2026-11-20', '', ''), 'an allocation removed: its own day');
	pg_assert_same('2026-12-01', erp_fx_taken_back_day('2026-11-20', '', '2026-11-30'), 'its own day is locked');
	pg_assert_same('2026-11-20', erp_fx_taken_back_day('2026-11-20', '2026-11-15', ''), 'never before it was written');
}

// None of the steps that write or take back a difference asks for the clock.
function test_erp_fx_difference_never_takes_the_day_it_is_typed()
{
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/fx.php'), "'doc_date' => date('Y-m-d')") === false);

	foreach (array(
		'cash.php' => "erp_txn_unsettle_all(\$ledger_id, \$created_by, date('Y-m-d'))",
		'cheques.php' => "erp_txn_unsettle_all((int) \$opened['ledger_id'], (int) \$user_id, \$date)",
		'returns.php' => "(string) \$invoice['currency'], (int) \$created_by, date('Y-m-d'))",
		'remainder.php' => "(string) \$entry['invoice_currency'], (int) \$created_by, date('Y-m-d'))",
	) as $file => $call) {
		pg_assert_contains($call, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file), $file . ' names the day of its own reversal');
	}
}
