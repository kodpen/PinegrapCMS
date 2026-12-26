<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures a product shows by a way to look at it (an attribute of the
 * use "view": lit and unlit, on a model). An option of a view is bound to one
 * of the product's own pictures, in products_attributes_xref.image_name; a
 * picture taken off the product leaves it. What a save of the product screen
 * and a writer of the product's pictures make of these rows is here.
 *
 * Loaded where a product is drawn or written (require_once), not by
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

/**
 * The product's own picture of a name, as the product spells it; '' when it
 * has none. File names are compared as the picture readers compare them,
 * without the case. Pure.
 *
 * @param string   $name
 * @param string[] $own  the product's pictures
 * @return string
 */
function pg_product_view_own_picture($name, $own)
{
    $key = mb_strtolower(trim((string) $name), 'UTF-8');

    foreach (($key === '') ? array() : $own as $picture) {
        if (mb_strtolower(trim((string) $picture), 'UTF-8') === $key) {
            return (string) $picture;
        }
    }

    return '';
}

/**
 * What the product screen posted of its slots: only those that stand
 * differently from how the screen was opened. Pure.
 *
 * @param array $post
 * @return array option id => the picture chosen, '' for none
 */
function pg_product_view_posted($post)
{
    $changed = array();
    $were = is_array($post['view_were'] ?? null) ? $post['view_were'] : array();

    foreach (is_array($post['view_pictures'] ?? null) ? $post['view_pictures'] : array() as $option_id => $picture) {
        if (((int) $option_id > 0) && is_string($picture) && is_string($were[$option_id] ?? null) && ($picture !== $were[$option_id])) {
            $changed[(int) $option_id] = $picture;
        }
    }

    return $changed;
}

/**
 * A product's rows of its views after a save. A slot nobody changed keeps
 * what is stored now, which may be another person's; a row whose picture the
 * product has no more goes. Pure.
 *
 * @param array    $rows    attribute_id, option_id, image_name, in order
 * @param array    $posted  pg_product_view_posted()
 * @param array    $options option id => attribute id, of the views alone
 * @param string[] $own     the product's pictures
 * @return array the rows, those that stay untouched
 */
function pg_product_view_rows_after($rows, $posted, $options, $own)
{
    $after = array();

    foreach ($rows as $row) {
        $option_id = (int) $row['option_id'];

        if (isset($posted[$option_id]) && isset($options[$option_id])) {
            $row['image_name'] = pg_product_view_own_picture($posted[$option_id], $own);
            unset($posted[$option_id]);

            if ($row['image_name'] === '') {
                continue;
            }
        } elseif (((string) $row['image_name'] !== '') && (pg_product_view_own_picture($row['image_name'], $own) === '')) {
            continue;
        }

        $after[] = $row;
    }

    foreach ($posted as $option_id => $picture) {
        $picture = pg_product_view_own_picture($picture, $own);

        if (isset($options[$option_id]) && ($picture !== '')) {
            $after[] = array('attribute_id' => $options[$option_id], 'option_id' => $option_id, 'image_name' => $picture);
        }
    }

    return $after;
}

/**
 * A product's pictures as they are stored: the cover, then the gallery.
 *
 * @param int $product_id
 * @return string[]
 */
function pg_product_view_own_pictures($product_id)
{
    return array_column((array) db_items("SELECT image_name AS picture FROM products WHERE id = '" . (int) $product_id . "'
        UNION ALL SELECT file_name AS picture FROM products_images_xref WHERE product = '" . (int) $product_id . "'"), 'picture');
}

/**
 * Called by every writer of a product's whole list of pictures: an option
 * bound to a picture that left the list loses it, one whose picture is kept
 * under another name follows it.
 *
 * @param int           $product_id
 * @param string[]|null $images the product's pictures now, null to read them
 * @param array         $moved  old name => the name it is kept under now
 * @param callable      $exec   runs one statement: db(), or api_exec() for the API
 */
function pg_product_view_pictures_keep($product_id, $images = null, $moved = array(), $exec = 'db')
{
    $views = pg_product_attribute_kinds_ready() ? pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW) : array();

    foreach ($views ? (array) db_items("SELECT attribute_id, option_id, image_name FROM products_attributes_xref
        WHERE (product_id = '" . (int) $product_id . "') AND (image_name <> '') AND (attribute_id IN (" . implode(',', $views) . "))") : array() as $row) {
        $images = ($images === null) ? pg_product_view_own_pictures($product_id) : $images;
        $picture = pg_product_view_own_picture($moved[$row['image_name']] ?? $row['image_name'], $images);
        $where = " WHERE (product_id = '" . (int) $product_id . "') AND (attribute_id = '" . (int) $row['attribute_id'] . "') AND (option_id = '" . (int) $row['option_id'] . "')";

        if ($picture === '') {
            call_user_func($exec, "DELETE FROM products_attributes_xref" . $where);
        } elseif ($picture !== $row['image_name']) {
            call_user_func($exec, "UPDATE products_attributes_xref SET image_name = '" . e($picture) . "'" . $where);
        }
    }
}
