<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products and the calendar events that stand on the site for every
 * visitor: the pages that show them, and what those pages say of them.
 * sitemap.xml lists its addresses by these rules and the Workspace tells a
 * reader who may not open the record in the panel what the site shows of it.
 *
 * Loaded on demand (get_sitemap_info.php, the Workspace's change cards, the
 * tests).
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
 * The folders every visitor may open, archived ones left out.
 *
 * @return array ids as the database gives them
 */
function pg_site_public_folder_ids()
{
    $public_folder_ids = array();

    foreach ((array) db_items("SELECT folder_id AS id FROM folder WHERE folder_archived = '0'") as $folder) {
        if (get_access_control_type($folder['id']) == 'public') {
            $public_folder_ids[] = $folder['id'];
        }
    }

    return $public_folder_ids;
}

/**
 * The pages of some types that may appear in the sitemap, whatever their
 * folder: their site map switch is on and they are not marked noindex.
 *
 * @param array $page_types
 * @return array[] id, name, folder_id, home, last_modified_timestamp, type
 *                 and canonical_url, newest change first
 */
function pg_site_listed_pages(array $page_types)
{
    // An installation that has taken the code without running the database
    // upgrade has no indexing columns: every page there is indexable and
    // keeps its automatic canonical address.
    $sql_page_noindex = pg_page_noindex_ready() ? "AND (noindex = '0')" : "";
    $sql_page_canonical = pg_page_seo_extras_ready() ? 'canonical_url' : "''";

    $query =
        "SELECT
            page_id as id,
            page_name as name,
            page_folder as folder_id,
            page_home as home,
            page_timestamp as last_modified_timestamp,
            page_type as type,
            $sql_page_canonical as canonical_url
        FROM page
        WHERE
            (sitemap = '1')
            $sql_page_noindex
            AND (page_type IN (" . implode(', ', array_fill(0, count($page_types), '?')) . "))
        ORDER BY page_timestamp DESC";
    $result = db_q($query, $page_types) or output_error('Query failed.');

    $pages = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $pages[] = $row;
    }

    return $pages;
}

/**
 * The designed pages among those, in a public folder, by id: the hosts of
 * lists and calendars. Pure.
 *
 * @param array[] $pages             pg_site_listed_pages()
 * @param array   $public_folder_ids
 * @return array[]
 */
function pg_site_standard_pages(array $pages, array $public_folder_ids)
{
    $standard = array();

    foreach ($pages as $page) {
        if (($page['type'] == 'standard') && in_array($page['folder_id'], $public_folder_ids)) {
            $standard[(int) $page['id']] = $page;
        }
    }

    return $standard;
}

/**
 * Every designed page in a public folder that is not marked noindex, by id:
 * the pages the items of a list may open on, listed themselves or not.
 *
 * @param array $public_folder_ids
 * @return array[] page_id, page_name, page_folder
 */
function pg_site_indexable_pages(array $public_folder_ids)
{
    $sql_page_noindex = pg_page_noindex_ready() ? "AND (noindex = '0')" : "";
    $indexable = array();

    foreach ((array) db_items("SELECT page_id, page_name, page_folder FROM page WHERE (page_type = 'standard') $sql_page_noindex") as $row) {
        if (in_array($row['page_folder'], $public_folder_ids)) {
            $indexable[(int) $row['page_id']] = $row;
        }
    }

    return $indexable;
}

/**
 * What a classic catalog page shows: its product group and the page its
 * products open on.
 *
 * @param int   $page_id
 * @param array $public_folder_ids
 * @return array|null product_group_id, detail_page_id (0 when the products
 *                    are not listed) and detail_page_name; null when the
 *                    group is disabled
 */
