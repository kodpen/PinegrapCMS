<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The picker's product kind: a product of the catalog by id, searched by
 * name with the picker's folded match and resolved for a field, without a
 * folder tree. It is open to the people who manage the catalog (a role 3
 * user with the commerce right). Also the Edit Featured & New Items view of
 * one product chosen with it: the product's rows in each of its groups.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

/**
 * The product kind's registry row (pg_picker_kinds()). commerce: a role 3
 * user needs the commerce right instead of folder edit rights. Pure.
 *
 * @return array
 */
function pg_picker_product_kind()
{
    return array('source' => 'products', 'types' => array(), 'public' => false, 'design' => false, 'archived' => false, 'value' => 'id', 'role' => 3, 'commerce' => true, 'tree' => false, 'pictures' => false, 'upload' => false);
}

/**
 * The kinds whose items are records, not files or pages: the field draws
 * them without folders and without Browse. Pure.
 *
 * @return string[]
 */
function pg_picker_config_record_kinds()
{
    $names = array();

    foreach (pg_picker_kinds() as $name => $kind) {
        if (!in_array($kind['source'], array('files', 'pages'), true)) {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * Whether a kind asks for the commerce right. Pure.
 *
 * @param mixed $kind_name
 * @return bool
 */
function pg_picker_commerce_kind($kind_name)
{
    $kinds = pg_picker_kinds();

    return is_string($kind_name) && !empty($kinds[$kind_name]['commerce']);
}

/**
 * A role 3 user's commerce right, as validate_user() or a user row gives
 * it. Pure.
 *
 * @param array $user
 * @return bool
 */
function pg_picker_commerce_rights($user)
{
    return in_array($user['manage_ecommerce'] ?? false, array(true, 1, '1', 'yes'), true);
}

/**
 * The right a role 3 user needs for a kind (pg_picker_access_verdict()):
 * the commerce right for a commerce kind, the right to manage campaigns for
 * the campaigns' kind, otherwise edit rights to a folder.
 *
 * @param string $kind_name
 * @param array  $user validate_user()
 * @return bool
 */
function pg_picker_role_rights($kind_name, $user)
{
    if ((int) $user['role'] < 3) {
        return false;
    }

    $kinds = pg_picker_kinds();

    if (is_string($kind_name) && !empty($kinds[$kind_name]['email'])) {
        return in_array($user['manage_emails'] ?? false, array(true, 1, '1', 'yes'), true);
    }

    return pg_picker_commerce_kind($kind_name) ? pg_picker_commerce_rights($user) : (bool) no_acl_check($user['id']);
}

/**
 * A product as a picker item: the line under its name is the short
 * description, and "Disabled" for a product the catalog does not show. Pure.
 *
 * @param array  $row   id, name, short_description, enabled
 * @param string $thumb the picture's panel address, '' without one
 * @return array id, value, text, type, folder, detail, thumb
 */
function pg_picker_product_item($row, $thumb)
{
    $detail = array_filter(array(
        trim((string) ($row['short_description'] ?? '')),
        ((string) ($row['enabled'] ?? '1') === '0') ? lang('Disabled') : '',
    ), 'strlen');

    return array(
        'id' => (int) ($row['id'] ?? 0),
        'value' => (int) ($row['id'] ?? 0),
        'text' => (string) ($row['name'] ?? ''),
        'type' => 'product',
        'folder' => 0,
        'detail' => implode(' · ', $detail),
        'thumb' => (string) $thumb,
    );
}

/**
 * A stored product id's state: gone, in the Recycle Bin, or there. Pure.
 *
 * @param array|null $row its products row, null when there is none
 * @return string 'missing', 'binned' or 'ok'
 */
function pg_picker_product_state($row)
{
    if (!is_array($row)) {
        return 'missing';
    }

    return ((string) ($row['recycled'] ?? '0') === '1') ? 'binned' : 'ok';
}

/**
 * The items of product rows, each with its picture's panel address.
 *
 * @param array $rows
 * @return array
 */
function pg_picker_product_items($rows)
{
    $items = array();

    foreach ((array) $rows as $row) {
        $image = (string) ($row['image_name'] ?? '');
        $thumb = '';

        if (($image !== '') && function_exists('pg_image_panel_thumb_url')) {
            $thumb = pg_image_panel_thumb_url(pg_file_page_address($image));
        }

        $items[] = pg_picker_product_item($row, $thumb);
    }

    return $items;
}

/**
 * The product rows the typed text finds in the ID / SKU (name) or in the
 * name the Product screen shows (short_description), folded as the picker
 * folds, the SKU also without its dashes and slashes
 * (pg_list_search_code()), and those the shared search found ('found') by
 * another code or, last, by its words ('found_rank' 3); a row where either starts
 * with it first, each group in the order read. Pure.
 *
 * @param array $rows
 * @param mixed $query
 * @return array
 */
function pg_picker_product_matches($rows, $query)
{
    $needle = pg_picker_fold($query);

    if ($needle === '') {
        return array();
    }

    $code = pg_list_search_code($query);
    $first = array();
    $rest = array();
    $by_words = array();

    foreach ((array) $rows as $row) {
        $at = ($code === '') ? false : mb_strpos(pg_list_search_code((string) ($row['name'] ?? '')), $code, 0, 'UTF-8');

        foreach (array('name', 'short_description') as $key) {
            $text = (string) ($row[$key] ?? '');
            $found = ($text === '') ? false : mb_strpos(pg_picker_fold($text), $needle, 0, 'UTF-8');

            if (($found !== false) && (($at === false) || ($found < $at))) {
                $at = $found;
            }
        }

        if ($at === 0) {
            $first[] = $row;
        } elseif (($at !== false) || (!empty($row['found']) && ((int) ($row['found_rank'] ?? 2) < 3))) {
            $rest[] = $row;
        } elseif (!empty($row['found'])) {
            $by_words[] = $row;
        }
    }

    return array_merge($first, $rest, $by_words);
}

/** The products columns an item is made from. */
function pg_picker_product_columns()
{
    return 'id, name, short_description, enabled, image_name';
}

/**
 * The answer to a request of the product kind: search (the folded match on
 * the SKU or the product name, or a code, binned products left out), list (every product by name, paged),
 * tree (no folders; the count of products), resolve (pg_picker_product_resolve_answer()).
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @return array
 */
function pg_picker_product_answer($request, $user)
{
    $live = "1" . pg_catalog_bin_live_sql('products');

    switch ($request['request']) {
        case 'search':
            $query = $request['q'];

            if (pg_picker_fold($query) === '') {
                return array('items' => array(), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => false);
            }

            $term = pg_picker_like_term($query);
            $found = pg_product_search_sql($query);
            $rows = db_items(
                "SELECT " . pg_picker_product_columns() . ", " . $found . " AS found, " . pg_product_search_rank_sql($query) . " AS found_rank FROM products
                WHERE " . $live . " AND ((LOWER(name) LIKE '%" . e($term) . "%') OR (LOWER(short_description) LIKE '%" . e($term) . "%') OR " . $found . ")
                " . str_replace('ORDER BY ', 'ORDER BY ' . pg_product_search_order_sql($query), pg_picker_search_order('name', $term)) . "
                LIMIT " . pg_picker_scan_limit());
            $rows = array_slice(pg_picker_product_matches(is_array($rows) ? $rows : array(), $query), pg_picker_offset($request['page'], $request['per_page']), $request['per_page'] + 1);
            $slice = pg_picker_page_slice($rows, $request['per_page']);

            return array('items' => pg_picker_product_items(pg_product_rows_pictures_shown($slice['items'])), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => $slice['more']);

        case 'list':
            $rows = db_items(
                "SELECT " . pg_picker_product_columns() . " FROM products
                WHERE " . $live . "
                ORDER BY name, id
                LIMIT " . pg_picker_offset($request['page'], $request['per_page']) . ", " . ($request['per_page'] + 1));
            $slice = pg_picker_page_slice(is_array($rows) ? $rows : array(), $request['per_page']);

            return array('folder' => 0, 'crumbs' => array(), 'items' => pg_picker_product_items(pg_product_rows_pictures_shown($slice['items'])), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => $slice['more'], 'next' => '');

        case 'tree':
            return array('types' => array(), 'nodes' => array(), 'total' => (int) db_value("SELECT COUNT(*) FROM products WHERE " . $live));

        case 'resolve':
            return pg_picker_product_resolve_answer($request, $user);
    }

    return array('items' => array());
}

/**
 * The state of each stored product id a field holds, with its name and line
 * when it is there or in the Recycle Bin.
 *
 * @param array $request kind, values
 * @param array $user
 * @return array items: [{value, text, state, ...}]
 */
function pg_picker_product_resolve_answer($request, $user)
{
    $ids = pg_picker_ids($request['values'] ?? array());
    $found = array();

    if ($ids) {
        // recycled is read only where the catalog's bin is set up.
        $recycled = (function_exists('pg_catalog_bin_ready') && pg_catalog_bin_ready()) ? ', recycled' : '';
        $rows = db_items("SELECT " . pg_picker_product_columns() . $recycled . " FROM products WHERE id IN (" . implode(', ', $ids) . ")");

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $found[(int) $row['id']] = $row;
        }

        $found = pg_product_rows_pictures_shown($found);
    }

    $items = array();

    foreach ((array) ($request['values'] ?? array()) as $value) {
        $row = $found[(int) $value] ?? null;
        $state = pg_picker_product_state($row);
        $item = array('value' => $value, 'text' => '', 'state' => $state);

        if ($row !== null) {
            $item = array_merge(pg_picker_product_items(array($row))[0], $item);
            $item['text'] = (string) $row['name'];
        }

        $items[] = $item;
    }

    return array('items' => $items);
}

/**
 * The product Edit Featured & New Items shows alone, from its address. Pure.
 *
 * @param array $get
 * @return int 0 for none
 */
function pg_featured_new_product_id($get)
{
    $value = $get['product'] ?? null;

    return (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value)) ? (int) $value : 0;
}

/**
 * A view's address query with the chosen product added. Pure.
 *
 * @param string $query      pg_featured_new_view_query()
 * @param int    $product_id 0 for none
 * @return string
 */
function pg_featured_new_product_query($query, $product_id)
{
    if ((int) $product_id < 1) {
        return (string) $query;
    }

    return (($query === '') ? '?' : $query . '&') . 'product=' . (int) $product_id;
}

/**
 * The rows of Edit Featured & New Items that hold one product, one in each
 * of its groups, with the groups above each, as indexes in list order. A
 * product group with the same id is not the product. Pure.
 *
 * @param array $items      get_items_that_can_be_featured_and_new()
 * @param int   $product_id
 * @return int[]
 */
function pg_featured_new_product_rows($items, $product_id)
{
    $product_id = (int) $product_id;

    if ($product_id < 1) {
        return array();
    }

    $items = (array) $items;
    $row_groups = pg_featured_new_row_groups($items);
    $group_rows = pg_featured_new_group_rows($items);
    $listed = array();

    foreach ($items as $index => $item) {
        if (!is_array($item) || (($item['type'] ?? '') !== 'product') || ((int) ($item['id'] ?? 0) !== $product_id)) {
            continue;
        }

        foreach ($row_groups[$index] ?? array() as $group_id) {
            if (isset($group_rows[$group_id])) {
                $listed[$group_rows[$group_id]] = true;
            }
        }

        $listed[$index] = true;
    }

    $listed = array_keys($listed);
    sort($listed);

    return $listed;
}
