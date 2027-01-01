<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product bundles: a products row with bundle = 1 whose contents are other
 * products in fixed whole quantities, kept in product_bundle_items
 * (2026.11.0, 11.0.54). A bundle is sold, priced, taxed and shipped as one
 * product; a component is a plain product (no bundle inside a bundle, no
 * donation, gift card or recurring product, and none that gives its buyer
 * something when it is sold: bundle_parts.php).
 *
 * The bundle's inventory, inventory_quantity, out_of_stock and backorder are
 * a cache of what its components allow (pg_bundle_stock_now()): on a site with
 * stock locations the most sets that one place of pg_stock_web_places() can
 * give, since an order takes its units from one location; the merchant's
 * own back order choice is kept apart in bundle_backorder, so the cached
 * backorder can go up again (pg_bundle_backorder()). Every reader
 * of products.inventory_quantity keeps working unchanged. With
 * bundle_pricing = 'sum' its price is the components' sum less
 * bundle_discount_bp basis points (pg_bundle_price()). The cache is
 * refreshed by pg_bundle_refresh_for(), which pg_marketplace_product_changed()
 * calls: every stock and price writer already calls that after its write,
 * pg_product_stock_changed() included. A product import calls neither and
 * ends with pg_bundle_refresh_all(). A transfer between two locations and a
 * change of the locations themselves move no total, so they refresh the
 * bundles on their own (pg_stock_transfer(), pg_stock_web_places_changed()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// The most components one bundle holds, and the most of one component.
define('PG_BUNDLE_MAX_ITEMS', 50);
define('PG_BUNDLE_MAX_QUANTITY', 9999);

// The config_text row that keeps the places the bundles were last counted by.
define('PG_BUNDLE_COUNTED', 'bundle_stock_by_location');

// The bundles compared with one set of reads.
define('PG_BUNDLE_REFRESH_BATCH', 200);

/**
 * Whether the bundle schema is in place: the code lands before the upgrade
 * runs.
 *
 * @return bool
 */
function pg_bundles_ready()
{
    return pg_schema_has('product_bundle_items') && pg_schema_has('products', 'bundle');
}

/**
 * Whether products.bundle_backorder is in place (2026.11.0, 11.0.176).
 *
 * @return bool
 */
function pg_bundle_backorder_ready()
{
    return pg_schema_has('products', 'bundle_backorder');
}

/**
 * The backorder a bundle's cache takes: the merchant's own choice, only while
 * every tracked component takes back orders. The choice is bundle_backorder;
 * a row read before the upgrade added it has only the cached backorder,
 * which then stands for the choice.
 *
 * @param array $bundle            products row with backorder, and bundle_backorder when it exists
 * @param bool  $backorder_allowed pg_bundle_stock()['backorder_allowed']
 * @return int 0 or 1
 */
function pg_bundle_backorder($bundle, $backorder_allowed)
{
    $column = array_key_exists('bundle_backorder', $bundle) ? 'bundle_backorder' : 'backorder';
    $choice = isset($bundle[$column]) && ((string) $bundle[$column] === '1');

    return ($choice && $backorder_allowed) ? 1 : 0;
}

/**
 * The contents a form or a caller handed over, cleaned: whole positive ids
 * and quantities, the bundle itself left out, one row per product (a product
 * named twice adds its quantities), at most PG_BUNDLE_MAX_ITEMS rows in the
 * order given.
 *
 * @param array $items     rows with product_id and quantity
 * @param int   $bundle_id
 * @return array list of array('product_id' => int, 'quantity' => int)
 */
function pg_bundle_items_normalize($items, $bundle_id = 0)
{
    $bundle_id = (int) $bundle_id;
    $merged = array();

    foreach ((array) $items as $item) {
        if (!is_array($item) || !isset($item['product_id'])) {
            continue;
        }

        $product_id = (int) $item['product_id'];
        $quantity = isset($item['quantity']) ? (int) $item['quantity'] : 1;

        if (($product_id <= 0) || ($product_id === $bundle_id) || ($quantity <= 0)) {
            continue;
        }

        if (isset($merged[$product_id])) {
            $merged[$product_id] += $quantity;
        } elseif (count($merged) < PG_BUNDLE_MAX_ITEMS) {
            $merged[$product_id] = $quantity;
        }
    }

    $list = array();

    foreach ($merged as $product_id => $quantity) {
        $list[] = array('product_id' => $product_id, 'quantity' => min($quantity, PG_BUNDLE_MAX_QUANTITY));
    }

    return $list;
}

/**
 * Why a product cannot go into a bundle, '' when it can.
 *
 * @param array $product products row: bundle, selection_type, gift_card, recurring,
 *                       the columns of pg_product_gift_select_sql(), recycled
 *                       when the column exists
 * @param bool  $held    the bundle holds it already: a product that began to
 *                       give something afterwards stays in it, and the screens
 *                       say so (pg_bundle_part_gift_note()); one that grants
 *                       private access is refused at the next save
 * @return string the reason, in English for lang()
 */
function pg_bundle_component_problem($product, $held = false)
{
    if (!empty($product['bundle'])) {
        return 'A bundle cannot hold another bundle.';
    }

    // The bundle would go on selling a product taken out of the shop, and
    // the bin could never empty it (a component is never deleted).
    if (!empty($product['recycled'])) {
        return 'A product in the Recycle Bin cannot be part of a bundle.';
    }

    if (isset($product['selection_type']) && ($product['selection_type'] === 'donation')) {
        return 'A donation cannot be part of a bundle.';
    }

    if (!empty($product['gift_card'])) {
        return 'A gift card cannot be part of a bundle.';
    }

    if (!empty($product['recurring'])) {
        return 'A recurring product cannot be part of a bundle.';
    }

    // Completion reads only the bundle's own row, so what a component gives
    // would be paid for and never given.
    $kinds = pg_product_gift_kinds();

    foreach (pg_product_gifts($product) as $kind) {
        if (!$held || ($kind === 'access')) {
            return $kinds[$kind]['refusal'];
        }
    }

    return '';
}

/**
 * The stock a bundle's components allow, counted from the inventory_quantity
 * the rows carry: a location's units (pg_bundle_stock_by_location()) or the
 * totals of a site without locations. What the shop may sell is
 * pg_bundle_stock_now().
 *
 * Each tracked component allows floor(its stock / quantity) bundles; the
 * bundle has the least of them. An untracked component sets no limit, and
 * when no component is tracked the bundle tracks no stock either. A bundle
 * with no contents is tracked with none, so it cannot be sold. Back orders
 * are allowed only when every tracked component takes them.
 *
 * @param array $components rows with quantity, inventory, inventory_quantity, backorder
 * @return array inventory (0/1), inventory_quantity, backorder_allowed (bool)
 */
function pg_bundle_stock($components)
{
    $components = (array) $components;

    if (!$components) {
        return array('inventory' => 1, 'inventory_quantity' => 0, 'backorder_allowed' => false);
    }

    $least = null;
    $backorder = true;

    foreach ($components as $component) {
        if (empty($component['inventory'])) {
            continue;
        }

        $per_bundle = max(1, (int) $component['quantity']);
        $stock = (int) $component['inventory_quantity'];
        $allows = ($stock > 0) ? intdiv($stock, $per_bundle) : 0;

        $least = ($least === null) ? $allows : min($least, $allows);

        if (empty($component['backorder'])) {
            $backorder = false;
        }
    }

    if ($least === null) {
        return array('inventory' => 0, 'inventory_quantity' => 0, 'backorder_allowed' => true);
    }

    return array('inventory' => 1, 'inventory_quantity' => $least, 'backorder_allowed' => $backorder);
}

/**
 * How many sets each location can give from what is kept there. Pure.
 *
 * @param array $components   pg_bundle_items() rows
 * @param array $rows         product id => (location id => units)
 *                            (pg_stock_rows_by_product())
 * @param array $location_ids
 * @param int   $default_id   holds the total of a product without rows
 * @return array location id => sets, in the order of $location_ids
 */
function pg_bundle_stock_by_location($components, array $rows, array $location_ids, $default_id)
{
    $sets = array();

    foreach ($location_ids as $location_id) {
        $there = array();

        foreach ((array) $components as $component) {
            $component['inventory_quantity'] = pg_stock_available_at($rows[(int) $component['product_id']] ?? array(), $location_id, $default_id, $component['inventory_quantity']);
            $there[] = $component;
        }

        $sets[(int) $location_id] = pg_bundle_stock($there)['inventory_quantity'];
    }

    return $sets;
}

/**
 * The most sets any ONE place the shop sells from can give. Parts in two
 * locations are never added up: an order takes its units from one. Without
 * locations the totals count. Pure.
 *
 * @param array $components pg_bundle_items() rows
 * @param array $places     pg_stock_web_places(), empty without locations
 * @param array $rows       product id => (location id => units)
 * @return array as pg_bundle_stock()
 */
function pg_bundle_stock_of_one_location($components, array $places, array $rows)
{
    $stock = pg_bundle_stock($components);

    if ($places && $stock['inventory']) {
        $stock['inventory_quantity'] = max(pg_bundle_stock_by_location($components, $rows, array_column($places, 'id'), pg_stock_pick_default($places)));
    }

    return $stock;
}

/**
 * The stock of some bundles as it stands: the one place their figure is
 * worked out. A few reads, however many bundles, components and locations.
 *
 * @param array $contents bundle id => pg_bundle_items() rows
 * @return array bundle id => as pg_bundle_stock()
 */
function pg_bundle_stock_now(array $contents)
{
    $places = pg_stock_web_places();
    $rows = $places ? pg_bundle_part_rows($contents) : array();
    $stock = array();

    foreach ($contents as $bundle_id => $components) {
        $stock[$bundle_id] = pg_bundle_stock_of_one_location($components, $places, $rows);
    }

    return $stock;
}

/**
 * Where the components of some bundles are kept, in one read.
 *
 * @param array $contents bundle id => pg_bundle_items() rows
 * @return array product id => (location id => units)
 */
function pg_bundle_part_rows(array $contents)
{
    $ids = array();

    foreach ($contents as $components) {
        foreach ($components as $component) {
            $ids[(int) $component['product_id']] = (int) $component['product_id'];
        }
    }

    return pg_stock_rows_by_product($ids);
}

/**
 * How many sets of a product a location can give, for a reader that sells
 * from that location alone (the till, a saved cart line): a bundle's own
 * product_stock rows were seeded once and are never kept up.
 *
 * @param int $product_id
 * @param int $location_id
 * @return int|null null for a product that is no bundle, and without locations
 */
function pg_bundle_quantity_at($product_id, $location_id)
{
    return pg_bundles_quantity_at(array($product_id), $location_id)[(int) $product_id] ?? null;
}

/**
 * pg_bundle_quantity_at() of several products, their contents and the parts'
 * stock read once.
 *
 * @param int[] $product_ids
 * @param int   $location_id
 * @return array product id => units; a product that is no bundle is left out
 */
function pg_bundles_quantity_at(array $product_ids, $location_id)
{
    $bundle_ids = ($location_id && pg_stock_has_locations()) ? array_keys(pg_bundle_ids_among($product_ids)) : array();

    if (!$bundle_ids) {
        return array();
    }

    $contents = pg_bundle_items_of($bundle_ids);
    $rows = pg_bundle_part_rows($contents);
    $here = array();
    $units = array();

    foreach (pg_stock_locations() as $location) {
        if (((int) $location['id'] === (int) $location_id) && !pg_stock_location_is_closed($location)) {
            $here[] = (int) $location_id;
        }
    }

    foreach ($bundle_ids as $bundle_id) {
        $units[$bundle_id] = pg_bundle_stock_by_location($contents[$bundle_id] ?? array(), $rows, $here, pg_stock_default_location())[(int) $location_id] ?? 0;
    }

    return $units;
}

/**
 * What bringing the parts together would add: the sets every location's
 * units allow beyond what the shop sells, the place that would need the
 * fewest units brought to it, and the units each part lacks there. Pure.
 *
 * @param array $components pg_bundle_items() rows
 * @param array $places     pg_stock_web_places()
 * @param array $rows       product id => (location id => units)
 * @return array empty when nothing would be gained, else more (sets),
 *               location (the place's row), missing (product id => units)
 */
function pg_bundle_parts_apart($components, array $places, array $rows)
{
    $whole = pg_bundle_stock($components)['inventory_quantity'];
    $more = $whole - pg_bundle_stock_of_one_location($components, $places, $rows)['inventory_quantity'];
    $best = array();

    if ($more <= 0) {
        return array();
    }

    foreach ($places as $place) {
        $missing = array();

        foreach ($components as $component) {
            $product_id = (int) $component['product_id'];
            $lacks = $whole * max(1, (int) $component['quantity'])
                - pg_stock_available_at($rows[$product_id] ?? array(), $place['id'], pg_stock_pick_default($places), $component['inventory_quantity']);

            if (!empty($component['inventory']) && ($lacks > 0)) {
                $missing[$product_id] = $lacks;
            }
        }

        if (!$best || (array_sum($missing) < array_sum($best['missing']))) {
            $best = array('more' => $more, 'location' => $place, 'missing' => $missing);
        }
    }

    return $best;
}

/**
 * The location that holds the most whole sets among those that are on and
 * open to sale but that no order of the web shop can use. Pure.
 *
 * @param array $components pg_bundle_items() rows
 * @param array $locations  pg_stock_locations()
 * @param array $places     pg_stock_web_places()
 * @param array $rows       product id => (location id => units)
 * @return array empty for none, else sets and location (its row)
 */
function pg_bundle_sets_unsold($components, array $locations, array $places, array $rows)
{
    $best = array();

    if (!pg_bundle_stock($components)['inventory']) {
        return $best;
    }

    foreach ($locations as $location) {
        if (!pg_stock_location_sells($location) || in_array((int) $location['id'], array_map('intval', array_column($places, 'id')), true)) {
            continue;
        }

        $sets = pg_bundle_stock_by_location($components, $rows, array($location['id']), pg_stock_pick_default($locations))[(int) $location['id']];

        if ($sets > ($best['sets'] ?? 0)) {
            $best = array('sets' => $sets, 'location' => $location);
        }
    }

    return $best;
}

/**
 * Where a bundle's sets wait, in one line for the Bundle card: whole at a
 * location the shop does not sell from (pg_bundle_sets_unsold()), else in
 * parts that lie apart (pg_bundle_parts_apart()).
 *
 * @param array $components pg_bundle_items() rows
 * @return string HTML, '' when the shop sells every set there is
 */
function pg_bundle_parts_apart_note($components)
{
    if (!pg_stock_has_locations()) {
        return '';
    }

    $locations = pg_stock_locations();
    $places = pg_stock_web_places($locations);
    $rows = pg_bundle_part_rows(array($components));
    $unsold = pg_bundle_sets_unsold($components, $locations, $places, $rows);

    if ($unsold) {
        return lang(array(
            'string' => ($unsold['sets'] === 1)
                ? '{var:1} set lies at {var:2}, which no shipping method sells from.'
                : '{var:1} sets lie at {var:2}, which no shipping method sells from.',
            'vars' => array(pg_format_number($unsold['sets'], 0), h($unsold['location']['name']))));
    }

    $apart = pg_bundle_parts_apart($components, $places, $rows);

    if (!$apart) {
        return '';
    }

    $parts = array();

    foreach ($components as $component) {
        if (isset($apart['missing'][(int) $component['product_id']])) {
            $parts[] = pg_format_number($apart['missing'][(int) $component['product_id']], 0) . ' × ' . h(pg_bundle_item_label($component));
        }
    }

    return lang(array(
        'string' => ($apart['more'] === 1)
            ? '{var:1} more set could be made if the parts were brought together: {var:2} lacks {var:3}.'
            : '{var:1} more sets could be made if the parts were brought together: {var:2} lacks {var:3}.',
        'vars' => array(pg_format_number($apart['more'], 0), h($apart['location']['name']), pg_bundle_names_cut($parts))));
}

/**
 * A bundle's price in minor units.
 *
 * 'fixed' keeps the price typed on the bundle; 'sum' adds the components'
 * prices times their quantities and takes the discount off, rounded to the
 * smallest unit of the base currency (a whole yen).
 *
 * @param string $pricing     'fixed' or 'sum'
 * @param int    $own_price   products.price of the bundle
 * @param array  $components  rows with price and quantity
 * @param int    $discount_bp the discount in basis points (1250 = 12.5%)
 * @param int    $step        pg_currency_minor_step() of the base
 * @return int
 */
function pg_bundle_price($pricing, $own_price, $components, $discount_bp, $step = 1)
{
    if ($pricing !== 'sum') {
        return (int) $own_price;
    }

    $sum = 0;

    foreach ((array) $components as $component) {
        $sum += (int) $component['price'] * max(1, (int) $component['quantity']);
    }

    $discount_bp = min(10000, max(0, (int) $discount_bp));

    return (int) pg_round_to_step((int) round($sum * (10000 - $discount_bp) / 10000), pg_money_step_kept($step, array_column((array) $components, 'price')));
}

/**
 * A discount typed as a percentage ("12.5", "12,5", "10 %", "%10") in basis
 * points, 0 for anything that is not a number from 0 to 100. One per cent
 * sign before or after the number is read as part of it.
 *
 * @param mixed $value
 * @return int
 */
function pg_bundle_discount_bp_from_input($value)
{
    $value = trim(preg_replace('/^\s*%|%\s*$/', '', (string) $value, 1));
    $value = str_replace(',', '.', $value);

    if (($value === '') || !is_numeric($value)) {
        return 0;
    }

    $bp = (int) round((float) $value * 100);

    return (($bp < 0) || ($bp > 10000)) ? 0 : $bp;
}

/**
 * A bundle's contents with what the screen and the refresh read of each
 * component, in their order.
 *
 * @param int $bundle_id
 * @return array
 */
function pg_bundle_items($bundle_id)
{
    return pg_bundle_items_of(array($bundle_id))[(int) $bundle_id] ?? array();
}

/**
 * pg_bundle_items() of several bundles in one read.
 *
 * @param array $bundle_ids
 * @return array bundle id => rows; a bundle with no contents has an empty list
 */
function pg_bundle_items_of($bundle_ids)
{
    $items = array();

    foreach ((array) $bundle_ids as $bundle_id) {
        if ((int) $bundle_id > 0) {
            $items[(int) $bundle_id] = array();
        }
    }

    if (!$items || !pg_bundles_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT
            product_bundle_items.bundle_id,
            product_bundle_items.product_id,
            product_bundle_items.quantity,
            products.name,
            products.short_description,
            products.price,
            products.inventory,
            products.inventory_quantity,
            products.backorder,
            products.bundle,
            products.selection_type,
            products.gift_card,
            products.recurring" . pg_product_gift_select_sql('products') . (pg_schema_has('products', 'recycled') ? ',
            products.recycled' : '') . "
        FROM product_bundle_items
        INNER JOIN products ON products.id = product_bundle_items.product_id
        WHERE product_bundle_items.bundle_id IN (" . implode(',', array_keys($items)) . ")
        ORDER BY product_bundle_items.bundle_id, product_bundle_items.sort_order, product_bundle_items.id");

    foreach ($rows as $row) {
        $items[(int) $row['bundle_id']][] = $row;
    }

    return $items;
}

/**
 * How the product screen names a component: its short description with the
 * product code in brackets, or the code alone.
 *
 * @param array $product row with name and short_description
 * @return string plain text, not escaped
 */
function pg_bundle_item_label($product)
{
    $code = isset($product['name']) ? (string) $product['name'] : '';
    $description = isset($product['short_description']) ? trim((string) $product['short_description']) : '';

    return ($description !== '') ? $description . ' (' . $code . ')' : $code;
}

/**
 * Why a bundle cannot hold these contents, and the component the reason is
 * about: every component must exist and may go into a bundle, and a product
 * that is itself in a bundle cannot be one.
 *
 * @param int   $bundle_id
 * @param array $items cleaned contents (pg_bundle_items_normalize())
 * @param int   $copied_from the bundle these contents are copied from: what
 *                           it holds may go into its copy
 * @return array problem ('' when the contents can be held, otherwise the
 *               reason in English for lang()) and product (the refused
 *               component's row with name and short_description, or an
 *               empty array when the reason names no one component)
 */
function pg_bundle_items_refusal($bundle_id, $items, $copied_from = 0)
{
    if ($items && pg_bundle_is_component($bundle_id)) {
        return array('problem' => 'A product that is part of a bundle cannot be a bundle itself.', 'product' => array());
    }

    $ids = array();

    foreach ((array) $items as $item) {
        $ids[] = (int) $item['product_id'];
    }

    if (!$ids) {
        return array('problem' => '', 'product' => array());
    }

    $found = db_items(
        "SELECT id, name, short_description, bundle, selection_type, gift_card, recurring" . pg_product_gift_select_sql('products')
            . (pg_schema_has('products', 'recycled') ? ', recycled' : '') . "
        FROM products
        WHERE id IN (" . implode(',', $ids) . ")");

    if (count($found) !== count($ids)) {
        return array('problem' => 'A product in the bundle could not be found.', 'product' => array());
    }

    $held = array_map('intval', array_column(pg_bundle_items(((int) $copied_from > 0) ? $copied_from : $bundle_id), 'product_id'));

    foreach ($found as $product) {
        $problem = pg_bundle_component_problem($product, in_array((int) $product['id'], $held, true));

        if ($problem !== '') {
            return array('problem' => $problem, 'product' => $product);
        }
    }

    return array('problem' => '', 'product' => array());
}

/**
 * Why a bundle cannot hold these contents, '' when it can
 * (pg_bundle_items_refusal() without the product).
 *
 * @param int   $bundle_id
 * @param array $items cleaned contents (pg_bundle_items_normalize())
 * @param int   $copied_from as pg_bundle_items_refusal()
 * @return string the reason, in English for lang()
 */
function pg_bundle_items_problem($bundle_id, $items, $copied_from = 0)
{
    $refusal = pg_bundle_items_refusal($bundle_id, $items, $copied_from);

    return $refusal['problem'];
}

/**
 * Why a product cannot be switched into a bundle, '' when it can: a product
 * inside another bundle cannot become one, with contents or without, or the
 * bundle holding it would hold a bundle and take the cached stock of this
 * one as a component's. A product that already is a bundle is not asked
 * again; its contents are checked by pg_bundle_items_problem().
 *
 * @param bool $was_bundle   the stored products.bundle
 * @param bool $is_component pg_bundle_is_component()
 * @return string the reason, in English for lang()
 */
function pg_bundle_switch_on_problem($was_bundle, $is_component)
{
    return (!$was_bundle && $is_component) ? 'A product that is part of a bundle cannot be a bundle itself.' : '';
}

/**
 * Replace a bundle's contents. Nothing is written when a component is
 * refused.
 *
 * @param int   $bundle_id
 * @param array $items rows with product_id and quantity
 * @param int   $copied_from as pg_bundle_items_refusal()
 * @return string '' when saved, otherwise the reason in English for lang()
 */
function pg_bundle_items_save($bundle_id, $items, $copied_from = 0)
{
    $bundle_id = (int) $bundle_id;

    if (($bundle_id <= 0) || !pg_bundles_ready()) {
        return 'Bundles are not available until the software update has run.';
    }

    $items = pg_bundle_items_normalize($items, $bundle_id);
    $problem = pg_bundle_items_problem($bundle_id, $items, $copied_from);

    if ($problem !== '') {
        return $problem;
    }

    // The rows are written in one statement and what left the bundle goes after
    // them: a refused write leaves the contents it had.
    $rows = array();

    foreach ($items as $sort_order => $item) {
        array_push($rows, $bundle_id, $item['product_id'], $item['quantity'], $sort_order);
    }

    // Two saves of one bundle run one after the other: each would take the
    // rows of the other away.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = pg_turn_take('product_bundle_items:' . $bundle_id);

    $saved = !$items || db_q(
        "INSERT INTO product_bundle_items (bundle_id, product_id, quantity, sort_order) VALUES " . implode(', ', array_fill(0, count($items), '(?, ?, ?, ?)')) . "
        ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), sort_order = VALUES(sort_order)",
        $rows);

    $saved = $saved && db_q(
        "DELETE FROM product_bundle_items WHERE bundle_id = ?" . ($items ? " AND product_id NOT IN (" . implode(', ', array_map('intval', array_column($items, 'product_id'))) . ")" : ''),
        array($bundle_id));

    pg_turn_give($turn);

    return $saved ? '' : 'The bundle contents could not be saved.';
}

/**
 * The bundles a product is a component of.
 *
 * @param int $product_id
 * @return array bundle ids
 */
function pg_bundle_ids_containing($product_id)
{
    $product_id = (int) $product_id;

    if (($product_id <= 0) || !pg_bundles_ready()) {
        return array();
    }

    return array_map('intval', db_values(
        "SELECT DISTINCT bundle_id FROM product_bundle_items WHERE product_id = '" . $product_id . "'"));
}

/**
 * Whether a bundle's new stock turns its out of stock mark. Pure.
 *
 * @param int|string $was_flagged products.out_of_stock before the refresh
 * @param int        $inventory   1 while the bundle tracks stock
 * @param int        $quantity
 * @return bool
 */
function pg_bundle_sold_out_flips($was_flagged, $inventory, $quantity)
{
    return ((string) $was_flagged === '1') !== (((int) $inventory === 1) && ((int) $quantity <= 0));
}

/**
 * Some bundles' rows with what they should hold now: the four cached
 * columns, worked out from the components. A product that is no bundle is
 * left out.
 *
 * @param int[] $bundle_ids
 * @return array bundle id => row, with now: price, inventory,
 *               inventory_quantity, backorder
 */
function pg_bundle_rows_now(array $bundle_ids)
{
    $bundle_ids = array_filter(array_map('intval', $bundle_ids));

    if (!$bundle_ids || !pg_bundles_ready()) {
        return array();
    }

    $bundles = db_items(
        "SELECT id, name, short_description, price, inventory, inventory_quantity, out_of_stock, backorder, bundle_pricing, bundle_discount_bp"
            . (pg_bundle_backorder_ready() ? ', bundle_backorder' : '') . "
        FROM products
        WHERE (id IN (" . implode(',', $bundle_ids) . ")) AND (bundle = '1')", 'id');

    if (!$bundles) {
        return array();
    }

    $contents = pg_bundle_items_of(array_keys($bundles));
    $stock = pg_bundle_stock_now($contents);
    $step = pg_currency_minor_step(pg_base_move_catalogue_base());

    foreach ($bundles as $id => $bundle) {
        $bundles[$id]['now'] = array(
            'price'              => pg_bundle_price($bundle['bundle_pricing'], $bundle['price'], $contents[$id], $bundle['bundle_discount_bp'], $step),
            'inventory'          => $stock[$id]['inventory'],
            'inventory_quantity' => $stock[$id]['inventory_quantity'],
            'backorder'          => pg_bundle_backorder($bundle, $stock[$id]['backorder_allowed']),
        );
    }

    return $bundles;
}

/**
 * Whether a bundle's stored row holds something else than it should. Pure.
 *
 * @param array $bundle a row of pg_bundle_rows_now()
 * @return bool
 */
function pg_bundle_row_is_old($bundle)
{
    foreach ($bundle['now'] as $column => $value) {
        if ((int) $bundle[$column] !== $value) {
            return true;
        }
    }

    return false;
}

/**
 * Recompute one bundle's cached stock and price from its components and
 * write what changed. A stock change is announced like any other
 * (pg_product_stock_changed(), source 'bundle'); a price change is recorded
 * in the price history and queued for the marketplaces.
 *
 * The write matches only the row that was read, so of two refreshes at the
 * same moment one writes and announces; the other reads again.
 *
 * @param int $bundle_id
 * @param int $attempt   reads so far that another refresh overtook
 * @return bool whether the row changed
 */
function pg_bundle_refresh($bundle_id, $attempt = 0)
{
    $bundle_id = (int) $bundle_id;
    $bundle = pg_bundle_rows_now(array($bundle_id))[$bundle_id] ?? null;

    if (!$bundle) {
        return false;
    }

    $stock = $bundle['now'];
    $price = $stock['price'];
    $backorder = $stock['backorder'];

    $stock_changed = ((int) $bundle['inventory'] !== $stock['inventory'])
        || ((int) $bundle['inventory_quantity'] !== $stock['inventory_quantity']);
    $price_changed = ((int) $bundle['price'] !== $price);
    $backorder_changed = ((int) $bundle['backorder'] !== $backorder);

    if (!$stock_changed && !$price_changed && !$backorder_changed) {
        return false;
    }

    db("UPDATE products SET
            price = '" . $price . "',
            inventory = '" . $stock['inventory'] . "',
            inventory_quantity = '" . $stock['inventory_quantity'] . "',
            backorder = '" . $backorder . "',
            " . pg_product_out_of_stock_sql((bool) $stock['inventory'], $stock['inventory_quantity'], (string) $bundle['out_of_stock']) . "
        WHERE (id = '" . $bundle_id . "')
            AND (price = '" . (int) $bundle['price'] . "')
            AND (inventory = '" . (int) $bundle['inventory'] . "')
            AND (inventory_quantity = '" . (int) $bundle['inventory_quantity'] . "')
            AND (backorder = '" . (int) $bundle['backorder'] . "')
        LIMIT 1");

    if (mysqli_affected_rows(db::$con) < 1) {
        return ($attempt < 3) && pg_bundle_refresh($bundle_id, $attempt + 1);
    }

    if ($price_changed) {
        pg_audit('update', 'product', $bundle_id, array('price' => $bundle['price']), array('price' => (string) $price), pg_audit_label_of('products', $bundle));
        pg_price_history_record($bundle_id, 'panel');
    }

    // Sold out or back on sale with its products: the stored lists say the
    // other, whichever visitor, job or panel write moved them.
    if (pg_bundle_sold_out_flips($bundle['out_of_stock'], $stock['inventory'], $stock['inventory_quantity']) && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    if ($stock_changed) {
        pg_product_stock_changed(
            $bundle_id,
            ((string) $bundle['inventory'] === '1') ? (int) $bundle['inventory_quantity'] : null,
            $stock['inventory_quantity'],
            'bundle');
    } else {
        pg_marketplace_product_changed($bundle_id);
    }

    return true;
}

/**
 * Refresh several bundles: all are compared with a few reads for each
 * PG_BUNDLE_REFRESH_BATCH, and only one whose row is old is refreshed, from
 * its own fresh read.
 *
 * @param array $bundle_ids
 * @return int the bundles that changed
 */
function pg_bundle_refresh_many($bundle_ids)
{
    $changed = 0;

    foreach (array_chunk((array) $bundle_ids, PG_BUNDLE_REFRESH_BATCH) as $batch) {
        foreach (array_filter(pg_bundle_rows_now($batch), 'pg_bundle_row_is_old') as $bundle) {
            if (pg_bundle_refresh((int) $bundle['id'])) {
                $changed++;
            }
        }
    }

    return $changed;
}

/**
 * Refresh the bundles a product is a component of, after its stock or price
 * was written. Called from pg_marketplace_product_changed(); the refresh of a
 * bundle calls that again for the bundle itself, which holds no bundle, so
 * the guard only saves the lookups.
 *
 * @param int $product_id
 * @return int the bundles that changed
 */
function pg_bundle_refresh_for($product_id)
{
    static $running = false;

    if ($running || !pg_bundles_ready()) {
        return 0;
    }

    $running = true;
    $changed = pg_bundle_refresh_many(pg_bundle_ids_containing($product_id));
    $running = false;

    return $changed;
}

/**
 * Whether a product row is a bundle priced as the sum of its products: its
 * price is worked out by pg_bundle_refresh(), so a typed price would only
 * last until the next refresh. A row read without the bundle columns is not.
 *
 * @param array|null $row products row with bundle and bundle_pricing
 * @return bool
 */
function pg_bundle_price_is_summed($row)
{
    return is_array($row) && !empty($row['bundle']) && isset($row['bundle_pricing'])
        && ((string) $row['bundle_pricing'] === 'sum');
}

/**
 * pg_bundle_price_is_summed() of a stored product.
 *
 * @param int $product_id
 * @return bool
 */
function pg_bundle_summed($product_id)
{
    return ((int) $product_id > 0) && pg_bundles_ready()
        && pg_bundle_price_is_summed(db_item("SELECT bundle, bundle_pricing FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1"));
}

/**
 * Refresh every bundle: after a product import, which writes stock and
 * prices without the per-product hooks, and after a change of the stock
 * locations.
 *
 * @return int the bundles that changed
 */
function pg_bundle_refresh_all()
{
    if (!pg_bundles_ready()) {
        return 0;
    }

    return pg_bundle_refresh_many(db_values("SELECT id FROM products WHERE bundle = '1'"));
}

/**
 * The general job's look at the places the web shop sells from
 * (pg_stock_web_places()): when they are others than the bundles were last
 * counted by, every bundle is worked out again. That is once after the
 * update that counts by location, and when a shipping method's start or end
 * date passes, which no writer sees. Else four small reads and nothing done;
 * a site without locations has one.
 *
 * @return int the bundles that changed
 */
function pg_bundle_refresh_due()
{
    if (!pg_bundles_ready() || !pg_stock_has_locations() || !pg_schema_has('config_text')) {
        return 0;
    }

    $ids = array_map('intval', array_column(pg_stock_web_places(), 'id'));
    sort($ids);
    $places = implode(',', $ids);

    if ((string) db_value("SELECT value FROM config_text WHERE name = '" . PG_BUNDLE_COUNTED . "'") === $places) {
        return 0;
    }

    $changed = pg_bundle_refresh_all();
    pg_config_text_save(PG_BUNDLE_COUNTED, $places);

    return $changed;
}

/**
 * Whether a product is in a bundle: a component cannot be deleted.
 *
 * @param int $product_id
 * @return bool
 */
function pg_bundle_is_component($product_id)
{
    return count(pg_bundle_ids_containing($product_id)) > 0;
}

/**
 * The bundles among some products, as a set (id => true). Empty before the
 * bundle schema exists.
 *
 * @param array $product_ids
 * @return array
 */
function pg_bundle_ids_among($product_ids)
{
    $ids = array();

    foreach ((array) $product_ids as $product_id) {
        if ((int) $product_id > 0) {
            $ids[(int) $product_id] = (int) $product_id;
        }
    }

    if (!$ids || !pg_bundles_ready()) {
        return array();
    }

    $set = array();

    foreach (db_values("SELECT id FROM products WHERE (id IN (" . implode(',', $ids) . ")) AND (bundle = '1')") as $bundle_id) {
        $set[(int) $bundle_id] = true;
    }

    return $set;
}

/**
 * How much of each cart line the stock allows, the lines taken in order.
 *
 * A plain line of a product that tracks stock without back orders takes
 * what is left of it. A bundle line takes, from each such component, its
 * quantity per bundle times the bundles allowed, so a component bought alone
 * and inside a bundle is counted once. Other lines are not limited. A
 * bundle with no contents allows none.
 *
 * A bundle line marked 'backorder' => false (the bundle's own Backorder
 * switch is off) is limited by every tracked component, even one that takes
 * back orders on its own: the bundle's cache says it cannot be sold beyond
 * that stock. So it is limited by what plain lines of such a component took
 * before it.
 *
 * A line the stock would cut below its product's minimum quantity allows
 * none and takes nothing, so its units go to the lines after it: a cut line
 * under the minimum is raised back by check_quantity() on the next submit
 * and cut again here, and the checkout never goes through.
 *
 * @param array $lines rows with id, product_id, quantity, optional minimum
 *                     (products.minimum_quantity) and, for a bundle,
 *                     components: rows with product_id and quantity, and
 *                     optional backorder (the bundle's cached backorder)
 * @param array $stock product_id => array(tracked, quantity, backorder)
 * @return array line id => array(allowed, unavailable): unavailable is true
 *               when the stock alone, before any other line, cannot cover
 *               one unit or the minimum
 */
function pg_bundle_cart_allowance($lines, $stock)
{
    $left = array();
    $limited = array();

    // Every tracked product has its units counted; only those without back
    // orders limit a line of their own.
    foreach ((array) $stock as $product_id => $row) {
        if (!empty($row['tracked'])) {
            $left[(int) $product_id] = max(0, (int) $row['quantity']);

            if (empty($row['backorder'])) {
                $limited[(int) $product_id] = true;
            }
        }
    }

    $initial = $left;
    $answer = array();

    foreach ((array) $lines as $line) {
        $wanted = max(0, (int) $line['quantity']);
        $minimum = max(1, (int) ($line['minimum'] ?? 0));

        if (isset($line['components'])) {
            $allowed = $line['components'] ? $wanted : 0;
            $alone = $allowed;
            $no_backorder = array_key_exists('backorder', $line) && empty($line['backorder']);

            foreach ($line['components'] as $component) {
                $product_id = (int) $component['product_id'];
                $per_bundle = max(1, (int) $component['quantity']);

                if (isset($limited[$product_id]) || ($no_backorder && isset($left[$product_id]))) {
                    $allowed = min($allowed, intdiv($left[$product_id], $per_bundle));
                    $alone = min($alone, intdiv($initial[$product_id], $per_bundle));
                }
            }

            if (($allowed < $wanted) && ($allowed < $minimum)) {
                $allowed = 0;
            }

            foreach ($line['components'] as $component) {
                $product_id = (int) $component['product_id'];

                if (isset($left[$product_id])) {
                    $left[$product_id] = max(0, $left[$product_id] - $allowed * max(1, (int) $component['quantity']));
                }
            }

            $answer[$line['id']] = array('allowed' => $allowed, 'unavailable' => ($alone < min($wanted, $minimum)));
            continue;
        }

        $product_id = (int) $line['product_id'];

        if (!isset($limited[$product_id])) {
            if (isset($left[$product_id])) {
                $left[$product_id] = max(0, $left[$product_id] - $wanted);
            }

            $answer[$line['id']] = array('allowed' => $wanted, 'unavailable' => false);
            continue;
        }

        $allowed = min($wanted, $left[$product_id]);

        if (($allowed < $wanted) && ($allowed < $minimum)) {
            $allowed = 0;
        }

        $left[$product_id] -= $allowed;

        $answer[$line['id']] = array('allowed' => $allowed, 'unavailable' => ($initial[$product_id] < min($wanted, $minimum)));
    }

    return $answer;
}

/**
 * Whether a sold line takes its product's components' stock instead of its
 * own: the product is a bundle and the line has an order item to keep the
 * contents it was sold with on.
 *
 * @param int|string $product_id
 * @param int|string $order_item_id
 * @param array      $bundle_ids    as pg_bundle_ids_among() gives them
 * @return bool
 */
function pg_bundle_sale_takes_components($product_id, $order_item_id, $bundle_ids)
{
    return isset($bundle_ids[(int) $product_id]) && ((int) $order_item_id > 0);
}

/**
 * The ref the stock moves of a sold bundle line carry: the order number, as
 * a plain line's moves carry it (pg_order_complete_lines(), the marketplace
 * import), so the stock history names the same order for both; the order id
 * only when the order has no number. Pure.
 *
 * @param array|null $line order_id and order_number of the order item
 * @return string
 */
function pg_bundle_sale_ref($line)
{
    if (!is_array($line)) {
        return '';
    }

    $number = trim((string) ($line['order_number'] ?? ''));

    return ($number !== '') ? $number : (string) (int) ($line['order_id'] ?? 0);
}

/**
 * A part's own selling price as the order it is sold in keeps it
 * (order_item_components.unit_price): products.price, the field a bundle
 * priced as its products' total adds up (pg_bundle_price()), in the currency
 * the order's lines are stored in. Tax is in it or not as the shop typed it,
 * the same for every part of one bundle, so the parts of a line compare with
 * each other. A priced part never comes out as 0, which stands for "not
 * kept"; an order whose rate is not known keeps none. Pure but for
 * pg_order_in_move().
 *
 * @param int         $price  products.price, base minor units
 * @param array|null  $order  charged_currency, charged_rate, and for an order
 *                            a move of the base has not reached id, status
 *                            and order_date
 * @param string|null $base   BASE_CURRENCY_CODE when omitted
 * @return int minor units of the order's currency
 */
function pg_bundle_part_unit_price($price, $order, $base = null)
{
    $price = max(0, (int) $price);
    $order = pg_order_in_move(is_array($order) ? $order : array());
    $base = pg_order_currency_code(($base === null) ? (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '') : $base);
    $code = pg_order_currency_code(isset($order['charged_currency']) ? $order['charged_currency'] : '');

    if (($price === 0) || ($code === '') || ($code === $base)) {
        return $price;
    }

    $rate = isset($order['charged_rate']) ? (float) $order['charged_rate'] : 0.0;

    if ($rate <= 0) {
        return 0;
    }

    $step = pg_currency_minor_step($code);

    return max($step, (int) pg_round_to_step((int) round($price / $rate), $step));
}

/**
 * The query of what an order's sets of one bundle were sold with, in the
 * shape pg_bundle_items() has where pg_bundle_take_stock() reads it. Pure.
 *
 * @param int  $order_id
 * @param int  $bundle_id
 * @param bool $titled pg_order_part_title_ready()
 * @return string
 */
function pg_bundle_sold_items_sql($order_id, $bundle_id, $titled)
{
    return "SELECT order_item_components.product_id, order_item_components.quantity,
            products.name, products.price, " . pg_order_part_title_sql('order_item_components', 'products', $titled) . " AS short_description
        FROM order_item_components
        LEFT JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_item_id = (SELECT MIN(sold.order_item_id)
            FROM order_item_components AS sold
            INNER JOIN order_items ON order_items.id = sold.order_item_id
            WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.product_id = '" . (int) $bundle_id . "'))
        ORDER BY order_item_components.id";
}

/**
 * The contents an order's set goes out with: the bundle's of today, and for
 * goods sent again those the first order was sold with, also when the shop
 * changed the bundle since. A first order that kept none (sold before they
 * were kept) gives today's.
 *
 * @param array|null $order     follows_order_id and follows_kind, where the
 *                              site has them
 * @param int        $bundle_id
 * @return array rows as pg_bundle_items() has them
 */
function pg_bundle_items_to_send($order, $bundle_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $first_id = is_array($order) ? (int) ($order['follows_order_id'] ?? 0) : 0;
    $sold = (($first_id > 0) && !pg_order_gave($order))
        ? (array) db_items(pg_bundle_sold_items_sql($first_id, $bundle_id, pg_order_part_title_ready()))
        : array();

    return $sold ?: pg_bundle_items($bundle_id);
}

/**
 * Take a sold bundle line off its components' stock and keep the contents
 * it was sold with in order_item_components, each with its cost and its own
 * selling price, so a later edit of the bundle or of a part's price never
 * changes this order, its return or its invoice. The name each was sold
 * under, in the language the order was made in, is written here and never
 * again: a part renamed or deleted since keeps it (pg_order_part_name()).
 * A set sent again goes out as it was sold (pg_bundle_items_to_send()).
 *
 * Each tracked component with stock left goes down by its quantity per
 * bundle times the line's quantity (pg_stock_order_take(), as a plain line)
 * and is announced like any sale (pg_product_stock_changed()). The bundle's
 * own cached stock follows through the refresh the announcement runs.
 *
 * @param int    $order_item_id
 * @param int    $bundle_id
 * @param int    $quantity      bundles sold on the line
 * @param string $source        checkout, local_sale or marketplace
 * @param int    $location_id   the location the units come off with stock per
 *                              location (0: the default location)
 * @return void
 */
function pg_bundle_take_stock($order_item_id, $bundle_id, $quantity, $source, $location_id = 0)
{
    $order_item_id = (int) $order_item_id;
    $quantity = max(0, (int) $quantity);
    $order = db_item(
        "SELECT order_items.order_id, orders.order_number, orders.id, orders.status, orders.order_date"
            . (pg_order_charged_ready() ? ', orders.charged_currency, orders.charged_rate' : '')
            . (pg_schema_has('orders', 'follows_kind') ? ', orders.follows_order_id, orders.follows_kind' : '') . "
        FROM order_items
        LEFT JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.id = '" . $order_item_id . "'
        LIMIT 1");
    $order_id = is_array($order) ? (int) $order['order_id'] : 0;
    $ref = pg_bundle_sale_ref($order);
    // While the shop moves to another base currency the averages are still in
    // the old one: a part kept without a cost is worked out at its average
    // later.
    // The row keeps hundredths; order_profit.php takes the decimals of a finer
    // cost from the average that still rounds to them.
    $costs = pg_schema_has('erp_product_costs') && !pg_base_move_waits('erp');
    $prices = pg_schema_has('order_item_components', 'unit_price');
    // The same for the prices of the catalogue, which nothing works out
    // later: such a sale keeps none.
    $priced = $prices && !pg_base_move_waits('catalogue');
    $titled = pg_order_part_title_ready();
    $language = $titled ? pg_auto_campaign_order_language($order_id) : '';

    foreach (pg_bundle_items_to_send($order, $bundle_id) as $component) {
        $product_id = (int) $component['product_id'];
        $per_bundle = max(1, (int) $component['quantity']);
        $unit_cost = $costs ? (int) db_value("SELECT avg_cost FROM erp_product_costs WHERE product_id = '" . $product_id . "'") : 0;

        $values = array($order_id, $order_item_id, $product_id, $per_bundle, $unit_cost);

        if ($prices) {
            $values[] = $priced ? pg_bundle_part_unit_price($component['price'], $order) : 0;
        }

        if ($titled) {
            $values[] = pg_tr_in_language($language, function () use ($component) {
                return pg_order_line_title_seen($component['short_description']);
            });
        }

        db_q(
            "INSERT INTO order_item_components (order_id, order_item_id, product_id, quantity, unit_cost" . ($prices ? ', unit_price' : '') . ($titled ? ', product_title' : '') . ")
            VALUES (?, ?, ?, ?, ?" . ($prices ? ', ?' : '') . ($titled ? ', ?' : '') . ")",
            $values);

        // The component row keeps what this sale took (stock_taken), so a
        // cancel puts back only that; an untracked component took nothing and
        // records 0, so a cancel after tracking is switched on gives none.
        $component_row = (int) mysqli_insert_id(db::$con);

        $take = pg_stock_order_take($product_id, $per_bundle * $quantity, $location_id, $source, $ref);

        pg_stock_taken_record('order_item_components', $component_row, $take['taken']);

        if ($take['taken'] === 0) {
            continue;
        }

        // The column is unsigned and the session is not strict, so selling
        // through the stock leaves 0; the guard raises the warning once.
        db("UPDATE products SET out_of_stock = '1', out_of_stock_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $product_id . "' AND inventory_quantity <= 0 AND out_of_stock != '1'");

        if (mysqli_affected_rows(db::$con) > 0) {
            if (function_exists('pg_page_cache_mark_dirty')) {
                pg_page_cache_mark_dirty();
            }

            create_notification(array(
                'action' => 'out_stock',
                'type' => 'warning',
                'title' => pg_product_pair_name($component['name'], $component['short_description']),
                'product_id' => $product_id));
        }

        pg_product_stock_changed($product_id, $take['before'], null, $source, $take['location']);
    }
}

/**
 * The cart's stock pool counted at the order's location: a tracked product
 * with a units figure at the location takes it in place of the total; a
 * product without one (null or missing: the site has no locations) keeps
 * the total.
 *
 * @param array $stock       product_id => array(tracked, quantity, backorder)
 * @param array $at_location product_id => units at the location, or null
 * @return array the same pool
 */
function pg_bundle_stock_at_location($stock, $at_location)
{
    foreach ($stock as $product_id => $entry) {
        if ($entry['tracked'] && isset($at_location[$product_id])) {
            $stock[$product_id]['quantity'] = (int) $at_location[$product_id];
        }
    }

    return $stock;
}

/**
 * A bundle cart's stock pool less the units other checkouts hold: a tracked
 * product's quantity drops by its held units, never below 0; with nothing
 * held the pool is returned as it is. Pure.
 *
 * @param array $stock product_id => array(tracked, quantity, backorder)
 * @param array $held  product_id => units other orders hold
 * @return array
 */
function pg_bundle_stock_less_held($stock, $held)
{
    foreach ($stock as $product_id => $entry) {
        if ($entry['tracked'] && isset($held[$product_id])) {
            $stock[$product_id]['quantity'] = pg_stock_hold_less_held($entry['quantity'], $held[$product_id]);
        }
    }

    return $stock;
}

/**
 * check_inventory() for a cart that holds a bundle: every line is checked
 * against one stock pool (pg_bundle_cart_allowance()), so a component bought
 * alone and inside a bundle cannot be sold twice. A line the stock cannot
 * cover is shortened or removed with the notices check_inventory() gives.
 *
 * @param object $liveform
 * @param int    $order_id
 * @param array  $bundle_ids the bundles in the cart, as a set
 * @return void
 */
function pg_bundle_check_inventory($liveform, $order_id, $bundle_ids)
{
    $rows = db_items(
        "SELECT
            order_items.id,
            order_items.product_id,
            order_items.quantity,
            ship_tos.id AS ship_to_id,
            ship_tos.complete AS ship_to_complete,
            products.name,
            products.short_description,
            products.out_of_stock_message,
            products.inventory,
            products.inventory_quantity,
            products.backorder,
            products.minimum_quantity
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    $stock = array();
    $lines = array();
    $contents = array();

    foreach ($rows as $row) {
        $product_id = (int) $row['product_id'];
        $line = array('id' => (int) $row['id'], 'product_id' => $product_id, 'quantity' => (int) $row['quantity'], 'minimum' => (int) $row['minimum_quantity']);

        if (isset($bundle_ids[$product_id])) {
            // The bundle's cached backorder: its own choice, and only while
            // every tracked component takes back orders (pg_bundle_backorder()).
            $line['backorder'] = ((string) $row['backorder'] === '1');

            if (!isset($contents[$product_id])) {
                $contents[$product_id] = pg_bundle_items($product_id);
            }

            $line['components'] = $contents[$product_id];

            foreach ($contents[$product_id] as $component) {
                $stock[(int) $component['product_id']] = array(
                    'tracked'   => ((string) $component['inventory'] === '1'),
                    'quantity'  => (int) $component['inventory_quantity'],
                    'backorder' => ((string) $component['backorder'] === '1'));
            }
        } elseif ($row['inventory'] !== null) {
            $stock[$product_id] = array(
                'tracked'   => ((string) $row['inventory'] === '1'),
                'quantity'  => (int) $row['inventory_quantity'],
                'backorder' => ((string) $row['backorder'] === '1'));
        }

        $lines[] = $line;
    }

    // The checkout takes a bundle's components from the order's location, so
    // the cart check counts what that location holds; without locations the
    // total, as before. A product that is a component and a line of its own
    // shares one stock entry, so its units are read once. While no shipping
    // method is chosen it may be a pickup place, as in check_inventory().
    $location_id = pg_stock_pickup_cart_location((int) $order_id);
    $at_location = array();

    if ($location_id > 0) {
        foreach ($stock as $stock_product_id => $entry) {
            if ($entry['tracked']) {
                $at_location[$stock_product_id] = pg_stock_quantity_at($stock_product_id, $location_id, $entry['quantity']);
            }
        }
    }

    $stock = pg_bundle_stock_at_location($stock, $at_location);

    // Units other checkouts hold for their payment are not free for this
    // cart (includes/fn/stock_holds.php); with no holds the pool is as read.
    // The pool before the holds is kept: a line cut while it had units that
    // other checkouts hold says they may free up.
    $held = pg_stock_hold_held_for(array_keys($stock), $location_id, $order_id);
    $stock_before_holds = array_map(function ($entry) {
        return $entry['tracked'] ? (int) $entry['quantity'] : 0;
    }, $stock);
    $stock = pg_bundle_stock_less_held($stock, $held);

    $allowance = pg_bundle_cart_allowance($lines, $stock);
    $line_products = array();
    // Read at the first line cut, while the cart is still whole.
    $later = null;

    foreach ($lines as $line) {
        $line_products[$line['id']] = isset($line['components']) ? array_column($line['components'], 'product_id') : array($line['product_id']);
    }

    foreach ($rows as $row) {
        $answer = $allowance[(int) $row['id']];

        if ($answer['allowed'] >= (int) $row['quantity']) {
            continue;
        }

        $description = trim(implode(' - ', array_filter(array((string) $row['name'], (string) pg_tr_data_text((string) $row['short_description'])), 'strlen')));

        if ($description === '') {
            $description = lang('an item');
        }

        $later = ($later === null) ? pg_stock_pickup_later($order_id) : $later;
        $held_words = pg_stock_hold_notice_words(pg_stock_hold_line_held($line_products[(int) $row['id']], $stock_before_holds, $held));

        if ($answer['allowed'] === 0) {
            remove_order_item($row['id']);

            if ($later) {
                $liveform->add_notice(pg_stock_pickup_later_notice($later, h($description), true));
            } elseif ($answer['unavailable']) {
                $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because it is not currently available.', 'vars' => h($description))) . $row['out_of_stock_message'] . $held_words);
            } else {
                $liveform->add_notice(lang(array('string' => 'We\'re sorry, {var:1} has been removed from your order because the availabilty of the item is currently limited.', 'vars' => h($description))) . $held_words);
            }

            continue;
        }

        db("UPDATE order_items SET quantity = '" . (int) $answer['allowed'] . "' WHERE id = '" . (int) $row['id'] . "'");
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
        pg_pfu_quantity_lowered($row['id'], $row['quantity'], $answer['allowed']);

        if (($row['ship_to_id'] != '') && ($row['ship_to_complete'] == 1)) {
            require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            update_shipping_cost_for_ship_to($row['ship_to_id']);
        }

        $liveform->add_notice($later ? pg_stock_pickup_later_notice($later, h($description), false)
            : lang(array('string' => 'We\'re sorry, the quantity you entered for {var:1} has been reduced because the availabilty of the item is currently limited.', 'vars' => h($description))) . $held_words);
    }
}

/**
 * Put back the components a sold bundle line took, from the contents it was
 * sold with (order_item_components), so an edit of the bundle since then
 * changes nothing. Each component gives what it took
 * (pg_stock_taken_put_back()) to the location saved on the order, recorded
 * on its row (pg_stock_put_back_units()). A component that no longer tracks
 * stock is skipped. Called by pg_order_stock_put_back().
 *
 * @param int    $order_item_id
 * @param int    $quantity bundles to put back
 * @param string $source   the writer, for pg_product_stock_changed()
 * @param string $note     the stock moves' note
 * @param int    $sent     bundles that left the shop
 * @param int    $settled  bundles a return said where they went
 * @param array  $parts    which units go back (pg_order_stock_put_back())
 * @param array  $loose    product id => pieces that left without their bundle
 *                         (pg_pack_orders_loose())
 * @param int    $keeps    bundles that stay on the order: their pieces do too
 * @param bool   $serves   as pg_stock_put_back_units()
 * @return int|false the units put back; false when the line was not sold as a bundle
 */
function pg_bundle_return_stock($order_item_id, $quantity, $source, $note = '', $sent = 0, $settled = 0, array $parts = array('here' => true, 'sent' => false), array $loose = array(), $keeps = 0, $serves = false)
{
    if (!pg_bundles_ready()) {
        return false;
    }

    $taken_column = pg_stock_taken_ready('order_item_components') ? 'order_item_components.stock_taken' : 'NULL AS stock_taken';
    $components = db_items(
        "SELECT order_item_components.id, order_item_components.product_id, order_item_components.quantity, " . $taken_column . ", products.inventory
        FROM order_item_components
        INNER JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_item_id = '" . (int) $order_item_id . "'");

    if (!$components) {
        return false;
    }

    // With stock locations the units go back where the order took them:
    // the location saved on the order, the default when it names none.
    $location_id = pg_stock_order_item_location($order_item_id);
    $ref = (string) db_value("SELECT orders.order_number FROM order_items INNER JOIN orders ON orders.id = order_items.order_id WHERE order_items.id = '" . (int) $order_item_id . "'");
    $put_back = 0;

    foreach ($components as $component) {
        if ((string) $component['inventory'] !== '1') {
            continue;
        }

        // Only what the sale took goes back (stock_taken); nothing taken,
        // nothing written and nothing announced.
        $each = max(1, (int) $component['quantity']);
        $held = pg_stock_dropped_put_back($component['stock_taken'], $each * max(0, (int) $quantity), $each * max(0, (int) $keeps));
        $units = pg_stock_put_back_asked(pg_stock_put_back_parts($held, $component['quantity'], $sent, $settled, $loose[(int) $component['product_id']] ?? 0), $parts);

        if ($units === 0) {
            continue;
        }

        $put_back += pg_stock_put_back_units('order_item_components', $component['id'], $component['product_id'], $units, $location_id, $source, $ref, $note, $held + $each * max(0, (int) $keeps), $serves);
    }

    return $put_back;
}

/**
 * What a bundle saves its buyer against its components bought one by one,
 * in minor units: the components' prices times their quantities less the
 * price the bundle sells at, 0 when the bundle costs as much or more. A
 * component the visitor pays less for on its own (an offer, an account
 * price: get_discounted_product_prices()) counts at that price, so the
 * saving shown is never more than buying the components would save.
 *
 * @param array $components     rows with price, quantity and product_id
 * @param int   $price          the bundle's price as the visitor pays it
 * @param array $visitor_prices product_id => the price the visitor pays
 * @return int
 */
function pg_bundle_saving($components, $price, $visitor_prices = array())
{
    $priced = array();

    foreach ((array) $components as $component) {
        $product_id = isset($component['product_id']) ? (int) $component['product_id'] : 0;

        if (isset($visitor_prices[$product_id]) && is_numeric($visitor_prices[$product_id])) {
            $component['price'] = min((int) $component['price'], (int) round($visitor_prices[$product_id]));
        }

        $priced[] = $component;
    }

    return max(0, pg_bundle_price('sum', 0, $priced, 0) - (int) round($price));
}

/**
 * The contents of several bundles in one query, for a catalog page: what a
 * storefront shows of each component and the price its saving is read from,
 * in each bundle's order: the components a sale takes (pg_bundle_items_of()).
 * One switched off, in the Recycle Bin too, comes without its address and
 * its image: its page is not open to the visitor. Its price is for the
 * saving alone.
 *
 * @param array $bundle_ids
 * @return array bundle id => list of rows with product_id, quantity, name,
 *               short_description, address_name, image_name, price, enabled
 */
function pg_bundle_contents_of($bundle_ids)
{
    $ids = array();

    foreach ((array) $bundle_ids as $bundle_id) {
        if ((int) $bundle_id > 0) {
            $ids[(int) $bundle_id] = (int) $bundle_id;
        }
    }

    if (!$ids || !pg_bundles_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT
            product_bundle_items.bundle_id,
            product_bundle_items.product_id,
            product_bundle_items.quantity,
            products.name,
            products.short_description,
            products.address_name,
            products.image_name,
            products.price,
            products.enabled
        FROM product_bundle_items
        INNER JOIN products ON products.id = product_bundle_items.product_id
        WHERE product_bundle_items.bundle_id IN (" . implode(',', $ids) . ")
        ORDER BY product_bundle_items.bundle_id, product_bundle_items.sort_order, product_bundle_items.id");

    $contents = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        if ((string) $row['enabled'] !== '1') {
            $row['address_name'] = '';
            $row['image_name'] = '';
        }

        $contents[(int) $row['bundle_id']][] = $row;
    }

    return $contents;
}

/**
 * What a bulk delete says about the ticked products it left alone because
 * they are part of a bundle (pg_catalog_bin_product() and
 * pg_pb_delete_product() refuse a component). Empty when there are none.
 *
 * @param int $count
 * @return string
 */
function pg_bundle_bulk_delete_refusal($count)
{
    $count = (int) $count;

    if ($count <= 0) {
        return '';
    }

    if ($count == 1) {
        return lang(array('string' => '{var:1} product stayed because it is part of a bundle. Take it out of the bundle before deleting it.', 'vars' => array($count)));
    }

    return lang(array('string' => '{var:1} products stayed because they are part of a bundle. Take them out of the bundle before deleting them.', 'vars' => array($count)));
}
