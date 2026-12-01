<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's product creates announce product.created
 * (pg_product_announce_created()): Create Product, Duplicate on the product
 * screen and Duplicate Products, as the API and the Workspace do, so a
 * webhook subscriber or a flow started by "A new product was added" hears
 * about a product made on the panel too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_product_announce_created_body()
{
	$body = pg_test_function_source('pg_product_announce_created');

	pg_assert_contains("pg_announce('product.created', array('id' => ", $body);
	pg_assert_contains('SELECT id, name FROM products WHERE id IN (', $body, 'the names in one read');
}

function test_panel_product_creates_announce()
{
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_product.php');
	$save = strpos($add, '$result = pg_pb_save_new_product();');
	$announce = strpos($add, "pg_product_announce_created(\$result['product_ids']);");

	pg_assert_true(($save !== false) && ($announce !== false) && ($announce > $save), 'Create Product, every product of a set');

	pg_assert_contains('pg_product_announce_created(array($new_product_id));', (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_product.php'), 'Duplicate');
	pg_assert_contains('pg_product_announce_created(array($new_product_id));', (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_products.php'), 'Duplicate Products');
}
