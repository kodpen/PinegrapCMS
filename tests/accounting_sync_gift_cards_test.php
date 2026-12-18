<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gift card part of the accounting sync (ERP off): how an
 * order's sale was paid, the Gift cards account role on both Connections
 * pages, a gift card product's line booked to that account, Xero's two
 * payments and QuickBooks' negative line, and which orders wait while the
 * account is not chosen.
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

function accounting_sync_gift_cards_test_accounts($gift_card = 'g1')
{
	return array(
		'income'    => array('id' => 'i1'),
		'clearing'  => array('id' => 'c1'),
		'bank'      => array('id' => 'b1'),
		'gift_card' => array('id' => $gift_card),
	);
}

function test_accounting_sync_gift_cards_split()
{
	pg_assert_same(array('cards' => 3000, 'service' => 7000), pg_accounting_sync_gift_card_split(10000, 7000, 3000),
		'card-paid: the cards gave 30.00, the payment service 70.00');
	pg_assert_same(array('cards' => 10000, 'service' => 0), pg_accounting_sync_gift_card_split(10000, 0, 10000), 'paid wholly by card');
	pg_assert_same(array('cards' => 10000, 'service' => 0), pg_accounting_sync_gift_card_split(10000, 0, 12000), 'never more than the sale');
	pg_assert_same(array('cards' => 0, 'service' => 10000), pg_accounting_sync_gift_card_split(10000, 10000, 0), 'no card: as before');
	pg_assert_same(array('cards' => 0, 'service' => 9999), pg_accounting_sync_gift_card_split(9999, 10000, 0),
		'a charge kept by the payment (charges_left) is not paid onto the invoice');
	pg_assert_same(array('cards' => 1000, 'service' => 7000), pg_accounting_sync_gift_card_split(10000, 7000, 1000),
		'a card that fell short leaves the rest owing');
	pg_assert_same(array('cards' => 0, 'service' => 0), pg_accounting_sync_gift_card_split(0, -5, -5), 'nothing below zero');
}

function test_accounting_sync_gift_cards_roles()
{
	pg_assert_same(array('income', 'clearing', 'bank', 'gift_card'), xero_account_roles(), 'Xero: a fourth role');
	pg_assert_same(array('income', 'clearing', 'bank', 'gift_card'), quickbooks_account_roles(), 'QuickBooks: a fourth role');

	$accounts = xero_accounts_from_api(array('Accounts' => array(
		array('AccountID' => 'a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b01', 'Code' => '820', 'Name' => 'Gift cards', 'Type' => 'CURRLIAB', 'Class' => 'LIABILITY',
			'Status' => 'ACTIVE', 'EnablePaymentsToAccount' => true),
		array('AccountID' => 'a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b02', 'Code' => '800', 'Name' => 'Accounts Payable', 'Type' => 'CURRLIAB', 'Class' => 'LIABILITY',
			'Status' => 'ACTIVE', 'EnablePaymentsToAccount' => false),
		array('AccountID' => 'a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b03', 'Code' => '615', 'Name' => 'Stripe Clearing', 'Type' => 'CURRENT', 'Class' => 'ASSET',
			'Status' => 'ACTIVE', 'EnablePaymentsToAccount' => true),
		array('AccountID' => 'a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b04', 'Code' => '821', 'Name' => 'Old cards', 'Type' => 'CURRLIAB', 'Class' => 'LIABILITY',
			'Status' => 'ARCHIVED', 'EnablePaymentsToAccount' => true),
	)));

	pg_assert_same(array('a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b01' => '820 — Gift cards'), xero_accounts_for_role($accounts, 'gift_card'),
		'Xero: an active liability account that takes payments only');

	$books = quickbooks_accounts_from_api(array('QueryResponse' => array('Account' => array(
		array('Id' => '90', 'Name' => 'Gift Card Liability', 'AccountType' => 'Other Current Liability', 'Active' => true),
		array('Id' => '91', 'Name' => 'Loan', 'AccountType' => 'Long Term Liability', 'Active' => true),
		array('Id' => '4', 'Name' => 'Undeposited Funds', 'AccountType' => 'Other Current Asset', 'Active' => true),
	))));

	pg_assert_same(array('90' => 'Gift Card Liability'), quickbooks_accounts_for_role($books, 'gift_card'), 'QuickBooks: other current liability only');

	$state = xero_state_parse(array('tenant_id' => 'a3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e11',
		'accounts' => array('gift_card' => array('id' => 'A0A9B8C6-1D2F-4E3A-9B4C-5D6E7F8A9B01', 'code' => '820', 'name' => 'Gift cards'))));
	pg_assert_same('a0a9b8c6-1d2f-4e3a-9b4c-5d6e7f8a9b01', $state['accounts']['gift_card']['id'], 'kept in the sealed entry beside the three');

	pg_assert_true(isset(pg_xero_page_roles()['gift_card']), 'Xero\'s page offers the account (posted as xero_account_gift_card)');
	pg_assert_true(isset(pg_quickbooks_page_roles()['gift_card']), 'QuickBooks\' page offers the account (posted as quickbooks_account_gift_card)');
}

