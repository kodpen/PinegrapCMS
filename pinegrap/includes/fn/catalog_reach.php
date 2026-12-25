<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which product groups, sets and products the shop opens for a visitor. What
 * at least one page lists opens for those who may open one of the pages that
 * list it; what no page lists opens for everyone who has its address.
 *
 * A page lists a group with a Catalog page or a Catalog widget (the group and
 * every enabled group below it), an order form, or the quick add of a cart or
 * an express order. A product view, a search and a tag cloud only narrow what
 * they show and list nothing. A page in the Recycle Bin or the Drafts folder
 * is not on the site and lists nothing.
 *
 * What the pages list is read once and kept in data/cache/ under the page
 * cache's generation, which every save of a page, a design, a folder, a group
 * or a product raises. Only folder ids are kept: who may open a folder is
 * asked in the request itself.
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
 * How long the kept reading answers, in seconds, for content changed past the
 * site's own screens.
 */
define('PG_CATALOG_REACH_TTL', 3600);

/**
 * What the pages of the site list: 'listers', one row for each page and group
 * (group, folder, kind, deep), and what pg_catalog_reach_groups() makes of
 * them. Kind is 'catalog' for a Catalog page and the first Catalog widget of a
 * page, which is what the product feeds follow, and 'other' for the rest.
 *
 * @return array listers, all, sets, groups
 */
function pg_catalog_reach_map()
{
    static $map = null;

    if ($map !== null) {
        return $map;
    }

    // Read before the content: a write meanwhile raises the number past the
    // one the answer is kept under.
    $generation = pg_page_cache_generation();
    $file = PG_FUNCTIONS_DIR . '/data/cache/catalog-reach.json';
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $entry = is_string($raw) ? json_decode($raw, true) : null;

    if (pg_catalog_reach_fresh($entry, $generation, VERSION, time())) {
        return $map = $entry['map'];
    }

    $listers = pg_catalog_reach_listers();
    $map = array('listers' => $listers) + pg_catalog_reach_groups(
        $listers,
        (array) db_items('SELECT id, parent_id FROM product_groups WHERE enabled = 1')
    );

    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0775, true);
    }

    // The request may hold the lock of the stored page it draws again. A
    // request that does not get this one answers from its own reading, never
    // from the old one.
    $held = pg_page_cache_held_lock();

    if (pg_page_cache_lock($file)) {
        pg_page_cache_write($file, json_encode(array(
            'created' => time(), 'generation' => $generation, 'version' => VERSION, 'map' => $map,
        )));
        pg_page_cache_unlock();
        pg_page_cache_held_lock($held);
    }

    return $map;
}

/**
 * Whether the kept reading still answers: whole, of this content generation
 * and version, and not too old. Pure.
 *
 * @param mixed  $entry      created, generation, version, map
 * @param int    $generation pg_page_cache_generation()
 * @param string $version
 * @param int    $now
 * @return bool
 */
function pg_catalog_reach_fresh($entry, $generation, $version, $now)
{
    if (!is_array($entry) || !isset($entry['created'], $entry['generation'], $entry['version'], $entry['map'])
        || !isset($entry['map']['listers'], $entry['map']['all'], $entry['map']['sets'], $entry['map']['groups'])) {
        return false;
    }

    $age = (int) $now - (int) $entry['created'];

    return ((int) $entry['generation'] === (int) $generation) && ((string) $entry['version'] === (string) $version)
        && ($age > -60) && ($age < PG_CATALOG_REACH_TTL);
}

/**
 * The pages that list a product group, read from the content.
 *
 * @return array rows of group (0 for the whole catalog), folder, kind, deep
 */
