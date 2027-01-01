<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Order status moves: what taking an order from the status it has to another
 * one asks of the store.
 *
 * The external API's order update (api_orders_status_move()) and the
 * Workspace's order writer (ws_change_write_order(), refused first by
 * ws_change_check()) decide by the one rule below, so neither writes the
 * status into or out of cancelled by hand: a cancellation goes through
 * process_order_cancellation() and a restore through
 * pg_order_restore_cancelled() (includes/fn/ecommerce.php). Those two do the
 * bookkeeping a plain status write leaves behind: the canceller, the date and
 * the reason, the gift cards the order issued, the review request, the
 * payment, the customer's e-mail and the order.cancelled announcement.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A card the store charges by hand is marked paid as a bank transfer is.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/card_charge.php');

/**
 * What moving an order from the status it has ($from) to another one ($to)
 * asks of the store. Pure: the caller reads the order and carries the answer
 * out.
 *
 *   none     nothing: the status stays as it is.
 *   set      a plain status write: between complete and exported, either way.
 *   cancel   the store's cancellation, process_order_cancellation(): it
 *            records who cancelled and why, expires the gift cards the order
 *            issued, cancels a waiting review request, voids or flags the
 *            payment, mails the customer and announces order.cancelled.
 *   restore  out of cancelled to complete or exported, the order screen's
 *            Restore, pg_order_restore_cancelled(): the cancellation's
 *            bookkeeping and an unfinished refund flag are cleared and the
 *            gift cards it expired get their date back. It takes no other
 *            target.
 *   refuse   a move the store has no path for:
 *            - to or from incomplete. incomplete is the cart's status: a
 *              placed order is never turned back into a cart (which the
 *              abandoned cart mail would then pick up), and a cart becomes an
 *              order only through the checkout, which numbers it, takes the
 *              payment and moves the stock. The order screen offers neither,
 *              nor a cancel for a cart.
 *            - out of cancelled to anything but complete or exported.
 *            - to a value the status column does not hold. 'canceled' with
 *              one L is refused either way: the column has not held it since
 *              2026.1.26 (it is stored as ''), only the status badge still
 *              reads it, and neither helper takes such a row.
 *
 * An order whose status was lost ('') may still be set to complete or
 * exported, or cancelled.
 *
 * @param string $from the status the order has
 * @param string $to   the status asked for
 * @return string none, set, cancel, restore or refuse
 */
function pg_order_status_move($from, $to)
{
    $from = (string) $from;
    $to = (string) $to;

    if ($from === $to) {
        return 'none';
    }

    if (($from === 'incomplete') || ($to === 'incomplete') || ($from === 'canceled')) {
        return 'refuse';
    }

    if ($to === 'cancelled') {
        return 'cancel';
    }

    if (!in_array($to, array('complete', 'exported'), true)) {
        return 'refuse';
    }

    return ($from === 'cancelled') ? 'restore' : 'set';
}

/**
 * Why pg_order_status_move() refuses a move, in the words the external API
 * and the Workspace give it.
 *
 * @param string $from the status the order has
 * @param string $to   the status asked for
 * @return string
 */
function pg_order_status_move_refusal($from, $to)
{
    $vars = array((string) $from, (string) $to);

    if (in_array('incomplete', $vars, true)) {
        return lang(array(
            'string' => 'An order cannot be moved from {var:1} to {var:2}: a basket becomes an order only through the checkout, and an order does not go back to being a basket.',
            'vars'   => $vars,
        ));
    }

    return lang(array(
        'string' => 'An order cannot be moved from {var:1} to {var:2}.',
        'vars'   => $vars,
    ));
}

/**
 * The SET clause that moves an order's last-change stamp
 * (orders.last_modified_timestamp) to now, for the UPDATE that changes it:
 * the external API's GET /orders?modified_since= and the ShipWorks feed find
 * an order again by this stamp, so every writer that changes what
 * GET /orders/{id} shows carries it (the cancellation, its refund outcome,
 * the restore, a status or notes write, the refund mark, an export). Set in
 * the same statement, never as a second UPDATE, so a change is never seen
 * without its stamp.
 *
 * @return string
 */
function pg_order_touch_sql()
{
    return 'last_modified_timestamp = UNIX_TIMESTAMP()';
}

