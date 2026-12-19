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