function pg_catalog_reach_listers()
{
    $off_site = array_flip(array_map('intval', pg_page_off_site_folder_ids()));
    $variants = array();

    // A page a running experiment shows in place of another is on the site
    // at the other's address, while its own folder is the Drafts folder.
    if (pg_schema_has('experiments') && pg_schema_has('experiment_variants')) {
        foreach ((array) db_items(
            "SELECT experiment_variants.draft_page_id, page.page_folder
            FROM experiment_variants
            INNER JOIN experiments ON experiments.id = experiment_variants.experiment_id
            INNER JOIN page ON page.page_id = experiments.page_id
            WHERE experiments.status = 'running'") as $row) {
            $variants[(int) $row['draft_page_id']] = (int) $row['page_folder'];
        }
    }

    $listers = array();
    $add = function ($page_id, $folder_id, $group_id, $kind, $deep) use (&$listers, $off_site, $variants) {
        $folder_id = isset($variants[(int) $page_id]) ? $variants[(int) $page_id] : (int) $folder_id;

        if (!isset($off_site[$folder_id])) {
            $row = array((int) $group_id, $folder_id, $kind, $deep);
            $listers[implode(':', $row)] = $row;
        }
    };

    foreach ((array) db_items(
        "SELECT page.page_id, page.page_folder, catalog_pages.product_group_id
        FROM catalog_pages
        INNER JOIN page ON page.page_id = catalog_pages.page_id
        WHERE page.page_type = 'catalog'") as $row) {
        $group_id = ((int) $row['product_group_id'] > 0) ? (int) $row['product_group_id'] : pg_catalog_reach_top_group();

        if ($group_id > 0) {
            $add($row['page_id'], $row['page_folder'], $group_id, 'catalog', 1);
        }
    }

    foreach (array(
        'order form' => array('order_form_pages', 'product_group_id'),
        'shopping cart' => array('shopping_cart_pages', 'quick_add_product_group_id'),
        'express order' => array('express_order_pages', 'quick_add_product_group_id'),
    ) as $page_type => $source) {
        list($table, $column) = $source;

        foreach ((array) db_items(
            "SELECT page.page_id, page.page_folder, $table.$column AS product_group_id
            FROM $table
            INNER JOIN page ON page.page_id = $table.page_id
            WHERE page.page_type = '$page_type' AND $table.$column > 0") as $row) {
            $add($row['page_id'], $row['page_folder'], $row['product_group_id'], 'other', 0);
        }
    }

    $widgets = array();

    foreach ((array) db_items(
        "SELECT id, system_region_config FROM shared_components
        WHERE system_region_config LIKE '%catalog\\_listing%'
            OR system_region_config LIKE '%order\\_form%'
            OR system_region_config LIKE '%quick\\_add\\_product\\_group\\_id%'") as $row) {
        $widget = pg_catalog_reach_widget(json_decode((string) $row['system_region_config'], true));

        if ($widget !== null) {
            $widgets[(int) $row['id']] = $widget;
        }
    }

    if (!$widgets) {
        return array_values($listers);
    }

    $index = pg_sw_widget_page_index();
    $holders = pg_catalog_reach_holders(array_keys($widgets));

    foreach ($widgets as $sid => $widget) {
        foreach (array_merge(array($sid), $holders[$sid]) as $placed) {
            foreach (isset($index['by_sid'][$placed]) ? $index['by_sid'][$placed] : array() as $position) {
                $page = $index['pages'][$position];
                $group_id = $widget['group'];
                $kind = 'other';

                if ($widget['type'] === 'catalog_listing') {
                    $first = ($placed === $sid) ? pg_sw_page_widget((int) $page['page_id'], 'catalog_listing') : null;
                    $kind = ($first && ((int) $first['id'] === $sid)) ? 'catalog' : 'other';
                } elseif (($widget['type'] === 'order_form') && ($group_id <= 0)) {
                    // The widget draws the group of its page then.
                    $group_id = (int) db_value("SELECT product_group_id FROM order_form_pages WHERE page_id = '" . (int) $page['page_id'] . "' LIMIT 1");
                }

                if (($group_id > 0) || ($widget['type'] === 'catalog_listing')) {
                    $add($page['page_id'], $page['page_folder'], $group_id, $kind, ($widget['type'] === 'catalog_listing') ? 1 : 0);
                }
            }
        }
    }

    return array_values($listers);
}

/**
 * The group a widget lists, from its settings; null for a widget that lists
 * none. Pure.
 *
 * @param mixed $cfg a component's system_region_config, decoded
 * @return array|null type, group (0 = the whole catalog, or the page's own
 *                    group for an order form)
 */
function pg_catalog_reach_widget($cfg)
{
    $type = (is_array($cfg) && isset($cfg['regionType']) && is_string($cfg['regionType'])) ? $cfg['regionType'] : '';

    if (($type === 'catalog_listing') || ($type === 'order_form')) {
        return array('type' => $type, 'group' => max(0, (int) ($cfg['product_group_id'] ?? 0)));
    }

    $quick_add = ($type !== '') ? (int) ($cfg['quick_add_product_group_id'] ?? 0) : 0;

    return ($quick_add > 0) ? array('type' => $type, 'group' => $quick_add) : null;
}

/**
 * The shared components that place each of $ids, directly or through others.
 *
 * @param int[] $ids
 * @return array id => ids of the components that hold it
 */
function pg_catalog_reach_holders(array $ids)
{
    $parents = array();

    foreach ((array) db_items("SELECT id, tree_json FROM shared_components WHERE tree_json LIKE '%\"sharedId\":%'") as $row) {
        foreach (pg_sw_tree_shared_ids((string) $row['tree_json']) as $kid) {
            $parents[$kid][] = (int) $row['id'];
        }
    }

    $holders = array();

    foreach ($ids as $id) {
        $seen = array((int) $id => true);
        $level = array((int) $id);

        while ($level) {
            $next = array();

            foreach ($level as $kid) {
                foreach (isset($parents[$kid]) ? $parents[$kid] : array() as $parent) {
                    if (!isset($seen[$parent])) {
                        $seen[$parent] = true;
                        $next[] = $parent;
                    }
                }
            }

            $level = $next;
        }

        unset($seen[(int) $id]);
        $holders[(int) $id] = array_keys($seen);
    }

    return $holders;
}

/**
 * The group a Catalog page shows when none is chosen for it.
 *
 * @return int 0 when the shop has no group
 */
function pg_catalog_reach_top_group()
{
    static $id = null;

    if ($id === null) {
        $id = (int) db_value("SELECT id FROM product_groups WHERE parent_id = '0' ORDER BY id ASC LIMIT 1");
    }

    return $id;
}

/**
 * The folders of the pages that list each group. Groups listed by the same
 * folders share one set. Pure.
 *
 * @param array $listers rows of group, folder, kind, deep
 * @param array $rows    the enabled groups: id, parent_id
 * @return array all (folders of the pages that list the whole catalog), sets
 *               (lists of folder ids), groups (group id => index in sets)
 */
function pg_catalog_reach_groups(array $listers, array $rows)
{
    $children = array();

    foreach ($rows as $row) {
        $children[(int) $row['parent_id']][] = (int) $row['id'];
    }

    $all = array();
    $folders = array();

    foreach ($listers as $lister) {
        list($group_id, $folder_id, , $deep) = $lister;

        if ($group_id <= 0) {
            $all[$folder_id] = $folder_id;
            continue;
        }

        $seen = array();
        $stack = array($group_id);

        while ($stack) {
            $id = array_pop($stack);

            if (isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $folders[$id][$folder_id] = $folder_id;

            foreach (($deep && isset($children[$id])) ? $children[$id] : array() as $child) {
                $stack[] = $child;
            }
        }
    }

    $sets = array();
    $groups = array();

    foreach ($folders as $id => $of_group) {
        ksort($of_group);
        $key = implode(',', $of_group);

        if (!isset($sets[$key])) {
            $sets[$key] = array(count($sets), array_values($of_group));
        }

        $groups[$id] = $sets[$key][0];
    }

    return array('all' => array_values($all), 'sets' => array_column(array_values($sets), 1), 'groups' => $groups);
}

/**
 * What of the map opens for a visitor. Pure.
 *
 * @param array    $map  pg_catalog_reach_map()
 * @param callable $open folder id => whether the visitor may open its pages
 * @return array any (false when nothing is closed), all (whether pages list
 *               the whole catalog, none of them open), groups (id => open)
 */
function pg_catalog_reach_state(array $map, $open)
{
    $may = function (array $folders) use ($open) {
        foreach ($folders as $folder_id) {
            if (call_user_func($open, (int) $folder_id)) {
                return true;
            }
        }

        return false;
    };

    $nothing_closed = array('any' => false, 'all' => false, 'groups' => array());

    if ($map['all'] && $may($map['all'])) {
        return $nothing_closed;
    }

    $sets = array_map($may, $map['sets']);

    if (!$map['all'] && !in_array(false, $sets, true)) {
        return $nothing_closed;
    }

    $groups = array();

    foreach ($map['groups'] as $id => $set) {
        $groups[(int) $id] = $sets[$set];
    }

    return array('any' => true, 'all' => (bool) $map['all'], 'groups' => $groups);
}

/**
 * pg_catalog_reach_state() for the visitor of the request. A folder open to
 * guests or to everyone who registers counts as open, as it does in the
 * search.
 *
 * @return array
 */
function pg_catalog_reach_visitor()
{
    static $states = array();

    $person = pg_session_view_person();

    // Staff may open every folder.
    if ($person['signed_in'] && ($person['role'] < 3)) {
        return array('any' => false, 'all' => false, 'groups' => array());
    }

    // A visitor may sign in within the request.
    $key = $person['id'] . ':' . (int) $person['member'];

    if (!isset($states[$key])) {
        $states[$key] = pg_catalog_reach_state(pg_catalog_reach_map(), function ($folder_id) {
            return check_view_access($folder_id, true);
        });
    }

    return $states[$key];
}

/**
 * Whether pages list the group or set and the visitor may open none of them.
 *
 * @param int $group_id
 * @return bool
 */
function pg_catalog_group_closed($group_id)
{
    $state = pg_catalog_reach_visitor();
    $group_id = (int) $group_id;

    if (!$state['any'] || ($group_id <= 0)) {
        return false;
    }

    return isset($state['groups'][$group_id]) ? !$state['groups'][$group_id] : $state['all'];
}

/**
 * Which of the products are closed to the visitor: pages list a group they are
 * in, and the visitor may open none of the pages that list one of them. A
 * group no page lists says nothing about its products.
 *
 * @param int[] $product_ids
 * @return array product id => true
 */
function pg_catalog_closed_products(array $product_ids)
{
    $state = pg_catalog_reach_visitor();
    $product_ids = array_values(array_unique(array_filter(array_map('intval', $product_ids))));

    if (!$state['any'] || !$product_ids) {
        return array();
    }

    $closed = $state['all'] ? array_fill_keys($product_ids, true) : array();
    $open = array();

    foreach (array_chunk($product_ids, 1000) as $ids) {
        foreach ((array) db_items(
            'SELECT product, product_group FROM products_groups_xref WHERE product IN (' . implode(',', $ids) . ')') as $row) {
            $group_id = (int) $row['product_group'];

            if (!isset($state['groups'][$group_id])) {
                continue;
            }

            if ($state['groups'][$group_id]) {
                $open[(int) $row['product']] = true;
            } else {
                $closed[(int) $row['product']] = true;
            }
        }
    }

    return array_diff_key($closed, $open);
}

/**
 * Whether one product is closed to the visitor.
 *
 * @param int $product_id
 * @return bool
 */
function pg_catalog_product_closed($product_id)
{
    return (bool) pg_catalog_closed_products(array($product_id));
}

/**
 * The items, products and groups mixed, without those closed to the visitor.
 *
 * @param array  $items rows with an id
 * @param string $type  the key that says 'product group'; a row without it is
 *                      a product
 * @return array the rows kept, in their order, keys dropped
 */
function pg_catalog_open_items(array $items, $type = 'type')
{
    $is_group = function ($item) use ($type) {
        return isset($item[$type]) && ($item[$type] === 'product group');
    };

    $products = array();

    foreach ($items as $item) {
        if (!$is_group($item)) {
            $products[] = (int) $item['id'];
        }
    }

    $closed = pg_catalog_closed_products($products);

    return array_values(array_filter($items, function ($item) use ($is_group, $closed) {
        return $is_group($item) ? !pg_catalog_group_closed($item['id']) : !isset($closed[(int) $item['id']]);
    }));
}

/**
 * The search's lists of ids without what is closed to the visitor.
 *
 * @param array $ids product_groups and products, lists of ids
 * @return array the same lists
 */
function pg_catalog_open_search_ids(array $ids)
{
    $closed = pg_catalog_closed_products($ids['products']);

    if ($closed) {
        $ids['products'] = array_values(array_filter($ids['products'], function ($id) use ($closed) {
            return !isset($closed[(int) $id]);
        }));
    }

    $ids['product_groups'] = array_values(array_filter($ids['product_groups'], function ($id) {
        return !pg_catalog_group_closed($id);
    }));

    return $ids;
}

/**
 * The conditions a list drawn under a group adds: what is closed to the
 * visitor below a group that no page lists, reached by its address. A listed
 * group needs none: whoever may open it may open what hangs below it, and a
 * page draws its own group whole.
 *
 * @param int $group_id
 * @return array 'groups' and 'products': '' or a condition on
 *               product_groups.id and products.id
 */
function pg_catalog_open_below_sql($group_id)
{
    static $kept = array();

    $state = pg_catalog_reach_visitor();
    $group_id = (int) $group_id;
    $none = array('groups' => '', 'products' => '');

    if (!$state['any'] || ($group_id <= 0) || isset($state['groups'][$group_id]) || $state['all']) {
        return $none;
    }

    if (isset($kept[$group_id])) {
        return $kept[$group_id];
    }

    $below = _pg_catalog_group_subtree_ids(array($group_id));
    $below = isset($below[$group_id]) ? array_map('intval', $below[$group_id]) : array($group_id);
    $groups = array_filter($below, 'pg_catalog_group_closed');
    $products = array_keys(pg_catalog_closed_products((array) db_values(
        'SELECT DISTINCT product FROM products_groups_xref WHERE product_group IN (' . implode(',', $below) . ')')));

    return $kept[$group_id] = array(
        'groups' => $groups ? 'product_groups.id NOT IN (' . implode(',', $groups) . ')' : '',
        'products' => $products ? 'products.id NOT IN (' . implode(',', $products) . ')' : '',
    );
}
