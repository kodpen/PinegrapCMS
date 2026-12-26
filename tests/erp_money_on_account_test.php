<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the money that stands unallocated on an account
 * (erp_aging_unallocated_fold(), includes/erp/aging.php): the Aging report
 * shows it beside the open amount.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/open_deposits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');

// An open document of account 7, as erp_aging_invoices() returns it.
function erp_money_on_account_doc($open, $currency = 'GBP', $direction = 'sales', $rate = '1.00000000')
{
	return array('account_id' => 7, 'direction' => $direction, 'currency' => $currency, 'exchange_rate' => $rate,
		'title' => 'Harbour Books Ltd', 'open' => $open, 'open_base' => $open, 'days' => 10, 'bucket' => 'd1_30');
}

// A ledger line of account 7, as erp_aging_unallocated_sql() returns it.
function erp_money_on_account_move($position, $money = 0, $money_base = null, $currency = 'GBP', $at_par = 1, $side = null, $side_base = null)
{
	$money_base = ($money_base === null) ? $money : $money_base;

	return array('account_id' => '7', 'currency' => $currency, 'at_par' => (string) $at_par, 'position' => (string) $position,
		'money' => (string) $money, 'money_base' => (string) $money_base,
		'side' => (string) (($side === null) ? $money : $side), 'side_base' => (string) (($side_base === null) ? $money_base : $side_base));
}

function erp_money_on_account_fold($docs, $moves, $direction = 'sales')
{
	return erp_aging_unallocated_fold($docs, $direction, $moves, 'GBP', true);
}

// Invoices of 800, 300 received and matched to none: the balance reads 500.
function test_erp_money_on_account_is_what_the_open_documents_do_not_explain()
{
	$docs = array(erp_money_on_account_doc(30000), erp_money_on_account_doc(50000));

	pg_assert_same(array(7 => array('GBP' => array('amount' => 30000, 'amount_base' => 30000))),
		erp_money_on_account_fold($docs, array(erp_money_on_account_move(50000, 30000))), 'a receipt not matched');
	pg_assert_same(array(), erp_money_on_account_fold($docs, array(erp_money_on_account_move(80000))), 'nothing received');
}

// 300 received while an opening debt of 300 stands beside the invoices.
function test_erp_money_on_account_that_covers_an_opening_debt_is_not_free()
{
	pg_assert_same(array(), erp_money_on_account_fold(array(erp_money_on_account_doc(80000)), array(erp_money_on_account_move(80000, 30000))), 'opening debt first');
}

// Euros do not count against a debt in pounds, and each has its own rate.
function test_erp_money_on_account_keeps_currencies_apart()
{
	$result = erp_money_on_account_fold(
		array(erp_money_on_account_doc(20000), erp_money_on_account_doc(5000, 'EUR', 'sales', '0.86000000')),
		array(erp_money_on_account_move(20000), erp_money_on_account_move(-5000, 10000, 8450, 'EUR', 0))
	);

	pg_assert_same(array(7 => array('EUR' => array('amount' => 10000, 'amount_base' => 8450))), $result, 'euros only, at the rate they came in at');
}

// The average rate gives a part of a yen: 5,135.94 TRY booked as 20,544 yen
// less a payment back at another rate. The dinar, printed with a third
// decimal, is kept in hundredths like any other currency.
function test_erp_money_on_account_is_whole_in_the_smallest_unit_of_the_base()
{
	$in = function ($base, $amount, $money, $money_base) {
		return erp_aging_unallocated_fold(array(), 'sales',
			array(erp_money_on_account_move(-$amount, $money, $money_base, 'TRY', 0)), $base, true)[7]['TRY'];
	};

	pg_assert_same(array('amount' => 513594, 'amount_base' => 2054400), $in('JPY', 513594, 538594, 2154400), 'whole yen');
	pg_assert_same(array('amount' => 10010, 'amount_base' => 40000), $in('JPY', 10010, 20000, 80000), 'rounded down too');
	pg_assert_same(array('amount' => 10010, 'amount_base' => 77), $in('KWD', 10010, 20000, 153), 'a dinar to the hundredth');
	pg_assert_same(array('amount' => 10010, 'amount_base' => 303), $in('USD', 10010, 20000, 605), 'a dollar to the cent');
}

