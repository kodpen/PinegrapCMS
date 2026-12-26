<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a sale changes on the pages everybody sees, beside a product that
 * sells out (pg_order_complete_line_stock()): an event's date that is full, a
 * ticket kind sold to its most per date, a pre-order that reached its limit
 * and an offer that ended with its last use. Each marks the page cache where
 * it turns, not on every sale, for a customer's request, a guest's and a
 * payment service's message alike.
 *
 * Loaded on demand (order_completion.php, reservation_spots.php).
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
 * Whether a count went past one of the sizes a page asks it for: what was
 * enough for a piece is not any more, or is again. Pure.
 *
 * @param int   $before
 * @param int   $after
 * @param int[] $sizes the units one piece takes, 1 always among them
 * @return bool
 */
function pg_page_cache_count_turns($before, $after, array $sizes = array())
{
    foreach (array_merge(array(1), array_map('intval', $sizes)) as $size) {
        if (($size > 0) && (((int) $before >= $size) !== ((int) $after >= $size))) {
            return true;
        }
    }

    return false;
}

/**
 * Marks the page cache when a date's places, just written, turned it full or
 * opened it for one of the event's ticket kinds.
 *
 * @param int $event_id
 * @param int $date   the recurrence number the places are counted on
 * @param int $before the places before the write
 * @return bool whether it was marked
 */
function pg_page_cache_places_written($event_id, $date, $before)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $after = (int) db_value("SELECT MIN(number_of_remaining_spots) FROM remaining_reservation_spots
        WHERE (calendar_event_id = '" . (int) $event_id . "') AND (recurrence_number = '" . (int) $date . "')");

    if (!pg_page_cache_count_turns($before, $after, array_column(pg_event_ticket_kinds($event_id, 0), 'places'))) {
        return false;
    }

    pg_page_cache_mark_dirty();

    return true;
}

/**
 * Whether an order's lines sold a ticket kind to its most per date.
 *
 * @param int   $order_id
 * @param array $lines calendar_event_id, recurrence_number, product_id,
 *                     quantity
 * @return bool
 */
function pg_page_cache_sale_fills_kind($order_id, array $lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $pieces = array();

    foreach ($lines as $line) {
        $event_id = (int) ($line['calendar_event_id'] ?? 0);

        if ($event_id > 0) {
            $key = $event_id . ':' . (int) ($line['recurrence_number'] ?? 0) . ':' . (int) $line['product_id'];
            $pieces[$key] = ($pieces[$key] ?? 0) + (int) $line['quantity'];
        }
    }

    foreach ($pieces as $key => $sold) {
        list($event_id, $date, $product_id) = array_map('intval', explode(':', $key));
        $kind = pg_event_ticket_kind(pg_event_ticket_kinds($event_id, 0), $product_id);

        // The order is left out and its pieces taken off here: the question
        // is answered from the orders, not from what this request read before.
        $left = $kind ? pg_event_kind_left($kind, $event_id, $date, $order_id) : null;

        if (($left !== null) && ($left <= $sold)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether an order's products reached the limit of a running pre-order, or
 * left fewer than a set that holds the product takes.
 *
 * @param int   $order_id
 * @param array $lines product_id
 * @return bool
 */
function pg_page_cache_sale_fills_preorder($order_id, array $lines)
{
    $draws = pg_preorder_draws(array_column($lines, 'product_id'));

    foreach (pg_preorder_draws_left($draws, $order_id) as $product_id => $left) {
        $piece = pg_bundles_ready() ? (int) db_value("SELECT MAX(quantity) FROM product_bundle_items WHERE product_id = '" . (int) $product_id . "'") : 0;

        if ($left < max(1, $piece)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether an order used an offer for the last time its limit for the whole
 * shop allows: the price it gave ends with this order.
 *
 * @param int $order_id
 * @return bool
 */
function pg_page_cache_sale_ends_offer($order_id)
{
    foreach (pg_order_used_offers($order_id) as $offer) {
        if (empty($offer['usage_limit'])) {
            continue;
        }

        foreach (pg_offer_conditions($offer['id']) as $condition) {
            // Counted anew: pg_offer_usage_counts() keeps what it read
            // before the payment.
            if (($condition['type'] == 'usage limit') && ((int) $condition['int_value'] > 0)
                && ((int) db_value("SELECT COUNT(DISTINCT orders.id) FROM orders WHERE " . pg_offer_used_orders_sql($offer['id'])) >= (int) $condition['int_value'])) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Marks the page cache for what a completed order changed on a public page
 * beside its products' stock and its dates' places, which mark it as they
 * are written. Called once every line is done.
 *
 * @param int   $order_id
 * @param array $lines the order's lines
 * @return bool whether it was marked
 */
function pg_page_cache_order_sold($order_id, array $lines)
{
    if (!pg_page_cache_sale_fills_kind($order_id, $lines)
        && !pg_page_cache_sale_fills_preorder($order_id, $lines)
        && !pg_page_cache_sale_ends_offer($order_id)) {
        return false;
    }

    pg_page_cache_mark_dirty();

    return true;
}
