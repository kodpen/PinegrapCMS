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
 * Whether all of an open order's payment money is back. An order of 0 is
 * none: units taken off it leave the others. Pure.
 *
 * @param array $order          orders row: status, total
 * @param int   $refunded_total refunded_amount, minor units
 * @return bool
 */
function pg_order_refund_all_back(array $order, $refunded_total)
{
    $total = (int) ($order['total'] ?? 0);

    return ((string) ($order['status'] ?? '') !== 'cancelled') && ($total > 0) && ((int) $refunded_total >= $total);
}

/**
 * Whether a refund cancels its order (pg_order_refund_follow()); the cancel
 * then puts the stock back, not the refund. All of the payment money does,
 * but not by lines while gift cards or store credit still pay for goods that
 * nobody gave back: the lines say what goes. Money the order's ERP card paid
 * back is back too; it names no line either, so chosen lines beside it cancel
 * once no goods are left. The one answer behind the window,
 * the API's dry run, an assistant's card and the refund itself, which keep it
 * as cancels of the plan.
 *
 * @param array $plan  order (orders row), cents, by_lines (null for an
 *                     amount), units and paid_back (left out, none) of
 *                     pg_order_refund_plan(); with $noted refunded_total in place of cents
 * @param bool  $noted the refund is in order_refunds already
 * @return bool
 */
function pg_order_refund_cancels(array $plan, $noted = false)
{
    $order = (array) $plan['order'];
    $refunded = $noted ? (int) $plan['refunded_total'] : (int) ($order['refunded_amount'] ?? 0) + (int) $plan['cents'];

    $paid_back = (int) ($plan['paid_back'] ?? 0);

    return pg_order_refund_all_back($order, $refunded + $paid_back)
        && (!is_array($plan['by_lines'] ?? null) || (($paid_back <= 0) && (pg_order_gift_card_owed((int) $order['id']) <= 0)) || !pg_order_refund_goods_left($plan, $noted));
}

/**
 * Whether goods the buyer paid for stay on an order after a refund by lines.
 * Shipping, tax and a surcharge are no goods, nor is a free line, which no
 * card pays for.
 *
 * @param array $plan  as for pg_order_refund_cancels()
 * @param bool  $noted
 * @return bool
 */
function pg_order_refund_goods_left(array $plan, $noted = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_lines.php');

    $order_id = (int) $plan['order']['id'];
    $chosen = $noted ? array() : (array) ($plan['by_lines']['quantities'] ?? array());
    $source = pg_order_refund_lines($order_id);
    $open = array_filter(is_array($source) ? $source['lines'] : array(), function ($line) use ($chosen) {
        return ((int) $line['line_total'] > 0) && ((float) $line['remaining_qty'] - (float) ($chosen[(int) $line['id']] ?? 0) > 0.00001);
    });

    // Lines of an invoice that do not match the order's name no units of it.
    if (!$open) {
        return false;
    }

    $counts = pg_credit_points_lines_counted($order_id);

    foreach ($noted ? array() : (array) ($plan['units'] ?? array()) as $item_id => $units) {
        $counts[(int) $item_id]['screen'] = (int) ($counts[(int) $item_id]['screen'] ?? 0) + (int) $units;
    }

    return pg_order_refund_units_kept((array) (pg_order_refund_lines_read($order_id)['charged'] ?? array()), pg_credit_points_units_back($counts)) > 0;
}

/**
 * The units of an order's priced lines that nobody gave back. Pure.
 *
 * @param array $items order_items rows: id, price, quantity
 * @param array $back  order item id => units given back
 * @return int
 */
function pg_order_refund_units_kept(array $items, array $back)
{
    $kept = 0;

    foreach ($items as $item) {
        if ((int) $item['price'] > 0) {
            $kept += max(0, (int) $item['quantity'] - (int) ($back[(int) $item['id']] ?? 0));
        }
    }

    return $kept;
}

/**
 * What the chosen lines do to an order that gift cards or store credit paid
 * in part, once they take all of its payment money. Plain text.
 *
 * @param array $plan pg_order_refund_plan() with cancels
 * @return string[] none for every other refund
 */
function pg_order_refund_end_texts(array $plan)
{
    $order = (array) $plan['order'];

    if (!is_array($plan['by_lines'] ?? null) || !pg_order_refund_all_back($order, (int) ($order['refunded_amount'] ?? 0) + (int) $plan['cents'] + (int) ($plan['paid_back'] ?? 0))
        || (pg_order_gift_card_owed((int) $order['id']) <= 0)) {
        return array();
    }

    return array(!empty($plan['cancels'])
        ? lang('No goods are left on the order, so it is cancelled too. What gift cards or store credit paid is then still to be returned.')
        : lang('All of the payment goes back, but the order stays: gift cards or store credit still pay for what is left of it. To end the rest later, record a return or cancel the order.'));
}

/**
 * What an amount that names no line does to an order gift cards or store
 * credit paid in part. Plain text.
 *
 * @param array $order orders row
 * @return string '' for an order without such a part
 */
function pg_order_refund_cards_text(array $order)
{
    $owed = pg_order_gift_card_owed((int) $order['id']);

    return ($owed > 0)
        ? lang(array('string' => 'Gift cards or store credit paid {var:1} of this order. Refunding the whole amount cancels the order, and the lines they paid for go too.', 'vars' => array(pg_order_money($order, $owed))))
        : '';
}

/**
 * What View Order says under the totals of an open order whose payment money
 * is all back while gift cards or store credit paid a part that is not: no
 * refund is offered there any more. Plain text.
 *
 * @param array $order orders row with gift_card_owed
 * @return string '' for every other order
 */
function pg_order_refund_stands_text(array $order)
{
    $owed = (int) ($order['gift_card_owed'] ?? 0);

    return (($owed > 0) && ((string) $order['status'] !== 'incomplete') && pg_order_refund_all_back($order, (int) ($order['refunded_amount'] ?? 0)))
        ? lang(array('string' => 'All of the payment was given back and the order stays: gift cards or store credit paid {var:1} that is not returned. To end the order, record a return or cancel it.', 'vars' => array(pg_order_money($order, $owed))))
        : '';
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
 * @param array $plan order (orders row), units (order item id => units) and
 *                    cancels of pg_order_refund_plan()
 * @return int
 */
function pg_order_refund_stock_offer(array $plan)
{
    $order = $plan['order'];

    if (((string) ($order['status'] ?? '') === 'cancelled') || !$plan['units']) {
        return 0;
    }

    if (!empty($plan['cancels'])) {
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
 * @param bool $cancels pg_order_refund_cancels()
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
