<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product pictures a page of the shop draws: one whose file was deleted
 * in the File Manager is no picture, so the page draws what it draws for a
 * product without one and the browser asks for no file that is gone. A page
 * asks once for all its products. What counts as deleted is decided in
 * product_own_picture.php, which the panel's lists read too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The rows of a page of the shop with the pictures it may draw: a name whose
 * file was deleted becomes the first picture of the product's gallery that is
 * there, or ''. A product group has its main picture alone.
 *
 * The File Manager is asked once for all rows, in two queries for up to 200
 * names; the gallery is read only for the products whose main picture is
 * gone.
 *
 * @param array  $rows     with their keys; a row whose 'type' is another kind
 *                         of record than 'product' is no product
 * @param string $id_key   the column of the product's id, '' for rows that
 *                         are no products
 * @param string $name_key the column of the picture's name
 * @return array the rows
 */
function pg_shop_rows_pictures($rows, $id_key = 'id', $name_key = 'image_name')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $rows = is_array($rows) ? $rows : array();
    $shown = pg_product_rows_pictures_shown($rows, $name_key);
    $gone = array();

    // One entry a product: an order can have several lines of it.
    foreach ($rows as $index => $row) {
        $id = ($id_key !== '') ? (int) ($row[$id_key] ?? 0) : 0;

        if (($id > 0) && (($row['type'] ?? 'product') === 'product')
            && (trim((string) ($row[$name_key] ?? '')) !== '') && ($shown[$index][$name_key] === '')) {
            $gone[$id] = array('id' => $id, 'image_name' => $row[$name_key]);
        }
    }

    $more_images = $gone ? pg_product_more_images(array_keys($gone)) : array();

    if (!$more_images) {
        return $shown;
    }

    $instead = pg_product_rows_pictures_shown($gone, 'image_name', $more_images);

    foreach ($shown as $index => $row) {
        $id = (int) ($row[$id_key] ?? 0);

        if (isset($instead[$id]) && (($row['type'] ?? 'product') === 'product')) {
            $shown[$index][$name_key] = $instead[$id]['image_name'];
        }
    }

    return $shown;
}

/**
 * The names of an item's further pictures, in the order the shop saved.
 *
 * @param int  $id
 * @param bool $product false for a product group
 * @return string[]
 */
function pg_shop_gallery($id, $product = true)
{
    $id = (int) $id;

    if ($product) {
        return pg_product_more_images(array($id))[$id] ?? array();
    }

    return db_values("SELECT file_name FROM product_groups_images_xref WHERE product_group = '" . $id . "'");
}

/**
 * The pictures one product page may draw: the main one, with the first of the
 * gallery that is there in place of one that is gone, and the rest of the
 * gallery.
 *
 * @param mixed $image_name the main picture
 * @param array $gallery    the other names, in the shop's order
 * @param bool  $product    false for a product group, whose main picture
 *                          nothing stands in for
 * @return array image_name, gallery
 */
function pg_shop_item_pictures($image_name, $gallery, $product = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $more_images = array(1 => array_values((array) $gallery));
    $rows = pg_product_rows_pictures_shown(array(
        array('id' => 1, 'type' => $product ? 'product' : 'product group', 'image_name' => (string) $image_name),
    ), 'image_name', $more_images);

    return array('image_name' => (string) $rows[0]['image_name'], 'gallery' => $more_images[1]);
}

/**
 * The picture of one product or product group.
 *
 * @param mixed $image_name
 * @param int   $product_id 0 for a product group
 * @return string '' for none
 */
function pg_shop_picture($image_name, $product_id = 0)
{
    $rows = pg_shop_rows_pictures(array(array('id' => (int) $product_id, 'image_name' => (string) $image_name)));

    return (string) $rows[0]['image_name'];
}

/**
 * The pictures of some products by their ids, read once for all of them.
 *
 * @param array $product_ids
 * @return array product id => name, '' or no entry for none
 */
function pg_shop_product_pictures($product_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $product_ids)));

    return $ids ? array_column(pg_shop_rows_pictures(db_items(
        "SELECT id, image_name FROM products WHERE (id IN (" . implode(',', $ids) . ")) AND (image_name != '')")), 'image_name', 'id') : array();
}

/**
 * The pictures of the products of an order, read once for all its lines and
 * recipients.
 *
 * @param int $order_id
 * @return array product id => name, '' for none
 */
function pg_shop_order_pictures($order_id)
{
    return array_column(pg_shop_rows_pictures(db_items(
        "SELECT DISTINCT products.id, products.image_name
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (products.image_name != '')")), 'image_name', 'id');
}

/**
 * The code of a catalog item with its picture loop written out: the part
 * between ^^image_loop_start^^ and ^^image_loop_end^^ once for each picture.
 * Without a picture the code is not printed. Pure.
 *
 * @param string   $code
 * @param string[] $addresses the pictures' addresses
 * @param string   $alt       what ^^image_alt^^ says
 * @return string $code as it is when it has no picture loop
 */
function pg_shop_code_with_pictures($code, $addresses, $alt)
{
    $code = (string) $code;
    $start = strpos($code, '^^image_loop_start^^');
    $end = strpos($code, '^^image_loop_end^^');

    if (($start === false) || ($end === false) || ($end < $start) || (strpos($code, '^^image_url^^') === false)) {
        return $code;
    }

    $part = substr($code, $start + 20, $end - $start - 20);
    $pictures = '';

    foreach ($addresses as $address) {
        if ((string) $address !== '') {
            $pictures .= str_replace('^^image_url^^', $address, str_replace('^^image_alt^^', $alt, $part));
        }
    }

    return ($pictures !== '') ? substr($code, 0, $start) . $pictures . substr($code, $end + 18) : '';
}
