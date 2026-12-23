<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what the stock count screen (erp_stock_count.php) reads and checks
 * around the count itself (includes/erp/stock_counts.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether the stock history knows what a count changed: every total written
 * on a site with stock locations leaves a move, so it does from the day the
 * first location was made. Pure.
 *
 * @param int $applied_at         when the count was applied, 0 when it was not
 * @param int $first_location_at  when the first location was made, 0 without one
 * @return bool
 */
function erp_stock_count_has_moves($applied_at, $first_location_at)
{
    return ((int) $applied_at > 0) && ((int) $first_location_at > 0) && ((int) $first_location_at <= (int) $applied_at);
}

/**
 * What an applied count changed, by the stock history. With stock locations
 * a decrease takes only what the default location holds, so a product can
 * have changed by less than its count's difference.
 *
 * @param array $count  erp_stock_counts row
 * @return array|null  product id => change (a product not in it did not
 *                     change), null when the history does not know
 */
function erp_stock_count_moved($count)
{
    if (!pg_stock_has_locations()
        || !erp_stock_count_has_moves($count['applied_at'] ?? 0, db_value("SELECT MIN(created_at) FROM stock_locations"))) {
        return null;
    }

    $moved = array();

    // Read by the day around the apply, which has an index; ref has none.
    foreach ((array) db_items("SELECT product_id, SUM(delta) AS delta FROM stock_moves
        WHERE created_at BETWEEN '" . ((int) $count['applied_at'] - 86400) . "' AND '" . ((int) $count['applied_at'] + 86400) . "'
          AND reason = 'erp' AND ref = 'erp_count:" . (int) $count['id'] . "'
        GROUP BY product_id") as $row) {
        $moved[(int) $row['product_id']] = (int) $row['delta'];
    }

    return $moved;
}

/**
 * The change an applied line shows, and the note when the stock stayed above
 * what the count asked for. Pure.
 *
 * @param array|null $moved       erp_stock_count_moved()
 * @param int        $product_id
 * @param int        $system      the stock just before the apply
 * @param int        $diff        the change the count asked for
 * @return array [change, note ('' without one)]
 */
function erp_stock_count_line_made($moved, $product_id, $system, $diff)
{
    if ($moved === null) {
        return array((int) $diff, '');
    }

    $made = isset($moved[(int) $product_id]) ? (int) $moved[(int) $product_id] : 0;

    if ($made <= (int) $diff) {
        return array($made, '');
    }

    return array($made, lang(array(
        'string' => 'The stock became {var:1}, not {var:2}: other stock locations still held pieces.',
        'vars' => array(erp_quantity_text((int) $system + $made), erp_quantity_text((int) $system + (int) $diff)),
    )));
}