// A return of an invoice paid in full leaves credit and no receipt unmatched.
function test_erp_money_on_account_takes_the_sides_rate_when_no_receipt_is_there()
{
	$result = erp_money_on_account_fold(
		array(erp_money_on_account_doc(5000, 'EUR', 'sales', '0.86000000')),
		array(erp_money_on_account_move(3000, 0, 0, 'EUR', 0, 2000, 1720))
	);

	pg_assert_same(array('amount' => 2000, 'amount_base' => 1720), $result[7]['EUR'], 'the return\'s own rate');
}

// The firm paid a supplier 90 beyond the bills it entered.
function test_erp_money_on_account_reads_the_suppliers_side()
{
	$docs = array(erp_money_on_account_doc(40000, 'GBP', 'purchase'));

	$result = erp_money_on_account_fold($docs, array(erp_money_on_account_move(-31000, 9000)), 'purchase');
	pg_assert_same(9000, $result[7]['GBP']['amount'], 'paid to the supplier');
	pg_assert_same(array(), erp_money_on_account_fold($docs, array(erp_money_on_account_move(-31000, 9000)), 'sales'), 'not the customer side');
}

// One account that buys and sells: what the firm owes it is no payment of its.
function test_erp_money_on_account_of_a_customer_who_is_a_supplier()
{
	$docs = array(erp_money_on_account_doc(10000), erp_money_on_account_doc(30000, 'GBP', 'purchase'));

	pg_assert_same(array(), erp_money_on_account_fold($docs, array(erp_money_on_account_move(-20000))), 'a bill is not money received');
}

// With foreign currency off a row booked one to one is in the base currency
// whatever its code says.
function test_erp_money_on_account_reads_old_rows_as_the_base()
{
	$result = erp_aging_unallocated_fold(array(erp_money_on_account_doc(10000, 'GBP')), 'sales',
		array(erp_money_on_account_move(10000), erp_money_on_account_move(-4000, 4000, 4000, erp_base_currency() === 'TRY' ? 'USD' : 'TRY')), erp_base_currency(), false);

	pg_assert_same(4000, $result[7][erp_base_currency()]['amount'] ?? null, 'the old code is home money');
}

// Shown beside the total, never taken off it.
function test_erp_aging_shows_the_money_beside_the_total()
{
	$folded = erp_aging_by_account(array(erp_money_on_account_doc(20000), erp_money_on_account_doc(5000)),
		array(7 => array('GBP' => array('amount' => 1000, 'amount_base' => 1000), 'EUR' => array('amount' => 2000, 'amount_base' => 1720))));

	pg_assert_same(25000, $folded['accounts'][7]['total'], 'the open amount stays');
	pg_assert_same(2720, $folded['accounts'][7]['unallocated'], 'in the base currency');
	pg_assert_same(array('GBP' => 1000, 'EUR' => 2000), $folded['accounts'][7]['unallocated_in'], 'and in its own');
	pg_assert_same(2720, $folded['totals']['unallocated'], 'the total counts an account once');
	pg_assert_same(0, erp_aging_by_account(array(erp_money_on_account_doc(20000)))['accounts'][7]['unallocated'], 'nothing held');
}

// The day decides, and an exchange difference is nobody's money.
function test_erp_money_on_account_sql_reads_the_day()
{
	$sql = erp_aging_unallocated_sql(array(7, '9'), 'purchase', '2026-11-30');

	pg_assert_contains('t.account_id IN (7,9)', $sql, 'accounts');
	pg_assert_contains("t.doc_date <= '2026-11-30'", $sql, 'the day');
	pg_assert_contains("t.kind <> 'fx_diff'", $sql, 'exchange differences left out');
	pg_assert_contains("t.direction = 'debit' AND t.kind IN", $sql, 'the side the firm pays on');
}

