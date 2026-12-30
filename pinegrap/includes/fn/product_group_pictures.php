<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product group's pictures as one list: the cover (product_groups.image_name)
 * first, then the further ones (product_groups_images_xref), as Edit Product
 * Group shows and saves them. Written here for that screen, a Workspace change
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
 * Gives a group these pictures in place of the ones it has: the further ones
 * go in first, then the cover is set and the old ones go, so a refused write
 * takes no picture away. The names are checked and the group is stamped by the
 * caller, which calls this before it writes the group's own row.
 *
 * @param int      $group_id
 * @param string[] $names the cover first; none takes them all away
 * @param array    $opts  api: the statements run through the external API's
 *                        helpers (pg_catalog_query())
 */
function pg_product_group_pictures_save($group_id, $names, $opts = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');

    $group_id = (int) $group_id;
    $names = array_values(array_map('strval', (array) $names));
    $held = pg_catalog_query("SELECT file_name FROM product_groups_images_xref WHERE product_group = '" . $group_id . "'", 'rows', $opts);
    $more = pg_list_rows_statements('product_groups_images_xref', 'product_group', $group_id, array_map(function ($name) {
        return array('file_name' => $name);
    }, array_slice($names, 1)), $held);
    $cover = "UPDATE product_groups SET image_name = '" . e($names[0] ?? '') . "' WHERE id = '" . $group_id . "'";

    foreach (array_merge($more['add'], array($cover), $more['drop']) as $sql) {
        pg_catalog_query($sql, 'exec', $opts);
    }
}
