<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop whose prices change every evening and whose customers buy
 * at their own prices and on account: what a repeated order says about a new
 * price, what an account pays once the list price falls below its own, what
 * a short box's slip names, how a return of an unpaid order is credited, and
 * which products of Profitability have no known cost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// An open cart said that a price had changed, the same product ordered again
// from the order history came back dearer without a word.
function test_produce_wholesaler_reorder_tells_a_new_price()
{
	$lines = array(
		array('line' => 51, 'name' => 'Lettuce', 'old_price' => '850'),
		array('line' => 52, 'name' => 'Cucumbers', 'old_price' => '900'),
		array('line' => 53, 'name' => 'Peppers', 'old_price' => '1175'),
		// Two lines of the old order that became one.
		array('line' => 54, 'name' => 'Onions', 'old_price' => '700'),
		array('line' => 54, 'name' => 'Onions', 'old_price' => '780'),
		// Taken off again by the cart's rules.
		array('line' => 55, 'name' => 'Basil', 'old_price' => '645'),
	);

	pg_assert_same(array(
		51 => array('name' => 'Lettuce', 'from' => 850, 'to' => 895),
		53 => array('name' => 'Peppers', 'from' => 1175, 'to' => 1090),
	), pg_order_reorder_price_moves($lines, array(51 => '895', 52 => '900', 53 => '1090', 54 => '780')), 'dearer and cheaper, never the same price');

	pg_assert_same(array(), pg_order_reorder_price_moves(array(), array()), 'nothing came back');
}

function test_produce_wholesaler_reorder_compares_like_with_like()
{
	$order = array('charged_currency' => '', 'prices_include_tax' => '0');

	pg_assert_same(true, pg_order_reorder_prices_comparable($order, 'EUR', 'EUR', false), 'the base currency');
	pg_assert_same(false, pg_order_reorder_prices_comparable($order, 'USD', 'EUR', false), 'a cart in a market\'s currency');
	pg_assert_same(false, pg_order_reorder_prices_comparable(array('charged_currency' => 'USD') + $order, 'EUR', 'EUR', false), 'an order charged in another');
	pg_assert_same(true, pg_order_reorder_prices_comparable(array('charged_currency' => 'USD') + $order, 'USD', 'EUR', false), 'both in it');
	pg_assert_same(false, pg_order_reorder_prices_comparable($order, 'EUR', 'EUR', true), 'the shop states its prices with the tax now');
	pg_assert_same(true, pg_order_reorder_prices_comparable(array('charged_currency' => ''), 'EUR', 'EUR', false), 'a site without the mark');
}

function test_produce_wholesaler_reorder_weighs_the_offers_first()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_history_reorder.php');
	$check = strpos($source, 'pg_order_reorder_check()');
	$told = strpos($source, 'pg_order_reorder_price_notices(');

	pg_assert_true(($check !== false) && ($told !== false) && ($told > $check), 'told once the cart rules set the quantities');

	$notices = pg_test_function_source('pg_order_reorder_price_notices');
	pg_assert_true((strpos($notices, 'apply_offers_to_cart()') !== false)
		&& (strpos($notices, 'apply_offers_to_cart()') < strpos($notices, 'SELECT id, price')), 'the price the shopper pays, a quantity price included');
}

// The list price fell below the dealer's own price: the store and a new line
// charged the list price, the price list still promised the dearer one.
function test_produce_wholesaler_price_list_follows_a_lower_list_price()
{
	$row = array('list_price' => '1050', 'price' => '1100', 'discount_rate' => '0.000');
	pg_assert_same(1050, erp_account_price_net($row, 0), 'the lowered list price');
	pg_assert_same(1050, erp_account_price_net($row, '10.000'), 'an own price still stands in for the discount on everything else');
	pg_assert_same(1100, erp_account_price_net(array('list_price' => '1290') + $row, 0), 'the own price below the list price');
	pg_assert_same(945, erp_account_price_net(array('price' => '0') + $row, '10.000'), 'a discount follows the list price');
}

// Tomatoes with a purchase price read "no product cost known", because the
// strawberries of the same order had none.
function test_produce_wholesaler_profitability_flags_the_line_without_a_cost()
{
	$profit = array('order_id' => 4, 'channel' => 'web', 'state' => 'incomplete', 'revenue' => 3000, 'cost_product' => 900);
	$lines = array(
		array('id' => 1, 'product_id' => 76, 'quantity' => 1, 'weight' => 1500),
		array('id' => 2, 'product_id' => 79, 'quantity' => 1, 'weight' => 1500),
	);

	$rows = erp_profitability_split($profit, $lines, array(1 => 900));
	pg_assert_same(array('final', 'incomplete'), array_column($rows, 'state'), 'only the line without a cost');

	$groups = array_column(erp_profitability_group($rows), 'incomplete', 'product_id');
	pg_assert_same(array(0, 1), array($groups[76], $groups[79]), 'and only its product');

	$rows = erp_profitability_split($profit, $lines, array());
	pg_assert_same(array('incomplete', 'incomplete'), array_column($rows, 'state'), 'no line has a cost of its own: which one lacks it is not known');

	$rows = erp_profitability_split($profit, $lines, array(1 => 400, 2 => 500));
	pg_assert_same(array('incomplete', 'incomplete'), array_column($rows, 'state'), 'incomplete by something else than a line');

	$rows = erp_profitability_split(array('state' => 'estimate') + $profit, $lines, array(1 => 900));
	pg_assert_same(array('estimate', 'estimate'), array_column($rows, 'state'), 'an estimate is the whole order\'s');
}

