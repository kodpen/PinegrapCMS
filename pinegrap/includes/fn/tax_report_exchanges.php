<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Tax Report's exchanges: goods a buyer exchanged for others are a return
 * of their own order, though no money went back and no refund row says so.
 * What such a return paid of its exchange order counts there like a refund of
 * the return, on the day the exchange order was made. Loaded by
 * tax_report.php alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

/**
 * Leaves a cancelled exchange order out of the cancelled orders the report
 * keeps: it counts nothing, for its return is free again and what that gives
 * back counts on the first order. Pure but for the schema.
 *
 * @return string ' AND (…)' over the orders table, '' on a site without exchanges
 */
function pg_tax_report_exchange_kept_sql()
{
    return pg_order_return_paid_ready() ? " AND orders.follows_kind <> 'exchange'" : '';
}

/**
 * The orders some of whose goods were exchanged in a period. One whose
 * exchange order was cancelled after a part of the return's worth was given
 * back by hand is named in every period: its rows say on which day it counts.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return int[]
 */
function pg_tax_report_exchanged_ids($from, $to)
{
    if (!pg_order_return_paid_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT follower.follows_order_id FROM orders follower
        WHERE follower.follows_order_id > 0 AND follower.follows_kind = 'exchange' AND " . pg_order_return_paid_now_sql('follower') . " > 0
            AND (follower.status = 'cancelled' OR (follower.order_date >= '" . (int) strtotime($from . ' 00:00:00') . "'
                AND follower.order_date <= '" . (int) strtotime($to . ' 23:59:59') . "'))"));
}

/**
 * Adds to the refunds of some orders what their returns paid of exchange
 * orders. The rows carry the return's group and lines, so the money given
 * back later for the rest of the same return takes the rest of its tax alone.
 *
 * @param array $refunds pg_tax_report_refunds()'s, its rows oldest first
 * @return array the same, still oldest first
 */
function pg_tax_report_exchanges_add(array $refunds)
{
    if (!$refunds || !pg_order_return_paid_ready() || !pg_schema_has('order_returns', 'exchange_order_id')) {
        return $refunds;
    }

    $rows = (array) db_items("SELECT follower.follows_order_id, follower.status, follower.order_date, follower.cancelled_at,
            " . pg_order_return_paid_now_sql('follower') . " AS paid, order_returns.id AS return_id,
            (SELECT MAX(order_refunds.created_at) FROM order_refunds WHERE order_refunds.order_id = follower.id AND order_refunds.amount_cents > 0) AS given_at
        FROM orders follower
        LEFT JOIN order_returns ON order_returns.order_id = follower.follows_order_id AND order_returns.exchange_order_id = follower.id
        WHERE follower.follows_order_id IN (" . implode(',', array_map('intval', array_keys($refunds))) . ") AND follower.follows_kind = 'exchange'
        ORDER BY follower.id");
    $lines = array();
    $returns = array_filter(array_map('intval', array_column($rows, 'return_id')));

    foreach ($returns ? (array) db_items("SELECT return_id, order_item_id, quantity FROM order_return_items WHERE return_id IN (" . implode(',', $returns) . ")") : array() as $line) {
        $lines[(int) $line['return_id']][(int) $line['order_item_id']] = (int) $line['quantity'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $parts = pg_return_later_amounts($returns);
    $added = array();

    foreach ($rows as $row) {
        if ((int) $row['paid'] <= 0) {
            continue;
        }

        $day = date('Y-m-d H:i:s', (int) $row['order_date']);

        // What a cancelled one still holds is money given back by hand.
        if ((string) $row['status'] === 'cancelled') {
            $day = (string) $row['given_at'] ?: date('Y-m-d H:i:s', (int) $row['cancelled_at'] ?: (int) $row['order_date']);
        }

        $return_id = (int) $row['return_id'];
        $added[(int) $row['follows_order_id']][] = array('amount' => (int) $row['paid'], 'created_at' => $day, 'lines' => $lines[$return_id] ?? array(),
            'parts' => $parts[$return_id] ?? array())
            + (($return_id > 0) ? array('group' => 'return ' . $return_id) : array());
    }

    foreach ($added as $id => $exchanged) {
        $all = array_merge($exchanged, $refunds[$id]['rows']);
        $places = array_keys($all);
        array_multisort(array_column($all, 'created_at'), $places, $all);
        $refunds[$id]['rows'] = $all;
    }

    return $refunds;
}