function pg_site_classic_catalog($page_id, array $public_folder_ids)
{
    $sql_noindex = pg_page_noindex_ready() ? "catalog_detail_page.noindex" : "'0'";

    $result = db_q(
        "SELECT
            catalog_pages.product_group_id,
            catalog_detail_page.page_id as catalog_detail_page_id,
            catalog_detail_page.page_folder as catalog_detail_folder_id,
            catalog_detail_page.page_name as catalog_detail_page_name,
            catalog_detail_page.sitemap as catalog_detail_sitemap,
            $sql_noindex as catalog_detail_noindex
        FROM catalog_pages
        LEFT JOIN page AS catalog_detail_page ON catalog_pages.catalog_detail_page_id = catalog_detail_page.page_id
        WHERE catalog_pages.page_id = ?", array((string) $page_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    if (!$row) {
        $row = array('product_group_id' => 0, 'catalog_detail_page_id' => 0, 'catalog_detail_folder_id' => 0,
            'catalog_detail_page_name' => '', 'catalog_detail_sitemap' => 0, 'catalog_detail_noindex' => 0);
    }

    $product_group_id = $row['product_group_id'];

    // A page with no group chosen shows the top one.
    if ($product_group_id == 0) {
        $product_group_id = db_value("SELECT id FROM product_groups WHERE parent_id = '0'");
    }

    if (!db_value("SELECT enabled FROM product_groups WHERE id = '" . e($product_group_id) . "'")) {
        return null;
    }

    // The products are listed when their page is public, has its site map
    // switch on and is not marked noindex.
    $listed = in_array($row['catalog_detail_folder_id'], $public_folder_ids)
        && ($row['catalog_detail_sitemap'] == 1) && ($row['catalog_detail_noindex'] == 0);

    return array(
        'product_group_id' => $product_group_id,
        'detail_page_id' => $listed ? (int) $row['catalog_detail_page_id'] : 0,
        'detail_page_name' => $row['catalog_detail_page_name'],
    );
}

/**
 * The Catalog widgets on the listed pages, oldest page first, with the page
 * their products open on: public, not marked noindex and carrying a Catalog
 * Detail widget (pg_sw_catalog_detail_page_name()). A home page Catalog
 * widget without such a page lists nothing and is left out.
 *
 * @param array[] $hosts          pg_sw_widget_pages('catalog_listing')
 * @param array[] $listed_pages   pg_site_standard_pages()
 * @param array[] $indexable      pg_site_indexable_pages()
 * @return array[] page_name, product_group_id, groups_shut (a group is not
 *                 opened by its address there), detail_page_id (0 for none),
 *                 detail_page_name and detail_products (the address names
 *                 the detail page's own group narrows it to, null for all)
 */