// Money no receipt stands for: the balance is 0, so nothing is to be asked.
function test_erp_money_on_account_counts_a_credit_without_a_receipt()
{
	$docs = array(erp_money_on_account_doc(10000));
	$held = array(7 => array('GBP' => array('amount' => 10000, 'amount_base' => 10000)));

	pg_assert_same($held, erp_money_on_account_fold($docs, array(erp_money_on_account_move(0, 10000, null, 'GBP', 1, 20000))), 'a paid invoice returned in full');
	pg_assert_same($held, erp_money_on_account_fold($docs, array(erp_money_on_account_move(0, 10000))), 'an opening balance in the customer\'s favour');
}

// The invoice screen asks for one account and one currency
// (erp_account_open_deposits()), Aging and the reminders for many at once:
// the same rows must give the same amount.
function test_erp_money_on_account_is_the_figure_the_invoice_screen_shows()
{
	// Position, open sales, open purchases.
	$accounts = array(
		'a receipt not matched' => array(50000, 80000, 0),
		'nothing received' => array(80000, 80000, 0),
		'a paid invoice returned' => array(0, 10000, 0),
		'an opening balance in favour' => array(-2500, 10000, 0),
		'customer and supplier' => array(20000, 80000, 30000),
		'an advance to a supplier' => array(-10000, 5000, 40000),
	);

	foreach ($accounts as $what => $figures) {
		$docs = array(erp_money_on_account_doc($figures[1]), erp_money_on_account_doc($figures[2], 'GBP', 'purchase'));
		$moves = array(erp_money_on_account_move($figures[0]));

		foreach (array('sales' => true, 'purchase' => false) as $direction => $is_sales) {
			$fold = erp_money_on_account_fold($docs, $moves, $direction);
			pg_assert_same(erp_open_deposit_credit($figures[0], $figures[1], $figures[2], $is_sales), $fold[7]['GBP']['amount'] ?? 0, $what . ', ' . $direction);
		}
	}
}

// Both sort a row into the same currency, with currencies on and off.
function test_erp_money_on_account_reads_a_rows_currency_as_the_invoice_screen()
{
	$db = new PDO('sqlite::memory:');

	foreach (array(array('GBP', 1), array('EUR', 0.86), array('EUR', 1), array('USD', 0.79)) as $row) {
		foreach (array(true, false) as $fx_on) {
			$code = erp_fx_money_currency(array('currency' => $row[0], 'exchange_rate' => $row[1]), $fx_on);
			$base = erp_base_currency();

			foreach (array('GBP', 'EUR', 'USD', $base) as $asked) {
				$taken = $db->query("SELECT " . erp_open_deposit_currency_sql('t', $asked, $base, $fx_on)
					. " FROM (SELECT '" . $row[0] . "' AS currency, " . $row[1] . " AS exchange_rate) t")->fetchColumn();
				pg_assert_same($code === $asked, (int) $taken === 1, implode(' ', $row) . ' asked as ' . $asked . ($fx_on ? '' : ', currencies off'));
			}
		}
	}
}

// The dashboard's overdue list: an account that paid everything without the
// receipt being matched stands there with the money it holds.
function test_erp_money_on_account_is_named_on_the_dashboard_overdue_list()
{
	$docs = array(erp_money_on_account_doc(20000), erp_money_on_account_doc(7000, 'GBP', 'purchase'));
	$held = array(7 => array('GBP' => array('amount' => 15000, 'amount_base' => 15000)));
	$summary = erp_aging_summary_fold($docs, $held, 'sales', 5);

	pg_assert_same(20000, $summary['overdue_base'], 'the total is not lowered');
	pg_assert_same(1, $summary['count'], 'the other direction is left out');
	pg_assert_same(20000, $summary['top'][7]['total'], 'the account line keeps what is overdue');
	pg_assert_same(15000, $summary['top'][7]['unallocated'], 'and names the money it holds');
}
