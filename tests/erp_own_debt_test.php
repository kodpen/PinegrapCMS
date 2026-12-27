<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the firm owes an account on due purchase invoices
 * (includes/erp/own_debt.php): it covers the same account's overdue sales
 * after the money held, in the reminders, the late payment fee, the letter
 * and the aging report.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/held_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The words, where a sum reads as its minor units and its currency.
function erp_own_debt_test_words($expression, $of)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_ERP_ENTRY", true); define("BASE_CURRENCY_CODE", "GBP");
		function lang($text) { $out = $text["string"] ?? $text; foreach ((array) ($text["vars"] ?? array()) as $i => $value) { $out = str_replace("{var:" . ($i + 1) . "}", (string) $value, $out); } return $out; }
		function erp_money_out_currency($amount, $code) { return "[" . $amount . " " . $code . "]"; }
		require $pg_dir . "/includes/erp/held_money.php";
		foreach (array("notify" => "erp_overdue_money_line_text", "reconciliation" => "erp_reconciliation_later_texts") as $file => $name) {
			$code = file_get_contents($pg_dir . "/includes/erp/" . $file . ".php"); $from = strpos($code, "function " . $name . "("); eval(substr($code, $from, strpos($code, "\n}\n", $from) - $from + 2));
		}
		$of = ' . var_export($of, true) . '; echo json_encode(' . $expression . ');');
}

// An open document as erp_aging_invoices() gives it, days past its due date.
function erp_own_debt_test_doc($id, $direction, $open, $days, $currency = 'GBP', $account_id = 7)
{
	return array('id' => (string) $id, 'direction' => $direction, 'account_id' => (string) $account_id, 'title' => 'Mill & Sons', 'full_number' => (($direction === 'sales') ? 'S-' : 'P-') . $id,
		'currency' => $currency, 'exchange_rate' => ($currency === 'GBP') ? '1.25000000' : '0.86000000', 'open' => $open, 'open_base' => ($currency === 'GBP') ? $open : (int) round($open * 0.86),
		'days' => $days, 'bucket' => ($days > 0) ? 'd1_30' : 'current', 'on_road' => 0);
}

function erp_own_debt_test_fold($rows, $ahead = array())
{
	return erp_own_debt_fold($rows, $ahead ? array(7 => array('GBP' => array('amount' => $ahead[0], 'amount_base' => $ahead[0]))) : array(), 'GBP', true);
}

function test_erp_own_debt_is_what_is_due_by_currency()
{
	$rows = array(erp_own_debt_test_doc(1, 'purchase', 20000, 10), erp_own_debt_test_doc(2, 'purchase', 5000, 0), erp_own_debt_test_doc(3, 'purchase', 9000, -1),
		erp_own_debt_test_doc(4, 'purchase', 10000, 3, 'EUR'), erp_own_debt_test_doc(5, 'purchase', 7000, -20, 'USD'), erp_own_debt_test_doc(6, 'sales', 50000, 40));
	$debt = erp_own_debt_test_fold($rows);

	pg_assert_same(array(25000, 25000, 9000, array('P-1', 'P-2')), array($debt[7]['GBP']['amount'], $debt[7]['GBP']['amount_base'], $debt[7]['GBP']['later'], array_column($debt[7]['GBP']['invoices'], 'number')), 'due today is due; tomorrow is not');
	pg_assert_same(array(10000, 8600, 0), array($debt[7]['EUR']['amount'], $debt[7]['EUR']['amount_base'], $debt[7]['EUR']['later']));
	pg_assert_same(false, isset($debt[7]['USD']), 'nothing due in dollars');

	$ahead = erp_own_debt_test_fold($rows, array(22000));
	pg_assert_same(array(3000, 9000, array(array('id' => 2, 'number' => 'P-2', 'amount' => 3000))), array($ahead[7]['GBP']['amount'], $ahead[7]['GBP']['later'], $ahead[7]['GBP']['invoices']), 'what was paid ahead is no debt');
	pg_assert_same(false, isset(erp_own_debt_test_fold($rows, array(26000))[7]['GBP']), 'all that is due was paid ahead');
}

