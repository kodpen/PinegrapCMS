<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The unpaid deposit order of a booking that is cancelled. An order that
 * holds nothing but the deposit goes with its booking through the shop's one
 * cancel (process_order_cancellation()), from the one place every cancel of
 * a booking passes (pg_booking_changed()). One with money on it, an invoice,
 * other goods or another booking stays, and the order lists say that its
 * booking is cancelled. The mirror of what an order's cancel does to its
 * booking (booking_deposit_back.php).
 *
 * An order never placed is left as it is: it stands in no list of orders to
 * collect or invoice, and a payment for it is refused or only recorded once
 * its booking is cancelled (pg_booking_pay_keep_hold(),
 * pg_booking_deposit_outcome()).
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
 * What the cancel of a booking means for its deposit order. Pure.
 *
 * @param string $payment pg_form_fee_delete_kind() of the order
 * @param array  $facts   invoiced (here or outside), lines (order_items),
 *                        shared (another booking that stands rests on it)
 * @return string goes, '' (cancelled before, or never placed), or why it
 *                stays: paid (money on it, in whole or in part), paying (a
 *                payment on its way), invoice, goods or shared
 */
function pg_booking_cancel_order_kind($payment, array $facts)
{
    if (in_array($payment, array('paid', 'paying'), true)) {
        return $payment;
    }

    if ($payment !== 'cancel') {
        return '';
    }

    if (!empty($facts['invoiced'])) {
        return 'invoice';
    }

    if ((int) ($facts['lines'] ?? 0) > 1) {
        return 'goods';
    }

    return !empty($facts['shared']) ? 'shared' : 'goes';
}

/**
 * The deposit order of a booking, as it stands now, with what a cancel of
 * the booking means for it.
 *
 * @param array $booking bookings row: id, order_id, status, hold_until
 * @return array|null booking_id, order_id, order_number, kind
 *                    (pg_booking_cancel_order_kind(), never ''), offline;
 *                    null when there is nothing to end or to say, as for a
 *                    hold cancelled to give its time back
 */
