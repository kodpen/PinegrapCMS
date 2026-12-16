<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order's amounts in the Workspace: the order chip, a watch
 * message's {{amount}} and the assistant's order lines print a market's
 * order in the currency it was charged in (ws_order_money_out() in
 * includes/workspace/refs.php), never under the base symbol alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A EUR order of 50.00 on a lira store read "₺50,00" on its chip: the amount
// carries the order's currency; a base order prints as ws_money_out() does.
function test_workspace_order_money_in_the_order_currency()
{
	pg_assert_true(function_exists('ws_order_money_out'), 'the order money helper exists');

	$base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
	$other = (pg_order_currency_code($base) === 'EUR') ? 'USD' : 'EUR';

	pg_assert_same(pg_format_money(50, '€'), ws_order_money_out(array('charged_currency' => $other), 5000, array($other => '€')), 'a market order under its currency\'s symbol');
	pg_assert_same(pg_format_money(50, '', ' ' . $other), ws_order_money_out(array('charged_currency' => $other), 5000, array()), 'no symbol listed: the code after the figure');
	pg_assert_same(ws_money_out(5000), ws_order_money_out(array('charged_currency' => ''), 5000), 'a base order as before');
	pg_assert_same(ws_money_out(5000), ws_order_money_out(array(), 5000), 'a site before the currency column: as before');
}

// The chip, the watch message and the assistant's lines read the order's
// currency and print through the helper.
function test_workspace_order_money_call_sites()
{
	$refs = pg_test_function_source('ws_refs_resolve');
	pg_assert_contains('", charged_currency"', $refs, 'the chip reads the order currency');
	pg_assert_same(2, substr_count($refs, "ws_order_money_out(\$row, \$row['total'])"), 'the chip prints the total in it');
	pg_assert_true(strpos($refs, "ws_money_out(\$row['total'])") === false, 'no order total under the base symbol alone');

	$watch = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
	pg_assert_contains("ws_order_money_out(\$order, (int) \$order['total'])", $watch, 'the watch message amount');

	$ai = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_contains("ws_order_money_out(\$order, (int) \$item['price'])", $ai, 'the assistant line price');
	pg_assert_contains("ws_order_money_out(\$order, (int) \$item['tax_total'])", $ai, 'the assistant line tax');
}
