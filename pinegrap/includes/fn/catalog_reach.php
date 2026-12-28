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
 * counts in the folder it came from, until it is erased or lists the group no
 * more: putting a page away neither opens nor closes what it listed.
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
 * them and the pages put away; 'drafts', the same three for the drafts not
 * known to have been on the site; 'parents', where each folder in the bin hung
 * (folder => parent). Kind is 'catalog' for a Catalog page and the first Catalog widget of a
 * page, which is what the product feeds follow, and 'other' for the rest.
 *
 * @return array listers, all, sets, groups, drafts, parents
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

    $read = pg_catalog_reach_listers();
    $rows = (array) db_items('SELECT id, parent_id FROM product_groups WHERE enabled = 1');
    $map = array('listers' => $read['on'], 'parents' => $read['parents'], 'drafts' => pg_catalog_reach_groups($read['drafts'], $rows))
        + pg_catalog_reach_groups(array_merge($read['on'], $read['away']), $rows);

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
        || !isset($entry['map']['listers'], $entry['map']['all'], $entry['map']['sets'], $entry['map']['groups'], $entry['map']['drafts'], $entry['map']['parents'])) {
        return false;
    }

    $age = (int) $now - (int) $entry['created'];

    return ((int) $entry['generation'] === (int) $generation) && ((string) $entry['version'] === (string) $version)
        && ($age > -60) && ($age < PG_CATALOG_REACH_TTL);
}

/**
 * The pages that list a product group, read from the content.
 *
 * @param array|null $groups null for every group; else only what lists one of
 *                           these (group id => whether a page that lists the
 *                           group alone counts too) or the whole catalog. The
 *                           rows then end with the page's id, 'kind' is not
 *                           looked up, and every draft is in 'drafts'
 * @return array on (the pages on the site), away (those in Drafts and the
 *               Recycle Bin, at the folder they came from) and drafts (those
 *               not known to have been in that folder): rows of group (0 for
 *               the whole catalog), folder, kind, deep; parents
 */
function pg_catalog_reach_listers($groups = null)
{
    $wanted = function ($group_id, $deep) use ($groups) {
        return ($groups === null) || ($group_id <= 0) || (isset($groups[$group_id]) && ($deep || $groups[$group_id]));
    };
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

    $came_from = pg_catalog_reach_came_from();
    $listers = array('on' => array(), 'away' => array(), 'drafts' => array());
    $add = function ($page_id, $folder_id, $group_id, $kind, $deep) use (&$listers, $off_site, $variants, $came_from, $groups, $wanted) {
        if (!$wanted((int) $group_id, $deep)) {
            return;
        }

        $page_id = (int) $page_id;
        $folder_id = isset($variants[$page_id]) ? $variants[$page_id] : (int) $folder_id;
        $place = isset($off_site[$folder_id]) ? 'away' : 'on';

        // A draft sent to the bin came from Drafts, and there from its folder.
        if (isset($off_site[$folder_id], $came_from['binned'][$page_id])) {
            $folder_id = $came_from['binned'][$page_id];
        }

        if (isset($off_site[$folder_id], $came_from['drafted'][$page_id])) {
            $folder_id = $came_from['drafted'][$page_id];
            $place = (($groups === null) && pg_catalog_reach_was_in($page_id, $folder_id)) ? 'away' : 'drafts';
        }

        $row = array((int) $group_id, $folder_id, $kind, $deep);

        if ($groups !== null) {
            $row[] = $page_id;
        }

        $listers[$place][implode(':', $row)] = $row;
    };
    $answer = function () use (&$listers, $came_from) {
        return array_map('array_values', $listers) + array('parents' => $came_from['folders']);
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

        // An order form without a group draws the one of its page.
        if (($widget !== null) && ((($widget['type'] === 'order_form') && ($widget['group'] <= 0)) || $wanted($widget['group'], $widget['type'] === 'catalog_listing'))) {
            $widgets[(int) $row['id']] = $widget;
        }
    }

    if (!$widgets) {
        return $answer();
    }

    $index = pg_catalog_reach_with_binned(pg_sw_widget_page_index());
    $holders = pg_catalog_reach_holders(array_keys($widgets));
    $form_groups = null;

    foreach ($widgets as $sid => $widget) {
        foreach (array_merge(array($sid), $holders[$sid]) as $placed) {
            foreach (isset($index['by_sid'][$placed]) ? $index['by_sid'][$placed] : array() as $position) {
                $page = $index['pages'][$position];
                $group_id = $widget['group'];
                $kind = 'other';

                if ($widget['type'] === 'catalog_listing') {
                    $first = (($groups === null) && ($placed === $sid)) ? pg_sw_page_widget((int) $page['page_id'], 'catalog_listing') : null;
                    $kind = ($first && ((int) $first['id'] === $sid)) ? 'catalog' : 'other';
                } elseif (($widget['type'] === 'order_form') && ($group_id <= 0)) {
                    // The widget draws the group of its page then.
                    if ($form_groups === null) {
                        $form_groups = array_column((array) db_items('SELECT page_id, product_group_id FROM order_form_pages'), 'product_group_id', 'page_id');
                    }

                    $group_id = isset($form_groups[$page['page_id']]) ? (int) $form_groups[$page['page_id']] : 0;
                }

                if (($group_id > 0) || ($widget['type'] === 'catalog_listing')) {
                    $add($page['page_id'], $page['page_folder'], $group_id, $kind, ($widget['type'] === 'catalog_listing') ? 1 : 0);
                }
            }
        }
    }

    return $answer();
}

