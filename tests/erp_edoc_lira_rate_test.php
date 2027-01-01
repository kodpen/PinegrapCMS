<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lira rate an invoice goes to Paraşüt and İşbaşı with
 * (includes/erp/edoc/lira_rate.php): a shop whose home currency is not the
 * lira sent them the rate to its own home currency, 1 USD = 1 TRY.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_edoc_lira_rate_test_run($base, $rates, $invoices)
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/edoc_lira_rate_run.php') . ' '
		. escapeshellarg(json_encode(array('base' => $base, 'rates' => $rates, 'invoices' => $invoices))) . ' 2>&1', $said);
	$rows = json_decode(implode("\n", $said), true);
	pg_assert_true(is_array($rows), implode("\n", $said));

	return (array) $rows;
}

// A recorded rate is home units for one lira: 0.025 dollars a lira is 40
// liras a dollar; a euro of 1.10 dollars is 44 liras.
function test_erp_edoc_lira_rate_of_a_dollar_shop()
{
	$rows = erp_edoc_lira_rate_test_run('USD', array(array('2026-12-26', 'USD', 'TRY', 0.025), array('2026-12-27', 'USD', 'TRY', 0.02), array('2026-12-20', 'USD', 'TRY', 0.03)), array(
		array('currency' => 'USD', 'exchange_rate' => '1.00000000'),
		array('currency' => 'EUR', 'exchange_rate' => '1.10000000'),
		array('currency' => 'TRY', 'exchange_rate' => '0.02500000'),
		array('currency' => 'EUR', 'exchange_rate' => '1.10000000', 'exchange_rate_date' => '2026-12-22'),
	));

	pg_assert_same(array('USD', 40), $rows[0]['parasut'], 'a dollar invoice');
	pg_assert_same(array('USD', 40), $rows[0]['isbasi']);
	pg_assert_same(array('EUR', 44), $rows[1]['parasut'], 'a euro invoice');
	pg_assert_same(array('EUR', 44), $rows[1]['isbasi']);
	pg_assert_same(array('TRL', null), $rows[2]['parasut'], 'an invoice in liras carries none');
	pg_assert_same(array('TL', 1), $rows[2]['isbasi']);
	pg_assert_same(array('EUR', 36.66666667), $rows[3]['parasut'], 'the day of the invoice\'s own rate, before the issue day');
	pg_assert_same(array('EUR', 36.66666667), $rows[3]['isbasi']);

	foreach (array('parasut' => 'Paraşüt', 'isbasi' => 'İşbaşı') as $code => $name) {
		$send = $rows[1][$code . '_send'];
		pg_assert_same(array(true, 44), array($send['success'], $send['sent']), $name . ' ' . $send['error']);
		pg_assert_same(array('document (PGF2026000000009) went to ' . $name . ' at 1 EUR = 44.0000 TRY, the rate of 2026-12-26'), $send['logged'], 'the rate that went and its day are written down');
		pg_assert_same(array(), $rows[2][$code . '_send']['logged'], 'no rate, no line');
		pg_assert_contains('the rate of 2026-12-20', $rows[3][$code . '_send']['logged'][0], 'the day the lira\'s rate is of');
	}
}

// Seven days before is taken, eight is not, nor a later day's; refused
// before anything is asked of the service.
function test_erp_edoc_lira_rate_missing_or_old_is_refused()
{
	$dollar = array(array('currency' => 'USD', 'exchange_rate' => '1.00000000'));
	$week = erp_edoc_lira_rate_test_run('USD', array(array('2026-12-19', 'USD', 'TRY', 0.025)), $dollar);
	pg_assert_same(array('USD', 40), $week[0]['parasut'], 'seven days before');

	foreach (array('none' => array(), 'eight days' => array(array('2026-12-18', 'USD', 'TRY', 0.025)), 'a later day' => array(array('2026-12-27', 'USD', 'TRY', 0.025))) as $case => $rates) {
		$row = erp_edoc_lira_rate_test_run('USD', $rates, $dollar)[0];

		foreach (array('parasut', 'isbasi') as $code) {
			pg_assert_contains('no lira rate is recorded for 2026-12-26', (string) json_encode($row[$code]), $case);
			pg_assert_contains('(Store > Currencies)', $row[$code . '_send']['error'], 'says where');
			pg_assert_same(array(false, array(), array()), array($row[$code . '_send']['success'], $row[$code . '_send']['asked'], $row[$code . '_send']['logged']), $case . ': nothing leaves');
		}
	}

	$row = erp_edoc_lira_rate_test_run('USD', array(array('2026-12-26', 'USD', 'TRY', 0.025)), array(array('currency' => 'EUR', 'exchange_rate' => '0.00000000')))[0];
	pg_assert_contains('carries no exchange rate to the home currency (USD)', $row['parasut_send']['error'], 'a third currency without its own rate');
	pg_assert_same(array(), $row['parasut_send']['asked']);
}