// "Break-even price 0.00" stood beside a product nobody knew the cost of.
function test_produce_wholesaler_no_break_even_price_without_a_cost()
{
	$body = pg_test_function_source('erp_profitability_break_evens');
	$skip = strpos($body, "\$group['incomplete'] > 0");
	pg_assert_true(($skip !== false) && ($skip < strpos($body, 'erp_order_profit_break_even(')), 'left out before the price is worked out');
}

// The slip in a box closed short listed every unit of the order.
function test_produce_wholesaler_slip_names_what_is_missing()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_packing_slip.php');
	pg_assert_contains('pg_pack_slip_missing((int) $ship_to[\'id\'])', $source);

	$names = array(79 => 'Strawberries');
	pg_assert_same('Missing from this parcel: Strawberries × 1', pg_pack_slip_missing_text(PG_PACK_SHORT, array(79 => 1), $names));
	pg_assert_same('', pg_pack_slip_missing_text(PG_PACK_SHORT, array(), $names), 'refunded meanwhile: nothing is missing');
	pg_assert_same('', pg_pack_slip_missing_text(PG_PACK_OPEN, array(79 => 1), $names), 'a pack still open');
	pg_assert_same('', pg_pack_slip_missing_text(1, array(79 => 1), $names), 'a pack finished since');
}

// Staff were told to press Payment Received, and the customer read "Money
// refunded", for goods refused at the door that were never paid.
function test_produce_wholesaler_return_of_an_order_on_account()
{
	$text = pg_return_refund_waiting_text(array('on_account' => true, 'erp' => array('invoice_id' => 7, 'invoice_number' => 'PGF7')));
	pg_assert_contains('enter 0', $text);
	pg_assert_contains('PGF7', $text, 'the invoice the goods come off');
	pg_assert_false(strpos($text, 'Payment Received') !== false, 'not the way of a transfer');

	$text = pg_return_refund_waiting_text(array('on_account' => true, 'erp' => array('invoice_id' => 0, 'invoice_number' => '')));
	pg_assert_contains('Issue its invoice first', $text, 'nothing to credit yet');

	pg_assert_contains('Payment Received', pg_return_refund_waiting_text(array('on_account' => false)), 'a transfer as before');

	$return = array('status' => 'refunded', 'refund_method' => 'manual', 'refund_amount' => '0');
	$order = array('erp_on_account' => '1', 'refunded_amount' => '0');
	pg_assert_same(true, pg_return_without_money($return, $order), 'nothing was given back');
	pg_assert_same(false, pg_return_without_money(array('refund_amount' => '2474') + $return, $order), 'money was');
	pg_assert_same(false, pg_return_without_money($return, array('refunded_amount' => '2474') + $order), 'it went back from the order screen');
	pg_assert_same(false, pg_return_without_money($return, array('erp_on_account' => '0') + $order), 'an order paid at once');
	pg_assert_same(false, pg_return_without_money(array('status' => 'received') + $return, $order), 'not settled yet');
	pg_assert_same(false, pg_return_without_money(array('status' => 'refunded'), $order), 'a return refunded before the refund was kept');
}

function test_produce_wholesaler_a_return_of_an_order_nobody_paid_gave_no_money_back()
{
	$return = array('status' => 'refunded', 'refund_method' => 'manual', 'refund_amount' => '0', 'refunded_at' => '1790000000');
	$order = array('total' => '154500', 'status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0', 'refunded_amount' => '0');

	pg_assert_same(true, pg_return_without_money($return, $order), 'the transfer had not arrived');
	pg_assert_same(true, pg_return_without_money($return, array('status' => 'cancelled') + $order), 'nor had it once the order is cancelled');
	pg_assert_same(true, pg_return_without_money($return, array('paid_at' => '1790000500') + $order), 'the rest was paid after the return was closed');
	pg_assert_same(false, pg_return_without_money($return, array('paid_at' => '1780000000') + $order), 'paid before: the money went back another way');
	pg_assert_same(false, pg_return_without_money($return, array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1') + $order), 'a charged card');
	pg_assert_same(false, pg_return_without_money($return, array('refunded_amount' => '500') + $order), 'it went back from the order screen');
}
