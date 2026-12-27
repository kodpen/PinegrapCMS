<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for money an ERP account holds that no document has taken, as the
 * account is told of it and as the late payment fee weighs it
 * (includes/erp/held_money.php, includes/erp/late_fee.php).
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

function erp_held_money_test_move($day, $position, $currency = 'GBP')
{
	return array('day' => $day, 'currency' => $currency, 'at_par' => ($currency === 'GBP') ? '1' : '0', 'position' => (string) $position);
}

function erp_held_money_test_doc($id, $day, $total, $currency = 'GBP', $direction = 'sales')
{
	return array('id' => (string) $id, 'direction' => $direction, 'currency' => $currency,
		'exchange_rate' => ($currency === 'GBP') ? '1.00000000' : '0.86000000', 'issue_date' => $day, 'grand_total' => (string) $total);
}

function erp_held_money_test_credit($id, $day, $amount)
{
	return array('invoice_id' => (string) $id, 'day' => $day, 'amount' => (string) $amount);
}

function erp_held_money_test_days($moves, $docs, $credits = array())
{
	return erp_held_money_days($moves, $docs, $credits, 'GBP', true);
}

// An invoice as the late fee reads it.
function erp_held_money_test_invoice($id, $due, $total, $reductions = array(), $currency = 'GBP')
{
	return array('id' => $id, 'full_number' => 'INV-' . $id, 'currency' => $currency,
		'exchange_rate' => ($currency === 'GBP') ? '1.00000000' : '0.86000000',
		'grand_total' => $total, 'grand_total_base' => $total, 'effective_due' => $due, 'reductions' => $reductions);
}

// The fee at 3% a month to the end of January 2026, after the money.
function erp_held_money_test_fee($invoices, $days, $after = '', $as_of = '2026-01-31')
{
	return erp_late_fee_lines(erp_held_money_cover($invoices, $days, 'GBP', true), $after, $as_of, 3);
}

// Money received and matched to nothing is held from its own day.
function test_erp_held_money_days_from_the_day_it_came_in()
{
	$docs = array(erp_held_money_test_doc(1, '2025-12-01', 30000));
	$moves = array(erp_held_money_test_move('2025-12-01', 30000), erp_held_money_test_move('2026-01-11', -30000));

	pg_assert_same(array('2026-01-11' => array('GBP' => 30000)), erp_held_money_test_days($moves, $docs), 'held');
	pg_assert_same(array(), erp_held_money_test_days($moves, $docs, array(erp_held_money_test_credit(1, '2026-01-11', 30000))), 'matched: nothing held');
}

// Money given back is held for the days it was there only.
function test_erp_held_money_days_end_when_it_is_given_back()
{
	$days = erp_held_money_test_days(array(
		erp_held_money_test_move('2025-12-01', 30000),
		erp_held_money_test_move('2026-01-11', -30000),
		erp_held_money_test_move('2026-01-21', 10000),
		erp_held_money_test_move('2026-01-25', 20000),
	), array(erp_held_money_test_doc(1, '2025-12-01', 30000)));

	pg_assert_same(array('2026-01-11' => array('GBP' => 30000), '2026-01-21' => array('GBP' => 20000), '2026-01-25' => array()), $days);
}

// A debt written without a document takes the money first.
function test_erp_held_money_days_leave_an_opening_debt_out()
{
	pg_assert_same(array('2026-01-15' => array('GBP' => 5000)), erp_held_money_test_days(array(
		erp_held_money_test_move('2025-01-01', 20000),
		erp_held_money_test_move('2025-12-01', 30000),
		erp_held_money_test_move('2026-01-11', -20000),
		erp_held_money_test_move('2026-01-15', -5000),
	), array(erp_held_money_test_doc(1, '2025-12-01', 30000))));
}

