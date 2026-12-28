<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for lines paid on the customer's behalf in the accounting sync: the
 * account chosen for them on both Connections pages, which documents wait
 * for it, and what an ERP invoice, its return, an order, its refund and an
 * exchange put on the income account and on that one. The documents are sent
 * to books in memory by tests/helpers/accounting_exchange_run.php, once as
 * Xero and once as QuickBooks.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks_page.php');

function accounting_on_behalf_sent($service, array $steps)
{
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/accounting_exchange_run.php') . ' ' . escapeshellarg($service) . ' '
		. escapeshellarg((string) json_encode($steps)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), $service . ' is sent to: ' . mb_substr($text, 0, 900));

	return is_array($out) ? $out : array();
}

function accounting_on_behalf_line($id, $net, $rate, $tax, $marked, $product_id = 0)
{
	return array('order_item_id' => $id, 'product_id' => $product_id, 'description' => $marked ? 'Court fee' : 'Legal work', 'quantity' => 1, 'unit_price' => $net,
		'line_total' => $net, 'discount_amount' => 0, 'tax_rate' => $rate, 'tax_total' => $tax, 'on_behalf' => $marked);
}

/** An ERP invoice of a fee of 5,000.00 with 20 % tax and a court fee of 1,200.00. */
function accounting_on_behalf_invoice($id, $kind = 'sale', $product_id = 0)
{
	return array('erp', $id, $kind, array('full_number' => 'F-' . $id),
		array(accounting_on_behalf_line(0, 500000, 20, 100000, 0, $product_id), accounting_on_behalf_line(0, 120000, 0, 0, 1, $product_id)));
}

/** A paid order of the same two lines: 7,200.00 by card. */
function accounting_on_behalf_order($id, $marked = 1)
{
	return array('order', $id, array('total' => 720000, 'payment_method' => 'Credit/Debit Card', 'order_date' => 1000, 'paid_at' => 1000),
		array(accounting_on_behalf_line($id * 10 + 1, 500000, 20, 100000, 0), accounting_on_behalf_line($id * 10 + 2, 120000, 0, 0, $marked, 7)));
}

function accounting_on_behalf_no_income($service, $books, $income, $behalf, $what)
{
	// Xero's invoice lines carry their tax apart from the account in the
	// books; the stand-in counts it in.
	$with_tax = ($service === 'xero') ? 6 : 5;
	pg_assert_same(array(intdiv($income * $with_tax, 5), $behalf), array($books['booked']['income'], $books['booked']['behalf']), $service . ': ' . $what);
}

