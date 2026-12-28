<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_product_default_quantity() in includes/fn/ecommerce.php: the
 * quantity a checked, auto-selected or quick-added product enters the cart
 * with when no quantity box is shown. An empty or zero default is one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// NULL, '', 0 and negative defaults add one unit, never zero.
function test_order_form_default_quantity_empty_is_one()
{
	pg_assert_same(1, pg_product_default_quantity(null), 'null');
	pg_assert_same(1, pg_product_default_quantity(''), 'empty');
	pg_assert_same(1, pg_product_default_quantity('0'), 'zero text');
	pg_assert_same(1, pg_product_default_quantity(0), 'zero');
	pg_assert_same(1, pg_product_default_quantity(-3), 'negative');
	pg_assert_same(1, pg_product_default_quantity('abc'), 'not a number');
}

// A real default is kept as an integer.
function test_order_form_default_quantity_keeps_set_value()
{
	pg_assert_same(1, pg_product_default_quantity('1'), 'one');
	pg_assert_same(3, pg_product_default_quantity('3'), 'three text');
	pg_assert_same(12, pg_product_default_quantity(12), 'twelve');
}

// The quantity box of the classic product page starts with the product's own
// default; the products of a group share the box, so only what they agree on.
function test_order_form_default_quantity_product_page_box()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

	$tyre = array('selection_type' => 'quantity', 'default_quantity' => '4');
	$one = array('selection_type' => 'quantity', 'default_quantity' => null);
	$donation = array('selection_type' => 'donation', 'default_quantity' => '9');

	pg_assert_same(4, pg_catalog_quantity_start(array($tyre)), 'a product sold in fours');
	pg_assert_same(1, pg_catalog_quantity_start(array($one)), 'a product without a default');
	pg_assert_same(4, pg_catalog_quantity_start(array($tyre, $donation, $tyre)), 'the sizes of one tyre agree, a donation has no box');
	pg_assert_same(1, pg_catalog_quantity_start(array($tyre, $one)), 'products that do not agree start at one');
	pg_assert_same(1, pg_catalog_quantity_start(array()), 'no product');
}

// The page reads the column and gives the box its number once, for both layouts,
// and never over what the visitor typed.
function test_order_form_default_quantity_product_page_uses_it()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');

	pg_assert_same(2, preg_match_all('/^\s+(products\.)?default_quantity,$/m', $page), 'read for a product and for a group');
	pg_assert_true(strpos($page, "if (\$non_donation_products_exist && !\$form->field_in_session('quantity')) {
        \$form->assign_field_value('quantity', pg_catalog_quantity_start(\$products));") !== false, 'given to the box when nothing was typed');
}