function pg_booking_cancel_order_read($booking)
{
    $order_id = (int) ($booking['order_id'] ?? 0);

    if (($order_id <= 0) || !pg_booking_deposit_ready()
        || (((string) ($booking['status'] ?? '') === 'cancelled') && ((int) ($booking['hold_until'] ?? 0) > 0))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');

    $order = pg_form_fee_delete_orders(array($order_id))[$order_id] ?? null;

    if (($order === null) || (pg_booking_cancel_order_kind($order['kind'], array()) === '')) {
        return null;
    }

    $booking_id = (int) $booking['id'];
    $kept = db_item("SELECT "
        . (pg_schema_has('orders', 'erp_invoice_id') ? 'COALESCE(erp_invoice_id, 0)' : '0') . ' AS invoice, '
        . (pg_schema_has('orders', 'erp_invoiced_outside') ? 'erp_invoiced_outside' : '0') . " AS outside
        FROM orders WHERE id = '" . $order_id . "'");

    return array(
        'booking_id'   => $booking_id,
        'order_id'     => $order_id,
        'order_number' => ($order['order_number'] !== '') ? (string) $order['order_number'] : (string) $order_id,
        'offline'      => $order['offline'],
        'kind'         => pg_booking_cancel_order_kind($order['kind'], array(
            'invoiced' => ((int) ($kept['invoice'] ?? 0) > 0) || ((int) ($kept['outside'] ?? 0) > 0),
            'lines'    => (int) db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '" . $order_id . "'"),
            'shared'   => (int) db_value("SELECT COUNT(*) FROM bookings WHERE order_id = '" . $order_id . "' AND id <> '" . $booking_id . "' AND status <> 'cancelled'") > 0,
        )),
    );
}

/**
 * Ends the unpaid deposit order of a booking that was just cancelled. What
 * became of it is kept for the closing message
 * (pg_booking_cancel_order_result()). A throw is logged and stops nothing:
 * the booking is cancelled.
 *
 * @param array $booking bookings row, read after the cancel
 * @param array $ask     keep (staff switched the order's cancel off),
 *                       by_customer (the customer's own cancel), user_id
 *                       (left out: the person signed in), tell (the customer
 *                       is told of the booking's cancel)
 * @return bool whether the order was cancelled
 */
function pg_booking_cancel_order_end($booking, array $ask = array())
{
    $booking_id = (int) ($booking['id'] ?? 0);
    $order = null;

    try {
        $order = pg_booking_cancel_order_read($booking);

        if ($order === null) {
            return false;
        }

        $order['outcome'] = ($order['kind'] !== 'goes') ? $order['kind'] : (!empty($ask['keep']) ? 'kept' : pg_booking_cancel_order_one($booking, $order, $ask));
    } catch (\Throwable $thrown) {
        log_activity(pg_log_lang(array('string' => 'The order of the cancelled booking #{var:1} was left as it is: {var:2}', 'vars' => array($booking_id, $thrown->getMessage()))));

        if ($order === null) {
            return false;
        }

        $order['outcome'] = 'failed';
    }

    // Cancelled by somebody else meanwhile.
    if ($order['outcome'] === '') {
        return true;
    }

    pg_booking_cancel_order_result($booking_id, $order);

    $cancelled = ($order['outcome'] === 'cancelled');
    log_activity(pg_log_lang(array('string' => $cancelled
        ? 'Booking #{var:1} was cancelled: its unpaid order #{var:2} was cancelled with it.'
        : 'Booking #{var:1} was cancelled and its order #{var:2} stays.', 'vars' => array($booking_id, $order['order_number']))));

    return $cancelled;
}

/**
 * Cancels the order under the cancel's own lock, read again there, so one
 * paid or invoiced meanwhile is left.
 *
 * The customer gets one message, the booking's, which says that the order
 * was cancelled too. Where no e-mail of the booking goes, the order's own
 * cancellation e-mail does, as for any cancelled order.
 *
 * @param array $booking bookings row
 * @param array $order   pg_booking_cancel_order_read()
 * @param array $ask     pg_booking_cancel_order_end()
 * @return string cancelled, failed, why it stays, or '' when it was
 *                cancelled already
 */
function pg_booking_cancel_order_one($booking, $order, array $ask)
{
    $order_id = $order['order_id'];

    if (!pg_order_cancel_lock($order_id)) {
        return 'failed';
    }

    try {
        $order = pg_booking_cancel_order_read($booking);

        if (($order === null) || ($order['kind'] !== 'goes')) {
            return ($order === null) ? '' : $order['kind'];
        }

        $before = pg_audit_fetch('orders', $order_id);
        $quiet = empty($ask['tell']) || array_intersect(array('mail', 'flow'), pg_booking_message_ways_now('cancelled', $booking));

        // Built again in the language of whoever reads it.
        $reason = function () use ($order_id, $booking) {
            return lang(array('string' => 'The booking was cancelled: {var:1}.', 'vars' => array(pg_booking_deposit_name(pg_booking_deposit_of_order($order_id, null, (int) $booking['id'])))));
        };

        // No refund is tried: nothing was taken.
        $done = process_order_cancellation($order_id, $reason, empty($ask['by_customer']),
            (int) ($ask['user_id'] ?? (defined('USER_ID') ? USER_ID : 0)), false, null, null, null, null,
            array('mail' => $quiet ? false : null, 'unpaid_only' => true, 'booking_cancelled' => true));

        if ($done['status'] === 'success') {
            pg_audit_record('cancel', 'orders', $order_id, $before);

            return 'cancelled';
        }

        if (in_array($done['status'], array('already', 'not_found'), true)) {
            return '';
        }

        return ($done['status'] === 'paid') ? 'paid' : 'failed';
    } finally {
        pg_order_cancel_unlock($order_id);
    }
}

/**
 * Keeps what became of a booking's order in this request, or gives it.
 *
 * @param int        $booking_id
 * @param array|null $result null to read it
 * @return array|null pg_booking_cancel_order_read() with outcome: cancelled,
 *                    kept (by choice), failed, or why it stays
 */
function pg_booking_cancel_order_result($booking_id, $result = null)
{
    static $results = array();

    if ($result !== null) {
        $results[(int) $booking_id] = $result;
    }

    return $results[(int) $booking_id] ?? null;
}

/**
 * The sentence that says why an order stays when its booking is cancelled.
 *
 * @param string $why    paid, paying, invoice, goods, shared or kept
 * @param string $number the order's number
 * @return string plain text, '' for none of these
 */
function pg_booking_cancel_order_stays_text($why, $number)
{
    $texts = array(
        'paid'    => 'Order #{var:1} stays: money was received for it.',
        'paying'  => 'Order #{var:1} stays: its payment is on its way.',
        'invoice' => 'Order #{var:1} stays: it is invoiced.',
        'goods'   => 'Order #{var:1} stays: it holds more than the deposit.',
        'shared'  => 'Order #{var:1} stays: another booking rests on it.',
        'kept'    => 'Order #{var:1} stays open for payment.',
    );

    return isset($texts[$why]) ? lang(array('string' => $texts[$why], 'vars' => array($number))) : '';
}

/**
 * Whether a person of the panel may read orders, and so the number of a
 * booking's order. Pure.
 *
 * @param array $user validate_user()
 * @return bool
 */
function pg_booking_cancel_order_named($user)
{
    return ((int) $user['role'] <= 2) || !empty($user['manage_ecommerce']);
}

/**
 * The booking's order under the reason for cancelling on Edit Booking: the
 * switch "Also cancel the unpaid order", or the line that says that it stays,
 * in the words of a proposed cancel's card.
 *
 * @param array|null $order pg_booking_cancel_order_read()
 * @param bool       $on    the switch as it was left
 * @param bool       $names pg_booking_cancel_order_named()
 * @return string HTML, '' for no order
 */
function pg_booking_cancel_order_html($order, $on, $names)
{
    if ($order === null) {
        return '';
    }

    $asks = ($order['kind'] === 'goes');
    $line = pg_booking_cancel_order_ahead_text($order, $names)
        . ($asks ? ' ' . lang('Switched off, it stays open for payment.') : '')
        . (($asks && $names && $order['offline']) ? ' ' . lang('It waits for an offline payment: the money may already be on its way.') : '');

    return ($asks ? '<input type="hidden" name="cancel_order_shown" value="1">' : '')
        . '<div class="pg-card-inner mt-5"><div class="pg-card-inner-row">
            <span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-receipt"></i></span>
            <div class="flex-grow-1 min-w-0">'
        . ($asks
            ? '<label class="pg-list-row-title d-block" for="cancel_order">' . h(lang('Also cancel the unpaid order')) . '</label>'
            : '<div class="pg-list-row-title">' . h(lang('Order')) . '</div>')
        . '<div class="pg-text-meta" id="cancel_order_line">' . h($line) . '</div>
            </div>'
        . ($asks ? '<input type="checkbox" class="pg-switch" id="cancel_order" name="cancel_order" value="1" aria-describedby="cancel_order_line"' . ($on ? ' checked' : '') . '>' : '')
        . '</div></div>';
}

/**
 * What staff read of the order after they cancelled its booking.
 *
 * @param array|null $result pg_booking_cancel_order_result()
 * @param bool       $names  whether the reader may read orders; else it says
 *                           what became of the order and names nothing
 * @return array|null warning, text (plain)
 */
function pg_booking_cancel_order_notice($result, $names)
{
    if ($result === null) {
        return null;
    }

    if (!$names) {
        $texts = array(
            'cancelled' => 'A linked order was cancelled too.',
            'failed'    => 'A linked order could not be cancelled and stays. Someone who manages orders can cancel it.',
        );

        return array('warning' => $result['outcome'] === 'failed', 'text' => lang($texts[$result['outcome']] ?? 'A linked order stays as it is.'));
    }

    if ($result['outcome'] === 'cancelled') {
        return array('warning' => false, 'text' => lang(array('string' => 'Its unpaid order #{var:1} was cancelled too.', 'vars' => array($result['order_number']))));
    }

    if ($result['outcome'] === 'failed') {
        return array('warning' => true, 'text' => lang(array('string' => 'Its order #{var:1} could not be cancelled and stays. Cancel it on its own screen.', 'vars' => array($result['order_number']))));
    }

    return array('warning' => false, 'text' => pg_booking_cancel_order_stays_text($result['outcome'], $result['order_number']));
}

/**
 * What a cancel of the booking does to its order, before it is done: on a
 * proposed cancel's card and on Edit Booking. Plain text, '' for a booking
 * without one.
 *
 * @param array|null $order pg_booking_cancel_order_read()
 * @param bool       $names whether the reader may read orders; else it says
 *                          what happens to the order and names nothing
 * @return string
 */
function pg_booking_cancel_order_ahead_text($order, $names)
{
    if ($order === null) {
        return '';
    }

    if (!$names) {
        return ($order['kind'] === 'goes') ? lang('A linked order will be cancelled too.') : lang('A linked order stays as it is.');
    }

    return ($order['kind'] === 'goes')
        ? lang(array('string' => 'Its unpaid order #{var:1} is cancelled too.', 'vars' => array($order['order_number'])))
        : pg_booking_cancel_order_stays_text($order['kind'], $order['order_number']);
}

/**
 * What the customer reads of the order on the booking's own page, before
 * and after they cancel. An order that stays is not explained: who runs the
 * shop knows why.
 *
 * @param array|null $order     pg_booking_cancel_order_read()
 * @param bool       $ended     pg_booking_cancel_order_ended()
 * @param bool       $cancelled the booking is cancelled: an order that still
 *                              stands then stays
 * @return string plain text, '' for nothing to say
 */
function pg_booking_cancel_order_customer_text($order, $ended, $cancelled = false)
{
    if ($ended) {
        return lang('Its unpaid order was cancelled too.');
    }

    if ($order === null) {
        return '';
    }

    return (($order['kind'] === 'goes') && !$cancelled) ? lang('Its unpaid order is cancelled too.') : lang('Its order stays. Please contact us about it.');
}

/**
 * Whether a cancelled booking's order was cancelled unpaid, as its message
 * and its page say it. Pure.
 *
 * @param array $row bookings row with deposit_back (pg_booking_deposit_rows())
 * @return bool
 */
function pg_booking_cancel_order_ended($row)
{
    $view = pg_booking_deposit_view($row);

    return ((string) ($row['status'] ?? '') === 'cancelled') && ($view['state'] === 'cancelled')
        && ($view['paid_at'] === 0) && ((int) ($view['back']['paid'] ?? 0) === 0);
}

/**
 * The orders among these that stand while their booking is cancelled, for the
 * mark of the order lists: one query. A hold whose time was given back is no
 * cancelled booking, and an order another booking rests on is not marked.
 *
 * @param int[] $order_ids
 * @return array order id => true
 */
function pg_booking_cancel_order_marks(array $order_ids)
{
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));

    if (!$order_ids || !pg_booking_deposit_ready()) {
        return array();
    }

    $marks = array();

    foreach ((array) db_items("SELECT bookings.order_id FROM bookings
        INNER JOIN orders ON orders.id = bookings.order_id
        WHERE bookings.order_id IN (" . implode(',', $order_ids) . ") AND orders.status NOT IN ('cancelled', 'canceled', 'incomplete')
        GROUP BY bookings.order_id
        HAVING SUM(CASE WHEN bookings.status = 'cancelled' AND bookings.hold_until = 0 THEN 1 ELSE 0 END) > 0
            AND SUM(CASE WHEN bookings.status <> 'cancelled' THEN 1 ELSE 0 END) = 0
        ORDER BY bookings.order_id") as $row) {
        $marks[(int) $row['order_id']] = true;
    }

    return $marks;
}

/**
 * The mark itself.
 *
 * @return string HTML
 */
function pg_booking_cancel_order_mark_html()
{
    return pg_pill(lang('Booking cancelled'), 'danger');
}
