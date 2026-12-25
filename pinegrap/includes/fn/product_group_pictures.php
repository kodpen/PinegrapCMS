<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product group's pictures as one list: the cover (product_groups.image_name)
 * first, then the further ones (product_groups_images_xref), as Edit Product
 * Group shows and saves them. Read and written here for a Workspace change
 * and the Site API.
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
 * The cover and the further pictures as one list, each once. Pure.
 *
 * @param string   $cover
 * @param string[] $more
 * @return string[]
 */
function pg_product_group_pictures_list($cover, $more)
{
    return array_values(array_unique(array_filter(array_map(function ($name) {
        return trim((string) $name);
    }, array_merge(array($cover), (array) $more)), 'strlen')));
}

/**
 * The pictures of a group, the cover first. The table has no order column:
 * the further ones come in the order they were written, as on the screen.
 *
 * @param array $group id, image_name
 * @return string[]
 */
function pg_product_group_pictures($group)
{
    return pg_product_group_pictures_list($group['image_name'] ?? '', (array) db_values("SELECT file_name FROM product_groups_images_xref WHERE product_group = '" . (int) $group['id'] . "'"));
}

/**
 * Gives a group these pictures in place of the ones it has. The names are
 * checked and the group is stamped by the caller.
 *
 * @param int      $group_id
 * @param string[] $names the cover first; none takes them all away
 * @param array    $opts  api: the statements run through the external API's
 *                        helpers (pg_catalog_query())
 */
function pg_product_group_pictures_save($group_id, $names, $opts = array())
{
    pg_catalog_query("UPDATE product_groups SET image_name = '" . e((string) (array_values((array) $names)[0] ?? '')) . "' WHERE id = '" . (int) $group_id . "'", 'exec', $opts);
    pg_product_group_pictures_more_save($group_id, $names, $opts);
}

/**
 * The same without the cover, for a caller that writes the group's own row.
 *
 * @param int      $group_id
 * @param string[] $names the cover first
 * @param array    $opts
 */
function pg_product_group_pictures_more_save($group_id, $names, $opts = array())
{
    $group_id = (int) $group_id;

    pg_catalog_query("DELETE FROM product_groups_images_xref WHERE product_group = '" . $group_id . "'", 'exec', $opts);

    foreach (array_slice(array_values((array) $names), 1) as $name) {
        pg_catalog_query("INSERT INTO product_groups_images_xref (product_group, file_name) VALUES ('" . $group_id . "', '" . e($name) . "')", 'exec', $opts);
    }
}