/**
 * pg_order_touch_sql() for a write that reaches baskets too, such as a merge
 * of contacts: a basket keeps its stamp, by which the cart reminders and the
 * clean-up of old carts tell when its visitor was last there.
 *
 * @return string an assignment of an UPDATE of orders
 */
function pg_order_touch_placed_sql()
{
    return "last_modified_timestamp = CASE WHEN status = 'incomplete' THEN last_modified_timestamp ELSE UNIX_TIMESTAMP() END";
}

/**
 * The UPDATE an order export (view_orders.php, shipworks.php) runs to mark an
 * order it wrote out as exported. It lands only while the order is still
 * complete: the export reads the orders first and writes each one after
 * building its rows, so a cancellation, or another export, between the read
 * and the write leaves zero affected rows instead of moving a cancelled order
 * to exported (or counting and auditing the move twice).
 *
 * @param int $order_id
 * @return string
 */
function pg_order_export_mark_sql($order_id)
{
    return "UPDATE orders SET status = 'exported', " . pg_order_touch_sql()
        . " WHERE id = '" . (int) $order_id . "' AND status = 'complete'";
}

/**
 * What an order export (view_orders.php, shipworks.php) changes once its file
 * is whole: a complete order becomes exported, and the card data the file
 * carried leaves the order (the number masked, the security code emptied).
 * Run after the last row was read, never while the file is written: an export
 * that failed half way left orders exported, and their card data gone, with
 * no file.
 *
 * The file is ready by then and may be the only place left that holds the
 * card data, so an error here never stops it: it is recorded, and the orders
 * not reached stay as they were, to be exported again.
 *
 * @param array $orders the exported rows (id, status, card_number,
 *                      card_verification_number), one listed twice counts once
 * @param string|null $user the name the Site Log lines carry; null for the
 *                          signed-in panel user, given where there is none
 *                          (shipworks.php)
 * @return void
 */
function pg_order_export_done($orders, $user = null)
{
    $user = $user ?? ($_SESSION['sessionusername'] ?? '');
    $exported = 0;
    $cleared = 0;
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        foreach ($orders as $order) {
            if (($order['status'] ?? '') == 'complete') {
                db(pg_order_export_mark_sql($order['id']));

                // Only the status changed, so the line is written from what
                // the export read rather than reading thousands of rows again.
                if (mysqli_affected_rows(db::$con) > 0) {
                    $exported++;

                    if (function_exists('pg_audit')) {
                        pg_audit('update', 'order', (int) $order['id'], array('status' => 'complete'), array('status' => 'exported'), pg_audit_label_of('orders', $order));
                    }
                }
            }

            if (pg_card_data_needs_clearing($order['card_number'] ?? '', $order['card_verification_number'] ?? '')) {
                if (pg_order_card_data_clear($order['id'])) {
                    $cleared++;
                }
            }
        }
    } catch (Throwable $error) {
        pg_error_record_throwable($error);
    }

    try {
        if ($exported > 0) {
            log_activity(lang(array('string' => '{var:1} order(s) were exported.', 'vars' => array(pg_format_number($exported, 0)))), $user);
        }

        if ($cleared > 0) {
            log_activity(lang(array('string' => 'Card data was removed from {var:1} order(s).', 'vars' => array(pg_format_number($cleared, 0)))), $user);
        }
    } catch (Throwable $error) {
        pg_error_record_throwable($error);
    }

    pg_error_throws($throws);
}

/**
 * The WHERE condition of the orders a warehouse ships: complete and exported.
 * A cancelled order, one whose status was lost ('', the old single-L
 * cancellation) and a cart (incomplete) are left out. The ShipWorks feed
 * counts and downloads by it, so a cancelled order never reaches ShipWorks as
 * an order to ship; the shipping report and the sales reports take the same
 * two statuses.
 *
 * @param string $column the status column, qualified as the query needs it
 * @return string
 */
function pg_order_to_ship_sql($column = 'orders.status')
{
    return '(' . $column . " IN ('complete', 'exported'))";
}

/**
 * Why Payment Received records nothing from a page that asked about another
 * payment than the one the order waits for now, or '' to go on. An order may
 * wait for two (pg_order_record_payment_plan()); a page that does not say
 * which one it showed goes on only while one waits. Pure.
 *
 * @param array  $order the orders row as it stands
 * @param string $shown 'gift_card_short', 'payment' or '' (an older page)
 * @return string plain text the caller escapes
 */
