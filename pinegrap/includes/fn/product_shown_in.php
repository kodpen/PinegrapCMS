<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product that is on sale and in no product group. The shop's lists and
 * its search walk the product groups down from the top one
 * (get_catalog_items_that_can_appear_in_search_results()), so a product
 * without a group is on sale and found nowhere.
 *
 * "In no product group" is a product without a link to a group that is
 * there: one that exists and is not in the Recycle Bin. A group that is
 * switched off, or that hangs under no top group, hides its products too,
 * but the product was filed and the sentence would be false of it.
 *
 * Loaded where it is used, not by functions.php.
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
 * The attribute of the element that says it, so that one screen does not say
 * it twice (pg_product_no_group_after()).
 */
define('PG_PRODUCT_NO_GROUP_MARK', 'data-pg-no-group');

/**
 * The condition a product in no product group meets.
 *
 * The subquery names nothing of the outer row: the server reads the links
 * once and looks every product up in the result. products_groups_xref.product
 * may be NULL, and one NULL in the list would make NOT IN true of no product.
 *
 * @param int[] $ids the products asked for, when the query names them: the
 *                   subquery then reads no others
 * @return string SQL condition on products
 */
function pg_product_no_group_sql($ids = array())
{
    return '(products.id NOT IN (SELECT products_groups_xref.product FROM products_groups_xref
        INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
        WHERE (products_groups_xref.product IS NOT NULL)' . pg_catalog_bin_live_sql('product_groups')
        . ($ids ? ' AND (products_groups_xref.product IN (' . implode(',', array_map('intval', $ids)) . '))' : '') . '))';
}

/**
 * The condition of the products list's view: on sale, in no product group.
 *
 * @return string SQL condition on products
 */
function pg_product_on_sale_no_group_where()
{
    return "((products.enabled = '1') AND " . pg_product_no_group_sql() . ')';
}

/**
 * Those of some products that are on sale and in no product group.
 *
 * @param array $product_ids
 * @param bool  $on_sale     false: those off sale too, for a change that is
 *                           about to put them on sale
 * @return int[]
 */
