<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a cancelled order reads once its payment went back: by the
 * cancellation's void while gift cards or store credit paid the rest, or by
 * another refund that was under way when the order was cancelled.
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
 * Writes a void as the refund it is where cards paid a part of the order. A
 * void leaves refund_status 'refunded', which stands for everything the
 * order owed: the cards' part, which no void gives back, was then asked for
 * nowhere. With the payment in refunded_amount and a row of its own the order
 * owes the cards' part alone and waits for it, as after a refund of the
 * whole payment. An order no card paid keeps what the void wrote.
 *
 * Asked under the order's payment refund lock, once refund_status is written.
 *
 * @param int        $order_id
 * @param int        $amount    what the void gave back, minor units
 * @param string     $reference the service's
 * @param array|null $attempt   the void's order_refund_attempts row, which is
 *                              tied to the refund row; null before the table
 * @return bool whether the order waits for the cards' part now
 */
function pg_order_void_beside_cards($order_id, $amount, $reference, $attempt = null)
{
    $order_id = (int) $order_id;
    $amount = (int) $amount;

    if (($amount <= 0) || !pg_schema_has('orders', 'refunded_amount') || !pg_schema_has('order_refunds', 'refund_type')) {
        return false;
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($order) || (pg_order_cancel_refund_owed($order)['gift_card'] <= 0)) {
        return false;
    }

    db("UPDATE orders SET
            refunded_amount = " . pg_order_refunded_add_expr($amount) . ",
            refund_status = 'manual_required', refunded_at = NULL, refund_reference = '', " . pg_order_touch_sql() . "
        WHERE (id = '" . $order_id . "') AND (status = 'cancelled') AND (refund_status = 'refunded') AND (COALESCE(refunded_amount, 0) = 0)");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id, created_at)
        VALUES ('" . $order_id . "', '" . $amount . "', 'refund', '" . e($reference) . "', NOW())");

    // A refund the service gives up later is taken back through its row.
    if (is_array($attempt)) {
        db("UPDATE order_refund_attempts SET order_refund_id = '" . (int) mysqli_insert_id(db::$con) . "' WHERE id = '" . (int) $attempt['id'] . "'");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');
    pg_order_refund_announce($order_id, $amount);

    return true;
}

/**
 * Marks an order as refunded that was cancelled while its last money was on
 * its way back: the cancellation found that refund under way and left the
 * payment to staff, and nothing is owed any more. Waits until the
 * cancellation has written its own refund status. Asked once the refund is
 * booked and its locks are let go; any other order stays as it is.
 *
 * @param int    $order_id
 * @param string $reference the refund's
 * @return void
 */
function pg_order_cancelled_paid_back($order_id, $reference)
{
    $order_id = (int) $order_id;

    if ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") !== 'cancelled') {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $locked = pg_order_cancel_lock($order_id);

    pg_refund_attempt_order_paid_back($order_id, $reference);

    if ($locked) {
        pg_order_cancel_unlock($order_id);
    }
}

/**
 * What the store credit offer of the cancel box stands for: all the
 * cancelled order will owe, without the payment where it is voided. Pure.
 *
 * @param array $plan pg_order_cancel_payment_plan()
 * @param array $owed pg_credit_refund_cancel_owed(): payment, gift_card, total
 * @return array payment and total, minor units
 */
function pg_order_cancel_credit_owed(array $plan, array $owed)
{
    return ((string) $plan['action'] === 'void')
        ? array('payment' => 0, 'total' => max(0, (int) $owed['gift_card']))
        : array('payment' => (int) $owed['payment'], 'total' => (int) $owed['total']);
}
