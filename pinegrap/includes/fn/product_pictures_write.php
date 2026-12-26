<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's pictures written whole: the first is products.image_name, the
 * rest the rows of products_images_xref. Every path that gives a product its
 * pictures (the product screens, a copy, an import, the external API, a
 * change applied in the Workspace, a picture fetched into Files) writes them
 * through pg_product_images_write(); they are read back in the same order
 * with pg_product_more_images().
 *
 * Loaded where a product's pictures are written (require_once), not by
 * functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_view_pictures.php');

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
 * Rewrites a product's pictures; an option of a view bound to one that is
 * gone loses it (product_view_pictures.php).
 *
 * @param int      $product_id
 * @param string[] $images file names, the main picture first
 * @param callable $exec   runs one statement: db(), or api_exec() for the API
 * @param array    $moved  old name => the name a picture is kept under now
 */
function pg_product_images_write($product_id, $images, $exec = 'db', $moved = array())
{
    foreach (pg_product_images_statements($product_id, $images) as $sql) {
        call_user_func($exec, $sql);
    }

    pg_product_view_pictures_keep($product_id, $images, $moved, $exec);
}

/**
 * A product's pictures as they are stored: the main one, '' when it has
 * none, then the gallery.
 *
 * @param int $product_id
 * @return string[]
 */
function pg_product_images_stored($product_id)
{
    $product_id = (int) $product_id;

    return array_merge(
        array((string) db_value("SELECT image_name FROM products WHERE id = '" . $product_id . "'")),
        pg_product_more_images(array($product_id))[$product_id] ?? array());
}

/**
 * Gives a copied product the pictures of the one it was copied from.
 *
 * @param int $product_id     the product copied
 * @param int $new_product_id its copy
 */
function pg_product_images_copy($product_id, $new_product_id)
{
    pg_product_images_write($new_product_id, pg_product_images_stored($product_id));
}
