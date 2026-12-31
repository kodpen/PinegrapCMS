<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One account has one overdue sum wherever it is read: the aging report, My
 * Invoices, the menu's count, the Workspace's amount, the dashboard's Next up
 * card and the warning on an order, with the open lines of its opening balance in it. The real queries
 * run on SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/erp_opening_lines_world.php');

// Runs $rows, which plants the books, and answers $read, a list of values.
function erp_opening_lines_overdue_test_run($rows, $read)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(erp_opening_lines_world_code()
		. "\n" . $rows . "\n" . 'echo json_encode(array(' . $read . '));');
}

function erp_opening_lines_overdue_test_is($expected, $rows, $read, $message)
{
	$run = erp_opening_lines_overdue_test_run($rows, $read);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here, or it has no SQLite');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

function erp_opening_lines_overdue_test_all($figure)
{
	return array_fill_keys(array('aging', 'my account', 'my invoices', 'menu and workspace', 'next up card', 'order'), $figure);
}

// 1,000.00 late, 500.00 of which 200.00 is paid late, 700.00 paid, 900.00 due
// in ten days and an invoice of 250.00 late: 1,550.00 in three documents.
function test_erp_opening_lines_overdue_is_one_sum_everywhere()
{
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('3 155000'), 'erp_aging.php?direction=sales'), '
		line(7, "A-1", 40, 100000);
		pay(7, line(7, "A-2", 20, 50000), 20000);
		pay(7, line(7, "A-3", 30, 70000), 70000);
		line(7, "A-4", -10, 90000);
		invoice(1, 7, 15, 25000);
	', 'overdue(7), pg_erp_overdue_list_url()', 'the open part of what is past due');
}

// A payment dated tomorrow has paid nothing yet, and a euro line counts at the
// rate it was booked at.
function test_erp_opening_lines_overdue_by_day_and_rate()
{
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('1 5000000')), '
		pay(9, line(9, "E-1", 3, 100000, array("currency" => "EUR", "exchange_rate" => 50, "amount_base" => 5000000)), 100000, -1);
	', 'overdue(9)', 'nothing is paid today');
}

// What the account was owed for before the lines: a line of the other side is
// no sale, and one due today is not late.
function test_erp_opening_lines_overdue_leaves_out_what_is_not_late()
{
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('0 0'), 'erp_invoices.php?filter=overdue&direction=sales'), '
		line(7, "A-1", 0, 100000);
		line(7, "S-1", 40, 30000, array("direction" => "credit"));
	', 'overdue(7), pg_erp_overdue_list_url()', 'nothing is overdue');
}

// An opening in one amount has no due date: the invoice alone is late, before
// the software update has run and after it.
function test_erp_opening_lines_overdue_one_amount_stays()
{
	$rows = 'entry(8, "opening", "debit", 100000); invoice(1, 8, 15, 25000);';

	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('1 25000'), 1), $rows, 'overdue(8), count(erp_storefront_documents(8))', 'one amount');
	erp_opening_lines_overdue_test_is(array(erp_opening_lines_overdue_test_all('1 25000')), $rows . '$ready = false;', 'overdue(8)', 'before the update');
}

