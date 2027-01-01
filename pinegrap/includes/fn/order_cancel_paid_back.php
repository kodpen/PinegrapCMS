<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a cancellation does with money of the order that went back already by
 * a payment out of a till (the "Refund of the money" step of the order's ERP
 * card). Such a payment does not raise orders.refunded_amount, so
 * pg_order_cancel_payment_plan() alone would give it back a second time.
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
 * A plan with money that went back already taken off it, as a refund of a
 * part. A void gives the whole payment back, so what is left is staff's to
 * give; with nothing left nothing is done. Pure.
 *
 * @param array $plan pg_order_cancel_payment_plan()
 * @param int   $sent minor units of the order's currency
 * @return array the plan
 */
function pg_order_cancel_plan_paid_back(array $plan, $sent)
{
    $sent = min((int) $plan['remaining'], max(0, (int) $sent));

    if (($sent <= 0) || ($plan['action'] === 'none')) {
        return $plan;
    }

    $plan['remaining'] -= $sent;
    $plan['refunded'] += $sent;
    $plan['action'] = ($plan['remaining'] > 0) ? 'manual' : 'none';

    return $plan;
}

/**
 * The payment money an order can still give back once the money its ERP card
 * paid back ("Refund of the money") is taken off: such a payment moves no
 * orders.refunded_amount. One that records a refund the order counts already
 * comes off once (pg_credit_refund_sent_part()). The one measure of a cancel,
 * of a refund (pg_order_refund_open()) and of the rest of a return, by the figure the order's Refund Pending banner
 * names (pg_credit_refund_cancel_owed()).
 *
 * @param array $order orders row with its id and refunded_amount
 * @param int   $left  the payment money not refunded yet, minor units
 * @return array left, paid_back (minor units of the order's currency)
 */
function pg_order_refund_left(array $order, $left)
{
    $left = max(0, (int) $left);
    $back = (int) pg_credit_refund_cancel_owed($order, array('payment' => $left, 'gift_card' => 0, 'total' => $left))['sent'];

    return array('left' => $left - $back, 'paid_back' => $back);
}

/**
 * Why an order has less to refund than was paid, or nothing: the sum its ERP
 * card paid back. The sum alone, as the till, the account and the document are
 * the ERP's.
 *
 * @param array $order orders row
 * @param array $open  pg_order_refund_open()
 * @param bool  $most  name what is left too
 * @return string plain text, '' when nothing was paid back
 */
function pg_order_refund_paid_back_text(array $order, array $open, $most = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');

    $text = pg_order_erp_paid_back_text((int) $open['paid_back'], pg_order_money($order, (int) $open['paid_back']));

    if (($text === '') || ((int) $open['left'] <= 0)) {
        return ($text === '') ? '' : $text . ' ' . lang('There is nothing left to refund on this order.');
    }

    return $most ? $text . ' ' . lang(array('string' => 'At most {var:1} can still be refunded.', 'vars' => array(pg_order_money($order, (int) $open['left'])))) : $text;
}

/**
 * View Order's refund window of an order whose money all went back from its
 * ERP card: no amount and no button, only why.
 *
 * @param array $order orders row
 * @param array $open  pg_order_refund_open()
 * @return string HTML
 */
function pg_order_refund_paid_back_dialog(array $order, array $open)
{
    return
        '<dialog class="dialog" id="payment-refund-modal" aria-labelledby="payment-refund-modal-label">
            <div class="dialog-header">
                <h5 class="dialog-title" id="payment-refund-modal-label">' . h(lang('Payment Refund')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="mb-3">' . h(pg_order_refund_paid_back_text($order, $open)) . '</p>
                <p class="small fg-secondary mb-0">' . h(lang('Goods that come back are recorded with Record a Return instead.')) . '</p>
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Close')) . '</button>
            </div>
        </dialog>';
}

/**
 * pg_order_cancel_plan_paid_back() of an order, by pg_order_refund_left().
 *
 * @param array $order orders row with its id and refunded_amount
 * @param array $plan  pg_order_cancel_payment_plan()
 * @return array the plan
 */
function pg_order_cancel_paid_back(array $order, array $plan)
{
    if ($plan['action'] === 'none') {
        return $plan;
    }

    return pg_order_cancel_plan_paid_back($plan, pg_order_refund_left($order, (int) $plan['remaining'])['paid_back']);
}

/**
 * How much of a payment staff give back after a cancellation, where a part
 * went back before it: "the amount" alone would read as the whole payment.
 *
 * @param array $order  orders row
 * @param array $result process_order_cancellation()
 * @return string plain text, '' when there is nothing to name
 */
function pg_order_cancel_left_text(array $order, array $result)
{
    if (((int) ($result['payment_left'] ?? 0) <= 0) || ((int) ($result['payment_back'] ?? 0) <= 0)) {
        return '';
    }

    return lang(array('string' => 'To give back by hand: {var:1}.', 'vars' => pg_order_money($order, (int) $result['payment_left'])));
}
