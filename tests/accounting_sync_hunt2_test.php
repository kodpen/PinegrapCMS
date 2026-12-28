<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the accounting sync's later bug hunt fixed: the
 * currency an order's sale and refund are sent in, a gift card product's
 * part of a refund, the reason a refund or payment gives while its sale
 * failed, and the tax rates a Connections page save leaves alone.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');

function test_accounting_sync_hunt2_order_currency()
{
	pg_assert_same('TRY', pg_accounting_sync_order_currency(array('charged_currency' => ''), 'TRY'), 'a home order: the base currency');
	pg_assert_same('TRY', pg_accounting_sync_order_currency(array(), 'try'), 'an order stored before the columns: the base currency');
	pg_assert_same('EUR', pg_accounting_sync_order_currency(array('charged_currency' => 'eur', 'charged_rate' => '35.12345678'), 'TRY'),
		'an order charged in euros keeps its amounts in euros, so its sale goes in euros');
	pg_assert_same('EUR', pg_accounting_sync_order_currency(array('charged_currency' => 'EUR', 'charged_rate' => '0'), 'TRY'),
		'a rate not known: still the currency its amounts are in');
}

function test_accounting_sync_hunt2_refund_parts()
{
	// A 50.00 gift card product (0%) and 100.00 of goods at 20% (120.00).
	$lines = array(
		array('product_id' => 7, 'line_total' => 5000, 'discount_amount' => 0, 'tax_total' => 0, 'tax_rate' => 0),
		array('product_id' => 3, 'line_total' => 10000, 'discount_amount' => 0, 'tax_total' => 2000, 'tax_rate' => 20),
	);

	pg_assert_same(array(
		array('tax_rate_id' => 0, 'role' => 'gift_card', 'amount' => 5000),
		array('tax_rate_id' => 20000, 'role' => 'income', 'amount' => 12000),
	), pg_accounting_sync_refund_parts(17000, $lines, array(7)), 'a whole refund: the card\'s part back off the Gift cards account, the goods\' off income');

	$parts = pg_accounting_sync_refund_parts(1000, $lines, array(7));
	pg_assert_same(1000, array_sum(array_column($parts, 'amount')), 'a part refund shared to the cent');
	pg_assert_same(array('gift_card', 'income'), array_column($parts, 'role'), 'shared by what each part of the sale came to');

	// A gift card product and goods at the same rate are two parts.
	$same = array(
		array('product_id' => 7, 'line_total' => 5000, 'discount_amount' => 0, 'tax_total' => 0, 'tax_rate' => 0),
		array('product_id' => 3, 'line_total' => 5000, 'discount_amount' => 0, 'tax_total' => 0, 'tax_rate' => 0),
	);
	pg_assert_same(array(
		array('tax_rate_id' => 0, 'role' => 'gift_card', 'amount' => 2500),
		array('tax_rate_id' => 0, 'role' => 'income', 'amount' => 2500),
	), pg_accounting_sync_refund_parts(5000, $same, array(7)), 'same rate, two accounts');

	pg_assert_same(array(array('tax_rate_id' => 20000, 'role' => 'income', 'amount' => 600)),
		pg_accounting_sync_refund_parts(600, array($lines[1]), array()), 'no gift card product: as before, one part a rate');
	pg_assert_same(array(), pg_accounting_sync_refund_parts(0, $lines, array(7)), 'nothing refunded: no part');

	// The rate shares stay as they were.
	pg_assert_same(array(0 => 5000, 20000 => 12000), pg_accounting_sync_xero_refund_shares(17000, $lines), 'the rate shares unchanged');
}

function test_accounting_sync_hunt2_waits_for_failed_sale()
{
	$failed = pg_accounting_sync_refund_waits_for_sale(array('remote_id' => '', 'status' => 'failed'), 'xero_uuid_valid', 'Xero');
	pg_assert_same(PG_ACCOUNTING_SYNC_XERO_NOT_READY, $failed['wait'] ?? 0, 'a sale that failed: still waits, no attempt counted');
	pg_assert_contains('Try again', (string) ($failed['error'] ?? ''), 'the reason says the sale needs Try again, so the refund is not held unseen');

	$waiting = pg_accounting_sync_refund_waits_for_sale(array('remote_id' => '', 'status' => 'waiting'), 'pg_accounting_sync_quickbooks_id_valid', 'QuickBooks');
	pg_assert_same('The sale is not in QuickBooks yet.', (string) ($waiting['error'] ?? ''), 'a sale on its way: as before');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_xero.php');
	pg_assert_same(false, strpos($source, "lang('The sale is not in Xero yet.')"), 'Xero\'s order payment asks the same helper');
}

function test_accounting_sync_hunt2_tax_choice_not_posted()
{
	pg_assert_same(null, pg_accounting_sync_posted_choice(array(), 'quickbooks_tax_code_10000'),
		'a rate the page did not draw (a sale at it began waiting meanwhile): left as it is, its match kept');
	pg_assert_same('', pg_accounting_sync_posted_choice(array('quickbooks_tax_code_10000' => ' '), 'quickbooks_tax_code_10000'), 'Not matched chosen');
	pg_assert_same('7', pg_accounting_sync_posted_choice(array('quickbooks_tax_code_10000' => '7'), 'quickbooks_tax_code_10000'), 'a code chosen');
	pg_assert_same(null, pg_accounting_sync_posted_choice(array('quickbooks_tax_code_10000' => array('7')), 'quickbooks_tax_code_10000'), 'not a string');

	pg_assert_contains("pg_accounting_sync_posted_choice(\$input, 'quickbooks_tax_code_'",
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks_page.php'), 'the QuickBooks save reads the field through it');
}