function test_accounting_sync_gift_cards_product_line()
{
	$accounts = accounting_sync_gift_cards_test_accounts();
	$card = array('product_id' => 12, 'quantity' => 1, 'unit_price' => 5000, 'line_total' => 5000, 'tax_rate' => 0, 'tax_total' => 0);
	$shirt = array('product_id' => 7, 'quantity' => 1, 'unit_price' => 2000, 'line_total' => 2000, 'tax_rate' => 20, 'tax_total' => 400);

	pg_assert_same('g1', pg_accounting_sync_line_account($card, array(12), $accounts), 'selling a card product: booked to the Gift cards account');
	pg_assert_same('i1', pg_accounting_sync_line_account($shirt, array(12), $accounts), 'another product: income');
	pg_assert_same('i1', pg_accounting_sync_line_account(array('product_id' => 0), array(12), $accounts), 'shipping: income');

	pg_assert_true(pg_accounting_sync_sells_gift_card(array($shirt, $card), array(12)), 'the order sells a card');
	pg_assert_false(pg_accounting_sync_sells_gift_card(array($shirt), array(12)), 'it does not');

	$line = pg_accounting_sync_xero_line($card, array('0' => 'NONE'), pg_accounting_sync_line_account($card, array(12), $accounts), 'GC50');
	pg_assert_same('g1', $line['AccountID'], 'Xero: the card\'s line on the account, its tax untouched');
	pg_assert_same('NONE', $line['TaxType']);
}

function test_accounting_sync_gift_cards_account_not_chosen()
{
	$card_paid = array('lines' => array(array('product_id' => 7)), 'gift_card_products' => array(), 'paid' => array('cards' => 3000, 'service' => 7000));
	$sells = array('lines' => array(array('product_id' => 12)), 'gift_card_products' => array(12), 'paid' => array('cards' => 0, 'service' => 5000));
	$plain = array('lines' => array(array('product_id' => 7)), 'gift_card_products' => array(), 'paid' => array('cards' => 0, 'service' => 2400));

	pg_assert_true(pg_accounting_sync_gift_card_account_needed($card_paid), 'a card paid part of it: needs the account');
	pg_assert_true(pg_accounting_sync_gift_card_account_needed($sells), 'it sells a card: needs the account');
	pg_assert_false(pg_accounting_sync_gift_card_account_needed($plain), 'another order is not held');

	$none = accounting_sync_gift_cards_test_accounts('');
	pg_assert_same(array('wait' => 'gift_card', 'payments' => array()), pg_accounting_sync_xero_payment_plan($card_paid['paid'], $none, 'clearing', false),
		'Xero: a card-paid order waits, nothing paid');
	pg_assert_same(array('wait' => '', 'payments' => array(array('operation' => 'create', 'account' => 'c1', 'amount' => 2400))),
		pg_accounting_sync_xero_payment_plan($plain['paid'], $none, 'clearing', false), 'Xero: an order without a card is paid as before');

	pg_assert_true(strpos(pg_accounting_sync_gift_card_account_missing('Xero'), 'Gift cards account') !== false, 'the reason names the account');
}

