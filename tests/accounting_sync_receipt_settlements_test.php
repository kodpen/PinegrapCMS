<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an ERP receipt that settles several invoices, as the accounting
 * sync sends it: every settlement of the receipt is read, QuickBooks takes
 * one Payment with a line per invoice, Xero one Payment per settlement, each
 * with its own idempotency key, and a cancelled receipt deletes every Xero
 * payment it made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');

function test_accounting_sync_receipt_settlements_read()
{
	$sql = pg_accounting_sync_receipt_settlements_sql(42);

	pg_assert_contains('s.id', $sql, 'each settlement\'s id is read');
	pg_assert_contains("t.doc_id = '42'", $sql, 'the receipt\'s settlements');
	pg_assert_contains('ORDER BY s.id', $sql, 'oldest first');
	pg_assert_false(stripos($sql, 'LIMIT') !== false, 'every settlement, not the first only');

	pg_assert_same(array(
		array('id' => 7, 'invoice_id' => 130, 'amount' => 12000),
		array('id' => 8, 'invoice_id' => 131, 'amount' => 3050),
	), pg_accounting_sync_receipt_settlement_rows(array(
		array('id' => '7', 'invoice_id' => '130', 'amount' => '12000'),
		array('id' => '9', 'invoice_id' => '132', 'amount' => '0'),
		array('id' => '8', 'invoice_id' => '131', 'amount' => '3050'),
		'not a row',
	)), 'two settlements kept, one of nothing left out, in the order of their ids');

	pg_assert_same(array(), pg_accounting_sync_receipt_settlement_rows(array()), 'a receipt settling nothing');

	foreach (array('accounting_sync_xero.php', 'accounting_sync_quickbooks.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), 'ORDER BY s.id LIMIT 1') !== false,
			$file . ' reads every settlement');
	}
}

function test_accounting_sync_receipt_settlements_quickbooks_payment()
{
	pg_assert_same(array(
		'CustomerRef'         => array('value' => '58'),
		'TotalAmt'            => 150.5,
		'TxnDate'             => '2026-11-21',
		'DepositToAccountRef' => array('value' => '35'),
		'Line'                => array(
			array('Amount' => 120.0, 'LinkedTxn' => array(array('TxnId' => '130', 'TxnType' => 'Invoice'))),
			array('Amount' => 30.5, 'LinkedTxn' => array(array('TxnId' => '131', 'TxnType' => 'Invoice'))),
		),
	), pg_accounting_sync_quickbooks_payment('58', array(
		array('id' => '130', 'amount' => 12000),
		array('id' => '131', 'amount' => 3050),
	), '35', '2026-11-21', '', ''), 'one Payment, a line per invoice, the total their sum');

	$same = pg_accounting_sync_quickbooks_payment('58', array(
		array('id' => '130', 'amount' => 1000),
		array('id' => '130', 'amount' => 500),
	), '35', '2026-11-21', '', '');
	pg_assert_same(1, count($same['Line']), 'two settlements of one invoice are one line');
	pg_assert_same(15.0, $same['Line'][0]['Amount'], 'their amounts added');
	pg_assert_same(15.0, $same['TotalAmt'], 'the total');
}

function test_accounting_sync_receipt_settlements_xero_payments()
{
	$settlements = array(
		array('id' => 7, 'kind' => 'Invoice', 'remote_id' => 'i-1', 'amount' => 12000, 'paid' => ''),
		array('id' => 8, 'kind' => 'Invoice', 'remote_id' => 'i-2', 'amount' => 3050, 'paid' => ''),
	);

	$plan = pg_accounting_sync_xero_receipt_payments($settlements);
	pg_assert_same(array(
		array('settlement' => 7, 'first' => true, 'operation' => 'create', 'kind' => 'Invoice', 'remote_id' => 'i-1', 'amount' => 12000),
		array('settlement' => 8, 'first' => false, 'operation' => 'create-8', 'kind' => 'Invoice', 'remote_id' => 'i-2', 'amount' => 3050),
	), $plan, 'a payment per settlement, each with its own key');

	pg_assert_same(array(
		array('Invoice' => array('InvoiceID' => 'i-1'), 'Account' => array('AccountID' => 'a-1'), 'Date' => '2026-11-27', 'Amount' => 120.0, 'Reference' => 'R7'),
		array('Invoice' => array('InvoiceID' => 'i-2'), 'Account' => array('AccountID' => 'a-1'), 'Date' => '2026-11-27', 'Amount' => 30.5, 'Reference' => 'R7'),
	), array_map(function ($payment) {
		return pg_accounting_sync_xero_payment($payment['kind'], $payment['remote_id'], 'a-1', '2026-11-27', $payment['amount'], 'R7');
	}, $plan), 'the two bodies');

	$settlements[0]['paid'] = 'p-1';
	pg_assert_same(array(8), array_column(pg_accounting_sync_xero_receipt_payments($settlements), 'settlement'),
		'a retry after the first was made sends the second only');

	$settlements[1]['paid'] = 'p-2';
	pg_assert_same(array(), pg_accounting_sync_xero_receipt_payments($settlements), 'nothing twice');
}

function test_accounting_sync_receipt_settlements_xero_void()
{
	$own = 'a3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e11';
	$second = 'b3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e12';
	$third = 'c3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e13';

	pg_assert_same(array(
		array('id' => $second, 'settlement' => 8, 'operation' => 'void-8'),
		array('id' => $third, 'settlement' => 9, 'operation' => 'void-9'),
		array('id' => $own, 'settlement' => 0, 'operation' => 'void'),
	), pg_accounting_sync_xero_receipt_voids($own, array(
		array('local_id' => '8', 'remote_id' => $second),
		array('local_id' => '9', 'remote_id' => $third),
		array('local_id' => '10', 'remote_id' => ''),
	)), 'every payment the receipt made, the row\'s own last');

	pg_assert_same(array(array('id' => $own, 'settlement' => 0, 'operation' => 'void')),
		pg_accounting_sync_xero_receipt_voids($own, array()), 'a receipt of one invoice, as sent before');

	pg_assert_same(array(array('id' => $second, 'settlement' => 8, 'operation' => 'void-8')),
		pg_accounting_sync_xero_receipt_voids('', array(array('local_id' => '8', 'remote_id' => $second))),
		'cancelled while half sent: what was made');

	pg_assert_same(array(), pg_accounting_sync_xero_receipt_voids('', array()), 'nothing sent, nothing deleted');
}
