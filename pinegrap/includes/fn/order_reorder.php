<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reorder of the order history (order_history_reorder.php): the lines of a
 * placed order as they are added to a new cart. They go in through
 * add_order_item(), so a line is priced, sent to a recipient and refused by
 * the rules of any other add to cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The lines of a placed order to order again: the shopper's own ones (an
// offer puts its gifts into the new cart itself) of products that are still
// sold. Each keeps the calendar event date it reserved a place on; without
// it the shopper would pay for the ticket and hold no place. Lines without a
// recipient come first, then recipient by recipient.
function pg_order_reorder_lines($order_id)
{
    return (array) db_items(
        "SELECT
            products.id AS product_id,
            products.selection_type,
            order_items.quantity,
            order_items.price AS old_price,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            IFNULL(ship_tos.ship_to_name, '') AS ship_to_name
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (products.enabled = '1')
            AND (order_items.added_by_offer = '0')
        ORDER BY order_items.ship_to_id, order_items.id");
}