function test_accounting_sync_gift_cards_xero_payments()
{
	$accounts = accounting_sync_gift_cards_test_accounts();

	pg_assert_same(array('wait' => '', 'payments' => array(
		array('operation' => 'gift-card', 'account' => 'g1', 'amount' => 3000),
		array('operation' => 'create', 'account' => 'c1', 'amount' => 7000),
	)), pg_accounting_sync_xero_payment_plan(array('cards' => 3000, 'service' => 7000), $accounts, 'clearing', false),
		'card-paid: the cards\' part into Gift cards, the service\'s into clearing');

	pg_assert_same(array('wait' => '', 'payments' => array(array('operation' => 'create', 'account' => 'c1', 'amount' => 7000))),
		pg_accounting_sync_xero_payment_plan(array('cards' => 3000, 'service' => 7000), $accounts, 'clearing', true),
		'a retry after the card payment pays the service part only');

	pg_assert_same(array('wait' => '', 'payments' => array(array('operation' => 'gift-card', 'account' => 'g1', 'amount' => 10000))),
		pg_accounting_sync_xero_payment_plan(array('cards' => 10000, 'service' => 0), accounting_sync_gift_cards_test_accounts() + array(), 'clearing', false),
		'paid wholly by card: a single payment');

	$no_clearing = $accounts;
	$no_clearing['clearing']['id'] = '';
	pg_assert_same(array('wait' => '', 'payments' => array(array('operation' => 'gift-card', 'account' => 'g1', 'amount' => 10000))),
		pg_accounting_sync_xero_payment_plan(array('cards' => 10000, 'service' => 0), $no_clearing, 'clearing', false),
		'paid wholly by card: the clearing account is not asked for');
	pg_assert_same('accounts', pg_accounting_sync_xero_payment_plan(array('cards' => 3000, 'service' => 7000), $no_clearing, 'clearing', false)['wait'],
		'a service part waits for its account before anything is paid');

	pg_assert_same(array('operation' => 'create', 'account' => 'b1', 'amount' => 7000),
		pg_accounting_sync_xero_payment_plan(array('cards' => 3000, 'service' => 7000), $accounts, 'bank', false)['payments'][1], 'paid on delivery: the bank account');
}

function test_accounting_sync_gift_cards_quickbooks_line()
{
	$line = pg_accounting_sync_quickbooks_gift_card_line(3000);

	pg_assert_same(-3000, $line['line_total'], 'negative');
	pg_assert_same(0, $line['tax_total'], 'untaxed');
	pg_assert_true(!empty($line['gift_cards']), 'marked as the gift card line');

	$qb = pg_accounting_sync_quickbooks_line($line, '55', 'NON');
	pg_assert_same(-30.0, $qb['Amount'], 'card-paid: the receipt comes down by the cards\' part');
	pg_assert_same(-30.0, $qb['SalesItemLineDetail']['UnitPrice']);
	pg_assert_same(1, $qb['SalesItemLineDetail']['Qty']);
	pg_assert_same('55', $qb['SalesItemLineDetail']['ItemRef']['value'], 'the gift card item');

	// Paid wholly by card: the goods less the cards' part come to 0.
	$goods = pg_accounting_sync_quickbooks_line(array('quantity' => 1, 'line_total' => 10000, 'tax_total' => 0), '7', 'NON');
	$card = pg_accounting_sync_quickbooks_line(pg_accounting_sync_quickbooks_gift_card_line(10000), '55', 'NON');
	pg_assert_same(0.0, $goods['Amount'] + $card['Amount'], 'fully card-paid: total 0');

	$tax = pg_accounting_sync_quickbooks_tax_detail(array(array('tax_rate' => 20, 'tax_total' => 400, 'line_total' => 2000)), false, array('20000' => '4'));
	pg_assert_same(20.0, $tax['TaxLine'][0]['TaxLineDetail']['NetAmountTaxable'], 'the tax is the site\'s lines\' alone');

	pg_assert_same(array('Id' => '55', 'SyncToken' => '2', 'sparse' => true, 'IncomeAccountRef' => array('value' => '90')),
		pg_accounting_sync_quickbooks_item_account('55', '2', '90'), 'an item matched before is moved to the account');
}
