<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose is a product's stock count? A product that follows a supplier feed's
 * item (supplier_feed_items.active, not dismissed) has its count written by
 * the feed: the units are what the supplier has, the shop never bought them.
 * The feed writes the default stock location alone, so the units at the other
 * locations are the shop's own goods; with one location or none, the whole
 * count is the supplier's. A location closed to sale is never the default.
 * Everything that reads a count as goods the shop holds (what the stock is
 * worth, the average cost, dead stock, a stock count's difference) asks here.
 * The moment the product follows no item, the count is the shop's again.
 *
 * Loaded by its callers.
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
 * The condition that a product's count is a supplier's; '0 = 1' on a site
 * from before supplier feeds.
 *
 * @param string $product_id  the product's id column in the query
 * @param string $location_id a stock location's column, for units that are the
 *                            supplier's at the default location alone
 * @return string
 */
function pg_stock_supplier_held_where($product_id = 'products.id', $location_id = '')
{
    $there = (($location_id !== '') && pg_stock_has_locations() && (count(pg_stock_locations()) > 1))
        ? ' AND ' . $location_id . ' = ' . pg_stock_default_location() : '';

    return !pg_schema_has('supplier_feed_items') ? '(0 = 1)' : "EXISTS (SELECT 1 FROM supplier_feed_items AS followed
            WHERE followed.product_id = " . $product_id . " AND followed.active = 1 AND followed.dismissed = 0" . $there . ")";
}

/**
 * The units for sale of a product at the locations no feed writes, as SQL;
 * '0' on a site with fewer than two locations.
 *
 * @param string $product_id the product's id column in the query
 * @return string
 */
function pg_stock_elsewhere_sql($product_id)
{
    $locations = pg_stock_has_locations() ? pg_stock_locations() : array();

    if (count($locations) < 2) {
        return '0';
    }

    $left_out = array_merge(array(pg_stock_pick_default($locations)), pg_stock_closed_ids($locations));

    return "COALESCE((SELECT SUM(elsewhere.quantity) FROM product_stock AS elsewhere
            WHERE elsewhere.product_id = " . $product_id . " AND elsewhere.location_id NOT IN (" . implode(',', array_unique($left_out)) . ")), 0)";
}

/**
 * The units for sale that are the shop's own goods, as SQL: a product's
 * total, or what lies elsewhere than the supplier's units.
 *
 * @param string $product_id the product's id column in the query
 * @param string $total      the product's inventory_quantity column
 * @return string
 */
function pg_stock_own_units_sql($product_id = 'products.id', $total = 'products.inventory_quantity')
{
    return '(CASE WHEN ' . pg_stock_supplier_held_where($product_id) . ' THEN ' . pg_stock_elsewhere_sql($product_id) . ' ELSE ' . $total . ' END)';
}

/**
 * The products among these whose count is a supplier's, each with the units
 * for sale that are the shop's own all the same.
 *
 * @param int[] $product_ids
 * @return array product id => units of the shop's own
 */
function pg_stock_supplier_held($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));
    $held = array();

    if (!$ids || !pg_schema_has('supplier_feed_items')) {
        return $held;
    }

    $own = pg_stock_elsewhere_sql('followed.product_id');

    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ((array) db_items("SELECT followed.product_id, " . $own . " AS own_units
            FROM (SELECT DISTINCT product_id FROM supplier_feed_items
                WHERE product_id IN (" . implode(',', $chunk) . ") AND active = 1 AND dismissed = 0) AS followed") as $row) {
            $held[(int) $row['product_id']] = (int) $row['own_units'];
        }
    }

    return $held;
}

/**
 * A product's units for sale that are the shop's own. Pure.
 *
 * @param array $held       pg_stock_supplier_held()
 * @param int   $product_id
 * @param int   $total      products.inventory_quantity
 * @return int
 */
function pg_stock_own_units(array $held, $product_id, $total)
{
    return $held[(int) $product_id] ?? (int) $total;
}

/**
 * Give each row supplier_held (the product follows a feed) and own_quantity
 * (the units for sale that are the shop's own).
 *
 * @param array $rows rows with product_id and inventory_quantity
 * @return array
 */
function pg_stock_supplier_attach(array $rows)
{
    $held = pg_stock_supplier_held(array_column($rows, 'product_id'));

    foreach ($rows as $index => $row) {
        $rows[$index]['supplier_held'] = isset($held[(int) $row['product_id']]);
        $rows[$index]['own_quantity'] = pg_stock_own_units($held, $row['product_id'], $row['inventory_quantity']);
    }

    return $rows;
}