function test_accounting_on_behalf_accounts_offered()
{
	pg_assert_true(in_array('on_behalf', xero_account_roles(), true), 'Xero: a role of its own');
	pg_assert_true(in_array('on_behalf', quickbooks_account_roles(), true), 'QuickBooks: a role of its own');
	pg_assert_same(xero_account_roles(), array_keys(pg_xero_page_roles()), 'Xero\'s page offers every role');
	pg_assert_same(quickbooks_account_roles(), array_keys(pg_quickbooks_page_roles()), 'QuickBooks\' page offers every role');

	$list = array();

	foreach (array(
		array('Client money', 'CURRLIAB', 'LIABILITY', 'ACTIVE', ''),
		array('Costs to pass on', 'CURRENT', 'ASSET', 'ACTIVE', ''),
		array('Accounts Payable', 'CURRLIAB', 'LIABILITY', 'ACTIVE', 'CREDITORS'),
		array('Accounts Receivable', 'CURRENT', 'ASSET', 'ACTIVE', 'DEBTORS'),
		array('Old client money', 'CURRLIAB', 'LIABILITY', 'ARCHIVED', ''),
		array('Sales', 'REVENUE', 'REVENUE', 'ACTIVE', ''),
		array('Bank', 'BANK', 'ASSET', 'ACTIVE', ''),
		array('Office van', 'FIXED', 'ASSET', 'ACTIVE', ''),
	) as $index => $account) {
		$list[] = array('AccountID' => 'a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b0' . $index, 'Name' => $account[0], 'Type' => $account[1], 'Class' => $account[2],
			'Status' => $account[3], 'SystemAccount' => $account[4]);
	}

	pg_assert_same(array('Client money', 'Costs to pass on'), array_values(xero_accounts_for_role(xero_accounts_from_api(array('Accounts' => $list)), 'on_behalf')),
		'Xero: an active current liability or current asset that Xero does not keep for itself');

	$books = quickbooks_accounts_from_api(array('QueryResponse' => array('Account' => array(
		array('Id' => '90', 'Name' => 'Client money', 'AccountType' => 'Other Current Liability', 'Active' => true),
		array('Id' => '91', 'Name' => 'Costs to pass on', 'AccountType' => 'Other Current Asset', 'Active' => true),
		array('Id' => '92', 'Name' => 'Sales', 'AccountType' => 'Income', 'Active' => true),
		array('Id' => '93', 'Name' => 'Bank', 'AccountType' => 'Bank', 'Active' => true),
		array('Id' => '94', 'Name' => 'Closed', 'AccountType' => 'Other Current Liability', 'Active' => false),
	))));

	pg_assert_same(array('Client money', 'Costs to pass on'), array_values(quickbooks_accounts_for_role($books, 'on_behalf')), 'QuickBooks: other current liability or asset');

	$state = xero_state_parse(array('tenant_id' => 'a3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e11',
		'accounts' => array('on_behalf' => array('id' => 'a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b00', 'code' => '830', 'name' => 'Client money'))));
	pg_assert_same('a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b00', $state['accounts']['on_behalf']['id'], 'kept in the sealed entry');
	pg_assert_same('', xero_state_parse(array())['accounts']['on_behalf']['id'], 'a site connected before has none chosen');
}

// Only the document with such a line waits, says why, and goes once the account is there.
function test_accounting_on_behalf_invoice_waits_then_goes()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$plain = array('erp', 2, 'sale', array('full_number' => 'F-2'), array(accounting_on_behalf_line(0, 30000, 20, 6000, 0)));
		$out = accounting_on_behalf_sent($service, array(accounting_on_behalf_invoice(1), $plain, array('run'), array('books'),
			array('account', 'on_behalf', 'behalf'), array('run'), array('books')));

		$rows = $out[0]['rows'];
		pg_assert_same('sent ', $rows['sale erp_invoices 2'], $service . ': another invoice is sent as before');
		pg_assert_true(strpos($rows['sale erp_invoices 1'], 'waiting ') === 0, $service . ': the one with the line waits');
		pg_assert_true(strpos($rows['sale erp_invoices 1'], 'paid on the customer\'s behalf') !== false, $service . ': and says why: ' . $rows['sale erp_invoices 1']);
		accounting_on_behalf_no_income($service, $out[0], 30000, 0, 'nothing of it is booked while it waits');

		pg_assert_same('sent ', $out[1]['rows']['sale erp_invoices 1'], $service . ': sent once the account is chosen');
		accounting_on_behalf_no_income($service, $out[1], 530000, 120000, 'the court fee stands apart from the income');
		pg_assert_same(720000, $out[1]['records'][1]['total'], $service . ': the customer owes the whole invoice');
		pg_assert_same(100000, $out[1]['records'][1]['tax'], $service . ': the line has no tax of its own');
	}
}

function test_accounting_on_behalf_invoice_of_such_lines_alone_and_its_return()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$only = array(accounting_on_behalf_line(0, 120000, 0, 0, 1, 7));
		$out = accounting_on_behalf_sent($service, array(array('account', 'on_behalf', 'behalf'),
			array('erp', 1, 'sale', array('full_number' => 'F-1'), $only), array('run'), array('books'),
			array('erp', 2, 'refund', array('full_number' => 'R-2'), $only), array('run'), array('books'),
			array('account', 'on_behalf', ''), array('erp', 3, 'refund', array('full_number' => 'R-3'), $only), array('run'), array('books')));

		accounting_on_behalf_no_income($service, $out[0], 0, 120000, 'an invoice of such a line alone');
		accounting_on_behalf_no_income($service, $out[1], 0, 0, 'its return takes the money off the same account');
		pg_assert_true(strpos($out[2]['rows']['refund erp_invoices 3'], 'paid on the customer\'s behalf') !== false, $service . ': a return waits too');
	}
}

