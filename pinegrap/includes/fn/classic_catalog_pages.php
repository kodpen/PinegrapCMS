<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pages of a product group on the classic Catalog page: what is read for
 * the page shown, the links under the items, and the page number its address
 * and title name. Loaded by the pages that use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

// How many product groups and products one page of a browsed group lists. It
// fills whole rows of 2, 3, 4, 5, 6 and 8 columns.
if (!defined('PG_CATALOG_BROWSE_PER_PAGE')) {
    define('PG_CATALOG_BROWSE_PER_PAGE', 120);
}

/**
 * The page of a browsed group an address asks for, held inside the pages
 * there are: past the end it is the last one. Pure.
 *
 * @param mixed $requested the address value (page_number)
 * @param int   $total     how many items the group lists
 * @param int   $per_page  how many a page lists
 * @return array page and pages, both 1 or more
 */
function pg_catalog_browse_page($requested, $total, $per_page = PG_CATALOG_BROWSE_PER_PAGE)
{
    $pages = max(1, (int) ceil((int) $total / $per_page));

    return array(
        'page' => max(1, min($pages, pg_canonical_page_number($requested))),
        'pages' => $pages,
    );
}

/**
 * What a browsed group lists: its child groups and its products that are on
 * sale, each as FROM … WHERE ….
 *
 * @param int $group_id
 * @return array 'product group' and 'product' => SQL
 */
function pg_catalog_browse_sources($group_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');
    $group_id = (int) $group_id;
    $open = array_map(function ($sql) {
        return ($sql !== '') ? "
                AND $sql" : '';
    }, pg_catalog_open_below_sql($group_id));

    return array(
        'product group' => "FROM product_groups
            WHERE (product_groups.parent_id = '$group_id')
                AND (product_groups.enabled = '1')
                AND " . pg_catalog_set_on_sale_sql() . $open['groups'],
        'product' => "FROM products_groups_xref
            INNER JOIN products ON products.id = products_groups_xref.product
            WHERE (products_groups_xref.product_group = '$group_id')
                AND (products.enabled = '1')" . $open['products'],
    );
}

/**
 * How many product groups and products a browsed group lists.
 *
 * @param int $group_id
 * @return int
 */
function pg_catalog_browse_total($group_id)
{
    $total = 0;

    foreach (pg_catalog_browse_sources($group_id) as $source) {
        $total += (int) db_value("SELECT COUNT(*) $source");
    }

    return $total;
}

/**
 * The rows of one page of a browsed group, in the order shown. A group of one
 * page is read whole and sorted by pg_catalog_browse_sort(). A larger one is
 * put in order by the database, position first, then name: only the page's
 * keys come back, and the wide columns are read for those alone.
 *
 * @param int   $group_id
 * @param mixed $requested the address value (page_number)
 * @param int   $per_page  how many a page lists
 * @return array rows (each with 'type' 'product group' or 'product'), total,
 *               page and pages
 */
function pg_catalog_browse_read($group_id, $requested, $per_page = PG_CATALOG_BROWSE_PER_PAGE)
{
    $total = pg_catalog_browse_total($group_id);
    $shown = pg_catalog_browse_page($requested, $total, $per_page);
    $rows = array();

    if ($shown['pages'] === 1) {
        foreach (array_keys(pg_catalog_browse_sources($group_id)) as $type) {
            foreach (pg_catalog_browse_rows($group_id, $type, null) as $row) {
                $rows[] = $row;
            }
        }

        $rows = pg_catalog_browse_sort($rows);
    } else {
        $keys = pg_catalog_browse_keys($group_id, ($shown['page'] - 1) * $per_page, $per_page);
        $ids = array('product group' => array(), 'product' => array());

        foreach ($keys as $key) {
            $ids[$key['type']][] = (int) $key['id'];
        }

        $found = array();

        foreach ($ids as $type => $type_ids) {
            foreach ($type_ids ? pg_catalog_browse_rows($group_id, $type, $type_ids) : array() as $row) {
                $found[$type][(int) $row['id']] = $row;
            }
        }

        foreach ($keys as $key) {
            if (isset($found[$key['type']][(int) $key['id']])) {
                $rows[] = $found[$key['type']][(int) $key['id']];
            }
        }
    }

    return array('rows' => $rows, 'total' => $total) + $shown;
}

