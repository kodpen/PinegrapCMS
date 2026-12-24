<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What follows a change of a product group made in the panel (Catalog
 * Manager, Edit Product Group): the integrations that keep the groups, and
 * the marketplaces that price by category.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The groups named and every group under them, each once. A group stored as
 * its own ancestor ends the walk instead of repeating it. Pure.
 *
 * @param int[] $group_ids
 * @param array $parents  group id => parent id
 * @return int[]
 */
function pg_product_group_tree_ids($group_ids, $parents)
{
    $children = array();

    foreach ((array) $parents as $id => $parent_id) {
        $children[(int) $parent_id][] = (int) $id;
    }

    $found = array();
    $waiting = array_map('intval', array_values((array) $group_ids));

    while ($waiting) {
        $id = array_shift($waiting);

        if (($id <= 0) || isset($found[$id])) {
            continue;
        }

        $found[$id] = true;

        foreach (isset($children[$id]) ? $children[$id] : array() as $child_id) {
            $waiting[] = $child_id;
        }
    }

    return array_keys($found);
}

/**
 * Marks groups as changed now, for the Site API's updated_since, and
 * announces product_group.updated for each, after the write.
 *
 * @param int[] $group_ids
 * @param int   $user_id
 */
function pg_product_groups_changed($group_ids, $user_id)
{
    $ids = array_filter(array_unique(array_map('intval', (array) $group_ids)));

    if (!$ids) {
        return;
    }

    db("UPDATE product_groups SET user = '" . (int) $user_id . "', timestamp = UNIX_TIMESTAMP() WHERE id IN (" . implode(',', $ids) . ")");

    foreach ((array) db_items("SELECT id, name FROM product_groups WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        pg_announce('product_group.updated', array('id' => (int) $row['id'], 'name' => (string) $row['name']));
    }
}

/**
 * Queues the products of groups that moved under another parent for the
 * marketplaces: a category's price rule is found by walking up from the
 * product's groups (mp_pricing_pick_rule()), so everything under the moved
 * group may now be sent at another price.
 *
 * @param int[] $group_ids
 * @return int queue rows written
 */
function pg_product_groups_moved_prices($group_ids)
{
    $parents = array();

    foreach ((array) db_items("SELECT id, parent_id FROM product_groups") as $row) {
        $parents[(int) $row['id']] = (int) $row['parent_id'];
    }

    $tree_ids = pg_product_group_tree_ids($group_ids, $parents);

    if (!$tree_ids) {
        return 0;
    }

    return pg_marketplace_products_changed(db_values("SELECT DISTINCT product FROM products_groups_xref WHERE product_group IN (" . implode(',', $tree_ids) . ")"));
}