// On every day the figure is the one erp_aging_unallocated_fold() gives.
function test_erp_held_money_days_agree_with_the_aging_report()
{
	mt_srand(19575);

	for ($round = 0; $round < 40; $round++) {
		$docs = $moves = $credits = array();

		for ($id = 1; $id <= 6; $id++) {
			$currency = mt_rand(0, 2) ? 'GBP' : 'EUR';
			$purchase = (mt_rand(0, 4) === 0);
			$day = sprintf('2026-01-%02d', mt_rand(1, 20));
			$total = mt_rand(1, 50) * 1000;
			$docs[] = erp_held_money_test_doc($id, $day, $total, $currency, $purchase ? 'purchase' : 'sales');
			$moves[] = erp_held_money_test_move($day, $purchase ? -$total : $total, $currency);

			$paid = sprintf('2026-01-%02d', mt_rand(1, 28));
			$amount = mt_rand(1, 60) * 1000;
			$moves[] = erp_held_money_test_move($paid, $purchase ? $amount : -$amount, $currency);
			if (mt_rand(0, 1)) $credits[] = erp_held_money_test_credit($id, $paid, min($amount, $total));
		}

		$days = erp_held_money_test_days($moves, $docs, $credits);
		$held = array();

		for ($d = 1; $d <= 31; $d++) {
			$day = sprintf('2026-01-%02d', $d);
			$held = $days[$day] ?? $held;
			$open_rows = $day_moves = array();

			foreach ($docs as $doc) {
				if ($doc['issue_date'] > $day) continue;
				$open = (int) $doc['grand_total'];
				foreach ($credits as $credit) {
					if (($credit['invoice_id'] === $doc['id']) && ($credit['day'] <= $day)) $open -= (int) $credit['amount'];
				}
				if ($open > 0) $open_rows[] = array('account_id' => 7, 'open' => $open) + $doc;
			}
			foreach ($moves as $move) {
				if ($move['day'] <= $day) $day_moves[] = $move + array('account_id' => 7, 'money' => 0, 'money_base' => 0, 'side' => 0, 'side_base' => 0);
			}

			$fold = erp_aging_unallocated_fold($open_rows, 'sales', $day_moves, 'GBP', true);
			$expected = array_map(function ($money) { return $money['amount']; }, $fold[7] ?? array());
			ksort($expected);
			$got = $held;
			ksort($got);
			pg_assert_same($expected, $got, 'round ' . $round . ', ' . $day);
		}
	}
}

// 300.00 overdue since 1 January; the money came on the 11th.
function test_erp_held_money_stops_the_late_fee()
{
	$invoices = array(erp_held_money_test_invoice(1, '2026-01-01', 30000));

	pg_assert_same(900, erp_held_money_test_fee($invoices, array())['total'], 'no money: thirty days');

	$fee = erp_held_money_test_fee($invoices, array('2026-01-11' => array('GBP' => 30000)));
	pg_assert_same(array(300, 10), array($fee['total'], $fee['lines'][0]['days']), 'as much as the debt: ten days');

	pg_assert_same(300, erp_held_money_test_fee($invoices, array('2026-01-11' => array('GBP' => 90000)))['total'], 'more than the debt');
	pg_assert_same(700, erp_held_money_test_fee($invoices, array('2026-01-11' => array('GBP' => 10000)))['total'], 'a third of it: twenty days on 200.00');
	pg_assert_same(array(), erp_held_money_test_fee($invoices, array('2025-12-20' => array('GBP' => 30000)))['lines'], 'there before the due date');
}

// The same money matched to the invoice gives the same fee.
function test_erp_held_money_costs_what_a_matched_receipt_costs()
{
	$matched = array(erp_held_money_test_invoice(1, '2026-01-01', 30000, array(array('date' => '2026-01-11', 'amount' => 10000))));
	$held = array(erp_held_money_test_invoice(1, '2026-01-01', 30000));

	pg_assert_same(erp_held_money_test_fee($matched, array()), erp_held_money_test_fee($held, array('2026-01-11' => array('GBP' => 10000))));
}

// The invoice due first is covered first, the rest goes to the next one.
function test_erp_held_money_covers_the_oldest_first()
{
	$fee = erp_held_money_test_fee(array(
		erp_held_money_test_invoice(1, '2026-01-01', 20000),
		erp_held_money_test_invoice(2, '2026-01-11', 20000),
	), array('2026-01-01' => array('GBP' => 30000)));

	pg_assert_same(array(array(2, 20, 200)), array_map(function ($line) {
		return array($line['invoice_id'], $line['days'], $line['fee']);
	}, $fee['lines']), 'the second owes 100.00 for twenty days');
}