// The reminder: the money first, then the due invoices, the oldest first.
function test_erp_own_debt_covers_a_reminder_after_the_money()
{
	$doc = function ($id, $open, $phase = 'new') {
		return array('phase' => $phase) + erp_own_debt_test_doc($id, 'sales', $open, 20);
	};
	$own = erp_own_debt_test_fold(array(erp_own_debt_test_doc(1, 'purchase', 10000, 10), erp_own_debt_test_doc(2, 'purchase', 5000, 2), erp_own_debt_test_doc(3, 'purchase', 90000, -5)));
	$held = array(7 => array('GBP' => array('amount' => 4000, 'amount_base' => 4000)));
	$ids = function ($sorted) {
		return array_map(function ($rows) { return array_column($rows, 'id'); }, array_filter($sorted));
	};

	$sorted = erp_overdue_notify_sort(array($doc(11, 8000), $doc(12, 11000)), $held, $own);
	pg_assert_same(array('covered' => array('11', '12')), $ids($sorted), '40.00 held and 150.00 owed cover 190.00');
	pg_assert_same(array(array(4000, array('P-1')), array(0, array('P-1', 'P-2'))), array_map(function ($row) {
		return array($row['money_used'], array_column($row['covered_by'], 'number'));
	}, $sorted['covered']), 'and each says by what');

	$sorted = erp_overdue_notify_sort(array($doc(11, 8000), $doc(12, 11001)), $held, $own);
	pg_assert_same(array('new' => array('11', '12')), $ids($sorted), 'a penny short: both are asked for');
	pg_assert_same(array(array('currency' => 'GBP', 'held' => 4000, 'own' => 15000, 'left' => 1)), erp_overdue_money_lines($sorted['new']));
	pg_assert_same(array('new' => array('11', '12')), $ids(erp_overdue_notify_sort(array($doc(11, 8000), $doc(12, 11000)), $held)), 'the purchase paid or cancelled: new again, as nothing was stamped');
	pg_assert_same(array('covered' => array('11')), $ids(erp_overdue_notify_sort(array($doc(11, 8000, 'known')), array(), $own)), 'one announced before');
	pg_assert_same(array(), erp_overdue_notify_sort(array($doc(11, 4000)), $held, $own)['covered'][0]['covered_by'], 'the money alone covers it: no purchase is named');

	$euro = array('phase' => 'new') + erp_own_debt_test_doc(13, 'sales', 100, 20, 'EUR');
	pg_assert_same(array('new' => array('13')), $ids(erp_overdue_notify_sort(array($euro), array(), $own)), 'pounds cover no euros');
}

function test_erp_own_debt_is_named_in_the_mail_and_the_digest()
{
	$own = erp_own_debt_test_fold(array(erp_own_debt_test_doc(1, 'purchase', 10000, 10)));
	$row = array('phase' => 'new', 'notified_at' => 0) + erp_own_debt_test_doc(11, 'sales', 30000, 20);
	$line = erp_overdue_money_lines(erp_overdue_notify_sort(array($row), array(), $own)['new'])[0];
	pg_assert_same(array(10000, 20000), array($line['own'], $line['left']));

	$held = array(7 => array('GBP' => array('amount' => 5000, 'amount_base' => 5000)));
	$both = erp_overdue_money_lines(erp_overdue_notify_sort(array($row), $held, $own)['new'])[0];
	$words = erp_own_debt_test_words('array(erp_overdue_money_line_text($of[0]), erp_overdue_money_line_text($of[1]), erp_own_debt_staff_texts($of[2]))', array($line, $both, $own[7]));

	if ($words === null) {
		return;
	}

	pg_assert_same('We owe you [10000 GBP] on your invoices that are due. Set against the oldest document first, that leaves [20000 GBP] to pay on the documents above.', $words[0], 'the sum alone, no number of an invoice');
	pg_assert_contains('holds [5000 GBP] that is not yet matched to a document, and we owe you [10000 GBP]', $words[1]);
	pg_assert_contains('leave [15000 GBP] to pay', $words[1]);
	pg_assert_same(array('You owe this account [10000 GBP] on due purchase invoices (P-1).'), $words[2], 'the staff read which invoice');
}

