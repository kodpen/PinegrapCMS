<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stock of a refund by lines: the refunded units that have not left the
 * shop go back on sale, as a cancel's do (order_cancel_stock.php). Units that
 * were sent are a return's matter. One count for the refund dialog, the API's
 * dry run and the write.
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
 * Whether a refund leaves nothing of the order, so that the order is
 * cancelled with it (pg_order_refund_follow()). The cancel then puts the
 * stock back, not the refund. An order of 0 stays: units taken off it leave
 * the others. Pure.
 *
 * @param array $order          orders row before the refund: status, total
 * @param int   $refunded_total refunded_amount after it, minor units
 * @return bool
 */
function pg_order_refund_cancels(array $order, $refunded_total)
{
    $total = (int) ($order['total'] ?? 0);

    return ((string) ($order['status'] ?? '') !== 'cancelled') && ($total > 0) && ((int) $refunded_total >= $total);
}

/**
 * The units a refund gives back of one row, a plain line or a set's part:
 * those of the refunded units that had not left, as far as the sale took
 * them, and never one the rest of the line still has to be sent with. A line
 * the sale took too few units for keeps what it has. Pure.
 *
 * @param array $row    of pg_orders_stock_put_back_rows()
 * @param array $before the line in pg_units_to_send() without this refund
 * @param array $after  the same with it
 * @return int
 */
function pg_order_refund_stock_row(array $row, array $before, array $after)
{
    if ((string) ($row['inventory'] ?? '') !== '1') {
        return 0;
    }

    $each = max(1, (int) $row['each']);
    $loose = max(0, (int) ($row['loose'] ?? 0));
    $refunded = max(0, (int) ($after['refunded'] ?? 0) - (int) ($before['refunded'] ?? 0));
    $here = pg_stock_put_back_parts(pg_stock_taken_put_back($row['stock_taken'], $row['asked']), $each, $after['sent'] ?? 0, $row['settled'], $loose)['here'];
    $rest = max(0, (int) ($after['ordered'] ?? 0) - (int) ($after['sent'] ?? 0) - (int) ($after['refunded'] ?? 0));

    return min($refunded * $each, max(0, $here - max(0, $rest * $each - $loose)));
}

/**
 * The rows of an order a refund by lines gives units back of.
 *
 * @param int   $order_id
 * @param array $units    order item id => refunded units
 * @param bool  $noted    the refund is in order_refunds already
 * @return array pg_orders_stock_put_back_rows() with back (above 0)
 */
