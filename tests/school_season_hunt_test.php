<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a small bookshop's school season: a barcode kept as a product's
 * GTIN is read by every screen that takes a scan, a visitor finds a product
 * by its brand, an order form names its products and says which one is sold
 * out, and the order of a counter sale names the customer it was made to.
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

// The body of one top-level function of a source file.
function school_season_body($relative, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

function test_a_scanned_gtin_names_one_product_or_none()
{
	pg_assert_same(0, pg_whole_code_choice(array()), 'no product');
	pg_assert_same(32, pg_whole_code_choice(array('32')), 'one product, as the database returns it');
	pg_assert_same(null, pg_whole_code_choice(array(32, 33)), 'two products: neither is taken');
}

function test_the_scan_screens_read_a_gtin()
{
	$scan = school_season_body('includes/fn/ecommerce.php', 'pg_barcode_scan_product');
	pg_assert_contains('pg_whole_code_product($code)', $scan, 'stock in, stock out and packing');
	pg_assert_true(strpos($scan, 'pg_barcode_scan_choice(') < strpos($scan, 'pg_whole_code_product('), 'a barcode or a product code of its own comes first');

	$whole = school_season_body('includes/fn/ecommerce.php', 'pg_whole_code_product');
	pg_assert_contains('pg_product_search_whole_sql($code)', $whole, 'the whole code, never a part of one');
	pg_assert_contains("pg_catalog_bin_live_sql('products')", $whole, 'a product in the Recycle Bin is not taken for a second one');

	pg_assert_contains('pg_whole_code_product($barcode)', school_season_body('includes/erp/products.php', 'erp_product_by_barcode'), 'the stock count and the invoice lines');
	pg_assert_contains('pg_whole_code_product($code)', school_season_body('includes/erp/stock_count_screen.php', 'erp_stock_count_code_refusal'), 'the count says why with barcodes off too');

	// The till looks among the products on sale and lets the seller pick.
	pg_assert_contains('pg_barcode_scan_product($code, false)', school_season_body('includes/local_sale.php', 'local_sale_find_product'), 'the till keeps its own rule');
}

function test_a_visitor_finds_a_product_by_its_brand()
{
	pg_assert_true(in_array('p.brand', pg_product_search_columns('site', 'p', false), true), 'the shop and the site search');
}

function test_the_order_form_names_its_products()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($source, "case 'order_form': {\n                // The classic order form");
	pg_assert_true($start !== false, 'the starter layout');
	$starter = substr($source, $start, 2500);

	pg_assert_contains("_bindings: { text: '__short_description' }", $starter, 'the product\'s name');
	pg_assert_false(strpos($starter, "_bindings: { text: '__name' }") !== false, 'not its ID / SKU');
}

function test_the_order_form_says_a_product_is_sold_out()
{
	$row = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'semantic', 'children' => array(), 'props' => array(
		'tag' => 'div', 'text' => 'x', '_bindings' => array('text' => '__out_of_stock_message', 'eo_visible_if' => 'order_form_unavailable')))));
	$product = array('id' => 32, 'name' => '978-3-10-000063-7', 'short_description' => 'Kein stille Mond', 'full_description' => '', 'image_name' => '',
		'selection_type' => 'checkbox', 'default_quantity' => 1, 'inventory' => 1, 'inventory_quantity' => 0, 'backorder' => 0,
		'out_of_stock_message' => '', 'available' => false, 'price_html' => '');

	$html = pg_of_row_html($row, $product, array(), true, '', 5);
	pg_assert_contains(h(lang('Out of stock')), $html, 'without a message of its own');

	$html = pg_of_row_html($row, array('out_of_stock_message' => '<p>Back in May</p>') + $product, array(), true, '', 5);
	pg_assert_contains('Back in May', $html, 'its own message');
	pg_assert_false(strpos($html, h(lang('Out of stock'))) !== false, 'which stands alone');

	$html = pg_of_row_html($row, array('available' => true, 'inventory_quantity' => 3) + $product, array(), true, '', 5);
	pg_assert_false(strpos($html, h(lang('Out of stock'))) !== false, 'one on the shelf says nothing');
}

function test_a_counter_sale_names_the_customer_it_was_made_to()
{
	pg_assert_same('Zofia Weiß', pg_order_view_no_contact_text(true, ' Zofia ', 'Weiß', ''), 'a person of an account without a contact');
	pg_assert_same('Grundschule Süd', pg_order_view_no_contact_text(true, '', '', 'Grundschule Süd'), 'a firm');
	pg_assert_same(lang('Walk-in customer'), pg_order_view_no_contact_text(true, '', '', ''), 'nobody was picked');
	pg_assert_same(lang('No contact'), pg_order_view_no_contact_text(false, 'Zofia', 'Weiß', ''), 'a web order: the missing contact is the fact');
}