// The letter's figures add up with a pencil: the open invoices less the money
// held, the debt due and the debt not due yet are the balance.
function test_erp_own_debt_in_the_letter_adds_up_to_the_balance()
{
	$rows = array(erp_own_debt_test_doc(11, 'sales', 60000, 20), erp_own_debt_test_doc(12, 'sales', 40000, -10), erp_own_debt_test_doc(1, 'purchase', 25000, 10), erp_own_debt_test_doc(2, 'purchase', 15000, -10));
	$balance = 60000 + 40000 - 25000 - 15000 - 5000;
	$held = erp_held_money_rows($rows, array(7 => array('GBP' => array('amount' => 5000, 'amount_base' => 5000))), 7, 'sales', 'GBP', true, erp_own_debt_test_fold($rows)[7]);

	pg_assert_same(array(array('currency' => 'GBP', 'held' => 5000, 'own' => 25000, 'later' => 15000, 'open' => 100000, 'left' => 70000)), $held);
	pg_assert_same($balance, $held[0]['open'] - $held[0]['held'] - $held[0]['own'] - $held[0]['later']);
	pg_assert_same($balance, $held[0]['left'] - $held[0]['later'], 'left to pay less what is not due yet');

	$debt_alone = erp_held_money_rows($rows, array(), 7, 'sales', 'GBP', true, erp_own_debt_test_fold($rows)[7]);
	$words = erp_own_debt_test_words('array(array_merge(erp_held_money_texts($of[0]), erp_reconciliation_later_texts($of[0])), erp_held_money_texts($of[1]))', array($held, $debt_alone));

	if ($words !== null) {
		pg_assert_same(array(
			'Your account holds [5000 GBP] that is not yet matched to an invoice, and we owe you [25000 GBP] on your invoices that are due. Your open invoices come to [100000 GBP]; after both [70000 GBP] is left to pay.',
			'Please let us know what this money is for.',
			'The balance also counts [15000 GBP] we owe you on invoices that are not due yet.',
		), $words[0]);
		pg_assert_same(array('We owe you [25000 GBP] on your invoices that are due. Your open invoices come to [100000 GBP]; after our debt [75000 GBP] is left to pay.'), $words[1], 'no money held: nobody is asked what it is for');
	}

	pg_assert_same(array(), erp_held_money_rows($rows, array(), 7, 'sales', 'GBP', true, array('EUR' => array('amount' => 100, 'later' => 0))), 'a debt in a currency nothing is open in');
}

// The late payment fee, day by day: 3% a month on 1,000.00 due on 1 January.
function erp_own_debt_test_fee($docs, $moves, $credits = array())
{
	$sales = array('id' => 11, 'direction' => 'sales', 'currency' => 'GBP', 'exchange_rate' => 1, 'issue_date' => '2025-12-01', 'effective_due' => '2026-01-01', 'grand_total' => 100000);
	$sums = erp_held_money_day_sums(array_merge(array(array('day' => '2025-12-01', 'currency' => 'GBP', 'at_par' => 1, 'position' => 100000)), $moves), array_merge(array($sales), $docs), $credits, 'GBP', true);
	$invoice = array('id' => 11, 'full_number' => 'S-11', 'currency' => 'GBP', 'exchange_rate' => 1, 'grand_total' => 100000, 'grand_total_base' => 100000, 'effective_due' => '2026-01-01', 'reductions' => array());
	$covered = erp_held_money_cover(array($invoice), erp_own_debt_days_added($sums['held'], $sums['own']), 'GBP', true);

	return array('own' => $sums['own'], 'fee' => erp_late_fee_lines($covered, '', '2026-01-31', 3)['total']);
}

