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
 * them with each paid order; those run out on their own. A skipped delivery
 * ends the access with the paid period, the day left out
 * (subscription_folder_access_skip.php).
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
            oi.product_id AS first_product_id, oi.recurring_number_of_payments, oi.recurring_start_date,
            (SELECT COUNT(*) FROM subscription_events AS e WHERE (e.subscription_id = s.id) AND (e.kind = 'renewed')) AS renewed_count,
            " . pg_subscription_skip_last_sql() . "
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE " . $where;
}

/**
 * The order lines whose access ended with their subscription
 * (pg_subscription_folder_access_line_ends()), one whose day left out by a skip
 * has gone by included: its next payment opens the folder again, no line of an
 * earlier order does.
 *
 * @param array $lines    rows: order_item_id, private_days, order_id
 * @param int   $order_id the order of lines that do not name theirs
 * @return array order item id => true
 */
function pg_subscription_folder_access_ended_lines(array $lines, $order_id = 0)
{
    $today = date('Y-m-d');

    return array_fill_keys(array_keys(array_filter(pg_subscription_folder_access_line_ends($lines, $order_id), function ($end) use ($today) {
        return $end < $today;
    })), true);
}

/**
 * The order lines without days whose access has an end, of the first order or
 * of a renewal: '' for one whose subscription is over
 * (pg_subscription_folder_access_over()) or was charged with another product
 * since (pg_subscription_folder_access_left()), the day left out while a
 * skip stands.
 *
 * @param array $lines    rows: order_item_id, private_days, order_id
 * @param int   $order_id the order of lines that do not name theirs
 * @return array order item id => '' or the last day, Y-m-d
 */
function pg_subscription_folder_access_line_ends(array $lines, $order_id = 0)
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

    // By the line's order, which has an index: by the line alone every
    // subscription of the shop is read.
    $rows = (array) db_items(pg_subscription_folder_access_sql("((s.order_id IN (" . implode(', ', array_keys($orders)) . ")) AND (s.order_item_id IN (" . implode(', ', $items) . ")))"
        . ($renewals ? " OR (s.id IN (" . implode(', ', array_keys($renewals)) . "))" : '')));
    $ended = array();

    if ($rows === array()) {
        return $ended;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_change.php');
    $charged = pg_subscription_folder_access_charged(array_column($rows, 'id'));

    foreach ($rows as $row) {
        $over = pg_subscription_folder_access_over($row);
        $left = pg_subscription_folder_access_left($row, $charged[(int) $row['id']] ?? array());
        $skipped = pg_subscription_skip_left_out($row);
        $own = array((int) $row['order_id'] => array((int) $row['order_item_id']));

        foreach ($renewals[(int) $row['id']] ?? array() as $renewal_id) {
            $own[$renewal_id] = $orders[$renewal_id];
        }

        foreach ($own as $own_id => $own_items) {
            if ($over || isset($left[$own_id])) {
                $ended = array_fill_keys($own_items, '') + $ended;
            } elseif ($skipped !== '') {
                $ended += array_fill_keys($own_items, $skipped);
            }
        }
    }

    return $ended;
}

/**
 * The lines without those whose subscription is over or left their product.
 * One whose subscription skips a delivery carries the last day it gives, also
 * a past one, as until (pg_order_folder_access_bought_until()).
 *
 * @param array $lines    rows: order_item_id, private_days, order_id
 * @param int   $order_id the order of lines that do not name theirs
 * @return array
 */
function pg_subscription_folder_access_running_lines(array $lines, $order_id = 0)
{
    $ends = pg_subscription_folder_access_line_ends($lines, $order_id);
    $running = array();

    foreach ($lines as $line) {
        $end = $ends[(int) $line['order_item_id']] ?? null;

        if ($end !== '') {
            $running[] = ($end === null) ? $line : array('until' => $end) + $line;
        }
    }

    return $running;
}

/**
 * Closes the folders a subscription that just ended gave its buyer, called
 * once by the write that ended it (pg_subscription_folder_access_close()). A
 * skip that closed them already is not closed again: what the shop opened by
 * hand since stays.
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

    $skipped = pg_subscription_skip_left_out($row);

    if (($skipped !== '') && ($skipped < date('Y-m-d'))) {
        return 0;
    }

    return count(pg_subscription_folder_access_close($row, array_merge(array((int) $row['order_id']),
        array_map('intval', array_column((array) db_items("SELECT order_id FROM subscription_events WHERE (subscription_id = '" . (int) $id . "') AND (kind = 'renewed')"), 'order_id')))));
}

/**
 * The folders a subscription's line gave with these orders, each once. What a
 * cancelled or refunded order no longer gave, and the store's private folder
 * every order opens, are left out.
 *
 * @param array $row       order_id and order_item_id, the first order's line
 * @param int[] $order_ids the first order or renewal orders
 * @return array[] user_id, folder and order (id, user_id, order_number)
 */
function pg_subscription_folder_access_gave($row, array $order_ids)
{
    $gave = array();

    foreach ((array) db_items("SELECT id, user_id, order_number FROM orders
        WHERE (status NOT IN ('incomplete', 'cancelled')) AND (id IN (" . implode(', ', $order_ids) . "))
        ORDER BY id ASC") as $order) {
        $user_id = pg_order_rights_user_id($order);

        foreach (pg_order_folder_access_lines($order['id']) as $line) {
            $folder = (int) $line['private_folder'];
            $account = (int) ($line['given_user_id'] ?? $user_id);

            // Beside the subscription's line the first order may hold others.
            if (($account > 0) && ((int) $line['quantity'] > 0) && ((int) $line['private_days'] <= 0) && ($folder > 0) && ($folder !== (int) ECOMMERCE_PRIVATE_FOLDER_ID)
                && (((int) $order['id'] !== (int) $row['order_id']) || ((int) $line['order_item_id'] === (int) $row['order_item_id']))) {
                $gave += array($account . '-' . $folder => array('user_id' => $account, 'folder' => $folder, 'order' => $order));
            }
        }
    }

    return array_values($gave);
}

/**
 * Closes the folders a subscription's line gave with these orders. The lines
 * count for nothing any more when it is called
 * (pg_subscription_folder_access_ended_lines()).
 *
 * @param array $row       order_id and order_item_id, the first order's line
 * @param int[] $order_ids the first order or renewal orders
 * @return int[] the folders closed or shortened
 */
function pg_subscription_folder_access_close($row, array $order_ids)
{
    $closed = array();

    foreach (pg_subscription_folder_access_gave($row, $order_ids) as $given) {
        if (pg_order_folder_access_profile_ended($given['user_id'], $given['folder'], $given['order']['id'])) {
            $closed[] = $given['folder'];
            log_activity(pg_log_lang(array(
                'string' => 'Private folder access granted by order #{var:1} taken back.',
                'vars'   => array(pg_order_log_number($given['order'])))));
        }
    }

    return $closed;
}
