<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which orders a running subscription still reads: each renewal copies the
 * buyer, the bill and the recipient of its first order
 * (pg_subscription_renewal_first_order()), so whoever replaces an order's
 * personal fields asks here first.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * How many subscriptions that may be charged again began with one of these
 * orders. A paused one counts: a resume charges it again. So does a PayPal
 * recurring profile that runs: PayPal goes on charging the buyer, and the
 * membership or access it gave is ended through the order's account.
 *
 * @param int[] $order_ids
 * @return int
 */
function pg_subscription_first_orders_running(array $order_ids)
{
    $order_ids = array_filter(array_map('intval', $order_ids));

    if (!$order_ids) {
        return 0;
    }

    $running = pg_schema_has('order_items', 'recurring_profile_enabled')
        ? (int) db_value("SELECT COUNT(*) FROM order_items
            WHERE (order_id IN (" . implode(', ', $order_ids) . ")) AND (recurring_profile_id <> '') AND (recurring_profile_enabled = '1')")
        : 0;

    if (!pg_schema_has('subscriptions', 'order_id')) {
        return $running;
    }

    return $running + (int) db_value("SELECT COUNT(*) FROM subscriptions
        WHERE (order_id IN (" . implode(', ', $order_ids) . ")) AND (status IN ('active', 'past_due', 'paused'))");
}

/**
 * Which of these orders' recipients the next order of a running subscription
 * goes to: the first order's, while no entry of the customer's address book
 * is chosen for it (pg_subscription_address()).
 *
 * @param int[] $order_ids
 * @return int[] ship_tos ids
 */
function pg_subscription_first_recipients_running(array $order_ids)
{
    $order_ids = array_filter(array_map('intval', $order_ids));

    if (!$order_ids || !pg_schema_has('subscriptions', 'order_item_id')) {
        return array();
    }

    $chosen = pg_schema_has('subscriptions', 'address_book_id')
        ? " AND NOT EXISTS (SELECT 1 FROM address_book AS ab WHERE (ab.id = s.address_book_id) AND (ab.user = s.user_id) AND (s.user_id > 0))" : '';

    return array_map('intval', db_values("SELECT oi.ship_to_id
        FROM subscriptions AS s
        INNER JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE (s.order_id IN (" . implode(', ', $order_ids) . ")) AND (oi.ship_to_id > 0)
            AND (s.status IN ('active', 'past_due', 'paused'))" . $chosen));
}
