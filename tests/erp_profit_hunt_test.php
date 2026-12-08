<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the profit and loss report (includes/erp/profit.php): the margin
 * of a period or row whose returns outweigh its sales, the account row an
 * uninvoiced order joins, and the cost of a bundle whose component has no
 * cost known.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

// The body of a top-level function of includes/erp/profit.php, or ''.
function erp_profit_hunt_test_function_body($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

	if (!preg_match('/\nfunction ' . preg_quote($name, '/') . '\s*\([^\n]*\)\s*\{(.*?)\n\}/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// A month of returns alone: net sales -500.00, the goods back at 300.00, a
// loss of 200.00. Two negatives divided gave +40%, a margin beside a loss.
function test_erp_profit_margin_needs_a_positive_revenue()
{
	pg_assert_same(null, erp_profit_margin(-20000, -50000), 'no margin on a negative revenue');
	pg_assert_same(null, erp_profit_margin(100, 0), 'no margin without revenue');
	pg_assert_same(25.0, erp_profit_margin(2500, 10000), 'a positive revenue keeps its margin');
	pg_assert_same(-12.5, erp_profit_margin(-1250, 10000), 'a loss on a positive revenue is a negative margin');
}

// Orders with no account and no contact each keep their own buyer: one
// shared key put them all under the first buyer's name.
function test_erp_profit_order_account_key_keeps_buyers_apart()
{
	pg_assert_same(7, erp_profit_order_account_key(array('account_id' => 7, 'contact_id' => 3, 'customer' => 'Ada')), 'an account joins the account row');
	pg_assert_same('c3', erp_profit_order_account_key(array('account_id' => 0, 'contact_id' => 3, 'customer' => 'Ada')), 'a contact has its own row');

	$ada = erp_profit_order_account_key(array('account_id' => 0, 'contact_id' => 0, 'customer' => 'Ada Lovelace'));
	$bob = erp_profit_order_account_key(array('account_id' => 0, 'contact_id' => 0, 'customer' => 'Bob Smith'));
	$ada_again = erp_profit_order_account_key(array('account_id' => 0, 'contact_id' => 0, 'customer' => 'ada lovelace'));

	pg_assert_true($ada !== $bob, 'two buyers without a contact are two rows');
	pg_assert_same($ada, $ada_again, 'one buyer without a contact is one row');
	pg_assert_true(is_string($ada) && ($ada !== 'c0'), 'never the shared c0 row');
}

// A bundle of two parts, one costed at 40.00 and one with no cost known:
// adding up the known part alone understated its cost with no note.
function test_erp_profit_bundle_unit_needs_every_component()
{
	$costs = array(11 => 4000, 12 => null, 13 => 1250);
	$unit_of = function ($product_id) use ($costs) {
		return $costs[$product_id] ?? null;
	};

	pg_assert_same(null, erp_profit_bundle_unit(array(array('product_id' => 11, 'quantity' => 1), array('product_id' => 12, 'quantity' => 2)), $unit_of), 'a part without a cost leaves the bundle without one');
	pg_assert_same(6500, erp_profit_bundle_unit(array(array('product_id' => 11, 'quantity' => 1), array('product_id' => 13, 'quantity' => 2)), $unit_of), 'every part costed adds up');
	pg_assert_same(null, erp_profit_bundle_unit(array(), $unit_of), 'no parts, no cost');
}

// An account that only had uninvoiced orders in the period took the first
// order's billing name (a walk-in sale has none: "#1043") as its title.
function test_erp_profit_report_names_order_accounts_by_their_card()
{
	$body = erp_profit_hunt_test_function_body('erp_profit_report');

	pg_assert_true($body !== '', 'erp_profit_report() found');
	pg_assert_true(strpos($body, 'FROM erp_accounts WHERE id IN (') !== false, 'the account rows of orders read the account card titles');
}
