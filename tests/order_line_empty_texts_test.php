<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order prints for a line with an empty text: a recurring
 * product without a Payment Period wrote "Undefined array key" warnings in
 * the Order Preview and the receipts and left empty commas in the plain-text
 * receipt, and a product with only a Product ID / SKU, or only a name, was
 * printed with a dash beside nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php';

function order_line_empty_texts_source($file)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// Every layout adds a recurring line through the one function that starts a
// period the list does not hold.
function test_order_screens_add_a_payment_period_through_one_function()
{
	foreach (array('get_order_preview.php' => 2, 'get_order_receipt.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		$source = order_line_empty_texts_source($file);

		pg_assert_same($count, substr_count($source, '$payment_periods = pg_order_view_period_add($payment_periods, '), $file);
		pg_assert_same(0, preg_match('/\$payment_periods\[.+\]\[\'(subtotal|tax)\'\] \+=/', $source), $file . ' adds to no missing sum');
	}
}

function test_order_view_period_add_starts_an_empty_period()
{
	$periods = array('Monthly' => array('exists' => false, 'subtotal' => 0, 'tax' => 0));
	$periods = pg_order_view_period_add($periods, '', 25, 5);
	$periods = pg_order_view_period_add($periods, null, 10, 2);

	pg_assert_same(true, $periods['']['exists']);
	pg_assert_same(35, $periods['']['subtotal']);
	pg_assert_same(7, $periods['']['tax']);
	pg_assert_same(false, $periods['Monthly']['exists']);
}

// The plain-text receipt's lines: an empty part takes its comma with it.
function test_order_receipt_plain_parts()
{
	pg_assert_same('BOX - Coffee box, Monthly, 25.00', pg_order_receipt_plain_parts(array('BOX - Coffee box', 'Monthly', '25.00')));
	pg_assert_same('BOX - Coffee box, 25.00', pg_order_receipt_plain_parts(array('BOX - Coffee box', '', '25.00')));
	pg_assert_same('0, 25.00', pg_order_receipt_plain_parts(array('0', null, '25.00')), 'a zero is a text');
	pg_assert_same('', pg_order_receipt_plain_parts(array('', null)));
}

function test_order_receipt_plain_text_names_a_product_without_a_lonely_dash()
{
	$source = order_line_empty_texts_source('get_order_receipt_in_plain_text.php');

	pg_assert_same(2, substr_count($source, 'pg_product_pair_name($name, $short_description)'), 'both lists');
	pg_assert_same(0, substr_count($source, "\$name . ' - ' . \$short_description"));
	// The event and the pre-order words follow an empty name the same way.
	pg_assert_same(0, substr_count($source, "\$short_description .= ' - '"));
}

function test_sold_out_notices_and_commissions_name_a_product_without_a_lonely_dash()
{
	pg_assert_contains("pg_product_pair_name(\$line['product_name'], \$line['short_description'])", order_line_empty_texts_source('includes/fn/order_completion.php'));
	pg_assert_contains("pg_product_pair_name(\$component['name'], \$component['short_description'])", order_line_empty_texts_source('includes/fn/bundles.php'));

	$commissions = order_line_empty_texts_source('includes/fn/commission_list.php');
	pg_assert_same(3, substr_count($commissions, 'pg_product_pair_name('), 'both lists and the detail');
	pg_assert_same(0, preg_match("/\\? ' - ' \\. \\\$\\w+\\['product_short_description'\\]/", $commissions));
}
