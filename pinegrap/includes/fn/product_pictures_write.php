<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's pictures written whole: the first is products.image_name, the
 * rest the rows of products_images_xref in the order of their sort_order;
 * each has an alt text of its own (products.image_alt, products_images_xref.alt).
 * Every path that gives a product its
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
 * Whether the pictures have a stored order and an alt text: sort_order is the
 * last column its update step adds.
 *
 * @return bool
 */
function pg_product_pictures_ready()
{
    return pg_schema_has('products_images_xref', 'sort_order');
}

/**
 * What a picture's alt text is kept under: its name without the case, as the
 * picture readers compare names. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_product_picture_key($name)
{
    return mb_strtolower(trim((string) $name), 'UTF-8');
}

/**
 * An alt text as it is stored: one line, at most what the column holds. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_product_picture_alt_text($text)
{
    return mb_substr(trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', (string) $text)), 0, 255, 'UTF-8');
}

/**
 * The alt texts of some products' pictures.
 *
 * @param int[] $product_ids
 * @return array product id => pg_product_picture_key() => text, those with a
 *               text alone
 */
function pg_product_image_alts($product_ids)
{
    $ids = implode(',', array_filter(array_unique(array_map('intval', (array) $product_ids))));
    $alts = array();

    foreach ((($ids !== '') && pg_product_pictures_ready()) ? (array) db_items("SELECT id AS product, image_name AS file_name, image_alt AS alt FROM products WHERE (id IN (" . $ids . ")) AND (image_alt != '')
        UNION ALL SELECT product, file_name, alt FROM products_images_xref WHERE (product IN (" . $ids . ")) AND (alt != '')") : array() as $row) {
        $alts += array((int) $row['product'] => array());
        $alts[(int) $row['product']] += array(pg_product_picture_key($row['file_name']) => (string) $row['alt']);
    }

    return $alts;
}

/**
 * The statements that rewrite a product's pictures: the main picture on the
 * row, the gallery rewritten (an empty list takes every picture off). Pure
 * but for the escaping.
 *
 * @param int        $product_id
 * @param string[]   $images file names, the main picture first
 * @param array|null $alts   pg_product_picture_key() => alt text, null before
 *                           the update that adds the order and the texts
 * @return string[]
 */
function pg_product_images_statements($product_id, $images, $alts = null)
{
    $product_id = (int) $product_id;
    $images = array_values(array_map('strval', (array) $images));
    $alt = function ($image) use ($alts) {
        return "'" . e($alts[pg_product_picture_key($image)] ?? '') . "'";
    };
    $cover = $images ? $images[0] : '';
    $out = array(
        "UPDATE products SET image_name = '" . e($cover) . "'" . (($alts === null) ? '' : ', image_alt = ' . $alt($cover)) . " WHERE id = '" . $product_id . "' LIMIT 1",
        "DELETE FROM products_images_xref WHERE product = '" . $product_id . "'",
    );

    foreach (array_slice($images, 1) as $index => $image) {
        $out[] = "INSERT INTO products_images_xref (product, file_name" . (($alts === null) ? '' : ', sort_order, alt') . ")
            VALUES ('" . $product_id . "', '" . e($image) . "'" . (($alts === null) ? '' : ", '" . ($index + 1) . "', " . $alt($image)) . ")";
    }

    return $out;
}

/**
 * Rewrites a product's pictures. One that stays keeps its alt text unless
 * $alts names it; one that is gone takes its text with it, and an option of a
 * view bound to it loses it (product_view_pictures.php).
 *
 * Called before the product's own row is written with another image_name: the
 * stored text of the main picture is read by the name beside it.
 *
 * @param int      $product_id
 * @param string[] $images file names, the main picture first
 * @param callable $exec   runs one statement: db(), or api_exec() for the API
 * @param array    $moved  old name => the name a picture is kept under now
 * @param array    $alts   file name => its new alt text, '' for none
 */
function pg_product_images_write($product_id, $images, $exec = 'db', $moved = array(), $alts = array())
{
    $texts = null;

    if (pg_product_pictures_ready()) {
        $texts = pg_product_image_alts(array($product_id))[(int) $product_id] ?? array();

        foreach ($moved as $old => $new) {
            $texts += isset($texts[pg_product_picture_key($old)]) ? array(pg_product_picture_key($new) => $texts[pg_product_picture_key($old)]) : array();
        }

        foreach ($alts as $name => $alt) {
            $texts[pg_product_picture_key($name)] = pg_product_picture_alt_text($alt);
        }
    }

    foreach (pg_product_images_statements($product_id, $images, $texts) as $sql) {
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
 * Gives a copied product the pictures of the one it was copied from, in their
 * order and with their alt texts.
 *
 * @param int $product_id     the product copied
 * @param int $new_product_id its copy
 */
function pg_product_images_copy($product_id, $new_product_id)
{
    pg_product_images_write($new_product_id, pg_product_images_stored($product_id), 'db', array(), pg_product_image_alts(array($product_id))[(int) $product_id] ?? array());
}