// Given back, the money covers nothing from that day on; the covered days stay out.
function test_erp_held_money_gone_starts_the_fee_again()
{
	$fee = erp_held_money_test_fee(array(erp_held_money_test_invoice(1, '2026-01-01', 30000)),
		array('2026-01-01' => array('GBP' => 30000), '2026-01-21' => array()));

	pg_assert_same(array(300, 10), array($fee['total'], $fee['lines'][0]['days']), 'ten days, none of the covered ones');
}

// Paid by a receipt of its own while money is held: the cover moves on.
function test_erp_held_money_moves_to_the_next_invoice()
{
	$fee = erp_held_money_test_fee(array(
		erp_held_money_test_invoice(1, '2026-01-01', 30000, array(array('date' => '2026-01-16', 'amount' => 30000))),
		erp_held_money_test_invoice(2, '2026-01-01', 30000),
	), array('2026-01-01' => array('GBP' => 30000)));

	pg_assert_same(array(array(2, 15, 450)), array_map(function ($line) {
		return array($line['invoice_id'], $line['days'], $line['fee']);
	}, $fee['lines']), 'the second runs until the first is paid');
}

// Euros cover no pounds.
function test_erp_held_money_covers_its_own_currency_only()
{
	$days = array('2026-01-01' => array('EUR' => 90000));

	pg_assert_same(900, erp_held_money_test_fee(array(erp_held_money_test_invoice(1, '2026-01-01', 30000)), $days)['total'], 'a debt in pounds');
	pg_assert_same(0, erp_held_money_test_fee(array(erp_held_money_test_invoice(1, '2026-01-01', 30000, array(), 'EUR')), $days)['total'], 'a debt in euros');
}

// Days an issued fee charged are not opened again by what the money does later.
function test_erp_held_money_charges_no_day_twice()
{
	$invoices = array(erp_held_money_test_invoice(1, '2026-01-01', 30000), erp_held_money_test_invoice(2, '2026-01-01', 30000));
	$held = array('2026-01-11' => array('GBP' => 30000));

	// Held: the first is covered from the 11th, the second runs on.
	$first = erp_held_money_test_fee($invoices, $held, '', '2026-01-21');
	pg_assert_same(900, $first['total'], 'to the 21st: 10 days on 600.00, 10 on 300.00');

	// Matched by hand to the second, dated the 11th: ten days are left to charge.
	$invoices[1]['reductions'][] = array('date' => '2026-01-11', 'amount' => 30000);
	$next = erp_held_money_test_fee($invoices, array(), '2026-01-21');
	pg_assert_same(array(array(1, 10, 300)), array_map(function ($line) {
		return array($line['invoice_id'], $line['days'], $line['fee']);
	}, $next['lines']), 'the first, after the 21st only');
}

function test_erp_held_money_rows_name_each_currency()
{
	$doc = function ($open, $currency, $direction = 'sales') {
		return array('account_id' => 7, 'direction' => $direction, 'currency' => $currency, 'exchange_rate' => '1', 'open' => $open);
	};

	pg_assert_same(array(
		array('currency' => 'GBP', 'held' => 30000, 'own' => 0, 'later' => 0, 'open' => 80000, 'left' => 50000),
		array('currency' => 'EUR', 'held' => 9000, 'own' => 0, 'later' => 0, 'open' => 0, 'left' => 0),
	), erp_held_money_rows(
		array($doc(50000, 'GBP'), $doc(30000, 'GBP'), $doc(70000, 'GBP', 'purchase')),
		array(7 => array('GBP' => array('amount' => 30000), 'EUR' => array('amount' => 9000)), 8 => array('GBP' => array('amount' => 1))),
		7, 'sales', 'GBP', true
	));
}