function pg_order_payment_shown_refusal(array $order, $shown)
{
    $plan = pg_order_record_payment_plan($order);
    $both = ($plan === 'gift_card_short') && pg_order_payment_not_arrived($order);

    return ((((string) $shown === '') && !$both) || ((string) $shown === $plan)) ? '' : pg_order_payment_shown_text();
}

/**
 * What Payment Received answers when the order waits for another payment than
 * the page showed.
 *
 * @return string
 */
function pg_order_payment_shown_text()
{
    return lang('This order now waits for another payment than the one the page showed, so nothing was recorded. Check the order, and record the payment again if that one arrived.');
}

/**
 * Put a paid bank transfer order, or one whose card the store charges by hand
 * (pg_order_card_by_hand()), back to waiting for its payment: paid_at
 * goes to 0, and Payment Received or the receipt that closes its invoice
 * records the payment again (pg_order_mark_paid()).
 *
 * Only the paid mark is taken back. What ran when the payment was recorded
 * stays: the automatic invoice, a printed label, a form's record, a booking's
 * deposit, the row for the accounting service. A cancelled order keeps its
 * mark, which tells what its cancellation owes the customer
 * (pg_order_cancel_refund_owed()).
 *
 * @param int $order_id
 * @param int $user_id the operator taking the payment back; 0 when the
 *                     order's ERP invoice stopped being paid
 * @return bool true when this call put the order back
 */
function pg_order_unmark_paid($order_id, $user_id = 0)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_schema_has('orders', 'paid_at')) {
        return false;
    }

    db(pg_order_unmark_paid_sql($order_id));

    if (mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    // The row keeps no trace of the payment it lost.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
    pg_order_payment_taken_back_keep($order_id);

    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");

    log_activity(pg_order_unpaid_log_text($order_number, $user_id));

    return true;
}

/**
 * The UPDATE of pg_order_unmark_paid(). Its conditions are the gate: only a
 * paid bank transfer order, a card order charged by hand, or a counter sale
 * paid at the till, that is complete or exported changes, so a second press, or a cancellation in between,
 * changes no row. A gateway that took a card without naming a transaction
 * wrote the order date as paid_at, which Payment Received never does.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_unmark_paid_sql($order_id)
{
    return "UPDATE orders SET paid_at = 0, " . pg_order_touch_sql() . "
        WHERE id = '" . (int) $order_id . "' AND paid_at > 0
            AND ((payment_method = 'Offline Payment') OR (" . pg_order_card_by_hand_sql() . " AND (paid_at > order_date)) OR (type = 'local')) AND " . pg_order_to_ship_sql();
}

/**
 * The Site Log line of an order put back to waiting for its payment. Who did
 * it is the log's user column; the line says whether Payment Received was
 * taken back or the order followed its ERP invoice.
 *
 * @param string $order_number
 * @param int    $user_id 0 when the order followed its invoice
 * @return string
 */
function pg_order_unpaid_log_text($order_number, $user_id)
{
    if ((int) $user_id > 0) {
        return pg_log_lang(array('string' => 'Order (#{var:1}) waits for its payment again: Payment Received was taken back.', 'vars' => array((string) $order_number)));
    }

    return pg_log_lang(array('string' => 'Order (#{var:1}) waits for its payment again: its invoice is no longer paid.', 'vars' => array((string) $order_number)));
}

/**
 * Why Payment Received cannot be taken back by hand on an order, or '' when
 * it can.
 *
 * @param array $order    status, payment_method, transaction_id, paid_at,
 *                        order_date, type, gift_card_short,
 *                        refunded_amount, refund_status
 * @param bool  $returned money or goods of the order went back
 *                        (pg_order_has_return())
 * @return string
 */