// Money on the account that no document has taken covers the lira line whole
// and nothing of the euro one, so an order's warning names that one alone; the
// other readers say what is open.
function test_erp_opening_lines_overdue_order_leaves_out_what_the_money_covers()
{
	erp_opening_lines_overdue_test_is(array(array(array('E-1')), '2 5030000'), '
		line(7, "A-1", 40, 30000);
		line(7, "E-1", 20, 100000, array("currency" => "EUR", "exchange_rate" => 50, "amount_base" => 5000000));
		pay(7, 0, 30000);
	', 'array_map(function ($rows) { return array_column($rows, "full_number"); }, array_values(erp_overdue_accounts(array(7)))), overdue(7)["my account"]', 'only one line is asked for');
}

// The letter's sentence: 300.00 held against 800.00 of old documents and an
// invoice of 250.00 leaves 750.00, the ledger's own balance.
function test_erp_opening_lines_overdue_held_money_adds_up_to_the_balance()
{
	erp_opening_lines_overdue_test_is(array(array(30000, 105000, 75000), 75000), '
		line(7, "A-1", 40, 30000);
		line(7, "A-2", -20, 50000);
		invoice(1, 7, 15, 25000);
		pay(7, 0, 30000);
		$held = erp_held_money(7, date("Y-m-d"))[0];
	', 'array($held["held"], $held["open"], $held["left"]), erp_storefront_account_figures(7)["balance"]', 'the figures of the letter');
}

// My Invoices names the open line with its number and dates, newest document
// first, keeps to its limit and counts what it does not list.
function test_erp_opening_lines_overdue_my_invoices_lists_the_line()
{
	erp_opening_lines_overdue_test_is(array(
		array('INV-1 overdue 25000', 'A-2 overdue 30000', 'A-1 open 100000'),
		array(2, 3),
		true,
	), '
		$late = line(7, "A-2", 20, 50000);
		pay(7, $late, 20000);
		line(7, "A-1", -10, 100000, array("opening_date" => day(90)));
		pay(7, line(7, "A-3", 30, 70000), 70000);
		invoice(1, 7, 15, 25000);
		$all = erp_storefront_documents(7);
	', 'array_map(function ($row) { return $row["full_number"] . " " . $row["state"] . " " . $row["open"]; }, $all),
		array(count(erp_storefront_documents(7, 2)), erp_storefront_document_count(7, 2, 2)), $all[1]["id"] === -$late && $all[1]["opening"] && $all[1]["booked_on"] === day(60)', 'the documents behind the sum');
}

// 100.00 of an old document is due before an invoice of 200.00, and 100.00
// came in 30 days ago without being put on either. It pays the oldest first, as
// the reminders say, so the fee is the one of a receipt put on the line.
function test_erp_opening_lines_overdue_late_fee_leaves_the_money_to_the_older_line()
{
	erp_opening_lines_overdue_test_is(array(array('INV-1', 40, 20000), array('INV-1', 40, 20000), array('INV-1', 40, 12500)), '
		$code = preg_replace("/^<\?php/", "", (string) file_get_contents($pg_dir . "/includes/erp/late_fee.php"));
		eval($code);
		$line = line(7, "A-1", 60, 10000);
		$sale = array("id" => 1, "full_number" => "INV-1", "currency" => "TRY", "exchange_rate" => 1, "grand_total" => 20000, "grand_total_base" => 20000, "effective_due" => day(40), "reductions" => array());
		$fee = function ($account, $days) use ($sale) {
			$lines = erp_late_fee_lines(erp_late_fee_covered(array($sale), erp_opening_lines_owed($account, day(0)), $days, "TRY", true), "", day(0), 2)["lines"];
			return array($lines[0]["full_number"], $lines[0]["days"], $lines[0]["average"]) + array_slice($lines, 1);
		};
		$untied = $fee(7, array(day(30) => array("TRY" => 10000)));
		pay(7, $line, 10000, 30);
		$tied = $fee(7, array());
	', '$untied, $tied, $fee(8, array(day(30) => array("TRY" => 10000)))', 'an account without lines is covered as before');
}

// Money that was there before the books started covers an invoice until then.
function test_erp_opening_lines_overdue_late_fee_line_owes_from_the_opening_day()
{
	erp_opening_lines_overdue_test_is(array(array(-10000, 10000, 4000), array('B-1')), '
		$a = line(7, "A-1", 90, 10000);
		pay(7, $a, 4000, 5);
		line(7, "A-2", -5, 7000);
		line(7, "A-3", 20, 7000, array("direction" => "credit"));
		line(8, "B-1", 3, 500);
		$owed = erp_opening_lines_owed(7, day(0));
		$sums = array();
		foreach ($owed[0]["reductions"] as $part) { $sums[$part["date"]] = $part["amount"]; }
	', 'array($sums["1000-01-01"] * -1, -$sums[day(60)], $sums[day(5)]), array_column(erp_opening_lines_owed(8, day(0)), "full_number")', 'its days');
}

// A refused allocation is named by the number of the account's own line.
function test_erp_opening_lines_overdue_number_of_a_line()
{
	erp_opening_lines_overdue_test_is(array('A-1', ''), '
		$id = line(7, "A-1", -5, 10000);
	', 'erp_opening_line_number($id, 7), erp_opening_line_number($id, 8)', 'its number');
}

// The invoice list shows no line, so a dashboard figure that counts one opens
// the aging report.
function test_erp_opening_lines_overdue_figures_open_a_list_that_shows_them()
{
	erp_opening_lines_overdue_test_is(array('list', 'erp_aging.php?direction=sales', 'erp_aging.php?direction=sales', 'list'), '
		line(7, "A-1", -5, 10000);
		line(7, "A-2", 40, 10000, array("direction" => "credit"));
		invoice(1, 7, 40, 25000);
		$rows = erp_opening_lines_joined(erp_aging_invoices("", day(0)), day(0));
	', 'erp_opening_lines_list_url($rows, "d31_60", "list"), erp_opening_lines_list_url($rows, "current", "list"), erp_opening_lines_list_url($rows, "due_soon", "list"), erp_opening_lines_list_url(array(), "current", "list")', 'the lists');
}
