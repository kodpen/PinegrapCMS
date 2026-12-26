<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's pictures and its options written whole: the first picture is
 * products.image_name, the rest the rows of products_images_xref; the options
 * are the rows of products_attributes_xref, one option per attribute in the
 * order given. The external API's product update and a change applied in the
 * Workspace write them through these, so both leave the same rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The statements that rewrite a product's pictures: the main picture on the
 * row, the gallery rewritten (an empty list takes every picture off). Pure
 * but for the escaping.
 *
 * @param int      $product_id
 * @param string[] $images file names, the main picture first
 * @return string[]
 */
function pg_product_images_statements($product_id, $images)
{
    $product_id = (int) $product_id;
    $images = array_values(array_map('strval', (array) $images));
    $out = array(
        "UPDATE products SET image_name = '" . e($images ? $images[0] : '') . "' WHERE id = '" . $product_id . "' LIMIT 1",
        "DELETE FROM products_images_xref WHERE product = '" . $product_id . "'",
    );

    foreach (array_slice($images, 1) as $image) {
        $out[] = "INSERT INTO products_images_xref (product, file_name) VALUES ('" . $product_id . "', '" . e($image) . "')";
    }

    return $out;
}

/**
 * The statements that rewrite a product's options, numbered in the order
 * given. Pure.
 *
 * @param int   $product_id
 * @param array $pairs each attribute_id, option_id, and image_name where the
 *                     option has a picture of the product
 * @return string[]
 */
function pg_product_options_statements($product_id, $pairs)
{
    $product_id = (int) $product_id;
    $out = array("DELETE FROM products_attributes_xref WHERE product_id = '" . $product_id . "'");
    $sort_order = 0;

    foreach ((array) $pairs as $pair) {
        $sort_order++;
        $image = (string) ($pair['image_name'] ?? '');
        $out[] = "INSERT INTO products_attributes_xref (product_id, attribute_id, option_id, sort_order" . (($image !== '') ? ', image_name' : '') . ")
            VALUES ('" . $product_id . "', '" . (int) $pair['attribute_id'] . "', '" . (int) $pair['option_id'] . "', '" . $sort_order . "'" . (($image !== '') ? ", '" . e($image) . "'" : '') . ")";
    }

    return $out;
}

/**
 * Rewrites a product's pictures; an option bound to one that is gone loses
 * it (product_view_pictures.php).
 *
 * @param int      $product_id
 * @param string[] $images
 * @param callable $exec  runs one statement: db(), or api_exec() for the API
 * @param array    $moved old name => the name a picture is kept under now
 */
function pg_product_images_write($product_id, $images, $exec = 'db', $moved = array())
{
    foreach (pg_product_images_statements($product_id, $images) as $sql) {
        call_user_func($exec, $sql);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_pictures.php');
    pg_product_view_pictures_keep($product_id, $images, $moved, $exec);
}

/**
 * Rewrites a product's options. An option that stays keeps its picture
 * unless the pair names one.
 *
 * @param int      $product_id
 * @param array    $pairs
 * @param callable $exec
 */
function pg_product_options_write($product_id, $pairs, $exec = 'db')
{
    $pictures = array();

    foreach (pg_product_attribute_kinds_ready() ? (array) db_items("SELECT attribute_id, option_id, image_name FROM products_attributes_xref
        WHERE product_id = '" . (int) $product_id . "' AND image_name <> ''") : array() as $row) {
        $pictures[(int) $row['attribute_id'] . ':' . (int) $row['option_id']] = array('image_name' => $row['image_name']);
    }

    $pairs = array_map(function ($pair) use ($pictures) {
        return $pair + ($pictures[(int) $pair['attribute_id'] . ':' . (int) $pair['option_id']] ?? array());
    }, (array) $pairs);

    foreach (pg_product_options_statements($product_id, $pairs) as $sql) {
        call_user_func($exec, $sql);
    }
}