function pg_order_payment_undo_refusal(array $order, $returned = false)
{
    if ((string) ($order['status'] ?? '') === 'cancelled') {
        return lang('This order was cancelled, so its payment cannot be taken back.');
    }

    $by_hand = pg_order_card_by_hand($order) && ((int) ($order['paid_at'] ?? 0) > (int) $order['order_date']);

    if ((((string) ($order['payment_method'] ?? '') !== 'Offline Payment') && !$by_hand)
        || ((int) ($order['paid_at'] ?? 0) <= 0)
        || !in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)
        || pg_order_awaiting_payment($order)) {
        return lang('This order has no bank transfer recorded as received.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (pg_order_short_reason($order) === 'exchange') {
        return lang('This order was exchanged for a return, so its payment cannot be taken back.');
    }

    if ($returned || ((int) ($order['refunded_amount'] ?? 0) > 0) || ((string) ($order['refund_status'] ?? '') !== '')) {
        return lang('This order has a refund or a return, so its payment cannot be taken back.');
    }

    return '';
}

/**
 * Whether money or goods of an order went back: a refund row (payment money
 * or a gift card's part), or an ERP return invoice that stands: of an invoice
 * of several orders, for the order whose line went back alone. A row of type
 * 'points' is a cancellation's reward points record and one of type
 * 'gift_card_rest_paid' a payment's (pg_order_gift_card_rest_note()): no refunds.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_has_return($order_id)
{
    $order_id = (int) $order_id;

    if (pg_schema_has('order_refunds', 'order_id')
        && ((int) db_value("SELECT COUNT(*) FROM order_refunds WHERE order_id = '" . $order_id . "' AND refund_type NOT IN ('points', 'gift_card_rest_paid')") > 0)) {
        return true;
    }

    if (!pg_schema_has('erp_invoices', 'doc_type')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    return (int) db_value("SELECT COUNT(*) FROM erp_invoices
        WHERE " . erp_invoice_of_orders_sql($order_id, 'erp_invoices') . " AND doc_type = 'return' AND status NOT IN ('cancelled', 'draft')") > 0;
}

/**
 * The question asked before Payment Received is taken back. It says what
 * stays, names an ERP invoice that still reads paid, and warns when the order
 * is already old enough for the unpaid orders' automatic cancellation. Plain
 * text the caller escapes. Pure.
 *
 * @param string $paid_invoice number of the order's paid ERP invoice, '' for none
 * @param int    $cancel_days  days after which an unpaid transfer is cancelled,
 *                             0 when this order is not due for it
 * @param string $cards        pg_order_gift_cards_stay_text(), '' for none
 * @return string
 */
function pg_order_payment_undo_question($paid_invoice, $cancel_days, $cards = '')
{
    $parts = array(lang('Take the recorded payment back? The order waits for its payment again; documents and labels already made stay.'));

    if ((string) $paid_invoice !== '') {
        $parts[] = lang(array('string' => 'Invoice {var:1} still reads paid: cancel its receipt in Accounting if the money did not arrive.', 'vars' => array((string) $paid_invoice)));
    }

    if ((int) $cancel_days > 0) {
        $parts[] = lang(array('string' => 'Unpaid orders are cancelled automatically after {var:1} day(s), and this order is older than that.', 'vars' => array((int) $cancel_days)));
    }

    if ((string) $cards !== '') {
        $parts[] = (string) $cards;
    }

    return implode(' ', $parts);
}

/**
 * The days setting of the unpaid orders' automatic cancellation when an order
 * put back to waiting would be old enough for it, else 0. An invoiced order
 * (here, or outside Pinegrap), one on the customer's account and a card order
 * are never cancelled by it
 * (pg_offline_payment_cancel_sql()). Pure.
 *
 * @param array $order order_date, status, payment_method (absent: a bank
 *                     transfer), erp_invoice_id, erp_on_account,
 *                     erp_invoiced_outside
 * @param int   $days  the setting, 0 for off
 * @param int   $now
 * @return int
 */
function pg_order_payment_undo_cancel_days(array $order, $days, $now)
{
    $days = (int) $days;

    if (($days <= 0) || ((string) ($order['status'] ?? '') !== 'complete')
        || ((string) ($order['payment_method'] ?? 'Offline Payment') !== 'Offline Payment')
        || !empty($order['erp_invoice_id']) || !empty($order['erp_on_account']) || !empty($order['erp_invoiced_outside'])) {
        return 0;
    }

    return ((int) ($order['order_date'] ?? 0) < ((int) $now - ($days * 86400))) ? $days : 0;
}
