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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

// The body of a top-level function of includes/erp/profit.php, or ''.
function erp_profit_hunt_test_function_body($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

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

// One buyer without a contact typed in capitals on one order and in
// lower case on another: Turkish I, İ and ı fold apart under a plain
// lower-casing, so AYŞE YILMAZ and Ayşe Yılmaz were two By account rows.
function test_erp_profit_order_account_key_folds_turkish_capitals()
{
	$key = function ($customer) {
		return erp_profit_order_account_key(array('account_id' => 0, 'contact_id' => 0, 'customer' => $customer));
	};

	pg_assert_same($key('Ayşe Yılmaz'), $key('AYŞE YILMAZ'), 'a dotless ı and its capital I are one buyer');
	pg_assert_same($key('İrem Işık'), $key('irem ışık'), 'a dotted İ and its small i are one buyer');
	pg_assert_true($key('Ayşe Yılmaz') !== $key('Ayse Yilmaz'), 'other letters stay apart');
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

// A bundle line sold while one of its parts had no cost yet: that part's move
// holds 0 and the other's 40.00. Added up, the line read 40.00 as a known
// cost, understated with no note; it is now left to the missing-move path.
function test_erp_profit_move_costs_leave_out_a_line_with_an_uncosted_move()
{
	$costs = erp_profit_move_costs(array(
		array('line_id' => 5, 'kind' => 'sale', 'cost_total' => 4000),
		array('line_id' => 5, 'kind' => 'sale', 'cost_total' => 0),
		array('line_id' => 6, 'kind' => 'sale', 'cost_total' => 1500),
		array('line_id' => 6, 'kind' => 'sale', 'cost_total' => 2500),
		array('line_id' => 7, 'kind' => 'sales_return', 'cost_total' => 700),
		array('line_id' => 8, 'kind' => 'sale', 'cost_total' => 0),
	));

	pg_assert_false(isset($costs['sale:5']), 'a bundle line with a part of no cost has no known cost');
	pg_assert_same(4000, $costs['sale:6'] ?? null, 'every part costed adds up');
	pg_assert_same(700, $costs['sales_return:7'] ?? null, 'a return keeps its own key');
	pg_assert_false(isset($costs['sale:8']), 'a single move of no cost is unknown too');
}

// The report reads the line costs through erp_profit_move_costs(), not its
// own sum of the moves.
function test_erp_profit_report_reads_move_costs_through_the_helper()
{
	$body = erp_profit_hunt_test_function_body('erp_profit_report');

	pg_assert_true(strpos($body, 'erp_profit_move_costs(') !== false, 'the report uses erp_profit_move_costs()');
}

// A gift of money has no goods behind it: its cost is 0 and known. Goods
// without a cost, and a product deleted since (no type to read), stay
// unknown.
function test_erp_profit_donations_have_a_known_cost()
{
	$products = array(
		21 => array('product_id' => 21, 'cost' => 0, 'estimated' => 0, 'uncosted' => 4, 'lines' => 4),
		22 => array('product_id' => 22, 'cost' => 0, 'estimated' => 0, 'uncosted' => 1, 'lines' => 1),
		23 => array('product_id' => 23, 'cost' => 0, 'estimated' => 0, 'uncosted' => 2, 'lines' => 2),
		24 => array('product_id' => 24, 'cost' => 500, 'estimated' => 1, 'uncosted' => 0, 'lines' => 1),
	);
	$rows = array(
		21 => array('id' => 21, 'selection_type' => 'donation'),
		22 => array('id' => 22, 'selection_type' => 'quantity'),
		24 => array('id' => 24, 'selection_type' => 'donation'),
	);
	$costed = erp_profit_donations_costed($products, $rows);

	pg_assert_same(array(21 => 0, 22 => 1, 23 => 2, 24 => 0), array_map(function ($product) {
		return $product['uncosted'];
	}, $costed));
	pg_assert_same($products[24], $costed[24], 'a cost that is known stays');
}

// The note's count is what the products have left, so it and the marks of the
// By product rows cannot disagree, whichever part of the report met the line.
function test_erp_profit_report_counts_uncosted_lines_from_its_products()
{
	$body = erp_profit_hunt_test_function_body('erp_profit_report');

	pg_assert_contains('selection_type FROM products', $body);
	pg_assert_contains('$products = erp_profit_donations_costed($products, $names);', $body);
	pg_assert_contains("'uncosted_lines' => array_sum(array_column(\$products, 'uncosted')) + \$goods_lost['uncosted'],", $body);
	pg_assert_true(strpos($body, '$uncosted_lines') === false, 'no second count beside the products');
}
