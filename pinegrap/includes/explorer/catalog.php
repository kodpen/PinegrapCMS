<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Catalog: product groups and products through the explorer. The access and
 * bin gates, the group tree and its subtrees, group statistics, breadcrumbs,
 * the tile payloads of groups and products, group memberships and the SEO
 * score ring. Loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The catalog is a folder tree wearing different words. product_groups has
// parent_id, sort_order, name, image_name and seo_score, exactly the columns
// the folder tree runs on, and products hang off groups through
// products_groups_xref the way pages hang off folders. So the explorer takes
// it as a fifth mode rather than a screen of its own -- the same route the
// backups mode took, which feeds this shell from the filesystem.
//
// One rule is not shared with folders, and it is the one that produces bugs
// when it is forgotten: browsing a group lists its DIRECT products, while the
// counts and the price range on a group tile describe its WHOLE subtree. A
// store root usually holds no products of its own, so a direct-membership
// count there reads as an empty catalog while the screen is still full of
// category tiles.

function pg_catalog_access($user)
{
    return (($user['role'] < 3) || ($user['manage_ecommerce'] == true));
}

// Whether the 2026.4.9 columns are in place. Before that upgrade the catalog
// simply has no bin, the same way the file manager had none before 2026.4.7,
// and nothing here pretends otherwise.
function pg_catalog_recycle_ready()
{
    static $ready = null;

    if ($ready !== null) {
        return $ready;
    }

    // The flag columns are only half of it: the catalog writes its deletions
    // into recycle_bin like everything else, and the countdown and the daily
    // purge both read the retention setting that lives beside it.
    $ready = (pg_recycle_ready() == true)
        && pg_schema_has('product_groups', 'recycled')
        && pg_schema_has('products', 'recycled');

    return $ready;
}

// The WHERE fragment that keeps binned rows out of a listing. Empty before the
// upgrade, so the same queries run either way.
function pg_catalog_live_filter($table, $recycled = false)
{
    if (pg_catalog_recycle_ready() == false) {
        return '';
    }

    return ' AND (' . $table . '.recycled = ' . ($recycled ? "'1'" : "'0'") . ')';
}

// How many groups the bin lists: the tops of the binned subtrees. A group
// binned inside a binned parent comes back with that parent and is not a
// tile of its own, so the badge does not count it either.
function pg_catalog_bin_top_group_count($recycled_map)
{
    $count = 0;

    foreach ((array) $recycled_map as $row) {

        if (isset($recycled_map[(int) $row['parent_id']]) == false) {
            $count++;
        }
    }

    return $count;
}

