<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The private folder access of a subscription the store charges itself: a
 * product without an Access duration gives its folder for as long as the
 * subscription runs. When the subscription ends the access is closed as an
 * ended recurring profile closes it (pg_order_folder_access_profile_ended()),
 * unless something else the buyer bought still gives the folder. A
 * subscription that ended because every payment on the receipt was made
 * closes nothing: the buyer paid for all of it. A product with days gave
 * them with each paid order; those run out on their own.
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
 * Whether a subscription ended before all its payments were made, so that the
 * access it gave ended with it. Paused, past due and cancelled ones, whose
 * paid period still runs, have not ended. Pure.
 *
 * @param array $row status, created_at, recurring_number_of_payments and
 *                   recurring_start_date (the first order's line),
 *                   renewed_count (its paid renewals)
 * @return bool
 */
function pg_subscription_folder_access_over($row)
{
    return ((string) ($row['status'] ?? '') === 'ended')
        && (pg_subscription_renewal_payments_left($row, $row, (int) ($row['renewed_count'] ?? 0)) !== 0);
}

/**
 * The query of subscriptions as pg_subscription_folder_access_over() reads
 * them, with their first order.
 *
 * @param string $where a condition on s
 * @return string
 */
function pg_subscription_folder_access_sql($where)
{
    return "SELECT s.id, s.order_id, s.order_item_id, s.status, s.created_at,
            oi.recurring_number_of_payments, oi.recurring_start_date,
            (SELECT COUNT(*) FROM subscription_events AS e WHERE (e.subscription_id = s.id) AND (e.kind = 'renewed')) AS renewed_count
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE " . $where;
}

/**
 * The order lines whose access ended with their subscription: lines without
 * days, of the first order or of a renewal, whose subscription is over
 * (pg_subscription_folder_access_over()).
 *
 * @param array $lines    rows: order_item_id, private_days, order_id
 * @param int   $order_id the order of lines that do not name theirs
 * @return array order item id => true
 */
function pg_subscription_folder_access_ended_lines(array $lines, $order_id = 0)
{
    $items = array();
    $orders = array();

    foreach ($lines as $line) {
        if ((int) $line['private_days'] <= 0) {
            $items[] = (int) $line['order_item_id'];
            $orders[(int) ($line['order_id'] ?? $order_id)][] = (int) $line['order_item_id'];
        }
    }

    if (($items === array()) || !pg_subscriptions_ready()) {
        return array();
    }

    // A renewal order holds the subscription's line alone.
    $renewals = array();

    foreach ((array) db_items("SELECT subscription_id, order_id FROM subscription_events
        WHERE (kind = 'renewed') AND (order_id IN (" . implode(', ', array_keys($orders)) . "))") as $event) {
        $renewals[(int) $event['subscription_id']][] = (int) $event['order_id'];
    }

    $rows = (array) db_items(pg_subscription_folder_access_sql("(s.status = 'ended') AND ((s.order_item_id IN (" . implode(', ', $items) . "))"
        . ($renewals ? " OR (s.id IN (" . implode(', ', array_keys($renewals)) . "))" : '') . ')'));
    $ended = array();

    foreach ($rows as $row) {
        if (!pg_subscription_folder_access_over($row)) {
            continue;
        }

        $ended[(int) $row['order_item_id']] = true;

        foreach ($renewals[(int) $row['id']] ?? array() as $renewal_id) {
            $ended += array_fill_keys($orders[$renewal_id], true);
        }
    }

    return $ended;
}

/**
 * The lines without those whose access ended with their subscription.
 *
 * @param array $lines    rows: order_item_id, private_days, order_id
 * @param int   $order_id the order of lines that do not name theirs
 * @return array
 */
function pg_subscription_folder_access_running_lines(array $lines, $order_id = 0)
{
    $ended = pg_subscription_folder_access_ended_lines($lines, $order_id);

    return array_values(array_filter($lines, function ($line) use ($ended) {
        return !isset($ended[(int) $line['order_item_id']]);
    }));
}

/**
 * Closes the folders a subscription that just ended gave its buyer, called
 * once by the write that ended it. What a cancelled or refunded order no
 * longer gave, and the store's private folder every order opens, are left.
 *
 * @param int $id the subscription, written as ended already
 * @return int the folders closed or shortened
 */
function pg_subscription_folder_access_end($id)
{
    $row = db_item(pg_subscription_folder_access_sql("s.id = '" . (int) $id . "'"));

    if (!is_array($row) || !pg_subscription_folder_access_over($row)) {
        return 0;
    }

    $orders = db_items("SELECT id, user_id, order_number FROM orders
        WHERE (status NOT IN ('incomplete', 'cancelled'))
            AND ((id = '" . (int) $row['order_id'] . "')
                OR (id IN (SELECT order_id FROM subscription_events WHERE (subscription_id = '" . (int) $id . "') AND (kind = 'renewed'))))
        ORDER BY id ASC");
    $done = array();
    $changed = 0;

    foreach (is_array($orders) ? $orders : array() as $order) {
        $user_id = pg_order_rights_user_id($order);

        if ($user_id <= 0) {
            continue;
        }

        foreach (pg_order_folder_access_lines($order['id']) as $line) {
            $folder = (int) $line['private_folder'];

            // Beside the subscription's line the first order may hold others.
            if (((int) $line['quantity'] <= 0) || ((int) $line['private_days'] > 0) || ($folder <= 0) || ($folder === (int) ECOMMERCE_PRIVATE_FOLDER_ID)
                || isset($done[$user_id][$folder])
                || (((int) $order['id'] === (int) $row['order_id']) && ((int) $line['order_item_id'] !== (int) $row['order_item_id']))) {
                continue;
            }

            $done[$user_id][$folder] = true;

            if (pg_order_folder_access_profile_ended($user_id, $folder, $order['id'])) {
                $changed++;
                log_activity(pg_log_lang(array(
                    'string' => 'Private folder access granted by order #{var:1} taken back.',
                    'vars'   => array(pg_order_log_number($order)))));
            }
        }
    }

    return $changed;
}
