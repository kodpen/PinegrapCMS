<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * GET and PATCH /products/{id}/sale-settings: what the product screen settles
 * about a product's sale beside its price. The rules are those of
 * includes/api/product_sale_settings.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/product_sale_settings.php');
require_once(dirname(__FILE__) . '/products.php');

function api_products_sale_settings_get($params) {

	$id = (int)$params['id'];

	if (api_row("SELECT id FROM products WHERE id = '" . $id . "' LIMIT 1") === null) {

		api_fail_not_found(lang('Product'));

	}

	api_ok(api_product_sale_stored($id));

}

function api_products_sale_settings_update($params) {

	$id = (int)$params['id'];
	$product = api_row("SELECT id, name" . (api_catalog_bin_columns() ? ", recycled" : ", 0 AS recycled") . "
		FROM products WHERE id = '" . $id . "' LIMIT 1");

	if ($product === null) {

		api_fail_not_found(lang('Product'));

	}

	if (api_catalog_row_binned($product)) {

		api_fail(409, 'already_recycled', lang('This product is in the Recycle Bin. Restore it in the Catalog Manager first.'));

	}

	$app = api_current_app();
	$stored = api_product_sale_stored($id);
	$read = api_product_read_or_fail(api_product_sale_read($params, $stored, api_product_sale_site($id, $app['owner'])));

	api_dry_run_stop('updated', 'product', array('id' => $id, 'fields' => count($read['columns']) + (($read['form_values'] === null) ? 0 : 1)));

	// What the product has already is no change: nothing is written or told.
	if (!$read['columns'] && ($read['form_values'] === null)) {

		api_ok($stored);

	}

	$audit_before = pg_audit_fetch('products', $id);

	api_product_sale_write($id, $read);

	api_exec("UPDATE products SET user = '" . (int)$app['owner']['id'] . "', timestamp = UNIX_TIMESTAMP() WHERE id = '" . $id . "' LIMIT 1");

	pg_audit_record('update', 'products', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'Product ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($product['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_announce('product.updated', array('id' => $id, 'name' => $product['name']), array('listeners' => false));

	if (function_exists('pg_marketplace_product_changed')) {

		pg_marketplace_product_changed($id);

	}

	api_ok(api_product_sale_stored($id));

}