// Every group, once, keyed by id. The table is small -- a few dozen rows on a
// large store -- so the whole tree is walked in memory rather than through a
// recursive CTE, which is also what the catalog widget settled on.
function pg_catalog_group_map($recycled = false)
{
    static $maps = array();

    $key = $recycled ? 'recycled' : 'live';

    if (isset($maps[$key])) {
        return $maps[$key];
    }

    $map = array();

    $rows = db_items(
        "SELECT
            id,
            name,
            parent_id,
            sort_order,
            enabled,
            display_type,
            image_name,
            short_description,
            address_name,
            seo_score,
            seo_analysis_current,
            featured,
            timestamp,
            user
        FROM product_groups
        WHERE 1 = 1" . pg_catalog_live_filter('product_groups', $recycled) . "
        ORDER BY sort_order, name");

    foreach ((array) $rows as $row) {
        $map[(int) $row['id']] = $row;
    }

    $maps[$key] = $map;

    return $map;
}

function pg_catalog_child_groups($parent_id)
{
    $children = array();

    foreach (pg_catalog_group_map() as $id => $row) {
        if ((int) $row['parent_id'] == (int) $parent_id) {
            $children[] = $row;
        }
    }

    return $children;
}

// Whether $target_id is $group_id itself or sits somewhere under it, walking
// the target's parents through a group map (id => row with parent_id). A
// parent_id ring ends the walk instead of hanging it.
function pg_catalog_group_is_within($map, $target_id, $group_id)
{
    $current = (int) $target_id;
    $group_id = (int) $group_id;
    $seen = array();

    while (($current > 0) && (isset($seen[$current]) == false)) {

        if ($current == $group_id) {
            return true;
        }

        if (isset($map[$current]) == false) {
            return false;
        }

        $seen[$current] = true;
        $current = (int) $map[$current]['parent_id'];
    }

    return false;
}

// The group itself plus everything under it. Guarded against a parent_id loop,
// which a hand-edited database can produce and which would otherwise hang the
// request rather than fail it.
function pg_catalog_subtree_ids($group_id)
{
    static $cache = array();

    $group_id = (int) $group_id;

    if (isset($cache[$group_id])) {
        return $cache[$group_id];
    }

    $map = pg_catalog_group_map();
    $ids = array();
    $queue = array($group_id);
    $guard = 5000;

    while ((count($queue) > 0) && ($guard-- > 0)) {

        $current = (int) array_shift($queue);

        if (isset($ids[$current])) {
            continue;
        }

        $ids[$current] = true;

        foreach ($map as $id => $row) {
            if (((int) $row['parent_id'] == $current) && (!isset($ids[(int) $id]))) {
                $queue[] = (int) $id;
            }
        }
    }

    $cache[$group_id] = array_keys($ids);

    return $cache[$group_id];
}

// The same walk over the binned side of the catalog.
//
// pg_catalog_subtree_ids() reads the live map, which is what binning needs: it
// collects what is still on the site. Restoring and purging need the other
// half -- what is in the bin under this group -- so the walk is repeated
// against the recycled map rather than filtering the live one.
function pg_catalog_recycled_subtree_ids($group_id)
{
    $map = pg_catalog_group_map(true);
    $ids = array();
    $queue = array((int) $group_id);
    $guard = 5000;

    while ((count($queue) > 0) && ($guard-- > 0)) {

        $current = (int) array_shift($queue);

        if ((isset($ids[$current])) || (isset($map[$current]) == false)) {
            continue;
        }

        $ids[$current] = true;

        foreach ($map as $id => $row) {
            if (((int) $row['parent_id'] == $current) && (!isset($ids[(int) $id]))) {
                $queue[] = (int) $id;
            }
        }
    }

    return array_keys($ids);
}

// Where a restored group goes: under the group it came from, or under the root
// group when that one is gone or is in the bin by now, itself or through a
// group above it. The File Manager's rule for a folder
// (pg_explorer_restore_target()): a live group below a binned one is in no
// list. The reason is '' for its own parent, 'gone' or 'binned' for the root;
// binned_id is the group in the bin that stands in the way.
// $live_map and $binned_map are pg_catalog_group_map()'s two halves.
// $restoring are the groups that come out of the bin in the same request: a
// parent among them is as good as live, whichever of the two comes first.
function pg_catalog_restore_target($group_id, $live_map, $binned_map, $root_id, $restoring = array())
{
    $group_id = (int) $group_id;
    $root_id = (int) $root_id;
    $row = isset($binned_map[$group_id]) ? $binned_map[$group_id] : (isset($live_map[$group_id]) ? $live_map[$group_id] : null);
    $parent_id = is_array($row) ? (int) $row['parent_id'] : 0;
    $own = array('id' => $parent_id, 'reason' => '', 'binned_id' => 0);

    if (($parent_id <= 0) || ($root_id <= 0) || ($root_id == $group_id)) {
        return $own;
    }

    $restoring = array_flip(array_map('intval', (array) $restoring));

    if ((isset($live_map[$parent_id]) == false) && (isset($binned_map[$parent_id]) == false)) {
        return array('id' => $root_id, 'reason' => 'gone', 'binned_id' => 0);
    }

    $current = $parent_id;
    $seen = array();

    while (($current > 0) && (isset($seen[$current]) == false) && (isset($restoring[$current]) == false)) {

        $seen[$current] = true;

        if (isset($binned_map[$current])) {
            return array('id' => $root_id, 'reason' => 'binned', 'binned_id' => $current);
        }

        $current = isset($live_map[$current]) ? (int) $live_map[$current]['parent_id'] : 0;
    }

    return $own;
}

// The name of a group of either half of pg_catalog_group_map().
function pg_catalog_restore_group_name($group_id, $live_map, $binned_map)
{
    if (isset($live_map[$group_id])) {
        return (string) $live_map[$group_id]['name'];
    }

    return isset($binned_map[$group_id]) ? (string) $binned_map[$group_id]['name'] : '';
}

// What the bin's list says of a group before its restore: the group it goes
// under and, when that is the root in place of its parent, why. $target is
// pg_catalog_restore_target().
function pg_catalog_restore_origin_name($target, $live_map, $binned_map)
{
    $name = pg_catalog_restore_group_name($target['id'], $live_map, $binned_map);

    if ($target['reason'] === 'gone') {
        return lang(array('string' => '{var:1} (its parent group is gone)', 'vars' => array($name)));
    }

    if ($target['reason'] === 'binned') {
        return lang(array('string' => '{var:1} (its parent group {var:2} is in the Recycle Bin)', 'vars' => array($name, pg_catalog_restore_group_name($target['binned_id'], $live_map, $binned_map))));
    }

    return $name;
}

// The sentence of the restore's answer for a group that did not go back under
// its parent; '' for one that did. Plain text: the toast sets it with
// textContent.
function pg_catalog_restore_note($group_name, $target, $live_map, $binned_map)
{
    $name = pg_catalog_restore_group_name($target['id'], $live_map, $binned_map);

    if ($target['reason'] === 'gone') {
        return lang(array('string' => '{var:1} was put under {var:2}: its parent group is gone.', 'vars' => array($group_name, $name)));
    }

    if ($target['reason'] === 'binned') {
        return lang(array('string' => '{var:1} was put under {var:2}: its parent group {var:3} is in the Recycle Bin.', 'vars' => array($group_name, $name, pg_catalog_restore_group_name($target['binned_id'], $live_map, $binned_map))));
    }

    return '';
}

// What this request has counted of the groups so far, by group id: 'stats' as
// pg_catalog_group_stats() answers and 'direct' as
// pg_catalog_direct_product_count() does.
function &pg_catalog_group_counts()
{
    static $counts = array('stats' => array(), 'direct' => array());

    return $counts;
}

// Counts the groups a screen is about to draw in one query, whatever their
// number: pg_catalog_group_stats() and pg_catalog_direct_product_count() then
// answer for them without one of their own. The memberships of the groups and
// of everything under them are read once and added up here, a product that
// sits in two groups of a subtree once.
function pg_catalog_groups_count_together($group_ids)
{
    $counts = &pg_catalog_group_counts();
    $subtrees = array();
    $read = array();

    foreach ((array) $group_ids as $group_id) {

        $group_id = (int) $group_id;

        if (isset($counts['stats'][$group_id], $counts['direct'][$group_id])) {
            continue;
        }

        $subtrees[$group_id] = pg_catalog_subtree_ids($group_id);

        foreach ($subtrees[$group_id] as $id) {
            $read[(int) $id] = true;
        }
    }

    if (count($subtrees) == 0) {
        return;
    }

    $result = db_q(
        "SELECT
            products_groups_xref.product_group,
            products_groups_xref.product,
            products.price,
            CASE
                WHEN ((products.inventory = '1') AND (products.inventory_quantity <= 0) AND (products.backorder = '0'))
                THEN 1 ELSE 0
            END AS sold_out
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        WHERE (products_groups_xref.product_group IN (" . implode(',', array_keys($read)) . "))" . pg_catalog_live_filter('products'));

    // Without an answer nothing is kept: each group asks for itself.
    if (!$result) {
        return;
    }

    $direct = array();
    $listed = array();
    $sold_out = array();
    $price_min = array();
    $price_max = array();

    while ($row = mysqli_fetch_assoc($result)) {

        $id = (int) $row['product_group'];
        $product_id = (int) $row['product'];
        $price = (int) $row['price'];

        if (isset($direct[$id]) == false) {
            $direct[$id] = 0;
            $listed[$id] = array();
            $sold_out[$id] = array();
            $price_min[$id] = $price;
            $price_max[$id] = $price;
        }

        $direct[$id]++;
        $listed[$id][$product_id] = true;
        $price_min[$id] = min($price_min[$id], $price);
        $price_max[$id] = max($price_max[$id], $price);

        if ($row['sold_out'] == '1') {
            $sold_out[$id][$product_id] = true;
        }
    }

    foreach ($subtrees as $group_id => $ids) {

        $products = array();
        $empty_shelves = array();
        $lowest = null;
        $highest = null;

        foreach ($ids as $id) {

            if (isset($direct[$id]) == false) {
                continue;
            }

            $products += $listed[$id];
            $empty_shelves += $sold_out[$id];
            $lowest = ($lowest === null) ? $price_min[$id] : min($lowest, $price_min[$id]);
            $highest = ($highest === null) ? $price_max[$id] : max($highest, $price_max[$id]);
        }

        $counts['stats'][$group_id] = array('products' => count($products), 'price_min' => $lowest, 'price_max' => $highest, 'out_of_stock' => count($empty_shelves));
        $counts['direct'][$group_id] = isset($direct[$group_id]) ? $direct[$group_id] : 0;
    }
}

// How many products live under a group, and what they cost.
//
// COUNT(DISTINCT) rather than a sum of per-group counts: a product may sit in
// two groups of the same subtree ("Pens" and "New arrivals"), and summing would
// count it twice. A query a group, and memoized; a screen that draws several
// groups counts them first with pg_catalog_groups_count_together().
function pg_catalog_group_stats($group_id)
{
    $counts = &pg_catalog_group_counts();

    $group_id = (int) $group_id;

    if (isset($counts['stats'][$group_id])) {
        return $counts['stats'][$group_id];
    }

    $ids = pg_catalog_subtree_ids($group_id);

    $stats = array('products' => 0, 'price_min' => null, 'price_max' => null, 'out_of_stock' => 0);

    // A group in the bin is not part of the live tree, so its subtree walk finds
    // only itself; the count below is then simply its own direct members.


    if (count($ids) > 0) {

        // Sold out rides along in the query that was already being run for the
        // count and the price range, so a group knowing it holds an empty shelf
        // costs nothing extra. Sold out is the storefront's own rule: stock is
        // tracked, none is left, and back orders are off -- a product on back
        // order is still orderable, so it is not flagged here.
        //
        // COUNT(DISTINCT ...) rather than SUM(CASE ...) because a product may be
        // listed by two groups inside the same subtree and would be counted
        // twice.
        $row = db_item(
            "SELECT
                COUNT(DISTINCT products_groups_xref.product) AS total,
                MIN(products.price) AS price_min,
                MAX(products.price) AS price_max,
                COUNT(DISTINCT CASE
                    WHEN ((products.inventory = '1') AND (products.inventory_quantity <= 0) AND (products.backorder = '0'))
                    THEN products_groups_xref.product
                END) AS out_of_stock
            FROM products_groups_xref
            INNER JOIN products ON products.id = products_groups_xref.product
            WHERE (products_groups_xref.product_group IN (" . implode(',', array_map('intval', $ids)) . "))" . pg_catalog_live_filter('products'));

        if (is_array($row)) {
            $stats['products'] = (int) $row['total'];
            $stats['price_min'] = ($row['price_min'] === null) ? null : (int) $row['price_min'];
            $stats['price_max'] = ($row['price_max'] === null) ? null : (int) $row['price_max'];
            $stats['out_of_stock'] = (int) $row['out_of_stock'];
        }
    }

    $counts['stats'][$group_id] = $stats;

    return $stats;
}

// Products that belong to this group itself. The grid lists these; the subtree
// belongs to the counts, not to the listing.
function pg_catalog_direct_product_count($group_id)
{
    $counts = &pg_catalog_group_counts();

    if (isset($counts['direct'][(int) $group_id])) {
        return $counts['direct'][(int) $group_id];
    }

    return (int) db_value(
        "SELECT COUNT(*)
        FROM products_groups_xref
        INNER JOIN products ON products.id = products_groups_xref.product
        WHERE (products_groups_xref.product_group = '" . e((int) $group_id) . "')" . pg_catalog_live_filter('products'));
}

function pg_catalog_breadcrumb($group_id)
{
    $map = pg_catalog_breadcrumb_trail($group_id);
    $crumbs = array();

    foreach ($map as $row) {
        $crumbs[] = array('id' => (int) $row['id'], 'name' => $row['name']);
    }

    return $crumbs;
}

// Root first, the group itself last.
function pg_catalog_breadcrumb_trail($group_id)
{
    $map = pg_catalog_group_map();
    $trail = array();
    $current = (int) $group_id;
    $guard = 200;

    while (($current > 0) && (isset($map[$current])) && ($guard-- > 0)) {
        array_unshift($trail, $map[$current]);
        $current = (int) $map[$current]['parent_id'];
    }

    return $trail;
}

// display_type is not a display detail, it is what the row IS.
//
//   browse  -> a category. Holds subcategories and products; you walk into it.
//   select  -> a variant set. One sellable thing whose members are its variants,
//              which is why the storefront links it to the product detail page
//              and strips Add to Cart from it. view_products.php?mode=variant_sets
//              lists exactly these rows.
//
// Both are product_groups and take the same operations -- rename, move, enable,
// reorder -- so they stay one kind and the screen tells them apart by this.
function pg_catalog_group_role($display_type)
{
    return ($display_type == 'select') ? 'variant_set' : 'category';
}

// Takes the pictures whose file was deleted off the cards of a listing, so
// they draw their icon. The File Manager is asked once for the groups, the
// products and the open group together.
function pg_catalog_items_pictures_shown(&$groups, &$products, &$current)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $items = pg_product_rows_pictures_shown(array_merge($groups, $products, is_array($current) ? array($current) : array()));

    foreach ($items as &$item) {
        if ($item['image_name'] === '') {
            $item['image_url'] = '';
        }
    }

    unset($item);

    $products_from = count($groups);
    $current_at = $products_from + count($products);

    if (is_array($current)) {
        $current = $items[$current_at];
    }

    $groups = array_slice($items, 0, $products_from);
    $products = array_slice($items, $products_from, $current_at - $products_from);
}

// One group as the explorer draws it. Same envelope the folder rows use, so
// selection, sorting, renaming and the clipboard need no special case.
function pg_catalog_group_item($row)
{
    $id = (int) $row['id'];
    $stats = pg_catalog_group_stats($id);
    $children = pg_catalog_child_groups($id);
    $direct = pg_catalog_direct_product_count($id);

    return array(
        'kind' => 'group',
        'id' => $id,
        'parent_id' => (int) $row['parent_id'],
        'name' => (string) $row['name'],
        'type' => 'group',
        'size' => 0,
        'size_label' => '',
        'timestamp' => (int) $row['timestamp'],
        'order' => (int) $row['sort_order'],
        'enabled' => ($row['enabled'] == '1'),
        'display_type' => (string) $row['display_type'],
        'catalog_role' => pg_catalog_group_role($row['display_type']),
        'featured' => ($row['featured'] == '1'),
        'image_name' => (string) $row['image_name'],
        // What the cards draw: a picture replaced under its name shows at once.
        'image_url' => pg_file_page_address($row['image_name']),
        'short_description' => (string) $row['short_description'],
        'address_name' => (string) $row['address_name'],
        'seo_score' => (int) $row['seo_score'],
        'seo' => pg_catalog_seo_payload($row),
        'counts' => array(
            'groups' => count($children),
            'products' => $direct,
            'products_deep' => $stats['products']),
        'price_min' => $stats['price_min'],
        'price_max' => $stats['price_max'],
        'out_of_stock' => $stats['out_of_stock'],
        'has_children' => (count($children) > 0),
        'empty' => ((count($children) == 0) && ($direct == 0)),
        'edit_url' => 'edit_product_group.php?id=' . $id,
        'can_edit' => true);
}

// Several groups as the explorer draws them, counted together.
function pg_catalog_group_items($rows)
{
    pg_catalog_groups_count_together(array_column($rows, 'id'));

    return array_map('pg_catalog_group_item', array_values($rows));
}

function pg_catalog_product_item($row)
{
    $id = (int) $row['id'];

    return array(
        'kind' => 'product',
        'id' => $id,
        'name' => (string) $row['name'],
        'type' => 'product',
        'size' => 0,
        'size_label' => '',
        'timestamp' => (int) $row['timestamp'],
        'order' => isset($row['sort_order']) ? (int) $row['sort_order'] : 0,
        'enabled' => ($row['enabled'] == '1'),
        'price' => (int) $row['price'],
        'image_name' => (string) $row['image_name'],
        // What the cards draw: a picture replaced under its name shows at once.
        'image_url' => pg_file_page_address($row['image_name']),
        // The storefront prints this, not the name: the name is the ID / SKU.
        // The grid keeps calling rows by their name, so this rides along beside
        // it rather than replacing it.
        'short_description' => (string) $row['short_description'],
        'address_name' => (string) $row['address_name'],
        'seo_score' => (int) $row['seo_score'],
        // Stock is only a number when the product is actually tracked; an
        // untracked product is always available and saying "0 in stock" about
        // it would be a lie the operator then chases.
        'inventory' => ($row['inventory'] == '1'),
        'quantity' => (int) $row['inventory_quantity'],
        'backorder' => ($row['backorder'] == '1'),
        'group_id' => isset($row['product_group']) ? (int) $row['product_group'] : 0,
        'group_name' => isset($row['group_name']) ? (string) $row['group_name'] : '',
        // Filled in by pg_catalog_attach_memberships(). A product is not a page:
        // it can sit in several groups at once, so "which group is it in" has no
        // single answer and the screen has to be able to say so.
        'groups' => array(),
        'group_count' => 0,
        'seo' => pg_catalog_seo_payload($row),
        'edit_url' => 'edit_product.php?id=' . $id,
        'can_edit' => true);
}

// The groups every listed product belongs to, in one query for the whole screen.
//
// Pages and files live in exactly one folder, so the file manager never had to
// ask this. Products are a many-to-many through products_groups_xref, and that
// difference reaches the surface: a product shown here may be reachable from
// three categories, removing it from this one does not delete it, and dragging
// it elsewhere is a membership change rather than a move.
function pg_catalog_attach_memberships(&$products)
{
    if (count($products) == 0) {
        return;
    }

    $ids = array();

    foreach ($products as $product) {
        $ids[] = (int) $product['id'];
    }

    $rows = db_items(
        "SELECT
            products_groups_xref.product,
            products_groups_xref.product_group,
            product_groups.name,
            product_groups.display_type
        FROM products_groups_xref
        INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
        WHERE products_groups_xref.product IN (" . implode(',', $ids) . ")
        ORDER BY product_groups.name");

    $by_product = array();

    foreach ((array) $rows as $row) {

        $product_id = (int) $row['product'];

        if (isset($by_product[$product_id]) == false) {
            $by_product[$product_id] = array();
        }

        $by_product[$product_id][] = array(
            'id' => (int) $row['product_group'],
            'name' => (string) $row['name'],
            'catalog_role' => pg_catalog_group_role($row['display_type']));
    }

    foreach ($products as $index => $product) {

        $product_id = (int) $product['id'];
        $groups = isset($by_product[$product_id]) ? $by_product[$product_id] : array();

        $products[$index]['groups'] = $groups;
        $products[$index]['group_count'] = count($groups);

        // In the flat view the row has no group of its own to show; the first
        // one by name stands in, and group_count says how many more there are.
        if (($products[$index]['group_name'] == '') && (count($groups) > 0)) {
            $products[$index]['group_name'] = $groups[0]['name'];
        }
    }
}

// The score ring the page tiles draw, for rows that carry a score but not the
// flag bitmap pages have. Same colours, so the three screens cannot drift.
function pg_catalog_seo_payload($row)
{
    require_once(PG_FUNCTIONS_DIR . '/seo.php');

    $score = isset($row['seo_score']) ? (int) $row['seo_score'] : 0;
    $current = isset($row['seo_analysis_current']) ? ($row['seo_analysis_current'] == '1') : ($score > 0);

    if (($score <= 0) || ($current == false)) {
        return array('scored' => false);
    }

    $color = pg_seo_score_color($score);

    return array(
        'scored' => true,
        'score' => $score,
        'class' => (string) $color['class'],
        'style' => (string) $color['style'],
        'hex' => pg_seo_score_hex($score),
        'labels' => array());
}