function pg_order_refund_stock_rows($order_id, array $units, $noted = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $order_id = (int) $order_id;
    $units = array_filter(array_map('intval', $units));

    if (($order_id <= 0) || !$units) {
        return array();
    }

    $other = pg_orders_units_to_send(array($order_id), null, array($order_id => $noted ? array_map(function ($count) { return -$count; }, $units) : $units));
    $stored = pg_orders_units_to_send(array($order_id));
    $before = $noted ? $other : $stored;
    $after = $noted ? $stored : $other;
    $rows = array();

    foreach (pg_orders_stock_put_back_rows(array($order_id))[$order_id] ?? array() as $row) {
        if (!isset($units[$row['item']])) {
            continue;
        }

        $row['back'] = pg_order_refund_stock_row($row, $before[$order_id][$row['item']] ?? array(), $after[$order_id][$row['item']] ?? array());

        if ($row['back'] > 0) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The units a planned refund by lines would put back into the stock: what the
 * dialog's switch and a dry run say. A refund that cancels the order gives
 * what the cancel gives.
 *
 * @param array $plan order (orders row), cents, units (order item id =>
 *                    units) of pg_order_refund_plan()
 * @return int
 */
function pg_order_refund_stock_offer(array $plan)
{
    $order = $plan['order'];

    if (((string) ($order['status'] ?? '') === 'cancelled') || !$plan['units']) {
        return 0;
    }

    if (pg_order_refund_cancels($order, (int) ($order['refunded_amount'] ?? 0) + (int) $plan['cents'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');

        return pg_order_cancel_stock_offer((int) $order['id'])['here'];
    }

    return array_sum(array_column(pg_order_refund_stock_rows((int) $order['id'], $plan['units']), 'back'));
}

/**
 * What the refund dialog says beside its switch, with the switch on and off.
 * Pure.
 *
 * @param int  $units   pg_order_refund_stock_offer()
 * @param bool $cancels the refund leaves nothing, so the order is cancelled
 * @return array units, on, off (plain text)
 */
function pg_order_refund_stock_texts($units, $cancels)
{
    $units = max(0, (int) $units);

    return array(
        'units' => $units,
        'on'    => ($units === 1)
            ? lang('1 unit has not left and goes back to the stock.')
            : lang(array('string' => '{var:1} units have not left and go back to the stock.', 'vars' => array($units))),
        'off'   => $cancels
            ? lang('The stock stays as it is, and these units are not put on sale again.')
            : lang('The stock stays as it is, and these units are not put on sale again. If the order is cancelled later, they go back then.'),
    );
}

/**
 * The refund dialog's switch, hidden until the chosen lines hold units that
 * have not left; the dialog's script fills in the sentence. Its _shown field
 * is posted only while it is drawn. Pure.
 *
 * @return string HTML
 */
function pg_order_refund_stock_switch_html()
{
    return '<div class="pg-card-inner mt-3 d-none" id="payment_refund_stock">
                                <input type="hidden" name="put_stock_back_shown" value="1" disabled>
                                <div class="pg-card-inner-row">
                                    <span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                                    <div class="flex-grow-1 min-w-0">
                                        <label class="pg-list-row-title d-block" for="payment_refund_stock_switch">' . h(lang('Put back into stock')) . '</label>
                                        <div class="pg-text-meta" id="payment_refund_stock_line" aria-live="polite"></div>
                                    </div>
                                    <input type="checkbox" class="pg-switch" id="payment_refund_stock_switch" name="put_stock_back" value="1" aria-describedby="payment_refund_stock_line" checked>
                                </div>
                            </div>';
}

/**
 * Put back the units of a booked refund by lines and record them on the
 * lines, so that a later cancel gives only the rest.
 *
 * @param array  $order    orders row
 * @param array  $units    order item id => refunded units, noted already
 * @param string $log_user as for pg_order_refund_send()
 * @return int the units put back
 */
function pg_order_refund_stock_back(array $order, array $units, $log_user = '')
{
    if (!$units) {
        return 0;
    }

    return pg_order_stock_back_rows($order, function () use ($order, $units) {
        return pg_order_refund_stock_rows((int) $order['id'], $units, true);
    }, $log_user);
}

/**
 * Put back the units of an order's rows a booked refund gives. Under the
 * order's cancel lock: a cancel at the same moment gives everything back
 * itself.
 *
 * @param array    $order    orders row
 * @param callable $read     answers pg_orders_stock_put_back_rows() with back,
 *                           read once the lock is held
 * @param string   $log_user as for pg_order_refund_send()
 * @return int the units put back
 */
function pg_order_stock_back_rows(array $order, callable $read, $log_user = '')
{
    $order_id = (int) $order['id'];

    if (!pg_order_cancel_lock($order_id)) {
        return 0;
    }

    $put_back = 0;

    try {
        if ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") === 'cancelled') {
            return 0;
        }

        $rows = $read();

        if (!$rows) {
            return 0;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
        $mark = pg_stock_put_back_mark();
        $ref = (string) ($order['order_number'] ?? '');
        $location_id = pg_stock_order_item_location($rows[0]['item']);

        foreach ($rows as $row) {
            $put_back += pg_stock_put_back_units($row['table'], $row['row'], $row['product'], $row['back'], $location_id, 'cancel', $ref, '',
                pg_stock_taken_put_back($row['stock_taken'], $row['asked']), true);
        }

        if ($put_back > 0) {
            pg_stock_put_back_log($order_id, $ref, $mark);
        }
    } finally {
        pg_order_cancel_unlock($order_id);
    }

    if ($put_back > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Order #{var:1}: stock put back: {var:2} units.',
            'vars'   => array(pg_order_log_number($order), $put_back))), $log_user);
    }

    return $put_back;
}