function test_erp_own_debt_stops_the_late_fee_while_it_is_due()
{
	$purchase = array('id' => 1, 'direction' => 'purchase', 'currency' => 'GBP', 'exchange_rate' => 1, 'issue_date' => '2025-12-10', 'effective_due' => '2026-01-11', 'grand_total' => 100000);
	$booked = array('day' => '2025-12-10', 'currency' => 'GBP', 'at_par' => 1, 'position' => -100000);
	$paid = array('day' => '2026-01-21', 'currency' => 'GBP', 'at_par' => 1, 'position' => 100000);
	$credit = array('invoice_id' => 1, 'day' => '2026-01-21', 'amount' => 100000);

	pg_assert_same(3000, erp_own_debt_test_fee(array(), array())['fee'], 'nothing owed to it: thirty days');
	pg_assert_same(array('own' => array('2026-01-11' => array('GBP' => 100000)), 'fee' => 1000), erp_own_debt_test_fee(array($purchase), array($booked)), 'ten days, until the purchase was due');
	pg_assert_same(array('own' => array('2026-01-11' => array('GBP' => 100000), '2026-01-21' => array()), 'fee' => 2000), erp_own_debt_test_fee(array($purchase), array($booked, $paid), array($credit)),
		'and ten more once it was paid: the ten between are not charged afterwards');
	pg_assert_same(2000, erp_own_debt_test_fee(array($purchase), array($booked, $paid))['fee'], 'paid without naming the invoice');

	// Cancelled on the 21st: the ledger has it and its reversal on one day.
	$gone = array('direction' => 'gone', 'gone_on' => '2026-01-21') + $purchase;
	pg_assert_same(array('own' => array('2026-01-11' => array('GBP' => 100000), '2026-01-21' => array()), 'fee' => 2000), erp_own_debt_test_fee(array($gone), array(), array($credit)), 'cancelled later: the days it stood stay covered');

	$part = array('grand_total' => 50000) + $purchase;
	pg_assert_same(2000, erp_own_debt_test_fee(array($part), array(array('position' => -50000) + $booked))['fee'], 'half of it covered from then on');
}

function test_erp_own_debt_days_are_added_day_by_day()
{
	pg_assert_same(array('2026-01-01' => array('GBP' => 10), '2026-01-05' => array('GBP' => 30, 'EUR' => 5), '2026-01-09' => array('GBP' => 20, 'EUR' => 5)),
		erp_own_debt_days_added(array('2026-01-01' => array('GBP' => 10), '2026-01-09' => array()), array('2026-01-05' => array('GBP' => 20, 'EUR' => 5))));
}

// Aging: beside the total, never off it.
function test_erp_own_debt_stands_beside_the_open_amount()
{
	$rows = array(erp_own_debt_test_doc(11, 'sales', 60000, 20), erp_own_debt_test_doc(1, 'purchase', 10000, 10, 'EUR'), erp_own_debt_test_doc(2, 'purchase', 2500, 10));
	$folded = erp_aging_by_account(array($rows[0]), array(), array(), erp_own_debt_test_fold($rows));

	pg_assert_same(array(60000, 11100, 60000, 11100), array($folded['accounts'][7]['total'], $folded['accounts'][7]['own_debt'], $folded['totals']['total'], $folded['totals']['own_debt']));
	pg_assert_same(0, erp_aging_by_account(array($rows[0]))['totals']['own_debt']);
	pg_assert_same(11100, erp_aging_summary_fold($rows, array(), 'sales', 5, array(), erp_own_debt_test_fold($rows))['top'][7]['own_debt']);
}