// A widget saved before the token gets the note; one that has it is left alone.
function test_erp_held_money_note_in_a_saved_widget()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

	$list = array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'has_documents')), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array())));
	$head = array('type' => 'content', 'props' => array('text' => 'My Invoices'), 'children' => array());
	$tree = array('type' => 'root', 'children' => array(array('type' => 'container', 'props' => array(), 'children' => array($head, $list))));

	$noted = _pg_acct_invoices_held_note($tree);
	$kids = $noted['children'][0]['children'];
	pg_assert_same(3, count($kids), 'one element more');
	pg_assert_same(array('text' => '__held_money', 'eo_visible_if' => 'has_held_money'), $kids[1]['props']['_bindings'], 'above the documents');
	pg_assert_same($list, $kids[2], 'the documents as they were');
	pg_assert_same($noted, _pg_acct_invoices_held_note($noted), 'a tree that has it');

	$bare = _pg_acct_invoices_held_note(array('type' => 'root', 'children' => array($head)));
	pg_assert_same('__held_money', $bare['children'][1]['props']['_bindings']['text'], 'without a list: at the end');
}

// The API gives the money and what it took off, in the answer, its schema and
// the dry run of the fee's draft.
function test_erp_held_money_in_the_api()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');

	// unallocated once more: the dashboard's overdue list declares it too.
	foreach (array('unallocated' => 4, 'unallocated_off' => 3) as $field => $times) {
		pg_assert_same($times, substr_count($api, "'" . $field . "' =>"), $field);
	}
}

// Two invoices of 300.00 due 1 January. The first one's order was paid on the
// 6th and its receipt lies on the account since the 11th, matched to nothing:
// it is that payment, not money for the second invoice.
function test_erp_held_money_of_a_paid_order_covers_no_other_invoice()
{
	$docs = array(array('order_id' => 5) + erp_held_money_test_doc(1, '2025-12-01', 30000), array('order_id' => 0) + erp_held_money_test_doc(2, '2025-12-01', 30000));
	$moves = array(erp_held_money_test_move('2025-12-01', 60000), erp_held_money_test_move('2026-01-11', -30000));
	$orders = array(array('id' => '5', 'paid_at' => (string) mktime(12, 0, 0, 1, 6, 2026), 'gift_card_short' => '0'));
	$fee = function ($orders) use ($docs, $moves) {
		$invoices = array(array('order_id' => 5) + erp_held_money_test_invoice(1, '2026-01-01', 30000), array('order_id' => 0) + erp_held_money_test_invoice(2, '2026-01-01', 30000));
		$days = erp_held_money_test_days($moves, $docs, erp_held_money_paid_credits($docs, $orders, '2026-01-31'));

		return array_column(erp_held_money_test_fee(erp_late_fee_order_facts($invoices, $orders, array()), $days)['lines'], 'days', 'invoice_id');
	};

	pg_assert_same(array(1 => 10, 2 => 30), $fee(array()), 'no order is paid: the money covers the one due first');
	pg_assert_same(array(1 => 5, 2 => 30), $fee($orders), 'the first stops with its payment, the second runs on');
	pg_assert_same(array(), erp_held_money_paid_credits($docs, $orders, '2026-01-05'), 'not paid yet on that day');
}

// An invoice that earns no fee yet, as its order is paid at the door and on
// its way, takes no share of the held money; from its delivery on it does.
function test_erp_held_money_passes_an_order_on_its_way()
{
	$invoices = array(array('order_id' => 5) + erp_held_money_test_invoice(1, '2026-01-01', 30000), array('order_id' => 0) + erp_held_money_test_invoice(2, '2026-01-01', 30000));
	$fee = function ($owed_from) use ($invoices) {
		return array_column(erp_held_money_test_fee(erp_late_fee_order_facts($invoices, array(array('id' => '5', 'paid_at' => '0')), $owed_from),
			array('2026-01-01' => array('GBP' => 30000)))['lines'], 'days', 'invoice_id');
	};

	pg_assert_same(array(2 => 30), $fee(array()), 'an order like any other takes the money first');
	pg_assert_same(array(), $fee(array(5 => '2026-03-31')), 'on its way: the money covers the other one');
	pg_assert_same(array(2 => 10), $fee(array(5 => '2026-01-21')), 'delivered on the 21st: from then on it is covered first');
}
