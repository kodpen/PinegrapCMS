<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the legacy storefront pages which show an offer's reduced price
 * also print the price before the discount beside it, as the Catalog page
 * does (includes/fn/price_history.php, pg_price_reference_html()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The Catalog Detail page reads the reference of the product it shows, prints
// it under the price in the system layout and hands it to a custom layout.
function test_price_reference_catalog_detail_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');

	pg_assert_contains('pg_price_reference_catalog_items(array($item), $discounted_product_prices)', $source, 'the product shown is read');
	pg_assert_contains('$output_price .= $reference_price_info;', $source, 'the system layout prints the line');
	pg_assert_contains("'reference_price_info' => \$reference_price_info,", $source, 'a custom layout gets the line');
	pg_assert_contains("'reference_label' => \$reference_label,", $source, 'a custom layout gets the label');
	pg_assert_contains("'reference_price' => \$reference_price,", $source, 'a custom layout gets the amount');
}

// The Search Results page reads the references of the products it lists in
// one go and prints each under the product's price.
function test_price_reference_search_results_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_search_results.php');

	pg_assert_contains('$reference_prices = pg_price_reference_catalog_items($catalog_items, $discounted_product_prices);', $source, 'the list is read once');
	pg_assert_contains("\$output_price .= pg_price_reference_html(isset(\$reference_prices[\$item['id']]) ? \$reference_prices[\$item['id']] : null);", $source, 'a product prints its line');
}

// The Order Form page reads the references of its products once and prints
// each under the product's price; a custom layout gets the line, the label
// and the amount, and its starter layout prints the line.
function test_price_reference_order_form_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_order_form.php');

	pg_assert_same(1, substr_count($source, 'pg_price_reference_page('), 'the form is read once');
	pg_assert_contains('pg_price_reference_page(pg_price_reference_page_items($products, $discounted_product_prices))', $source, 'its products are read');
	pg_assert_same(3, substr_count($source, ". pg_price_reference_html(isset(\$reference_prices[\$product['id']]) ? \$reference_prices[\$product['id']] : null);"), 'each price of the system layout prints its line');
	pg_assert_contains("\$product['reference_price_info'] = pg_price_reference_html(\$product_reference);", $source, 'a custom layout gets the line');
	pg_assert_contains("\$product['reference_label'] = pg_price_reference_label(\$product_reference);", $source, 'a custom layout gets the label');

	$starter = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/order_form.php');
	pg_assert_contains("<?=\$product['reference_price_info']?>", $starter, 'the starter layout prints the line');
}

// The order form widget reads the references of its products once and puts
// the line after each product's price.
function test_price_reference_order_form_widget()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_form.php');

	pg_assert_same(1, substr_count($source, 'pg_price_reference_page('), 'the form is read once');
	pg_assert_contains('pg_price_reference_page(pg_price_reference_page_items($products, $discounted))', $source, 'its products are read');
	pg_assert_contains('. pg_price_reference_html(isset($references[(int)$id]) ? $references[(int)$id] : null);', $source, 'the line after the price');
}