// A rate the shop set by hand too long before is named with its day, and the
// way out is the one that works for the document at hand.
function test_erp_edoc_lira_rate_set_by_hand_says_why_and_what_to_do()
{
	$today = date('Y-m-d');
	$set_on = date('Y-m-d', strtotime($today . ' -19 days'));
	$past = date('Y-m-d', strtotime($today . ' -5 days'));
	$hand = array(array($set_on, 'USD', 'TRY', 0.025, 'store'));
	$euro = array('currency' => 'EUR', 'exchange_rate' => '1.10000000', 'issue_date' => $today, 'exchange_rate_date' => $past);
	$cases = array(
		'its day is open' => array(array('currency' => 'USD', 'exchange_rate' => '1.00000000', 'issue_date' => $today), 'in Store > Currencies on ' . $today . ' or in the 7 days before it, then send the document again'),
		'its day has passed' => array(array('currency' => 'USD', 'exchange_rate' => '1.00000000', 'issue_date' => $past), 'cancel this document and issue it again'),
		'an order in the home currency' => array(array('currency' => 'USD', 'exchange_rate' => '1.00000000', 'issue_date' => $past, 'order_id' => 5, 'order_number' => '5', 'order_date' => $past, 'order_shipment_id' => '', 'order_parasut_invoice_id' => ''), 'cancel this document and issue it again'),
		'a typed euro invoice' => array($euro, 'cancel this document and issue it again'),
		'an order charged in euros' => array($euro + array('order_id' => 5, 'order_number' => '5', 'order_date' => $past, 'order_shipment_id' => '', 'order_parasut_invoice_id' => ''), 'issue it by hand in your accounting program'),
		'several orders charged in euros' => array($euro + array('order_facts' => array(array('id' => 5))), 'issue it by hand in your accounting program'),
		'the order screen, no document' => array(array('id' => 0, 'currency' => 'USD', 'exchange_rate' => '1.00000000', 'issue_date' => $past), 'issue it by hand in your accounting program'),
	);
	$rows = erp_edoc_lira_rate_test_run('USD', $hand, array_column(array_values($cases), 0));

	foreach (array_keys($cases) as $index => $case) {
		foreach (array('parasut', 'isbasi') as $code) {
			$said = (string) $rows[$index][$code . '_error'];
			pg_assert_contains('the rate you set by hand is of ' . $set_on . ', more than 7 days older', $said, $case);
			pg_assert_contains($cases[$case][1], $said, $case);
			pg_assert_false(strpos($said, 'no lira rate is recorded') !== false, $case);
		}
	}

	pg_assert_same(array(false, array()), array($rows[0]['parasut_send']['success'], $rows[0]['parasut_send']['asked']), 'nothing leaves');
}

// A feed's old rate and a shop with none read no word of a rate set by hand.
function test_erp_edoc_lira_rate_of_a_feed_says_nothing_of_by_hand()
{
	foreach (array(array(), array(array('2026-12-01', 'USD', 'TRY', 0.025))) as $rates) {
		$said = erp_edoc_lira_rate_test_run('USD', $rates, array(array('currency' => 'USD', 'exchange_rate' => '1.00000000')))[0]['parasut_error'];
		pg_assert_contains('no lira rate is recorded for 2026-12-26', $said);
		pg_assert_false(strpos($said, 'set by hand') !== false);
	}

	$row = erp_edoc_lira_rate_test_run('TRY', array(array('2026-12-01', 'TRY', 'USD', 40, 'store')), array(array('currency' => 'USD', 'exchange_rate' => '41.00000000')))[0];
	pg_assert_same('', $row['parasut_error'], 'a lira shop');
	pg_assert_same(array('USD', 41), $row['parasut']);

	$row = erp_edoc_lira_rate_test_run('USD', array(array('2026-12-19', 'USD', 'TRY', 0.025, 'store')), array(array('currency' => 'USD', 'exchange_rate' => '1.00000000')))[0];
	pg_assert_same(array('USD', 40), $row['parasut'], 'set by hand seven days before');
}

// A lira shop sends the invoice's own rate, whatever is recorded.
function test_erp_edoc_lira_rate_of_a_lira_shop_is_unchanged()
{
	$rows = erp_edoc_lira_rate_test_run('TRY', array(array('2026-12-26', 'TRY', 'EUR', 50)), array(
		array('currency' => 'EUR', 'exchange_rate' => '48.25000000'),
		array('currency' => 'TRY', 'exchange_rate' => '1.00000000'),
	));

	pg_assert_same(array('EUR', 48.25), $rows[0]['parasut']);
	pg_assert_same(array('EUR', 48.25), $rows[0]['isbasi']);
	pg_assert_same(array('TRL', null), $rows[1]['parasut']);
	pg_assert_same(array('TL', 1), $rows[1]['isbasi']);
	pg_assert_true(is_array($rows[0]['parasut_lines']));
	pg_assert_same($rows[1]['parasut_lines'], $rows[0]['parasut_lines'], 'the lines are the same in either currency');
	pg_assert_same(array(true, 48.25), array($rows[0]['parasut_send']['success'], $rows[0]['parasut_send']['sent']));
}

// A record of a try without an answer is taken over only at the rate the
// invoice goes with now.
function test_erp_edoc_parasut_rate_held()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');

	pg_assert_false(erp_edoc_parasut_rate_held(array('exchange_rate' => '1.0'), array('exchange_rate' => 40.0)));
	pg_assert_true(erp_edoc_parasut_rate_held(array('exchange_rate' => '36.6667'), array('exchange_rate' => 36.66666667)), 'rounded at Paraşüt');
	pg_assert_true(erp_edoc_parasut_rate_held(array(), array('exchange_rate' => 40.0)), 'not named');
	pg_assert_true(erp_edoc_parasut_rate_held(array('exchange_rate' => '1.0'), array()), 'an invoice in liras');
}