/**
 * Where the pages in Drafts and the Recycle Bin, and the folders in the bin,
 * came from. One whose folder is erased is left out: it counts where it is,
 * closed to visitors.
 *
 * @return array binned and drafted (page => folder), folders (folder => parent)
 */
function pg_catalog_reach_came_from()
{
    $came_from = array('binned' => array(), 'drafted' => array(), 'folders' => array());

    if (pg_schema_has('recycle_bin')) {
        foreach ((array) db_items(
            "SELECT recycle_bin.item_type, recycle_bin.item_id, recycle_bin.original_parent_id
            FROM recycle_bin
            INNER JOIN folder ON folder.folder_id = recycle_bin.original_parent_id
            WHERE recycle_bin.item_type IN ('page', 'folder')
            ORDER BY recycle_bin.id") as $row) {
            $came_from[($row['item_type'] === 'page') ? 'binned' : 'folders'][(int) $row['item_id']] = (int) $row['original_parent_id'];
        }
    }

    if (pg_schema_has('page_drafts')) {
        foreach ((array) db_items(
            'SELECT page_drafts.page_id, page_drafts.folder_id
            FROM page_drafts
            INNER JOIN folder ON folder.folder_id = page_drafts.folder_id') as $row) {
            $came_from['drafted'][(int) $row['page_id']] = (int) $row['folder_id'];
        }
    }

    return $came_from;
}

/**
 * Whether a revision of the page was saved in the folder: a draft may name a
 * folder it has never been in.
 *
 * @param int $page_id
 * @param int $folder_id
 * @return bool
 */
function pg_catalog_reach_was_in($page_id, $folder_id)
{
    static $kept = array();

    $key = (int) $page_id . ':' . (int) $folder_id;

    if (!isset($kept[$key])) {
        $kept[$key] = false;

        foreach (pg_page_revision_settings_kept($page_id) as $json) {
            if (pg_catalog_reach_saved_in($json, $folder_id)) {
                $kept[$key] = true;
                break;
            }
        }
    }

    return $kept[$key];
}

/**
 * Whether a revision's settings were saved in the folder. Pure.
 *
 * @param string $json      settings_json
 * @param int    $folder_id
 * @return bool
 */
function pg_catalog_reach_saved_in($json, $folder_id)
{
    $settings = json_decode((string) $json, true);

    return is_array($settings) && isset($settings['page_folder']) && ((int) $settings['page_folder'] === (int) $folder_id);
}

/**
 * pg_sw_widget_page_index() with the pages in the Recycle Bin, which it leaves
 * out.
 *
 * @param array $index pages, by_sid
 * @return array the same
 */
function pg_catalog_reach_with_binned(array $index)
{
    $bin = array_map('intval', pg_recycle_bin_folder_ids());

    foreach ($bin ? (array) db_items(
        'SELECT page.page_id, page.page_folder, ' . pg_page_tree_sql_expr() . ' AS tree
        FROM page
        INNER JOIN style ON page.page_style = style.style_id
        WHERE page.page_folder IN (' . implode(',', $bin) . ')
            AND ' . pg_page_tree_sql_expr() . " LIKE '%\"sharedId\":%'") : array() as $row) {
        $position = count($index['pages']);
        $index['pages'][$position] = array('page_id' => (int) $row['page_id'], 'page_folder' => (int) $row['page_folder']);

        foreach (pg_sw_tree_shared_ids((string) $row['tree']) as $sid) {
            $index['by_sid'][$sid][] = $position;
        }
    }

    return $index;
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
 * A draft not known to have been on the site opens nothing: it only keeps
 * closed what no other page lists, to those who may not open its folder. One
 * meant for a folder open to everyone does not count.
 *
 * @param array    $map  pg_catalog_reach_map()
 * @param callable $open folder id => whether the visitor may open its pages,
 *                       null when everyone may
 * @return array any (false when nothing is closed), all (whether what 'groups'
 *               does not name is closed), groups (id => open)
 */
function pg_catalog_reach_state(array $map, $open)
{
    $may = function (array $folders) use ($open) {
        foreach ($folders as $folder_id) {
            if (call_user_func($open, (int) $folder_id) !== false) {
                return true;
            }
        }

        return false;
    };

    $nothing_closed = array('any' => false, 'all' => false, 'groups' => array());

    if ($map['all'] && $may($map['all'])) {
        return $nothing_closed;
    }

    $all = (bool) $map['all'];
    $groups = array();
    $sets = array();

    foreach ($map['sets'] as $set => $folders) {
        $sets[$set] = $may($folders);
    }

    foreach ($map['groups'] as $id => $set) {
        $groups[(int) $id] = $sets[$set];
    }

    // A page that lists the whole catalog leaves no group to the drafts.
    if (!$all) {
        $drafts = $map['drafts'];
        $may_draft = function (array $folders) use ($open) {
            $answers = array_map($open, $folders);

            return in_array(true, $answers, true) || !in_array(false, $answers, true);
        };
        $all = !$may_draft($drafts['all']);
        $sets = array();

        foreach ($drafts['sets'] as $set => $folders) {
            $sets[$set] = $may_draft(array_merge($drafts['all'], $folders));
        }

        foreach ($drafts['groups'] as $id => $set) {
            if (!isset($groups[(int) $id]) && (!$sets[$set] || $all)) {
                $groups[(int) $id] = $sets[$set];
            }
        }
    }

    if (!$all && !in_array(false, $groups, true)) {
        return $nothing_closed;
    }

    return array('any' => true, 'all' => $all, 'groups' => $groups);
}

/**
 * Whether everyone may open the pages of a folder; one open to guests or to
 * everyone who registers counts as that, as in the search. One in the Recycle
 * Bin answers by the access it had where it hung: its own, or that of the
 * folder above it.
 *
 * @param int   $folder_id
 * @param array $parents where the folders in the bin hung, folder => parent
 * @return bool
 */
function pg_catalog_reach_everyone($folder_id, array $parents)
{
    $rows = pg_folder_access_tree()['rows'];

    foreach ($parents as $id => $parent_id) {
        if (isset($rows[$id])) {
            $rows[$id]['folder_parent'] = $parent_id;
        }
    }

    return in_array(pg_folder_access_resolve($rows, $folder_id, 0), array('public', 'guest', 'registration'), true);
}

/**
 * Whether the visitor may open the pages of a folder.
 *
 * @param int   $folder_id
 * @param array $parents pg_catalog_reach_everyone()
 * @return bool|null null when everyone may
 */
function pg_catalog_reach_open($folder_id, array $parents)
{
    return pg_catalog_reach_everyone($folder_id, $parents) ? null : (bool) check_view_access($folder_id, true);
}

/**
 * pg_catalog_reach_state() for the visitor of the request.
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
        $map = pg_catalog_reach_map();
        $states[$key] = pg_catalog_reach_state($map, function ($folder_id) use ($map) {
            return pg_catalog_reach_open($folder_id, $map['parents']);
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
        foreach ((array) db_page_items(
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

    pg_widget_load('catalog');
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

/**
 * The condition that keeps the products closed to the visitor out of the
 * question whether any product has one of these options or attributes, so that
 * a filter's address does not name what only a closed product has.
 *
 * @param string $column 'option_id' or 'attribute_id' of products_attributes_xref
 * @param int[]  $ids
 * @param string $alias  the products table's alias
 * @return string '' or " AND ..."
 */
function pg_catalog_open_holders_sql($column, array $ids, $alias)
{
    $ids = array_filter(array_map('intval', $ids));

    if (!$ids || !pg_catalog_reach_visitor()['any']) {
        return '';
    }

    $closed = array_keys(pg_catalog_closed_products((array) db_values(
        'SELECT DISTINCT product_id FROM products_attributes_xref WHERE ' . $column . ' IN (' . implode(',', $ids) . ')')));

    return $closed ? ' AND ' . $alias . '.id NOT IN (' . implode(',', $closed) . ')' : '';
}

/**
 * Whether pg_catalog_open_below_sql() of a group leaves out one of the groups
 * below it, for a tree whose levels are read together.
 *
 * @param int $group_id
 * @param int $below_id a group below it that is switched on
 * @return bool
 */
function pg_catalog_closed_below($group_id, $below_id)
{
    $state = pg_catalog_reach_visitor();
    $group_id = (int) $group_id;

    return $state['any'] && ($group_id > 0) && !isset($state['groups'][$group_id]) && !$state['all'] && pg_catalog_group_closed($below_id);
}

/**
 * The pages that keep a product or a group closed to a visitor who is not
 * signed in: whoever may open one of them sees it. For the panel: the pages
 * are read afresh, and only when the record is closed.
 *
 * @param string $type 'product' or 'product group'
 * @param int    $id
 * @return array page id => whether the page is on the site; empty when the
 *               record is open
 */
function pg_catalog_reach_closing_pages($type, $id)
{
    $map = pg_catalog_reach_map();
    $state = pg_catalog_reach_state($map, function ($folder_id) use ($map) {
        return pg_catalog_reach_everyone($folder_id, $map['parents']) ? null : false;
    });

    if (!$state['any']) {
        return array();
    }

    $asked = array();

    foreach (($type === 'product')
        ? (array) db_values('SELECT DISTINCT product_group FROM products_groups_xref WHERE product = ' . (int) $id)
        : array($id) as $group_id) {
        if (!isset($state['groups'][(int) $group_id])) {
            continue;
        }

        if ($state['groups'][(int) $group_id]) {
            return array();
        }

        $asked[] = (int) $group_id;
    }

    // Closed by the pages that list the whole catalog alone.
    if (!$asked) {
        if (!$state['all']) {
            return array();
        }

        $asked[] = 0;
    }

    // A group is listed by its own pages, and by those that list an enabled
    // branch it hangs in.
    $parents = array_column((array) db_items('SELECT id, parent_id FROM product_groups WHERE enabled = 1'), 'parent_id', 'id');
    $chains = array();
    $groups = array();

    foreach ($asked as $group_id) {
        $chains[$group_id] = array($group_id => true);
        $above = $group_id;

        while (isset($parents[$above]) && ((int) $parents[$above] > 0) && !isset($chains[$group_id][(int) $parents[$above]])) {
            $above = (int) $parents[$above];
            $chains[$group_id][$above] = false;
        }

        foreach ($chains[$group_id] as $above => $alone) {
            $groups[$above] = $alone || !empty($groups[$above]);
        }
    }

    $read = pg_catalog_reach_listers($groups);
    $read = pg_catalog_reach_drafts_placed($read);
    $pages = array();

    foreach ($chains as $chain) {
        $lists = function ($row) use ($chain) {
            return ($row[0] <= 0) || (isset($chain[$row[0]]) && ($row[3] || $chain[$row[0]]));
        };
        $on = array_filter($read['on'], $lists);
        $away = array_filter($read['away'], $lists);

        // Drafts count only for what no other page lists, and only those
        // meant for a folder not open to everyone.
        if (!$on && !$away) {
            $away = array_filter($read['drafts'], function ($row) use ($lists, $read) {
                return $lists($row) && !pg_catalog_reach_everyone($row[1], $read['parents']);
            });
        }

        foreach ($away as $row) {
            $pages += array($row[4] => false);
        }

        foreach ($on as $row) {
            $pages[$row[4]] = true;
        }
    }

    return $pages;
}

/**
 * The reading of some groups with its drafts told apart, in one query: those
 * a revision shows in the folder they are meant for go to 'away'.
 *
 * @param array $read pg_catalog_reach_listers() of some groups
 * @return array the same
 */
function pg_catalog_reach_drafts_placed(array $read)
{
    if (!$read['drafts'] || !pg_schema_has('page_revisions')) {
        return $read;
    }

    $saved = array();

    foreach ((array) db_items('SELECT page_id, settings_json FROM page_revisions
        WHERE page_id IN (' . implode(',', array_unique(array_map('intval', array_column($read['drafts'], 4)))) . ')') as $row) {
        $saved[(int) $row['page_id']][] = $row['settings_json'];
    }

    foreach ($read['drafts'] as $index => $row) {
        foreach (isset($saved[$row[4]]) ? $saved[$row[4]] : array() as $json) {
            if (pg_catalog_reach_saved_in($json, $row[1])) {
                $read['away'][] = $row;
                unset($read['drafts'][$index]);
                break;
            }
        }
    }

    return $read;
}

/**
 * The sentence Edit Product and the product group form show when the record is
 * closed to a visitor who is not signed in: which page keeps it closed. Only
 * pages whose folder the person may edit are named or counted. A record that
 * is off, which nobody sees, has none; the screens do not ask for one in the
 * Recycle Bin.
 *
 * @param string $type 'product' or 'product group'
 * @param int    $id
 * @param array  $user the person signed in (id, role)
 * @return string HTML, '' for none
 */
function pg_catalog_reach_notice($type, $id, $user)
{
    $pages = pg_catalog_reach_closing_pages($type, $id);

    if (!$pages || !(int) db_value('SELECT enabled FROM ' . (($type === 'product') ? 'products' : 'product_groups') . ' WHERE id = ' . (int) $id)) {
        return '';
    }

    $rows = (array) db_items(
        'SELECT page_id, page_name, page_folder, page_style, ' . (pg_multi_page_design_ready() ? "(page_tree_json <> '')" : '0') . ' AS has_tree
        FROM page
        WHERE page_id IN (' . implode(',', array_map('intval', array_keys($pages))) . ')
        ORDER BY page_name, page_id');

    if ((int) $user['role'] >= 3) {
        $folders = array_flip(array_map('intval', get_folders_that_user_has_access_to($user['id'])));
        $judged = pg_page_draft_judged_folders();
        $rows = array_filter($rows, function ($row) use ($folders, $judged) {
            return isset($folders[(int) ($judged[(int) $row['page_id']] ?? $row['page_folder'])]);
        });
    }

    if (!$rows) {
        return '';
    }

    // A page on the site is named before one that was put away.
    $on = array_filter($rows, function ($row) use ($pages) {
        return $pages[(int) $row['page_id']];
    });
    $first = $on ? reset($on) : reset($rows);
    $vars = array(
        '<a class="text-break" href="' . h(pg_page_edit_url($first)) . '">' . h(pg_row_shown_name($first['page_name'], $first['page_id'], $first['page_folder'], pg_recycle_bin_folder_id())) . '</a>',
        count($rows) - 1,
    );

    if ($type === 'product') {
        $text = (count($rows) > 1)
            ? lang(array('string' => 'Only people who may open the page {var:1} and {var:2} more see this product.', 'vars' => $vars))
            : lang(array('string' => 'Only people who may open the page {var:1} see this product.', 'vars' => $vars));
    } else {
        $text = (count($rows) > 1)
            ? lang(array('string' => 'Only people who may open the page {var:1} and {var:2} more see this product group.', 'vars' => $vars))
            : lang(array('string' => 'Only people who may open the page {var:1} see this product group.', 'vars' => $vars));
    }

    if ($on) {
        return $text;
    }

    return $text . ' ' . h(in_array((int) $first['page_folder'], array_map('intval', pg_recycle_bin_folder_ids()), true)
        ? lang('That page is in the Recycle Bin and still counts there; this ends when it is erased, made open or the product group is taken off it.')
        : lang('That page is in Drafts and still counts there; this ends when it is erased, made open or the product group is taken off it.'));
}
