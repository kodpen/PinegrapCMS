<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * POST /products/{id}/image-details: the alt texts of a product's pictures.
 * The list itself is images of the product (resources/products.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/products.php');

// The texts a request gives, by the names the product's pictures are stored
// under. A picture is named by the address images gives, or by its file name.
// Pure.
//
// $names are the product's pictures, $base the site's address. Answers alts
// (name => text), problem ('' , 'unknown' for a picture the product does not
// have, 'text' for an alt that is missing, no text or too long) and at (the
// place of that entry in the request).
function api_product_image_details_read($entries, $names, $base) {

	$alts = array();

	foreach (array_values((array)$entries) as $at => $entry) {

		$url = (is_array($entry) && is_string($entry['url'] ?? null)) ? trim($entry['url']) : '';

		$name = ($url === '') ? '' : pg_product_view_own_picture(pg_product_picture_own_name($url, $base), $names);

		if (($name === '') && ($url !== '')) { $name = api_products_held_picture($url, $names); }

		if ($name === '') {

			return array('alts' => array(), 'problem' => 'unknown', 'at' => $at);

		}

		$alt = array_key_exists('alt', $entry) ? ($entry['alt'] ?? '') : null;

		if (!is_scalar($alt) || (mb_strlen(trim((string)$alt), 'UTF-8') > 255)) {

			return array('alts' => array(), 'problem' => 'text', 'at' => $at);

		}

		$alts[$name] = (string)$alt;

	}

	return array('alts' => $alts, 'problem' => '', 'at' => 0);

}

function api_products_image_details($params) {

	$id = (int)$params['id'];

	$product = api_row("SELECT id, name" . (api_catalog_bin_columns() ? ", recycled" : ", 0 AS recycled") . "
		FROM products WHERE id = '" . $id . "' LIMIT 1");

	if ($product === null) {

		api_fail_not_found(lang('Product'));

	}

	if (api_catalog_row_binned($product)) {

		api_fail(409, 'already_recycled', lang('This product is in the Recycle Bin. Restore it in the Catalog Manager first.'));

	}

	if (!pg_product_pictures_ready()) {

		api_fail(503, 'service_unavailable', lang('The alt texts of pictures need the database update of this version first.'));

	}

	$names = api_products_picture_names($id);

	$read = api_product_image_details_read($params['image_details'], $names, URL_SCHEME . HOSTNAME_SETTING . PATH);

	if ($read['problem'] !== '') {

		$url = $params['image_details'][$read['at']]['url'] ?? '';

		api_fail_validation(lang(array(
			'string' => ($read['problem'] === 'unknown')
				? 'The product has no picture {var:1}.'
				: 'The alt of the picture {var:1} is a text of at most 255 characters.',
			'vars'   => array(is_string($url) ? mb_substr($url, 0, 100) : '')
		)), 'image_details');

	}

	api_dry_run_stop('updated', 'product', array('id' => $id, 'fields' => count($read['alts'])));

	$app = api_current_app();

	$audit_before = pg_audit_fetch('products', $id);

	pg_product_images_write($id, $names, 'api_exec', array(), $read['alts']);

	api_exec("UPDATE products SET user = '" . (int)$app['owner']['id'] . "', timestamp = UNIX_TIMESTAMP() WHERE id = '" . $id . "' LIMIT 1");

	pg_audit_record('update', 'products', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'Product ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($product['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_tr_owner_auto_saved('product', $id, (int)$app['owner']['id']);

	pg_announce('product.updated', array('id' => $id, 'name' => $product['name']), array('listeners' => false));

	$row = api_row(api_product_select() . " WHERE products.id = '" . $id . "' LIMIT 1");

	api_ok(api_product_present($row, api_product_extras(array($id)), true));

}
