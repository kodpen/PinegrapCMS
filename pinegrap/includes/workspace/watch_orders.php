<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the orders that wait, as read_watch's kind orders_waiting tells
 * them (watch_reads.php): unpaid, and past their ship-by day. Who is unpaid is
 * the orders list's quick filter "Awaiting payment", the ship-by day is the
 * pick waves'. A row holds the order's number, day, amount and ship-by day; no
 * name, address or line.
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
 * The orders past their ship-by day among the addresses that wait to be sent,
 * the oldest day first; an order with two late addresses once, by the older.
 * Pure.
 *
 * @param array $addresses pg_pick_waiting_addresses()
 * @param int   $today     pg_pick_today()
 * @return int[] order id => the day's start, unix time
 */
function ws_watch_orders_late_of($addresses, $today)
{
    $late = array();

    foreach ($addresses as $row) {
        $id = (int) $row['order_id'];
        $day = (int) $row['ship_by'];

        if (empty($row['shipped']) && (pg_pick_ship_by_tone($day, $today) === 'late')) {
            $late[$id] = isset($late[$id]) ? min($late[$id], $day) : $day;
        }
    }

    uksort($late, function ($a, $b) use ($late) {
        return array($late[$a], $a) <=> array($late[$b], $b);
    });

    return $late;
}

/**
 * An order as the list tells it. Pure but for the currencies.
 *
 * @param array $order   id, order_number, order_date, total, charged_currency
 * @param int   $ship_by the day's start, 0 for none
 * @return array
 */
function ws_watch_order_row($order, $ship_by = 0)
{
    return array(
        'id'           => (int) $order['id'],
        'order_number' => (string) $order['order_number'],
        'placed'       => ws_watch_time($order['order_date']),
        'amount'       => pg_order_money($order, (int) $order['total']),
    ) + (($ship_by > 0) ? array('ship_by' => date('Y-m-d', $ship_by)) : array());
}

/**
 * The answer, from what was read. Pure but for the currencies.
 *
 * @param array $counts unpaid, day_old, on_delivery
 * @param array $unpaid orders rows, the oldest first
 * @param int[] $late   ws_watch_orders_late_of()
 * @param array $rows   orders rows of the first of $late, by id
 * @return array
 */
function ws_watch_orders_told($counts, $unpaid, $late, $rows)
{
    $told = array();

    foreach ($late as $id => $day) {
        if (isset($rows[$id])) {
            $told[] = ws_watch_order_row($rows[$id], $day);
        }
    }

    $unpaid = array_map('ws_watch_order_row', array_slice($unpaid, 0, WS_WATCH_ROWS));

    return array(
        'state'  => (((int) $counts['unpaid'] + count($late)) > 0) ? 'some' : 'none',
        'unpaid' => array(
            'count'                         => (int) $counts['unpaid'],
            'placed_more_than_a_day_ago'    => (int) $counts['day_old'],
            'paid_at_the_door_or_on_account' => (int) $counts['on_delivery'],
            'orders'                        => $unpaid,
            'not_listed'                    => max(0, (int) $counts['unpaid'] - count($unpaid)),
        ),
        'past_ship_by' => array(
            'count'      => count($late),
            'orders'     => $told,
            'not_listed' => count($late) - count($told),
        ),
        'note'   => 'The oldest first. unpaid leaves out the orders paid at the door or on the customer\'s account, which are counted apart. past_ship_by is orders whose payment holds nothing back, with something still to send and a ship_by before today. To name one order in a report, open it first (read_record, type order, its id); a count needs no opening.',
    );
}

/**
 * The orders that wait now.
 *
 * @param int $now
 * @return array
 */
function ws_watch_orders($now)
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        return array('state' => WS_WATCH_NOT_COUNTED, 'note' => 'This site has no store.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');

    $on_account = pg_schema_has('orders', 'erp_on_account');
    $door = '(' . pg_order_is_cod_sql(pg_cod_event_on(), $on_account) . ' OR ' . pg_order_on_account_sql($on_account) . ')';
    $waits = pg_order_list_quick_sql('awaiting_payment', date('Y-m-d', $now), pg_schema_has('orders', 'paid_at'), pg_shipment_rows_ready());
    $columns = 'orders.id, orders.order_number, orders.order_date, orders.total' . (pg_schema_has('orders', 'charged_currency') ? ', orders.charged_currency' : '');

    $counted = db_q("SELECT COALESCE(SUM(NOT " . $door . "), 0) AS unpaid, COALESCE(SUM(" . $door . "), 0) AS on_delivery,
        COALESCE(SUM(NOT " . $door . " AND orders.order_date < ?), 0) AS day_old FROM orders WHERE " . $waits, array($now - 86400));
    $listed = db_q("SELECT " . $columns . " FROM orders WHERE " . $waits . " AND NOT " . $door . " ORDER BY orders.order_date, orders.id LIMIT " . WS_WATCH_ROWS);

    if (!$counted || !$listed) {
        return array('error' => 'The orders could not be read now. Say so; do not take it for none.');
    }

    $late = ws_watch_orders_late_of(pg_pick_waiting_addresses(), pg_pick_today());
    $first = array_slice(array_keys($late), 0, WS_WATCH_ROWS);
    $rows = $first ? (array) db_items("SELECT " . $columns . " FROM orders WHERE orders.id IN (" . implode(',', $first) . ")") : array();

    return ws_watch_orders_told(mysqli_fetch_assoc($counted), mysqli_fetch_items($listed), $late, array_column($rows, null, 'id'));
}

/**
 * The day an order has to be sent by: the earliest of its addresses with
 * something still to send.
 *
 * @param int $order_id
 * @return string Y-m-d; '' when nothing waits to be sent, or it cannot be sent
 *                yet, as an order whose payment has not arrived
 */
function ws_watch_order_ship_by($order_id)
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true) || !(db::$con instanceof mysqli)) {
        return '';
    }

    $addresses = (array) db_values("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "'");

    if (!$addresses) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
    $days = array();

    foreach (pg_pick_waiting_addresses($addresses) as $row) {
        if (empty($row['shipped']) && ($row['units'] > 0) && ($row['ship_by'] > 0)) {
            $days[] = (int) $row['ship_by'];
        }
    }

    return $days ? date('Y-m-d', min($days)) : '';
}
