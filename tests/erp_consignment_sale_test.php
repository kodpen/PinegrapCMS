<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that sells pieces for their owners and enters each owner's
 * share as a purchase: the average cost after the only purchase is cancelled
 * (includes/erp/stock.php), the words a supplier reads about money the shop
 * paid (includes/erp/held_money.php), and what the ERP dashboard says of a
 * profit whose goods have no cost yet (includes/erp/profit.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/held_money.php');

function test_erp_cancelled_only_purchase_leaves_no_cost()
{
	pg_assert_same(true, erp_stock_cost_was_the_purchase(90000, 90000, 0),
		'a piece in the shop whose only purchase is cancelled has no known cost');
	pg_assert_same(false, erp_stock_cost_was_the_purchase(90000, 90000, 7),
		'another purchase still stands: its cost is a real one');
	pg_assert_same(false, erp_stock_cost_was_the_purchase(75000, 90000, 0),
		'an opening cost was averaged with the purchase: taking the purchase out gives it back');
	pg_assert_same(false, erp_stock_cost_was_the_purchase(0, 0, 0), 'a purchase at no price left no cost to take away');
}

function test_erp_supplier_is_not_asked_what_our_payment_is_for()
{
	pg_assert_same(lang('Please let us know which of your invoices you have set this money against.'), erp_held_money_request('purchase'),
		'the shop paid it, so the supplier is asked where they booked it');
	pg_assert_same(lang('Please let us know what this money is for.'), erp_held_money_request('sales'), 'a customer sent it, so the customer is asked what it is for');
}

function test_erp_dashboard_profit_says_when_a_cost_is_missing()
{
	$margin = erp_profit_margin(420000, 420000);

	pg_assert_same(lang(array('string' => 'Margin {var:1}', 'vars' => erp_profit_margin_text($margin))), erp_profit_month_note($margin, 0),
		'every cost known: the margin alone');

	$note = erp_profit_month_note($margin, 2);
	pg_assert_contains(erp_profit_margin_text($margin), $note, 'the margin stays');
	pg_assert_contains('2', $note, 'and the lines without a cost are counted');
}