function pg_site_widget_catalogs(array $hosts, array $listed_pages, array $indexable)
{
    $listing_hosts = array();

    foreach ($hosts as $host) {
        if (isset($listed_pages[(int) $host['page_id']])) {
            $listing_hosts[(int) $host['page_id']] = $host;
        }
    }

    ksort($listing_hosts);

    $catalogs = array();

    foreach ($listing_hosts as $host_id => $host) {
        $listing = _pg_find_system_widget_on_page($host_id, 'catalog_listing');

        if (!$listing) {
            continue;
        }

        $product_group_id = (int) $listing['product_group_id'];

        if ($product_group_id == 0) {
            $product_group_id = (int) db_value("SELECT id FROM product_groups WHERE parent_id = '0' LIMIT 1");
        }

        if (!db_value("SELECT enabled FROM product_groups WHERE id = '" . e($product_group_id) . "'")) {
            continue;
        }

        $detail_page_name = pg_sw_catalog_detail_page_name(isset($listing['cfg']['detail_page_id']) ? (int) $listing['cfg']['detail_page_id'] : 0);
        $detail_page_id = 0;

        foreach ($indexable as $candidate_id => $candidate) {
            if ((string) $candidate['page_name'] === $detail_page_name) {
                $detail_page_id = $candidate_id;
                break;
            }
        }

        $detail = ($detail_page_id > 0) ? _pg_find_system_widget_on_page($detail_page_id, 'catalog_item_view') : null;
        $detail_products = null;

        if ($detail && ((int) $detail['product_group_id'] > 0)) {
            $detail_products = array();

            foreach ((array) db_items("SELECT products.address_name FROM products
                                       INNER JOIN products_groups_xref ON products_groups_xref.product = products.id
                                       WHERE products_groups_xref.product_group = '" . (int) $detail['product_group_id'] . "'") as $row) {
                $detail_products[mb_strtolower((string) $row['address_name'], 'UTF-8')] = true;
            }
        }

        $host_is_home = ($listed_pages[$host_id]['home'] == 'yes');

        if ($host_is_home && !$detail) {
            continue;
        }

        $catalogs[] = array(
            'page_name' => $host['page_name'],
            'product_group_id' => $product_group_id,
            // The home page shows a group through ?cat= alone, and beside a
            // record view the address is read as the record's.
            'groups_shut' => $host_is_home || pg_sw_record_reads_segment(pg_sw_page_widgets($host_id)),
            'detail_page_id' => $detail ? $detail_page_id : 0,
            'detail_page_name' => $detail_page_name,
            'detail_products' => $detail_products,
        );
    }

    return $catalogs;
}

/**
 * Where an item of a Catalog widget opens: 'listing' for the widget's own
 * page, 'detail' for its products' page, '' for nowhere. Pure.
 *
 * @param array $catalog pg_site_widget_catalogs()
 * @param array $item    get_catalog_items_for_sitemap()
 * @return string
 */
function pg_site_widget_catalog_item_target(array $catalog, array $item)
{
    $target = pg_sitemap_widget_catalog_item_target($item, $catalog['groups_shut']);

    if (($target === 'detail') && ($item['type'] == 'product') && ($catalog['detail_products'] !== null)
        && !isset($catalog['detail_products'][mb_strtolower((string) $item['address_name'], 'UTF-8')])) {
        return '';
    }

    return $target;
}

/**
 * The product groups that are enabled, as get_catalog_items_for_sitemap()
 * walks them.
 *
 * @return array[]
 */
function pg_site_catalog_groups()
{
    return (array) db_items(
        "SELECT
            id,
            parent_id,
            display_type,
            address_name,
            timestamp as last_modified_timestamp
        FROM product_groups
        WHERE enabled = '1'
        ORDER BY timestamp DESC");
}

/**
 * Which product on sale stands in which group.
 *
 * @param int[]|null $ids only these products; null for all
 * @return array[]
 */
function pg_site_catalog_products($ids = null)
{
    if (is_array($ids) && !$ids) {
        return array();
    }

    return (array) db_items(
        "SELECT
            products_groups_xref.product as product_id,
            products_groups_xref.product_group as product_group_id,
            products.address_name as product_address_name,
            products.timestamp as product_last_modified_timestamp
        FROM products_groups_xref
        LEFT JOIN products ON products_groups_xref.product = products.id
        WHERE products.enabled = '1'" . (is_array($ids) ? " AND products.id IN (" . implode(',', array_map('intval', $ids)) . ")" : '') . "
        ORDER BY products.timestamp DESC");
}

/**
 * The pages calendar events open on, for pg_sitemap_event_entries(): first
 * those of the classic calendar pages, then those of the calendar widgets.
 *
 * @param array[] $pages             pg_site_listed_pages(), 'calendar view'
 *                                   and 'standard' ones among them
 * @param array   $public_folder_ids
 * @param array[] $listed_pages      pg_site_standard_pages()
 * @param array[] $indexable         pg_site_indexable_pages()
 * @return array[]
 */
function pg_site_event_targets(array $pages, array $public_folder_ids, array $listed_pages, array $indexable)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sitemap_calendar_events.php');

    $noindex_ready = pg_page_noindex_ready();
    $targets = array();

    foreach ($pages as $page) {
        if (($page['type'] != 'calendar view') || !in_array($page['folder_id'], $public_folder_ids)) {
            continue;
        }

        $event_page = db_item(
            "SELECT
                calendar_event_view_page.page_id,
                calendar_event_view_page.page_folder,
                calendar_event_view_page.page_name,
                calendar_event_view_page.sitemap,
                " . ($noindex_ready ? "calendar_event_view_page.noindex" : "'0'") . " as noindex
            FROM calendar_view_pages
            INNER JOIN page AS calendar_event_view_page ON calendar_view_pages.calendar_event_view_page_id = calendar_event_view_page.page_id
            WHERE calendar_view_pages.page_id = '" . (int) $page['id'] . "'");

        // The events are listed when their page is public, has its site map
        // switch on and is not marked noindex.
        if ($event_page && in_array($event_page['page_folder'], $public_folder_ids) && ($event_page['sitemap'] == 1) && ($event_page['noindex'] == 0)) {
            pg_sitemap_event_target_add(
                $targets,
                $event_page['page_id'],
                $event_page['page_name'],
                (array) db_values("SELECT calendar_id FROM calendar_views_calendars_xref WHERE page_id = '" . (int) $page['id'] . "'"),
                pg_sitemap_event_view_calendars($event_page['page_id']));
        }
    }

    pg_sitemap_designed_calendar_targets($targets, $listed_pages, $indexable, $public_folder_ids, $noindex_ready);

    return $targets;
}

/**
 * The values a layout tree prints to everybody: those bound at a node that
 * neither carries a condition nor stands under one. A block shown only while
 * its record is found or holds the value counts as shown to everybody. Pure.
 *
 * @param array $node
 * @param array $tokens filled with token => true
 */
function pg_site_tree_tokens($node, array &$tokens)
{
    if (!is_array($node)) {
        return;
    }

    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();
    $flag = isset($bindings['eo_visible_if']) ? (string) $bindings['eo_visible_if'] : '';

    if (pg_sw_cond_present($props) || !in_array($flag, array('', 'event_found', 'has_location', 'catalog_item_has_price'), true)) {
        return;
    }

    foreach ($bindings as $token) {
        if (is_string($token) && (strpos($token, '__') === 0)) {
            $tokens[$token] = true;
        }
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        pg_site_tree_tokens($child, $tokens);
    }
}

/**
 * Whether a layout tree draws a shared component for everybody. Pure.
 *
 * @param array $node
 * @param int   $shared_id
 * @return bool
 */
function pg_site_tree_draws($node, $shared_id)
{
    if (!is_array($node)) {
        return false;
    }

    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    if (pg_sw_cond_present($props) || !empty($props['_bindings']['eo_visible_if'])) {
        return false;
    }

    if ((($node['type'] ?? '') === 'shared_ref') && ((int) ($props['sharedId'] ?? 0) === (int) $shared_id)) {
        return true;
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (pg_site_tree_draws($child, $shared_id)) {
            return true;
        }
    }

    return false;
}

/**
 * The values a system widget of a designed page prints to every visitor.
 *
 * @param int    $page_id
 * @param string $type    the widget's type
 * @return array token => true
 */
function pg_site_widget_tokens($page_id, $type)
{
    $widget = pg_sw_page_widget((int) $page_id, $type);
    $tokens = array();

    if ($widget && pg_site_tree_draws(json_decode((string) pg_page_tree_json((int) $page_id), true), (int) $widget['id'])) {
        $tree = (string) db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int) $widget['id'] . "'");
        pg_site_tree_tokens(json_decode($tree, true), $tokens);
    }

    return $tokens;
}

/**
 * Whether a page draws its record itself, with no template of the site's own
 * that may leave a value out.
 *
 * @param int $page_id
 * @return bool
 */
function pg_site_page_draws_itself($page_id)
{
    return (string) db_value("SELECT layout_type FROM page WHERE page_id = '" . (int) $page_id . "'") === 'system';
}

/**
 * The products of $ids that are on sale and that a visitor reaches on the
 * site, with what every visitor reads there. A product reached only as a
 * variant of a set has no address of its own and is left out. The queries
 * grow with the catalog pages of the site, not with $ids.
 *
 * @param int[] $ids
 * @return array[] id => name (the Product Name, '' without one) and price
 *                 (minor units; null where the site may show another one, or
 *                 none, to some visitor)
 */
function pg_site_products_shown(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids || (pg_sw_feature_off('catalog_listing') !== '')) {
        return array();
    }

    $places = pg_site_catalog_products($ids);
    $groups = $places ? pg_site_catalog_groups() : array();

    if (!$groups) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');

    $public_folder_ids = pg_site_public_folder_ids();
    $pages = pg_site_listed_pages(array('catalog', 'standard'));

    // Product id => the pages it opens on; page id => whether it is designed.
    $reached = array();
    $designed = array();

    foreach ($pages as $page) {
        if (($page['type'] != 'catalog') || !in_array($page['folder_id'], $public_folder_ids)) {
            continue;
        }

        $catalog = pg_site_classic_catalog($page['id'], $public_folder_ids);

        if (!$catalog || !$catalog['detail_page_id']) {
            continue;
        }

        $designed[$catalog['detail_page_id']] = false;

        foreach (get_catalog_items_for_sitemap($catalog['product_group_id'], true, $groups, $places) as $item) {
            if (($item['type'] == 'product') && (pg_sitemap_catalog_item_path($item, PATH, $page['name'], $catalog['detail_page_name']) !== '')) {
                $reached[(int) $item['id']][$catalog['detail_page_id']] = true;
            }
        }
    }

    $catalogs = pg_site_widget_catalogs(pg_sw_widget_pages('catalog_listing'),
        pg_site_standard_pages($pages, $public_folder_ids), pg_site_indexable_pages($public_folder_ids));

    foreach ($catalogs as $catalog) {
        if (!$catalog['detail_page_id']) {
            continue;
        }

        $designed[$catalog['detail_page_id']] = true;

        foreach (get_catalog_items_for_sitemap($catalog['product_group_id'], true, $groups, $places) as $item) {
            if (($item['type'] == 'product') && (pg_site_widget_catalog_item_target($catalog, $item) === 'detail')) {
                $reached[(int) $item['id']][$catalog['detail_page_id']] = true;
            }
        }
    }

    if (!$reached) {
        return array();
    }

    // The pages that print the price to everybody. Where markets are on the
    // price follows the visitor's country.
    $priced = array();

    if (!pg_markets_on()) {
        foreach ($designed as $page_id => $is_designed) {
            if ($is_designed ? array_intersect_key(pg_site_widget_tokens($page_id, 'catalog_item_view'), array_flip(array(
                    '__price', '__price_formatted', '__price_block_html', '__price_range', '__price_min', '__price_max')))
                : pg_site_page_draws_itself($page_id)) {
                $priced[$page_id] = true;
            }
        }
    }

    $offers = $priced ? pg_page_offer_prices(false) : array();
    $shown = array();

    foreach ((array) db_items("SELECT id, short_description, price, selection_type FROM products
                               WHERE id IN (" . implode(',', array_keys($reached)) . ")") as $row) {
        $id = (int) $row['id'];
        $price = null;

        if (($row['selection_type'] != 'donation') && array_intersect_key($reached[$id], $priced)) {
            $seen = pg_product_price_shown($id, $row['price'], isset($offers[$id]) ? $offers[$id] : null, false);

            // An offer's price is the offer's, not the product's own.
            if (!$seen['market'] && ($seen['list'] === $seen['price'])) {
                $price = (int) round((float) $row['price']);
            }
        }

        $shown[$id] = array('name' => trim((string) $row['short_description']), 'price' => $price);
    }

    return $shown;
}

/**
 * The events of $ids that are published and that a visitor reaches from a
 * public calendar page, with what their page tells every visitor. The
 * queries grow with the calendar pages of the site, not with $ids.
 *
 * @param int[] $ids
 * @return array[] id => name, location, start_time and end_time as stored (a
 *                 date alone where the page shows no hour); null for what
 *                 the page does not show
 */
function pg_site_events_shown(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids || (pg_sw_feature_off('calendar_event_view') !== '')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sitemap_calendar_events.php');

    $public_folder_ids = pg_site_public_folder_ids();
    $pages = pg_site_listed_pages(array('calendar view', 'standard'));
    $indexable = pg_site_indexable_pages($public_folder_ids);
    $targets = pg_site_event_targets($pages, $public_folder_ids, pg_site_standard_pages($pages, $public_folder_ids), $indexable);

    // Event id => the pages it opens on.
    $reached = array();

    foreach (pg_sitemap_event_entries($targets, $ids) as $entry) {
        $reached[(int) $entry['id']][(int) $entry['page_id']] = true;
    }

    if (!$reached) {
        return array();
    }

    $all = array('__event_title' => true, '__event_location' => true, '__event_date_range' => true);
    $tokens = array();

    foreach (array_keys(array_replace(...array_values($reached))) as $page_id) {
        $tokens[$page_id] = isset($indexable[$page_id])
            ? pg_site_widget_tokens($page_id, 'calendar_event_view')
            : (pg_site_page_draws_itself($page_id) ? $all : array());
    }

    $shown = array();

    foreach ((array) db_items("SELECT id, name, location, start_time, end_time, all_day, show_start_time, show_end_time, recurrence FROM calendar_events
                               WHERE id IN (" . implode(',', array_keys($reached)) . ")") as $row) {
        $told = array();

        foreach (array_keys($reached[(int) $row['id']]) as $page_id) {
            $told += $tokens[$page_id];
        }

        $shown[(int) $row['id']] = pg_site_event_told($row, $told);
    }

    return $shown;
}

/**
 * What a page tells of an event by the values it prints. A repeated event's
 * page shows the date it was opened for, so no date is told of one. Pure.
 *
 * @param array $row    the event
 * @param array $tokens token => true
 * @return array name, location, start_time, end_time
 */
function pg_site_event_told(array $row, array $tokens)
{
    $told = array(
        'name' => isset($tokens['__event_title']) ? trim((string) $row['name']) : null,
        'location' => isset($tokens['__event_location']) ? trim((string) $row['location']) : null,
        'start_time' => null,
        'end_time' => null,
    );

    if ((int) $row['recurrence'] === 1) {
        return $told;
    }

    foreach (array('start' => array('__event_start_date', '__event_start_time'), 'end' => array('__event_end_date', '__event_end_time')) as $side => $names) {
        $range = isset($tokens['__event_date_range']);

        if (!$range && !isset($tokens[$names[0]])) {
            continue;
        }

        $hour = !(int) $row['all_day'] && (int) $row['show_' . $side . '_time'] && ($range || isset($tokens[$names[1]]) || isset($tokens['__event_time_range']));
        $told[$side . '_time'] = $hour ? (string) $row[$side . '_time'] : substr((string) $row[$side . '_time'], 0, 10);
    }

    return $told;
}
