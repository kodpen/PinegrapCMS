<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose is a product's stock count? A product that follows a supplier feed's
 * item (supplier_feed_items.active, not dismissed) has its count written by
 * the feed: the units are what the supplier has, the shop never bought them.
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
 * @param string $product_id the product's id column in the query
 * @return string
 */
function pg_stock_supplier_held_where($product_id = 'products.id')
{
    return !pg_schema_has('supplier_feed_items') ? '(0 = 1)' : "EXISTS (SELECT 1 FROM supplier_feed_items AS followed
            WHERE followed.product_id = " . $product_id . " AND followed.active = 1 AND followed.dismissed = 0)";
}

/**
 * The products among these whose count is a supplier's.
 *
 * @param int[] $product_ids
 * @return array product id => true
 */
function pg_stock_supplier_held($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));
    $held = array();

    if (!pg_schema_has('supplier_feed_items')) {
        return $held;
    }

    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ((array) db_values("SELECT DISTINCT product_id FROM supplier_feed_items
            WHERE product_id IN (" . implode(',', $chunk) . ") AND active = 1 AND dismissed = 0") as $id) {
            $held[(int) $id] = true;
        }
    }

    return $held;
}
