<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Mark refund as processed": the store's word that what a cancelled order
 * owed went back outside the software. View Order's dialog and the Site API's
 * POST /orders/{id}/refund both write it here.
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
 * Whether an order's refund still waits to be made or recorded. Pure.
 *
 * @param string|null $refund_status orders.refund_status
 * @return bool
 */
function pg_order_refund_waits($refund_status)
{
    return in_array((string) $refund_status, array('manual_required', 'failed', 'pending'), true);
}

/**
 * Why a refund is not recorded when the order owes another amount than the
 * one that was shown or read, or '' to go on: an order restored, refunded in
 * part and cancelled again since. Pure but for the money's wording.
 *
 * @param array    $order the orders row (its currency)
 * @param int      $owed  pg_order_cancel_refund_owed()'s total now
 * @param int|null $shown the amount shown, minor units; null asks nothing
 * @return string plain text the caller escapes
 */
function pg_order_refund_shown_refusal(array $order, $owed, $shown)
{
    if (($shown === null) || ((int) $shown === (int) $owed)) {
        return '';
    }

    return lang(array('string' => 'What this order owes is {var:1} now, not the amount shown before, so nothing was recorded. Check it and record the refund again.', 'vars' => array(pg_order_money($order, (int) $owed))));
}

/**
 * Records that the refund of an order was made outside the software. No money
 * moves and nobody is mailed.
 *
 * Only from a state that actually owes money: an order already marked
 * refunded keeps its reference and its time, and an order that never had a
 * refund pending gets none. The UPDATE carries the same states, so of two
 * records at once one is written.
 *
 * @param int    $order_id
 * @param string $reference the operator's note of the refund, cut at 255
 * @param int|null $shown what the operator was told the order owes; another
 *                        amount now records nothing
 * @param bool|int|null $money_elsewhere the confirmation that part of the
 *                        money already pays another invoice
 *                        (pg_refund_elsewhere_asks())
 * @return array ok, code ('' or not_ready, not_found, not_waiting, changed,
 *               refund_unclear: 'attempt' is the id of the open attempt,
 *               money_elsewhere: 'elsewhere' holds pg_refund_elsewhere()),
 *               error (plain text the caller escapes)
 */
function pg_order_refund_mark_processed($order_id, $reference = '', $shown = null, $money_elsewhere = null)
{
    $order_id = (int) $order_id;

    if (!pg_schema_has('orders', 'refund_status')) {
        return array('ok' => false, 'code' => 'not_ready', 'error' => lang('The refund columns do not exist yet. Please run the software upgrade to create them.'));
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

    if (!$order) {
        return array('ok' => false, 'code' => 'not_found', 'error' => lang('Order not found.'));
    }

    $not_waiting = array('ok' => false, 'code' => 'not_waiting', 'error' => lang('This order is not waiting for a refund.'));

    if (!pg_order_refund_waits($order['refund_status'])) {
        return $not_waiting;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $attempt = pg_refund_attempt_open($order_id);

    if ($attempt !== null) {
        return array('ok' => false, 'code' => 'refund_unclear', 'error' => pg_refund_attempt_held_text($order, $attempt), 'attempt' => (int) $attempt['id']);
    }

    $owed = pg_order_cancel_refund_owed($order);
    $changed = pg_order_refund_shown_refusal($order, $owed['total'], $shown);

    if ($changed !== '') {
        return array('ok' => false, 'code' => 'changed', 'error' => $changed);
    }

    // Money a return freed can pay a later invoice by now: the operator says
    // once more that it went back as well.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $elsewhere = pg_refund_elsewhere($order_id, (int) $owed['payment']);

    if (pg_refund_elsewhere_asks($elsewhere, $money_elsewhere)) {
        return array('ok' => false, 'code' => 'money_elsewhere', 'error' => pg_refund_elsewhere_text($elsewhere), 'elsewhere' => $elsewhere);
    }

    $reference = trim(mb_substr((string) $reference, 0, 255));

    db(
        "UPDATE orders SET
            refund_status    = 'refunded',
            refunded_at      = '" . time() . "',
            refund_reference = '" . escape($reference) . "',
            " . pg_order_touch_sql() . "
         WHERE id = '" . $order_id . "' AND refund_status IN ('manual_required', 'failed', 'pending')");

    // Somebody else recorded the refund since the read above: their
    // reference and the time stay.
    if (mysqli_affected_rows(db::$con) < 1) {
        return $not_waiting;
    }

    pg_order_auto_receipt_back($order_id);

    // Says "marked", not "refunded": the log is an audit trail and must not
    // claim the software saw money move. log_activity() attaches the
    // signed-in username on its own.
    log_activity(($reference !== '')
        ? lang(array('string' => 'Refund marked as processed by operator for order #{var:1}. Reference: {var:2}', 'vars' => array(pg_order_log_number($order), $reference)))
        : lang(array('string' => 'Refund marked as processed by operator for order #{var:1}', 'vars' => array(pg_order_log_number($order)))));
    pg_refund_elsewhere_log(pg_order_log_number($order), $elsewhere);

    return array('ok' => true, 'code' => '', 'error' => '');
}
