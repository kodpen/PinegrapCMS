<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the open-amount donation rule (pg_catalog_product_open_amount()
 * in includes/fn/widgets_catalog.php): a donation whose amount the visitor
 * types has no Add to Cart on a catalog card, and catalog_detail.php writes
 * no cart line of 0 for it, sending the visitor to the product page.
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

// A donation with no price is open; one with a price, or any other product,
// is not. Values read from the database are strings.
function test_catalog_product_open_amount()
{
	pg_assert_true(pg_catalog_product_open_amount(array('selection_type' => 'donation', 'price' => 0)), 'donation, price 0');
	pg_assert_true(pg_catalog_product_open_amount(array('selection_type' => 'donation', 'price' => '0')), 'read from the database');
	pg_assert_true(pg_catalog_product_open_amount(array('selection_type' => 'donation')), 'no price given');
	pg_assert_false(pg_catalog_product_open_amount(array('selection_type' => 'donation', 'price' => '2500')), 'fixed-amount donation');
	pg_assert_false(pg_catalog_product_open_amount(array('selection_type' => 'checkbox', 'price' => 0)), 'a free product');
	pg_assert_false(pg_catalog_product_open_amount(array('price' => 0)), 'no selection type read');
}

// The catalog card drops the button by the out-of-stock path, and the rows
// it reads carry the selection type.
function test_catalog_card_strips_add_to_cart_for_open_amount()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains("if ((!empty(\$out_of_stock) || pg_catalog_product_open_amount(\$p) || isset(\$_pg_ticket_only[\$pid]))\n            && strpos(\$rendered, 'data-pg-catalog-atc=\"1\"') !== false)", $src, 'the strip covers them, and a ticket of an event');
	pg_assert_contains("products.price, products.image_name, products.timestamp,\n                 products.selection_type,", $src, 'the listing reads the selection type');
}

// catalog_detail.php refuses a donation line of 0 and sends the visitor to
// the product page before add_order_item().
function test_catalog_detail_refuses_zero_donation()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/catalog_detail.php');
	$guard = strpos($src, 'if ($donation_amount <= 0) {');
	$add = strpos($src, "\nadd_order_item(");
	pg_assert_true($guard !== false, 'the guard is there');
	pg_assert_true($guard < $add, 'before the line is written');
	pg_assert_contains('pg_sw_catalog_detail_page_name(0)', substr($src, $guard, 1200), 'to the product page');
	pg_assert_contains("        address_name,\n", $src, 'the address is read');
}