function pg_products_in_no_group($product_ids, $on_sale = true)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    return array_map('intval', (array) db_values('SELECT products.id FROM products
        WHERE (products.id IN (' . implode(',', $ids) . '))' . ($on_sale ? " AND (products.enabled = '1')" : '') . pg_catalog_bin_live_sql('products') . '
        AND ' . pg_product_no_group_sql($ids) . ' ORDER BY products.id'));
}

/**
 * What is said of one such product.
 *
 * @return string plain text
 */
function pg_product_no_group_text()
{
    return lang('It is in no product group, so the shop\'s lists and its search do not show it.');
}

/**
 * The shop's top group, when a product filed in it is shown: there, switched
 * on and no variant set.
 *
 * @return array|null id, name
 */
function pg_product_top_group()
{
    $group = db_item("SELECT id, name, enabled, display_type FROM product_groups
        WHERE (parent_id = '0')" . pg_catalog_bin_live_sql('product_groups') . ' ORDER BY id ASC LIMIT 1');

    if (!is_array($group) || empty($group['enabled']) || ($group['display_type'] === 'select')) {
        return null;
    }

    return array('id' => (int) $group['id'], 'name' => (string) $group['name']);
}

/**
 * The sentence with its one button, or '' for a product off sale or in a
 * group. The button adds the product to the top group; a shop without one
 * gets the way to its groups instead.
 *
 * @param int $product_id
 * @return string HTML that may stand inside a paragraph; a long group name
 *                wraps in the button
 */
function pg_product_no_group_message($product_id)
{
    $product_id = (int) $product_id;

    if (!pg_products_in_no_group(array($product_id))) {
        return '';
    }

    $panel = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $group = pg_product_top_group();

    if ($group) {
        // The token comes escaped for an attribute.
        $url = $panel . 'add_product_to_top_group.php?id=' . $product_id . get_token_query_string_field();
        $label = lang(array('string' => 'Add to {var:1}', 'vars' => array($group['name'])));
        $icon = 'bi-folder-plus';
    } else {
        $url = $panel . 'view_product_groups.php';
        $label = lang('Product Groups');
        $icon = 'bi-folder';
    }

    return '<span ' . PG_PRODUCT_NO_GROUP_MARK . '>' . h(pg_product_no_group_text()) . '</span>
        <a class="pg-button pg-button-sm pg-button-quiet max-w-100 my-1 align-middle" style="height:auto;min-height:28px;padding-block:5px;white-space:normal;text-align:start" href="' . $url . '"><i class="bi ' . $icon . '" aria-hidden="true"></i><span>' . h($label) . '</span></a>';
}

/**
 * The notices of the product's own screen, and under them the sentence while
 * it holds; not when a save that stays on the screen has said it in its
 * notice.
 *
 * @param string $notices    HTML
 * @param int    $product_id 0 when nothing may be said (a new product, one in
 *                           the Recycle Bin)
 * @return string HTML
 */
function pg_product_no_group_after($notices, $product_id)
{
    $message = (strpos((string) $notices, PG_PRODUCT_NO_GROUP_MARK) === false) ? pg_product_no_group_message($product_id) : '';

    return $notices . (($message === '') ? '' : '<div class="alert theme-warning d-flex align-items-start gap-3" role="status"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span><div class="min-w-0">' . $message . '</div></div>');
}

/**
 * Files a product that is in no group in the shop's top group, last in it.
 *
 * One statement asks and writes, so a second press, or a group chosen in
 * another tab meanwhile, adds nothing.
 *
 * @param int $product_id
 * @param int $user_id    who the group's change is stamped with
 * @return array status (added, in_group, no_top, missing), group (id, name) or null
 */
function pg_product_add_to_top_group($product_id, $user_id)
{
    $product_id = (int) $product_id;
    $product = db_item("SELECT id, name FROM products WHERE (id = '" . $product_id . "')" . pg_catalog_bin_live_sql('products'));

    if (!is_array($product)) {
        return array('status' => 'missing', 'group' => null);
    }

    $waiting = 'SELECT products.id FROM products WHERE (products.id = ' . $product_id . ') AND ' . pg_product_no_group_sql(array($product_id));

    if (!db_values($waiting)) {
        return array('status' => 'in_group', 'group' => null);
    }

    $group = pg_product_top_group();

    if (!$group) {
        return array('status' => 'no_top', 'group' => null);
    }

    // sort_order is a SMALLINT: a full one keeps its last place.
    $sort_order = min(65535, (int) db_value("SELECT MAX(sort_order) FROM products_groups_xref WHERE product_group = '" . $group['id'] . "'") + 1);

    db('INSERT INTO products_groups_xref (product, product_group, sort_order)
        SELECT products.id, ' . $group['id'] . ', ' . $sort_order . ' FROM products
        WHERE (products.id = ' . $product_id . ') AND ' . pg_product_no_group_sql(array($product_id)));

    // The search pages' tag clouds, the integrations that keep the groups and
    // the marketplaces that price by category follow the links.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_products($product_id);
    pg_product_groups_changed(array($group['id']), $user_id);
    pg_marketplace_products_changed(array($product_id));
    pg_announce('product.updated', array('id' => $product_id, 'name' => (string) $product['name']));

    return array('status' => 'added', 'group' => $group);
}

/**
 * "Shown in" of Create Product's first section: the same choice as "Parent
 * Product Groups" lower down. The boxes have no name and no choices of their
 * own: product_shown_in.js copies the choices of the field each stands for
 * and keeps the two alike, so the lower field alone is posted. The second box
 * stands for a variant set's parent and shows with it.
 *
 * @return string
 */
function pg_product_shown_in_field()
{
    $script = '/assets/js/product_shown_in.js';

    return '<div class="col-12 md:col-7 my-3 pg-pb-single-only">
            <label for="shown_in" class="form-label">' . lang('Shown in') . '</label>
            <select style="width:100%" data-pg-combobox data-pg-shown-in="catalog_group_ids" class="form-control" id="shown_in" multiple="multiple" autocomplete="off" data-placeholder="' . h(lang('Choose product groups')) . '"></select>
            <div class="form-text">' . lang('The product groups the shop shows it in. Without one, the shop\'s lists and its search do not show it; a payment link needs none.') . '</div>
        </div>
        <div class="col-12 md:col-7 my-3 pg-pb-group-only d-none">
            <label for="shown_in_parent" class="form-label">' . lang('Shown in') . '</label>
            <select style="width:100%" data-pg-combobox data-pg-shown-in="parent_group_id" class="form-control" id="shown_in_parent" autocomplete="off" data-placeholder="' . h(lang('Select Parent Group')) . '"></select>
            <div class="form-text">' . lang('The new variant group is placed under this group in the catalog.') . '</div>
        </div>
        <script defer src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . $script . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . $script) . '"></script>';
}