/**
 * The products on one page of a browsed group, in the order shown, for the
 * page's ItemList data.
 *
 * @param int   $group_id
 * @param mixed $requested the address value (page_number)
 * @return array rows of products
 */
function pg_catalog_browse_products($group_id, $requested)
{
    $browse = pg_catalog_browse_read($group_id, $requested);

    return array_values(array_filter($browse['rows'], function ($row) {
        return $row['type'] === 'product';
    }));
}

/**
 * The keys of one page of a large group: type and id, in the order shown.
 * The names are brought to one character set, as the two tables of an older
 * site may differ in theirs and a UNION refuses that.
 *
 * @param int $group_id
 * @param int $offset
 * @param int $per_page
 * @return array
 */
function pg_catalog_browse_keys($group_id, $offset, $per_page = PG_CATALOG_BROWSE_PER_PAGE)
{
    $charset = pg_list_search_connection_charset();
    $selects = array();

    foreach (pg_catalog_browse_sources($group_id) as $type => $source) {
        $table = ($type === 'product') ? 'products' : 'product_groups';
        $position = ($type === 'product') ? 'products_groups_xref' : 'product_groups';
        $name = ($charset === '') ? "$table.name" : "CONVERT($table.name USING $charset) COLLATE {$charset}_unicode_ci";
        $selects[] = "(SELECT " . (($type === 'product') ? 1 : 0) . " AS is_product, $table.id AS id, $position.sort_order AS sort_order, $name AS name $source)";
    }

    $result = db_q(
        "SELECT listed.is_product, listed.id
        FROM (" . implode(' UNION ALL ', $selects) . ") AS listed
        ORDER BY listed.sort_order ASC, listed.name ASC, listed.is_product ASC, listed.id ASC
        LIMIT " . (int) $per_page . " OFFSET " . (int) $offset) or output_error(lang('Query failed.'));
    $keys = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $keys[] = array('type' => $row['is_product'] ? 'product' : 'product group', 'id' => $row['id']);
    }

    return $keys;
}

/**
 * The rows of a group's child groups or products with every column the
 * layouts and the page's list data read.
 *
 * @param int        $group_id
 * @param string     $type     'product group' or 'product'
 * @param array|null $ids      only these, null for all
 * @return array
 */
function pg_catalog_browse_rows($group_id, $type, $ids)
{
    $sources = pg_catalog_browse_sources($group_id);
    $table = ($type === 'product') ? 'products' : 'product_groups';
    $columns = "$table.id, $table.name, $table.short_description, $table.full_description, $table.keywords, $table.image_name, $table.address_name, "
        . (($type === 'product')
            ? 'products_groups_xref.sort_order, products.price, products.selection_type, products.inventory, ' . pg_stock_web_sql('products') . ' AS inventory_quantity'
            : 'product_groups.sort_order, product_groups.display_type');
    $only = ($ids === null) ? '' : " AND ($table.id IN (" . implode(',', array_map('intval', $ids)) . '))';
    $result = db_q("SELECT $columns " . $sources[$type] . $only) or output_error(lang('Query failed.'));
    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $row['type'] = $type;
        $rows[] = $row;
    }

    return $rows;
}

/**
 * One child group of a browsed group on the classic Catalog page, from its
 * row. $full_description adds the column a custom layout's templates read.
 * Pure.
 *
 * @param array $row
 * @param bool  $full_description
 * @return array
 */
function pg_catalog_browse_group_item(array $row, $full_description)
{
    $item = array();

    foreach (array('id', 'name', 'sort_order', 'short_description', 'full_description', 'keywords', 'image_name', 'display_type') as $column) {
        if (($column !== 'full_description') || $full_description) {
            $item[$column] = $row[$column] ?? '';
        }
    }

    $item['type'] = 'product group';

    return $item;
}

/**
 * The page numbers the links name: the first, the last and three on each
 * side of the page shown. Pure.
 *
 * @param int $page
 * @param int $pages
 * @return array
 */
function pg_catalog_browse_link_numbers($page, $pages)
{
    return array_values(array_unique(array_merge(
        array(1),
        range(max(1, $page - 3), min($pages, $page + 3)),
        array((int) $pages))));
}