// One product stands on the same invoice as the store's own work and as a cost passed on.
function test_accounting_on_behalf_quickbooks_item_of_the_line()
{
	$out = accounting_on_behalf_sent('quickbooks', array(array('account', 'on_behalf', 'behalf'), accounting_on_behalf_invoice(1, 'sale', 7), array('run'), array('books'),
		array('account', 'on_behalf', 'behalf2'), accounting_on_behalf_invoice(2, 'sale', 7), array('run'), array('books')));

	accounting_on_behalf_no_income('quickbooks', $out[0], 500000, 120000, 'the mark is the line\'s, not the product\'s');
	pg_assert_same(array('FEE' => 'income', 'pg-on-behalf' => 'behalf'), array_column($out[0]['items'], 'account', 'name'), 'the product\'s own item stays on income');
	pg_assert_same(array('FEE' => 'income', 'pg-on-behalf' => 'behalf2'), array_column($out[1]['items'], 'account', 'name'), 'another account chosen: the item moves to it');
}

function test_accounting_on_behalf_order_and_refund()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_on_behalf_sent($service, array(accounting_on_behalf_order(1), array('paid', 1), array('run'), array('books'),
			array('account', 'on_behalf', 'behalf'), array('run'), array('run'), array('books'),
			array('refund', 9, 1, 720000, 'full', '', '2026-01-03 10:00:00'), array('run'), array('books')));

		pg_assert_true(strpos($out[0]['rows']['sale orders 1'], 'paid on the customer\'s behalf') !== false, $service . ': the order waits and says why');
		accounting_on_behalf_no_income($service, $out[1], 500000, 120000, 'an order\'s line of a marked product');
		pg_assert_same(720000, $out[1]['clearing'], $service . ': the payment is whole');
		accounting_on_behalf_no_income($service, $out[2], 0, 0, 'its refund goes back off both accounts');
		pg_assert_same(0, $out[2]['clearing'], $service . ': and out of clearing');
	}
}

// A refund goes back off the accounts its sale was booked to, whatever the product says by then.
function test_accounting_on_behalf_product_marked_or_unmarked_after_the_sale()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_on_behalf_sent($service, array(array('account', 'on_behalf', 'behalf'),
			accounting_on_behalf_order(1), array('paid', 1), array('run'), array('marked', 1, 12, 0),
			array('refund', 8, 1, 720000, 'full', '', '2026-01-03 10:00:00'), array('run'), array('books'),
			array('account', 'on_behalf', ''),
			accounting_on_behalf_order(2, 0), array('paid', 2), array('run'), array('marked', 2, 22, 1),
			array('refund', 9, 2, 720000, 'full', '', '2026-01-03 10:00:00'), array('run'), array('books')));

		accounting_on_behalf_no_income($service, $out[0], 0, 0, 'the mark taken off after the sale');
		accounting_on_behalf_no_income($service, $out[1], 0, 0, 'the mark put on after the sale');
		pg_assert_same('sent ', $out[1]['rows']['refund order_refunds 9'], $service . ': booked as income, so nothing waits');
	}
}

function test_accounting_on_behalf_exchange()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_on_behalf_sent($service, array(array('account', 'on_behalf', 'behalf'), accounting_on_behalf_order(1), array('paid', 1), array('run'),
			array('order', 2, array('total' => 120000, 'payment_method' => 'Credit/Debit Card', 'order_date' => 2000, 'paid_at' => 2000, 'follows_order_id' => 1,
				'follows_kind' => 'exchange', 'return_paid' => 120000), array(accounting_on_behalf_line(21, 120000, 0, 0, 0))),
			array('return', 5, 1, array(12 => 1), 2), array('paid', 2), array('run'), array('run'), array('books')));

		pg_assert_same(0, $out[0]['booked']['behalf'], $service . ': the line given back for another product leaves its account');
		pg_assert_same(720000, $out[0]['clearing'], $service . ': no money moved with the exchange');
	}
}
