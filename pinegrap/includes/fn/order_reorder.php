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
// offer puts its gifts into the new cart itself). Each keeps the calendar
// event date it reserved a place on; without it the shopper would pay for the
// ticket and hold no place. product_id is null for a product that is gone.
// Lines without a recipient come first, then recipient by recipient.
// same_name counts the order's products that share the line's name, as the
// variants of a set can.
function pg_order_reorder_lines($order_id)
{
    return (array) db_items(
        "SELECT
            products.id AS product_id,
            products.enabled,
            products.selection_type,
            products.short_description,
            products.inventory,
            " . pg_stock_web_sql('products') . " AS inventory_quantity,
            products.backorder,
            order_items.product_name,
            order_items.quantity,
            order_items.price AS old_price,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            order_items.id AS order_item_id,
            (SELECT COUNT(DISTINCT same.id)
                FROM order_items AS same_line
                INNER JOIN products AS same ON same.id = same_line.product_id
                WHERE same_line.order_id = order_items.order_id
                    AND same.short_description = products.short_description) AS same_name,
            IFNULL(ship_tos.ship_to_name, '') AS ship_to_name
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.added_by_offer = '0')
        ORDER BY order_items.ship_to_id, order_items.id");
}

// Whether a line's product can be ordered now: it is still there, switched
// on and not sold out. Pure.
function pg_order_reorder_line_sold($line)
{
    if (((int) ($line['product_id'] ?? 0) <= 0) || ((int) ($line['enabled'] ?? 0) !== 1)) {
        return false;
    }

    return ((int) ($line['inventory'] ?? 0) !== 1)
        || ((int) ($line['backorder'] ?? 0) === 1)
        || ((int) ($line['inventory_quantity'] ?? 0) > 0);
}

// Seconds after a reorder in which the same order's Reorder is the same press.
define('PG_ORDER_REORDER_REPEAT_SECONDS', 10);

// Whether a Reorder repeats the one that made the session's cart: the same
// order a moment ago ($last holds from, cart and at), with that cart still
// the active one. Pure.
function pg_order_reorder_repeated($last, $order_id, $cart_id, $now)
{
    return is_array($last)
        && ((int) $order_id > 0)
        && ((int) $cart_id > 0)
        && ((int) ($last['from'] ?? 0) === (int) $order_id)
        && ((int) ($last['cart'] ?? 0) === (int) $cart_id)
        && ((int) $now - (int) ($last['at'] ?? 0) <= PG_ORDER_REORDER_REPEAT_SECONDS);
}

// What the shopper reads about the lines that did not come back, '' for
// none: each product once, by its description, else its name. Plain text. Pure.
function pg_order_reorder_left_message($lines)
{
    $names = array();

    foreach ($lines as $line) {
        $name = trim((string) ($line['short_description'] ?? ''));

        if ($name === '') {
            $name = trim((string) ($line['product_name'] ?? ''));
        }

        // Of several products of one name, the code says which one.
        $code = trim((string) ($line['product_name'] ?? ''));

        if (((int) ($line['same_name'] ?? 0) > 1) && ($code !== '') && ($code !== $name)) {
            $name .= ' (' . $code . ')';
        }

        $names[($name === '') ? lang('an item') : $name] = true;
    }

    if (!$names) {
        return '';
    }

    return lang(array('string' => 'These products cannot be ordered now and were left out: {var:1}.', 'vars' => implode(', ', array_keys($names))));
}

// The cart rules a new cart is held to (quantity limits, stock, the places
// of an event) on the order in the session, and what they said. Run before
// the shopper is sent on, so an order none of whose lines can be bought is
// found out while the cart they had is still there to go back to.
function pg_order_reorder_check()
{
    $form = new liveform('order_history_reorder');
    check_quantity($form);
    check_inventory($form);
    check_reservations($form);
    $notices = $form->get_notices();
    $form->remove_form();

    return $notices;
}