/**
 * The links to a group's pages, printed under the items; '' for one page.
 * They keep the address's other parameters, and the first page's link has no
 * page number, so each page has one address. The classes are those of the
 * form list view's page links, which every site's style covers. Pure.
 *
 * @param int    $page
 * @param int    $pages
 * @param string $address the request address
 * @param string $name    the address parameter that carries the page number
 * @param string $anchor  the anchor the links end at, '' for none
 * @return string HTML
 */
function pg_catalog_browse_links_html($page, $pages, $address, $name = 'page_number', $anchor = '')
{
    if ($pages <= 1) {
        return '';
    }

    $parts = explode('?', (string) preg_replace('/#.*$/s', '', (string) $address), 2);
    $parameters = array();
    parse_str($parts[1] ?? '', $parameters);
    $query = pg_form_list_carry_query($parameters, function ($key) use ($name) {
        return in_array($key, array($name, 'cart_added'), true);
    });
    // One slash in front: "//name" would lead to another host.
    $path = '/' . ltrim($parts[0], '/');
    $url = function ($number) use ($path, $query, $name, $anchor) {
        $pairs = array_filter(array($query, ($number > 1) ? $name . '=' . $number : ''), 'strlen');

        return h($path . ($pairs ? '?' . implode('&', $pairs) : '') . (($anchor !== '') ? '#' . $anchor : ''));
    };
    $links = array();

    if ($page > 1) {
        $links[] = '<a href="' . $url($page - 1) . '" class="previous" rel="prev" aria-label="' . h(lang('Previous')) . '">&lt;</a>';
    }

    $before = 0;

    foreach (pg_catalog_browse_link_numbers($page, $pages) as $number) {
        if ($number > $before + 1) {
            $links[] = '<span>...</span>';
        }

        $links[] = ($number === (int) $page)
            ? '<span class="current" aria-current="page">' . $number . '</span>'
            : '<a href="' . $url($number) . '" class="number">' . $number . '</a>';
        $before = $number;
    }

    if ($page < $pages) {
        $links[] = '<a href="' . $url($page + 1) . '" class="next" rel="next" aria-label="' . h(lang('Next')) . '">&gt;</a>';
    }

    // The space keeps the numbers apart, and lets the row wrap on a phone, on a
    // site whose own style has no rule for these classes.
    return '<div style="clear: both"></div><nav class="software_pagination" style="word-spacing: 0.75em" aria-label="' . h(lang('Page navigation')) . '">'
        . implode(' ', $links) . '</nav>';
}

/**
 * Whether the page's Catalog widget was built from its classic page (setting
 * classic_page) and still lists as many items a page: a later page of it is
 * then the classic one's in the head too. Not while the widget searches.
 *
 * @param int $page_id
 * @return bool
 */
function pg_catalog_browse_widget($page_id)
{
    $cfg = _pg_find_system_widget_on_page($page_id, 'catalog_listing')['cfg'] ?? array();

    return !empty($cfg['classic_page']) && ((int) ($cfg['items_per_page'] ?? 0) === PG_CATALOG_BROWSE_PER_PAGE)
        && (empty($cfg['search_enabled']) || !is_string($_GET['query'] ?? null) || (trim($_GET['query']) === ''));
}

/**
 * The later page of its group a classic Catalog page shows on this request,
 * for the head: its canonical address and its title name it. The first page
 * and a search have none.
 *
 * @param int    $page_id
 * @param string $page_slug the router's page value (/shop/<group address>)
 * @return array page (0 for none) and pages
 */
function pg_catalog_browse_later_page($page_id, $page_slug)
{
    $none = array('page' => 0, 'pages' => 1);
    $requested = $_GET['page_number'] ?? null;

    // Only an address that names a later page costs the count.
    if ((pg_canonical_page_number($requested) === 0) || (pg_catalog_search_term($page_id, get_layout_type($page_id)) != '')) {
        return $none;
    }

    $properties = get_page_type_properties($page_id, 'catalog');
    $group_id = (int) ($properties['product_group_id'] ?? 0);

    if ($group_id === 0) {
        $group_id = (int) db_value("SELECT id FROM product_groups WHERE parent_id = '0' LIMIT 1");
    }

    pg_widget_load('catalog');
    $shown = pg_catalog_browse_page($requested, pg_catalog_browse_total(_pg_catalog_listing_resolve_active_group($group_id, (string) $page_slug)));

    return ($shown['page'] > 1) ? $shown : $none;
}
