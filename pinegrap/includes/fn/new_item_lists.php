<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the site's shop lists do with a product or a variant set that was
 * just made, or is about to be. Two facts nobody sees on the screen the
 * item is made on:
 *
 * - A variant set is a product group, and a list whose "Group navigation" is
 *   "None (products only)" draws no group: the set can stand in no list.
 * - A new product stands first in its group, so in a list of one product it
 *   takes the place of the one shown until now.
 *
 * Each has one function that says it, for the panel's screens and for the
 * Workspace's card alike. Loaded where it is used, not by functions.php.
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
 * How many pages a sentence names; the rest are counted.
 */
define('PG_NEW_ITEM_PAGES_NAMED', 3);

/**
 * The shop lists on the site's pages, designed and classic. Pages in the
 * Recycle Bin, among the drafts or in an archived folder are left out. Read
 * once per request.
 *
 * @param array[]|null $given rows to take in place of the site's, for a test
 * @return array[] page_id, page (its name), group (0 for the whole shop),
 *                 groups (whether it draws product groups), sets (whether it
 *                 draws the variant sets of its group alone), max (0 for no
 *                 limit), field and dir (its order), then (whether a second
 *                 order field is set)
 */
function pg_new_item_shop_lists($given = null)
{
    static $lists = null;

    if ($given !== null) {
        $lists = $given;
    }

    if ($lists !== null) {
        return $lists;
    }

    $lists = array();

    if (pg_sw_feature_off('catalog_listing') !== '') {
        return $lists;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_pages.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

    $off_site = pg_calendar_off_site_folders();

    // A classic catalog page always draws the groups under its own.
    foreach ((array) db_items(
        "SELECT page.page_id, page.page_name, page.page_folder, catalog_pages.product_group_id
        FROM catalog_pages
        INNER JOIN page ON page.page_id = catalog_pages.page_id
        WHERE page.page_type = 'catalog'") as $row) {
        if (!isset($off_site[(int) $row['page_folder']])) {
            $lists[] = pg_new_item_list_row($row, array('product_group_id' => (int) $row['product_group_id'] ?: pg_catalog_reach_top_group()));
        }
    }

    $widgets = array();

    foreach ((array) db_items(
        "SELECT id, system_region_config FROM shared_components
        WHERE system_region_config LIKE '%catalog\\_listing%'") as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);

        if (is_array($cfg) && (($cfg['regionType'] ?? '') === 'catalog_listing') && !pg_sw_not_set_holds($cfg)) {
            $widgets[(int) $row['id']] = $cfg;
        }
    }

    if (!$widgets) {
        return $lists;
    }

    $index = pg_sw_widget_page_index();
    $holders = pg_catalog_reach_holders(array_keys($widgets));

    foreach ($widgets as $sid => $cfg) {
        foreach (array_merge(array($sid), $holders[$sid]) as $placed) {
            foreach ($index['by_sid'][$placed] ?? array() as $position) {
                $page = $index['pages'][$position];

                if (isset($off_site[(int) $page['page_folder']])) {
                    continue;
                }

                $placements = ($placed === $sid)
                    ? pg_new_item_placements(json_decode((string) pg_page_tree_json((int) $page['page_id']), true), $sid)
                    : array(array());

                foreach ($placements as $values) {
                    $lists[] = pg_new_item_list_row($page, pg_sw_placement_narrow('catalog_listing', $cfg, $values, 'pg_sw_placement_group_within'));
                }
            }
        }
    }

    return $lists;
}

/**
 * One list from its settings, with the defaults the list itself takes
 * (_render_system_widget_catalog_listing()). Pure.
 *
 * @param array $page page_id, page_name
 * @param array $cfg
 * @return array a row of pg_new_item_shop_lists()
 */
function pg_new_item_list_row($page, $cfg)
{
    return array(
        'page_id' => (int) $page['page_id'],
        'page'    => (string) $page['page_name'],
        'group'   => max(0, (int) ($cfg['product_group_id'] ?? 0)),
        'groups'  => !in_array($cfg['group_navigation'] ?? 'drill_down', array('none', 'variant_sets'), true),
        'sets'    => ($cfg['group_navigation'] ?? '') === 'variant_sets',
        // A list that starts further down does not show the first product.
        'max'     => ((int) ($cfg['offset'] ?? 0) > 0) ? 0 : max(0, (int) ($cfg['max_results'] ?? 0)),
        'field'   => (string) ($cfg['order_by_field'] ?? 'sort_order'),
        'dir'     => (strtoupper((string) ($cfg['order_by_direction'] ?? '')) === 'ASC') ? 'ASC' : 'DESC',
        'then'    => (string) ($cfg['order_by_2_field'] ?? '') !== '',
    );
}

/**
 * The values each placement of a component in a layout tree sets. Pure.
 *
 * @param mixed $node
 * @param int   $sid
 * @return array[] one for each placement, empty for one that sets none
 */
function pg_new_item_placements($node, $sid)
{
    if (!is_array($node)) {
        return array();
    }

    if (($node['type'] ?? '') === 'shared_ref') {
        return ((int) ($node['props']['sharedId'] ?? 0) === (int) $sid) ? array((array) ($node['props']['placement'] ?? array())) : array();
    }

    $found = array();

    foreach ((array) ($node['children'] ?? array()) as $child) {
        $found = array_merge($found, pg_new_item_placements($child, $sid));
    }

    return $found;
}

/**
 * A product group and those above it.
 *
 * @param int $group_id
 * @return int[] the group first; empty for no group
 */
function pg_new_item_group_path($group_id)
{
    $path = array();
    $group_id = (int) $group_id;

    while (($group_id > 0) && !in_array($group_id, $path, true)) {
        $path[] = $group_id;
        $group_id = (int) db_value("SELECT parent_id FROM product_groups WHERE id = '" . $group_id . "'");
    }

    return $path;
}

/**
 * The pages whose list shows the products of a set's parent group and not the
 * set, when no list of the site leads to it. Empty when a list draws the
 * groups on the way to it or the sets of the parent group, when a list of the
 * whole shop shows its variants one by one, or when no list shows the parent group at all. Pure.
 *
 * @param array[] $lists pg_new_item_shop_lists()
 * @param int[]   $path  pg_new_item_group_path() of the parent group
 * @return string[] page names
 */
function pg_new_item_set_unlisted_on(array $lists, array $path)
{
    $pages = array();

    foreach ($lists as $list) {
        if (($list['group'] === 0) || ($list['groups'] && in_array($list['group'], $path, true))) {
            return array();
        }

        if ($path && ($list['group'] === $path[0])) {
            if (!empty($list['sets'])) {
                return array();
            }

            $pages[$list['page_id']] = $list['page'];
        }
    }

    return array_values($pages);
}

/**
 * The lists of one product a new product can come first in. A list ordered by
 * name or price is left out: there the product stands where its own name or
 * price puts it, and a list of the lowest price means to. In a list from the
 * group's highest number down the numbers decide (pg_new_product_text()). Pure.
 *
 * @param array[] $lists     pg_new_item_shop_lists()
 * @param int[]   $group_ids the groups the product is in
 * @return array[] the rows
 */
function pg_new_item_lists_of_one(array $lists, array $group_ids)
{
    return array_values(array_filter($lists, function ($list) use ($group_ids) {
        if (($list['max'] !== 1) || !in_array($list['group'], $group_ids, true)) {
            return false;
        }

        // The newest first, or the group's own order, where a new product has
        // the number 0 and comes before an older one of the same number.
        return in_array($list['field'], array('id', 'created_at'), true)
            ? ($list['dir'] === 'DESC')
            : (($list['field'] === 'sort_order') && !$list['then']);
    }));
}

/**
 * Page names in a sentence: the first few in quotes, the rest counted. Pure.
 *
 * @param string[] $names
 * @return string
 */
function pg_new_item_page_names(array $names)
{
    $named = array_map(function ($name) {
        return '"' . $name . '"';
    }, array_slice($names, 0, PG_NEW_ITEM_PAGES_NAMED));
    $more = count($names) - count($named);

    return implode(', ', $named) . ($more ? ' +' . $more : '');
}

/**
 * What is said of a new variant set no list of the site shows, or ''.
 *
 * @param int $parent_id the product group it goes into
 * @return string plain text
 */
function pg_new_variant_set_text($parent_id)
{
    $pages = ((int) $parent_id > 0) ? pg_new_item_set_unlisted_on(pg_new_item_shop_lists(), pg_new_item_group_path($parent_id)) : array();

    return $pages ? lang(array(
        'string' => 'No list of the site shows this variant set: the list of its product group shows products only ({var:1}). That is changed in the design of the page, in the list\'s setting "{var:2}".',
        'vars'   => array(pg_new_item_page_names($pages), lang('Group navigation')))) : '';
}

/**
 * What is said of a new product that takes the place of another in a list of
 * one product, or ''. One sentence for each product whose place it takes.
 *
 * @param int[] $group_ids  the groups it is in, or goes into
 * @param int   $product_id its own id once it is there
 * @return string plain text
 */
function pg_new_product_text($group_ids, $product_id = 0)
{
    $group_ids = array_values(array_unique(array_filter(array_map('intval', (array) $group_ids))));
    $first = array();
    $taken = array();

    foreach ($group_ids ? pg_new_item_lists_of_one(pg_new_item_shop_lists(), $group_ids) : array() as $list) {
        $by_number = ($list['field'] === 'sort_order');
        $key = $list['group'] . $list['field'] . $list['dir'];

        if (!isset($first[$key])) {
            $first[$key] = db_item(
                "SELECT products.id, products.name, products.short_description, product_groups.name AS group_name, products_groups_xref.sort_order
                FROM products_groups_xref
                INNER JOIN products ON products.id = products_groups_xref.product
                INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
                WHERE products_groups_xref.product_group = '" . $list['group'] . "'
                    AND products.enabled = '1'" . pg_catalog_bin_live_sql('products') . "
                    AND products.id <> '" . (int) $product_id . "'
                ORDER BY " . ($by_number ? 'products_groups_xref.sort_order ' . $list['dir'] . ', ' : '') . 'products.id DESC
                LIMIT 1');
        }

        $before = $first[$key];

        // From the highest number down, a product with a number of its own
        // stays in front of the new one, which has 0.
        if (!is_array($before) || ($by_number && ($list['dir'] === 'DESC') && ((int) $before['sort_order'] > 0))) {
            continue;
        }

        $place = $list['group'] . '-' . $before['id'];
        $taken[$place]['before'] = $before;
        $taken[$place]['pages'][$list['page_id']] = $list['page'];
    }

    $said = array();

    foreach ($taken as $place) {
        $name = trim((string) $place['before']['short_description']);
        $said[] = lang(array(
            'string' => 'A list of one product shows the new product in place of "{var:1}" ({var:2}): a new product stands first in its group. The order is changed on the screen of the product group "{var:3}".',
            'vars'   => array(($name !== '') ? $name : (string) $place['before']['name'], pg_new_item_page_names(array_values($place['pages'])), (string) $place['before']['group_name'])));
    }

    return implode(' ', array_unique($said));
}

/**
 * The same, asked of a product or a variant set that is there, for the
 * notice of the screen it was made on. '' while it is off sale.
 *
 * @param int $product_id 0 for a set
 * @param int $group_id   the set's own product group
 * @return string plain text
 */
function pg_new_item_text($product_id, $group_id = 0)
{
    if ((int) $group_id > 0) {
        $set = db_item("SELECT parent_id, enabled FROM product_groups WHERE id = '" . (int) $group_id . "' AND display_type = 'select'");

        return (is_array($set) && !empty($set['enabled'])) ? pg_new_variant_set_text((int) $set['parent_id']) : '';
    }

    if (empty(db_value("SELECT enabled FROM products WHERE id = '" . (int) $product_id . "'"))) {
        return '';
    }

    return pg_new_product_text((array) db_values("SELECT product_group FROM products_groups_xref WHERE product = '" . (int) $product_id . "'"), (int) $product_id);
}
