<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the classic order pages say of a placed order when it is opened later:
 * the receipt page (get_order_receipt.php), its plain text
 * (get_order_receipt_in_plain_text.php) and My Account's order page
 * (get_view_order_screen_content.php). They load this file themselves.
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
 * The price struck through beside a line an offer lowered. An order stores
 * the price the line was sold at and not the one before the offer, so for a
 * placed order it is the product's price recorded at the time; products.price
 * is what the product costs today. A cart is priced today and keeps it. Pure.
 *
 * @param string           $status        orders.status
 * @param int|float|string $product_minor products.price
 * @param int|float|string $line_minor    order_items.price
 * @param mixed            $recorded      the history row in force when the order was placed (price, currency)
 * @param string           $base          the base currency code
 * @return int|null null when there is none to print
 */
function pg_order_line_original_from($status, $product_minor, $line_minor, $recorded, $base)
{
    if ((string) $status === 'incomplete') {
        return (int) round((float) $product_minor);
    }

    if (!is_array($recorded) || !isset($recorded['price']) || pg_price_history_row_other_currency($recorded, $base)) {
        return null;
    }

    $original = (int) $recorded['price'];

    return ($original > (int) round((float) $line_minor)) ? $original : null;
}

/**
 * The shop's own price of a product at a time, from the price history. The
 * rows an offer wrote hold the lowered price and are left out. Pure.
 *
 * @param int $product_id
 * @param int $time       unix time
 * @return string SQL
 */
function pg_order_line_original_sql($product_id, $time)
{
    return "SELECT price, currency
        FROM product_price_history
        WHERE
            (product_id = '" . (int) $product_id . "')
            AND (channel = 'web')
            AND (source != 'offer')
            AND (changed_at <= '" . (int) $time . "')
        ORDER BY changed_at DESC, id DESC
        LIMIT 1";
}

/**
 * pg_order_line_original_from() for a line of an order.
 *
 * @param string           $status        orders.status
 * @param int              $order_date    orders.order_date
 * @param int              $product_id
 * @param int|float|string $product_minor products.price
 * @param int|float|string $line_minor    order_items.price
 * @param bool             $discounted    an offer lowered the line
 * @return int|null null when nothing is struck through
 */
function pg_order_line_original($status, $order_date, $product_id, $product_minor, $line_minor, $discounted)
{
    if (!$discounted) {
        return null;
    }

    $recorded = array();

    if (((string) $status !== 'incomplete') && pg_price_history_ready()) {
        $recorded = db_item(pg_order_line_original_sql($product_id, $order_date));
    }

    return pg_order_line_original_from($status, $product_minor, $line_minor, $recorded, pg_price_history_currency());
}
